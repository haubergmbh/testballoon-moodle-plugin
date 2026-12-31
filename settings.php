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
 * Admin settings and the preflight status page for local_testballoon.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $category = new admin_category('local_testballoon_cat', get_string('pluginname', 'local_testballoon'));
    $ADMIN->add('localplugins', $category);

    $settings = new admin_settingpage('local_testballoon', get_string('settings', 'local_testballoon'));
    $ADMIN->add('local_testballoon_cat', $settings);

    $settings->add(new admin_setting_heading(
        'local_testballoon/pairinghdr',
        get_string('pairing', 'local_testballoon'),
        get_string('pairing_desc', 'local_testballoon')
    ));

    $settings->add(new admin_setting_configtext(
        'local_testballoon/controlplane_url',
        get_string('controlplaneurl', 'local_testballoon'),
        get_string('controlplaneurl_desc', 'local_testballoon'),
        '',
        PARAM_URL
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'local_testballoon/uuid',
        get_string('uuid', 'local_testballoon'),
        get_string('uuid_desc', 'local_testballoon'),
        ''
    ));

    $settings->add(new \local_testballoon\admin\connection_setting(
        'local_testballoon/connection',
        get_string('connection', 'local_testballoon'),
        '',
        ''
    ));

    $ADMIN->add('local_testballoon_cat', new admin_externalpage(
        'local_testballoon_status',
        get_string('status', 'local_testballoon'),
        new moodle_url('/local/testballoon/status.php'),
        'moodle/site:config'
    ));
}
