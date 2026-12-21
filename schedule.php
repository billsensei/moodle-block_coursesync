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
 * Switch a course's automatic sync on or off, and say how often it runs, and for daily and weekly on what day and at what time.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use block_coursesync\connection;
use block_coursesync\schedule;
use core\output\html_writer;

require_login();

$instanceid = required_param('instanceid', PARAM_INT);
$courseid = required_param('courseid', PARAM_INT);
$frequency = optional_param('frequency', '', PARAM_ALPHA);
$runday = optional_param('runday', 1, PARAM_INT);
$runtime = optional_param('runtime', 180, PARAM_INT);

$course = get_course($courseid);
require_login($course);

$coursecontext = context_course::instance($course->id);

// Switching it on is configuring the block, and every run is this teacher's sync.
require_capability('block/coursesync:configure', $coursecontext);
require_capability('block/coursesync:sync', $coursecontext);

$blockinstance = $DB->get_record('block_instances', ['id' => $instanceid, 'blockname' => 'coursesync'], '*', MUST_EXIST);
$blockcontext = context_block::instance($blockinstance->id);

if ($blockcontext->get_course_context(false)->instanceid != $course->id) {
    throw new moodle_exception('invalidcontext', 'error');
}

$pageurl = new moodle_url('/blocks/coursesync/schedule.php', ['instanceid' => $instanceid, 'courseid' => $courseid]);
$syncurl = new moodle_url('/blocks/coursesync/sync.php', ['instanceid' => $instanceid, 'courseid' => $courseid]);

$PAGE->set_url($pageurl);
$PAGE->set_context($coursecontext);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('scheduletitle', 'block_coursesync'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('pluginname', 'block_coursesync'));
$PAGE->navbar->add(get_string('scheduletitle', 'block_coursesync'));

$allowed = schedule::site_allows();

// Every run is checked as the person who saved the schedule, so ask the same question of them before saving.
$problem = schedule::problem((object) ['userid' => $USER->id, 'blockinstanceid' => $instanceid, 'courseid' => $course->id]);
$refusal = null;

if ($problem !== null) {
    $key = $problem === 'schedulestopenrol' ? 'scheduleneedsenrolment' : $problem;
    $refusal = get_string($key, 'block_coursesync');
}

