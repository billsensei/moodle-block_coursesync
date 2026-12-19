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
 * Tests for finding a course or activity the sync account may read.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(sync_access::class)]
final class sync_access_test extends advanced_testcase {
    /**
     * Give a new user the sync permission in one course only.
     *
     * @param \stdClass $course
     */
    private function sync_user_for(\stdClass $course): void {
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $roleid = $generator->create_role();
        $context = \context_course::instance($course->id);
        assign_capability('block/coursesync:sync', CAP_ALLOW, $roleid, $context->id, true);
        role_assign($roleid, $user->id, $context->id);
        $this->setUser($user);
    }

    /**
     * A course the account may sync is returned; one it may not looks exactly like one that does not exist.
     */
    public function test_a_course_that_may_not_be_synced_looks_like_one_that_does_not_exist(): void {
        $this->resetAfterTest();
        $allowed = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $this->sync_user_for($allowed);

        $this->assertSame((int) $allowed->id, (int) sync_access::course($allowed->id)->id);

        $messages = [];
        foreach ([$other->id, 987654] as $courseid) {
            try {
                sync_access::course($courseid);
                $this->fail('A course was returned without the sync permission.');
            } catch (\moodle_exception $e) {
                $this->assertSame('errorcoursenotfound', $e->errorcode);
                $messages[] = $e->getMessage();
            }
        }

        $this->assertSame($messages[0], $messages[1]);
    }

    /**
     * The same for an activity, answered with the activity message.
     */
    public function test_an_activity_in_a_course_that_may_not_be_synced_looks_like_one_that_does_not_exist(): void {
        global $DB;

        $this->resetAfterTest();
        $allowed = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $mine = $this->getDataGenerator()->create_module('page', ['course' => $allowed->id]);
        $theirs = $this->getDataGenerator()->create_module('page', ['course' => $other->id]);
        $gone = $this->getDataGenerator()->create_module('page', ['course' => $allowed->id]);
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $gone->cmid]);
        $this->sync_user_for($allowed);

        $this->assertSame((int) $mine->cmid, (int) sync_access::activity($mine->cmid)->id);

        foreach ([$theirs->cmid, $gone->cmid, 987654] as $cmid) {
            try {
                sync_access::activity($cmid);
                $this->fail('An activity was returned that the account may not sync.');
            } catch (\moodle_exception $e) {
                $this->assertSame('erroractivitynotfound', $e->errorcode);
            }
        }
    }
}
