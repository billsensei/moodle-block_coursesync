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

namespace block_coursesync\local;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the two roles that let a manager give a teacher the Course Sync permissions.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(teacher_roles::class)]
#[CoversClass(roles::class)]
final class teacher_roles_test extends advanced_testcase {
    /**
     * The id of a role by short name.
     *
     * @param string $shortname
     * @return int
     */
    private function role(string $shortname): int {
        global $DB;

        return (int) $DB->get_field('role', 'id', ['shortname' => $shortname], MUST_EXIST);
    }

    /**
     * The capabilities a role allows in its own definition.
     *
     * @param int $roleid
     * @return string[]
     */
    private function allowed(int $roleid): array {
        global $DB;

        return array_values($DB->get_fieldset_select(
            'role_capabilities',
            'capability',
            'roleid = ? AND permission = ? AND contextid = ?',
            [$roleid, CAP_ALLOW, \context_system::instance()->id]
        ));
    }

    /**
     * The plugin's own installation made both, each with its one permission, assignable in a course and a category.
     */
    public function test_installed_with_the_plugin(): void {
        $this->resetAfterTest();

        $connector = $this->role(teacher_roles::CONNECTOR);
        $puller = $this->role(teacher_roles::PULLER);

        $this->assertSame(['block/coursesync:configure'], $this->allowed($connector));
        $this->assertSame(['mod/assign:editothersubmission'], $this->allowed($puller));

        foreach ([$connector, $puller] as $roleid) {
            $this->assertEqualsCanonicalizing(
                [CONTEXT_COURSECAT, CONTEXT_COURSE],
                array_map('intval', get_role_contextlevels($roleid))
            );
        }
    }

