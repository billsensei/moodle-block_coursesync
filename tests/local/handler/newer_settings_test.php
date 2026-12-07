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

namespace block_coursesync\local\handler;

use advanced_testcase;
use block_coursesync\activity_payload;
use block_coursesync\external\get_activity;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Settings that only newer Moodle versions have.
 *
 * Every test runs on every supported version: where this site has the column
 * the value must be stored, and where it does not the copy must still be made
 * and say what was left behind.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(assign_handler::class)]
#[CoversClass(quiz_handler::class)]
final class newer_settings_test extends advanced_testcase {
    /**
     * Copy a new activity, with some of what the source sent replaced.
     *
     * @param string $modname
     * @param array $replaced settings name => value, as another version would send them
     * @param array $sourcefields columns to set on the source, where this site has them
     * @return array [the copy's row, its notes, the settings the source really sent]
     */
    protected function copy_with(string $modname, array $replaced, array $sourcefields = []): array {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $source = $this->getDataGenerator()->create_course();
        $target = $this->getDataGenerator()->create_course();
        $module = $this->getDataGenerator()->create_module($modname, ['course' => $source->id]);

        foreach (array_intersect_key($sourcefields, $DB->get_columns($modname)) as $field => $value) {
            $DB->set_field($modname, $field, $value, ['id' => $module->id]);
        }

        $response = get_activity::execute($module->cmid);
        $sent = array_column($response['settings'], 'value', 'name');
        $response['settings'] = [];

        foreach (array_merge($sent, $replaced) as $name => $value) {
            $response['settings'][] = ['name' => $name, 'value' => (string) $value];
        }

        $payload = activity_payload::from_response($response);
        $handler = handler_registry::get($modname);
        $cm = $handler->create_from_remote_data($target, $payload, 'coursesync-1');

        return [$DB->get_record($modname, ['id' => $cm->instance], '*', MUST_EXIST), $handler->notes($payload), $sent];
    }

    /**
     * The source reads its own marker settings.
     */
    public function test_assign_source_sends_its_marker_settings(): void {
        global $DB;

        $fields = [
            'markercount' => 3,
            'optionalmarkercount' => 2,
            'multimarkmethod' => 'average',
            'multimarkrounding' => 2,
        ];
        [, , $sent] = $this->copy_with('assign', [], $fields);

        $columns = $DB->get_columns('assign');
        $this->assertSame(isset($columns['markercount']) ? '3' : '1', $sent['markercount']);
        $this->assertSame(isset($columns['markercount']) ? 'average' : '', $sent['multimarkmethod']);
        $this->assertSame(isset($columns['markercount']) ? '2' : '', $sent['multimarkrounding']);
        $this->assertSame(isset($columns['optionalmarkercount']) ? '2' : '0', $sent['optionalmarkercount']);
    }

    /**
     * Multiple marking is stored where it can be, and reported where it cannot.
     */
    public function test_assign_marker_settings_arrive(): void {
        global $DB;

        [$copy, $notes] = $this->copy_with('assign', [
            'markingworkflow' => 1,
            'markingallocation' => 1,
            'markercount' => 2,
            'optionalmarkercount' => 1,
            'multimarkmethod' => 'average',
            'multimarkrounding' => 3,
        ]);

        $columns = $DB->get_columns('assign');

        if (isset($columns['markercount'])) {
            $this->assertEquals(2, $copy->markercount);
            $this->assertSame('average', $copy->multimarkmethod);
            $this->assertEquals(3, $copy->multimarkrounding);
        }

        if (isset($columns['optionalmarkercount'])) {
            $this->assertEquals(1, $copy->optionalmarkercount);
            $this->assertNotContains('syncassignmarkersdropped', $notes);
        } else {
            $this->assertContains('syncassignmarkersdropped', $notes);
        }
    }

    /**
     * Values Moodle's own form could not have saved are brought into range.
     */
    public function test_assign_marker_settings_are_cleaned(): void {
        global $DB;

        [$copy] = $this->copy_with('assign', [
            'markingworkflow' => 1,
            'markingallocation' => 1,
            'markercount' => 500,
            'multimarkmethod' => '<b>nonsense</b>',
            'multimarkrounding' => 9,
        ]);

        if (!isset($DB->get_columns('assign')['markercount'])) {
            $this->assertObjectNotHasProperty('markercount', $copy);
            return;
        }

        $this->assertEquals(10, $copy->markercount);
        $this->assertSame('manual', $copy->multimarkmethod);
        $this->assertNull($copy->multimarkrounding);
    }

    /**
     * Without marker allocation there is one marker, and nothing to report.
     */
    public function test_assign_markers_need_allocation(): void {
        [$copy, $notes] = $this->copy_with('assign', [
            'markingworkflow' => 1,
            'markingallocation' => 0,
            'markercount' => 3,
            'multimarkmethod' => 'first',
        ]);

        $this->assertEquals(1, $copy->markercount ?? 1);
        $this->assertNotContains('syncassignmarkersdropped', $notes);
    }

    /**
     * A quiz due date is stored where quizzes have one, and reported where not.
     */
    public function test_quiz_due_date_arrives(): void {
        global $DB;

        $due = 1800000000;
        [$copy, $notes] = $this->copy_with('quiz', ['duedate' => $due]);

        if (isset($DB->get_columns('quiz')['duedate'])) {
            $this->assertEquals($due, $copy->duedate);
            $this->assertNotContains('syncquizduedatedropped', $notes);
        } else {
            $this->assertContains('syncquizduedatedropped', $notes);
        }
    }

    /**
     * A due date after the quiz closes does not cost the whole quiz.
     */
    public function test_quiz_due_date_outside_the_open_times_is_left_unset(): void {
        [$copy] = $this->copy_with('quiz', ['timeclose' => 1700000000, 'duedate' => 1800000000]);

        $this->assertEquals(0, $copy->duedate ?? 0);
        $this->assertEquals(1700000000, $copy->timeclose);
    }

    /**
     * The source reads its own due date.
     */
    public function test_quiz_source_sends_its_due_date(): void {
        global $DB;

        [, , $sent] = $this->copy_with('quiz', [], ['duedate' => 1800000000]);

        $this->assertSame(isset($DB->get_columns('quiz')['duedate']) ? '1800000000' : '0', $sent['duedate']);
    }
}
