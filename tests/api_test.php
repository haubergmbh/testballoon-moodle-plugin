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
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Exception\ConnectException;

/**
 * Unit tests for the TestBalloon companion API (config, origin proof, pairing, preflight).
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_testballoon\api
 */
final class api_test extends \advanced_testcase {
    /**
     * A mocked http client that replays the given queued responses/exceptions.
     *
     * @param array $queue Queued Response/Throwable items for the MockHandler.
     * @return \core\http_client
     */
    private function mock_client(array $queue): \core\http_client {
        $stack = HandlerStack::create(new MockHandler($queue));
        return new \core\http_client(['handler' => $stack]);
    }

    /**
     * The origin proof is a UUID-keyed HMAC of the nonce, and empty when unpaired or nonce-less.
     *
     * @return void
     */
    public function test_challenge_response(): void {
        $this->resetAfterTest();

        $this->assertSame('', api::challenge_response('abc'), 'unpaired must not produce a proof');

        set_config('uuid', 'secret-uuid-1234', 'local_testballoon');
        $expected = hash_hmac('sha256', 'nonce42', 'secret-uuid-1234');
        $this->assertSame($expected, api::challenge_response('nonce42'));
        $this->assertSame('', api::challenge_response(''), 'empty nonce must not produce a proof');
    }

    /**
     * The pairing id is SHA256(uuid) and empty when unpaired — it never equals the UUID itself.
     *
     * @return void
     */
    public function test_pairing_id(): void {
        $this->resetAfterTest();
        $this->assertSame('', api::pairing_id());

        set_config('uuid', 'secret-uuid-1234', 'local_testballoon');
        $this->assertSame(hash('sha256', 'secret-uuid-1234'), api::pairing_id());
        $this->assertNotSame('secret-uuid-1234', api::pairing_id());
    }

    /**
     * is_configured() needs both the pairing code and the dashboard address.
     *
     * @return void
     */
    public function test_is_configured(): void {
        $this->resetAfterTest();
        $this->assertFalse(api::is_configured());

        set_config('uuid', 'u', 'local_testballoon');
        $this->assertFalse(api::is_configured());

        set_config('controlplane_url', 'https://sqa.example.test/', 'local_testballoon');
        $this->assertTrue(api::is_configured());
        $this->assertSame('https://sqa.example.test', api::controlplane_url(), 'trailing slash trimmed');
    }

