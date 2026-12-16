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
 * Which of a course's settings travel when a whole course is copied, shared by both ends.
 *
 * A short list on purpose. Left behind: the ID number, the category, visibility (a copy starts hidden), enrolment
 * methods, groups, the upload size limit and anything that names a person.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_settings {
    /** @var string[] Whole-number settings, by their column in the course table. */
    public const NUMBERS = [
        'startdate', 'enddate', 'showgrades', 'showreports', 'newsitems', 'groupmode', 'groupmodeforce',
        'showactivitydates', 'showcompletionconditions', 'enablecompletion',
    ];

    /** @var string[] The file areas of a course that travel: the description's files and the course image. */
    public const AREAS = ['summary', 'overviewfiles'];
}
