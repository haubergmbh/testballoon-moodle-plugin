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
 * Unit tests for the settings made in the dashboard.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_testballoon\sync
 */
final class sync_test extends \advanced_testcase {
    /**
     * Pair the site.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('uuid', 'u-123', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        set_config('domainconfirmed', 1, 'local_testballoon');
    }

    /**
     * A client whose dashboard signs its answer to the request it got.
     *
     * @param array $answer Fields to change in a valid answer.
     * @param array $history Filled with the transactions.
     * @param callable|null $tamper Gets body and signature, returns both as they arrive.
     * @return \core\http_client
     */
    private function dashboard(array $answer, array &$history = [], ?callable $tamper = null): \core\http_client {
        $respond = static function ($request) use ($answer, $tamper): Response {
            $body = json_encode($answer + [
                'v' => 1,
                're' => hash('sha256', $request->getHeaderLine('X-TB-Signature')),
                'rev' => 5,
                'features' => ['updates', 'versions'],
                'settings' => ['versions' => true],
            ]);
            $signature = 'sha256=' . hash_hmac('sha256', $body, hash_hmac('sha256', 'tb-sync-answer-v1', 'u-123'));
            [$body, $signature] = $tamper ? $tamper($body, $signature) : [$body, $signature];
            return new Response(200, ['X-TB-Signature' => $signature], $body);
        };
        $stack = HandlerStack::create(new MockHandler([$respond]));
        $stack->push(Middleware::history($history));
        return new \core\http_client(['handler' => $stack]);
    }

    /**
     * The first request brings what was set here; the answer is taken over and noted in the log.
     *
     * @return void
     */
    public function test_settings_are_taken_over(): void {
        global $DB;
        set_config('trigger_on_update', 1, 'local_testballoon');
        $history = [];
        $settings = ['versions' => true, 'run_on_update' => false, 'run_every_hours' => 168, 'uuid' => 'x',
            'controlplane_url' => 'https://evil.example'];
        $this->assertFalse(sync::is_controlled());
        $this->assertTrue(sync::run($this->dashboard(['settings' => $settings], $history)));

        $request = $history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame('https://sqa.example.test/api/public/companion/sync', (string) $request->getUri());
        $this->assertSame(
            'sha256=' . hash_hmac('sha256', $body, hash_hmac('sha256', 'tb-sync-v1', 'u-123')),
            $request->getHeaderLine('X-TB-Signature')
        );
        $sent = json_decode($body, true);
        $this->assertSame(0, $sent['rev']);
        $this->assertMatchesRegularExpression('/^[0-9A-Za-z.+-]{1,32}$/', $sent['plugin']);
        $this->assertSame(['versions' => false, 'run_on_update' => true], $sent['current']);

        $config = get_config('local_testballoon');
        $this->assertSame(['1', '0'], [$config->versions_enabled, $config->trigger_on_update]);
        $this->assertObjectNotHasProperty('run_every_hours', $config);
        $this->assertSame('u-123', $config->uuid);
        $this->assertSame('https://sqa.example.test', $config->controlplane_url);
        $this->assertTrue(sync::is_controlled());
        $this->assertTrue(api::supports('updates'));
        $this->assertFalse(api::supports('trigger'));
        $logged = ['plugin' => 'local_testballoon', 'name' => 'trigger_on_update'];
        $this->assertTrue($DB->record_exists('config_log', $logged));

        $history = [];
        $this->assertTrue(sync::run($this->dashboard([], $history)));
        $sent = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame(5, $sent['rev']);
        $this->assertArrayNotHasKey('current', $sent);

        set_config('uuid', 'u-456', 'local_testballoon');
        $this->assertFalse(sync::is_controlled(), 'a new pairing starts over');
    }

    /**
     * An answer that is unsigned, forged, too long, malformed or meant for another request changes nothing.
     *
     * @return void
     */
    public function test_untrusted_answers_change_nothing(): void {
        $clients = [
            'unsigned' => $this->dashboard([], tamper: static fn($body, $signature) => [$body, '']),
            'forged' => $this->dashboard([], tamper: static fn($body, $signature) => [$body . ' ', $signature]),
            'replayed' => $this->dashboard(['re' => hash('sha256', 'sha256=other')]),
            'too long' => $this->dashboard(['x' => str_repeat('x', 65536)]),
            'other version' => $this->dashboard(['v' => 2]),
            'no revision' => $this->dashboard(['rev' => '5']),
            'no settings' => $this->dashboard(['settings' => 'all']),
        ];
        foreach ($clients as $case => $client) {
            $this->assertFalse(sync::run($client), $case);
            $this->assertFalse(sync::is_controlled(), $case);
            $this->assertEmpty(get_config('local_testballoon', 'versions_enabled'), $case);
        }
        $this->assertTrue(sync::run($this->dashboard(['settings' => ['versions' => 1, 'run_every_hours' => 100000]])));
        $this->assertEmpty(get_config('local_testballoon', 'versions_enabled'), 'wrong type');
        $this->assertEmpty(get_config('local_testballoon', 'trigger_scheduled'), 'out of range');
    }

    /**
     * An older dashboard leaves the settings to this Moodle; an unreachable one keeps the last state.
     *
     * @return void
     */
    public function test_older_and_unreachable_dashboard(): void {
        $this->assertTrue(sync::run($this->dashboard([])));
        $answer = static fn(int $code) => new \core\http_client([
            'handler' => HandlerStack::create(new MockHandler([new Response($code)])),
        ]);
        $this->assertFalse(sync::run($answer(503)));
        $this->assertFalse(sync::run($answer(403)));
        $this->assertTrue(sync::is_controlled());
        $this->assertFalse(sync::run($answer(404)));
        $this->assertFalse(sync::is_controlled());
        $this->assertSame('1', get_config('local_testballoon', 'versions_enabled'));

        set_config('domainconfirmed', 0, 'local_testballoon');
        $history = [];
        $this->assertFalse(sync::run($this->dashboard([], $history)));
        $this->assertCount(0, $history, 'nothing is asked without a pairing');
    }
}
