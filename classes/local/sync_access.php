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
 * The one place the source-site functions find a course and confirm the caller may sync it.
 *
 * A course the account may not sync is reported exactly as one that does not exist. Otherwise a token scoped to one category
 * could ask, one id at a time, which courses and activities exist elsewhere on the site.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sync_access {
    /**
     * The course, if it exists and the caller holds the sync permission in it.
     *
     * @param int $courseid
     * @param string $error language string used for both "no such course" and "not allowed"
     * @return \stdClass the course record
     * @throws \moodle_exception
     */
    public static function course(int $courseid, string $error = 'errorcoursenotfound'): \stdClass {
        global $DB;

        $course = $DB->get_record('course', ['id' => $courseid]);

        if (!$course || !has_capability('block/coursesync:sync', \context_course::instance($course->id))) {
            throw new \moodle_exception($error, 'block_coursesync');
        }

        return $course;
    }

    /**
     * The activity's course module record, if it exists and the caller may sync its course.
     *
     * @param int $cmid
     * @return \stdClass the course_modules record
     * @throws \moodle_exception
     */
    public static function activity(int $cmid): \stdClass {
        global $DB;

        $cm = $DB->get_record('course_modules', ['id' => $cmid]);

        if (!$cm || $cm->deletioninprogress) {
            throw new \moodle_exception('erroractivitynotfound', 'block_coursesync');
        }

        self::course((int) $cm->course, 'erroractivitynotfound');

        return $cm;
    }
}
