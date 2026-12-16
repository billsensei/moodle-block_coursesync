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

/**
 * Post-installation steps for block_coursesync.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Make the roles that let a manager give a teacher the Course Sync permissions Moodle gives no teacher.
 *
 * Registering the plugin's capabilities, which a role needs to exist first, is done by teacher_roles::install(): the
 * upgrade step needs it too.
 *
 * @return bool
 */
function xmldb_block_coursesync_install() {
    \block_coursesync\local\teacher_roles::install();

    return true;
}
