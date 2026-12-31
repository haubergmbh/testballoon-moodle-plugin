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

/**
 * English strings for local_testballoon.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['check'] = 'Check';
$string['check_configured'] = 'Configuration';
$string['check_configured_missing'] = 'Enter the pairing code and the dashboard address in the settings.';
$string['check_configured_ok'] = 'Pairing code and dashboard address are set.';
$string['check_domain'] = 'Domain confirmed';
$string['check_domain_confirmed'] = 'This domain is paired with your dashboard.';
$string['check_domain_pending'] = 'Not paired yet. Enter the address and the code and save.';
$string['check_identity'] = 'Pairing ID';
$string['check_identity_none'] = 'No pairing code entered yet.';
$string['check_settings_dashboard'] = 'Set in the dashboard, last fetched: {$a}';
$string['check_settings_local'] = 'The settings could not be fetched from the dashboard yet.';
$string['check_versions_pending'] = 'Not sent yet. This happens with the next cron run after pairing.';
$string['check_versions_sent'] = 'Last sent: {$a}';
$string['connection'] = 'Connection';
$string['controlplaneurl'] = 'Dashboard address';
$string['controlplaneurl_desc'] = 'The address of your TestBalloon dashboard, as shown there next to the pairing code.';
$string['detail'] = 'Detail';
$string['level_error'] = 'Problem';
$string['level_ok'] = 'OK';
$string['level_warn'] = 'Action needed';
$string['pairing'] = 'Pairing';
$string['pairing_desc'] = 'Connect this Moodle to your TestBalloon dashboard. Create a pairing code there under “General settings”, enter it here together with the dashboard address and save. Everything else, such as test runs after an update, is then set in the dashboard.';
$string['pairnow'] = 'Pair now';
$string['pluginname'] = 'TestBalloon';
$string['preflight'] = 'Preflight checks';
$string['privacy:metadata:dashboard'] = 'The TestBalloon plugin sends information about this site to the TestBalloon dashboard that an administrator has paired it with. None of it is about users.';
$string['privacy:metadata:dashboard:versions'] = 'The version of Moodle and the names and versions of the additional plugins, if the version check is switched on.';
$string['privacy:metadata:dashboard:wwwroot'] = 'The address of this site and the version of this plugin.';
$string['settings'] = 'Settings';
$string['state'] = 'State';
$string['status'] = 'Status';
$string['status_confirmed'] = 'This Moodle is paired with your TestBalloon dashboard.';
$string['status_notconfigured'] = 'Enter the pairing code and the dashboard address first.';
$string['status_rejected'] = 'The dashboard did not confirm the pairing. Check the pairing code and whether it was created for this domain.';
$string['status_unreachable'] = 'The dashboard could not be reached. Check the dashboard address and try again.';
$string['task_check_and_trigger'] = 'Settings, versions and updates for the TestBalloon dashboard';
$string['to_dashboard'] = 'Open dashboard';
$string['uuid'] = 'Pairing code';
$string['uuid_desc'] = 'The code from your TestBalloon dashboard. It is shown there only once. Treat it like a password.';
$string['versions'] = 'Version check';