// Saved before any output, so the redirect is clean.
if ($allowed && $frequency !== '' && data_submitted()) {
    require_sesskey();

    if ($frequency === 'off') {
        schedule::disable($instanceid);
        redirect($pageurl, get_string('schedulesavedoff', 'block_coursesync'), null, \core\output\notification::NOTIFY_SUCCESS);
    }

    // A day or time that is not one of the choices is never saved as if it were.
    if ($runday < 0 || $runday > 6 || $runtime < 0 || $runtime >= DAYSECS / MINSECS) {
        redirect($pageurl, get_string('schedulebadtime', 'block_coursesync'), null, \core\output\notification::NOTIFY_ERROR);
    }

    if (isset(schedule::FREQUENCIES[$frequency]) && connection::is_mapped(connection::get($instanceid))) {
        // Saving what the first run would stop on would only look as if it worked.
        if ($refusal !== null) {
            redirect($pageurl, $refusal, null, \core\output\notification::NOTIFY_ERROR);
        }

        // The day and time are in the time zone of the person saving, who is the one it runs as.
        schedule::enable(
            $instanceid,
            (int) $course->id,
            (int) $USER->id,
            $frequency,
            $runtime,
            $runday,
            core_date::get_user_timezone($USER)
        );
        redirect($pageurl, get_string('schedulesaved', 'block_coursesync'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

$current = schedule::get($instanceid);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('scheduletitle', 'block_coursesync'));

if (!$allowed) {
    echo $OUTPUT->notification(get_string('schedulesiteoff', 'block_coursesync'), 'warning', false);
    echo html_writer::link($syncurl, get_string('synctitle', 'block_coursesync'), ['class' => 'btn btn-secondary']);
    echo $OUTPUT->footer();
    die;
}

if (!connection::is_mapped(connection::get($instanceid))) {
    echo $OUTPUT->notification(get_string('errornotmapped', 'block_coursesync'), 'warning', false);
    echo $OUTPUT->footer();
    die;
}

echo html_writer::tag('p', get_string('scheduleintro', 'block_coursesync'));

if ($current && $current->status === schedule::STATUS_STOPPED) {
    $reason = get_string((string) $current->stopreason, 'block_coursesync');
    echo $OUTPUT->notification(get_string('schedulestopped', 'block_coursesync', $reason), 'error', false);
}

if ($current && $current->status === schedule::STATUS_ACTIVE) {
    $teacher = core_user::get_user($current->userid);
    $next = schedule::next_run($current);
    $rows = [
        [get_string('schedulerunsas', 'block_coursesync'), $teacher ? s(fullname($teacher)) : '-'],
        [
            get_string('schedulelastrun', 'block_coursesync'),
            $current->lastrun ? userdate($current->lastrun) : get_string('schedulenever', 'block_coursesync'),
        ],
        [
            get_string('schedulenextrun', 'block_coursesync'),
            userdate(max($next, time()), '', schedule::has_set_time($current) ? $current->timezone : 99)
                . (schedule::has_set_time($current) ? ' (' . core_date::get_localised_timezone($current->timezone) . ')' : ''),
        ],
    ];
    $table = '';

    foreach ($rows as [$label, $value]) {
        $table .= html_writer::tag('tr', html_writer::tag('th', $label) . html_writer::tag('td', $value));
    }

    echo html_writer::tag('table', html_writer::tag('tbody', $table), ['class' => 'table table-sm w-auto']);
}

if ($refusal !== null) {
    echo $OUTPUT->notification($refusal, 'warning', false);
}

$selected = $current && $current->status === schedule::STATUS_ACTIVE ? $current->frequency : 'off';
$hasset = $current && schedule::has_set_time($current);

if ($current && $current->status === schedule::STATUS_ACTIVE && $selected !== 'hourly' && !$hasset) {
    echo $OUTPUT->notification(get_string('scheduleoldtimetable', 'block_coursesync'), 'info', false);
}

$weekdays = [];

foreach (\core_calendar\type_factory::get_calendar_instance()->get_weekdays() as $index => $weekday) {
    $weekdays[$index] = $weekday['fullname'];
}

// A time of day every quarter of an hour: the task that starts the runs is itself run every 15 minutes.
$times = [];

for ($minutes = 0; $minutes < DAYSECS / MINSECS; $minutes += 15) {
    $times[$minutes] = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

$savedday = $hasset && isset($current->runday) ? (int) $current->runday : 1;
$savedtime = $hasset ? (int) $current->runtime : 180;
$options = [
    'off' => get_string('scheduleoff', 'block_coursesync'),
    'hourly' => get_string('schedulehourly', 'block_coursesync'),
    'daily' => get_string('scheduledaily', 'block_coursesync'),
    'weekly' => get_string('scheduleweekly', 'block_coursesync'),
];

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false), 'class' => 'mb-3']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::tag('label', get_string('schedulefrequency', 'block_coursesync'), ['for' => 'id_frequency', 'class' => 'me-2']);
echo html_writer::select($options, 'frequency', $selected, false, ['id' => 'id_frequency', 'class' => 'me-2']);
echo html_writer::tag('label', get_string('schedulerunday', 'block_coursesync'), ['for' => 'id_runday', 'class' => 'me-2']);
echo html_writer::select($weekdays, 'runday', $savedday, false, ['id' => 'id_runday', 'class' => 'me-2']);
echo html_writer::tag('label', get_string('schedulerunat', 'block_coursesync'), ['for' => 'id_runtime', 'class' => 'me-2']);
echo html_writer::select($times, 'runtime', $savedtime, false, ['id' => 'id_runtime', 'class' => 'me-2']);
echo html_writer::tag('p', get_string('scheduletimehelp', 'block_coursesync', core_date::get_localised_timezone(
    core_date::get_user_timezone($USER)
)), ['class' => 'form-text text-muted mt-2']);
echo html_writer::tag('button', get_string('schedulesave', 'block_coursesync'), ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');
echo html_writer::link($syncurl, get_string('synctitle', 'block_coursesync'), ['class' => 'btn btn-secondary']);

echo $OUTPUT->footer();
