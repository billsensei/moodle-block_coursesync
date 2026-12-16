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
 * Tests for preparing a site as the source of a Course Sync.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(source_setup::class)]
final class source_setup_test extends advanced_testcase {
    /**
     * Start from a site where nothing is switched on, as a fresh one is.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        set_config('enablewebservices', 0);
        set_config('webserviceprotocols', '');
    }

    /**
     * Options for a course.
     *
     * @param int $courseid
     * @param string $username
     * @return array
     */
    private function course_options(int $courseid, string $username = ''): array {
        return ['scope' => 'course', 'scopeid' => $courseid, 'username' => $username];
    }

    /**
     * Everything the guide's steps 1 to 6 leave behind, after one run.
     */
    public function test_apply_does_the_steps(): void {
        global $DB, $CFG;

        $course = $this->getDataGenerator()->create_course(['shortname' => 'SRCX']);

        $result = source_setup::apply($this->course_options($course->id));

        $this->assertNotEmpty($CFG->enablewebservices);
        $this->assertContains('rest', explode(',', get_config('core', 'webserviceprotocols')));

        $service = $DB->get_record('external_services', ['shortname' => 'block_coursesync'], '*', MUST_EXIST);
        $this->assertEquals(1, $service->enabled);
        $this->assertEquals(1, $service->restrictedusers, 'Still limited to the authorised accounts');
        $this->assertEquals(0, $service->downloadfiles, 'Files stay off');

        $user = $DB->get_record('user', ['username' => 'coursesyncservice'], '*', MUST_EXIST);
        $this->assertSame('manual', $user->auth);
        $this->assertEquals(1, $user->confirmed);
        $this->assertFalse(is_siteadmin($user));
        $this->assertTrue($DB->record_exists(
            'external_services_users',
            ['externalserviceid' => $service->id, 'userid' => $user->id]
        ));

        $this->assertSame($user->username, $result->username);
        $this->assertSame('SRCX', $result->course);
        $this->assertSame([], $result->problems);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $result->token);
        $this->assertTrue($DB->record_exists('external_tokens', ['token' => $result->token, 'userid' => $user->id]));

