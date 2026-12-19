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
use block_coursesync as coursesync_block;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Smoke tests for the Course Sync block stub.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(coursesync_block::class)]
final class block_coursesync_test extends advanced_testcase {
    /**
     * Load the block classes, which are not autoloaded.
     */
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../moodleblock.class.php');
        require_once(__DIR__ . '/../block_coursesync.php');
        parent::setUpBeforeClass();
    }

    /**
     * The block reports the plugin name as its title.
     */
    public function test_init_sets_title(): void {
        $block = new coursesync_block();
        $block->init();

        $this->assertSame(get_string('pluginname', 'block_coursesync'), $block->title);
    }

    /**
     * The stub renders the placeholder message and nothing else.
     */
    public function test_get_content_returns_placeholder(): void {
        $this->resetAfterTest();

        $block = new coursesync_block();
        $block->init();
        $content = $block->get_content();

        $this->assertStringContainsString(
            get_string('notconfigured', 'block_coursesync'),
            $content->text
        );
        $this->assertSame('', $content->footer);
    }

    /**
     * The block is offered on course pages only.
     */
    public function test_applicable_formats(): void {
        $block = new coursesync_block();

        $this->assertSame(['course-view' => true], $block->applicable_formats());
    }

    /**
     * Moodle strips the "config_" prefix before calling instance_config_save(),
     * so the block must read the unprefixed names. Getting this wrong meant the
     * remote site URL silently vanished when saved through the block's own
     * configuration form.
     */
    #[CoversNothing]
    public function test_instance_config_save_stores_the_remote_url(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $page = new \moodle_page();
        $page->set_context(\context_course::instance($course->id));
        $page->set_course($course);
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-' . $course->format);
        $page->set_url('/course/view.php', ['id' => $course->id]);
        $page->blocks->add_region('side-pre');
        $page->blocks->load_blocks();
        $page->blocks->add_block('coursesync', 'side-pre', 0, false, 'course-view-*');

        $instance = $DB->get_record('block_instances', [
            'blockname' => 'coursesync',
            'parentcontextid' => \context_course::instance($course->id)->id,
        ], '*', MUST_EXIST);

        $block = block_instance('coursesync', $instance, $page);

        // Exactly the shape block_manager::save_block_data() passes through.
        $config = (object) ['remoteurl' => 'https://source.example.edu/'];
        $block->instance_config_save($config);

        $record = connection::get($instance->id);

        $this->assertNotNull($record, 'The connection record was not created.');
        $this->assertSame('https://source.example.edu', $record->remoteurl);

        // And nothing was mirrored into configdata.
        $saved = $DB->get_field('block_instances', 'configdata', ['id' => $instance->id]);
        $decoded = $saved ? unserialize_object(base64_decode($saved)) : new \stdClass();
        $this->assertObjectNotHasProperty('remoteurl', (object) $decoded);
    }

    /**
     * An address that is not https never reaches storage.
     */
    #[CoversNothing]
    public function test_instance_config_save_rejects_plain_http(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $page = new \moodle_page();
        $page->set_context(\context_course::instance($course->id));
        $page->set_course($course);
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-' . $course->format);
        $page->set_url('/course/view.php', ['id' => $course->id]);
        $page->blocks->add_region('side-pre');
        $page->blocks->load_blocks();
        $page->blocks->add_block('coursesync', 'side-pre', 0, false, 'course-view-*');

        $instance = $DB->get_record('block_instances', [
            'blockname' => 'coursesync',
            'parentcontextid' => \context_course::instance($course->id)->id,
        ], '*', MUST_EXIST);

        $block = block_instance('coursesync', $instance, $page);
        $block->instance_config_save((object) ['remoteurl' => 'http://source.example.edu']);

        $this->assertNull(connection::get($instance->id));
    }

    /**
     * A plain http connection is called out to those who can use it, and to
     * nobody else; an https one is not.
     */
    #[CoversNothing]
    public function test_get_content_warns_about_plain_http(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->create_block('coursesync', [
            'parentcontextid' => \context_course::instance($course->id)->id,
        ]);
        $instance = $DB->get_record('block_instances', ['blockname' => 'coursesync'], '*', MUST_EXIST);
        $page = new \moodle_page();
        $page->set_context(\context_course::instance($course->id));
        $page->set_course($course);
        $page->set_url('/course/view.php', ['id' => $course->id]);

        $warning = get_string('insecurehttp', 'block_coursesync');
        $text = function () use ($instance, $page): string {
            return block_instance('coursesync', $instance, $page)->get_content()->text;
        };

        connection::set_url($instance->id, $course->id, 'https://source.example.edu');
        connection::set_token($instance->id, 'abc123');
        $this->assertStringNotContainsString($warning, $text());

        connection::set_url($instance->id, $course->id, 'http://192.168.56.10');
        connection::set_token($instance->id, 'abc123');
        $this->assertStringContainsString($warning, $text());

        $this->setUser($student);
        $this->assertStringNotContainsString($warning, $text());
    }

    /**
     * Editing the block is not setting up its connection: a teacher without
     * the setup permission cannot point it anywhere through the block form.
     */
    #[CoversNothing]
    public function test_instance_config_save_needs_the_configure_permission(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        $page = new \moodle_page();
        $page->set_context(\context_course::instance($course->id));
        $page->set_course($course);
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-' . $course->format);
        $page->set_url('/course/view.php', ['id' => $course->id]);
        $page->blocks->add_region('side-pre');
        $page->blocks->load_blocks();
        $page->blocks->add_block('coursesync', 'side-pre', 0, false, 'course-view-*');

        $instance = $DB->get_record('block_instances', [
            'blockname' => 'coursesync',
            'parentcontextid' => \context_course::instance($course->id)->id,
        ], '*', MUST_EXIST);

        $block = block_instance('coursesync', $instance, $page);
        $block->instance_config_save((object) ['remoteurl' => 'https://source.example.edu']);

        $this->assertNull(connection::get($instance->id));
    }

    /**
     * Every capability in db/access.php is installed and has its own language string.
     *
     * The list is read from the file, so a capability added later is covered without touching this test. The string
     * is looked up directly: get_capability_string() falls back to the capability's name, so it cannot fail.
     */
    #[CoversNothing]
    public function test_capabilities_are_defined(): void {
        $this->resetAfterTest();

        $capabilities = [];
        require(__DIR__ . '/../db/access.php');

        $this->assertNotEmpty($capabilities);

        foreach (array_keys($capabilities) as $capability) {
            $this->assertNotEmpty(get_capability_info($capability), "Capability {$capability} is not defined.");

            $key = substr($capability, strlen('block/'));
            $this->assertTrue(
                get_string_manager()->string_exists($key, 'block_coursesync'),
                "Capability {$capability} has no language string '{$key}'."
            );
        }
    }

    /**
     * Editing teachers and managers may sync by default, students may not.
     */
    #[CoversNothing]
    public function test_sync_capability_defaults(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);

        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->assertTrue(has_capability('block/coursesync:sync', $context, $teacher));
        $this->assertFalse(has_capability('block/coursesync:sync', $context, $student));

        $managerrole = $DB->get_record('role', ['shortname' => 'manager'], '*', MUST_EXIST);
        $this->assertContains(
            'block/coursesync:sync',
            array_keys(get_default_capabilities($managerrole->archetype))
        );
    }

    /**
     * Setting up the connection is a manager's, not every teacher's: it
     * decides what this site may read on the other one.
     */
    #[CoversNothing]
    public function test_configure_capability_defaults(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);

        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $manager = $this->getDataGenerator()->create_and_enrol($course, 'manager');

        $this->assertFalse(has_capability('block/coursesync:configure', $context, $teacher));
        $this->assertTrue(has_capability('block/coursesync:configure', $context, $manager));

        $info = get_capability_info('block/coursesync:configure');
        $this->assertTrue(($info->riskbitmask & RISK_CONFIG) !== 0);
    }
}
