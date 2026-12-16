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

use block_coursesync\job;
use core\check\check;
use core\check\result;

/**
 * Is cron running, for the features that need it?
 *
 * Reads only this site's own settings and tables: no request leaves the server and nothing is changed, so it is cheap to
 * show on any admin page.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cron extends check {
    /**
     * The result.
     *
     * @return result
     */
    public function get_result(): result {
        $needed = get_config('block_coursesync', 'runinbackground') || get_config('block_coursesync', 'allowscheduledsync');

        if (!$needed) {
            return new result(result::NA, get_string('checkcron_na', 'block_coursesync'));
        }

        if (job::cron_alive()) {
            return new result(result::OK, get_string('checkcron_ok', 'block_coursesync'));
        }

        return new result(
            result::WARNING,
            get_string('checkcron_warning', 'block_coursesync'),
            get_string('checkcron_warning_details', 'block_coursesync')
        );
    }
}
