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
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Exception\ConnectException;

/**
 * Unit tests for the outbound run trigger (signed webhook, config gating, transport handling).
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_testballoon\trigger
 */
final class trigger_test extends \advanced_testcase {
    /**
     * Build a mocked client and capture sent requests into $history.
     *
     * @param array $queue Queued responses/exceptions.
     * @param array $history Filled with Guzzle transaction records.
     * @return \core\http_client
     */
    private function client(array $queue, array &$history): \core\http_client {
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($history));
        return new \core\http_client(['handler' => $stack]);
    }

    /**
     * Unconfigured (no UUID / URL) ⇒ no request, returns false.
     *
     * @return void
     */
    public function test_fire_unconfigured(): void {
        $this->resetAfterTest();
        $history = [];
        $this->assertFalse(trigger::fire('app_update', $this->client([], $history)));
        $this->assertCount(0, $history);
    }

    /**
     * A configured trigger POSTs a correctly-signed JSON body and returns true on 2xx.
     *
     * @return void
     */
    public function test_fire_signs_and_posts(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('uuid', 'u-123', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        set_config('domainconfirmed', 1, 'local_testballoon');

        $history = [];
        $ok = trigger::fire('app_update', $this->client([new Response(200)], $history));
        $this->assertTrue($ok);
        $this->assertCount(1, $history);

        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertStringEndsWith('/api/public/companion/trigger', (string) $request->getUri());

        $body = (string) $request->getBody();
        $payload = json_decode($body, true);
        $this->assertSame('app_update', $payload['reason']);
        $this->assertSame(hash('sha256', 'u-123'), $payload['pid']);
        $this->assertSame($CFG->wwwroot, $payload['wwwroot']);

        // Signature is an HMAC over the raw body with the trigger subkey — never the raw UUID.
        $subkey = hash_hmac('sha256', 'tb-trigger-v1', 'u-123');
        $expected = 'sha256=' . hash_hmac('sha256', $body, $subkey);
        $this->assertSame($expected, $request->getHeaderLine('X-TB-Signature'));
    }

    /**
     * A transport failure is swallowed and reported as false.
     *
     * @return void
     */
    public function test_fire_transport_error(): void {
        $this->resetAfterTest();
        set_config('uuid', 'u-123', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        set_config('domainconfirmed', 1, 'local_testballoon');

        $history = [];
        $client = $this->client(
            [new ConnectException('down', new Request('POST', 'https://sqa.example.test'))],
            $history
        );
        $this->assertFalse(trigger::fire('app_update', $client));
    }
}
