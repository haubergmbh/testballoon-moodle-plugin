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

namespace local_testballoon\admin;

use local_testballoon\api;

/**
 * Shows the state of the pairing below the address and the code. It is written after both of them, so saving the page pairs.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection_setting extends \admin_setting {
    /**
     * It has no value of its own; anything but null keeps it out of the list of new settings.
     *
     * @return string
     */
    public function get_setting() {
        return '';
    }

    /**
     * Pair with the saved address and code when that is due.
     *
     * @param mixed $data Not used.
     * @return string Empty: the settings themselves are saved in any case.
     */
    public function write_setting($data) {
        $result = api::pair_if_due();
        if ($result) {
            \core\notification::add(
                $result['message'],
                $result['status'] === 'ok' ? \core\notification::SUCCESS : \core\notification::ERROR
            );
        }
        return '';
    }

    /**
     * The state and the way to the dashboard.
     *
     * @param mixed $data Not used.
     * @param string $query Search term to highlight.
     * @return string
     */
    public function output_html($data, $query = '') {
        $paired = api::is_configured() && api::is_domain_confirmed();
        // The hidden field makes this setting part of every saved form.
        $html = \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $this->get_full_name(), 'value' => '1']);
        $state = $paired ? 'check_domain_confirmed' : 'check_domain_pending';
        $html .= \html_writer::tag('p', get_string($state, 'local_testballoon'));
        if ($paired) {
            $html .= api::dashboard_link();
        }
        return format_admin_setting($this, $this->visiblename, $html, $this->description, false, '', null, $query);
    }
}
