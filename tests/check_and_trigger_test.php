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
 * The update trigger: a baseline never fires, and one update starts one run.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_testballoon\task\check_and_trigger
 */
final class check_and_trigger_test extends \advanced_testcase {
    /**
     * Pair the site with a dashboard that takes updates.
     *
     * @param string $core Last recorded core version.
     * @return void
     */
    private function pair(string $core): void {
        $this->resetAfterTest();
        set_config('uuid', 'u-123', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        set_config('domainconfirmed', 1, 'local_testballoon');
        set_config('features', 'updates,versions', 'local_testballoon');
        set_config('trigger_on_update', 1, 'local_testballoon');
        set_config('last_core_version', $core, 'local_testballoon');
    }

    /**
     * The first run only records the version, an update is reported once.
     *
     * @return void
     */
    public function test_one_run_per_update(): void {
        $this->pair('');
        $this->assertSame([], $this->run_task(200));
        set_config('last_core_version', '2020010100', 'local_testballoon');
        $this->assertSame(['app_update'], array_column($this->run_task(200), 'reason'));
        $this->assertSame([], $this->run_task(200));
    }

    /**
     * Nothing is sent while the setting is off or the dashboard does not take updates; the version is recorded all the same.
     *
     * @return void
     */
    public function test_no_trigger_unless_wanted(): void {
        global $CFG;
        foreach (['trigger_on_update' => 0, 'features' => 'versions'] as $name => $value) {
            $this->pair('2020010100');
            set_config($name, $value, 'local_testballoon');
            $this->assertSame([], $this->run_task(200));
            $this->assertSame((string) $CFG->version, get_config('local_testballoon', 'last_core_version'));
        }
    }

    /**
     * Run the task once against a fixed answer of the service.
     *
     * @param int $status HTTP status of the service.
     * @return array<int, array<string, mixed>> Trigger bodies sent.
     */
    private function run_task(int $status): array {
        $history = [];
        $stack = HandlerStack::create(new MockHandler(array_fill(0, 6, new Response($status))));
        $stack->push(Middleware::history($history));
        (new task\check_and_trigger())->run(new \core\http_client(['handler' => $stack]));
        // The task also fetches the settings.
        $sent = array_filter($history, static fn($h) => str_ends_with($h['request']->getUri()->getPath(), '/trigger'));
        return array_map(static fn($h) => json_decode((string) $h['request']->getBody(), true), array_values($sent));
    }

    /**
     * A trigger the service could not take is repeated with the same event id, then settled.
     *
     * @return void
     */
    public function test_undelivered_trigger_is_repeated(): void {
        $this->pair('2020010100');

        $first = $this->run_task(503);
        $second = $this->run_task(200);
        $this->assertSame('app_update', $first[0]['reason']);
        $this->assertSame($first[0]['event_id'], $second[0]['event_id']);
        $this->assertSame([], $this->run_task(200));
    }

    /**
     * A dashboard that took the trigger but could not start a run gets it again.
     *
     * @return void
     */
    public function test_trigger_without_a_run_is_repeated(): void {
        $this->resetAfterTest();
        set_config('uuid', 'u-123', 'local_testballoon');
        set_config('controlplane_url', 'https://sqa.example.test', 'local_testballoon');
        set_config('domainconfirmed', 1, 'local_testballoon');
        $answer = static fn(string $body) => new \core\http_client([
            'handler' => HandlerStack::create(new MockHandler([new Response(200, [], $body)])),
        ]);
        $this->assertFalse(trigger::fire_with_retry('app_update', $answer('{"accepted": false}')));
        $this->assertTrue(trigger::fire_with_retry('app_update', $answer('{"accepted": true}')));
        $this->assertTrue(trigger::fire_with_retry('app_update', $answer('')));
    }

    /**
     * After the last attempt the trigger is dropped.
     *
     * @return void
     */
    public function test_repeats_are_limited(): void {
        $this->pair('2020010100');

        for ($i = 0; $i < trigger::MAX_ATTEMPTS; $i++) {
            $this->assertCount(1, $this->run_task(503));
        }
        $this->assertSame([], $this->run_task(503));
    }
}
