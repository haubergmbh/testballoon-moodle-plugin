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

namespace local_testballoon\task;

use local_testballoon\trigger;

/**
 * Scheduled task: fetches the settings, reports the versions and asks for a test run after this Moodle was updated.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_and_trigger extends \core\task\scheduled_task {
    /**
     * Task display name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_check_and_trigger', 'local_testballoon');
    }

    /**
     * On each run: fetch the settings, report the versions and fire once when the version of Moodle has changed.
     *
     * @return void
     */
    public function execute(): void {
        $this->run();
    }

    /**
     * Send the due triggers.
     *
     * @param \core\http_client|null $client Injected for testing.
     * @return void
     */
    public function run(?\core\http_client $client = null): void {
        global $CFG;
        $uuid = trim((string) get_config('local_testballoon', 'uuid'));
        $base = trim((string) get_config('local_testballoon', 'controlplane_url'));
        if ($uuid === '' || $base === '') {
            return;
        }

        // Settings made in the dashboard come first, the rest of this run follows them.
        \local_testballoon\sync::run($client);

        // Versions for the monitoring of the dashboard (only when switched on, after a change or once a day).
        \local_testballoon\versions::sync($client);

        // Core-update trigger: fire once when the core version changed since we last recorded it. The first
        // ever run only records the baseline (no fire), so enabling the plugin doesn't spuriously trigger.
        $current = (string) $CFG->version;
        $last = (string) get_config('local_testballoon', 'last_core_version');
        $coreupdated = \local_testballoon\api::supports('updates')
            && get_config('local_testballoon', 'trigger_on_update') && $last !== '' && $last !== $current;
        // An undelivered trigger leaves the recorded versions untouched, so the next task run repeats it.
        if ($coreupdated && !trigger::fire_with_retry('app_update', $client)) {
            return;
        }
        if ($last !== $current) {
            set_config('last_core_version', $current, 'local_testballoon');
        }
    }
}
