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
use block_coursesync\local\source_on_this_site;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/local/source_on_this_site.php');
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An edit that does not touch the activity's own row is still offered as a change.
 *
 * Each edit is made the way the activity's own pages make it: the child rows
 * change and the activity's modified time does not.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(syncer::class)]
final class change_detection_test extends advanced_testcase {
    use source_on_this_site;

    /** @var \stdClass */
    private \stdClass $source;

    /** @var \stdClass */
    private \stdClass $target;

    /** @var int */
    private int $instanceid;

    #[\Override]
    protected function setUp(): void {
        global $DB;

        parent::setUp();

        $this->resetAfterTest();
        $this->setAdminUser();

        $this->source = $this->getDataGenerator()->create_course(['numsections' => 2, 'shortname' => 'SRC']);
        $this->target = $this->getDataGenerator()->create_course(['numsections' => 2]);

        $page = new \moodle_page();
        $page->set_context(\context_course::instance($this->target->id));
        $page->set_course($this->target);
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-' . $this->target->format);
        $page->set_url('/course/view.php', ['id' => $this->target->id]);
        $page->blocks->add_region('side-pre');
        $page->blocks->load_blocks();
        $page->blocks->add_block('coursesync', 'side-pre', 0, false, 'course-view-*');

        $this->instanceid = (int) $DB->get_field('block_instances', 'id', [
            'blockname' => 'coursesync',
            'parentcontextid' => \context_course::instance($this->target->id)->id,
        ], MUST_EXIST);

        connection::set_url($this->instanceid, $this->target->id, 'https://source.example.edu');
        connection::set_token($this->instanceid, 'abcdef0123456789abcdef0123456789');
        connection::set_remote_course(
            $this->instanceid,
            'SRC',
            course_result::success((int) $this->source->id, 'SRC', 'Source', true, 1)
        );
    }

    /**
     * The activity types, each with an edit its own table's modified time does not show.
     *
     * @return array
     */
    public static function edits(): array {
        $types = [
            'book' => ['add', 'edit', 'delete', 'hide'],
            'lesson' => ['add', 'edit', 'delete'],
            'feedback' => ['add', 'edit', 'delete'],
            'data' => ['add', 'edit', 'delete'],
            'quiz' => ['add an old question', 'remove', 'reorder', 'marks'],
            'qbank' => ['rename category', 'delete'],
            'workshop' => ['add', 'edit', 'delete'],
        ];
        $cases = [];

        foreach ($types as $type => $edits) {
            foreach ($edits as $edit) {
                $cases["{$type}: {$edit}"] = [$type, $edit];
            }
        }

        return $cases;
    }

    /**
     * The edit is offered, and copying it again settles it.
     *
     * @param string $type
     * @param string $edit
     */
    #[DataProvider('edits')]
    public function test_an_edit_is_offered_once(string $type, string $edit): void {
        global $DB;

        if ($type === 'quiz' || $type === 'qbank' || $type === 'workshop') {
            $this->run_structure_case($type, $edit);

            return;
        }

        [$module, $child, $table, $textfield] = $this->make($type);
        $cmid = (int) $module->cmid;
        $past = time() - 1000;

        $DB->set_field($type, 'timemodified', $past, ['id' => $module->id]);
        $this->backdate($type, $module->id, $past);
        $this->sync($cmid);
        $this->assertSame([], $this->changed(), 'straight after a sync, nothing has changed');

        if ($edit === 'add') {
            unset($child->id);
            $child->$textfield = 'Another';
            $DB->insert_record($table, $child);
        } else if ($edit === 'edit') {
            $DB->set_field($table, $textfield, 'Rewritten', ['id' => $child->id]);
        } else if ($edit === 'hide') {
            $DB->set_field($table, 'hidden', 1, ['id' => $child->id]);
        } else {
            $DB->delete_records($table, ['id' => $child->id]);
        }

        $this->assertSame([$cmid], $this->changed(), 'the edit should be offered');

        $this->sync($cmid);
        $this->assertSame([], $this->changed(), 'once copied, it is not offered again');
    }

