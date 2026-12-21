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
 * Pulls activities from the mapped remote course, as the teacher chooses.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use block_coursesync\activity;
use block_coursesync\connection;
use block_coursesync\course_copy;
use block_coursesync\job;
use block_coursesync\schedule;
use block_coursesync\local\handler\handler_registry;
use block_coursesync\local\long_run;
use block_coursesync\sync_result;
use block_coursesync\syncer;
use core\output\html_writer;

$instanceid = required_param('instanceid', PARAM_INT);
$courseid = required_param('courseid', PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$chosen = optional_param_array('cmids', [], PARAM_INT);
$questionsonly = optional_param_array('questionsonly', [], PARAM_INT);
$updatesections = optional_param('updatesections', 0, PARAM_BOOL);

$course = get_course($courseid);
require_login($course);

$coursecontext = context_course::instance($course->id);
require_capability('block/coursesync:sync', $coursecontext);

$blockinstance = $DB->get_record('block_instances', ['id' => $instanceid, 'blockname' => 'coursesync'], '*', MUST_EXIST);
$blockcontext = context_block::instance($blockinstance->id);

if ($blockcontext->get_course_context(false)->instanceid != $course->id) {
    throw new moodle_exception('invalidcontext', 'error');
}

$pageurl = new moodle_url('/blocks/coursesync/sync.php', [
    'instanceid' => $instanceid,
    'courseid' => $courseid,
]);
$courseurl = new moodle_url('/course/view.php', ['id' => $course->id]);
$previewurl = new moodle_url('/blocks/coursesync/preview.php', [
    'instanceid' => $instanceid,
    'courseid' => $courseid,
]);

$PAGE->set_url($pageurl);
$PAGE->set_context($coursecontext);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('synctitle', 'block_coursesync'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('pluginname', 'block_coursesync'));
$PAGE->navbar->add(get_string('synctitle', 'block_coursesync'));

$record = connection::get($instanceid);

// A run already waiting or running for this block is shown, rather than another
// being offered: the ticks it holds were chosen against an earlier list.
$waiting = job::active_for($instanceid);

if ($waiting) {
    redirect(new moodle_url('/blocks/coursesync/job.php', ['id' => $waiting->id]));
}

// In the background, when the site has that on and cron is running: the page
// records what was ticked and shows how it is going. Otherwise it runs here.
// Before any output, so the redirect is clean.
if ($confirm && connection::is_mapped($record) && job::available()) {
    require_sesskey();
    $queued = job::queue_activities($instanceid, $course->id, (int) $USER->id, $chosen, $questionsonly, (bool) $updatesections);

    if ($queued) {
        redirect(new moodle_url('/blocks/coursesync/job.php', ['id' => $queued->id]));
    }

    // Refused: another run got there first. Never run it here as well - cron would run the queued one too, and the
    // same ticks would be acted on twice. Back to this page, which shows the one that is waiting.
    redirect(new moodle_url('/blocks/coursesync/sync.php', ['instanceid' => $instanceid, 'courseid' => $course->id]));
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('synctitle', 'block_coursesync'));

// Buttons for the two things that start from here, when they apply: copying a whole course of the source into a new
// one, for those who may; and switching on an automatic sync, when the site allows one and the person may configure.
$buttons = [];

if (course_copy::can_start($coursecontext)) {
    $buttons[] = html_writer::link(
        new moodle_url('/blocks/coursesync/copycourse.php', ['instanceid' => $instanceid, 'courseid' => $courseid]),
        get_string('copycourse', 'block_coursesync'),
        ['class' => 'btn btn-secondary']
    );
}

if (schedule::site_allows() && has_capability('block/coursesync:configure', $coursecontext)) {
    $buttons[] = html_writer::link(
        new moodle_url('/blocks/coursesync/schedule.php', ['instanceid' => $instanceid, 'courseid' => $courseid]),
        get_string('scheduletitle', 'block_coursesync'),
        ['class' => 'btn btn-secondary']
    );
}

if ($buttons) {
    echo html_writer::div(implode('', $buttons), 'd-flex flex-wrap gap-2 mb-3');
}

if (!connection::is_mapped($record)) {
    if (has_capability('block/coursesync:configure', $coursecontext)) {
        echo $OUTPUT->notification(get_string('errornotmapped', 'block_coursesync'), 'warning', false);
        echo html_writer::link(
            new moodle_url('/blocks/coursesync/setup.php', ['instanceid' => $instanceid, 'courseid' => $courseid]),
            get_string('setupmanage', 'block_coursesync'),
            ['class' => 'btn btn-primary']
        );
    } else {
        echo $OUTPUT->notification(get_string('errornotmappedaskmanager', 'block_coursesync'), 'warning', false);
    }
    echo $OUTPUT->footer();
    die;
}

if (!$confirm) {
    // Nothing is created by following a link. This page asks the other site what
    // it has, shows all of it against what is here, and lets the teacher choose;
    // the form below carries a sesskey.
    //
    // Always everything, never only what changed since the last sync: a list
    // filtered by that marker comes back empty once everything has been
    // copied, which read as "the other course has nothing in it".
    $lastsync = connection::get_last_sync($instanceid);
    $candidates = syncer::list_candidates($instanceid, $course->id, true);

    if (!$candidates->success) {
        echo $OUTPUT->notification(get_string($candidates->errorkey, 'block_coursesync'), 'error', false);
        echo html_writer::link($courseurl, get_string('syncbacktocourse', 'block_coursesync'), [
            'class' => 'btn btn-primary',
        ]);
        echo $OUTPUT->footer();
        die;
    }

    echo html_writer::tag('p', get_string('syncconfirm', 'block_coursesync', (object) [
        'course' => s($record->remotecoursename),
        'types' => implode(', ', handler_registry::supported_names()),
    ]));
    echo html_writer::tag('p', $lastsync === null
        ? get_string('syncconfirmnever', 'block_coursesync')
        : get_string('syncconfirmsince', 'block_coursesync', userdate($lastsync)));

    // Everything on the other site that this page can do something with,
    // tagged with what ticking it would do. An activity of a type nothing
    // here handles is not shown at all - there is no choice to make about it
    // on this page, so naming it here would be noise, not help. "New" gets
    // its own group at the top, pre-ticked, because that is the whole point
    // of this page; "changed" next; what is already here last. Nothing but
    // "new" starts ticked, because everything else replaces or duplicates
    // something already in this course.
    // Where each activity sits on the other course, when it can say: its
    // section's number and name, and its place in the order. Rows are then
    // grouped and ordered the way that course is; without it, by id as before.
    $layout = syncer::source_layout($instanceid);
    $placement = [];
    $sectionorder = [];

    foreach ($layout ?? [] as $number => $section) {
        $sectionorder[$number] = count($sectionorder);

        foreach ($section['cmids'] as $position => $cmid) {
            $placement[$cmid] = ['section' => $number, 'name' => $section['name'], 'position' => $position];
        }
    }

    $bycmid = static function (array $a, array $b) use ($placement, $sectionorder): int {
        $pa = $placement[$a['activity']->cmid] ?? null;
        $pb = $placement[$b['activity']->cmid] ?? null;
        $oa = $pa === null ? PHP_INT_MAX : $sectionorder[$pa['section']];
        $ob = $pb === null ? PHP_INT_MAX : $sectionorder[$pb['section']];

        return $oa <=> $ob
            ?: ($pa['position'] ?? 0) <=> ($pb['position'] ?? 0)
            ?: $a['activity']->cmid <=> $b['activity']->cmid;
    };
    $rows = static function (array $activities, callable $status) use ($bycmid): array {
        $rows = array_map(
            static fn(activity $activity): array => ['activity' => $activity, 'status' => $status($activity)],
            $activities
        );
        usort($rows, $bycmid);

        return $rows;
    };

    // A name used more than once, here or there, is not guessed at: still
    // on offer, but never pre-ticked, and the row says why.
    $newrows = $rows(
        $candidates->new,
        static fn(activity $activity): string => $candidates->is_ambiguous($activity->cmid) ? 'ambiguous' : 'new'
    );
    $changedrows = $rows($candidates->changed, static fn(activity $activity): string => match (true) {
        $candidates->is_in_place($activity->cmid) => 'changedinplace',
        $candidates->is_new_edition($activity->cmid) => 'changednewedition',
        default => 'changedreplace',
    });
    $alreadyrows = $rows(
        array_merge($candidates->present, $candidates->collisions, $candidates->matched),
        static fn(activity $activity): string => match (true) {
            in_array($activity, $candidates->matched, true) => match (true) {
                $candidates->is_matched_but_owned($activity->cmid) => 'matchedowned',
                $candidates->matched_has_data($activity->cmid) => 'matchedcopy',
                default => 'matched',
            },
            in_array($activity, $candidates->collisions, true) => 'collision',
            $candidates->recopy_adds_copy($activity->cmid) => 'presentcopy',
            default => 'presentreplace',
        }
    );

    if ($newrows === [] && $changedrows === [] && $alreadyrows === []) {
        echo $OUTPUT->notification(get_string('syncnothingatall', 'block_coursesync'), 'success', false);
    } else {
        echo $OUTPUT->heading(get_string('syncchooseheading', 'block_coursesync'), 3);
        echo html_writer::tag('p', get_string('syncchooseintro', 'block_coursesync'), ['class' => 'text-muted']);

        if ($newrows === [] && $changedrows === []) {
            echo $OUTPUT->notification(
                get_string('syncnothingnew', 'block_coursesync', count($alreadyrows)),
                'success',
                false
            );
        }

        // Two sections on one page, one form and one button: the activities, and
        // the question content - Question banks, and each quiz's questions on
        // their own. A quiz is in both: ticked in the first it is copied whole,
        // ticked in the second only its questions are. A Question bank is only
        // in the second.
        $isbank = static fn(array $row): bool => $row['activity']->modname === 'qbank';
        $questionrows = array_values(array_filter(array_merge($newrows, $changedrows, $alreadyrows), $isbank));

        foreach (array_merge($newrows, $changedrows, $alreadyrows) as $row) {
            if ($row['activity']->modname === 'quiz') {
                $questionrows[] = ['activity' => $row['activity'], 'status' => 'questionsonly'];
            }
        }

        $withoutbanks = static fn(array $rows): array => array_values(
            array_filter($rows, static fn(array $row): bool => !$isbank($row))
        );
        $newrows = $withoutbanks($newrows);
        $changedrows = $withoutbanks($changedrows);
        $alreadyrows = $withoutbanks($alreadyrows);

        $statuslabels = [
            'questionsonly' => get_string('syncstatusquestionsonly', 'block_coursesync'),
            'new' => get_string('syncstatusnew', 'block_coursesync'),
            'changedreplace' => get_string('syncstatuschangedreplace', 'block_coursesync'),
            'changednewedition' => get_string('syncstatuschangednewedition', 'block_coursesync'),
            'changedinplace' => get_string('syncstatuschangedinplace', 'block_coursesync'),
            'presentreplace' => get_string('syncstatuspresentreplace', 'block_coursesync'),
            'presentcopy' => get_string('syncstatuspresentcopy', 'block_coursesync'),
            'collision' => get_string('syncstatuscollisioncopy', 'block_coursesync'),
            'ambiguous' => get_string('syncstatusambiguous', 'block_coursesync'),
            'matched' => get_string('syncstatusmatched', 'block_coursesync'),
            'matchedcopy' => get_string('syncstatusmatchedcopy', 'block_coursesync'),
            'matchedowned' => get_string('syncstatusmatchedowned', 'block_coursesync'),
        ];

        $head = html_writer::tag(
            'tr',
            html_writer::tag('th', get_string('syncchoosecolumn', 'block_coursesync'), ['scope' => 'col'])
            . html_writer::tag('th', get_string('previewcolname', 'block_coursesync'), ['scope' => 'col'])
            . html_writer::tag('th', get_string('previewcoltype', 'block_coursesync'), ['scope' => 'col'])
            . html_writer::tag('th', get_string('previewcolmodified', 'block_coursesync'), ['scope' => 'col'])
            . html_writer::tag('th', get_string('syncstatuscolumn', 'block_coursesync'), ['scope' => 'col'])
        );

        // The same column widths in every table on the page, so Activity, Type,
        // Modified and Status line up from one table to the next instead of each
        // table sizing its columns to its own longest text.
        $widths = [6, 28, 16, 22, 28];
        $colgroup = html_writer::tag('colgroup', implode('', array_map(
            static fn(int $width): string => html_writer::empty_tag('col', ['style' => 'width: ' . $width . '%;']),
            $widths
        )));
        $tableattributes = ['class' => 'table table-striped', 'style' => 'table-layout: fixed; width: 100%;'];

        // A section starts open when it holds something to act on: a new or
        // changed activity, or one that collides with a synced identity. The rest
        // start closed, but only when something else needs attention - with
        // nothing new anywhere, closing every section would hide the whole page.
        $attention = $newrows !== [] || $changedrows !== [];
        $sectionkey = static function (array $row) use ($placement): int {
            $at = $placement[$row['activity']->cmid] ?? null;

            return $at === null ? -1 : $at['section'];
        };
        $opensections = [];

        foreach (array_merge($newrows, $changedrows) as $row) {
            $opensections[$sectionkey($row)] = true;
        }

        foreach ($alreadyrows as $row) {
            if ($row['status'] === 'collision') {
                $opensections[$sectionkey($row)] = true;
            }
        }

        // Every row can be chosen; only new ones start ticked. "Select all"
        // reaches only new and changed ones (data-coursesync-bulk), so one
        // click never copies everything already here a second time.
        $renderrows = static function (
            array $rows,
            bool $grouped = true
        ) use (
            $statuslabels,
            $placement,
            $attention,
            $opensections,
            $sectionkey
        ): string {
            $out = '';
            $group = null;
            $collapsed = false;
            $counts = [];

            foreach ($rows as $row) {
                $counts[$sectionkey($row)] = ($counts[$sectionkey($row)] ?? 0) + 1;
            }

            foreach ($rows as $row) {
                if ($grouped && $placement !== []) {
                    $at = $placement[$row['activity']->cmid] ?? null;
                    $key = $at === null ? -1 : $at['section'];

                    if ($key !== $group) {
                        $group = $key;
                        $title = match (true) {
                            $at === null => get_string('syncsectionelsewhere', 'block_coursesync'),
                            $at['name'] !== '' => s($at['name']),
                            $at['section'] === 0 => get_string('general'),
                            default => get_string('section') . ' ' . $at['section'],
                        };
                        $collapsed = $attention && !isset($opensections[$key]);
                        $toggle = html_writer::tag(
                            'button',
                            html_writer::tag('span', '', ['class' => 'coursesync-caret me-1', 'aria-hidden' => 'true'])
                            . $title . ' '
                            . html_writer::tag('span', (string) $counts[$key], ['class' => 'badge bg-secondary ms-1']),
                            [
                                'type' => 'button',
                                'class' => 'btn btn-link p-0 fw-bold text-start',
                                'data-action' => 'coursesync-toggle-section',
                                'aria-expanded' => $collapsed ? 'false' : 'true',
                            ]
                        );
                        $pick = html_writer::tag(
                            'button',
                            get_string('syncsectionselect', 'block_coursesync'),
                            [
                                'type' => 'button',
                                'class' => 'btn btn-link btn-sm p-0 ms-3',
                                'data-action' => 'coursesync-select-section',
                            ]
                        );
                        $out .= html_writer::tag(
                            'tr',
                            html_writer::tag('th', $toggle . $pick, ['colspan' => 5, 'scope' => 'rowgroup']),
                            ['class' => 'table-secondary', 'data-coursesync-group' => $key]
                        );
                    }
                }

                $activity = $row['activity'];
                $id = 'coursesync-cm-' . (int) $activity->cmid;
                $already = in_array($row['status'], ['presentreplace', 'presentcopy', 'collision'], true);
                $matched = in_array($row['status'], ['matched', 'matchedcopy', 'matchedowned'], true);

                // Select all reaches only what is plainly new or changed.
                $bulk = !$already && !$matched && $row['status'] !== 'ambiguous';

                if ($row['status'] === 'questionsonly') {
                    // The questions of a quiz, without the quiz.
                    $qid = $id . '-questions';
                    $checkbox = html_writer::empty_tag('input', [
                        'type' => 'checkbox',
                        'name' => 'questionsonly[]',
                        'value' => (int) $activity->cmid,
                        'id' => $qid,
                        'class' => 'form-check-input',
                    ]);
                    $label = html_writer::tag(
                        'label',
                        get_string('syncquestionsonlylabel', 'block_coursesync', s($activity->name)),
                        ['for' => $qid]
                    );
                    $type = get_string('syncquestionsinquiz', 'block_coursesync');
                } else {
                    $checkbox = html_writer::empty_tag('input', [
                        'type' => 'checkbox',
                        'name' => 'cmids[]',
                        'value' => (int) $activity->cmid,
                        'id' => $id,
                        'checked' => $row['status'] === 'new' ? 'checked' : null,
                        'data-coursesync-bulk' => $bulk ? 1 : null,
                        'class' => 'form-check-input',
                    ]);
                    $label = html_writer::tag('label', s($activity->name), ['for' => $id]);
                    $type = s($activity->get_type_name());
                }

                // A closed section's rows stay in the form, so what is ticked in them is still sent.
                $insection = $grouped && $placement !== [];
                $out .= html_writer::tag(
                    'tr',
                    html_writer::tag('td', $checkbox)
                    . html_writer::tag('td', $label)
                    . html_writer::tag('td', $type)
                    . html_writer::tag('td', userdate($activity->timemodified))
                    . html_writer::tag('td', $statuslabels[$row['status']]),
                    $insection ? ['hidden' => $collapsed ? 'hidden' : null] : null
                );
            }

            return $out;
        };

        // The clickable title of a collapsible group, with how many rows it holds.
        $summary = static fn(string $title, int $count): string => html_writer::tag(
            'summary',
            $title . ' ' . html_writer::tag('span', (string) $count, ['class' => 'badge bg-secondary ms-1']),
            ['class' => 'h5 py-2']
        );

        // New and changed start open - they are what the page is for. What is
        // already here starts closed, unless there is nothing else to look at
        // or it carries the collision warning.
        $rendergroup = static function (
            array $rows,
            string $headingkey,
            string $captionkey,
            string $before = '',
            bool $open = true
        ) use (
            $summary,
            $head,
            $renderrows,
            $colgroup,
            $tableattributes
        ): void {
            if ($rows === []) {
                return;
            }

            // A native <details>: no script, keyboard and screen-reader friendly, and
            // every checkbox inside is still submitted when it is closed. The
            // count in the summary says what is inside without opening it.
            echo html_writer::start_tag('details', ['class' => 'coursesync-group mb-3', 'open' => $open ? 'open' : null]);
            echo $summary(get_string($headingkey, 'block_coursesync'), count($rows));
            echo $before;
            echo html_writer::tag(
                'table',
                html_writer::tag('caption', get_string($captionkey, 'block_coursesync'), ['class' => 'visually-hidden'])
                . $colgroup
                . html_writer::tag('thead', $head)
                . html_writer::tag('tbody', $renderrows($rows)),
                $tableattributes
            );
            echo html_writer::end_tag('details');
        };

        echo html_writer::start_tag('form', [
            'method' => 'post',
            'action' => $pageurl->out(false),
            'id' => 'coursesync-choose',
        ]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'confirm', 'value' => 1]);

        // See amd/src/choose.js.
        echo html_writer::tag(
            'div',
            html_writer::tag('button', get_string('syncselectall', 'block_coursesync'), [
                'type' => 'button',
                'data-action' => 'coursesync-select-all',
                'class' => 'btn btn-link btn-sm p-0 me-3',
            ])
            . html_writer::tag('button', get_string('syncselectnone', 'block_coursesync'), [
                'type' => 'button',
                'data-action' => 'coursesync-select-none',
                'class' => 'btn btn-link btn-sm p-0 me-3',
            ])
            . html_writer::tag('button', get_string('syncexpandall', 'block_coursesync'), [
                'type' => 'button',
                'data-action' => 'coursesync-expand-all',
                'class' => 'btn btn-link btn-sm p-0 me-3',
            ])
            . html_writer::tag('button', get_string('synccollapseall', 'block_coursesync'), [
                'type' => 'button',
                'data-action' => 'coursesync-collapse-all',
                'class' => 'btn btn-link btn-sm p-0',
            ]),
            ['class' => 'mb-2']
        );

        $PAGE->requires->js_call_amd('block_coursesync/choose', 'init');

        if ($newrows !== [] || $changedrows !== [] || $alreadyrows !== []) {
            echo $OUTPUT->heading(get_string('syncsectionactivities', 'block_coursesync'), 3);
        }

        $rendergroup($newrows, 'syncgroupnew', 'syncchoosecaptionnew');
        $rendergroup($changedrows, 'syncgroupchanged', 'syncchoosecaptionchanged');

        // The one thing in the last group that wants a person's attention:
        // something here already carries a synced activity's identity, and
        // Course Sync did not put it there.
        $collisionwarning = '';

        if ($candidates->needs_review()) {
            $names = [];

            foreach ($candidates->collisions as $activity) {
                $names[] = s($activity->name) . ' (' . s($activity->get_type_name()) . ')';
            }

            $collisionwarning = $OUTPUT->notification(get_string('synccollisions', 'block_coursesync', (object) [
                'count' => count($names),
                'list' => implode(', ', $names),
            ]), 'warning', false);
        }

        $rendergroup(
            $alreadyrows,
            'syncgrouppresent',
            'syncchoosecaptionpresent',
            $alreadyrows === [] ? '' : $collisionwarning,
            !$attention || $collisionwarning !== ''
        );

        if ($questionrows !== []) {
            echo html_writer::start_tag('details', [
                'class' => 'coursesync-group mb-3',
                'open' => !$attention || ($alreadyrows === [] && $collisionwarning !== '') ? 'open' : null,
            ]);
            echo html_writer::tag(
                'summary',
                get_string('syncsectionquestions', 'block_coursesync') . ' '
                    . html_writer::tag('span', (string) count($questionrows), ['class' => 'badge bg-secondary ms-1']),
                ['class' => 'h4 py-2']
            );
            echo html_writer::tag(
                'p',
                get_string('syncsectionquestionsintro', 'block_coursesync'),
                ['class' => 'text-muted']
            );
            echo $alreadyrows === [] ? $collisionwarning : '';
            echo html_writer::tag(
                'table',
                html_writer::tag(
                    'caption',
                    get_string('syncchoosecaptionquestions', 'block_coursesync'),
                    ['class' => 'visually-hidden']
                )
                . $colgroup
                . html_writer::tag('thead', $head)
                . html_writer::tag('tbody', $renderrows($questionrows, false)),
                $tableattributes
            );
            echo html_writer::end_tag('details');
        }

        echo html_writer::tag(
            'div',
            html_writer::empty_tag('input', [
                'type' => 'checkbox',
                'name' => 'updatesections',
                'value' => 1,
                'id' => 'coursesync-updatesections',
                'class' => 'form-check-input me-2',
            ])
            . html_writer::tag('label', get_string('syncupdatesections', 'block_coursesync'), [
                'for' => 'coursesync-updatesections',
            ])
            . html_writer::tag('div', get_string('syncupdatesections_desc', 'block_coursesync'), [
                'class' => 'form-text',
            ]),
            ['class' => 'mb-3']
        );

        echo html_writer::tag(
            'div',
            html_writer::empty_tag('input', [
                'type' => 'submit',
                'value' => get_string('syncchoosesubmit', 'block_coursesync'),
                'class' => 'btn btn-primary me-2',
            ])
            . html_writer::link($courseurl, get_string('cancel'), ['class' => 'btn btn-secondary']),
            ['class' => 'mb-4']
        );

        echo html_writer::end_tag('form');
    }

    echo $OUTPUT->footer();
    die;
}

