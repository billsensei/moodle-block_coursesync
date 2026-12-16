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

namespace block_coursesync;

use advanced_testcase;
use core\http_client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for automatic syncs.
 *
 * What is pinned is what an automatic run must never do: copy anything but what is new (decided inside the run, so a
 * copy made a moment ago is left alone), run as a teacher who can no longer run it, let one block's trouble stop the
 * next block's run, fill the history when there is nothing to do, or tell a teacher the same thing again and again.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(schedule::class)]
#[CoversClass(job::class)]
#[CoversClass(task\run_schedules::class)]
final class schedule_test extends advanced_testcase {
    /** @var \stdClass The destination course of the first block. */
    protected \stdClass $course;

    /** @var \stdClass The teacher who runs the first block's schedule. */
    protected \stdClass $teacher;

    /** @var int The first block. */
    protected int $instanceid;

    /**
     * A mapped block in a course with a teacher who may sync, and the site allowing automatic syncs.
     */
    protected function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        set_config('allowscheduledsync', 1, 'block_coursesync');

        [$this->course, $this->instanceid, $this->teacher] = $this->block_with_teacher();
    }

    /**
     * Forget the stand-in source site.
     */
    protected function tearDown(): void {
        job::use_client_for_tests(null);

        parent::tearDown();
    }

    /**
     * A course with a mapped block and an enrolled teacher who holds the sync permission.
     *
     * @return array [course, block instance id, teacher]
     */
    protected function block_with_teacher(): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 3]);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $context = \context_course::instance($course->id);
        $roleid = $generator->create_role();
        assign_capability('block/coursesync:sync', CAP_ALLOW, $roleid, $context->id, true);
        $generator->role_assign($roleid, $teacher->id, $context->id);

        $page = new \moodle_page();
        $page->set_context($context);
        $page->set_course($course);
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-' . $course->format);
        $page->set_url('/course/view.php', ['id' => $course->id]);
        $page->blocks->add_region('side-pre');
        $page->blocks->load_blocks();
        $page->blocks->add_block('coursesync', 'side-pre', 0, false, 'course-view-*');

        $instanceid = (int) $DB->get_field('block_instances', 'id', [
            'blockname' => 'coursesync',
            'parentcontextid' => $context->id,
        ], MUST_EXIST);

        connection::set_url($instanceid, $course->id, 'https://source.example.edu');
        connection::set_token($instanceid, 'abcdef0123456789abcdef0123456789');
        connection::set_remote_course(
            $instanceid,
            'REMOTE1',
            course_result::success(42, 'REMOTE1', 'Remote Source Course', true, 1)
        );

        return [$course, $instanceid, $teacher];
    }

    /**
     * A source site that reports some activities, and sends a page for each.
     *
     * @param int[] $cmids the activities on the source
     * @return http_client
     */
    protected function source(array $cmids): http_client {
        $detected = [];
        $payloads = [];

        foreach ($cmids as $cmid) {
            $detected[] = [
                'cmid' => $cmid, 'modname' => 'page', 'name' => 'Page ' . $cmid, 'idnumber' => '', 'timemodified' => 1750000000,
            ];
            $payloads[] = new Response(200, [], json_encode([
                'cmid' => $cmid, 'modname' => 'page', 'name' => 'Page ' . $cmid, 'idnumber' => '', 'sectionnum' => 1,
                'visible' => true, 'intro' => '<p>Intro.</p>', 'introformat' => FORMAT_HTML, 'timemodified' => 1750000000,
                'settings' => [
                    ['name' => 'content', 'value' => '<p>Body.</p>'],
                    ['name' => 'contentformat', 'value' => (string) FORMAT_HTML],
                ],
                'children' => [], 'files' => [],
            ]));
        }

        // Detection, then the sections call that follows, then a payload for each one that is copied.
        return new http_client(['mock' => new MockHandler(array_merge(
            [new Response(200, [], json_encode($detected)), new Response(200, [], '[]')],
            $payloads
        ))]);
    }

    /**
     * Switch the first block's schedule on, as its teacher.
     *
     * @param string $frequency
     * @return \stdClass
     */
    protected function schedule_on(string $frequency = 'daily'): \stdClass {
        return schedule::enable($this->instanceid, (int) $this->course->id, (int) $this->teacher->id, $frequency);
    }

    /**
     * What was sent by this plugin, by provider name.
     *
     * @param \phpunit_message_sink $sink
     * @param string $name
     * @return \stdClass[]
     */
    protected function sent(\phpunit_message_sink $sink, string $name): array {
        return array_values(array_filter(
            $sink->get_messages(),
            static fn(\stdClass $m) => $m->component === 'block_coursesync' && $m->eventtype === $name
        ));
    }

    /**
     * It is due when the time since it last ran has passed, and not before.
     */
    public function test_it_is_due_after_its_interval(): void {
        $clock = $this->mock_clock_with_frozen();
        $row = $this->schedule_on('hourly');

        $this->assertTrue(schedule::is_due($row), 'never run: due');

        $row->lastrun = $clock->time();
        $clock->bump(HOURSECS - 1);
        $this->assertFalse(schedule::is_due($row));
        $clock->bump(1);
        $this->assertTrue(schedule::is_due($row));

        $row->frequency = 'weekly';
        $this->assertFalse(schedule::is_due($row));
        $clock->bump(WEEKSECS);
        $this->assertTrue(schedule::is_due($row));

        $row->status = schedule::STATUS_STOPPED;
        $this->assertFalse(schedule::is_due($row), 'a stopped one is never due');
    }

    /**
     * A frequency is one of the three.
     */
    public function test_a_frequency_must_be_known(): void {
        $this->expectException(\coding_exception::class);
        schedule::enable($this->instanceid, (int) $this->course->id, (int) $this->teacher->id, 'yearly');
    }

    /**
     * Turning it on again changes who it runs as and brings a stopped one back.
     */
    public function test_switching_it_on_again_restarts_it(): void {
        global $DB;

        $row = $this->schedule_on();
        schedule::stop($row, 'schedulestopuser');
        $this->assertSame(schedule::STATUS_STOPPED, schedule::get($this->instanceid)->status);

        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $again = schedule::enable($this->instanceid, (int) $this->course->id, (int) $other->id, 'weekly');

        $this->assertSame(schedule::STATUS_ACTIVE, $again->status);
        $this->assertNull($again->stopreason);
        $this->assertEquals($other->id, $again->userid);
        $this->assertSame(1, $DB->count_records('block_coursesync_schedule'), 'one row for a block');
    }

    /**
     * Nothing is queued while the site has not allowed automatic syncs.
     */
    public function test_nothing_is_queued_when_the_site_has_not_allowed_it(): void {
        global $DB;

        $this->schedule_on();
        unset_config('allowscheduledsync', 'block_coursesync');

        $this->assertSame(0, schedule::tick());
        $this->assertSame(0, $DB->count_records('block_coursesync_job'));
    }

    /**
     * The scheduled task queues a background run as the teacher, and not a second while it is not due.
     */
    public function test_the_task_queues_a_run_as_the_teacher(): void {
        global $DB;

        $clock = $this->mock_clock_with_frozen();
        $this->schedule_on('hourly');

        $this->assertSame(1, schedule::tick());

        $job = $DB->get_record('block_coursesync_job', [], '*', MUST_EXIST);
        $this->assertEquals($this->teacher->id, $job->userid);
        $this->assertTrue(job::is_scheduled($job));
        $this->assertEquals($clock->time(), schedule::get($this->instanceid)->lastrun);

        // Not due, and a run is waiting.
        $this->assertSame(0, schedule::tick());
        $clock->bump(HOURSECS);
        $this->assertSame(0, schedule::tick(), 'due, but one is already waiting');
        $this->assertSame(1, $DB->count_records('block_coursesync_job'));
    }

    /**
     * A person's run in progress holds a tick back, and the schedule keeps its place.
     */
    public function test_a_run_in_progress_is_not_a_run_and_does_not_move_the_time(): void {
        global $DB;

        $this->mock_clock_with_frozen();
        $this->schedule_on();
        $manual = job::queue_activities($this->instanceid, (int) $this->course->id, (int) $this->teacher->id, null, [], false);
        $this->assertNotNull($manual);

        $this->assertSame(0, schedule::tick());
        $this->assertSame(0, (int) schedule::get($this->instanceid)->lastrun);
        $this->assertSame(1, $DB->count_records('block_coursesync_job'));
    }

    /**
     * What is new is copied, as the teacher, and the teacher is told what was copied.
     */
    public function test_cron_copies_what_is_new_and_tells_the_teacher(): void {
        global $DB;

        $sink = $this->redirectMessages();
        $this->schedule_on();
        job::use_client_for_tests($this->source([11]));

        schedule::tick();
        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $this->assertTrue($DB->record_exists('page', ['course' => $this->course->id, 'name' => 'Page 11']));
        $job = $DB->get_record('block_coursesync_job', [], '*', MUST_EXIST);
        $this->assertSame(job::STATUS_DONE, $job->status);
        $this->assertGreaterThan(0, $job->runid);
        $this->assertEquals($this->teacher->id, $DB->get_field('block_coursesync_run', 'userid', ['id' => $job->runid]));

        $told = $this->sent($sink, 'scheduledsync');
        $this->assertCount(1, $told);
        $this->assertEquals($this->teacher->id, $told[0]->useridto);
        $this->assertStringContainsString('Copied: 1', $told[0]->fullmessage);
    }

    /**
     * Nothing new: no history row, no job left behind, no message.
     */
    public function test_nothing_new_leaves_no_trace(): void {
        global $DB;

        $sink = $this->redirectMessages();
        $this->schedule_on();
        job::use_client_for_tests($this->source([]));

        schedule::tick();
        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $this->assertSame(0, $DB->count_records('block_coursesync_run'));
        $this->assertSame(0, $DB->count_records('block_coursesync_job'));
        $this->assertCount(0, $this->sent($sink, 'scheduledsync'));
    }

    /**
     * Something already here that clashes, or matches by name, is left exactly as it is, and the teacher is told
     * it is waiting - once.
     */
    public function test_what_is_not_new_is_left_alone_and_the_teacher_told_once(): void {
        global $DB;

        $clock = $this->mock_clock_with_frozen();
        $sink = $this->redirectMessages();
        $generator = $this->getDataGenerator();

        // 11: carries its identity here but nothing this plugin did put it there - a clash.
        $clash = $generator->create_module('page', ['course' => $this->course->id, 'name' => 'Mine']);
        $DB->set_field('course_modules', 'idnumber', syncer::build_idnumber(11), ['id' => $clash->cmid]);
        // 12: the same type and name as the source's, with no identity - a match.
        $match = $generator->create_module('page', ['course' => $this->course->id, 'name' => 'Page 12']);

        $this->schedule_on('hourly');
        job::use_client_for_tests($this->source([11, 12]));
        schedule::tick();
        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $this->assertSame(2, $DB->count_records('page', ['course' => $this->course->id]), 'nothing was copied');
        $this->assertSame('Mine', $DB->get_field('page', 'name', ['id' => $clash->id]));
        $this->assertSame(
            '',
            (string) $DB->get_field('course_modules', 'idnumber', ['id' => $match->cmid]),
            'a match is not linked'
        );
        $this->assertSame(0, $DB->count_records('block_coursesync_run'));

        $told = $this->sent($sink, 'scheduledsync');
        $this->assertCount(1, $told);
        $this->assertStringContainsString('Waiting for you to decide: 2', $told[0]->fullmessage);

        // The same two are still waiting an hour later: nothing more is said.
        $sink->clear();
        $clock->bump(HOURSECS);
        job::use_client_for_tests($this->source([11, 12]));
        schedule::tick();
        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');
        $this->assertCount(0, $this->sent($sink, 'scheduledsync'));
    }

    /**
     * A copy made by someone else a moment before the run is not copied again, because "new" is decided inside the run.
     */
    public function test_a_copy_made_a_moment_ago_is_not_copied_again(): void {
        global $DB;

        $this->setUser($this->teacher);
        $first = syncer::run($this->instanceid, (int) $this->course->id, true, $this->source([11]));
        $this->assertSame(1, $first->count('created'));
        $pages = $DB->count_records('page', ['course' => $this->course->id]);

        // An automatic run that listed activity 11 as new, before that sync, finds it here now.
        $second = syncer::run($this->instanceid, (int) $this->course->id, true, $this->source([11]), null, [], false, true);

        $this->assertSame(0, $second->count('created'));
        $this->assertSame($pages, $DB->count_records('page', ['course' => $this->course->id]));
        $this->assertSame(0, $second->runid, 'nothing new is not a run');
    }

    /**
     * An automatic run moves no marker: what it left for a person is still offered by the next ordinary sync.
     */
    public function test_an_automatic_run_does_not_move_the_last_synced_marker(): void {
        $this->setUser($this->teacher);
        $before = connection::get_last_sync($this->instanceid);

        syncer::run($this->instanceid, (int) $this->course->id, true, $this->source([11]), null, [], false, true);

        $this->assertSame($before, connection::get_last_sync($this->instanceid));
    }

    /**
     * A teacher who can no longer run it stops the schedule and the administrators are told, with no exception, and
     * another block's schedule still runs.
     *
     * @param string $trouble what goes wrong
     * @param string $reason the stop reason it should give
     */
    #[DataProvider('trouble_provider')]
    public function test_a_teacher_who_cannot_run_it_stops_it(string $trouble, string $reason): void {
        global $DB;

        $sink = $this->redirectMessages();
        [$course2, $instance2, $teacher2] = $this->block_with_teacher();
        schedule::enable($instance2, (int) $course2->id, (int) $teacher2->id, 'daily');
        $this->schedule_on();

        if ($trouble === 'suspended') {
            $DB->set_field('user', 'suspended', 1, ['id' => $this->teacher->id]);
        }

        if ($trouble === 'unenrolled') {
            $plugin = enrol_get_plugin('manual');
            $instance = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
            $plugin->unenrol_user($instance, $this->teacher->id);
        }

        if ($trouble === 'capability') {
            \role_unassign_all(['userid' => $this->teacher->id, 'contextid' => \context_course::instance($this->course->id)->id]);
            assign_capability(
                'block/coursesync:sync',
                CAP_PROHIBIT,
                $DB->get_field('role', 'id', ['shortname' => 'editingteacher']),
                \context_course::instance($this->course->id)->id,
                true
            );
        }

        // Does not throw, queues the healthy one.
        $this->assertSame(1, schedule::tick());

        $stopped = schedule::get($this->instanceid);
        $this->assertSame(schedule::STATUS_STOPPED, $stopped->status);
        $this->assertSame($reason, $stopped->stopreason);
        $this->assertSame(schedule::STATUS_ACTIVE, schedule::get($instance2)->status);
        $this->assertTrue($DB->record_exists('block_coursesync_job', ['blockinstanceid' => $instance2]));
        $this->assertFalse($DB->record_exists('block_coursesync_job', ['blockinstanceid' => $this->instanceid]));

        $told = $this->sent($sink, 'schedulestopped');
        $this->assertNotEmpty($told);
        $this->assertEquals(get_admin()->id, $told[0]->useridto);

        // Said once: stopping again does not repeat it.
        $count = count($told);
        schedule::stop($stopped, $reason);
        $this->assertCount($count, $this->sent($sink, 'schedulestopped'));
    }

    /**
     * What can go wrong with the teacher, and what it should be called.
     *
     * @return array
     */
    public static function trouble_provider(): array {
        return [
            'suspended' => ['suspended', 'schedulestopuser'],
            'unenrolled' => ['unenrolled', 'schedulestopenrol'],
            'lost the permission' => ['capability', 'schedulestopcapability'],
        ];
    }

    /**
     * A teacher who leaves the course between the queueing and the run does not run it, and the schedule stops.
     */
    public function test_a_teacher_who_leaves_before_it_runs_does_not_run_it(): void {
        global $DB;

        $sink = $this->redirectMessages();
        $this->schedule_on();

        // The permission comes from a role at site level too, so leaving the course takes away the enrolment and
        // nothing else: it is the enrolment check that must stop the run.
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('block/coursesync:sync', CAP_ALLOW, $roleid, \context_system::instance()->id, true);
        $this->getDataGenerator()->role_assign($roleid, $this->teacher->id, \context_system::instance()->id);

        job::use_client_for_tests($this->source([11]));
        schedule::tick();

        $plugin = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $plugin->unenrol_user($instance, $this->teacher->id);

        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $job = $DB->get_record('block_coursesync_job', [], '*', MUST_EXIST);
        $this->assertSame(job::STATUS_FAILED, $job->status);
        $this->assertSame('errorjobenrol', $job->errorkey);
        $this->assertSame('schedulestopenrol', schedule::get($this->instanceid)->stopreason);
        $this->assertNotEmpty($this->sent($sink, 'schedulestopped'));
        $this->assertFalse($DB->record_exists('page', ['course' => $this->course->id]));
    }

    /**
     * A teacher suspended after a run was queued: Moodle's cron throws the task away unrun, so the job would wait for
     * ever. Asking for the block's active job settles it and stops the schedule.
     */
    public function test_a_suspended_teacher_with_a_run_waiting_stops_the_schedule(): void {
        global $DB;

        $sink = $this->redirectMessages();
        $this->schedule_on();
        schedule::tick();
        $DB->set_field('user', 'suspended', 1, ['id' => $this->teacher->id]);

        $this->assertNull(job::active_for($this->instanceid));

        $this->assertSame(schedule::STATUS_STOPPED, schedule::get($this->instanceid)->status);
        $this->assertSame('errorjobuser', $DB->get_field('block_coursesync_job', 'errorkey', []));
        $this->assertNotEmpty($this->sent($sink, 'schedulestopped'));
    }

    /**
     * A schedule handed to another teacher, or switched off, after a run was queued: that run does not go ahead, and
     * the schedule is not stopped for it.
     */
    public function test_a_run_for_a_schedule_that_has_changed_does_not_run(): void {
        global $DB;

        $this->schedule_on();
        job::use_client_for_tests($this->source([11]));
        schedule::tick();
        schedule::disable($this->instanceid);

        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $this->assertSame('errorjobschedule', $DB->get_field('block_coursesync_job', 'errorkey', []));
        $this->assertFalse($DB->record_exists('page', ['course' => $this->course->id]));
    }

    /**
     * The same failure, hour after hour, is said once.
     */
    public function test_a_failure_that_repeats_is_said_once(): void {
        $clock = $this->mock_clock_with_frozen();
        $sink = $this->redirectMessages();
        $this->schedule_on('hourly');

        for ($i = 0; $i < 3; $i++) {
            job::use_client_for_tests(new http_client(['mock' => new MockHandler([new Response(500, [], 'down')])]));
            schedule::tick();
            $this->runAdhocTasks('\\block_coursesync\\task\\run_job');
            $clock->bump(HOURSECS);
        }

        $this->assertCount(1, $this->sent($sink, 'scheduledsync'));
        // The plugin says each time the source answered 500: expected.
        $this->resetDebugging();

        // And once it recovers, a later failure is told again.
        job::use_client_for_tests($this->source([]));
        schedule::tick();
        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');
        $this->assertNull(schedule::get($this->instanceid)->lasterror);
    }

    /**
     * A deleted teacher: the schedule stops, the administrators are told, and it no longer names anyone.
     */
    public function test_a_deleted_teacher_stops_the_schedule(): void {
        $sink = $this->redirectMessages();
        $this->schedule_on();

        delete_user($this->teacher);

        $row = schedule::get($this->instanceid);
        $this->assertSame(schedule::STATUS_STOPPED, $row->status);
        $this->assertEquals(0, $row->userid);
        $this->assertNotEmpty($this->sent($sink, 'schedulestopped'));
    }

    /**
     * It goes with its block.
     */
    public function test_it_is_removed_with_the_block(): void {
        global $DB;

        $this->schedule_on();
        schedule::delete_for_block_instance($this->instanceid);

        $this->assertSame(0, $DB->count_records('block_coursesync_schedule'));
    }

    /**
     * The scheduled task is the one that queues.
     */
    public function test_the_task_queues(): void {
        global $DB;

        $this->schedule_on();
        $task = new task\run_schedules();
        $this->expectOutputRegex('/queued 1 automatic sync/');
        $task->execute();

        $this->assertSame(1, $DB->count_records('block_coursesync_job'));
    }
}