    /**
     * The same for activities whose content is more than one table of rows.
     *
     * @param string $type
     * @param string $edit
     */
    private function run_structure_case(string $type, string $edit): void {
        global $DB, $CFG;

        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        $generator = $this->getDataGenerator();
        $module = $generator->create_module($type, ['course' => $this->source->id, 'strategy' => 'accumulative']);
        $cmid = (int) $module->cmid;
        $past = time() - 1000;

        if ($type === 'workshop') {
            $criterion = [
                'workshopid' => $module->id,
                'sort' => 1,
                'description' => 'Clarity',
                'descriptionformat' => FORMAT_HTML,
                'grade' => 10,
                'weight' => 1,
            ];
            $first = $DB->insert_record('workshopform_accumulative', $criterion);
        } else {
            $questions = $generator->get_plugin_generator('core_question');
            $contextid = \context_module::instance($cmid)->id;
            $category = $questions->create_question_category(['contextid' => $contextid]);
            $one = $questions->create_question('truefalse', null, ['category' => $category->id, 'name' => 'One']);
            $two = $questions->create_question('truefalse', null, ['category' => $category->id, 'name' => 'Two']);
            $old = $questions->create_question('truefalse', null, ['category' => $category->id, 'name' => 'Old']);
            $DB->set_field('question', 'timemodified', $past);

            if ($type === 'quiz') {
                quiz_add_quiz_question($one->id, $module);
                quiz_add_quiz_question($two->id, $module);
            }
        }

        $DB->set_field($type, 'timemodified', $past, ['id' => $module->id]);
        $this->sync($cmid);
        $this->assertSame([], $this->changed(), 'straight after a sync, nothing has changed');

        if ($type === 'workshop') {
            if ($edit === 'add') {
                $DB->insert_record('workshopform_accumulative', ['sort' => 2, 'description' => 'Depth'] + $criterion);
            } else if ($edit === 'edit') {
                $DB->set_field('workshopform_accumulative', 'grade', 20, ['id' => $first]);
            } else {
                $DB->delete_records('workshopform_accumulative', ['id' => $first]);
            }
        } else if ($edit === 'add an old question') {
            quiz_add_quiz_question($old->id, $module);
        } else if ($edit === 'remove') {
            $DB->delete_records('quiz_slots', ['quizid' => $module->id, 'slot' => 2]);
        } else if ($edit === 'reorder') {
            $slots = $DB->get_records_menu('quiz_slots', ['quizid' => $module->id], 'slot', 'slot, id');
            $DB->set_field('quiz_slots', 'slot', 99, ['id' => $slots[1]]);
            $DB->set_field('quiz_slots', 'slot', 1, ['id' => $slots[2]]);
            $DB->set_field('quiz_slots', 'slot', 2, ['id' => $slots[1]]);
        } else if ($edit === 'marks') {
            $DB->set_field('quiz_slots', 'maxmark', 5, ['quizid' => $module->id, 'slot' => 1]);
        } else if ($edit === 'rename category') {
            $DB->set_field('question_categories', 'name', 'Renamed', ['id' => $category->id]);
        } else {
            question_delete_question($old->id);
        }

        $this->assertSame([$cmid], $this->changed(), 'the edit should be offered');

        $this->sync($cmid);
        $this->assertSame([], $this->changed(), 'once copied, it is not offered again');
    }

    /**
     * Nothing offered when nothing that is copied has changed: a question bank
     * page being opened makes a default category that no slot uses.
     */
    public function test_opening_a_question_bank_changes_nothing(): void {
        global $DB, $CFG;

        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        $generator = $this->getDataGenerator();
        $module = $generator->create_module('quiz', ['course' => $this->source->id]);
        $DB->set_field('quiz', 'timemodified', time() - 1000, ['id' => $module->id]);
        $this->sync((int) $module->cmid);

        question_get_default_category(\context_module::instance($module->cmid)->id, true);

        $this->assertSame([], $this->changed());
    }

