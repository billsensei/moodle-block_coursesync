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
use block_coursesync\local\mark_fixtures;
use block_coursesync\local\mark_writer;
use block_coursesync\local\submission_fixtures;
use core\http_client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\RequestInterface;

/**
 * Tests for grade, submission and marks pulls that run in the background.
 *
 * Each runs through the task system as a teacher who holds only that pull's permission, against this site's own source
 * functions, so what is pinned is that the work really happens, as that person, under the right permission.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(job::class)]
final class job_pull_test extends advanced_testcase {
    use local\source_on_this_site;
    use submission_fixtures;
    use mark_fixtures;

    /** @var \stdClass The course the work is in on the source. */
    protected \stdClass $source;

    /** @var \stdClass The destination course. */
    protected \stdClass $course;

    /** @var int The Course Sync block in the destination. */
    protected int $instanceid;

    /** @var \stdClass A student in both courses. */
    protected \stdClass $sam;

    /** @var \stdClass The assignment on the source. */
    protected \stdClass $there;

    /** @var \stdClass The copy of it here. */
    protected \stdClass $here;

    /**
     * A source course with an assignment, a destination course with its copy, a mapped block, and a student in both.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $this->source = $generator->create_course();
        $this->course = $generator->create_course();
        $this->sam = $generator->create_and_enrol($this->source, 'student', ['username' => 'sam']);
        $generator->enrol_user($this->sam->id, $this->course->id, 'student');

        $this->there = $this->markable($this->source, ['name' => 'Essay']);
        $this->here = $this->markable($this->course, ['name' => 'Essay'], ['idnumber' => 'coursesync-' . $this->there->cmid]);

        $page = new \moodle_page();
        $page->set_context(\context_course::instance($this->course->id));
        $page->set_course($this->course);
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-' . $this->course->format);
        $page->set_url('/course/view.php', ['id' => $this->course->id]);
        $page->blocks->add_region('side-pre');
        $page->blocks->load_blocks();
        $page->blocks->add_block('coursesync', 'side-pre', 0, false, 'course-view-*');

        $this->instanceid = (int) $DB->get_field('block_instances', 'id', [
            'blockname' => 'coursesync',
            'parentcontextid' => \context_course::instance($this->course->id)->id,
        ], MUST_EXIST);

        connection::set_url($this->instanceid, $this->course->id, 'https://source.example.edu');
        connection::set_token($this->instanceid, 'abcdef0123456789abcdef0123456789');
        connection::set_remote_course(
            $this->instanceid,
            'REMOTE1',
            course_result::success((int) $this->source->id, 'REMOTE1', 'Remote Source Course', true, 1)
        );

        $switches = [
            'allowmarkspull', 'allowmarksexport', 'allowsubmissionpull', 'allowsubmissionexport',
            'allowgradepull', 'allowgradeexport',
        ];

        foreach ($switches as $name) {
            set_config($name, 1, 'block_coursesync');
        }

        job::use_client_for_tests($this->source());
    }

    /**
     * Forget the stand-in source site.
     */
    protected function tearDown(): void {
        job::use_client_for_tests(null);

        parent::tearDown();
    }

    /**
     * The source: this site's own functions, answering as the admin it would use.
     *
     * @return http_client
     */
    protected function source(): http_client {
        return new http_client(['mock' => function (RequestInterface $request) {
            parse_str((string) $request->getBody(), $params);
            $function = (string) ($params['wsfunction'] ?? '');
            $puller = $GLOBALS['USER'];
            $this->setAdminUser();

            try {
                $body = $this->answer($function, $params);
            } catch (\moodle_exception $e) {
                $body = ['exception' => get_class($e), 'errorcode' => $e->errorcode, 'message' => $e->getMessage()];
            } finally {
                $this->setUser($puller);
            }

            return Create::promiseFor(new Response(200, ['Content-Type' => 'application/json'], json_encode($body)));
        }]);
    }

    /**
     * A person in the destination course who holds exactly these permissions there, and no role of the usual kind.
     *
     * @param string[] $capabilities
     * @return \stdClass
     */
    protected function person_with(array $capabilities): \stdClass {
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $this->course->id, null);
        $roleid = $generator->create_role();
        $contextid = \context_course::instance($this->course->id)->id;

        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, $contextid, true);
        }

        $generator->role_assign($roleid, $user->id, $contextid);

        return $user;
    }

    /**
     * What the person who pulls marks needs.
     *
     * @return string[]
     */
    protected function marks_caps(): array {
        return ['block/coursesync:pullmarks', 'mod/assign:grade'];
    }

    /**
     * Queue a pull of marks for a person, ticking the one mark there is.
     *
     * @param \stdClass $person
     * @param string[]|null $picked null to tick the one mark the preview offers
     * @return \stdClass the job
     */
    protected function queue_marks(\stdClass $person, ?array $picked = null): \stdClass {
        if ($picked === null) {
            $this->setUser($person);
            $preview = marks_pull::preview($this->instanceid, $this->course->id, $this->source());
            $this->assertTrue($preview->success, (string) $preview->errorkey);
            $picked = array_map([grade_pull_result::class, 'key'], $preview->entries);
        }

        $job = job::queue_pull(history::KIND_MARKS, $this->instanceid, $this->course->id, (int) $person->id, $picked, [], false);
        $this->assertNotNull($job);

        return $job;
    }

    /**
     * Marks pulled by cron, as a person with only that permission, are written, and the job says where to look.
     */
    public function test_marks_are_pulled_by_cron_as_the_person_who_asked(): void {
        global $DB;

        $this->give_mark($this->there, $this->sam, 80, '<p>Good</p>');
        $person = $this->person_with($this->marks_caps());
        $job = $this->queue_marks($person);

        $this->assertSame(history::KIND_MARKS, $job->kind);

        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $job = job::get($job->id);
        $this->assertSame(job::STATUS_DONE, $job->status);
        $this->assertGreaterThan(0, $job->runid);
        $this->assertNull($job->params, 'What was ticked is not kept once the run is over.');

        $run = $DB->get_record('block_coursesync_run', ['id' => $job->runid], '*', MUST_EXIST);
        $this->assertSame(history::KIND_MARKS, $run->kind);
        $this->assertEquals($person->id, $run->userid);
        $this->assertSame(1, (int) $run->pulledcount);

        $grade = mark_writer::local_grade((int) $this->here->id, (int) $this->sam->id);
        $this->assertEquals(80, $grade->grade);
        $this->assertEquals($person->id, $grade->grader);
    }

    /**
     * Only what was ticked is pulled.
     */
    public function test_a_choice_that_matches_nothing_pulls_nothing(): void {
        $this->give_mark($this->there, $this->sam, 80);
        $person = $this->person_with($this->marks_caps());
        $job = $this->queue_marks($person, [sha1('not a mark')]);

        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $this->assertSame(job::STATUS_DONE, job::get($job->id)->status);
        $this->assertNull(mark_writer::local_grade((int) $this->here->id, (int) $this->sam->id));
    }

    /**
     * Submissions are pulled by cron as a person holding only that pull's permissions.
     */
    public function test_submissions_are_pulled_by_cron(): void {
        global $DB;

        $this->submit($this->sam, $this->there, 'My essay');
        $person = $this->person_with(array_merge(['block/coursesync:pullsubmissions'], submission_pull::MODULE_CAPABILITIES));
        $this->setUser($person);
        $preview = submission_pull::preview($this->instanceid, $this->course->id, $this->source());
        $this->assertTrue($preview->success, (string) $preview->errorkey);
        $job = job::queue_pull(
            history::KIND_SUBMISSIONS,
            $this->instanceid,
            $this->course->id,
            (int) $person->id,
            array_map([grade_pull_result::class, 'key'], $preview->entries),
            [],
            false
        );

        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $job = job::get($job->id);
        $this->assertSame(job::STATUS_DONE, $job->status);
        $this->assertSame(history::KIND_SUBMISSIONS, $DB->get_field('block_coursesync_run', 'kind', ['id' => $job->runid]));
        $this->assertTrue($DB->record_exists('assign_submission', ['assignment' => $this->here->id, 'userid' => $this->sam->id]));
    }

    /**
     * Grades are pulled by cron, and "everything" (no choice at all) is a thing grades can queue.
     */
    public function test_grades_are_pulled_by_cron_with_no_choice_at_all(): void {
        global $DB;

        $this->give_mark($this->there, $this->sam, 70);
        $person = $this->person_with(['block/coursesync:pullgrades', 'moodle/grade:edit']);
        $job = job::queue_pull(history::KIND_GRADES, $this->instanceid, $this->course->id, (int) $person->id, null, [], false);
        $this->assertNotNull($job);
        $this->assertNull(json_decode($job->params, true)['picked']);

        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $job = job::get($job->id);
        $this->assertSame(job::STATUS_DONE, $job->status, (string) $job->errorkey);
        $this->assertSame(history::KIND_GRADES, $DB->get_field('block_coursesync_run', 'kind', ['id' => $job->runid]));
    }

    /**
     * Nothing ticked is never queued, and the other two pages never ask for "everything".
     */
    public function test_an_empty_choice_is_never_queued(): void {
        $this->expectException(\coding_exception::class);
        job::queue_pull(history::KIND_MARKS, $this->instanceid, $this->course->id, 2, [], [], false);
    }

    /**
     * Marks and submissions always say what was ticked.
     */
    public function test_marks_need_a_choice(): void {
        $this->expectException(\coding_exception::class);
        job::queue_pull(history::KIND_MARKS, $this->instanceid, $this->course->id, 2, null, [], false);
    }

    /**
     * Only the four kinds can be queued as a pull.
     */
    public function test_activities_are_not_queued_as_a_pull(): void {
        $this->expectException(\coding_exception::class);
        job::queue_pull(history::KIND_ACTIVITIES, $this->instanceid, $this->course->id, 2, ['a'], [], false);
    }

    /**
     * Holding the permission for one kind of pull does not allow another: the check is the job's own kind's.
     */
    public function test_the_permission_is_that_of_the_kind(): void {
        $this->give_mark($this->there, $this->sam, 80);
        // Allowed to pull grades, not marks.
        $person = $this->person_with(['block/coursesync:pullgrades', 'moodle/grade:edit', 'mod/assign:grade']);
        $job = $this->queue_marks($person, [sha1('anything')]);

        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $job = job::get($job->id);
        $this->assertSame(job::STATUS_FAILED, $job->status);
        $this->assertSame('errorjobcapability', $job->errorkey);
        $this->assertNull(mark_writer::local_grade((int) $this->here->id, (int) $this->sam->id));
    }

    /**
     * The permission each kind needs is its own.
     */
    public function test_each_kind_has_its_own_capability(): void {
        $this->assertSame('block/coursesync:sync', job::capability_for(history::KIND_ACTIVITIES));
        $this->assertSame('block/coursesync:pullgrades', job::capability_for(history::KIND_GRADES));
        $this->assertSame('block/coursesync:pullsubmissions', job::capability_for(history::KIND_SUBMISSIONS));
        $this->assertSame('block/coursesync:pullmarks', job::capability_for(history::KIND_MARKS));
    }

    /**
     * A pull switched off while it waited does not run, and the job says so, rather than ending as if it had.
     */
    public function test_a_pull_switched_off_while_waiting_fails_with_its_reason(): void {
        $this->give_mark($this->there, $this->sam, 80);
        $person = $this->person_with($this->marks_caps());
        $job = $this->queue_marks($person);
        set_config('allowmarkspull', 0, 'block_coursesync');

        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $job = job::get($job->id);
        $this->assertSame(job::STATUS_FAILED, $job->status);
        $this->assertSame('errormarkspulloff', $job->errorkey);
        $this->assertSame(0, (int) $job->runid);
        $this->assertNull(mark_writer::local_grade((int) $this->here->id, (int) $this->sam->id));
    }

    /**
     * Progress is written for a pull too.
     */
    public function test_a_pull_reports_its_progress(): void {
        $this->give_mark($this->there, $this->sam, 80);
        $person = $this->person_with($this->marks_caps());
        $job = $this->queue_marks($person);

        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');

        $job = job::get($job->id);
        $this->assertSame(1, (int) $job->progresstotal);
        $this->assertSame('Essay', $job->progressname);
    }
}