    /**
     * A confirming answer of the dashboard marks the domain confirmed.
     *
     * @return void
     */
    public function test_pair_confirmed(): void {
        $this->resetAfterTest();
        set_config('uuid', 'u', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');

        $client = $this->mock_client([
            new Response(200, [], json_encode(['nonce' => 'srv-nonce-1'])),
            new Response(200, [], json_encode(['confirmed' => true, 'proof' => 'abc123', 'features' => ['versions']])),
        ]);
        $this->assertFalse(api::supports('versions'));
        $result = api::pair($client);

        $this->assertSame('ok', $result['status']);
        $this->assertFalse(api::supports('trigger'));
        $this->assertTrue(api::supports('versions'));
        $this->assertTrue(api::is_domain_confirmed());
        $this->assertSame('abc123', api::domain_proof());
    }

    /**
     * An empty/absent nonce from step 1 is a clean rejection (step 2 never runs).
     *
     * @return void
     */
    public function test_pair_no_nonce(): void {
        $this->resetAfterTest();
        set_config('uuid', 'u', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');

        $client = $this->mock_client([new Response(200, [], json_encode(['nonce' => '']))]);
        $result = api::pair($client);

        $this->assertSame('error', $result['status']);
        $this->assertFalse(api::is_domain_confirmed());
    }

    /**
     * A non-confirming response leaves the domain unconfirmed.
     *
     * @return void
     */
    public function test_pair_rejected(): void {
        $this->resetAfterTest();
        set_config('uuid', 'u', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        set_config('domainconfirmed', 1, 'local_testballoon');

        $client = $this->mock_client([
            new Response(200, [], json_encode(['nonce' => 'srv-nonce-2'])),
            new Response(200, [], json_encode(['confirmed' => false])),
        ]);
        $result = api::pair($client);

        $this->assertSame('error', $result['status']);
        $this->assertFalse(api::is_domain_confirmed(), 'a rejection must clear a stale confirmation');
        $this->assertSame('', api::domain_proof());
    }

    /**
     * A transport failure is reported as unreachable, not fatal, and leaves the domain unconfirmed.
     *
     * @return void
     */
    public function test_pair_unreachable(): void {
        $this->resetAfterTest();
        set_config('uuid', 'u', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');

        $client = $this->mock_client([
            new ConnectException('down', new Request('POST', 'https://sqa.example.test/pair')),
        ]);
        $result = api::pair($client);

        $this->assertSame('error', $result['status']);
        $this->assertFalse(api::is_domain_confirmed());
    }

    /**
     * Pairing refuses cleanly when not configured (no client call attempted).
     *
     * @return void
     */
    public function test_pair_notconfigured(): void {
        $this->resetAfterTest();
        $result = api::pair($this->mock_client([]));
        $this->assertSame('error', $result['status']);
    }

    /**
     * Preflight reflects the configuration/confirmation state via traffic-light levels.
     *
     * @return void
     */
    public function test_preflight_levels(): void {
        $this->resetAfterTest();

        $bykey = fn(array $checks): array => array_column($checks, 'level', 'key');

        $levels = $bykey(api::preflight());
        $this->assertSame('error', $levels['configured']);
        $this->assertSame('warn', $levels['domain']);

        set_config('uuid', 'u', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        set_config('domainconfirmed', 1, 'local_testballoon');

        $levels = $bykey(api::preflight());
        $this->assertSame('ok', $levels['configured']);
        $this->assertSame('ok', $levels['domain']);
        $this->assertSame('ok', $levels['identity']);
    }

    /**
     * Saving pairs with a changed address or code and after a failure, but not again without a reason.
     *
     * @return void
     */
    public function test_pair_on_save(): void {
        $this->resetAfterTest();
        $confirming = fn() => $this->mock_client([
            new Response(200, [], json_encode(['nonce' => 'n'])),
            new Response(200, [], json_encode(['confirmed' => true, 'proof' => 'abc', 'features' => ['versions']])),
            new Response(404),
        ]);
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        $this->assertNull(api::pair_if_due($this->mock_client([])), 'no code yet');
        set_config('uuid', 'u', 'local_testballoon');
        $this->assertSame('ok', api::pair_if_due($confirming())['status']);
        $this->assertNull(api::pair_if_due($this->mock_client([])));

        set_config('uuid', 'other', 'local_testballoon');
        $this->assertSame('error', api::pair_if_due($this->mock_client([new Response(404)]))['status']);
        $this->assertFalse(api::is_domain_confirmed());
        $this->assertSame('ok', api::pair_if_due($confirming())['status'], 'saving again repeats a failed attempt');

        set_config('uuid', '', 'local_testballoon');
        $this->assertNull(api::pair_if_due($this->mock_client([])));
        $this->assertFalse(api::is_domain_confirmed());
    }

    /**
     * A new Moodle shows two fields and the state; the rest appears when the paired dashboard needs it.
     *
     * @return void
     */
    public function test_settings_page(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $names = static fn(): array => array_values(array_filter(
            array_keys((array) admin_get_root(true)->locate('local_testballoon')->settings),
            static fn(string $name): bool => !str_ends_with($name, 'hdr')
        ));
        $pairing = ['controlplane_url', 'uuid', 'connection'];
        $strip = static fn(array $found): array => array_map(static fn($n) => str_replace('local_testballoon', '', $n), $found);
        $this->assertSame($pairing, $strip($names()));

        set_config('uuid', 'u', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        set_config('domainconfirmed', 1, 'local_testballoon');
        set_config('sync_rev', 1, 'local_testballoon');
        set_config('sync_target', api::pairing_fingerprint(), 'local_testballoon');
        set_config('features', 'updates,versions', 'local_testballoon');
        $this->assertSame($pairing, $strip($names()));
        $page = admin_get_root(true)->locate('local_testballoon')->output_html();
        $this->assertStringContainsString('href="https://sqa.example.test"', $page);
    }

    /**
     * Right after the installation the pairing is a new setting as well, so saving that page pairs. Later it is not.
     *
     * @return void
     */
    public function test_pairing_on_new_settings_page(): void {
        $this->resetAfterTest();
        $setting = new \local_testballoon\admin\connection_setting('local_testballoon/connection', 'Connection', '', '');

        unset_config('uuid', 'local_testballoon');
        $this->assertNull($setting->get_setting());

        set_config('uuid', '', 'local_testballoon');
        $this->assertSame('', $setting->get_setting());
    }

    /**
     * Each reason for a failed pairing has its own message, and only a refusal ends a pairing that worked.
     *
     * @return void
     */
    public function test_pair_failures(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('uuid', 'u', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        $nonce = new Response(200, [], json_encode(['nonce' => 'n']));
        $paired = function (): void {
            set_config('domainconfirmed', 1, 'local_testballoon');
            set_config('paired_site', $GLOBALS['CFG']->wwwroot, 'local_testballoon');
            set_config('paired_for', api::pairing_fingerprint(), 'local_testballoon');
        };
        $cases = [
            ['unknowncode', '', false, [new Response(404, [], '{"error": "rejected"}')]],
            ['wrongdomain', $CFG->wwwroot, false, [$nonce, new Response(403, [], '{"error": "wrong domain"}')]],
            ['rejected', '', false, [$nonce, new Response(403, [], '{"error": "rejected"}')]],
            ['nodashboard', '', true, [new Response(404, [], '404 page not found')]],
            ['unreachable', '', true, [new Response(502)]],
            ['unreachable', '', true, [$nonce, new Response(503)]],
        ];
        foreach ($cases as [$reason, $a, $kept, $queue]) {
            $paired();
            $result = api::pair($this->mock_client($queue));
            $this->assertSame('error', $result['status'], $reason);
            $this->assertSame(get_string('status_' . $reason, 'local_testballoon', $a), $result['message']);
            $this->assertSame($kept, api::is_domain_confirmed(), $reason);
        }

        // Another address was never confirmed, so nothing is kept.
        $paired();
        set_config('controlplane_url', 'https://other.example.test', 'local_testballoon');
        api::pair($this->mock_client([new Response(502)]));
        $this->assertFalse(api::is_domain_confirmed());
    }

    /**
     * An address Moodle itself blocks is named as such, without a request.
     *
     * @return void
     */
    public function test_pair_blocked(): void {
        $this->resetAfterTest();
        set_config('uuid', 'u', 'local_testballoon');
        set_config('controlplane_url', 'http://127.0.0.1:8080', 'local_testballoon');
        set_config('curlsecurityblockedhosts', '127.0.0.0/8');
        $this->assertSame(get_string('status_blocked', 'local_testballoon'), api::pair()['message']);
        $this->resetDebugging();
    }

    /**
     * A copy of a paired site at another address is not paired and proves nothing.
     *
     * @return void
     */
    public function test_copy_is_not_paired(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('uuid', 'u', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        $this->assertSame('ok', api::pair($this->mock_client([
            new Response(200, [], json_encode(['nonce' => 'n'])),
            new Response(200, [], json_encode(['confirmed' => true, 'proof' => 'abc'])),
            new Response(404),
        ]))['status']);
        $original = $CFG->wwwroot;
        $CFG->wwwroot = 'https://copy.example.test';
        $this->assertFalse(api::is_domain_confirmed());
        $this->assertSame('', api::domain_proof());
        $this->assertStringContainsString($original, api::pairing_state());
        $this->assertFalse(trigger::fire('app_update', $this->mock_client([new Response(200)])));
        $CFG->wwwroot = $original;
        $this->assertTrue(api::is_domain_confirmed());
    }

    /**
     * Only scheme, host and port of the entered address count.
     *
     * @return void
     */
    public function test_dashboard_address(): void {
        $this->resetAfterTest();
        foreach (
            [
                '' => '',
                'dash.example.test' => 'https://dash.example.test',
                ' https://Dash.example.test/settings?x=1#y ' => 'https://dash.example.test',
                'http://10.0.0.5:8080/' => 'http://10.0.0.5:8080',
                'dash.example.test:8443/qa' => 'https://dash.example.test:8443',
            ] as $entered => $address
        ) {
            set_config('controlplane_url', $entered, 'local_testballoon');
            $this->assertSame($address, api::controlplane_url());
        }
    }

    /**
     * The status shows a pairing the dashboard no longer knows.
     *
     * @return void
     */
    public function test_refused_pairing_is_shown(): void {
        $this->resetAfterTest();
        set_config('uuid', 'u', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        set_config('domainconfirmed', 1, 'local_testballoon');
        $level = static fn(string $key): string => array_column(api::preflight(), 'level', 'key')[$key];
        $this->assertSame('ok', $level('domain'));
        $this->assertFalse(sync::run($this->mock_client([new Response(403, [], '{"error": "rejected"}')])));
        $this->assertSame('error', $level('domain'));
        $this->assertTrue(api::is_domain_confirmed(), 'the domain proof stays');
    }
}
