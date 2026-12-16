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
 * How a background sync is going, and what became of it.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use block_coursesync\history;
use block_coursesync\job;
use block_coursesync\local\pull_counts_table;
use core\output\html_writer;

// Signed in before anything is looked up, so a visitor cannot tell which job numbers exist.
require_login();

$id = required_param('id', PARAM_INT);
$cancel = optional_param('cancel', 0, PARAM_BOOL);

$job = job::get($id);

if (!$job) {
    throw new moodle_exception('errorjobmissing', 'block_coursesync');
}

$course = get_course($job->courseid);
require_login($course);

$coursecontext = context_course::instance($course->id);
require_capability(job::capability_for($job->kind), $coursecontext);

// The block has to be this course's, or the id could be used to look at another's.
$blockinstance = $DB->get_record('block_instances', ['id' => $job->blockinstanceid, 'blockname' => 'coursesync'], '*', MUST_EXIST);
$blockcontext = context_block::instance($blockinstance->id);

if ($blockcontext->get_course_context(false)->instanceid != $course->id) {
    throw new moodle_exception('invalidcontext', 'error');
}

// A waiting job whose person can no longer be run as - suspended since - was thrown away by cron: settle it.
if ($job->status === job::STATUS_QUEUED) {
    job::active_for((int) $job->blockinstanceid);
    $job = job::get($id);
}

$pageurl = new moodle_url('/blocks/coursesync/job.php', ['id' => $job->id]);
$courseurl = new moodle_url('/course/view.php', ['id' => $course->id]);
$params = ['instanceid' => $job->blockinstanceid, 'courseid' => $course->id];

if ($cancel) {
    require_sesskey();
    job::cancel($job->id);
    redirect($pageurl);
}

$PAGE->set_url($pageurl);
$PAGE->set_context($coursecontext);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('jobtitle', 'block_coursesync'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('pluginname', 'block_coursesync'));
$PAGE->navbar->add(get_string('jobtitle', 'block_coursesync'));

$waiting = $job->status === job::STATUS_QUEUED;
$running = $job->status === job::STATUS_RUNNING && !job::is_stale($job);
$stopped = $job->status === job::STATUS_RUNNING && job::is_stale($job);

if ($waiting || $running) {
    // The page looks again by itself while there is something to wait for.
    header('Refresh: 5');
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('jobtitle', 'block_coursesync'));
echo html_writer::tag('p', get_string('jobkind' . $job->kind, 'block_coursesync'), ['class' => 'text-muted']);

$cancelform = function () use ($job, $pageurl): string {
    return html_writer::tag('form', html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $job->id])
        . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'cancel', 'value' => 1])
        . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()])
        . html_writer::tag(
            'button',
            get_string('jobcancel', 'block_coursesync'),
            ['type' => 'submit', 'class' => 'btn btn-secondary']
        ), [
        'method' => 'post',
        'action' => $pageurl->out(false),
        'class' => 'mt-3',
    ]);
};

