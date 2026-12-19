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
use Psr\Http\Message\RequestInterface;

/**
 * Tests for copying a whole course into a new one.
 *
 * The source site is this same test site: every call the plugin makes is answered by running the real web service
 * function it names, so both ends are tested together.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(course_copy::class)]
#[CoversClass(external\get_course_settings::class)]
#[CoversClass(external\get_course_file::class)]
final class course_copy_test extends advanced_testcase {
    /** @var \stdClass The course on the "source site". */
    protected \stdClass $source;

    /** @var \stdClass A course here whose block is connected. */
    protected \stdClass $start;

    /** @var int That block. */
    protected int $instanceid;

    /** @var string[] Functions the source pretends not to have, with the error code it answers instead. */
    protected array $broken = [];

    /**
     * A source course with settings, sections and activities, and a connected block in another course.
     */
    protected function setUp(): void {
        global $DB, $CFG;

        parent::setUp();
        require_once($CFG->dirroot . '/course/lib.php');

        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        set_config('enablecompletion', 1);
        $this->broken = [];

        $generator = $this->getDataGenerator();
        $this->source = $generator->create_course([
            'shortname' => 'SRC', 'fullname' => 'Source Course', 'numsections' => 3, 'format' => 'topics',
            'startdate' => 1750000000, 'enddate' => 1760000000, 'groupmode' => VISIBLEGROUPS, 'newsitems' => 3,
            'enablecompletion' => 1, 'showgrades' => 0, 'idnumber' => 'SRC-ID',
            'summary' => '<p>About <img src="@@PLUGINFILE@@/about.txt" alt="x"></p>', 'summaryformat' => FORMAT_HTML,
        ]);
        $context = \context_course::instance($this->source->id);
        $fs = get_file_storage();

        foreach (['summary' => 'about.txt', 'overviewfiles' => 'cover.jpg'] as $area => $filename) {
            $fs->create_file_from_string([
                'contextid' => $context->id, 'component' => 'course', 'filearea' => $area, 'itemid' => 0,
                'filepath' => '/', 'filename' => $filename,
            ], 'content of ' . $filename);
        }

        course_get_format($this->source)->update_course_format_options((object) ['coursedisplay' => 1]);
        $section = get_fast_modinfo($this->source)->get_section_info(3);
        \core_courseformat\formatactions::section($this->source)->update($section, ['name' => 'Empty but named']);
        $general = get_fast_modinfo($this->source)->get_section_info(0);
        \core_courseformat\formatactions::section($this->source)->update($general, ['name' => 'Start here']);
        $generator->create_module('page', ['course' => $this->source->id, 'name' => 'Notes', 'section' => 2]);

        // The announcements forum Moodle made for the source, with a description of the teacher's own.
        $DB->set_field('forum', 'intro', '<p>Read this first.</p>', ['course' => $this->source->id, 'type' => 'news']);

        $this->start = $generator->create_course(['shortname' => 'START']);
        $this->instanceid = $this->connected_block($this->start);
    }

    /**
     * Put a connected block on a course.
     *
     * @param \stdClass $course
     * @return int the block instance id
     */
    protected function connected_block(\stdClass $course): int {
        global $DB;

        $context = \context_course::instance($course->id);
        $page = new \moodle_page();
        $page->set_context($context);
        $page->set_course($course);
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-' . $course->format);
        $page->set_url('/course/view.php', ['id' => $course->id]);
        $page->blocks->add_region('side-pre');
        $page->blocks->load_blocks();
        $page->blocks->add_block('coursesync', 'side-pre', 0, false, 'course-view-*');

        $id = (int) $DB->get_field('block_instances', 'id', [
            'blockname' => 'coursesync', 'parentcontextid' => $context->id,
        ], MUST_EXIST);

        connection::set_url($id, $course->id, 'https://source.example.edu');
        connection::set_token($id, 'abcdef0123456789abcdef0123456789');
        connection::record_success($id, 'Source', '5.0');

        return $id;
    }

    /**
     * A source site that answers by running this site's own web service functions, as an administrator.
     *
     * @return http_client
     */
    protected function source_site(): http_client {
        $answer = function (RequestInterface $request): Response {
            global $USER, $PAGE;

            parse_str((string) $request->getBody(), $params);
            $function = $params['wsfunction'];
            unset($params['wstoken'], $params['wsfunction'], $params['moodlewsrestformat']);

            if (isset($this->broken[$function])) {
                return new Response(200, [], json_encode(['exception' => 'x', 'errorcode' => $this->broken[$function]]));
            }

            $class = '\\block_coursesync\\external\\' . substr($function, strlen('block_coursesync_'));
            $caller = $USER;
            $page = $PAGE;
            $PAGE = new \moodle_page();
            \core\session\manager::set_user(get_admin());

            try {
                $result = $class::execute(...$params);
                $result = \core_external\external_api::clean_returnvalue($class::execute_returns(), $result);
            } catch (\moodle_exception $e) {
                return new Response(200, [], json_encode(['exception' => 'x', 'errorcode' => $e->errorcode]));
            } finally {
                \core\session\manager::set_user($caller);
                $PAGE = $page;
            }

            return new Response(200, [], json_encode($result));
        };

        return new http_client(['mock' => new MockHandler(array_fill(0, 100, $answer))]);
    }

    /**
     * Copy the source course from the starting course, into the default category.
     *
     * @param string $shortname
     * @return course_copy_result
     */
    protected function copy(string $shortname = 'COPY'): course_copy_result {
        return course_copy::create(
            $this->instanceid,
            (int) $this->start->id,
            'SRC',
            (int) $this->start->category,
            '',
            $shortname,
            $this->source_site()
        );
    }

    /**
     * The new course has the source's settings, is hidden, takes no ID number and has a connected block; syncing it
     * brings every section, the activities and one announcements forum.
     */
    public function test_a_whole_course_is_copied(): void {
        global $DB;

        $result = $this->copy();

        $this->assertTrue($result->success, (string) $result->errorkey);
        $this->assertSame([], $result->notes);

        $course = $DB->get_record('course', ['id' => $result->courseid], '*', MUST_EXIST);
        $this->assertSame('Source Course', $course->fullname);
        $this->assertSame('COPY', $course->shortname);
        $this->assertSame('', $course->idnumber);
        $this->assertEquals(0, $course->visible);
        $this->assertEquals(1750000000, $course->startdate);
        $this->assertEquals(1760000000, $course->enddate);
        $this->assertEquals(VISIBLEGROUPS, $course->groupmode);
        // Not yet: with a number here, an edit of the course would make Moodle add its own announcements forum.
        $this->assertEquals(0, $course->newsitems);
        $this->assertSame(3, $result->newsitems);
        $this->assertEquals(1, $course->enablecompletion);
        $this->assertEquals(0, $course->showgrades);
        $this->assertStringContainsString('@@PLUGINFILE@@/about.txt', $course->summary);
        $this->assertEquals(1, course_get_format($course)->get_format_options()['coursedisplay']);

        $context = \context_course::instance($course->id);
        $fs = get_file_storage();

        foreach (['summary' => 'about.txt', 'overviewfiles' => 'cover.jpg'] as $area => $filename) {
            $file = $fs->get_file($context->id, 'course', $area, 0, '/', $filename);
            $this->assertNotFalse($file, $area);
            $this->assertSame('content of ' . $filename, $file->get_content());
        }

        $connection = connection::get($result->blockinstanceid);
        $this->assertTrue(connection::is_mapped($connection));
        $this->assertEquals($this->source->id, $connection->remotecourseid);
        $this->assertSame(connection::get_token($this->instanceid), connection::get_token($result->blockinstanceid));

        $run = syncer::run($result->blockinstanceid, $result->courseid, true, $this->source_site(), null, null, true);
        $this->assertTrue($run->success, (string) $run->errorkey);

        $modinfo = get_fast_modinfo($course->id);
        $this->assertSame('Start here', $modinfo->get_section_info(0)->name);
        $this->assertSame('Empty but named', $modinfo->get_section_info(3)->name);
        $names = array_map(static fn($cm) => $cm->name, $modinfo->get_instances_of('page'));
        $this->assertSame(['Notes'], array_values($names));
        // One announcements forum, and it is the source's copied, not one Moodle added for the new course.
        $forum = $DB->get_record('forum', ['course' => $course->id, 'type' => 'news'], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('forum', $forum->id, $course->id, false, MUST_EXIST);
        $this->assertStringStartsWith('coursesync-', $cm->idnumber);
        $this->assertStringContainsString('Read this first.', $forum->intro);

        course_copy::finish_announcements($result->courseid, $result->newsitems);
        $this->assertEquals(3, $DB->get_field('course', 'newsitems', ['id' => $course->id]));
    }

    /**
     * Someone without one of the three permissions makes no course.
     *
     * @param string $missing the permission not given
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('missing_provider')]
    public function test_each_permission_is_needed(string $missing): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        $coursecontext = \context_course::instance($this->start->id);
        $categorycontext = \context_coursecat::instance($this->start->category);
        $grants = [
            'block/coursesync:configure' => $coursecontext,
            'moodle/course:create' => $categorycontext,
            'block/coursesync:createcourse' => $categorycontext,
        ];

        foreach ($grants as $capability => $context) {
            if ($capability !== $missing) {
                assign_capability($capability, CAP_ALLOW, $roleid, \context_system::instance()->id, true);
            }
        }

        $this->getDataGenerator()->role_assign($roleid, $user->id, \context_system::instance()->id);
        $this->setUser($user);
        $courses = $DB->count_records('course');

        try {
            $this->copy();
            $this->fail('expected a refusal');
        } catch (\required_capability_exception $e) {
            $this->assertSame($courses, $DB->count_records('course'));
        }
    }

    /**
     * The permissions a copy needs.
     *
     * @return array
     */
    public static function missing_provider(): array {
        return [
            'configure' => ['block/coursesync:configure'],
            'create courses' => ['moodle/course:create'],
            'copy courses' => ['block/coursesync:createcourse'],
        ];
    }

    /**
     * A course creator given configure on the starting course is enrolled in the new course, so the queued sync runs
     * as them; only categories where they hold both permissions are offered.
     */
    public function test_a_course_creator_is_enrolled_and_can_sync(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $other = $generator->create_category();
        $user = $generator->create_user();
        $creator = $DB->get_field('role', 'id', ['shortname' => 'coursecreator'], MUST_EXIST);
        $categorycontext = \context_coursecat::instance($this->start->category);
        $generator->role_assign($creator, $user->id, $categorycontext->id);
        $roleid = $generator->create_role();
        assign_capability('block/coursesync:configure', CAP_ALLOW, $roleid, \context_system::instance()->id, true);
        $generator->role_assign($roleid, $user->id, \context_course::instance($this->start->id)->id);
        $this->setUser($user);

        // Somewhere they may create courses but not copy them is not offered.
        $createonly = $generator->create_category();
        $createrole = $generator->create_role();
        assign_capability('moodle/course:create', CAP_ALLOW, $createrole, \context_system::instance()->id, true);
        $generator->role_assign($createrole, $user->id, \context_coursecat::instance($createonly->id)->id);

        $categories = course_copy::categories();
        $this->assertArrayHasKey($this->start->category, $categories);
        $this->assertArrayNotHasKey($other->id, $categories);
        $this->assertArrayNotHasKey($createonly->id, $categories);

        $result = $this->copy();

        $this->assertTrue($result->success, (string) $result->errorkey);
        $context = \context_course::instance($result->courseid);
        $this->assertTrue(is_enrolled($context, $user, '', true));
        $this->assertTrue(has_capability('block/coursesync:sync', $context, $user));

        // Straight away, as the page does when runs are not in the background: the same request that enrolled them.
        $run = syncer::run($result->blockinstanceid, $result->courseid, true, $this->source_site(), null, null, true);
        $this->assertTrue($run->success, (string) $run->errorkey);
        $this->assertTrue($run->is_clean());
        $this->assertTrue($DB->record_exists('page', ['course' => $result->courseid, 'name' => 'Notes']));
    }

    /**
     * A queued copy edited before cron runs still gets the source's announcements forum, and the number of
     * announcements once it has.
     */
    public function test_an_edit_while_the_copy_waits_keeps_the_sources_forum(): void {
        global $DB;

        $result = $this->copy();
        job::use_client_for_tests($this->source_site());
        job::queue_activities($result->blockinstanceid, $result->courseid, (int) get_admin()->id, null, [], true, 3);

        $course = get_course($result->courseid);
        $course->visible = 1;
        update_course($course);

        $this->runAdhocTasks('\\block_coursesync\\task\\run_job');
        job::use_client_for_tests(null);

        $forum = $DB->get_record('forum', ['course' => $result->courseid, 'type' => 'news'], '*', MUST_EXIST);
        $this->assertStringContainsString('Read this first.', $forum->intro);
        $this->assertEquals(3, $DB->get_field('course', 'newsitems', ['id' => $result->courseid]));
    }

    /**
     * This site's own rules for course images hold for a copied one.
     */
    public function test_the_course_image_follows_this_sites_rules(): void {
        set_config('courseoverviewfileslimit', 0);

        $result = $this->copy();

        $this->assertContains('copycourseimage', $result->notes);
        $context = \context_course::instance($result->courseid);
        $fs = get_file_storage();
        $this->assertSame([], $fs->get_area_files($context->id, 'course', 'overviewfiles', 0, 'id', false));
        $this->assertNotFalse($fs->get_file($context->id, 'course', 'summary', 0, '/', 'about.txt'));
    }

    /**
     * Nor is a type this site does not accept as a course image.
     */
    public function test_a_course_image_of_a_type_not_accepted_is_left(): void {
        set_config('courseoverviewfilesext', '.png');

        $result = $this->copy();

        $this->assertContains('copycourseimage', $result->notes);
        $context = \context_course::instance($result->courseid);
        $this->assertSame([], get_file_storage()->get_area_files($context->id, 'course', 'overviewfiles', 0, 'id', false));
    }

    /**
     * A short name already in use makes no course, so a second click makes no second copy.
     */
    public function test_a_taken_short_name_makes_nothing(): void {
        global $DB;

        $this->assertTrue($this->copy()->success);
        $courses = $DB->count_records('course');

        $again = $this->copy();

        $this->assertSame('errorshortnametaken', $again->errorkey);
        $this->assertSame($courses, $DB->count_records('course'));
    }

    /**
     * A source without the new function still gives the course, sections and activities, and the teacher is told.
     */
    public function test_an_older_source_copies_without_settings(): void {
        global $DB;

        $this->broken = ['block_coursesync_get_course_settings' => 'invalidrecord'];

        $result = $this->copy();

        $this->assertTrue($result->success, (string) $result->errorkey);
        $this->assertSame(['copycoursenosettings'], $result->notes);
        $course = $DB->get_record('course', ['id' => $result->courseid], '*', MUST_EXIST);
        $this->assertSame('Source Course', $course->fullname);
        $this->assertSame('', $course->summary);
        $this->assertEquals(0, $course->visible);
    }

    /**
     * Any other failure reading the source makes no course.
     */
    public function test_a_failing_source_makes_nothing(): void {
        global $DB;

        $this->broken = ['block_coursesync_get_course_settings' => 'invalidtoken'];
        $courses = $DB->count_records('course');

        $result = $this->copy();

        $this->assertFalse($result->success);
        $this->assertSame($courses, $DB->count_records('course'));
        $this->resetDebugging();
    }

    /**
     * A failure after the course was made removes it again, so a retry is not met by "short name taken".
     */
    public function test_a_failure_after_the_course_exists_removes_it(): void {
        global $DB;

        $courses = $DB->count_records('course');

        $result = course_copy::create(
            $this->instanceid,
            (int) $this->start->id,
            'SRC',
            (int) $this->start->category,
            '',
            'HALF',
            $this->source_site(),
            static function (\stdClass $course): void {
                throw new \moodle_exception('generalexceptionmessage', 'error', '', 'forced');
            }
        );

        $this->assertFalse($result->success);
        $this->assertSame('errorcopyfailed', $result->errorkey);
        $this->assertSame($courses, $DB->count_records('course'));
        $this->assertFalse($DB->record_exists('course', ['shortname' => 'HALF']));
        $this->assertDebuggingCalled();

        // The same short name is free again.
        $this->assertTrue($this->copy('HALF')->success);
    }

    /**
     * A source that does not give its sections still gives a course, and the person is told.
     */
    public function test_missing_sections_are_reported(): void {
        $this->broken = ['block_coursesync_get_sections' => 'invalidrecord'];

        $result = $this->copy();

        $this->assertTrue($result->success, (string) $result->errorkey);
        $this->assertContains('copycoursenosections', $result->notes);
    }

    /**
     * A source course that cannot be found makes no course.
     */
    public function test_an_unknown_source_course_makes_nothing(): void {
        global $DB;

        $courses = $DB->count_records('course');
        $result = course_copy::create(
            $this->instanceid,
            (int) $this->start->id,
            'NOSUCH',
            (int) $this->start->category,
            '',
            'COPY',
            $this->source_site()
        );

        $this->assertSame('errorcoursenotfound', $result->errorkey);
        $this->assertSame($courses, $DB->count_records('course'));
        $this->resetDebugging();
    }

    /**
     * A format that is not here gives the site's default format, and says so.
     */
    public function test_a_format_that_is_not_installed_is_replaced(): void {
        global $DB;

        $DB->set_field('course', 'format', 'nosuchformat', ['id' => $this->source->id]);
        rebuild_course_cache($this->source->id, true);
        $this->broken = [];

        $result = $this->copy();

        $this->assertTrue($result->success, (string) $result->errorkey);
        $this->assertContains('copycourseformat', $result->notes);
        $this->assertSame(
            get_config('moodlecourse', 'format'),
            $DB->get_field('course', 'format', ['id' => $result->courseid])
        );
        $this->resetDebugging();
    }

    /**
     * The source gives nothing of a course the account may not sync, not even whether it exists.
     */
    public function test_the_source_functions_need_the_sync_permission(): void {
        $user = $this->getDataGenerator()->create_and_enrol($this->source, 'student');
        $this->setUser($user);

        foreach (
            [
                fn() => external\get_course_settings::execute((int) $this->source->id),
                fn() => external\get_course_file::execute((int) $this->source->id, 'summary', '/', 'about.txt'),
                fn() => external\get_course_settings::execute(SITEID),
            ] as $call
        ) {
            try {
                $call();
                $this->fail('expected a refusal');
            } catch (\moodle_exception $e) {
                $this->assertSame('errorcoursenotfound', $e->errorcode);
            }
        }
    }

    /**
     * The front page is not a course anyone copies, even for someone who may sync everything.
     */
    public function test_the_front_page_is_never_given(): void {
        try {
            external\get_course_settings::execute(SITEID);
            $this->fail('expected a refusal');
        } catch (\moodle_exception $e) {
            $this->assertSame('errorcoursenotfound', $e->errorcode);
        }
    }

    /**
     * Only the two course file areas can be read.
     */
    public function test_only_course_areas_are_served(): void {
        $this->expectException(\invalid_parameter_exception::class);
        external\get_course_file::execute((int) $this->source->id, 'section', '/', 'about.txt');
    }
}
