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

/**
 * Tests for syncs that run in the background.
 *
 * What is pinned is what must never go wrong. A queued run happens once and as
 * the person who asked, only if they may still do it; whatever goes wrong is
 * written on the job and never thrown, because the task system would run it
 * again and a repeat would act on the same ticks twice; one job at a time is
 * waiting or running for a block; and nothing is queued where cron is not
 * running.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(job::class)]
#[CoversClass(task\run_job::class)]
final class job_test extends advanced_testcase {
    /** @var int The block instance these tests sync into. */
    protected int $instanceid = 0;

    /** @var \stdClass The destination course. */
    protected \stdClass $course;

    /** @var \stdClass A teacher who may sync. */
    protected \stdClass $teacher;

    /**
     * A mapped block in a course, and a teacher in it who may sync.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();

        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();

        $this->course = $this->getDataGenerator()->create_course(['numsections' => 3]);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');

        $page = new \moodle_page();
        $page->set_context(\context_course::instance($this->course->id));
        $page->set_course($this->course);
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-' . $this->course->format);
        $page->set_url('/course/view.php', ['id' => $this->course->id]);
        $page->blocks->add_region('side-pre');
        $page->blocks->load_blocks();
        $page->blocks->add_block('coursesync', 'side-pre', 0, false, 'course-view-*');

        $instance = $DB->get_record('block_instances', [
            'blockname' => 'coursesync',
            'parentcontextid' => \context_course::instance($this->course->id)->id,
        ], '*', MUST_EXIST);

        $this->instanceid = (int) $instance->id;

        connection::set_url($this->instanceid, $this->course->id, 'https://source.example.edu');
        connection::set_token($this->instanceid, 'abcdef0123456789abcdef0123456789');
        connection::set_remote_course(
            $this->instanceid,
            'REMOTE1',
            course_result::success(42, 'REMOTE1', 'Remote Source Course', true, 1)
        );
        $this->assign_sync_to_teacher();
    }

    /**
     * Forget the stand-in source site.
     */
    protected function tearDown(): void {
        job::use_client_for_tests(null);

        parent::tearDown();
    }

    /**
     * Teachers may sync, as they do on a real site.
     */
    protected function assign_sync_to_teacher(): void {
        $role = $this->getDataGenerator()->create_role();
        assign_capability('block/coursesync:sync', CAP_ALLOW, $role, \context_course::instance($this->course->id)->id, true);
        $this->getDataGenerator()->role_assign($role, $this->teacher->id, \context_course::instance($this->course->id)->id);
    }

    /**
     * A source site with one new page on it.
     *
     * @return http_client
     */
    protected function mock_source(): http_client {
        $detected = [[
            'cmid' => 11, 'modname' => 'page', 'name' => 'Background page', 'idnumber' => '', 'timemodified' => 1750000000,
        ]];
        $payload = [
            'cmid' => 11, 'modname' => 'page', 'name' => 'Background page', 'idnumber' => '', 'sectionnum' => 1,
            'visible' => true, 'intro' => '<p>Intro.</p>', 'introformat' => FORMAT_HTML, 'timemodified' => 1750000000,
            'settings' => [
                ['name' => 'content', 'value' => '<p>Body.</p>'],
                ['name' => 'contentformat', 'value' => (string) FORMAT_HTML],
            ],
            'children' => [], 'files' => [],
        ];

        return new http_client(['mock' => new MockHandler([
            new Response(200, [], json_encode($detected)),
            new Response(200, [], '[]'),
            new Response(200, [], json_encode($payload)),
        ])]);
    }

    /**
     * Queue a run of everything, as the teacher.
     *
     * @return \stdClass
     */
    protected function queue(): \stdClass {
        $job = job::queue_activities($this->instanceid, $this->course->id, (int) $this->teacher->id, null, [], false);
        $this->assertNotNull($job);

        return $job;
    }

    /**
     * The activity is copied by cron, as the teacher, and the job says where to look.
     */
    public function test_cron_runs_a_queued_sync_as_the_teacher(): void {
        global $DB;

        job::use_client_for_tests($this->mock_source());
        $job = $this->queue();

        // Nothing has happened yet, and one task is waiting, with one attempt.
        $this->assertSame(job::STATUS_QUEUED, job::get($job->id)->status);
        $tasks = \core\task\manager::get_adhoc_tasks('\block_coursesync\task\run_job');
        $this->assertCount(1, $tasks);
        $task = reset($tasks);
        $this->assertSame(1, $task->get_attempts_available());
        $this->assertEquals($this->teacher->id, $task->get_userid());

        $this->runAdhocTasks('\block_coursesync\task\run_job');

        $job = job::get($job->id);
        $this->assertSame(job::STATUS_DONE, $job->status);
        $this->assertNull($job->errorkey);
        $this->assertGreaterThan(0, $job->runid);
        $this->assertGreaterThan(0, $job->timefinished);

        $run = $DB->get_record('block_coursesync_run', ['id' => $job->runid], '*', MUST_EXIST);
        $this->assertEquals($this->teacher->id, $run->userid);
        $this->assertSame(1, (int) $run->pulledcount);
        $this->assertTrue($DB->record_exists('page', ['course' => $this->course->id, 'name' => 'Background page']));
        $this->assertSame(0, $DB->count_records('task_adhoc', ['classname' => '\block_coursesync\task\run_job']));
    }

    /**
     * The ticks made on the page are what runs: leaving the page out leaves it out.
     */
    public function test_only_what_was_ticked_is_copied(): void {
        global $DB;

        // Nothing ticked is a decision, not a request for everything.
        job::use_client_for_tests($this->mock_source());
        $job = job::queue_activities($this->instanceid, $this->course->id, (int) $this->teacher->id, [], [], false);
        $this->assertNotNull($job);

        $this->runAdhocTasks('\block_coursesync\task\run_job');

        $this->assertSame(job::STATUS_DONE, job::get($job->id)->status);
        $this->assertFalse($DB->record_exists('page', ['course' => $this->course->id, 'name' => 'Background page']));
    }

    /**
     * A second run is refused while one is waiting.
     */
    public function test_only_one_job_waits_for_a_block(): void {
        $first = $this->queue();

        $second = job::queue_activities($this->instanceid, $this->course->id, (int) $this->teacher->id, null, [], false);

        $this->assertNull($second);
        $this->assertSame($first->id, job::active_for($this->instanceid)->id);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks('\block_coursesync\task\run_job'));
    }

    /**
     * Once a job has finished, another can be asked for.
     */
    public function test_a_finished_job_does_not_block_the_next(): void {
        job::use_client_for_tests($this->mock_source());
        $this->queue();
        $this->runAdhocTasks('\block_coursesync\task\run_job');

        $this->assertNull(job::active_for($this->instanceid));
        $this->assertNotNull($this->queue());
    }

    /**
     * A teacher who has lost the permission by the time cron gets to it does not sync.
     */
    public function test_a_teacher_who_lost_permission_is_not_run_as(): void {
        global $DB;

        job::use_client_for_tests($this->mock_source());
        $job = $this->queue();

        // The permission is taken away while the job waits.
        \role_unassign_all(['userid' => $this->teacher->id, 'contextid' => \context_course::instance($this->course->id)->id]);
        $DB->delete_records('user_enrolments', ['userid' => $this->teacher->id]);

        $this->runAdhocTasks('\block_coursesync\task\run_job');

        $job = job::get($job->id);
        $this->assertSame(job::STATUS_FAILED, $job->status);
        $this->assertSame('errorjobcapability', $job->errorkey);
        $this->assertFalse($DB->record_exists('page', ['course' => $this->course->id, 'name' => 'Background page']));
        $this->assertSame(0, $DB->count_records('block_coursesync_run'));
    }

    /**
     * A person who was suspended while the job waited is not run as.
     */
    public function test_a_suspended_user_is_not_run_as(): void {
        global $DB;

        $job = $this->queue();
        $DB->set_field('user', 'suspended', 1, ['id' => $this->teacher->id]);
        $this->setUser($this->teacher);

        job::run($job->id);

        $this->assertSame('errorjobuser', job::get($job->id)->errorkey);
        $this->assertSame(job::STATUS_FAILED, job::get($job->id)->status);
    }

    /**
     * Core's cron throws away a task whose user was suspended since, without running it. The job must not
     * then wait for ever and hold up the block: asking for the active job settles it.
     */
    public function test_a_job_whose_user_was_suspended_does_not_hold_up_the_block(): void {
        global $DB;

        job::use_client_for_tests($this->mock_source());
        $job = $this->queue();
        $DB->set_field('user', 'suspended', 1, ['id' => $this->teacher->id]);

        // Moodle's cron throws such a task away without running it ("cannot be used to run an adhoc task",
        // checked on 5.0 and 5.3 with admin/cli/adhoc_task.php). PHPUnit's runAdhocTasks() throws instead of
        // cancelling, so it cannot stand in for that: the job is simply left waiting, as it is after real cron.
        $this->assertSame(job::STATUS_QUEUED, job::get($job->id)->status);

        $this->assertNull(job::active_for($this->instanceid));
        $this->assertSame(job::STATUS_FAILED, job::get($job->id)->status);
        $this->assertSame('errorjobuser', job::get($job->id)->errorkey);

        // And the block can be given another run, by someone who can.
        $DB->set_field('user', 'suspended', 0, ['id' => $this->teacher->id]);
        $this->assertNotNull($this->queue());
    }

    /**
     * Run as someone other than the person who asked, it does not run.
     */
    public function test_it_does_not_run_as_someone_else(): void {
        $job = $this->queue();
        $this->setAdminUser();

        job::run($job->id);

        $this->assertSame('errorjobuser', job::get($job->id)->errorkey);
    }

    /**
     * A block removed while the job waited ends the job, quietly.
     */
    public function test_a_removed_block_ends_the_job(): void {
        global $DB;

        $job = $this->queue();
        $DB->delete_records('block_instances', ['id' => $this->instanceid]);
        $this->setUser($this->teacher);

        job::run($job->id);

        $this->assertSame('errorjobblock', job::get($job->id)->errorkey);
    }

    /**
     * A job that names another course than its block's does not run, so a
     * job row cannot be used to reach into a course the block is not in.
     */
    public function test_a_job_for_another_course_than_its_block_does_not_run(): void {
        global $DB;

        $other = $this->getDataGenerator()->create_course();
        $job = $this->queue();
        $DB->set_field('block_coursesync_job', 'courseid', $other->id, ['id' => $job->id]);
        $this->setUser($this->teacher);

        job::run($job->id);

        $this->assertSame('errorjobblock', job::get($job->id)->errorkey);
    }

    /**
     * Something that blows up inside the run is written on the job, not thrown:
     * a thrown exception would have the task system run it again.
     */
    public function test_a_crash_is_recorded_and_never_retried(): void {
        // A source that fails in a way no handler expects.
        job::use_client_for_tests($this->mock_source(), static function (): void {
            throw new \Error('boom');
        });
        $job = $this->queue();
        $this->setUser($this->teacher);

        // Raises no exception.
        job::run($job->id);

        $job = job::get($job->id);
        $this->assertSame(job::STATUS_FAILED, $job->status);
        $this->assertSame('errorjobcrashed', $job->errorkey);
        $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);
    }

    /**
     * Through cron, a crash leaves no task behind to be tried again.
     */
    public function test_a_crash_through_cron_leaves_nothing_queued(): void {
        global $DB;

        job::use_client_for_tests($this->mock_source(), static function (): void {
            throw new \Error('boom');
        });
        $job = $this->queue();

        $this->runAdhocTasks('\block_coursesync\task\run_job');

        $this->assertSame(job::STATUS_FAILED, job::get($job->id)->status);
        $this->assertSame(0, $DB->count_records('task_adhoc', ['classname' => '\block_coursesync\task\run_job']));
        $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);
    }

    /**
     * A job already taken up is not run a second time.
     */
    public function test_a_job_that_is_not_waiting_is_not_run(): void {
        global $DB;

        job::use_client_for_tests($this->mock_source());
        $job = $this->queue();
        $DB->set_field('block_coursesync_job', 'status', job::STATUS_DONE, ['id' => $job->id]);

        $this->runAdhocTasks('\block_coursesync\task\run_job');

        $this->assertFalse($DB->record_exists('page', ['course' => $this->course->id]));
        $this->assertSame(0, $DB->count_records('block_coursesync_run'));
    }

    /**
     * A running job whose worker was killed stops counting, and can be given up on.
     */
    public function test_a_stale_running_job_is_given_up_on(): void {
        global $DB;

        $job = $this->queue();
        $DB->update_record('block_coursesync_job', (object) [
            'id' => $job->id,
            'status' => job::STATUS_RUNNING,
            'timestarted' => time() - syncer::LOCK_LIFETIME - 5,
        ]);

        $this->assertNull(job::active_for($this->instanceid));
        $this->assertTrue(job::cancel($job->id));
        $this->assertSame('errorjobstopped', job::get($job->id)->errorkey);
    }

    /**
     * A running job that is not stale cannot be cancelled from the page.
     */
    public function test_a_running_job_is_not_cancelled(): void {
        global $DB;

        $job = $this->queue();
        $DB->update_record('block_coursesync_job', (object) [
            'id' => $job->id,
            'status' => job::STATUS_RUNNING,
            'timestarted' => time(),
        ]);

        $this->assertFalse(job::cancel($job->id));
        $this->assertSame(job::STATUS_RUNNING, job::get($job->id)->status);
        $this->assertSame($job->id, job::active_for($this->instanceid)->id);
    }

    /**
     * A waiting job can be cancelled, and then does not run.
     */
    public function test_a_waiting_job_can_be_cancelled(): void {
        global $DB;

        job::use_client_for_tests($this->mock_source());
        $job = $this->queue();

        $this->assertTrue(job::cancel($job->id));
        $this->runAdhocTasks('\block_coursesync\task\run_job');

        $this->assertSame('errorjobcancelled', job::get($job->id)->errorkey);
        $this->assertFalse($DB->record_exists('page', ['course' => $this->course->id]));
    }

    /**
     * Background runs need both the switch and a cron that is running.
     */
    public function test_background_needs_the_switch_and_a_running_cron(): void {
        unset_config('runinbackground', 'block_coursesync');
        set_config('lastcronstart', time(), 'tool_task');
        $this->assertFalse(job::available(), 'switched off');

        set_config('runinbackground', 1, 'block_coursesync');
        set_config('lastcronstart', time() - job::CRON_FRESH - 60, 'tool_task');
        $this->assertFalse(job::available(), 'cron has not run lately');

        set_config('lastcronstart', time() - 30, 'tool_task');
        $this->assertTrue(job::available());
    }

    /**
     * Only the newest finished jobs of a block are kept.
     */
    public function test_old_finished_jobs_are_pruned(): void {
        global $DB;

        for ($i = 0; $i < job::KEEP + 3; $i++) {
            $DB->insert_record('block_coursesync_job', (object) [
                'blockinstanceid' => $this->instanceid, 'courseid' => $this->course->id, 'userid' => $this->teacher->id,
                'status' => job::STATUS_DONE, 'timecreated' => time(),
            ]);
        }

        $this->queue();

        $this->assertSame(job::KEEP + 1, $DB->count_records('block_coursesync_job'));
    }

    /**
     * Jobs go with their block.
     */
    public function test_jobs_are_removed_with_the_block(): void {
        global $DB;

        $this->queue();
        job::delete_for_block_instance($this->instanceid);

        $this->assertSame(0, $DB->count_records('block_coursesync_job'));
    }

    /**
     * Progress is written as the run goes, and the callback is dropped afterwards.
     */
    public function test_progress_is_written_while_it_runs(): void {
        global $DB;

        job::use_client_for_tests($this->mock_source());
        $job = $this->queue();
        $this->runAdhocTasks('\block_coursesync\task\run_job');

        $job = job::get($job->id);
        $this->assertSame(1, (int) $job->progresstotal);
        $this->assertSame(1, (int) $job->progressdone);
    }
}
