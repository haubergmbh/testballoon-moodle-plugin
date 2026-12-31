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

namespace local_testballoon\privacy;

use core_privacy\local\metadata\collection;

/**
 * Unit tests for the privacy provider.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_testballoon\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * The dashboard is named as an external location, every text exists, and no user has data here.
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new collection('local_testballoon'))->get_collection();
        $this->assertCount(1, $items);
        $this->assertInstanceOf(\core_privacy\local\metadata\types\external_location::class, $items[0]);
        $strings = get_string_manager();
        foreach ([$items[0]->get_summary(), ...array_values($items[0]->get_privacy_fields())] as $id) {
            $this->assertTrue($strings->string_exists($id, 'local_testballoon'), $id);
        }
        $this->assertCount(0, provider::get_contexts_for_userid((int) get_admin()->id));
    }
}