    /**
     * Edits to a question a quiz uses that leave its bank entry where it was.
     */
    public function test_hiding_a_used_question_or_filling_a_subcategory_is_offered(): void {
        global $DB, $CFG;

        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        $generator = $this->getDataGenerator();
        $questions = $generator->get_plugin_generator('core_question');
        $module = $generator->create_module('quiz', ['course' => $this->source->id]);
        $cmid = (int) $module->cmid;
        $contextid = \context_module::instance($cmid)->id;
        $category = $questions->create_question_category(['contextid' => $contextid]);
        $sub = $questions->create_question_category(['contextid' => $contextid, 'parent' => $category->id]);
        $used = $questions->create_question('truefalse', null, ['category' => $category->id]);
        $drawn = $questions->create_question('truefalse', null, ['category' => $category->id]);
        quiz_add_quiz_question($used->id, $module);
        $settings = \mod_quiz\quiz_settings::create($module->id);
        \mod_quiz\structure::create_for_quiz($settings)->add_random_questions(0, 1, ['filter' => ['category' => [
            'jointype' => \core_question\local\bank\condition::JOINTYPE_DEFAULT,
            'values' => [$category->id],
            'filteroptions' => ['includesubcategories' => true],
        ]]]);
        $past = time() - 1000;
        $DB->set_field('question', 'timemodified', $past);
        $DB->set_field('quiz', 'timemodified', $past, ['id' => $module->id]);
        $this->sync($cmid);
        $this->assertSame([], $this->changed());

        $DB->set_field('question_versions', 'status', 'hidden', ['questionid' => $used->id]);
        $this->assertSame([$cmid], $this->changed(), 'a hidden question should be offered');
        $this->sync($cmid);
        $this->assertSame([], $this->changed());

        // Moved in, with its old time: only its place is new.
        $other = $questions->create_question_category(['contextid' => $contextid]);
        $moved = $questions->create_question('truefalse', null, ['category' => $other->id]);
        $DB->set_field('question', 'timemodified', $past);
        $DB->set_field(
            'question_bank_entries',
            'questioncategoryid',
            $sub->id,
            ['id' => get_question_bank_entry($moved->id)->id]
        );
        $this->assertSame([$cmid], $this->changed(), 'a question moved into a subcategory should be offered');
    }

    /**
     * Files that tie on their sort order hash the same every time, and a
     * replaced one is noticed although the chapter is not saved.
     */
    public function test_files_are_compared_by_content(): void {
        global $DB;

        [$module, $child] = $this->make('book');
        $cmid = (int) $module->cmid;
        $fs = get_file_storage();
        $record = [
            'contextid' => \context_module::instance($cmid)->id,
            'component' => 'mod_book',
            'filearea' => 'chapter',
            'itemid' => $child->id,
            'filepath' => '/',
        ];

        foreach (['c.txt', 'a.txt', 'b.txt'] as $name) {
            $fs->create_file_from_string(['filename' => $name] + $record, $name);
        }

        $DB->set_field('book', 'timemodified', time() - 1000, ['id' => $module->id]);
        $this->backdate('book', $module->id, time() - 1000);
        $this->sync($cmid);
        $this->assertSame([], $this->changed());

        $fs->get_file($record['contextid'], 'mod_book', 'chapter', $child->id, '/', 'b.txt')->delete();
        $fs->create_file_from_string(['filename' => 'b.txt'] + $record, 'different');
        $this->assertSame([$cmid], $this->changed());
    }

    /**
     * An H5P package edited in place, and an external tool renamed on the site,
     * change the activity without saving it.
     */
    public function test_h5p_and_external_tool_changes_are_offered(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $h5p = $generator->create_module('h5pactivity', ['course' => $this->source->id]);
        $tools = $generator->get_plugin_generator('mod_lti');
        $typeid = $tools->create_tool_types(['name' => 'Tool', 'baseurl' => 'https://tool.example.edu/a',
            'state' => 1, 'coursevisible' => 2, 'tooldomain' => 'tool.example.edu']);
        $lti = $generator->create_module('lti', ['course' => $this->source->id, 'typeid' => $typeid]);
        $DB->set_field('h5pactivity', 'timemodified', time() - 1000, ['id' => $h5p->id]);
        $DB->set_field('lti', 'timemodified', time() - 1000, ['id' => $lti->id]);
        $this->sync((int) $h5p->cmid);
        $this->sync((int) $lti->cmid);
        $this->assertSame([], $this->changed());

        $fs = get_file_storage();
        $contextid = \context_module::instance($h5p->cmid)->id;
        $files = $fs->get_area_files($contextid, 'mod_h5pactivity', 'package', 0, 'id', false);
        $package = reset($files);
        $record = [
            'contextid' => $contextid,
            'component' => 'mod_h5pactivity',
            'filearea' => 'package',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $package->get_filename(),
        ];
        $content = $package->get_content() . 'edited';
        $package->delete();
        $fs->create_file_from_string($record, $content);
        $DB->set_field('lti_types', 'name', 'Renamed tool', ['id' => $typeid]);

        $this->assertEqualsCanonicalizing([(int) $h5p->cmid, (int) $lti->cmid], $this->changed());
    }

