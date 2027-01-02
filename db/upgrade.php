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
 * Upgrade steps for local_testballoon.
 *
 * @package    local_testballoon
 * @copyright  2027 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion Version installed so far.
 * @return bool
 */
function xmldb_local_testballoon_upgrade(int $oldversion): bool {
    global $CFG;

    if ($oldversion < 2027010200) {
        // From now on a pairing holds for one address only, so that a copy of this site does not report in its name.
        if (get_config('local_testballoon', 'domainconfirmed')) {
            set_config('paired_site', $CFG->wwwroot, 'local_testballoon');
        }
        upgrade_plugin_savepoint(true, 2027010200, 'local', 'testballoon');
    }

    return true;
}
