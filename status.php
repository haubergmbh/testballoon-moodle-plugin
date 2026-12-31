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
 * Preflight status page: traffic-light checks plus a "Pair now" action (operator/admin only).
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_testballoon_status');

$context = context_system::instance();
require_capability('moodle/site:config', $context);

$action = optional_param('action', '', PARAM_ALPHA);

$selfurl = new moodle_url('/local/testballoon/status.php');

if ($action === 'pair') {
    require_sesskey();
    $result = \local_testballoon\api::pair();
    $notifytype = $result['status'] === 'ok' ? \core\output\notification::NOTIFY_SUCCESS
        : \core\output\notification::NOTIFY_ERROR;
    redirect($selfurl, $result['message'], null, $notifytype);
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/testballoon/status.php'));
$PAGE->set_title(get_string('status', 'local_testballoon'));
$PAGE->set_heading(get_string('status', 'local_testballoon'));

$levelbadge = [
    'ok' => 'badge-success',
    'warn' => 'badge-warning',
    'error' => 'badge-danger',
];
$levellabel = [
    'ok' => get_string('level_ok', 'local_testballoon'),
    'warn' => get_string('level_warn', 'local_testballoon'),
    'error' => get_string('level_error', 'local_testballoon'),
];

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('preflight', 'local_testballoon'));

$table = new html_table();
$table->head = [
    get_string('check', 'local_testballoon'),
    get_string('state', 'local_testballoon'),
    get_string('detail', 'local_testballoon'),
];
$table->attributes['class'] = 'generaltable table-responsive';
foreach (\local_testballoon\api::preflight() as $check) {
    $badge = html_writer::span(
        $levellabel[$check['level']],
        'badge ' . ($levelbadge[$check['level']] ?? 'badge-secondary')
    );
    $table->data[] = [s($check['label']), $badge, s($check['detail'])];
}
echo html_writer::table($table);

$pairurl = new moodle_url($selfurl, ['action' => 'pair', 'sesskey' => sesskey()]);
echo html_writer::start_div('d-flex flex-wrap gap-2 align-items-center mb-3');
echo $OUTPUT->single_button($pairurl, get_string('pairnow', 'local_testballoon'), 'post');
if (\local_testballoon\api::is_domain_confirmed()) {
    echo \local_testballoon\api::dashboard_link();
}
echo html_writer::end_div();

echo $OUTPUT->footer();
