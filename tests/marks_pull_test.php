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
use block_coursesync\local\marks;
use block_coursesync\local\submission_fixtures;
use core\http_client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\RequestInterface;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/local/source_on_this_site.php');
require_once(__DIR__ . '/local/submission_fixtures.php');
require_once(__DIR__ . '/local/mark_fixtures.php');

/**
 * Tests for pulling teachers' marks and written feedback into this site.
 *
 * The "other site" is this site: a source course holds the marks, a
 * destination course holds the copy of the assignment, and every call between
 * them runs the real source functions, so the description, the transfer and the
 * writing are exercised together.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(marks_pull::class)]
#[CoversClass(marks_result::class)]
#[CoversClass(mark_writer::class)]
final class marks_pull_test extends advanced_testcase {
    use local\source_on_this_site;
    use submission_fixtures;
    use mark_fixtures;

    /** @var \stdClass The course the work was handed in to. */
    protected \stdClass $source;

    /** @var \stdClass The destination course. */
    protected \stdClass $course;

    /** @var int The Course Sync block in the destination. */
    protected int $instanceid;

    /** @var \stdClass A student in both courses, username "sam". */
    protected \stdClass $sam;

    /** @var \stdClass The assignment on the source. */
    protected \stdClass $there;

    /** @var \stdClass The copy of it here. */
    protected \stdClass $here;

    /** @var callable[] Changes to what the source says, by function name. */
    protected array $tamper = [];

    /** @var array[] Parameters of every call the source received. */
    protected array $calls = [];

    /**
     * A source course with an assignment, a destination course with its copy,
     * a block mapped between them, and a student in both.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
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

        set_config('allowmarkspull', 1, 'block_coursesync');
        set_config('allowmarksexport', 1, 'block_coursesync');
    }

    /**
     * The source: this site's own functions, which a test can make lie.
     *
     * @return http_client
     */
    protected function source(): http_client {
        return new http_client(['mock' => function (RequestInterface $request) {
            parse_str((string) $request->getBody(), $params);
            $this->calls[] = $params;
            $function = (string) ($params['wsfunction'] ?? '');

            // The source answers as its own sync account, not as whoever is
            // pulling here.
            $puller = $GLOBALS['USER'];
            $this->setAdminUser();

            try {
                $body = $this->answer($function, $params);

                if (isset($this->tamper[$function])) {
                    $body = ($this->tamper[$function])($body, $params);
                }
            } catch (\moodle_exception $e) {
                $body = ['exception' => get_class($e), 'errorcode' => $e->errorcode, 'message' => $e->getMessage()];
            } finally {
                $this->setUser($puller);
            }

            return Create::promiseFor(new Response(200, ['Content-Type' => 'application/json'], json_encode($body)));
        }]);
    }

    /**
     * Preview a pull.
     *
     * @return grade_pull_result
     */
    protected function preview(): grade_pull_result {
        return marks_pull::preview($this->instanceid, $this->course->id, $this->source());
    }

    /**
     * Pull for real.
     *
     * @return grade_pull_result
     */
    protected function pull(): grade_pull_result {
        return marks_pull::run($this->instanceid, $this->course->id, $this->source());
    }

    /**
     * The one entry a pull produced.
     *
     * @param grade_pull_result $result
     * @return \stdClass
     */
    protected function only_entry(grade_pull_result $result): \stdClass {
        $this->assertTrue($result->success, (string) $result->errorkey);
        $this->assertCount(1, $result->entries);

        return $result->entries[0];
    }

    /**
     * Mark the student on the source.
     *
     * @param float|null $grade
     * @param string|null $comment
     * @param string[] $files
     * @return void
     */
    protected function mark_there(?float $grade, ?string $comment = null, array $files = []): void {
        $this->give_mark($this->there, $this->sam, $grade, $comment, $files);
    }

    /**
     * Mark the student here, as a teacher here would.
     *
     * @param float|null $grade
     * @param string|null $comment
     * @return void
     */
    protected function mark_here(?float $grade, ?string $comment = null): void {
        $this->give_mark($this->here, $this->sam, $grade, $comment);
    }

    /**
     * The assign_grades row of the student here, or null.
     *
     * @return \stdClass|null
     */
    protected function grade_here(): ?\stdClass {
        return mark_writer::local_grade((int) $this->here->id, (int) $this->sam->id);
    }

    /**
     * The comment text of the student's mark here.
     *
     * @return string|null
     */
    protected function comment_here(): ?string {
        global $DB;

        $grade = $this->grade_here();
        $text = $grade
            ? $DB->get_field('assignfeedback_comments', 'commenttext', marks::overall_comment((int) $grade->id))
            : false;

        return $text === false ? null : $text;
    }

    /**
     * What the gradebook shows for the student here.
     *
     * @return float|null
     */
    protected function gradebook_here(): ?float {
        $grades = grade_get_grades($this->course->id, 'mod', 'assign', $this->here->id, [$this->sam->id]);
        $final = $grades->items[0]->grades[$this->sam->id]->grade ?? null;

        return $final === null ? null : (float) $final;
    }

    /**
     * A preview shows what would happen and writes nothing.
     */
    public function test_a_preview_writes_nothing(): void {
        global $DB;

        $this->mark_there(80, 'Good');

        $entry = $this->only_entry($this->preview());

        $this->assertSame(grade_pull_result::ADD, $entry->outcome);
        $this->assertSame('sam', $entry->username);
        $this->assertEquals(80, $entry->grade);
        $this->assertNull($entry->localgrade);
        $this->assertNull($this->grade_here());
        $this->assertSame(0, $DB->count_records('block_coursesync_mark'));
        $this->assertSame(0, $DB->count_records('block_coursesync_run'));
    }

    /**
     * A pull writes a real assign grade and its comment, so the grader screen
     * and the gradebook agree; the person pulling is the grader.
     */
    public function test_a_pull_writes_the_grade_and_the_comment(): void {
        global $DB, $USER;

        $this->mark_there(80, '<p>Good work</p>', ['notes.txt' => 'see me']);

        $entry = $this->only_entry($this->pull());

        $this->assertSame(grade_pull_result::ADD, $entry->outcome);
        $this->assertNull($entry->reason);

        $grade = $this->grade_here();
        $this->assertEquals(80, $grade->grade);
        $this->assertEquals($USER->id, $grade->grader);
        $this->assertSame('<p>Good work</p>', $this->comment_here());
        $this->assertEquals(80, $this->gradebook_here());

        $files = get_file_storage()->get_area_files(
            \context_module::instance($this->here->cmid)->id,
            marks::COMPONENT,
            marks::AREA,
            $grade->id,
            'filename',
            false
        );
        $this->assertCount(1, $files);
        $this->assertSame('see me', reset($files)->get_content());

        $ledger = $DB->get_record('block_coursesync_mark', ['assignid' => $this->here->id, 'userid' => $this->sam->id]);
        $this->assertEquals($grade->id, $ledger->gradeid);
        $this->assertEquals($this->there->cmid, $ledger->remotecmid);
        $this->assertSame(40, strlen($ledger->fingerprint));
        $this->assertSame(40, strlen($ledger->localfingerprint));

        $run = $DB->get_record('block_coursesync_run', ['blockinstanceid' => $this->instanceid], '*', MUST_EXIST);
        $this->assertSame(history::KIND_MARKS, $run->kind);
        $this->assertEquals(1, $run->pulledcount);
        // Counts per assignment, never who or what.
        $this->assertStringNotContainsString('"sam"', $run->pulled);
        $this->assertStringNotContainsString('Good work', $run->pulled);
        $this->assertStringContainsString('"kind":"mark"', $run->pulled);
    }

    /**
     * A comment on its own comes across, with no number.
     */
    public function test_a_comment_only_mark(): void {
        $this->mark_there(null, 'Please resubmit');

        $this->assertSame(grade_pull_result::ADD, $this->only_entry($this->pull())->outcome);
        $this->assertSame('Please resubmit', $this->comment_here());
        $this->assertFalse(marks::is_marked($this->grade_here()));
        $this->assertNull($this->gradebook_here());
    }

    /**
     * A second pull of the same mark does nothing.
     */
    public function test_pulling_twice_changes_nothing(): void {
        global $DB;

        $this->mark_there(80, 'Good');
        $this->pull();
        $before = $this->grade_here();

        $entry = $this->only_entry($this->pull());

        $this->assertSame(grade_pull_result::SAME, $entry->outcome);
        $this->assertSame(1, $DB->count_records('assign_grades', ['assignment' => $this->here->id]));
        $this->assertSame(1, $DB->count_records('block_coursesync_mark'));
        $this->assertEquals($before->timemodified, $this->grade_here()->timemodified);
    }

    /**
     * A mark changed on the source replaces the one an earlier pull wrote, as
     * long as nobody here has touched it.
     */
    public function test_an_untouched_mark_is_updated(): void {
        $this->mark_there(60, 'Fine');
        $this->pull();
        $this->mark_there(75, 'Better now');

        $entry = $this->only_entry($this->pull());

        $this->assertSame(grade_pull_result::UPDATE, $entry->outcome);
        $this->assertEquals(75, $this->grade_here()->grade);
        $this->assertSame('Better now', $this->comment_here());
        $this->assertEquals(75, $this->gradebook_here());
    }

    /**
     * A mark someone here changed is kept, however the source changes.
     */
    public function test_a_mark_changed_here_is_kept(): void {
        $this->mark_there(60, 'Fine');
        $this->pull();
        $this->mark_here(65, 'My own view');
        $this->mark_there(75, 'Better now');

        $entry = $this->only_entry($this->pull());

        $this->assertSame(grade_pull_result::CONFLICT, $entry->outcome);
        $this->assertSame('markreasonchanged', $entry->reason);
        $this->assertEquals(65, $this->grade_here()->grade);
        $this->assertSame('My own view', $this->comment_here());
    }

    /**
     * A comment edited here counts as a change even when the number is the same.
     */
    public function test_a_comment_edited_here_is_kept(): void {
        $this->mark_there(60, 'Fine');
        $this->pull();
        $this->mark_here(60, 'Reworded by me');
        $this->mark_there(70, 'Fine');

        $this->assertSame(grade_pull_result::CONFLICT, $this->only_entry($this->pull())->outcome);
        $this->assertSame('Reworded by me', $this->comment_here());
    }

    /**
     * A mark that was here before, and that Course Sync did not write, is
     * kept - unless it already says the same.
     */
    public function test_an_existing_mark_is_kept_unless_identical(): void {
        $this->mark_there(80, 'Good');
        $this->mark_here(55, 'Mine');

        $entry = $this->only_entry($this->pull());
        $this->assertSame(grade_pull_result::CONFLICT, $entry->outcome);
        $this->assertSame('markreasonexists', $entry->reason);
        $this->assertEquals(55, $this->grade_here()->grade);

        $this->mark_here(80, 'Good');
        $this->assertSame(grade_pull_result::SAME, $this->only_entry($this->pull())->outcome);
    }

    /**
     * A mark that was pulled and then removed here is offered again, into the same record.
     */
    public function test_a_removed_mark_is_offered_again(): void {
        global $DB;

        $this->mark_there(80, 'Good');
        $this->pull();
        $grade = $this->grade_here();
        $DB->delete_records('assignfeedback_comments', ['grade' => $grade->id]);
        $row = $this->assign_object($this->here)->get_user_grade((int) $this->sam->id, false);
        $row->grade = -1;
        $this->assign_object($this->here)->update_grade($row);
        $ledgerrows = $DB->count_records('block_coursesync_mark');

        $this->mark_there(90, 'Even better');
        $entry = $this->only_entry($this->preview());
        $this->assertSame(grade_pull_result::ADD, $entry->outcome);
        $this->assertSame('markreasonreturned', $entry->reason);
        $this->assertFalse(marks::is_marked($this->grade_here()));

        $entry = $this->only_entry($this->pull());
        $this->assertSame(grade_pull_result::ADD, $entry->outcome);
        $this->assertTrue(marks::is_marked($this->grade_here()));
        $this->assertEquals(90, $this->grade_here()->grade);
        $this->assertSame($ledgerrows, $DB->count_records('block_coursesync_mark'));
    }

    /**
     * A mark is put into the range of the assignment it lands in.
     */
    public function test_marks_are_scaled_to_the_local_maximum(): void {
        global $DB;

        // The copy of the 100-point assignment here is out of 50.
        $DB->set_field('assign', 'grade', 50, ['id' => $this->here->id]);

        $this->mark_there(80, 'Good');
        $entry = $this->only_entry($this->pull());

        $this->assertEquals(40, $entry->grade);
        $this->assertEquals(40, $this->grade_here()->grade);
    }

    /**
     * Under a marking workflow, only a released mark is pulled, and it lands
     * released.
     */
    public function test_marking_workflow(): void {
        global $DB;

        $source = $this->markable($this->source, ['name' => 'Flow', 'markingworkflow' => 1]);
        $copy = $this->markable(
            $this->course,
            ['name' => 'Flow', 'markingworkflow' => 1],
            ['idnumber' => 'coursesync-' . $source->cmid]
        );
        $this->give_mark($source, $this->sam, 70, 'draft');

        $result = $this->pull();
        $entries = array_filter($result->entries, fn($e) => $e->cmid == $copy->cmid);
        $this->assertSame([], $entries);

        $object = $this->assign_object($source);
        $flags = $object->get_user_flags((int) $this->sam->id, true);
        $flags->workflowstate = marks::STATE_RELEASED;
        $object->update_user_flags($flags);

        $this->pull();

        $this->assertSame(
            marks::STATE_RELEASED,
            $DB->get_field('assign_user_flags', 'workflowstate', ['assignment' => $copy->id, 'userid' => $this->sam->id])
        );
        $this->assertEquals(70, $DB->get_field('assign_grades', 'grade', ['assignment' => $copy->id, 'userid' => $this->sam->id]));

        // Released means the student can see it, so the gradebook must have it.
        $book = grade_get_grades($this->course->id, 'mod', 'assign', $copy->id, [$this->sam->id]);
        $this->assertEquals(70, $book->items[0]->grades[$this->sam->id]->grade);
    }

    /**
     * Every reason a mark cannot be written is said, and nothing is written.
     */
    public function test_reasons_a_mark_is_not_written(): void {
        global $DB;

        $this->mark_there(80, 'Good');

        // Comments off here.
        $DB->set_field('assign_plugin_config', 'value', 0, [
            'assignment' => $this->here->id, 'plugin' => 'comments', 'subtype' => 'assignfeedback', 'name' => 'enabled',
        ]);
        $entry = $this->only_entry($this->pull());
        $this->assertSame('markreasonnocomments', $entry->reason);
        $this->assertNull($this->grade_here());
        $DB->set_field('assign_plugin_config', 'value', 1, [
            'assignment' => $this->here->id, 'plugin' => 'comments', 'subtype' => 'assignfeedback', 'name' => 'enabled',
        ]);

        // Graded on a scale here.
        $DB->set_field('assign', 'grade', -1, ['id' => $this->here->id]);
        $this->assertSame('markreasonlocalgrade', $this->only_entry($this->pull())->reason);
        $DB->set_field('assign', 'grade', 100, ['id' => $this->here->id]);

        // A team assignment here.
        $DB->set_field('assign', 'teamsubmission', 1, ['id' => $this->here->id]);
        $this->assertSame('subreasonteamlocal', $this->only_entry($this->pull())->reason);
        $DB->set_field('assign', 'teamsubmission', 0, ['id' => $this->here->id]);

        // Locked in the gradebook here.
        $item = $this->grade_item_here();
        $item->set_locked(time());
        $this->assertSame('markreasonlocked', $this->only_entry($this->pull())->reason);
        $item->set_locked(0);

        // And with every obstacle gone it goes through.
        $this->assertSame(grade_pull_result::ADD, $this->only_entry($this->pull())->outcome);
    }

    /**
     * The source's own reasons come through: a scale there, a team there.
     */
    public function test_the_sources_reasons(): void {
        global $DB;

        $this->mark_there(80, 'Good');
        $DB->set_field('assign', 'grade', -1, ['id' => $this->there->id]);

        $this->assertSame('markreasonscale', $this->only_entry($this->pull())->reason);

        $DB->set_field('assign', 'grade', 100, ['id' => $this->there->id]);
        $DB->set_field('assign', 'teamsubmission', 1, ['id' => $this->there->id]);
        $this->assertSame('markreasonteam', $this->only_entry($this->pull())->reason);
    }

    /**
     * An assignment deleted on the source is reported, not guessed at.
     */
    public function test_a_deleted_original_is_reported(): void {
        $this->mark_there(80, 'Good');
        \block_coursesync\local\course_modules::delete((int) $this->there->cmid);

        $entry = $this->only_entry($this->pull());

        $this->assertSame('subreasongone', $entry->reason);
        $this->assertNull($this->grade_here());
    }

    /**
     * A grade sync override that nobody has touched gives way to the real
     * grade; one a teacher here set does not.
     */
    public function test_a_grade_sync_override_is_released(): void {
        global $DB;

        $this->mark_there(80, 'Good');
        $item = $this->grade_item_here();
        $this->grade_sync_wrote($item, 70);
        $this->assertEquals(70, $this->gradebook_here());

        $result = $this->pull();

        $this->assertCount(1, $result->with_outcome(grade_pull_result::RELEASED));
        $this->assertEquals(80, $this->gradebook_here());
        $this->assertSame(0, $DB->count_records('block_coursesync_grade'));
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->sam->id]);
        $this->assertFalse($grade->is_overridden());
    }

    /**
     * An override a teacher changed after grade sync wrote it is theirs: the
     * real grade is written, the override stays.
     */
    public function test_an_override_changed_here_stays(): void {
        $this->mark_there(80, 'Good');
        $item = $this->grade_item_here();
        $this->grade_sync_wrote($item, 70);
        $item->update_final_grade($this->sam->id, 66, 'editgrade');

        $result = $this->pull();

        $this->assertSame([], $result->with_outcome(grade_pull_result::RELEASED));
        $this->assertEquals(80, $this->grade_here()->grade);
        $this->assertEquals(66, $this->gradebook_here());
    }

    /**
     * Once a marks pull has written a student's mark, grade sync leaves that
     * student's grade alone.
     */
    public function test_grade_sync_leaves_a_pulled_mark_alone(): void {
        $this->mark_there(80, 'Good');
        set_config('allowgradepull', 1, 'block_coursesync');
        set_config('allowgradeexport', 1, 'block_coursesync');
        $this->pull();

        $result = grade_pull::preview($this->instanceid, $this->course->id, $this->source());

        $entries = array_filter($result->entries, fn($e) => $e->cmid == $this->here->cmid && $e->username === 'sam');
        $this->assertNotEmpty($entries);

        foreach ($entries as $entry) {
            $this->assertSame(grade_pull_result::SKIPPED, $entry->outcome);
            $this->assertSame('gradeskipmarks', $entry->reason);
        }
    }

    /**
     * Pulling is refused when the site's switch is off, or the person may not.
     */
    public function test_switches_and_permission(): void {
        $this->mark_there(80, 'Good');

        set_config('allowmarkspull', 0, 'block_coursesync');
        $this->assertSame('errormarkspulloff', $this->pull()->errorkey);
        $this->assertNull($this->grade_here());
        set_config('allowmarkspull', 1, 'block_coursesync');

        set_config('allowmarksexport', 0, 'block_coursesync');
        $this->assertSame('errormarksexportoff', $this->pull()->errorkey);
        set_config('allowmarksexport', 1, 'block_coursesync');

        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->setUser($teacher);
        $this->assertSame('errornomarkspullpermission', $this->pull()->errorkey);
        $this->assertNull($this->grade_here());
    }

    /**
     * Only the students this person may reach are asked about, and the others
     * are not mentioned at all.
     */
    public function test_unknown_students_are_not_mentioned(): void {
        $pat = $this->getDataGenerator()->create_and_enrol($this->source, 'student', ['username' => 'pat']);
        $this->give_mark($this->there, $pat, 90, 'Pat only exists there');
        $this->mark_there(80, 'Good');

        $result = $this->pull();

        $this->assertSame(['sam'], array_column($result->entries, 'username'));
        $this->assertNotContains('pat', array_column($this->calls, 'usernames'));
    }

    /**
     * A file that does not arrive intact stops the student's mark, and writes
     * nothing for them.
     */
    public function test_a_corrupt_file_writes_nothing(): void {
        global $DB;

        $this->mark_there(80, 'Good', ['notes.txt' => 'abcdef']);
        $this->tamper['block_coursesync_get_mark_file'] = function (array $body): array {
            $body['content'] = base64_encode('XXXXXX');

            return $body;
        };

        $entry = $this->only_entry($this->pull());

        $this->assertSame(grade_pull_result::SKIPPED, $entry->outcome);
        $this->assertSame('subreasoncorrupt', $entry->reason);
        $this->assertNull($this->grade_here());
        $this->assertSame(0, $DB->count_records('block_coursesync_mark'));
    }

    /**
     * A source that lies about a file's name is not believed.
     */
    public function test_a_dishonest_file_description_is_refused(): void {
        $this->mark_there(80, 'Good', ['notes.txt' => 'abc']);
        $this->tamper['block_coursesync_get_marks'] = function (array $body): array {
            $body['items'][0]['marks'][0]['files'][0]['filepath'] = '/../../';

            return $body;
        };

        $this->assertSame('errorbadresponse', $this->pull()->errorkey);
        $this->assertNull($this->grade_here());
    }

    /**
     * A source that gives no usable maximum cannot have its marks scaled, and
     * must not take the pull down with a division by zero.
     */
    public function test_a_source_without_a_usable_maximum(): void {
        $this->mark_there(80, 'Good');

        foreach ([0, 0.0] as $max) {
            $this->tamper['block_coursesync_get_marks'] = function (array $body) use ($max): array {
                $body['items'][0]['grademax'] = $max;

                return $body;
            };
            $result = $this->pull();
            $this->assertTrue($result->success);
            $this->assertSame('markreasonbadmax', $this->only_entry($result)->reason);
            $this->assertNull($this->grade_here());
        }

        // Not a number a mark could be scaled by: the whole answer is refused.
        foreach (['1e999', -5] as $max) {
            $this->tamper['block_coursesync_get_marks'] = function (array $body) use ($max): array {
                $body['items'][0]['grademax'] = $max;

                return $body;
            };
            $this->assertSame('errorbadresponse', $this->pull()->errorkey);
            $this->assertNull($this->grade_here());
        }
    }

    /**
     * A mark that is not a finite number is not a mark.
     */
    public function test_an_infinite_mark_is_refused(): void {
        $this->mark_there(80, 'Good');
        $this->tamper['block_coursesync_get_marks'] = function (array $body): array {
            $body['items'][0]['marks'][0]['grade'] = '1e999';

            return $body;
        };

        $this->assertSame('errorbadresponse', $this->pull()->errorkey);
        $this->assertNull($this->grade_here());
    }

    /**
     * A mark outside what this assignment can hold is not written, however it
     * got there: a wrong maximum, a mark above it, a negative one.
     */
    public function test_a_mark_outside_the_range_is_not_written(): void {
        $this->mark_there(80, 'Good');

        // The source says it is out of 10, but sent 80: scaled it is 800 of 100.
        foreach ([['grademax', 10.0, 80], ['grade', 100.0, 5000], ['grade', 100.0, -7]] as [$field, $max, $value]) {
            $this->tamper['block_coursesync_get_marks'] = function (array $body) use ($field, $max, $value): array {
                $body['items'][0]['grademax'] = $max;

                if ($field === 'grade') {
                    $body['items'][0]['marks'][0]['grade'] = $value;
                }

                return $body;
            };
            $entry = $this->only_entry($this->pull());
            $this->assertSame(grade_pull_result::SKIPPED, $entry->outcome);
            $this->assertSame('markreasonoutofrange', $entry->reason);
            $this->assertNull($this->grade_here());
        }

        // The top of the range is fine.
        $this->tamper['block_coursesync_get_marks'] = function (array $body): array {
            $body['items'][0]['marks'][0]['grade'] = 100;

            return $body;
        };
        $this->assertSame(grade_pull_result::ADD, $this->only_entry($this->pull())->outcome);
    }

    /**
     * A feedback comment from the other site is cleaned before it is stored,
     * and pulling it again is still "the same".
     */
    public function test_a_comment_from_the_other_site_is_cleaned(): void {
        $this->mark_there(80, 'Good work');
        $this->tamper['block_coursesync_get_marks'] = static function (array $body): array {
            $body['items'][0]['marks'][0]['comment'] =
                '<p>Good work</p><script>alert(1)</script><a href="x" onclick="y()">link</a>';
            $body['items'][0]['marks'][0]['commentformat'] = FORMAT_HTML;

            return $body;
        };

        $this->assertSame(grade_pull_result::ADD, $this->only_entry($this->pull())->outcome);
        $stored = $this->comment_here();
        $this->assertStringContainsString('Good work', $stored);
        $this->assertStringNotContainsString('<script', $stored);
        $this->assertStringNotContainsString('onclick', $stored);

        $this->assertSame(grade_pull_result::SAME, $this->only_entry($this->pull())->outcome);
    }

    /**
     * An update that fails while the new files are being put in place leaves
     * the earlier feedback file readable.
     */
    public function test_a_failed_update_keeps_the_earlier_feedback_file(): void {
        global $DB;

        // The write's own transaction has to be the outermost one, or its rollback
        // only marks the test's and nothing is undone.
        $this->preventResetByRollback();

        $this->mark_there(80, 'Good', ['notes.txt' => 'the earlier file']);
        $this->assertSame(grade_pull_result::ADD, $this->only_entry($this->pull())->outcome);
        $ledger = $DB->get_record('block_coursesync_mark', ['userid' => $this->sam->id], '*', MUST_EXIST);
        $cm = get_fast_modinfo($this->course)->get_cm($this->here->cmid);
        $context = \context_module::instance($cm->id);

        $good = make_request_directory() . '/good';
        file_put_contents($good, 'a different file');
        $file = static fn(string $name): array => [
            'area' => 'feedback', 'filepath' => '/', 'filename' => $name, 'timemodified' => 0, 'filesize' => 16,
        ];
        $mark = (object) [
            'username' => 'sam', 'attemptnumber' => 0, 'timemodified' => 2, 'grade' => 90.0,
            'comment' => 'Better', 'commentformat' => FORMAT_HTML,
            'files' => [$file('b.txt'), $file('c.txt')], 'fingerprint' => sha1('second'),
        ];
        $run = (object) ['course' => $this->course, 'blockinstanceid' => $this->instanceid];

        try {
            mark_writer::write(
                $run,
                $cm,
                $mark,
                90.0,
                $this->sam,
                (int) $this->there->cmid,
                $ledger,
                [$good, make_request_directory() . '/missing']
            );
            $this->fail('The write should have failed.');
        } catch (\Throwable $e) {
            $this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
        }

        $this->assertSame('Good', $this->comment_here());
        $grade = $this->grade_here();
        $files = get_file_storage()->get_area_files($context->id, marks::COMPONENT, marks::AREA, $grade->id, 'id', false);
        $this->assertCount(1, $files);
        $kept = reset($files);
        $this->assertSame('notes.txt', $kept->get_filename());
        $this->assertSame('the earlier file', $kept->get_content());
    }

    /**
     * The right to grade is checked for the course, but a permission taken away
     * on one assignment still holds: that assignment is left out, and the
     * source is not asked about it.
     */
    public function test_a_permission_missing_in_one_assignment_is_respected(): void {
        global $DB;

        [$there2, $here2] = $this->second_marked();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        $this->setUser($teacher);

        $this->assertCount(2, array_filter(
            marks_pull::preview($this->instanceid, $this->course->id, $this->source())->entries,
            fn($entry) => $entry->outcome === grade_pull_result::ADD
        ));

        assign_capability('mod/assign:grade', CAP_PROHIBIT, $roleid, \context_module::instance($this->here->cmid)->id, true);
        $this->calls = [];
        $result = marks_pull::run($this->instanceid, $this->course->id, $this->source());

        $this->assertTrue($result->success);
        $byid = array_column($result->entries, null, 'cmid');
        $this->assertSame(grade_pull_result::SKIPPED, $byid[$this->here->cmid]->outcome);
        $this->assertSame('subreasonnomodulepermission', $byid[$this->here->cmid]->reason);
        $this->assertSame(grade_pull_result::KIND_MARK, $byid[$this->here->cmid]->kind);
        $this->assertSame(grade_pull_result::ADD, $byid[$here2->cmid]->outcome);
        $this->assertNull($this->grade_here());

        $asked = array_merge(...array_map(fn($call) => $call['cmids'] ?? [], array_filter(
            $this->calls,
            fn($call) => ($call['wsfunction'] ?? '') === 'block_coursesync_get_marks'
        )));
        $this->assertSame([$there2->cmid], array_map('intval', $asked));
    }

    /**
     * The source's reason for skipping an assignment is turned into a language
     * string, so one this version does not know must not be: it is "unknown".
     */
    public function test_an_unknown_reason_from_the_source_is_not_trusted(): void {
        $this->mark_there(80, 'Good');

        $cases = ['madeup' => 'markreasonunknown', 'Evil_Key' => 'markreasonunknown', 'scale' => 'markreasonscale'];

        foreach ($cases as $sent => $expected) {
            $this->tamper['block_coursesync_get_marks'] = static function (array $body) use ($sent): array {
                $body['items'][0]['reason'] = $sent;

                return $body;
            };
            $entry = $this->only_entry($this->pull());
            $this->assertSame($expected, $entry->reason);
            $this->assertTrue(get_string_manager()->string_exists($entry->reason, 'block_coursesync'));
        }
    }

    /**
     * The grade item of the assignment here.
     *
     * @return \grade_item
     */
    protected function grade_item_here(): \grade_item {
        return \grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'assign',
            'iteminstance' => $this->here->id,
            'itemnumber' => 0,
        ]);
    }

    /**
     * Only the grade_sync side: write the override grade sync would, with its record.
     *
     * @param \grade_item $item
     * @param float $grade
     * @return void
     */
    protected function grade_sync_wrote(\grade_item $item, float $grade): void {
        global $DB;

        $item->update_final_grade($this->sam->id, $grade, grade_pull::SOURCE, 'sync feedback', FORMAT_HTML);
        $stored = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->sam->id]);
        $DB->insert_record('block_coursesync_grade', (object) [
            'blockinstanceid' => $this->instanceid,
            'courseid' => $this->course->id,
            'userid' => $this->sam->id,
            'gradeitemid' => $item->id,
            'remotecmid' => $this->there->cmid,
            'itemnumber' => 0,
            'finalgrade' => $stored->finalgrade,
            'feedbackhash' => sha1((string) $stored->feedback),
            'remotetime' => time(),
            'timepulled' => time(),
        ]);
    }

    /**
     * A comment on its own, with no number, is still a mark here: it is not
     * written over.
     */
    public function test_a_comment_only_mark_here_is_in_the_way(): void {
        $this->mark_there(80, 'Good');
        $this->mark_here(null, 'I wrote this');

        $entry = $this->only_entry($this->pull());

        $this->assertSame(grade_pull_result::CONFLICT, $entry->outcome);
        $this->assertSame('I wrote this', $this->comment_here());
        $this->assertFalse(marks::is_marked($this->grade_here()));
    }

    /**
     * A second marked assignment, copied the same way.
     *
     * @return array [the one on the source, the copy here]
     */
    protected function second_marked(): array {
        $there = $this->markable($this->source, ['name' => 'Essay two']);
        $here = $this->markable($this->course, ['name' => 'Essay two'], ['idnumber' => 'coursesync-' . $there->cmid]);
        $this->give_mark($there, $this->sam, 70, 'Second');
        $this->mark_there(80, 'First');

        return [$there, $here];
    }

    /**
     * Only the ticked assignments are pulled; the other is left for later, and
     * the source is not even asked about it.
     */
    public function test_only_the_chosen_assignments_are_pulled(): void {
        global $DB;

        [$there2, $here2] = $this->second_marked();

        $result = marks_pull::run($this->instanceid, $this->course->id, $this->source(), [$there2->cmid]);

        $this->assertTrue($result->success);
        $this->assertSame([$here2->cmid], array_values(array_unique(array_column($result->entries, 'cmid'))));
        $this->assertNull($this->grade_here());
        $this->assertEquals(70, $DB->get_field('assign_grades', 'grade', ['assignment' => $here2->id, 'userid' => $this->sam->id]));

        $asked = array_merge(...array_map(fn($call) => $call['cmids'] ?? [], array_filter(
            $this->calls,
            fn($call) => ($call['wsfunction'] ?? '') === 'block_coursesync_get_marks'
        )));
        $this->assertSame([$there2->cmid], array_map('intval', $asked));

        $this->assertSame(grade_pull_result::ADD, $this->only_entry(
            marks_pull::preview($this->instanceid, $this->course->id, $this->source(), [$this->there->cmid])
        )->outcome);
    }

    /**
     * Ticking nothing pulls nothing, and an id that is not one of this
     * course's copies matches nothing - a selection can only narrow a pull.
     */
    public function test_a_selection_can_only_narrow_a_pull(): void {
        global $DB;

        $this->second_marked();

        foreach ([[], [999999]] as $only) {
            $result = marks_pull::run($this->instanceid, $this->course->id, $this->source(), $only);

            $this->assertTrue($result->success);
            $this->assertSame([], $result->entries);
        }

        $this->assertSame(0, $DB->count_records('block_coursesync_mark'));
        $this->assertNull($this->grade_here());
    }

    /**
     * Without a selection, everything is pulled as before.
     */
    public function test_no_selection_pulls_everything(): void {
        [, $here2] = $this->second_marked();

        $result = $this->pull();

        $this->assertEqualsCanonicalizing(
            [$this->here->cmid, $here2->cmid],
            array_unique(array_column($result->entries, 'cmid'))
        );
    }

    /**
     * A failing mark must not add an attempt here.
     *
     * mod_assign's update_grade() reopens the submission when the assignment
     * is set to reopen until the student passes, a pass mark is set and the
     * grade just written fails. The source's teacher already decided whether
     * to give another go; the pull only brings the mark across.
     */
    public function test_a_failing_mark_does_not_reopen_the_assignment_here(): void {
        global $DB;

        $DB->update_record('assign', (object) [
            'id' => $this->here->id,
            'attemptreopenmethod' => ASSIGN_ATTEMPT_REOPEN_METHOD_UNTILPASS,
            'maxattempts' => ASSIGN_UNLIMITED_ATTEMPTS,
        ]);
        $item = $this->grade_item_here();
        $item->gradepass = 50;
        $item->update();

        $this->mark_there(20, 'Not yet.');

        $entry = $this->only_entry($this->pull());

        $this->assertSame(grade_pull_result::ADD, $entry->outcome);
        $this->assertSame(
            1,
            $DB->count_records('assign_submission', ['assignment' => $this->here->id, 'userid' => $this->sam->id]),
            'The pull added an attempt that the source never described.'
        );
        $this->assertEquals(20, $this->grade_here()->grade);
    }

    /**
     * The record says which attempt here the mark was written to - the
     * student's latest, which is not always the first - so that the record for
     * each attempt can later be told apart.
     */
    public function test_the_record_says_which_attempt_the_mark_went_to(): void {
        global $DB;

        $this->submit($this->sam, $this->here, 'first go');
        $this->reopen($this->here, $this->sam);
        $this->mark_there(60, 'Fine');

        $this->only_entry($this->pull());

        $attempts = ['assignment' => $this->here->id, 'userid' => $this->sam->id];
        $this->assertSame(2, $DB->count_records('assign_submission', $attempts));
        $by = ['assignid' => $this->here->id, 'userid' => $this->sam->id];
        $ledger = $DB->get_record('block_coursesync_mark', $by, '*', MUST_EXIST);

        $this->assertSame(1, (int) $this->grade_here()->attemptnumber);
        $this->assertSame(1, (int) $ledger->attemptnumber);
        $this->assertSame((int) $this->grade_here()->id, (int) $ledger->gradeid);

        // Pulled again and changed on the source: the same record, not a second.
        $this->mark_there(80, 'Better');
        $this->pull();

        $this->assertSame(1, $DB->count_records('block_coursesync_mark', ['assignid' => $this->here->id]));
        $this->assertSame(1, (int) $DB->get_field('block_coursesync_mark', 'attemptnumber', ['id' => $ledger->id]));
    }

    /**
     * Only the ticked marks are written. A mark left unticked is skipped with
     * its own reason, leaves no record, and is offered again next time.
     */
    public function test_only_the_ticked_marks_are_pulled(): void {
        global $DB;

        [, $here2] = $this->second_marked();
        $ticks = [];

        foreach ($this->preview()->entries as $entry) {
            if ($entry->cmid === (int) $here2->cmid) {
                $ticks[grade_pull_result::key($entry)] = true;
            }
        }

        $this->assertCount(1, $ticks);
        $result = marks_pull::run($this->instanceid, $this->course->id, $this->source(), null, false, $ticks);
        $outcomes = [];

        foreach ($result->entries as $entry) {
            $outcomes[$entry->cmid] = $entry->outcome . ':' . $entry->reason;
        }

        $this->assertSame('skipped:subreasonnotchosen', $outcomes[$this->here->cmid]);
        $this->assertSame('add:', $outcomes[$here2->cmid]);
        $this->assertNull($this->grade_here());
        $this->assertSame(1, $DB->count_records('block_coursesync_mark'));
        $this->assertEquals(70, $DB->get_field('assign_grades', 'grade', ['assignment' => $here2->id, 'userid' => $this->sam->id]));

        // The one left out is still there to pull.
        $this->assertSame(grade_pull_result::ADD, $this->only_entry(
            marks_pull::preview($this->instanceid, $this->course->id, $this->source(), [$this->there->cmid])
        )->outcome);
    }

    /**
     * A selection that matches nothing writes nothing: an empty one, or keys
     * that name no mark in this pull. It can only narrow.
     */
    public function test_a_selection_that_matches_nothing_writes_nothing(): void {
        global $DB;

        $this->second_marked();

        foreach ([[], ['0123456789abcdef' => true]] as $chosen) {
            $result = marks_pull::run($this->instanceid, $this->course->id, $this->source(), null, false, $chosen);

            $this->assertTrue($result->success);
            $this->assertNotEmpty($result->entries);

            foreach ($result->entries as $entry) {
                $this->assertSame('skipped:subreasonnotchosen', $entry->outcome . ':' . $entry->reason);
            }
        }

        $this->assertSame(0, $DB->count_records('block_coursesync_mark'));
        $this->assertNull($this->grade_here());
    }

    /**
     * On Moodle 5.3 a marker's own comment never travels: the overall one does.
     */
    public function test_only_the_overall_comment_travels(): void {
        [$source, $copy] = $this->marked_in_two_places();
        $this->marker_comments($source, 'A marker wrote this');
        $this->give_mark($source, $this->sam, 70, 'The overall comment');
        $this->release($source);

        $this->assertSame(grade_pull_result::ADD, $this->only_entry($this->pull())->outcome);

        $this->assertSame(['overall' => 'The overall comment'], $this->comment_rows($copy));
        $this->assertSame(grade_pull_result::SAME, $this->only_entry($this->pull())->outcome);
    }

    /**
     * A marker's comment here counts as a mark here: nothing is written over
     * their work, and nothing is released.
     */
    public function test_a_markers_comment_here_keeps_the_mark(): void {
        global $DB;

        [$source, $copy] = $this->marked_in_two_places();
        $this->give_mark($source, $this->sam, 70, 'The overall comment');
        $this->release($source);
        $this->marker_comments($copy, 'Still being marked here');

        $entry = $this->only_entry($this->pull());

        $this->assertSame(grade_pull_result::CONFLICT, $entry->outcome);
        $this->assertSame('markreasonexists', $entry->reason);
        $this->assertSame(['marker' => 'Still being marked here'], $this->comment_rows($copy));
        $this->assertNotSame(marks::STATE_RELEASED, (string) $DB->get_field('assign_user_flags', 'workflowstate', [
            'assignment' => $copy->id,
            'userid' => $this->sam->id,
        ]));
    }

    /**
     * A marker who comments here after a pull has touched the mark, so a change
     * on the source no longer replaces it.
     */
    public function test_a_marker_comment_after_a_pull_keeps_the_mark(): void {
        [$source, $copy] = $this->marked_in_two_places();
        $this->give_mark($source, $this->sam, 70, 'First');
        $this->release($source);
        $this->pull();

        $this->marker_comments($copy, 'A second opinion');
        $this->give_mark($source, $this->sam, 75, 'Second');

        $entry = $this->only_entry($this->pull());

        $this->assertSame(grade_pull_result::CONFLICT, $entry->outcome);
        $this->assertSame('markreasonchanged', $entry->reason);
        $this->assertSame(['overall' => 'First', 'marker' => 'A second opinion'], $this->comment_rows($copy));
    }

    /**
     * Writing and rewriting a mark leaves a marker's row where it is, such as
     * one whose comment the marker has since emptied.
     */
    public function test_writing_leaves_a_markers_row_in_place(): void {
        [$source, $copy] = $this->marked_in_two_places();
        $this->marker_comments($copy, 'Thought better of this');
        $this->marker_comments($copy, '');
        $this->give_mark($source, $this->sam, 70, 'First');
        $this->release($source);

        $this->assertSame(grade_pull_result::ADD, $this->only_entry($this->pull())->outcome);
        $this->assertSame(['marker' => '', 'overall' => 'First'], $this->comment_rows($copy));

        $this->give_mark($source, $this->sam, 75, 'Second');

        $this->assertSame(grade_pull_result::UPDATE, $this->only_entry($this->pull())->outcome);
        $this->assertSame(['marker' => '', 'overall' => 'Second'], $this->comment_rows($copy));
    }

    /**
     * An assignment on each side that uses markers, which only Moodle 5.3 and
     * later give comments of their own. Skips the test before that.
     *
     * @return \stdClass[] the source's module and the copy here
     */
    protected function marked_in_two_places(): array {
        global $DB;

        if (!$DB->get_manager()->field_exists('assignfeedback_comments', 'mark')) {
            $this->markTestSkipped('Markers have no comments of their own before Moodle 5.3.');
        }

        $settings = ['name' => 'Marked', 'markingworkflow' => 1, 'markingallocation' => 1];
        $source = $this->markable($this->source, $settings);
        $copy = $this->markable($this->course, $settings, ['idnumber' => 'coursesync-' . $source->cmid]);

        return [$source, $copy];
    }

    /**
     * An allocated marker saves a comment for the student, through mod_assign's
     * own marker view.
     *
     * @param \stdClass $module
     * @param string $text
     * @return void
     */
    protected function marker_comments(\stdClass $module, string $text): void {
        global $DB;

        $marker = $DB->get_record('user', ['username' => 'marker'])
            ?: $this->getDataGenerator()->create_user(['username' => 'marker']);
        $this->getDataGenerator()->enrol_user($marker->id, $module->course, 'editingteacher');
        $allocation = ['assignment' => $module->id, 'student' => $this->sam->id, 'marker' => $marker->id];

        if (!$DB->record_exists('assign_allocated_marker', $allocation)) {
            $DB->insert_record('assign_allocated_marker', (object) $allocation);
        }

        $this->setUser($marker);

        $assign = $this->assign_object($module);
        $assign->set_is_marking(true);
        $assign->save_grade((int) $this->sam->id, (object) [
            'grade' => '',
            'attemptnumber' => -1,
            'workflowstate' => 'inmarking',
            'assignfeedbackcomments_editor' => [
                'text' => $text,
                'format' => FORMAT_HTML,
                'itemid' => file_get_unused_draft_itemid(),
            ],
        ]);

        $this->setAdminUser();
    }

    /**
     * Release the student's mark in a marking workflow.
     *
     * @param \stdClass $module
     * @return void
     */
    protected function release(\stdClass $module): void {
        $assign = $this->assign_object($module);
        $flags = $assign->get_user_flags((int) $this->sam->id, true);
        $flags->workflowstate = marks::STATE_RELEASED;
        $assign->update_user_flags($flags);
    }

    /**
     * Every comment row of the student in an assignment, oldest first.
     *
     * @param \stdClass $module
     * @return string[] "overall" or "marker" => comment text
     */
    protected function comment_rows(\stdClass $module): array {
        global $DB;

        $rows = [];

        foreach ($DB->get_records('assignfeedback_comments', ['assignment' => $module->id], 'id') as $row) {
            $rows[$row->mark === null ? 'overall' : 'marker'] = (string) $row->commenttext;
        }

        $this->assertCount($DB->count_records('assignfeedback_comments', ['assignment' => $module->id]), $rows);

        return $rows;
    }

    /**
     * A copy under a marking workflow with the source's released mark of 70 pulled into it, then put
     * in the state versions 1.22.0 to 1.37.1 left it in: the grade saved while the workflow still
     * held it back, so the gradebook was sent nothing, and released after.
     *
     * @return \stdClass the copy
     */
    protected function gradebook_left_empty(): \stdClass {
        $source = $this->markable($this->source, ['name' => 'Flow', 'markingworkflow' => 1]);
        $copy = $this->markable(
            $this->course,
            ['name' => 'Flow', 'markingworkflow' => 1],
            ['idnumber' => 'coursesync-' . $source->cmid]
        );
        $this->give_mark($source, $this->sam, 70, 'Fine');
        $object = $this->assign_object($source);
        $flags = $object->get_user_flags((int) $this->sam->id, true);
        $flags->workflowstate = marks::STATE_RELEASED;
        $object->update_user_flags($flags);
        $this->pull();

        $cm = get_coursemodule_from_id('assign', $copy->cmid);
        $assign = new local\mark_assign(\context_module::instance($copy->cmid), $cm, $this->course);
        $flags = $assign->get_user_flags((int) $this->sam->id, true);
        $flags->workflowstate = 'inmarking';
        $assign->update_user_flags($flags);
        $row = $assign->get_user_grade((int) $this->sam->id, true);
        $assign->update_grade($row);
        $flags->workflowstate = marks::STATE_RELEASED;
        $assign->update_user_flags($flags);

        $this->assertNull($this->book($copy), 'the old order should have left the gradebook empty');

        return $copy;
    }

    /**
     * What the gradebook shows for the student in an assignment.
     *
     * @param \stdClass $copy
     * @return float|null
     */
    protected function book(\stdClass $copy): ?float {
        $grades = grade_get_grades($this->course->id, 'mod', 'assign', $copy->id, [$this->sam->id]);
        $final = $grades->items[0]->grades[$this->sam->id]->grade ?? null;

        return $final === null ? null : (float) $final;
    }

    /**
     * The entry about the student in one copy.
     *
     * @param grade_pull_result $result
     * @param \stdClass $copy
     * @return \stdClass
     */
    protected function entry_in(grade_pull_result $result, \stdClass $copy): \stdClass {
        $entries = array_values(array_filter($result->entries, fn($e) => $e->cmid == $copy->cmid && $e->userid));
        $this->assertCount(1, $entries);

        return $entries[0];
    }

    /**
     * A mark pulled before the fix, released but never in the gradebook, is offered, and ticking it
     * puts it there; nothing else about it changes.
     */
    public function test_a_mark_missing_from_the_gradebook_is_put_there(): void {
        global $DB;

        $copy = $this->gradebook_left_empty();
        $before = $DB->get_record('assign_grades', ['assignment' => $copy->id, 'userid' => $this->sam->id]);

        $entry = $this->entry_in($this->preview(), $copy);
        $this->assertSame(grade_pull_result::UPDATE, $entry->outcome);
        $this->assertSame('markreasongradebook', $entry->reason);
        $this->assertNull($this->book($copy), 'a preview writes nothing');

        $this->assertSame(grade_pull_result::UPDATE, $this->entry_in($this->pull(), $copy)->outcome);
        $this->assertEquals(70, $this->book($copy));
        $after = $DB->get_record('assign_grades', ['assignment' => $copy->id, 'userid' => $this->sam->id]);
        $this->assertEquals($before->grade, $after->grade);
        $this->assertSame(1, $DB->count_records('block_coursesync_mark', ['assignid' => $copy->id]));

        $this->assertSame(grade_pull_result::SAME, $this->entry_in($this->pull(), $copy)->outcome);
    }

    /**
     * A mark someone changed here is not put in the gradebook by a repair: it is not what was pulled.
     */
    public function test_a_mark_changed_here_is_not_put_in_the_gradebook(): void {
        global $DB;

        $copy = $this->gradebook_left_empty();
        $DB->set_field('assign_grades', 'grade', 55, ['assignment' => $copy->id, 'userid' => $this->sam->id]);

        $entry = $this->entry_in($this->pull(), $copy);

        $this->assertSame(grade_pull_result::SAME, $entry->outcome);
        $this->assertNull($this->book($copy));
        $this->assertEquals(55, $DB->get_field('assign_grades', 'grade', ['assignment' => $copy->id, 'userid' => $this->sam->id]));
    }

    /**
     * A gradebook grade a teacher overrode is not a gap, whether they gave it a value or cleared it,
     * and the repair leaves it.
     */
    public function test_a_gradebook_override_is_not_a_gap(): void {
        global $DB;

        $copy = $this->gradebook_left_empty();
        $item = \grade_item::fetch(['courseid' => $this->course->id, 'itemtype' => 'mod', 'itemmodule' => 'assign',
            'iteminstance' => $copy->id, 'itemnumber' => 0]);
        $item->update_final_grade($this->sam->id, 40, 'test', null, FORMAT_MOODLE);
        $DB->set_field('grade_grades', 'overridden', time(), ['itemid' => $item->id, 'userid' => $this->sam->id]);

        $this->assertSame(grade_pull_result::SAME, $this->entry_in($this->pull(), $copy)->outcome);
        $this->assertEquals(40, $this->book($copy));

        // Cleared: nothing in the gradebook, on purpose.
        $item->update_final_grade($this->sam->id, null, 'test', null, FORMAT_MOODLE);
        $DB->set_field('grade_grades', 'overridden', time(), ['itemid' => $item->id, 'userid' => $this->sam->id]);

        $this->assertSame(grade_pull_result::SAME, $this->entry_in($this->pull(), $copy)->outcome);
        $this->assertNull($this->book($copy));
    }

    /**
     * The repair is only for a marking workflow: without one an empty gradebook is somebody else's doing.
     */
    public function test_no_repair_without_a_marking_workflow(): void {
        global $DB;

        $this->mark_there(80, 'Good');
        $this->pull();
        $DB->delete_records('grade_grades', ['userid' => $this->sam->id]);

        $this->assertSame(grade_pull_result::SAME, $this->entry_in($this->pull(), $this->here)->outcome);
    }

    /**
     * Not released, not repaired: an unreleased mark is meant to be absent from the gradebook.
     */
    public function test_an_unreleased_mark_is_not_a_gap(): void {
        global $DB;

        $copy = $this->gradebook_left_empty();
        $DB->set_field('assign_user_flags', 'workflowstate', 'inmarking', ['assignment' => $copy->id, 'userid' => $this->sam->id]);

        $this->assertSame(grade_pull_result::SAME, $this->entry_in($this->pull(), $copy)->outcome);
        $this->assertNull($this->book($copy));
    }
}
