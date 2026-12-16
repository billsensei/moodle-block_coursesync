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

namespace block_coursesync\local;

/**
 * The checks of the Course Sync checklist, in the order they are shown.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class checklist {
    /**
     * Every check.
     *
     * @return \core\check\check[]
     */
    public static function checks(): array {
        return [
            new \block_coursesync\check\encryption_key(),
            new \block_coursesync\check\failed_connections(),
            new \block_coursesync\check\outgoing_ports(),
            new \block_coursesync\check\cron(),
            new \block_coursesync\check\source_site(),
            new \block_coursesync\check\teacher_roles(),
            new \block_coursesync\check\testing_flags(),
        ];
    }
}
