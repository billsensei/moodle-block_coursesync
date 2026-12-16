<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace block_coursesync\check;

use block_coursesync\remote_url;
use core\check\check;
use core\check\result;

/**
 * Are the switches meant for test sites on?
 *
 * Reads only this site's own settings and tables: no request leaves the server and nothing is changed, so it is cheap to
 * show on any admin page.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class testing_flags extends check {
    /**
     * Which of the config.php switches are on.
     *
     * @return string[] the names of the switches
     */
    public static function switched_on(): array {
        $on = [];

        if (remote_url::http_enabled()) {
            $on[] = remote_url::ALLOW_HTTP_FLAG;
        }

        if (remote_url::private_addresses_allowed()) {
            $on[] = remote_url::ALLOW_PRIVATE_FLAG;
        }

        return $on;
    }

    /**
     * The result.
     *
     * @return result
     */
    public function get_result(): result {
        $on = self::switched_on();

        if (!$on) {
            return new result(result::OK, get_string('checktesting_flags_ok', 'block_coursesync'));
        }

        return new result(
            result::WARNING,
            get_string('checktesting_flags_warning', 'block_coursesync'),
            get_string('checktesting_flags_warning_details', 'block_coursesync', implode(', ', $on))
        );
    }
}
