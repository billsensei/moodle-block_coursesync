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

/**
 * Prepares this site to be the SOURCE of a Course Sync: the web service steps of docs/REMOTE_SETUP.md, 1 to 6.
 *
 * Switches on web services and the REST protocol, enables the Course Sync service, makes the two roles the guide
 * describes, makes or reuses a dedicated account, gives it those roles (the reader role only in the one course or
 * category chosen, never site-wide), authorises it on the service and makes its token.
 *
 * It does not touch anything that shares people's data: the three "let other sites read..." switches and the export
 * permissions stay as they are, and stay a separate, deliberate step (REMOTE_SETUP.md, steps 8 to 11).
 *
 * plan() changes nothing and says what apply() would do; apply() can be run again and only adds what is missing.
 * The admin page and the command line script both use this class.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class source_setup {
    /** @var string The short name of the service the plugin defines. */
    public const SERVICE = 'block_coursesync';

    /** @var string Short name of the role that may use REST, given at site level. */
    public const ROLE_REST = 'coursesyncrest';

    /** @var string Short name of the role that may read courses, given in one course or category only. */
    public const ROLE_READER = 'coursesyncreader';

    /** @var string The account made when nobody names another. */
    public const DEFAULT_USERNAME = 'coursesyncservice';

    /** @var string Already as wanted. */
    public const STATE_DONE = 'done';

    /** @var string Will be done. */
    public const STATE_TODO = 'todo';

    /** @var string Cannot be done; apply() refuses while any step is like this. */
    public const STATE_BLOCKED = 'blocked';

    /** @var string[] What the REST role holds, at site level. */
    private const REST_CAPS = ['webservice/rest:use'];

    /** @var string[] What the reader role holds; only ever given inside one course or category. */
    private const READER_CAPS = ['block/coursesync:sync', 'moodle/course:view'];

    /**
     * Check the choices. Nothing is looked at beyond what is needed to refuse a wrong one.
     *
     * @param array $options scope ('course' or 'category'), scopeid (int), username (string)
     * @return string|null a language string key explaining the refusal, or null when they are fine
     */
    public static function validate(array $options): ?string {
        global $DB, $CFG;

        $scope = (string) ($options['scope'] ?? '');
        $scopeid = (int) ($options['scopeid'] ?? 0);

        if ($scope === 'course') {
            if ($scopeid === (int) SITEID || !$DB->record_exists('course', ['id' => $scopeid])) {
                return 'errorpreparescope';
            }
        } else if ($scope === 'category') {
            if (!$DB->record_exists('course_categories', ['id' => $scopeid])) {
                return 'errorpreparescope';
            }
        } else {
            return 'errorpreparescope';
        }

        $username = self::username($options);

        if ($username === '' || $username !== clean_param($username, PARAM_USERNAME)) {
            return 'errorprepareusername';
        }

        $user = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]);

        if ($user) {
            if ($user->deleted || $user->suspended || $user->auth === 'nologin' || isguestuser($user)) {
                return 'errorprepareaccount';
            }

            // An administrator's token reads every course whatever roles are given, so the choice of one course
            // above would mean nothing.
            if (is_siteadmin($user)) {
                return 'errorprepareadmin';
            }
        }

        return null;
    }

    /**
     * What apply() would do. Changes nothing.
     *
     * @param array $options as for validate(), which must have passed
     * @return array[] one per step, in order: ['key' => string, 'state' => STATE_*, 'a' => \stdClass for the string]
     */
    public static function plan(array $options): array {
        global $DB, $CFG;

        $a = self::strings($options);
        $steps = [];
        $step = static function (string $key, bool $done, bool $blocked = false) use (&$steps, $a): void {
            $steps[] = [
                'key' => $key,
                'state' => $blocked ? self::STATE_BLOCKED : ($done ? self::STATE_DONE : self::STATE_TODO),
                'a' => $a,
            ];
        };

        $step('webservices', !empty($CFG->enablewebservices));
        $step('rest', in_array('rest', explode(',', (string) get_config('core', 'webserviceprotocols')), true));

        $service = $DB->get_record('external_services', ['shortname' => self::SERVICE]);
        // A missing service means the plugin has not finished installing or upgrading on this site.
        $step('service', $service && $service->enabled, !$service);

        $restrole = $DB->get_record('role', ['shortname' => self::ROLE_REST]);
        $step('rolerest', $restrole && self::role_ready($restrole->id, self::REST_CAPS, [CONTEXT_SYSTEM]));

        $readerrole = $DB->get_record('role', ['shortname' => self::ROLE_READER]);
        $step('rolereader', $readerrole
            && self::role_ready($readerrole->id, self::READER_CAPS, [CONTEXT_COURSECAT, CONTEXT_COURSE]));

        $user = $DB->get_record('user', [
            'username' => self::username($options),
            'mnethostid' => $CFG->mnet_localhost_id,
            'deleted' => 0,
        ]);
        $step('account', (bool) $user);

        // One sync account for each other site. An account that already reaches somewhere else would carry that
        // into this token, and a second run for another course would widen the first one's token.
        $elsewhere = $user
            ? self::reach_outside_scope($user->id, self::scope_context($options), $restrole ? (int) $restrole->id : 0)
            : [];
        $a->where = implode(', ', $elsewhere);
        $step('accountscope', true, (bool) $elsewhere);

        $step('restassign', $user && $restrole
            && user_has_role_assignment($user->id, $restrole->id, \context_system::instance()->id));
        $step('readerassign', $user && $readerrole
            && user_has_role_assignment($user->id, $readerrole->id, self::scope_context($options)->id));
        $step('authorised', $user && $service
            && $DB->record_exists('external_services_users', ['externalserviceid' => $service->id, 'userid' => $user->id]));
        $step('token', $user && $service && self::existing_token($service->id, $user->id) !== null);

        return $steps;
    }

    /**
     * Do it. Safe to run again.
     *
     * @param array $options as for validate()
     * @return \stdClass url, username, token, course (the reference put in the code, empty for a category), code
     *                   and problems (language string keys, empty when the account was seen to hold what it needs)
     * @throws \moodle_exception when the choices are wrong or a step cannot be done
     */
    public static function apply(array $options): \stdClass {
        global $DB, $CFG, $SESSION;

        require_once($CFG->dirroot . '/user/lib.php');

        $error = self::validate($options);

        if ($error !== null) {
            throw new \moodle_exception($error, 'block_coursesync');
        }

        foreach (self::plan($options) as $step) {
            if ($step['state'] === self::STATE_BLOCKED) {
                throw new \moodle_exception(
                    'errorpreparesteps',
                    'block_coursesync',
                    '',
                    get_string('prepare_' . $step['key'] . '_blocked', 'block_coursesync', $step['a'])
                );
            }
        }

        $systemcontext = \context_system::instance();
        $scopecontext = self::scope_context($options);

        $transaction = $DB->start_delegated_transaction();

        try {
            set_config('enablewebservices', 1);
            \core\plugininfo\webservice::enable_plugin('rest', 1);

            $service = $DB->get_record('external_services', ['shortname' => self::SERVICE], '*', MUST_EXIST);

            if (!$service->enabled) {
                $DB->update_record('external_services', (object) ['id' => $service->id, 'enabled' => 1, 'timemodified' => time()]);
                $service = $DB->get_record('external_services', ['id' => $service->id], '*', MUST_EXIST);
            }

            $restroleid = self::ensure_role(
                self::ROLE_REST,
                get_string('prepare_rolename_rest', 'block_coursesync'),
                get_string('prepare_roledesc_rest', 'block_coursesync'),
                self::REST_CAPS,
                [CONTEXT_SYSTEM]
            );
            $readerroleid = self::ensure_role(
                self::ROLE_READER,
                get_string('prepare_rolename_reader', 'block_coursesync'),
                get_string('prepare_roledesc_reader', 'block_coursesync'),
                self::READER_CAPS,
                [CONTEXT_COURSECAT, CONTEXT_COURSE]
            );

            $username = self::username($options);
            $user = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0]);

            if (!$user) {
                $userid = self::create_account($username);
                $user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
            }

            if (!user_has_role_assignment($user->id, $restroleid, $systemcontext->id)) {
                role_assign($restroleid, $user->id, $systemcontext->id);
            }

            if (!user_has_role_assignment($user->id, $readerroleid, $scopecontext->id)) {
                role_assign($readerroleid, $user->id, $scopecontext->id);
            }

            if (!$DB->record_exists('external_services_users', ['externalserviceid' => $service->id, 'userid' => $user->id])) {
                $DB->insert_record('external_services_users', (object) [
                    'externalserviceid' => $service->id,
                    'userid' => $user->id,
                    'timecreated' => time(),
                ]);
            }

            $token = self::existing_token($service->id, $user->id);

            if ($token === null) {
                $token = \core_external\util::generate_token(
                    EXTERNAL_TOKEN_PERMANENT,
                    $service,
                    $user->id,
                    $systemcontext,
                    0,
                    '',
                    get_string('prepare_tokenname', 'block_coursesync')
                );
            }
        } catch (\Throwable $e) {
            // Nothing is half done: the roles, the account and the settings go back as they were.
            $transaction->rollback($e);
        }

        $transaction->allow_commit();

        // Moodle notes a new token's id in the session so its own token page can announce it once. The token is not
        // meant to be left anywhere but on the page that shows it, so that note is cleared.
        unset($SESSION->webservicenewlycreatedtoken);

        // Look at what was just built: an override somewhere above (a "Prohibit") could still stop the account.
        $problems = [];

        if (!has_capability('webservice/rest:use', $systemcontext, $user)) {
            $problems[] = 'errorpreparecheckrest';
        }

        foreach (self::READER_CAPS as $capability) {
            if (!has_capability($capability, $scopecontext, $user)) {
                $problems[] = 'errorpreparecheckreader';
                break;
            }
        }

        $course = $options['scope'] === 'course' ? self::course_reference((int) $options['scopeid']) : '';

        return (object) [
            'url' => $CFG->wwwroot,
            'username' => $username,
            'token' => $token,
            'course' => $course,
            'code' => pairing_code::encode($CFG->wwwroot, $token, $course),
            'problems' => $problems,
        ];
    }

    /**
     * The context the reader role is given in: the chosen course or category, never the site.
     *
     * @param array $options
     * @return \context_course|\context_coursecat
     */
    public static function scope_context(array $options): \context {
        return $options['scope'] === 'course'
            ? \context_course::instance((int) $options['scopeid'])
            : \context_coursecat::instance((int) $options['scopeid']);
    }

    /**
     * The username to use.
     *
     * @param array $options
     * @return string
     */
    private static function username(array $options): string {
        $username = \core_text::strtolower(trim((string) ($options['username'] ?? '')));

        return $username === '' ? self::DEFAULT_USERNAME : $username;
    }

    /**
     * What the destination should be told to look for: the short name, or the id when there is no short name.
     *
     * @param int $courseid
     * @return string
     */
    private static function course_reference(int $courseid): string {
        global $DB;

        $shortname = (string) $DB->get_field('course', 'shortname', ['id' => $courseid], MUST_EXIST);

        return trim($shortname) !== '' ? $shortname : (string) $courseid;
    }

    /**
     * Values for the step strings.
     *
     * @param array $options
     * @return \stdClass
     */
    private static function strings(array $options): \stdClass {
        global $DB;

        $scope = (string) ($options['scope'] ?? '');
        $scopeid = (int) ($options['scopeid'] ?? 0);

        if ($scope === 'course') {
            $name = (string) $DB->get_field('course', 'fullname', ['id' => $scopeid]);
        } else {
            $name = (string) $DB->get_field('course_categories', 'name', ['id' => $scopeid]);
        }

        return (object) [
            'username' => s(self::username($options)),
            'scope' => get_string('prepare_scope_' . $scope, 'block_coursesync'),
            'scopename' => format_string($name, true, ['context' => \context_system::instance()]),
            'where' => '',
        ];
    }

    /**
     * Where an account already reaches, outside the chosen course or category.
     *
     * Every role it holds other than the REST role at site level and anything inside the chosen place, and every course
     * it is enrolled in outside that place. Empty for an account made for this, and for a re-run for the same place.
     *
     * @param int $userid
     * @param \context $scope the chosen course or category
     * @param int $restroleid the REST role, which is meant to be held site-wide
     * @return string[] short descriptions, at most six, for the message
     */
    private static function reach_outside_scope(int $userid, \context $scope, int $restroleid): array {
        global $DB;

        $inside = static fn(string $path): bool => $path === $scope->path || str_starts_with($path, $scope->path . '/');
        $systemid = \context_system::instance()->id;
        $found = [];

        $assignments = $DB->get_records_sql(
            "SELECT ra.id, ra.roleid, ctx.id AS contextid, ctx.contextlevel, ctx.instanceid, ctx.path
               FROM {role_assignments} ra
               JOIN {context} ctx ON ctx.id = ra.contextid
              WHERE ra.userid = :userid",
            ['userid' => $userid]
        );

        foreach ($assignments as $assignment) {
            if ((int) $assignment->roleid === $restroleid && (int) $assignment->contextid === $systemid) {
                continue;
            }

            if ($inside($assignment->path)) {
                continue;
            }

            $found[] = self::describe_place((int) $assignment->contextlevel, (int) $assignment->instanceid);
        }

        $enrolments = $DB->get_records_sql(
            "SELECT DISTINCT c.id, ctx.path
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
               JOIN {course} c ON c.id = e.courseid
               JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :level
              WHERE ue.userid = :userid",
            ['userid' => $userid, 'level' => CONTEXT_COURSE]
        );

        foreach ($enrolments as $enrolment) {
            if (!$inside($enrolment->path)) {
                $found[] = self::describe_place(CONTEXT_COURSE, (int) $enrolment->id);
            }
        }

        $found = array_values(array_unique($found));

        return count($found) > 6 ? array_merge(array_slice($found, 0, 6), ['...']) : $found;
    }

    /**
     * A place a role is held in, for a message.
     *
     * @param int $level a context level
     * @param int $instanceid
     * @return string
     */
    private static function describe_place(int $level, int $instanceid): string {
        global $DB;

        $systemcontext = \context_system::instance();

        if ($level === CONTEXT_COURSE) {
            $name = $DB->get_field('course', 'shortname', ['id' => $instanceid]);

            return format_string($name === false ? '?' : $name, true, ['context' => $systemcontext]);
        }

        if ($level === CONTEXT_COURSECAT) {
            $name = $DB->get_field('course_categories', 'name', ['id' => $instanceid]);

            return format_string($name === false ? '?' : $name, true, ['context' => $systemcontext]);
        }

        return $level === CONTEXT_SYSTEM ? get_string('prepare_wholesite', 'block_coursesync') : '?';
    }

    /**
     * Whether a role already holds what it should, in the places it should be assignable.
     *
     * @param int $roleid
     * @param string[] $capabilities
     * @param int[] $levels context levels
     * @return bool
     */
    private static function role_ready(int $roleid, array $capabilities, array $levels): bool {
        global $DB;

        $systemid = \context_system::instance()->id;

        foreach ($capabilities as $capability) {
            if (
                !$DB->record_exists('role_capabilities', [
                    'roleid' => $roleid, 'capability' => $capability, 'contextid' => $systemid, 'permission' => CAP_ALLOW,
                ])
            ) {
                return false;
            }
        }

        return !array_diff($levels, get_role_contextlevels($roleid));
    }

    /**
     * Make a role, or bring an existing one (by short name) up to what is needed.
     *
     * Only ever adds: an existing role keeps its other permissions and context levels.
     *
     * @param string $shortname
     * @param string $name
     * @param string $description
     * @param string[] $capabilities allowed in the role's definition
     * @param int[] $levels context levels it must be assignable at
     * @return int the role id
     */
    private static function ensure_role(
        string $shortname,
        string $name,
        string $description,
        array $capabilities,
        array $levels
    ): int {
        global $DB;

        $role = $DB->get_record('role', ['shortname' => $shortname]);

        if ($role) {
            $roleid = (int) $role->id;
        } else {
            // Role names are unique too; do not fail because someone already has a role with this one.
            if ($DB->record_exists('role', ['name' => $name])) {
                $name .= ' (Course Sync)';
            }

            $roleid = create_role($name, $shortname, $description);
        }

        $systemid = \context_system::instance()->id;

        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, $systemid, true);
        }

        $have = array_map('intval', get_role_contextlevels($roleid));
        $want = array_values(array_unique(array_merge($have, $levels)));

        if (array_diff($want, $have)) {
            set_role_contextlevels($roleid, $want);
        }

        return $roleid;
    }

    /**
     * Make the dedicated account.
     *
     * Ordinary ("manual") authentication, because a web service refuses accounts that cannot log in at all. The
     * password is random and never shown or kept; the e-mail address is the site's no-reply address, so a password
     * reset goes nowhere. The account is no use to a person: it holds no role in any course, only the two above.
     *
     * @param string $username
     * @return int the new user's id
     */
    private static function create_account(string $username): int {
        global $CFG;

        $user = (object) [
            'username' => $username,
            'auth' => 'manual',
            'confirmed' => 1,
            'policyagreed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
            'firstname' => get_string('prepare_accountfirstname', 'block_coursesync'),
            'lastname' => get_string('prepare_accountlastname', 'block_coursesync'),
            'email' => self::account_email(),
            'password' => generate_password(40),
            'lang' => $CFG->lang,
            'description' => get_string('prepare_accountdescription', 'block_coursesync'),
        ];

        // Moodle 5.3 moved user_create_user() to \core\user::create_user() and removed the old name.
        if (method_exists(\core\user::class, 'create_user')) {
            return (int) \core\user::create_user($user, true, true);
        }

        return (int) user_create_user($user, true, true);
    }

    /**
     * The e-mail address for the account: the site's no-reply address, or - on a site that never set one - a reserved
     * address that cannot receive anything. Either way a password reset goes nowhere.
     *
     * @return string
     */
    private static function account_email(): string {
        global $CFG;

        $address = trim((string) ($CFG->noreplyaddress ?? ''));

        return validate_email($address) ? $address : 'noreply@example.invalid';
    }

    /**
     * The account's token for the service, if it has a permanent one that has not expired.
     *
     * @param int $serviceid
     * @param int $userid
     * @return string|null
     */
    private static function existing_token(int $serviceid, int $userid): ?string {
        global $DB;

        $tokens = $DB->get_records_select(
            'external_tokens',
            'externalserviceid = :service AND userid = :user AND tokentype = :type AND (validuntil = 0 OR validuntil > :now)',
            ['service' => $serviceid, 'user' => $userid, 'type' => EXTERNAL_TOKEN_PERMANENT, 'now' => time()],
            'timecreated DESC',
            'id, token',
            0,
            1
        );

        return $tokens ? reset($tokens)->token : null;
    }
}
