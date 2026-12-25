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
use block_coursesync\local\handler\handler_registry;
use core\http_client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What is left behind, and what is reported, when something fails while an
 * activity is being copied.
 *
 * A creation that does not finish must leave nothing: a course module left
 * carrying the source's identity would be taken for a copy on every later run.
 * And a failure after an activity has been copied must not report it as failed.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(syncer::class)]
#[CoversClass(\block_coursesync\local\course_modules::class)]
final class syncer_failure_test extends advanced_testcase {
    /** @var int The block instance these tests sync into. */
    protected int $instanceid = 0;

    /** @var \stdClass The destination course. */
    protected \stdClass $course;

    /**
     * Put a configured, mapped block instance in a fresh course.
     */
    protected function setUp(): void {
        global $CFG, $DB;

        parent::setUp();

        require_once($CFG->dirroot . '/blocks/coursesync/tests/fixtures/faulty_page_handler.php');

        $this->resetAfterTest();
        $this->setAdminUser();

        $this->course = $this->getDataGenerator()->create_course(['numsections' => 3]);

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
            course_result::success(42, 'REMOTE1', 'Remote Source Course', true, 1)
        );
    }

    /**
     * Put the shipped handler back.
     */
    protected function tearDown(): void {
        handler_registry::replace_for_testing('page', null);

        if (class_exists(faulty_page_handler::class, false)) {
            faulty_page_handler::$fail = [];
        }

        parent::tearDown();
    }

    /**
     * Have the page handler fail somewhere.
     *
     * @param string[] $where see faulty_page_handler::$fail
     * @return void
     */
    protected function fail_at(array $where): void {
        handler_registry::replace_for_testing('page', faulty_page_handler::class);
        faulty_page_handler::$fail = $where;
    }

    /**
     * One entry as change detection reports it.
     *
     * @param int $cmid
     * @param string $modname
     * @return array
     */
    protected function detected(int $cmid, string $modname = 'page'): array {
        return ['cmid' => $cmid, 'modname' => $modname, 'name' => 'Remote ' . $cmid, 'idnumber' => '', 'timemodified' => time()];
    }

    /**
     * A page as the source site sends it.
     *
     * @param int $cmid
     * @param string $name longer than the column holds makes page_add_instance() throw
     * @return Response
     */
    protected function payload(int $cmid, string $name = 'A page'): Response {
        return new Response(200, [], json_encode([
            'cmid' => $cmid,
            'modname' => 'page',
            'name' => $name,
            'idnumber' => '',
            'sectionnum' => 1,
            'visible' => true,
            'intro' => '',
            'introformat' => FORMAT_HTML,
            'timemodified' => time(),
            'settings' => [['name' => 'content', 'value' => '<p>Body.</p>']],
            'children' => [],
            'files' => [],
        ]));
    }

    /**
     * Run a sync against a source that gives these answers.
     *
     * @param array $activities what change detection reports
     * @param Response[] $payloads one for each activity fetched
     * @param int[]|null $chosen
     * @param int[] $questionsonly
     * @return sync_result
     */
    protected function pull(array $activities, array $payloads, ?array $chosen = null, array $questionsonly = []): sync_result {
        $client = new http_client(['mock' => new MockHandler(array_merge(
            [new Response(200, [], json_encode($activities)), new Response(200, [], '[]')],
            $payloads
        ))]);

        return syncer::run($this->instanceid, $this->course->id, true, $client, $chosen, $questionsonly);
    }

    /**
     * What a course holds: its modules, their contexts, its pages and its section listings.
     *
     * @return array
     */
    protected function contents(): array {
        global $DB;

        return [
            'modules' => array_keys($DB->get_records('course_modules', ['course' => $this->course->id], 'id', 'id')),
            'contexts' => $DB->count_records('context', ['contextlevel' => CONTEXT_MODULE]),
            'pages' => $DB->count_records('page', ['course' => $this->course->id]),
            'sequences' => $DB->get_records_menu('course_sections', ['course' => $this->course->id], 'section', 'id, sequence'),
        ];
    }

    /**
     * Assert nothing was left, allowing an untouched section to read as null or empty.
     *
     * @param array $before what contents() gave before the run
     * @return void
     */
    protected function assert_nothing_left(array $before): void {
        $after = $this->contents();
        $before['sequences'] = array_map('strval', $before['sequences']);
        $after['sequences'] = array_map('strval', $after['sequences']);

        $this->assertSame($before, $after);
    }

    /**
     * An add-instance function that throws leaves no course module, and the activity is still new next time.
     */
    public function test_a_failing_add_instance_leaves_nothing(): void {
        $before = $this->contents();

        $result = $this->pull([$this->detected(11)], [$this->payload(11, str_repeat('x', 2000))]);
        $this->assertDebuggingCalled();

        $this->assertSame(1, $result->count('failed'));
        $this->assert_nothing_left($before);
        $this->assertSame(0, syncer::find_existing($this->course->id, 11));

        $again = $this->pull([$this->detected(11)], [$this->payload(11)]);

        $this->assertSame(1, $again->count('created'));
        $this->assertSame(0, $again->count('conflict'));
    }

    /**
     * Where an activity can be when its creation gives up after the instance exists.
     *
     * @return array
     */
    public static function stages(): array {
        return ['not yet in a section' => ['unplaced'], 'already in its section' => ['placed']];
    }

    /**
     * A creation that fails late takes the instance, the module and its place with it.
     *
     * @param string $stage
     */
    #[DataProvider('stages')]
    public function test_a_late_failure_leaves_nothing(string $stage): void {
        $this->fail_at([$stage]);
        $before = $this->contents();

        $result = $this->pull([$this->detected(11)], [$this->payload(11)]);
        $this->assertDebuggingCalled();

        $this->assertSame(1, $result->count('failed'));
        $this->assert_nothing_left($before);
    }

    /**
     * An update whose fresh copy fails to build keeps the old one and leaves no second module.
     */
    public function test_a_failing_update_leaves_only_the_old_copy(): void {
        $this->pull([$this->detected(11)], [$this->payload(11)]);
        $old = syncer::find_existing($this->course->id, 11);
        $before = $this->contents();

        $result = $this->pull([$this->detected(11)], [$this->payload(11, str_repeat('x', 2000))], [11]);
        $this->assertDebuggingCalled();

        $this->assertSame(1, $result->count('failed'));
        $this->assert_nothing_left($before);
        $this->assertSame($old, syncer::find_existing($this->course->id, 11));
    }

    /**
     * Places a handler can fail once the activity is already there.
     *
     * @return array
     */
    public static function reports(): array {
        return ['lost_scale' => ['lost_scale'], 'notes' => ['notes']];
    }

    /**
     * A copied activity is reported as copied, and the teacher told to check it.
     *
     * @param string $where
     */
    #[DataProvider('reports')]
    public function test_a_failing_report_does_not_undo_a_copy(string $where): void {
        $this->fail_at([$where]);

        $result = $this->pull([$this->detected(11), $this->detected(12)], [$this->payload(11), $this->payload(12)]);
        $this->assertDebuggingCalledCount(2);

        $this->assertSame(2, $result->count('created'));
        $this->assertSame(0, $result->count('failed'));
        $this->assertSame(['syncnotesfailed'], $result->items[0]['notes']);
        $this->assertTrue(history::was_pulled_here($this->instanceid, 11, syncer::find_existing($this->course->id, 11)));
    }

    /**
     * The same for an update, where the old copy has already gone.
     */
    public function test_a_failing_report_does_not_undo_an_update(): void {
        $this->pull([$this->detected(11)], [$this->payload(11)]);
        $old = syncer::find_existing($this->course->id, 11);

        $this->fail_at(['notes']);
        $result = $this->pull([$this->detected(11)], [$this->payload(11)], [11]);
        $this->assertDebuggingCalled();

        $new = syncer::find_existing($this->course->id, 11);
        $this->assertNotSame($old, $new);
        $this->assertSame(1, $result->count('updated'));
        $this->assertSame(0, $result->count('failed'));
        $this->assertTrue(history::was_pulled_here($this->instanceid, 11, $new));
    }

    /**
     * A handler that cannot add to a refusal does not replace the reason for it.
     */
    public function test_failing_failure_notes_keep_the_reason(): void {
        $this->fail_at(['failure_notes']);

        $result = $this->pull([$this->detected(11)], [$this->payload(11)]);
        $this->assertDebuggingCalled();

        $this->assertSame('errorwronghandler', $result->items[0]['detail']);
    }

    /**
     * Something going wrong while only a quiz's questions are copied fails that quiz, not the run.
     */
    public function test_a_failure_copying_questions_does_not_end_the_run(): void {
        global $DB;

        // A list where a number belongs, which reading the answer throws on.
        $broken = new Response(200, [], json_encode(['cmid' => [1], 'modname' => 'quiz', 'name' => 'Broken']));

        $result = $this->pull(
            [$this->detected(11, 'quiz'), $this->detected(12)],
            [$broken, $this->payload(12)],
            [12],
            [11]
        );
        $this->assertDebuggingCalled();

        $this->assertSame(1, $result->count('failed'));
        $this->assertSame(1, $result->count('created'));
        $this->assertTrue($DB->record_exists('block_coursesync_run', ['id' => $result->runid]));
    }

    /**
     * A course module with no section, as a failed copy used to leave.
     *
     * @param array $fields what differs from an unfinished page carrying remote id 11
     * @return int the course module id, with its context
     */
    protected function leftover(array $fields = []): int {
        global $DB;

        $cmid = (int) $DB->insert_record('course_modules', $fields + [
            'course' => $this->course->id,
            'module' => $DB->get_field('modules', 'id', ['name' => 'page']),
            'instance' => 0,
            'section' => 0,
            'idnumber' => 'coursesync-11',
            'added' => time() - WEEKSECS,
        ]);
        \context_module::instance($cmid);

        return $cmid;
    }

    /**
     * Give a page's instance to a module with no section, as a late failure used to.
     *
     * @return int
     */
    protected function unplaced_page(): int {
        global $DB;

        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $instance = $page->id;
        $cmid = $this->leftover(['instance' => $instance]);
        // Only the leftover holds the instance.
        $DB->delete_records('course_modules', ['id' => $page->cmid]);
        $DB->set_field('course_sections', 'sequence', '', ['course' => $this->course->id]);
        \context_helper::delete_instance(CONTEXT_MODULE, $page->cmid);
        rebuild_course_cache($this->course->id, true);

        return $cmid;
    }

    /**
     * A leftover is offered as new, and looking at the list removes nothing.
     */
    public function test_a_leftover_is_listed_as_new(): void {
        global $DB;

        $cmid = $this->leftover();
        $client = new http_client(['mock' => new MockHandler([new Response(200, [], json_encode([$this->detected(11)]))])]);

        $candidates = syncer::list_candidates($this->instanceid, $this->course->id, true, $client);

        $this->assertCount(1, $candidates->new);
        $this->assertCount(0, $candidates->collisions);
        $this->assertTrue($DB->record_exists('course_modules', ['id' => $cmid]));
    }

    /**
     * Automatic runs and runs by hand.
     *
     * @return array
     */
    public static function runs(): array {
        return ['by hand' => [false], 'automatic' => [true]];
    }

    /**
     * A sync removes the leftover and copies the activity.
     *
     * @param bool $newonly
     */
    #[DataProvider('runs')]
    public function test_a_sync_replaces_a_leftover(bool $newonly): void {
        global $DB;

        $cmid = $this->leftover();
        $client = new http_client(['mock' => new MockHandler([
            new Response(200, [], json_encode([$this->detected(11)])),
            new Response(200, [], '[]'),
            $this->payload(11),
        ])]);

        $result = syncer::run($this->instanceid, $this->course->id, true, $client, null, [], false, $newonly);

        $this->assertSame(1, $result->count('created'));
        $this->assertFalse($DB->record_exists('course_modules', ['id' => $cmid]));
        $this->assertFalse($DB->record_exists('context', ['contextlevel' => CONTEXT_MODULE, 'instanceid' => $cmid]));
        $this->assertGreaterThan(0, syncer::find_existing($this->course->id, 11));
    }

    /**
     * A leftover that got as far as an instance goes too, when nobody has anything in it.
     */
    public function test_an_unused_instance_leftover_is_removed(): void {
        global $DB;

        $cmid = $this->unplaced_page();

        $result = $this->pull([$this->detected(11)], [$this->payload(11)]);

        $this->assertSame(1, $result->count('created'));
        $this->assertFalse($DB->record_exists('course_modules', ['id' => $cmid]));
        $this->assertSame(1, $DB->count_records('page', ['course' => $this->course->id]));
    }

    /**
     * One somebody has something in is kept, and the activity is still copied.
     */
    public function test_an_instance_leftover_with_work_is_kept(): void {
        global $DB;

        $cmid = $this->unplaced_page();
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $DB->insert_record('course_modules_completion', (object) [
            'coursemoduleid' => $cmid,
            'userid' => $student->id,
            'completionstate' => 1,
            'timemodified' => time(),
        ]);

        $result = $this->pull([$this->detected(11)], [$this->payload(11)]);

        $this->assertSame(1, $result->count('created'));
        $this->assertTrue($DB->record_exists('course_modules', ['id' => $cmid]));
        $this->assertNotSame($cmid, syncer::find_existing($this->course->id, 11));
    }

    /**
     * What a sync must not take for a leftover: a restore still being made has
     * no instance yet but has its section, and another course or another ID
     * number is not this sync's business.
     */
    public function test_other_unfinished_modules_are_left_alone(): void {
        global $DB;

        $section = $DB->get_field('course_sections', 'id', ['course' => $this->course->id, 'section' => 2]);
        $other = $this->getDataGenerator()->create_course();
        $kept = [
            $this->leftover(['section' => $section, 'idnumber' => 'coursesync-12']),
            $this->leftover(['course' => $other->id]),
            $this->leftover(['idnumber' => '']),
            $this->leftover(['idnumber' => 'coursesync-notes']),
        ];

        $this->pull([$this->detected(11)], [$this->payload(11)]);

        foreach ($kept as $cmid) {
            $this->assertTrue($DB->record_exists('course_modules', ['id' => $cmid]), (string) $cmid);
        }
    }
}
