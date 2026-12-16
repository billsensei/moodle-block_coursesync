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

use block_coursesync\local\teacher_roles as roles;
use core\check\check;
use core\check\result;

/**
 * Are the two teacher roles there, and may managers hand them out?
 *
 * Reads only this site's own settings and tables: no request leaves the server and nothing is changed, so it is cheap to
 * show on any admin page.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teacher_roles extends check {
    /**
     * The result.
     *
     * @return result
     */
    public function get_result(): result {
        $problems = roles::problems();

        if (!$problems) {
            return new result(result::OK, get_string('checkteacher_roles_ok', 'block_coursesync'));
        }

        return new result(
            result::WARNING,
            get_string('checkteacher_roles_warning', 'block_coursesync'),
            get_string('checkteacher_roles_warning_details', 'block_coursesync', implode(', ', $problems))
        );
    }
}
