<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_testballoon;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

/**
 * Unit tests for the version report.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_testballoon\versions
 */
final class versions_test extends \advanced_testcase {
    /**
     * A mocked client recording its requests.
     *
     * @param array $answers Responses as [code, body].
     * @param array $history Filled with the transactions.
     * @return \core\http_client
     */
    private function client(array $answers, array &$history): \core\http_client {
        $responses = array_map(static fn(array $a) => new Response($a[0], [], $a[1] ?? ''), $answers);
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($history));
        return new \core\http_client(['handler' => $stack]);
    }

    /**
     * Pair the site and switch the report on.
     *
     * @return void
     */
    private function pair(): void {
        $this->resetAfterTest();
        set_config('uuid', 'u-123', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        set_config('domainconfirmed', 1, 'local_testballoon');
        set_config('versions_enabled', 1, 'local_testballoon');
    }

    /**
     * Nothing leaves the site before the switch is on and the pairing confirmed.
     *
     * @return void
     */
    public function test_nothing_sent_without_consent(): void {
        $this->pair();
        $history = [];
        set_config('versions_enabled', 0, 'local_testballoon');
        $this->assertTrue(versions::sync($this->client([], $history)));
        set_config('versions_enabled', 1, 'local_testballoon');
        set_config('domainconfirmed', 0, 'local_testballoon');
        $this->assertFalse(versions::sync($this->client([], $history)));
        $this->assertCount(0, $history);
    }

    /**
     * Signed report at once, then daily, again for a new pairing or version, and an empty one after switching it off.
     *
     * @return void
     */
    public function test_report_lifecycle(): void {
        global $CFG;
        $this->pair();
        $history = [];
        $ok = [200, '{"accepted": true, "features": ["versions", "Bad name", 5]}'];
        $client = $this->client([[500], [200, 'x'], $ok, $ok, $ok, $ok, [500], $ok], $history);

        $this->assertFalse(versions::sync($client), 'a refused report stays due');
        $this->assertFalse(versions::sync($client), 'an answer of something else is not an acceptance');
        $this->assertTrue(versions::sync($client));
        $request = $history[2]['request'];
        $this->assertSame('https://sqa.example.test/api/public/companion/versions', (string) $request->getUri());
        $body = (string) $request->getBody();
        $subkey = hash_hmac('sha256', 'tb-versions-v1', 'u-123');
        $this->assertSame('sha256=' . hash_hmac('sha256', $body, $subkey), $request->getHeaderLine('X-TB-Signature'));
        $this->assertStringNotContainsString('u-123', $body);
        $report = json_decode($body, true);
        $this->assertSame(hash('sha256', 'u-123'), $report['pid']);
        $this->assertSame((string) $CFG->version, $report['core']['version']);
        $this->assertMatchesRegularExpression('/^\d+\.\d+$/', $report['core']['branch']);
        $this->assertStringStartsWith($report['core']['branch'], $report['core']['release']);
        $plugins = array_column($report['plugins'], null, 'component');
        $this->assertSame(get_config('local_testballoon', 'version'), $plugins['local_testballoon']['version']);
        $this->assertArrayNotHasKey('mod_forum', $plugins);
        $this->assertFalse(api::supports('trigger'));
        $this->assertTrue(api::supports('versions'));

        $this->assertTrue(versions::sync($client));
        $this->assertCount(3, $history, 'once a day');
        set_config('versions_sent', time() - DAYSECS, 'local_testballoon');
        versions::sync($client);
        $this->assertCount(4, $history);
        set_config('uuid', 'u-456', 'local_testballoon');
        versions::sync($client);
        $this->assertCount(5, $history, 'a new pairing gets its own report');
        $CFG->version = '2099010100';
        versions::sync($client);
        versions::sync($client);
        $this->assertCount(6, $history, 'an update is reported at once');
        $this->assertSame('2099010100', json_decode((string) $history[5]['request']->getBody(), true)['core']['version']);

        set_config('versions_enabled', 0, 'local_testballoon');
        $this->assertFalse(versions::sync($client));
        $this->assertTrue(versions::sync($client));
        $report = json_decode((string) $history[7]['request']->getBody(), true);
        $this->assertNull($report['core']);
        $this->assertSame([], $report['plugins']);
        $this->assertTrue(versions::sync($client));
        $this->assertCount(8, $history, 'taken back once');
    }

    /**
     * Taking the report back ends when the dashboard does not know the pairing any more.
     *
     * @return void
     */
    public function test_withdrawal_from_unknown_pairing(): void {
        $this->pair();
        set_config('versions_enabled', 0, 'local_testballoon');
        set_config('versions_sent', time(), 'local_testballoon');
        $history = [];
        $this->assertTrue(versions::sync($this->client([[403]], $history)));
        $this->assertTrue(versions::sync($this->client([], $history)));
        $this->assertCount(1, $history);
    }

    /**
     * Too many plugins for one report: the names go, every version stays.
     *
     * @return void
     */
    public function test_size_is_bounded(): void {
        $this->pair();
        $plugin = ['component' => 'local_' . str_repeat('x', 40), 'name' => str_repeat('n', 200), 'version' => '2026010100'];
        $method = new \ReflectionMethod(versions::class, 'body');
        $body = $method->invoke(null, versions::core(), array_fill(0, 500, $plugin));
        $this->assertLessThan(65536, strlen($body));
        $this->assertCount(500, json_decode($body, true)['plugins']);
    }
}
