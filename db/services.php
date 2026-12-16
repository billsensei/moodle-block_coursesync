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
 * External service definitions for block_coursesync.
 *
 * Moodle core has no generic activity-export service between sites, so the
 * source site exposes its own. Everything here runs on the SOURCE site; the
 * destination site is only a client.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'block_coursesync_ping' => [
        'classname' => 'block_coursesync\external\ping',
        'methodname' => 'execute',
        'description' => 'Confirms that a destination site can reach this site and is authorised to talk to it.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync',
        'loginrequired' => true,
    ],

    'block_coursesync_get_course' => [
        'classname' => 'block_coursesync\\external\\get_course',
        'methodname' => 'execute',
        'description' => 'Resolves a course id or shortname on this site, so a destination can confirm a mapping.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync',
        'loginrequired' => true,
    ],

    'block_coursesync_get_modified_activities' => [
        'classname' => 'block_coursesync\\external\\get_modified_activities',
        'methodname' => 'execute',
        'description' => 'Lists activity metadata for a course, limited to activities modified after a given time.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync',
        'loginrequired' => true,
    ],

    'block_coursesync_get_course_settings' => [
        'classname' => 'block_coursesync\\external\\get_course_settings',
        'methodname' => 'execute',
        'description' => 'The settings of one course, for copying a whole course.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync',
        'loginrequired' => true,
    ],

    'block_coursesync_get_course_file' => [
        'classname' => 'block_coursesync\\external\\get_course_file',
        'methodname' => 'execute',
        'description' => 'Part of a course description file or the course image.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync',
        'loginrequired' => true,
    ],

    'block_coursesync_get_sections' => [
        'classname' => 'block_coursesync\\external\\get_sections',
        'methodname' => 'execute',
        'description' => 'Lists the ordinary sections of a course, so a destination can place activities in matching ones.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync',
        'loginrequired' => true,
    ],

    'block_coursesync_get_section_file' => [
        'classname' => 'block_coursesync\\external\\get_section_file',
        'methodname' => 'execute',
        'description' => 'Serves one chunk of one file used by a section\'s description.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync',
        'loginrequired' => true,
    ],

    'block_coursesync_get_activity' => [
        'classname' => 'block_coursesync\\external\\get_activity',
        'methodname' => 'execute',
        'description' => 'Returns everything needed to rebuild one activity on another site.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync',
        'loginrequired' => true,
    ],

    'block_coursesync_get_activity_file' => [
        'classname' => 'block_coursesync\\external\\get_activity_file',
        'methodname' => 'execute',
        'description' => 'Serves one chunk of one file belonging to a synced activity.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync',
        'loginrequired' => true,
    ],

    'block_coursesync_get_quiz_attempts' => [
        'classname' => 'block_coursesync\\external\\get_quiz_attempts',
        'methodname' => 'execute',
        'description' => 'Returns students\' finished quiz attempts, as marks per slot, for chosen quizzes, by username.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync, block/coursesync:exportgrades',
        'loginrequired' => true,
    ],

    'block_coursesync_get_grades' => [
        'classname' => 'block_coursesync\\external\\get_grades',
        'methodname' => 'execute',
        'description' => 'Returns students\' gradebook grades for chosen activities, identified by username.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync, block/coursesync:exportgrades',
        'loginrequired' => true,
    ],
    'block_coursesync_get_submissions' => [
        'classname' => 'block_coursesync\\external\\get_submissions',
        'methodname' => 'execute',
        'description' => 'Describes students\' latest submitted assignment work (text and files), identified by username.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync, block/coursesync:exportsubmissions',
        'loginrequired' => true,
    ],

    'block_coursesync_get_submission_file' => [
        'classname' => 'block_coursesync\\external\\get_submission_file',
        'methodname' => 'execute',
        'description' => 'Serves one chunk of one file from a student\'s latest submitted assignment work.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync, block/coursesync:exportsubmissions',
        'loginrequired' => true,
    ],

    'block_coursesync_get_marks' => [
        'classname' => 'block_coursesync\\external\\get_marks',
        'methodname' => 'execute',
        'description' => 'Describes teachers\' marks and written feedback on assignments, identified by student username.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync, block/coursesync:exportmarks',
        'loginrequired' => true,
    ],

    'block_coursesync_get_mark_file' => [
        'classname' => 'block_coursesync\\external\\get_mark_file',
        'methodname' => 'execute',
        'description' => 'Serves one chunk of one file embedded in a teacher\'s comment on a student\'s assignment mark.',
        'type' => 'read',
        'ajax' => false,
        'capabilities' => 'block/coursesync:sync, block/coursesync:exportmarks',
        'loginrequired' => true,
    ],
];

// A pre-built service so an administrator can generate a token without having to
// assemble the function list by hand. It is not enabled by default: the setup
// wizard walks the administrator through switching it on deliberately.
$services = [
    'Course Sync' => [
        'shortname' => 'block_coursesync',
        'functions' => [
            'block_coursesync_ping',
            'block_coursesync_get_course',
            'block_coursesync_get_course_settings',
            'block_coursesync_get_course_file',
            'block_coursesync_get_modified_activities',
            'block_coursesync_get_sections',
            'block_coursesync_get_section_file',
            'block_coursesync_get_activity',
            'block_coursesync_get_activity_file',
            'block_coursesync_get_grades',
            'block_coursesync_get_quiz_attempts',
            'block_coursesync_get_submissions',
            'block_coursesync_get_submission_file',
            'block_coursesync_get_marks',
            'block_coursesync_get_mark_file',
        ],
        'restrictedusers' => 1,
        'enabled' => 0,
        'downloadfiles' => 0,
        'uploadfiles' => 0,
    ],
];