    /**
     * A manager may assign them in a course; an editing teacher may not.
     */
    public function test_only_managers_may_assign_them(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $manager = $this->getDataGenerator()->create_user();
        role_assign($this->role('manager'), $manager->id, \context_system::instance()->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $connector = $this->role(teacher_roles::CONNECTOR);
        $puller = $this->role(teacher_roles::PULLER);

        $this->setUser($manager);
        $assignable = get_assignable_roles($context);
        $this->assertArrayHasKey($connector, $assignable);
        $this->assertArrayHasKey($puller, $assignable);

        $this->setUser($teacher);
        $assignable = get_assignable_roles($context);
        $this->assertArrayNotHasKey($connector, $assignable);
        $this->assertArrayNotHasKey($puller, $assignable);

        // And nothing was added to what the Editing teacher role can do or assign.
        $editingteacher = $this->role('editingteacher');
        $this->assertFalse($DB->record_exists(
            'role_allow_assign',
            ['roleid' => $editingteacher, 'allowassign' => $connector]
        ));
        $this->assertFalse($DB->record_exists(
            'role_capabilities',
            ['roleid' => $editingteacher, 'capability' => 'block/coursesync:configure']
        ));
    }

    /**
     * Giving the role is what gives the permission, and only there.
     */
    public function test_assigning_the_role_gives_the_permission_in_that_course_only(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->getDataGenerator()->enrol_user($teacher->id, $other->id, 'editingteacher');

        $this->assertFalse(has_capability('block/coursesync:configure', \context_course::instance($course->id), $teacher));

        role_assign($this->role(teacher_roles::CONNECTOR), $teacher->id, \context_course::instance($course->id)->id);

        $this->assertTrue(has_capability('block/coursesync:configure', \context_course::instance($course->id), $teacher));
        $this->assertFalse(has_capability('block/coursesync:configure', \context_course::instance($other->id), $teacher));
        $this->assertFalse(has_capability('mod/assign:editothersubmission', \context_course::instance($course->id), $teacher));
    }

    /**
     * Running it again changes nothing.
     */
    public function test_running_it_again_changes_nothing(): void {
        global $DB;

        $this->resetAfterTest();

        $tables = ['role', 'role_capabilities', 'role_allow_assign', 'role_allow_view', 'role_context_levels'];
        $count = fn() => array_map(fn($table) => $DB->count_records($table), $tables);
        $before = $count();

        teacher_roles::install();
        teacher_roles::install();

        $this->assertSame($before, $count());
    }

    /**
     * A site that followed the guide - the same short names made by hand, with other permissions, other levels and
     * "Allow role assignments" already ticked - keeps all of that, and gets no duplicate and no error.
     */
    public function test_a_role_made_by_hand_is_adopted(): void {
        global $DB;

        $this->resetAfterTest();

        delete_role($this->role(teacher_roles::CONNECTOR));
        $mine = create_role('My connector', teacher_roles::CONNECTOR, 'Made by hand.');
        assign_capability('moodle/course:update', CAP_ALLOW, $mine, \context_system::instance()->id);
        set_role_contextlevels($mine, [CONTEXT_COURSE, CONTEXT_MODULE]);
        core_role_set_assign_allowed($this->role('manager'), $mine);

        teacher_roles::install();

        $this->assertEquals(1, $DB->count_records('role', ['shortname' => teacher_roles::CONNECTOR]));
        $this->assertSame('My connector', $DB->get_field('role', 'name', ['id' => $mine]));
        $this->assertEqualsCanonicalizing(
            ['moodle/course:update', 'block/coursesync:configure'],
            $this->allowed($mine)
        );
        $this->assertEqualsCanonicalizing(
            [CONTEXT_COURSE, CONTEXT_MODULE, CONTEXT_COURSECAT],
            array_map('intval', get_role_contextlevels($mine))
        );
        $this->assertEquals(
            1,
            $DB->count_records('role_allow_assign', ['roleid' => $this->role('manager'), 'allowassign' => $mine])
        );
    }

    /**
     * A role name that is already used does not stop it.
     */
    public function test_a_taken_name_does_not_stop_it(): void {
        global $DB;

        $this->resetAfterTest();

        delete_role($this->role(teacher_roles::PULLER));
        create_role('Course Sync submission puller', 'somethingelse', '');

        teacher_roles::install();

        $this->assertTrue($DB->record_exists('role', ['shortname' => teacher_roles::PULLER]));
    }

    /**
     * The upgrade step makes them on an existing site and can be run on one that has them.
     */
    public function test_the_upgrade_step(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        require_once($CFG->dirroot . '/blocks/coursesync/db/upgrade.php');

        delete_role($this->role(teacher_roles::CONNECTOR));
        delete_role($this->role(teacher_roles::PULLER));

        set_config('version', 2026121601, 'block_coursesync');
        xmldb_block_coursesync_upgrade(2026121601);

        $this->assertNotNull(teacher_roles::connector_id());
        $this->assertTrue($DB->record_exists('role', ['shortname' => teacher_roles::PULLER]));

        set_config('version', 2026121601, 'block_coursesync');
        xmldb_block_coursesync_upgrade(2026121601);

        $this->assertEquals(1, $DB->count_records('role', ['shortname' => teacher_roles::CONNECTOR]));
    }

    /**
     * A site upgrading from a build that predates the permission has not registered it yet when the step runs.
     */
    public function test_the_upgrade_step_registers_the_capability_first(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        require_once($CFG->dirroot . '/blocks/coursesync/db/upgrade.php');

        delete_role($this->role(teacher_roles::CONNECTOR));
        $DB->delete_records('role_capabilities', ['capability' => 'block/coursesync:configure']);
        $DB->delete_records('capabilities', ['name' => 'block/coursesync:configure']);
        $this->assertFalse($DB->record_exists('capabilities', ['name' => 'block/coursesync:configure']));

        set_config('version', 2026121601, 'block_coursesync');
        xmldb_block_coursesync_upgrade(2026121601);

        $this->assertTrue($DB->record_exists('capabilities', ['name' => 'block/coursesync:configure']));
        $this->assertSame(['block/coursesync:configure'], $this->allowed($this->role(teacher_roles::CONNECTOR)));
    }

    /**
     * Uninstalling deletes every role Course Sync made, with whoever held them, and leaves other roles alone.
     */
    public function test_uninstall_deletes_the_roles(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        require_once($CFG->dirroot . '/blocks/coursesync/db/uninstall.php');

        roles::ensure(source_setup::ROLE_REST, 'Course Sync REST', '', ['webservice/rest:use'], [CONTEXT_SYSTEM]);
        roles::ensure(source_setup::ROLE_READER, 'Course Sync reader', '', ['moodle/course:view'], [CONTEXT_COURSE]);
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        role_assign($this->role(teacher_roles::CONNECTOR), $teacher->id, \context_course::instance($course->id)->id);
        $others = $DB->count_records('role') - 4;

        $this->assertTrue(xmldb_block_coursesync_uninstall());

        $made = [teacher_roles::CONNECTOR, teacher_roles::PULLER, source_setup::ROLE_REST, source_setup::ROLE_READER];

        foreach ($made as $shortname) {
            $this->assertFalse($DB->record_exists('role', ['shortname' => $shortname]), $shortname);
        }
        $this->assertSame($others, $DB->count_records('role'));
        $this->assertFalse(has_capability('block/coursesync:configure', \context_course::instance($course->id), $teacher));
        $this->assertTrue($DB->record_exists('role_assignments', ['userid' => $teacher->id]), 'Its other roles stay');
    }

    /**
     * The block offers Moodle's own page for handing the role out, to someone who may, and not to a teacher.
     */
    public function test_the_block_links_to_the_role_assignment_page(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $this->setAdminUser();
        $this->getDataGenerator()->create_block('coursesync', ['parentcontextid' => $context->id]);
        $instance = $DB->get_record('block_instances', ['blockname' => 'coursesync'], '*', MUST_EXIST);
        $page = new \moodle_page();
        $page->set_context($context);
        $page->set_course($course);
        $page->set_url('/course/view.php', ['id' => $course->id]);
        $text = fn(): string => block_instance('coursesync', $instance, $page)->get_content()->text;

        $link = get_string('givesetuprights', 'block_coursesync');
        $roleid = teacher_roles::connector_id();

        $manager = $this->getDataGenerator()->create_user();
        role_assign($this->role('manager'), $manager->id, \context_system::instance()->id);
        $this->setUser($manager);
        $html = $text();
        $this->assertStringContainsString($link, $html);
        $this->assertStringContainsString('/admin/roles/assign.php?contextid=' . $context->id . '&amp;roleid=' . $roleid, $html);

        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $this->assertStringNotContainsString($link, $text());

        // Once the connection is set up there is nothing to offer.
        \block_coursesync\connection::set_url($instance->id, $course->id, 'https://source.example.edu');
        \block_coursesync\connection::set_token($instance->id, '0123456789abcdef0123456789abcdef');
        $this->setUser($manager);
        $this->assertStringNotContainsString($link, $text());
    }
}