if ($waiting) {
    echo $OUTPUT->notification(get_string('jobqueued', 'block_coursesync', userdate($job->timecreated)), 'info', false);

    if (!job::cron_alive() || $job->timecreated < time() - job::WAIT_LONG) {
        echo $OUTPUT->notification(get_string('jobwaitinglong', 'block_coursesync'), 'warning', false);
        echo $cancelform();
    }
} else if ($running) {
    echo $OUTPUT->notification(get_string('jobrunning', 'block_coursesync', userdate($job->timestarted)), 'info', false);

    if ($job->progresstotal > 0) {
        $percent = (int) round(100 * $job->progressdone / $job->progresstotal);
        echo html_writer::div(
            html_writer::div('', 'progress-bar', [
                'role' => 'progressbar', 'style' => 'width: ' . $percent . '%',
                'aria-valuenow' => $percent, 'aria-valuemin' => 0, 'aria-valuemax' => 100,
            ]),
            'progress mb-2'
        );
        echo html_writer::tag('p', get_string('jobprogress', 'block_coursesync', (object) [
            'done' => (int) $job->progressdone,
            'total' => (int) $job->progresstotal,
            'name' => s((string) $job->progressname),
        ]));
    }
} else if ($stopped) {
    echo $OUTPUT->notification(get_string('errorjobstopped', 'block_coursesync'), 'warning', false);
    echo $cancelform();
} else if ($job->status === job::STATUS_FAILED) {
    $key = $job->errorkey && get_string_manager()->string_exists($job->errorkey, 'block_coursesync')
        ? $job->errorkey : 'errorjobcrashed';
    echo $OUTPUT->notification(get_string($key, 'block_coursesync'), 'error', false);
} else {
    // Done: the history row says how it went.
    $run = $job->runid
        ? $DB->get_record('block_coursesync_run', ['id' => $job->runid, 'blockinstanceid' => $job->blockinstanceid])
        : false;

    if (!$run) {
        echo $OUTPUT->notification(get_string('jobdonenorun', 'block_coursesync'), 'info', false);
    } else if ($run->status === history::STATUS_FAILED) {
        $key = $run->errorkey && get_string_manager()->string_exists($run->errorkey, 'block_coursesync')
            ? $run->errorkey : 'errorjobcrashed';
        echo $OUTPUT->notification(get_string($key, 'block_coursesync'), 'error', false);
    } else if ($job->kind !== job::KIND_ACTIVITIES) {
        // A pull: the counts for each activity, as the history shows them. Which students and what grades is not kept,
        // so it is not here; the preview shows what is still to be looked at.
        echo $OUTPUT->notification(get_string('jobdonepull', 'block_coursesync', (object) [
            'written' => (int) $run->pulledcount,
            'conflicts' => (int) $run->conflictcount,
            'skipped' => (int) $run->skippedcount,
        ]), $run->status === history::STATUS_REVIEW ? 'warning' : 'success', false);
        echo pull_counts_table::render(json_decode((string) $run->pulled, true) ?: [], $coursecontext);

        if ($run->status === history::STATUS_REVIEW) {
            echo $OUTPUT->notification(get_string('jobpullreview', 'block_coursesync'), 'info', false);
        }
    } else {
        echo $OUTPUT->notification(get_string('jobdone', 'block_coursesync', (object) [
            'pulled' => (int) $run->pulledcount,
            'conflicts' => (int) $run->conflictcount,
            'skipped' => (int) $run->skippedcount,
            'failed' => (int) $run->failedcount,
        ]), $run->status === history::STATUS_REVIEW ? 'warning' : 'success', false);

        if ($run->status === history::STATUS_REVIEW) {
            echo $OUTPUT->notification(get_string('syncneedsreview', 'block_coursesync'), 'info', false);
        }
    }
}

if ($waiting || $running) {
    echo html_writer::tag('p', get_string('jobrefresh', 'block_coursesync')
        . ' ' . html_writer::link($pageurl, get_string('jobrefreshnow', 'block_coursesync')), ['class' => 'text-muted small']);
}

echo html_writer::link($courseurl, get_string('syncbacktocourse', 'block_coursesync'), ['class' => 'btn btn-primary me-2']);

if (!$waiting && !$running) {
    $pages = [
        history::KIND_GRADES => '/blocks/coursesync/grades.php',
        history::KIND_SUBMISSIONS => '/blocks/coursesync/submissions.php',
        history::KIND_MARKS => '/blocks/coursesync/marks.php',
    ];
    echo html_writer::link(
        new moodle_url($pages[$job->kind] ?? '/blocks/coursesync/preview.php', $params),
        isset($pages[$job->kind]) ? get_string('jobseepull', 'block_coursesync') : get_string('previewchanges', 'block_coursesync'),
        ['class' => 'btn btn-secondary me-2']
    );
    echo html_writer::link(
        new moodle_url('/blocks/coursesync/history.php', $params),
        get_string('historyview', 'block_coursesync'),
        ['class' => 'btn btn-secondary']
    );
}

echo $OUTPUT->footer();
