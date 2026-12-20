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

/**
 * Behat page resolver for block_coursesync.
 *
 * @package    block_coursesync
 * @category   test
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Lets scenarios open this plugin's pages by course shortname.
 *
 * @package    block_coursesync
 * @category   test
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_block_coursesync extends behat_base {
    /** @var string The account this site issues its own sync token to. */
    public const SYNC_USERNAME = 'coursesync_behat';

    /** @var string|null The token this site issued to itself, for the scenario to paste. */
    protected static ?string $synctoken = null;
    /**
     * Recognised page types.
     *
     * Recognised page names are:
     * | Setup   | Course shortname | The connection setup wizard for that course's block |
     * | Preview | Course shortname | The remote change preview for that course's block   |
     * | Sync    | Course shortname | The sync page for that course's block               |
     * | History | Course shortname | The sync history for that course's block            |
     * | Grades  | Course shortname | The grade pull page for that course's block         |
     * | Marks   | Course shortname | The marks and feedback pull page for that course's block |
     *
     * @param string $type identifies which type of page this is, e.g. 'Preview'
     * @param string $identifier identifies the particular page, here a course shortname
     * @return moodle_url the corresponding URL
     * @throws Exception with a meaningful error message if the specified page cannot be found
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;

        $courseid = $this->get_course_id($identifier);
        $context = context_course::instance($courseid);

        $instance = $DB->get_record('block_instances', [
            'blockname' => 'coursesync',
            'parentcontextid' => $context->id,
        ]);

        if (!$instance) {
            throw new Exception("No Course Sync block in the course '{$identifier}'.");
        }

        $params = ['instanceid' => $instance->id, 'courseid' => $courseid];

        switch (strtolower($type)) {
            case 'setup':
                return new moodle_url('/blocks/coursesync/setup.php', $params);
            case 'preview':
                return new moodle_url('/blocks/coursesync/preview.php', $params);
            case 'sync':
                return new moodle_url('/blocks/coursesync/sync.php', $params);
            case 'history':
                return new moodle_url('/blocks/coursesync/history.php', $params);
            case 'grades':
                return new moodle_url('/blocks/coursesync/grades.php', $params);
            case 'submissions':
                return new moodle_url('/blocks/coursesync/submissions.php', $params);
            case 'marks':
                return new moodle_url('/blocks/coursesync/marks.php', $params);
            default:
                throw new Exception("Unrecognised page type '{$type}'.");
        }
    }

    /**
     * Set this site up so it can act as its own Course Sync source.
     *
     * A full teacher-facing test needs a source site to talk to. Rather than
     * depending on a second server being up, the Behat site is pointed at
     * itself: web services are switched on, the Course Sync service is enabled,
     * and a token is issued to an account that holds the three capabilities the
     * service needs. Everything after that is a real web service call.
     *
     * @Given /^this site is set up as a Course Sync source$/
     */
    public function this_site_is_set_up_as_a_course_sync_source() {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/user/lib.php');
        require_once($CFG->dirroot . '/webservice/lib.php');

        set_config('enablewebservices', 1);

        // Read the current protocol list from the database, not from $CFG.
        // This step runs inside the long-lived Behat CLI process, which
        // handles every scenario in the feature one after another; the
        // database is reset between scenarios but $CFG is not. A value this
        // process wrote for an earlier scenario stays sitting in $CFG after
        // the database has been wiped back to a state that never had it, so
        // trusting $CFG here silently skips a write a reset scenario
        // actually needs, leaving webserviceprotocols unset and the self-sync
        // ping refused with HTTP 403 - intermittently, depending on whether
        // this happens to be the first scenario in the process to reach this
        // step.
        $current = (string) ($DB->get_field('config', 'value', ['name' => 'webserviceprotocols']) ?: '');
        $protocols = $current === '' ? [] : explode(',', $current);

        if (!in_array('rest', $protocols, true)) {
            $protocols[] = 'rest';
            set_config('webserviceprotocols', implode(',', $protocols));
        }

        $service = $DB->get_record('external_services', ['shortname' => 'block_coursesync'], '*', MUST_EXIST);
        $service->enabled = 1;
        $DB->update_record('external_services', $service);

        $user = $DB->get_record('user', ['username' => self::SYNC_USERNAME]);

        if (!$user) {
            $new = new stdClass();
            $new->username = self::SYNC_USERNAME;
            $new->firstname = 'Course Sync';
            $new->lastname = 'Service';
            $new->email = 'coursesync-service@example.invalid';
            $new->auth = 'manual';
            $new->confirmed = 1;
            $new->mnethostid = $CFG->mnet_localhost_id;
            $new->password = 'Sync#Service1!';
            // Moodle 5.3 moved user_create_user() to \core\user::create_user() and deprecated the old name.
            if (method_exists(\core\user::class, 'create_user')) {
                $newid = \core\user::create_user($new, true, false);
            } else {
                $newid = user_create_user($new, true, false);
            }
            $user = $DB->get_record('user', ['id' => $newid], '*', MUST_EXIST);
        }

        $syscontext = context_system::instance();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'coursesyncservice']);

        if (!$roleid) {
            $roleid = create_role('Course Sync service', 'coursesyncservice', 'Calls the Course Sync service.');
        }

        set_role_contextlevels($roleid, [CONTEXT_SYSTEM]);
        assign_capability('block/coursesync:sync', CAP_ALLOW, $roleid, $syscontext->id, true);
        assign_capability('webservice/rest:use', CAP_ALLOW, $roleid, $syscontext->id, true);
        assign_capability('moodle/course:view', CAP_ALLOW, $roleid, $syscontext->id, true);
        role_assign($roleid, $user->id, $syscontext->id);
        reload_all_capabilities();

        if (!$DB->record_exists('external_services_users', ['externalserviceid' => $service->id, 'userid' => $user->id])) {
            $authorised = new stdClass();
            $authorised->externalserviceid = $service->id;
            $authorised->userid = $user->id;
            $authorised->timecreated = time();
            (new webservice())->add_ws_authorised_user($authorised);
        }

        $existing = $DB->get_record('external_tokens', [
            'externalserviceid' => $service->id,
            'userid' => $user->id,
            'tokentype' => EXTERNAL_TOKEN_PERMANENT,
        ]);

        self::$synctoken = $existing
            ? $existing->token
            : \core_external\util::generate_token(
                EXTERNAL_TOKEN_PERMANENT,
                $service,
                $user->id,
                $syscontext,
                0,
                '',
                'Course Sync (behat)'
            );
    }

    /**
     * Record the remote site address on a course's Course Sync block.
     *
     * This stands in for the first step of the setup wizard. Everything from the
     * token onwards is done through the interface by the scenario itself.
     *
     * @Given /^the Course Sync block in course "(?P<shortname>(?:[^"]|\\")*)" points at this site$/
     * @param string $shortname
     */
    public function the_course_sync_block_points_at_this_site(string $shortname) {
        global $CFG, $DB;

        $courseid = $this->get_course_id($shortname);
        $context = context_course::instance($courseid);

        $instance = $DB->get_record('block_instances', [
            'blockname' => 'coursesync',
            'parentcontextid' => $context->id,
        ], '*', MUST_EXIST);

        \block_coursesync\connection::set_url($instance->id, $courseid, $CFG->wwwroot);
    }

    /**
     * Move every Course Sync run in a course a minute into the past.
     *
     * Whether a copy has changed since it was pulled is measured to the
     * second, from the start of the run that pulled it. A scenario that
     * copies something and then edits it on the source can easily do both
     * within one second, which is not a change at all by that measure. This
     * makes "edited after it was copied" unambiguous without waiting.
     *
     * @Given /^the Course Sync runs in course "(?P<shortname>(?:[^"]|\\")*)" happened a minute ago$/
     * @param string $shortname
     */
    public function the_course_sync_runs_happened_a_minute_ago(string $shortname) {
        global $DB;

        $DB->execute(
            'UPDATE {block_coursesync_run} SET timestarted = timestarted - 60, timefinished = timefinished - 60
              WHERE courseid = ?',
            [$this->get_course_id($shortname)]
        );
    }

    /**
     * Record a user as having completed the synced copy of an activity.
     *
     * Progress recorded against the copy is enough for Course Sync to treat
     * it as holding people's work, and needs no activity-specific set-up.
     *
     * @Given /^"(?P<user>(?:[^"]|\\")*)" has completed the synced "(?P<name>(?:[^"]|\\")*)" in course "(?P<course>(?:[^"]|\\")*)"$/
     * @param string $user
     * @param string $name
     * @param string $course
     */
    public function user_has_completed_the_synced_activity(string $user, string $name, string $course) {
        global $DB;

        $DB->insert_record('course_modules_completion', (object) [
            'coursemoduleid' => $this->synced_cm($name, $course)->id,
            'userid' => $DB->get_field('user', 'id', ['username' => $user], MUST_EXIST),
            'completionstate' => 1,
            'timemodified' => time(),
        ]);
    }

    /**
     * The copy Course Sync made of an activity, found by its name.
     *
     * @param string $name
     * @param string $course course shortname
     * @return cm_info
     */
    protected function synced_cm(string $name, string $course): cm_info {
        foreach (get_fast_modinfo($this->get_course_id($course))->get_cms() as $cm) {
            if ($cm->name === $name && str_starts_with((string) $cm->idnumber, 'coursesync-')) {
                return $cm;
            }
        }

        throw new \Exception('No synced activity "' . $name . '" in course "' . $course . '"');
    }

    /**
     * Give a student a grade, by hand, in the synced copy of an activity.
     *
     * Core's "grade grades" generator finds a grade item by name alone, which
     * is ambiguous once an activity has been copied into a course on the same
     * site. This finds the copy.
     *
     * @Given /^"(?P<user>[^"]*)" has a grade of "(?P<grade>[\d.]+)" in the synced "(?P<name>[^"]*)" in course "(?P<course>[^"]*)"$/
     * @param string $user
     * @param string $grade
     * @param string $name
     * @param string $course
     */
    public function user_has_a_grade_in_the_synced_activity(string $user, string $grade, string $name, string $course) {
        global $CFG, $DB;

        require_once($CFG->libdir . '/gradelib.php');

        $cm = $this->synced_cm($name, $course);
        $gradeitem = grade_item::fetch([
            'courseid' => $cm->course,
            'itemtype' => 'mod',
            'itemmodule' => $cm->modname,
            'iteminstance' => $cm->instance,
            'itemnumber' => 0,
        ]);
        $gradeitem->update_final_grade($DB->get_field('user', 'id', ['username' => $user], MUST_EXIST), (float) $grade, 'behat');
    }

    /**
     * Open the quiz's own Grades report for the synced copy of a quiz.
     *
     * Core's quiz page steps find a quiz by name, which is ambiguous once a
     * quiz has been copied into a course on the same site.
     *
     * @When /^I am on the grades report for the synced quiz "(?P<name>[^"]*)" in course "(?P<course>[^"]*)"$/
     * @param string $name
     * @param string $course
     */
    public function i_am_on_the_grades_report_for_the_synced_quiz(string $name, string $course) {
        $url = new moodle_url('/mod/quiz/report.php', ['id' => $this->synced_cm($name, $course)->id, 'mode' => 'overview']);
        $this->execute('behat_general::i_visit', [$url]);
    }

    /**
     * Change a question's maximum mark in the synced copy of a quiz, as a
     * teacher editing the copy would - so it no longer lines up with the
     * original.
     *
     * @Given /^slot (?P<slot>\d+) of the synced quiz "(?P<name>[^"]*)" in "(?P<course>[^"]*)" is worth "(?P<mark>[\d.]+)"$/
     * @param int $slot
     * @param string $name
     * @param string $course
     * @param string $mark
     */
    public function the_maximum_mark_of_a_synced_quiz_slot_is(int $slot, string $name, string $course, string $mark) {
        global $DB;

        $cm = $this->synced_cm($name, $course);
        $DB->set_field('quiz_slots', 'maxmark', (float) $mark, ['quizid' => $cm->instance, 'slot' => $slot]);
        \mod_quiz\quiz_settings::create($cm->instance)->get_grade_calculator()->recompute_quiz_sumgrades();
    }

    /**
     * Switch on one direction of grade sync for this site.
     *
     * Sharing also gives the account "this site is set up as a Course Sync
     * source" created the permission to read grades, so it needs that step
     * first.
     *
     * @Given /^Course Sync grade (?P<direction>sharing|pulling) is switched on$/
     * @param string $direction
     */
    public function course_sync_grade_direction_is_switched_on(string $direction) {
        global $DB;

        if ($direction === 'pulling') {
            set_config('allowgradepull', 1, 'block_coursesync');

            return;
        }

        set_config('allowgradeexport', 1, 'block_coursesync');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'coursesyncservice'], MUST_EXIST);
        assign_capability('block/coursesync:exportgrades', CAP_ALLOW, $roleid, context_system::instance()->id, true);
        reload_all_capabilities();
    }

    /**
     * Switch syncs to the background and make cron look as if it has been
     * running, so Sync now queues the run instead of doing it in the page.
     *
     * @Given /^Course Sync background runs are switched on$/
     */
    public function course_sync_background_runs_are_switched_on() {
        set_config('runinbackground', 1, 'block_coursesync');
        set_config('lastcronstart', time(), 'tool_task');
    }

    /**
     * Let teachers switch on automatic syncs.
     *
     * @Given /^Course Sync automatic syncs are allowed$/
     */
    public function course_sync_automatic_syncs_are_allowed() {
        set_config('allowscheduledsync', 1, 'block_coursesync');
    }

    /**
     * Make cron look as if it has stopped.
     *
     * @Given /^Moodle's cron has not run for a day$/
     */
    public function moodles_cron_has_not_run_for_a_day() {
        set_config('lastcronstart', time() - DAYSECS, 'tool_task');
    }

    /**
     * A student hands work in to the synced copy of an assignment, as they
     * would have here.
     *
     * Core's "mod_assign > submissions" generator finds an assignment by name
     * alone, which is ambiguous once it has been copied into a course on the
     * same site. This finds the copy.
     *
     * @Given /^"(?P<user>[^"]*)" has handed in "(?P<text>[^"]*)" to the synced "(?P<name>[^"]*)" in course "(?P<course>[^"]*)"$/
     * @param string $user
     * @param string $text
     * @param string $name
     * @param string $course
     */
    public function user_has_handed_in_to_the_synced_assignment(string $user, string $text, string $name, string $course) {
        global $DB;

        $cm = $this->synced_cm($name, $course);
        testing_util::get_data_generator()->get_plugin_generator('mod_assign')->create_submission([
            'cmid' => $cm->id,
            'userid' => $DB->get_field('user', 'id', ['username' => $user], MUST_EXIST),
            'onlinetext' => $text,
        ]);
    }

    /**
     * Switch on one direction of assignment submission sync for this site.
     *
     * Sharing also gives the account "this site is set up as a Course Sync
     * source" created the permission to read submissions, so it needs that
     * step first.
     *
     * @Given /^Course Sync submission (?P<direction>sharing|pulling) is switched on$/
     * @param string $direction
     */
    public function course_sync_submission_direction_is_switched_on(string $direction) {
        global $DB;

        if ($direction === 'pulling') {
            set_config('allowsubmissionpull', 1, 'block_coursesync');

            return;
        }

        set_config('allowsubmissionexport', 1, 'block_coursesync');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'coursesyncservice'], MUST_EXIST);
        assign_capability('block/coursesync:exportsubmissions', CAP_ALLOW, $roleid, context_system::instance()->id, true);
        reload_all_capabilities();
    }

    /**
     * A teacher has marked a student's work in an assignment, with a comment.
     *
     * Found by name in the one course, so it works on the original even though
     * the copy has the same name on this site.
     *
     * @Given /^"(?P<user>.*?)" was marked (?P<grade>[\d.]+) with "(?P<comment>.*?)" in "(?P<name>.*?)" of "(?P<course>.*?)"$/
     * @param string $user
     * @param string $grade
     * @param string $comment
     * @param string $name
     * @param string $course
     */
    public function user_has_been_marked(string $user, string $grade, string $comment, string $name, string $course) {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $courseid = $this->get_course_id($course);
        $assigninstance = $DB->get_record('assign', ['course' => $courseid, 'name' => $name], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('assign', $assigninstance->id, $courseid, false, MUST_EXIST);
        $assign = new assign(context_module::instance($cm->id), $cm, get_course($courseid));
        $userid = $DB->get_field('user', 'id', ['username' => $user], MUST_EXIST);

        $row = $assign->get_user_grade($userid, true);
        $DB->insert_record('assignfeedback_comments', (object) [
            'assignment' => $assigninstance->id,
            'grade' => $row->id,
            'commenttext' => $comment,
            'commentformat' => FORMAT_HTML,
        ]);
        $row->grade = (float) $grade;
        $row->grader = get_admin()->id;
        $assign->update_grade($row);
    }

    /**
     * Switch on one direction of assignment marks sync for this site.
     *
     * Sharing also gives the account "this site is set up as a Course Sync
     * source" created the permission to read marks, so it needs that step first.
     *
     * @Given /^Course Sync marks (?P<direction>sharing|pulling) is switched on$/
     * @param string $direction
     */
    public function course_sync_marks_direction_is_switched_on(string $direction) {
        global $DB;

        if ($direction === 'pulling') {
            set_config('allowmarkspull', 1, 'block_coursesync');

            return;
        }

        set_config('allowmarksexport', 1, 'block_coursesync');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'coursesyncservice'], MUST_EXIST);
        assign_capability('block/coursesync:exportmarks', CAP_ALLOW, $roleid, context_system::instance()->id, true);
        reload_all_capabilities();
    }

    /**
     * Switch on one direction of sharing or pulling every attempt of assignments.
     *
     * Sharing is the switch on the source; it also needs the submissions or
     * marks permission, which the steps for those give. Pulling is the switch
     * on the destination.
     *
     * @Given /^Course Sync attempts (?P<direction>sharing|pulling) is switched on$/
     * @param string $direction
     */
    public function course_sync_attempts_direction_is_switched_on(string $direction) {
        set_config($direction === 'pulling' ? 'allowattemptspull' : 'allowattemptsexport', 1, 'block_coursesync');
    }

    /**
     * A teacher gives a student another go, and the student hands in more work.
     *
     * Found by name in the one course, so it works on the original even though
     * the copy has the same name on this site. The assignment must allow more
     * attempts and be set to reopen by hand.
     *
     * @Given /^"([^"]*)" has handed in a further attempt "([^"]*)" to "([^"]*)" of "([^"]*)"$/
     * @param string $user
     * @param string $text
     * @param string $name
     * @param string $course
     */
    public function user_has_handed_in_a_further_attempt(string $user, string $text, string $name, string $course) {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $courseid = $this->get_course_id($course);
        $assigninstance = $DB->get_record('assign', ['course' => $courseid, 'name' => $name], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('assign', $assigninstance->id, $courseid, false, MUST_EXIST);
        $userid = $DB->get_field('user', 'id', ['username' => $user], MUST_EXIST);

        // What add_attempt() makes, which is protected: a new attempt that has not been handed in.
        $by = ['assignment' => $assigninstance->id, 'userid' => $userid, 'groupid' => 0];
        $next = 1 + (int) $DB->get_field_sql(
            'SELECT MAX(attemptnumber)
               FROM {assign_submission}
              WHERE assignment = :assignment AND userid = :userid AND groupid = 0',
            $by
        );
        $DB->set_field('assign_submission', 'latest', 0, ['assignment' => $assigninstance->id, 'userid' => $userid]);
        $DB->insert_record('assign_submission', (object) ($by + [
            'timecreated' => time(), 'timemodified' => time(), 'timestarted' => time(),
            'status' => 'reopened', 'attemptnumber' => $next, 'latest' => 1,
        ]));

        testing_util::get_data_generator()->get_plugin_generator('mod_assign')->create_submission([
            'cmid' => $cm->id,
            'userid' => $userid,
            'onlinetext' => $text,
        ]);
    }

    /**
     * Limit how many attempts the synced copy of an assignment allows.
     *
     * @Given /^the synced "(?P<name>[^"]*)" in course "(?P<course>[^"]*)" allows (?P<allowed>\d+) attempts?$/
     * @param string $name
     * @param string $course
     * @param string $allowed
     */
    public function the_synced_assignment_allows_attempts(string $name, string $course, string $allowed) {
        global $DB;

        $cm = $this->synced_cm($name, $course);
        $DB->set_field('assign', 'maxattempts', (int) $allowed, ['id' => $cm->instance]);
    }

    /**
     * Check how a student's attempts stand in the synced copy of an assignment.
     *
     * @Then /^"([^"]*)" has (\d+) attempts? in the synced "([^"]*)" in course "([^"]*)", the last of them the latest$/
     * @param string $user
     * @param string $count
     * @param string $name
     * @param string $course
     */
    public function user_has_attempts_in_the_synced_assignment(string $user, string $count, string $name, string $course) {
        global $DB;

        $cm = $this->synced_cm($name, $course);
        $userid = $DB->get_field('user', 'id', ['username' => $user], MUST_EXIST);
        $by = ['assignment' => $cm->instance, 'userid' => $userid];
        $rows = $DB->get_records('assign_submission', $by, 'attemptnumber ASC');

        if (count($rows) !== (int) $count) {
            throw new \Exception($user . ' has ' . count($rows) . ' attempts, not ' . $count);
        }

        $latest = array_keys(array_filter($rows, static fn($row) => (int) $row->latest === 1));

        if ($latest !== [array_key_last($rows)]) {
            throw new \Exception('Exactly the last attempt should be the latest.');
        }
    }

    /**
     * Check the mark a student has for one attempt of the synced copy of an assignment.
     *
     * @Then /^"([^"]*)" has a mark of ([\d.]+) for attempt (\d+) in the synced "([^"]*)" in course "([^"]*)"$/
     * @param string $user
     * @param string $grade
     * @param string $attempt
     * @param string $name
     * @param string $course
     */
    public function user_has_a_mark_for_an_attempt(string $user, string $grade, string $attempt, string $name, string $course) {
        global $DB;

        $cm = $this->synced_cm($name, $course);
        $userid = $DB->get_field('user', 'id', ['username' => $user], MUST_EXIST);
        // Attempts are shown from 1; they are stored from 0.
        $row = $DB->get_record('assign_grades', [
            'assignment' => $cm->instance, 'userid' => $userid, 'attemptnumber' => (int) $attempt - 1,
        ]);

        if (!$row || abs((float) $row->grade - (float) $grade) > 0.00001) {
            throw new \Exception($user . ' has no mark of ' . $grade . ' for attempt ' . $attempt);
        }
    }

    /**
     * Turn a question into one of a type this site does not have installed.
     *
     * Every core question type is supported, so the only question a sync
     * leaves out is one of a third-party type the destination lacks. This
     * stands one in: it starts as whatever type the scenario created it as,
     * and is relabelled here.
     *
     * @Given /^the question "(?P<name>(?:[^"]|\\")*)" is of a question type this site does not have$/
     * @param string $name
     */
    public function the_question_is_of_an_uninstalled_type(string $name) {
        global $DB;

        $questionid = $DB->get_field('question', 'id', ['name' => $name], MUST_EXIST);
        $DB->set_field('question', 'qtype', 'notinstalled', ['id' => $questionid]);
        \question_bank::notify_question_edited($questionid);
    }

    /**
     * Type the token this site issued into the token field.
     *
     * @When /^I enter the Course Sync token$/
     */
    public function i_enter_the_course_sync_token() {
        if (self::$synctoken === null) {
            throw new Exception('No Course Sync token has been created. '
                . 'Use "Given this site is set up as a Course Sync source" first.');
        }

        $this->execute('behat_forms::i_set_the_field_to', ['Token', self::$synctoken]);
    }

    /**
     * Switch this site's Course Sync web service on or off, as a source that cannot be asked yet.
     *
     * @Given /^the Course Sync service is switched (?P<state>on|off)$/
     * @param string $state
     */
    public function the_course_sync_service_is_switched(string $state) {
        global $DB;

        $DB->set_field('external_services', 'enabled', $state === 'on' ? 1 : 0, ['shortname' => 'block_coursesync']);
    }

    /**
     * Type a setup code for this site into the setup wizard's code field.
     *
     * The code is built the way the source site's "Prepare this site as a source" page builds it, from the token
     * the self-source step issued, so what is pasted is a real, working code.
     *
     * @When /^I enter a Course Sync setup code for this site and course "(?P<course>(?:[^"]|\\")*)"$/
     * @param string $course the course reference the code carries (empty for none)
     */
    public function i_enter_a_course_sync_setup_code(string $course) {
        global $CFG;

        $this->execute('behat_forms::i_set_the_field_to', [
            'Setup code',
            \block_coursesync\local\pairing_code::encode($CFG->wwwroot, $this->synced_token(), $course),
        ]);
    }

    /**
     * Type a setup code whose token this site never issued.
     *
     * @When /^I enter a Course Sync setup code with a token the other site does not know$/
     */
    public function i_enter_a_course_sync_setup_code_with_a_wrong_token() {
        global $CFG;

        $this->execute('behat_forms::i_set_the_field_to', [
            'Setup code',
            \block_coursesync\local\pairing_code::encode($CFG->wwwroot, str_repeat('0', 32), ''),
        ]);
    }

    /**
     * The token the self-source step issued.
     *
     * @return string
     */
    private function synced_token(): string {
        if (self::$synctoken === null) {
            throw new Exception('No Course Sync token has been created. '
                . 'Use "Given this site is set up as a Course Sync source" first.');
        }

        return self::$synctoken;
    }

    /**
     * Open the question bank edit page for a Question bank activity this
     * plugin created in the given course.
     *
     * A synced copy always carries the source's own name, so a self-sync
     * scenario - source and destination on the same site - can have two
     * activities with the same name at once. Core's own "question bank"
     * page type resolves an activity by name alone
     * (behat_session_trait::get_cm_by_activity_name()), which is ambiguous
     * in exactly that situation. Scoping by idnumber as well as by course
     * finds only the one this plugin created here, never the source's own.
     *
     * @Given /^I am on the question bank page for the synced "(?P<name>(?:[^"]|\\")*)" in "(?P<shortname>(?:[^"]|\\")*)"$/
     * @param string $name the Question bank activity's name
     * @param string $shortname the destination course's shortname
     */
    public function i_am_on_the_synced_question_bank_page(string $name, string $shortname) {
        global $DB;

        $courseid = $this->get_course_id($shortname);

        $cmid = $DB->get_field_sql(
            "SELECT cm.id
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module
               JOIN {qbank} q ON q.id = cm.instance
              WHERE cm.course = ?
                AND m.name = 'qbank'
                AND cm.idnumber LIKE 'coursesync-%'
                AND q.name = ?",
            [$courseid, $name],
            MUST_EXIST
        );

        $this->execute('behat_general::i_visit', [new moodle_url('/question/edit.php', ['cmid' => $cmid])]);
    }

    /**
     * Add a random question slot to a quiz.
     *
     * Moodle 5.2 removed the "random" question type from the questions
     * generator, so a random slot is added through the quiz's own structure,
     * which takes the same arguments on 5.0 to 5.3.
     *
     * @Given /^quiz "([^"]*)" has a random question from category "([^"]*)" on page (\d+)$/
     * @param string $quiz the quiz name
     * @param string $category the question category to draw from
     * @param int $page the page to put the slot on
     * @return void
     */
    public function quiz_has_a_random_question_from_category(string $quiz, string $category, int $page): void {
        global $DB;

        $quizrecord = $DB->get_record('quiz', ['name' => $quiz], '*', MUST_EXIST);
        $categoryid = $DB->get_field('question_categories', 'id', ['name' => $category], MUST_EXIST);

        $filtercondition = [
            'filter' => [
                'category' => [
                    'jointype' => \qbank_managecategories\category_condition::JOINTYPE_DEFAULT,
                    'values' => [$categoryid],
                    'filteroptions' => ['includesubcategories' => false],
                ],
            ],
            'qpage' => 0,
            'qperpage' => 100,
        ];

        \mod_quiz\quiz_settings::create($quizrecord->id)->get_structure()
            ->add_random_questions($page, 1, $filtercondition);
    }
}