require_sesskey();

// Only what was ticked. An empty selection is a decision, not a request to copy
// everything, so it is passed through as the empty set rather than as null.
//
long_run::begin();
$result = syncer::run($instanceid, $course->id, true, null, $chosen, $questionsonly, (bool) $updatesections);

if (!$result->success) {
    echo $OUTPUT->notification($result->get_message(), 'error', false);
} else if ($result->needs_review()) {
    echo $OUTPUT->notification($result->get_message(), 'warning', false);
    echo $OUTPUT->notification(get_string('syncneedsreview', 'block_coursesync'), 'info', false);
} else {
    echo $OUTPUT->notification($result->get_message(), 'success', false);
}

if ($result->items !== []) {
    $rows = '';

    foreach ($result->items as $item) {
        $badge = match ($item['outcome']) {
            'created' => html_writer::tag('span', get_string('synccreated', 'block_coursesync'),
                ['class' => 'badge bg-success']),
            'updated' => html_writer::tag('span', get_string('syncupdated', 'block_coursesync'),
                ['class' => 'badge bg-info text-dark']),
            'conflict' => html_writer::tag('span', get_string('syncconflicted', 'block_coursesync'),
                ['class' => 'badge bg-warning text-dark']),
            'skipped' => html_writer::tag('span', get_string('syncskipped', 'block_coursesync'),
                ['class' => 'badge bg-secondary']),
            'linked' => html_writer::tag('span', get_string('synclinkedbadge', 'block_coursesync'),
                ['class' => 'badge bg-info text-dark']),
            'questions' => html_writer::tag('span', get_string('syncquestionsonlybadge', 'block_coursesync'),
                ['class' => 'badge bg-success']),
            default => html_writer::tag(
                'span',
                get_string('syncfailed', 'block_coursesync'),
                ['class' => 'badge bg-danger']
            ),
        };

        $parts = [];

        if ($item['detail'] !== null) {
            $parts[] = get_string($item['detail'], 'block_coursesync');
        }

        foreach ($item['notes'] as $note) {
            $parts[] = sync_result::describe_note($note);
        }

        $detail = implode(' ', $parts);

        $rows .= html_writer::tag(
            'tr',
            html_writer::tag('td', $badge)
            . html_writer::tag('td', s($item['name']))
            . html_writer::tag('td', s($item['modname']))
            . html_writer::tag('td', $detail)
        );
    }

    $head = html_writer::tag(
        'tr',
        html_writer::tag('th', get_string('syncoutcome', 'block_coursesync'))
        . html_writer::tag('th', get_string('previewcolname', 'block_coursesync'))
        . html_writer::tag('th', get_string('previewcoltype', 'block_coursesync'))
        . html_writer::tag('th', get_string('syncdetail', 'block_coursesync'))
    );

    echo html_writer::tag(
        'table',
        html_writer::tag('thead', $head) . html_writer::tag('tbody', $rows),
        ['class' => 'table table-striped']
    );
}

if ($result->success) {
    echo $OUTPUT->notification(
        $result->lastsyncupdated
            ? get_string('synclastsyncmoved', 'block_coursesync')
            : get_string($result->is_clean() ? 'synclastsyncheldnofail' : 'synclastsyncheld', 'block_coursesync'),
        $result->is_clean() ? 'info' : 'warning',
        false
    );
}

echo html_writer::link($courseurl, get_string('syncbacktocourse', 'block_coursesync'), [
    'class' => 'btn btn-primary me-2',
]);
echo html_writer::link($previewurl, get_string('previewchanges', 'block_coursesync'), [
    'class' => 'btn btn-secondary me-2',
]);
echo html_writer::link(
    new moodle_url('/blocks/coursesync/history.php', ['instanceid' => $instanceid, 'courseid' => $courseid]),
    get_string('historyview', 'block_coursesync'),
    ['class' => 'btn btn-secondary']
);

echo $OUTPUT->footer();