        [$decoded] = pairing_code::decode($result->code);
        $this->assertSame($result->token, $decoded->token);
        $this->assertSame($CFG->wwwroot, $decoded->url);
        $this->assertSame('SRCX', $decoded->course);
    }

    /**
     * The sync account can sync in the chosen course and nowhere else, and holds none of the sharing permissions.
     */
    public function test_account_reaches_only_the_chosen_course(): void {
        global $DB;

        $chosen = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $othercat = $this->getDataGenerator()->create_category();

        source_setup::apply($this->course_options($chosen->id));

        $user = $DB->get_record('user', ['username' => 'coursesyncservice'], '*', MUST_EXIST);
        $system = \context_system::instance();
        $chosenctx = \context_course::instance($chosen->id);

        $this->assertTrue(has_capability('webservice/rest:use', $system, $user));
        $this->assertTrue(has_capability('block/coursesync:sync', $chosenctx, $user));
        $this->assertTrue(has_capability('moodle/course:view', $chosenctx, $user));

        foreach ([\context_course::instance($other->id), \context_coursecat::instance($othercat->id), $system] as $context) {
            $this->assertFalse(has_capability('block/coursesync:sync', $context, $user));
            $this->assertFalse(has_capability('moodle/course:view', $context, $user));
        }

        // The reader role is held in exactly one place.
        $reader = $DB->get_record('role', ['shortname' => 'coursesyncreader'], '*', MUST_EXIST);
        $assignments = $DB->get_records('role_assignments', ['roleid' => $reader->id, 'userid' => $user->id]);
        $this->assertCount(1, $assignments);
        $this->assertEquals($chosenctx->id, reset($assignments)->contextid);

        // The REST role is the site-level one, and carries nothing else.
        $rest = $DB->get_record('role', ['shortname' => 'coursesyncrest'], '*', MUST_EXIST);
        $this->assertTrue($DB->record_exists(
            'role_assignments',
            ['roleid' => $rest->id, 'userid' => $user->id, 'contextid' => $system->id]
        ));
        $this->assertEquals(['webservice/rest:use'], array_values($DB->get_fieldset_select(
            'role_capabilities',
            'capability',
            'roleid = ? AND permission = ?',
            [$rest->id, CAP_ALLOW]
        )));

        // Nothing that shares students' data is given, or switched on.
        foreach (['exportgrades', 'exportsubmissions', 'exportmarks'] as $capability) {
            $this->assertFalse(has_capability('block/coursesync:' . $capability, $chosenctx, $user));
        }
        foreach (['allowgradeexport', 'allowsubmissionexport', 'allowmarksexport', 'allowattemptexport'] as $setting) {
            $this->assertEmpty(get_config('block_coursesync', $setting), $setting);
        }
    }

    /**
     * A category: the reader role is given at the category, and the code carries no course.
     */
    public function test_category_scope(): void {
        global $DB;

        $category = $this->getDataGenerator()->create_category();
        $incategory = $this->getDataGenerator()->create_course(['category' => $category->id]);
        $outside = $this->getDataGenerator()->create_course();

        $result = source_setup::apply(['scope' => 'category', 'scopeid' => $category->id, 'username' => '']);

        $user = $DB->get_record('user', ['username' => 'coursesyncservice'], '*', MUST_EXIST);

        $this->assertSame('', $result->course);
        [$decoded] = pairing_code::decode($result->code);
        $this->assertSame('', $decoded->course);
        $this->assertTrue(has_capability('block/coursesync:sync', \context_course::instance($incategory->id), $user));
        $this->assertFalse(has_capability('block/coursesync:sync', \context_course::instance($outside->id), $user));
    }

    /**
     * Running it again changes nothing and gives the same code.
     */
    public function test_apply_twice_changes_nothing(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $first = source_setup::apply($this->course_options($course->id));

        $counts = fn() => [
            $DB->count_records('user'),
            $DB->count_records('role'),
            $DB->count_records('role_assignments'),
            $DB->count_records('role_capabilities'),
            $DB->count_records('external_tokens'),
            $DB->count_records('external_services_users'),
        ];
        $before = $counts();

        $second = source_setup::apply($this->course_options($course->id));

        $this->assertSame($before, $counts());
        $this->assertSame($first->token, $second->token);
        $this->assertSame($first->code, $second->code);

        foreach (source_setup::plan($this->course_options($course->id)) as $step) {
            $this->assertSame(source_setup::STATE_DONE, $step['state'], $step['key']);
        }
    }

    /**
     * The plan changes nothing, and on a fresh site every step is still to do except the ones that cost nothing.
     */
    public function test_plan_changes_nothing(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $users = $DB->count_records('user');
        $roles = $DB->count_records('role');
        $tokens = $DB->count_records('external_tokens');

        $plan = source_setup::plan($this->course_options($course->id));
        $states = array_column($plan, 'state', 'key');

        $this->assertSame($users, $DB->count_records('user'));
        $this->assertSame($roles, $DB->count_records('role'));
        $this->assertSame($tokens, $DB->count_records('external_tokens'));
        $this->assertEmpty(get_config('core', 'enablewebservices'));

        $keys = ['webservices', 'rest', 'service', 'rolerest', 'rolereader', 'account', 'restassign', 'readerassign'];

        foreach (array_merge($keys, ['authorised', 'token']) as $key) {
            $this->assertSame(source_setup::STATE_TODO, $states[$key], $key);
        }
    }

    /**
     * A service that is missing (the plugin is not fully installed) stops everything rather than half-doing it.
     */
    public function test_missing_service_blocks(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $DB->delete_records('external_services', ['shortname' => 'block_coursesync']);

        $states = array_column(source_setup::plan($this->course_options($course->id)), 'state', 'key');
        $this->assertSame(source_setup::STATE_BLOCKED, $states['service']);

        try {
            source_setup::apply($this->course_options($course->id));
            $this->fail('Expected a refusal');
        } catch (\moodle_exception $e) {
            $this->assertSame('errorpreparesteps', $e->errorcode);
        }

        $this->assertFalse($DB->record_exists('user', ['username' => 'coursesyncservice']));
        $this->assertFalse($DB->record_exists('role', ['shortname' => 'coursesyncreader']));
    }

    /**
     * A named account that exists is used, and keeps what it had.
     */
    public function test_existing_account_is_reused(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $existing = $this->getDataGenerator()->create_user(['username' => 'syncbot']);
        $users = $DB->count_records('user');

        $result = source_setup::apply($this->course_options($course->id, 'SyncBot'));

        $this->assertSame($users, $DB->count_records('user'));
        $this->assertSame('syncbot', $result->username);
        $this->assertTrue($DB->record_exists('external_tokens', ['token' => $result->token, 'userid' => $existing->id]));
    }

    /**
     * One account for each other site: a second course for the same username would widen the first token, so it is refused.
     */
    public function test_second_course_with_the_same_account_is_blocked(): void {
        global $DB;

        $coursea = $this->getDataGenerator()->create_course(['shortname' => 'ONLYA']);
        $courseb = $this->getDataGenerator()->create_course(['shortname' => 'THEB']);

        source_setup::apply($this->course_options($coursea->id));

        $states = array_column(source_setup::plan($this->course_options($courseb->id)), 'state', 'key');
        $this->assertSame(source_setup::STATE_BLOCKED, $states['accountscope']);

        try {
            source_setup::apply($this->course_options($courseb->id));
            $this->fail('Expected a refusal');
        } catch (\moodle_exception $e) {
            $this->assertSame('errorpreparesteps', $e->errorcode);
            $this->assertStringContainsString('ONLYA', $e->a);
        }

        // Nothing was widened: the account still reaches the first course only.
        $user = $DB->get_record('user', ['username' => 'coursesyncservice'], '*', MUST_EXIST);
        $this->assertTrue(has_capability('block/coursesync:sync', \context_course::instance($coursea->id), $user));
        $this->assertFalse(has_capability('block/coursesync:sync', \context_course::instance($courseb->id), $user));

        // A different account for the second one is fine.
        $second = source_setup::apply($this->course_options($courseb->id, 'syncfortheb'));
        $this->assertSame('THEB', $second->course);
        $this->assertNotEquals(
            source_setup::apply($this->course_options($coursea->id))->token,
            $second->token
        );
    }

    /**
     * A person's account that already reaches courses (a teacher) is refused: its token would reach them too.
     */
    public function test_account_with_other_roles_or_enrolments_is_blocked(): void {
        global $DB;

        $chosen = $this->getDataGenerator()->create_course();
        $taught = $this->getDataGenerator()->create_course(['shortname' => 'TAUGHT']);
        $category = $this->getDataGenerator()->create_category(['name' => 'Faculty']);
        $teacher = $this->getDataGenerator()->create_user(['username' => 'ateacher']);
        $this->getDataGenerator()->enrol_user($teacher->id, $taught->id, 'editingteacher');
        $roles = $DB->count_records('role_assignments');

        $states = array_column(source_setup::plan($this->course_options($chosen->id, 'ateacher')), 'state', 'key');
        $this->assertSame(source_setup::STATE_BLOCKED, $states['accountscope']);

        try {
            source_setup::apply($this->course_options($chosen->id, 'ateacher'));
            $this->fail('Expected a refusal');
        } catch (\moodle_exception $e) {
            $this->assertSame('errorpreparesteps', $e->errorcode);
            $this->assertStringContainsString('TAUGHT', $e->a);
        }

        $this->assertSame($roles, $DB->count_records('role_assignments'));
        $this->assertFalse($DB->record_exists('role', ['shortname' => 'coursesyncreader']));

        // A role held in a category counts as well, with no enrolment at all.
        $manager = $this->getDataGenerator()->create_user(['username' => 'acatmanager']);
        $managerrole = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($managerrole, $manager->id, \context_coursecat::instance($category->id)->id);
        $states = array_column(source_setup::plan($this->course_options($chosen->id, 'acatmanager')), 'state', 'key');
        $this->assertSame(source_setup::STATE_BLOCKED, $states['accountscope']);
    }

    /**
     * What an account holds inside the chosen course or category does not count against it.
     */
    public function test_reach_inside_the_chosen_place_is_allowed(): void {
        $category = $this->getDataGenerator()->create_category();
        $incategory = $this->getDataGenerator()->create_course(['category' => $category->id]);
        $chosen = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user(['username' => 'insider']);
        $this->getDataGenerator()->enrol_user($user->id, $chosen->id, 'student');
        $other = $this->getDataGenerator()->create_user(['username' => 'catinsider']);
        $this->getDataGenerator()->enrol_user($other->id, $incategory->id, 'student');

        $states = array_column(source_setup::plan($this->course_options($chosen->id, 'insider')), 'state', 'key');
        $this->assertSame(source_setup::STATE_DONE, $states['accountscope']);

        $states = array_column(
            source_setup::plan(['scope' => 'category', 'scopeid' => $category->id, 'username' => 'catinsider']),
            'state',
            'key'
        );
        $this->assertSame(source_setup::STATE_DONE, $states['accountscope']);

        // But enrolled in a course outside the category is not inside it.
        $states = array_column(
            source_setup::plan(['scope' => 'category', 'scopeid' => $category->id, 'username' => 'insider']),
            'state',
            'key'
        );
        $this->assertSame(source_setup::STATE_BLOCKED, $states['accountscope']);
    }

    /**
     * Moodle's note of a new token in the session is cleared: the token is shown on one page and left nowhere else.
     */
    public function test_token_is_not_left_in_the_session(): void {
        global $SESSION;

        $course = $this->getDataGenerator()->create_course();

        source_setup::apply($this->course_options($course->id));

        $this->assertEmpty($SESSION->webservicenewlycreatedtoken ?? null);
    }

    /**
     * An existing role of the same short name keeps its other permissions; only what is needed is added.
     */
    public function test_existing_role_is_only_added_to(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $roleid = create_role('My own reader', 'coursesyncreader', '');
        assign_capability('mod/forum:viewdiscussion', CAP_ALLOW, $roleid, \context_system::instance()->id);
        set_role_contextlevels($roleid, [CONTEXT_MODULE]);

        source_setup::apply($this->course_options($course->id));

        $this->assertEquals(1, $DB->count_records('role', ['shortname' => 'coursesyncreader']));
        foreach (['mod/forum:viewdiscussion', 'block/coursesync:sync'] as $capability) {
            $this->assertTrue($DB->record_exists(
                'role_capabilities',
                ['roleid' => $roleid, 'capability' => $capability, 'permission' => CAP_ALLOW]
            ), $capability);
        }
        $levels = array_map('intval', get_role_contextlevels($roleid));
        $this->assertEqualsCanonicalizing([CONTEXT_MODULE, CONTEXT_COURSECAT, CONTEXT_COURSE], $levels);
    }

    /**
     * A role name that is already taken does not stop it.
     */
    public function test_role_name_clash(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        create_role(get_string('prepare_rolename_reader', 'block_coursesync'), 'somethingelse', '');

        source_setup::apply($this->course_options($course->id));

        $this->assertTrue($DB->record_exists('role', ['shortname' => 'coursesyncreader']));
    }

    /**
     * Choices that are refused, and what is said.
     */
    public function test_validate(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $suspended = $this->getDataGenerator()->create_user(['username' => 'sleeper', 'suspended' => 1]);
        $nologin = $this->getDataGenerator()->create_user(['username' => 'nologinuser', 'auth' => 'nologin']);

        $this->assertNull(source_setup::validate($this->course_options($course->id)));
        $this->assertNull(source_setup::validate(['scope' => 'category', 'scopeid' => $course->category]));

        $this->assertSame('errorpreparescope', source_setup::validate($this->course_options(SITEID)), 'Not the front page');
        $this->assertSame('errorpreparescope', source_setup::validate($this->course_options(0)));
        $this->assertSame('errorpreparescope', source_setup::validate($this->course_options(99999)));
        $this->assertSame('errorpreparescope', source_setup::validate(['scope' => 'category', 'scopeid' => 99999]));
        $this->assertSame('errorpreparescope', source_setup::validate(['scope' => 'site', 'scopeid' => 1]));
        $this->assertSame('errorpreparescope', source_setup::validate([]));
        $this->assertSame('errorprepareusername', source_setup::validate($this->course_options($course->id, 'No Spaces!')));
        $this->assertSame('errorprepareaccount', source_setup::validate($this->course_options($course->id, 'sleeper')));
        $this->assertSame('errorprepareaccount', source_setup::validate($this->course_options($course->id, 'nologinuser')));
        $this->assertSame('errorprepareaccount', source_setup::validate($this->course_options($course->id, 'guest')));
        $this->assertSame('errorprepareadmin', source_setup::validate($this->course_options($course->id, 'admin')));

        // And apply() refuses the same things, without a form in front of it.
        $this->expectException(\moodle_exception::class);
        source_setup::apply($this->course_options($course->id, 'admin'));
    }

    /**
     * A permission set somewhere above that stops the account is reported, not hidden.
     */
    public function test_a_prohibit_is_reported(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        source_setup::apply($this->course_options($course->id));

        $reader = $DB->get_record('role', ['shortname' => 'coursesyncreader'], '*', MUST_EXIST);
        // An override in the course itself: the role's own definition is repaired by apply(), an override is not its to touch.
        assign_capability('moodle/course:view', CAP_PROHIBIT, $reader->id, \context_course::instance($course->id)->id, true);

        $result = source_setup::apply($this->course_options($course->id));

        $this->assertContains('errorpreparecheckreader', $result->problems);
        $this->assertNotContains('errorpreparecheckrest', $result->problems);
    }

    /**
     * A step that fails is reported as the failure it is, and no token is left behind.
     *
     * The rollback of the earlier steps is not visible here: PHPUnit runs every test inside a transaction of its own,
     * so a rollback inside it only marks that one. It was checked on a real site (Phase 129 in LEARNFROMME.md).
     */
    public function test_failure_is_reported(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();

        // The token is the last thing made. A service that needs a permission the new account lacks refuses it there,
        // after the roles, the account and its assignments exist.
        $DB->set_field('external_services', 'requiredcapability', 'moodle/site:config', ['shortname' => 'block_coursesync']);

        try {
            source_setup::apply($this->course_options($course->id));
            $this->fail('Expected the token to be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('nocapabilitytousethisservice', $e->errorcode);
        }

        $this->assertFalse($DB->record_exists('external_tokens', ['name' => get_string('prepare_tokenname', 'block_coursesync')]));
    }

    /**
     * The account's address can never receive mail, whatever the site's no-reply address is, so a password reset for the
     * account (found by its documented username) cannot be read by anyone.
     */
    public function test_account_email_is_unreachable(): void {
        global $DB;

        foreach ([null, 'noreply@real-mailbox.example.edu'] as $noreply) {
            if ($noreply === null) {
                unset_config('noreplyaddress');
            } else {
                set_config('noreplyaddress', $noreply);
            }

            $DB->delete_records('user', ['username' => 'coursesyncservice']);
            $course = $this->getDataGenerator()->create_course();
            source_setup::apply($this->course_options($course->id));

            $email = $DB->get_field('user', 'email', ['username' => 'coursesyncservice']);
            $this->assertTrue(validate_email($email));
            $this->assertStringEndsWith('.invalid', $email);
            $this->assertStringNotContainsString('real-mailbox', $email);
        }
    }
}
