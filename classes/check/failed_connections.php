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

use block_coursesync\connection;
use core\check\check;
use core\check\result;

/**
 * Did the last test of any connection fail?
 *
 * Reads only this site's own settings and tables: no request leaves the server and nothing is changed, so it is cheap to
 * show on any admin page.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class failed_connections extends check {
    /**
     * The result. Only a count: which connection, and to where, is on the course's own block.
     *
     * @return result
     */
    public function get_result(): result {
        global $DB;

        if (!$DB->record_exists('block_coursesync_connection', [])) {
            return new result(result::NA, get_string('checkfailed_connections_na', 'block_coursesync'));
        }

        $failed = $DB->count_records('block_coursesync_connection', ['status' => connection::STATUS_ERROR]);

        if (!$failed) {
            return new result(result::OK, get_string('checkfailed_connections_ok', 'block_coursesync'));
        }

        return new result(
            result::WARNING,
            get_string('checkfailed_connections_warning', 'block_coursesync', $failed),
            get_string('checkfailed_connections_warning_details', 'block_coursesync')
        );
    }
}