    /**
     * A copy made before hashes were kept is judged by the times, which show a
     * chapter added since but not one taken away. Nothing is marked as changed
     * for want of a hash.
     */
    public function test_a_copy_without_a_hash_is_judged_by_its_times(): void {
        global $DB;

        [$module, $child, $table] = $this->make('book');
        $cmid = (int) $module->cmid;
        $past = time() - 1000;
        $DB->set_field('book', 'timemodified', $past, ['id' => $module->id]);
        $this->backdate('book', $module->id, $past);
        $this->sync($cmid);

        foreach ($DB->get_records('block_coursesync_run') as $run) {
            $items = json_decode($run->pulled, true);
            array_walk($items, static function (array &$item): void {
                unset($item['fingerprint']);
            });
            $DB->set_field('block_coursesync_run', 'pulled', json_encode($items), ['id' => $run->id]);
        }

        $this->assertSame([], $this->changed());

        $DB->delete_records($table, ['id' => $child->id]);
        $this->assertSame([], $this->changed(), 'a deleted chapter leaves no time behind');

        unset($child->id);
        $child->timecreated = $child->timemodified = time() + MINSECS;
        $DB->insert_record($table, $child);
        $this->assertSame([$cmid], $this->changed(), 'a new chapter has a time of its own');
    }

    /**
     * A new activity with two children.
     *
     * @param string $type
     * @return array [the module, one child, its table, the child's text field]
     */
    private function make(string $type): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $module = $generator->create_module($type, ['course' => $this->source->id]);

        if ($type === 'book') {
            $book = $generator->get_plugin_generator('mod_book');
            $book->create_chapter(['bookid' => $module->id, 'title' => 'One', 'content' => 'first', 'pagenum' => 1]);
            $child = $book->create_chapter(['bookid' => $module->id, 'title' => 'Two', 'content' => 'second', 'pagenum' => 2]);

            return [$module, $DB->get_record('book_chapters', ['id' => $child->id]), 'book_chapters', 'content'];
        }

        if ($type === 'lesson') {
            $lesson = $generator->get_plugin_generator('mod_lesson');
            $lesson->create_content($module, ['title' => 'One']);
            $child = $lesson->create_content($module, ['title' => 'Two']);

            return [$module, $DB->get_record('lesson_pages', ['id' => $child->id]), 'lesson_pages', 'contents'];
        }

        if ($type === 'feedback') {
            $feedback = $generator->get_plugin_generator('mod_feedback');
            $feedback->create_item_textfield($module, ['name' => 'One']);
            $child = $feedback->create_item_textfield($module, ['name' => 'Two']);

            return [$module, $DB->get_record('feedback_item', ['id' => $child->id]), 'feedback_item', 'name'];
        }

        $data = $generator->get_plugin_generator('mod_data');
        $data->create_field((object) ['type' => 'text', 'name' => 'One'], $module);
        $data->create_field((object) ['type' => 'text', 'name' => 'Two'], $module);
        $child = $DB->get_record('data_fields', ['dataid' => $module->id, 'name' => 'Two']);

        return [$module, $child, 'data_fields', 'name'];
    }

    /**
     * Age the child rows that record a time.
     *
     * @param string $type
     * @param int $instance
     * @param int $past
     */
    private function backdate(string $type, int $instance, int $past): void {
        global $DB;

        if ($type === 'book') {
            $DB->set_field('book_chapters', 'timemodified', $past, ['bookid' => $instance]);
            $DB->set_field('book_chapters', 'timecreated', $past, ['bookid' => $instance]);
        } else if ($type === 'lesson') {
            $DB->set_field('lesson_pages', 'timemodified', $past, ['lessonid' => $instance]);
            $DB->set_field('lesson_pages', 'timecreated', $past, ['lessonid' => $instance]);
        }
    }

    /**
     * Copy, or copy again, one activity.
     *
     * @param int $cmid
     */
    private function sync(int $cmid): void {
        $result = syncer::run($this->instanceid, $this->target->id, true, $this->local_source(), [$cmid]);

        $this->assertSame(0, $result->count('failed'), json_encode($result->items));
    }

    /**
     * What the list offers as changed.
     *
     * @return int[] source cmids
     */
    private function changed(): array {
        $list = syncer::list_candidates($this->instanceid, $this->target->id, true, $this->local_source());

        return array_map(static fn($activity) => $activity->cmid, $list->changed);
    }
}
