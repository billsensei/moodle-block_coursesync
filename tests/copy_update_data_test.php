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
use core_privacy\local\metadata\null_provider;
use core_privacy\local\request\core_userlist_provider;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An activity whose privacy provider cannot say who has data in it must be
 * treated as holding some, so that an update never deletes it.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(copy_update::class)]
final class copy_update_data_test extends advanced_testcase {
    /**
     * Every shipped type says one way or the other, so none is treated as unknown.
     */
    public function test_every_shipped_type_can_answer(): void {
        foreach (handler_registry::supported_modnames() as $modname) {
            $provider = "mod_{$modname}\\privacy\\provider";

            $this->assertTrue(
                is_subclass_of($provider, core_userlist_provider::class) || is_subclass_of($provider, null_provider::class),
                $modname
            );
        }
    }

    /**
     * Each kind of provider, on an activity nobody has touched.
     */
    public function test_unknown_counts_as_holding_data(): void {
        global $CFG;

        require_once($CFG->dirroot . '/blocks/coursesync/tests/fixtures/faulty_userlist_provider.php');

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $context = \context_module::instance($page->cmid);

        class_alias(activity_payload::class, 'mod_coursesyncbare\\privacy\\provider');
        class_alias(faulty_userlist_provider::class, 'mod_coursesyncfaulty\\privacy\\provider');

        $this->assertFalse(copy_update::provider_reports_people('mod_page', $context));
        $this->assertTrue(copy_update::provider_reports_people('mod_coursesyncnone', $context));
        $this->assertTrue(copy_update::provider_reports_people('mod_coursesyncbare', $context));
        $this->assertDebuggingNotCalled();
        $this->assertTrue(copy_update::provider_reports_people('mod_coursesyncfaulty', $context));
        $this->assertDebuggingCalled();
    }

    /**
     * The whole check, for an activity type with no privacy provider at all.
     * The scale table stands in for its table: it has the name column needed.
     */
    public function test_a_type_without_a_provider_is_kept(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $scale = $this->getDataGenerator()->create_scale();
        $module = $DB->insert_record('modules', ['name' => 'scale']);
        $cmid = $DB->insert_record('course_modules', ['course' => $course->id, 'module' => $module, 'instance' => $scale->id]);

        $this->assertTrue(copy_update::has_people_data((int) $cmid));
    }
}
