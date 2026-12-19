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
 * Copy a whole course of the source site into a new course here.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use block_coursesync\connection;
use block_coursesync\course_copy;
use block_coursesync\form\copy_course_form;
use block_coursesync\job;
use block_coursesync\local\long_run;
use block_coursesync\syncer;

require_login();

$instanceid = required_param('instanceid', PARAM_INT);
$courseid = required_param('courseid', PARAM_INT);

$course = get_course($courseid);
require_login($course);

$coursecontext = context_course::instance($course->id);
require_capability('block/coursesync:configure', $coursecontext);

$blockinstance = $DB->get_record('block_instances', ['id' => $instanceid, 'blockname' => 'coursesync'], '*', MUST_EXIST);

if (context_block::instance($blockinstance->id)->get_course_context(false)->instanceid != $course->id) {
    throw new moodle_exception('invalidcontext', 'error');
}

$params = ['instanceid' => $instanceid, 'courseid' => $course->id];
$pageurl = new moodle_url('/blocks/coursesync/copycourse.php', $params);
$syncurl = new moodle_url('/blocks/coursesync/sync.php', $params);

$PAGE->set_url($pageurl);
$PAGE->set_context($coursecontext);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('copycourse', 'block_coursesync'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('pluginname', 'block_coursesync'));
$PAGE->navbar->add(get_string('copycourse', 'block_coursesync'));

$categories = course_copy::categories();
$mapped = connection::is_mapped(connection::get($instanceid));
$form = null;
$error = null;

if ($categories && $mapped) {
    $form = new copy_course_form($pageurl, $params + ['categories' => $categories]);

    if ($form->is_cancelled()) {
        redirect($syncurl);
    }

    // Done before any output, so the redirect afterwards is clean. get_data() checks the sesskey.
    if (($data = $form->get_data()) && isset($categories[$data->category])) {
        core_php_time_limit::raise();
        $result = course_copy::create(
            $instanceid,
            (int) $course->id,
            $data->remotecourse,
            (int) $data->category,
            (string) $data->fullname,
            (string) $data->shortname
        );

        if (!$result->success) {
            $error = get_string($result->errorkey, 'block_coursesync');
        } else {
            foreach ($result->notes as $note) {
                \core\notification::warning(get_string($note, 'block_coursesync'));
            }

            $newurl = new moodle_url('/course/view.php', ['id' => $result->courseid]);
            $newcontext = context_course::instance($result->courseid);

            // The copying is an ordinary sync of the new block, by the same person, under the same checks.
            if (!has_capability('block/coursesync:sync', $newcontext)) {
                $message = get_string('copycoursenosync', 'block_coursesync');
                redirect($newurl, $message, null, \core\output\notification::NOTIFY_WARNING);
            }

            if (job::available()) {
                $queued = job::queue_activities(
                    $result->blockinstanceid,
                    $result->courseid,
                    (int) $USER->id,
                    null,
                    [],
                    true,
                    $result->newsitems
                );
                job::go_to($queued, $result->blockinstanceid, $newurl);
            }

            \core\notification::success(get_string('copycoursedone', 'block_coursesync'));
            long_run::begin();
            $run = syncer::run($result->blockinstanceid, $result->courseid, true, null, null, null, true);

            if ($run->is_clean()) {
                course_copy::finish_announcements($result->courseid, $result->newsitems);
            } else if ($result->newsitems > 0) {
                \core\notification::warning(get_string('copycoursenewsitems', 'block_coursesync'));
            }

            redirect(new moodle_url('/blocks/coursesync/history.php', [
                'instanceid' => $result->blockinstanceid,
                'courseid' => $result->courseid,
            ]));
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('copycourse', 'block_coursesync'));

if (!$mapped) {
    echo $OUTPUT->notification(get_string('errornotmapped', 'block_coursesync'), 'warning', false);
} else if (!$categories) {
    echo $OUTPUT->notification(get_string('copycoursenocategory', 'block_coursesync'), 'warning', false);
} else {
    if ($error !== null) {
        echo $OUTPUT->notification($error, 'error', false);
    }

    echo html_writer::tag('p', get_string('copycourseintro', 'block_coursesync'));
    $form->display();
}

echo $OUTPUT->footer();
