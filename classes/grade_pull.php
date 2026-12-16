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

use core\http_client;

/**
 * Pulls students' gradebook grades from the source course into this one.
 *
 * For activities this plugin copied here - the coursesync-<remote cmid>
 * idnumber is what pairs a copy with its original - and for the source
 * course's manual grade items, which belong to no activity: the
 * coursesync-manual-<remote grade item id> idnumber pairs those, and a manual
 * grade item that is not here yet is created when its first grade is
 * written. A student is the account
 * here with the same username, and only if they are an active student in this
 * course: no account is ever created or enrolled.
 *
 * What happens to each grade:
 * - nothing here yet: the pulled grade is written;
 * - the same as the pulled grade already: nothing;
 * - written by an earlier pull and untouched since: replaced;
 * - anything else: kept, and reported as a conflict for the teacher.
 *
 * A pulled grade is written as a gradebook override. The activity here has
 * no attempts or submissions for these students, so the next time it pushed
 * its own grades - a quiz regrade, for one - a plain grade would be wiped.
 * An overridden grade is left alone.
 *
 * Grades removed on the source are not removed here, just as activities
 * deleted there are not deleted here.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grade_pull {
    /** @var string Recorded as the source of every grade this writes, in the grade history. */
    public const SOURCE = 'block_coursesync';

    /** @var string Starts the idnumber of a manual grade item created here from one on the source. */
    public const MANUAL_IDNUMBER_PREFIX = 'coursesync-manual-';

    /** @var int The oldest block_coursesync build on a source that sends manual grade items (v1.24.0-beta). */
    public const MANUAL_MIN_VERSION = 2026101501;

    /** @var float The largest grade bound the gradebook's numeric(10,5) columns hold. */
    public const MAX_BOUND = 99999.99999;

    /** @var int Longest grade item name the gradebook holds. */
    public const MAX_ITEMNAME = 255;

    /**
     * What a pull would do, without writing anything.
     *
     * @param int $blockinstanceid
     * @param int $courseid the destination course
     * @param http_client|null $client injected only by tests
     * @return grade_pull_result
     */
    public static function preview(int $blockinstanceid, int $courseid, ?http_client $client = null): grade_pull_result {
        $result = self::pull($blockinstanceid, $courseid, false, $client);
        $result->preview = true;

        return $result;
    }

    /**
     * Pull the grades.
     *
     * Holds the same per-block lock as a sync of activities, so grades are
     * never being written into an activity that a sync is replacing, and is
     * written to the same history.
     *
     * @param int $blockinstanceid
     * @param int $courseid the destination course
     * @param http_client|null $client injected only by tests
     * @param bool[]|null $chosen keys (see grade_pull_result::key()) of the grades
     *      and attempts to write, or null for all of them; it only narrows
     * @return grade_pull_result
     */
    public static function run(
        int $blockinstanceid,
        int $courseid,
        ?http_client $client = null,
        ?array $chosen = null
    ): grade_pull_result {
        global $USER;

        $timestarted = time();
        $lock = \core\lock\lock_config::get_lock_factory('block_coursesync')
            ->get_lock('run-' . $blockinstanceid, 0, syncer::LOCK_LIFETIME);

        if (!$lock) {
            $result = grade_pull_result::failure('errorsyncinprogress');
        } else {
            try {
                $result = self::pull($blockinstanceid, $courseid, true, $client, $chosen);
            } finally {
                $lock->release();
            }
        }

        // Written down whatever happened, as a sync is - but not when pulling
        // was never allowed to begin: that is not a pull that happened.
        if (!in_array($result->errorkey, ['errornogradepullpermission', 'errorgradepulloff'], true)) {
            $result->runid = history::record_grade_pull($blockinstanceid, $courseid, (int) $USER->id, $timestarted, $result);
        }

        return $result;
    }

    /**
     * Why the current user may not pull grades into a course, if they may not.
     *
     * Checked by the engine itself, not only by the pages that call it, so
     * nothing reaching it by another route can skip it. A preview counts:
     * it shows other people's grades from the other site.
     *
     * @param int $courseid
     * @return string|null language string identifier, or null if allowed
     */
    public static function check_allowed(int $courseid): ?string {
        if (!get_config('block_coursesync', 'allowgradepull')) {
            return 'errorgradepulloff';
        }

        $context = \context_course::instance($courseid);

        // The grades are written as overrides in the gradebook, so the person
        // pulling them must be someone allowed to do that by hand.
        if (!has_all_capabilities(['block/coursesync:pullgrades', 'moodle/grade:edit'], $context)) {
            return 'errornogradepullpermission';
        }

        return null;
    }

    /**
     * The copies in a course that this plugin made, by the source's id for them.
     *
     * @param int $courseid
     * @return \cm_info[] remote cmid => the copy here
     */
    public static function local_copies(int $courseid): array {
        $copies = [];

        foreach (get_fast_modinfo($courseid)->get_cms() as $cm) {
            if ($cm->deletioninprogress) {
                continue;
            }

            if (preg_match('/^coursesync-(\d+)$/', (string) $cm->idnumber, $matches)) {
                $copies[(int) $matches[1]] = $cm;
            }
        }

        return $copies;
    }

    /**
     * Forget what earlier pulls wrote for a block that is being deleted.
     *
     * The grades themselves stay: they are the students' grades now.
     *
     * @param int $blockinstanceid
     * @return void
     */
    public static function delete_for_block_instance(int $blockinstanceid): void {
        global $DB;

        $DB->delete_records('block_coursesync_grade', ['blockinstanceid' => $blockinstanceid]);
    }

    /**
     * Work through every grade, writing if asked to.
     *
     * @param int $blockinstanceid
     * @param int $courseid
     * @param bool $write false for a preview
     * @param http_client|null $client
     * @param bool[]|null $chosen see run()
     * @return grade_pull_result
     */
    protected static function pull(
        int $blockinstanceid,
        int $courseid,
        bool $write,
        ?http_client $client,
        ?array $chosen = null
    ): grade_pull_result {
        global $CFG;

        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/grade/lib.php');

        $notallowed = self::check_allowed($courseid);

        if ($notallowed !== null) {
            return grade_pull_result::failure($notallowed);
        }

        $record = connection::get($blockinstanceid);

        if (!connection::is_mapped($record)) {
            return grade_pull_result::failure('errornotmapped');
        }

        $token = connection::get_token($blockinstanceid);

        if ($token === null) {
            return grade_pull_result::failure('errortokenunreadable');
        }

        $result = new grade_pull_result();
        $result->chosen = $chosen;
        $copies = self::local_copies($courseid);

        // Who this pull is for, before the source is asked anything: it is
        // told these students and sends only theirs. With nobody, there is
        // nothing to ask for - and an empty list would mean "everyone".
        [$students, $outofreach] = self::reach($courseid);

        if (!$students) {
            return $result;
        }

        // Quizzes first: where the source's attempts can come into a quiz
        // here, they do, and that quiz then works out its own grade - so it
        // is left out of the overrides below (see pull_item()).
        $failed = self::bring_attempts($result, $copies, $blockinstanceid, $courseid, $record, $token, $write, $client, $chosen);

        if ($failed !== null) {
            return $failed;
        }

        $found = remote_client::get_grades(
            $record->remoteurl,
            $token,
            (int) $record->remotecourseid,
            array_merge([external\get_grades::MANUAL], array_keys($copies)),
            $client,
            array_map('strval', array_keys($students))
        );

        if (!$found->success) {
            return grade_pull_result::failure($found->errorkey);
        }

        $knownhere = self::usernames_known_here(self::usernames_in($found->items), $students);
        $remote = [];

        $manual = [];

        foreach ($found->items as $item) {
            if ($item->cmid === external\get_grades::MANUAL) {
                $manual[] = $item;
            } else {
                $remote[$item->cmid][$item->itemnumber] = $item;
            }
        }

        if (!$manual) {
            self::note_source_too_old_for_manual_items($result, $record, $token, $client);
        }

        $done = 0;

        foreach ($copies as $remotecmid => $cm) {
            \block_coursesync\local\progress::report($done++, count($copies), (string) $cm->name);
            $localitems = self::local_grade_items($courseid, $cm);

            foreach ($remote[$remotecmid] ?? [] as $itemnumber => $remoteitem) {
                self::pull_item(
                    $result,
                    $write,
                    $blockinstanceid,
                    $courseid,
                    $remotecmid,
                    $cm,
                    $remoteitem,
                    $localitems[$itemnumber] ?? null,
                    $students,
                    $knownhere,
                    $outofreach,
                    $result->attemptquizzes[(int) $cm->id] ?? null
                );
            }

            self::skip_items_not_on_source($result, $cm, $localitems, $remote[$remotecmid] ?? []);
        }

        self::pull_manual_items($result, $write, $blockinstanceid, $courseid, $manual, $students, $knownhere, $outofreach);

        return $result;
    }

    /**
     * Say so when no manual items came because the source cannot send them.
     *
     * A source from before v1.24.0 ignores the request for manual items and
     * answers with activity grades only, which looks exactly like a course with
     * none. Its ping reports the version, so it is asked - but only when no
     * manual item came, and a ping that fails says nothing: the pull itself
     * has already worked.
     *
     * @param grade_pull_result $result updated in place
     * @param \stdClass $record the block's connection
     * @param string $token the source's web service token
     * @param http_client|null $client
     * @return void
     */
    protected static function note_source_too_old_for_manual_items(
        grade_pull_result $result,
        \stdClass $record,
        string $token,
        ?http_client $client
    ): void {
        $ping = remote_client::ping($record->remoteurl, $token, $client);

        if ($ping->success && $ping->pluginversion < self::MANUAL_MIN_VERSION) {
            $result->notes[] = 'manualunavailable';
        }
    }

    /**
     * Every manual grade item the source sent.
     *
     * @param grade_pull_result $result
     * @param bool $write
     * @param int $blockinstanceid
     * @param int $courseid
     * @param \stdClass[] $manual the source's manual grade items, from grades_result
     * @param \stdClass[] $students gradable users here, by username
     * @param bool[] $knownhere username => true for accounts that exist here
     * @param bool[] $outofreach username => true for students out of the pulling person's groups
     * @return void
     */
    protected static function pull_manual_items(
        grade_pull_result $result,
        bool $write,
        int $blockinstanceid,
        int $courseid,
        array $manual,
        array $students,
        array $knownhere,
        array $outofreach
    ): void {
        foreach ($manual as $remoteitem) {
            // Nothing to pair it by, which only a source that predates manual items could send.
            if ($remoteitem->itemid <= 0 || !$remoteitem->grades) {
                continue;
            }

            // The range goes into a new grade item's columns and into every
            // conversion, so a source cannot send one that does not fit.
            if (!self::range_fits($remoteitem)) {
                $result->add(self::entry(null, 0, null, grade_pull_result::SKIPPED, 'gradeskiprange', $remoteitem));
                continue;
            }

            $gradeitem = self::local_manual_item($courseid, $remoteitem);

            if ($gradeitem === null) {
                $entry = self::entry(null, 0, null, grade_pull_result::SKIPPED, 'gradeskipscale', $remoteitem);
                $result->add($entry);
                continue;
            }

            self::pull_item(
                $result,
                $write,
                $blockinstanceid,
                $courseid,
                0,
                null,
                $remoteitem,
                $gradeitem,
                $students,
                $knownhere,
                $outofreach
            );
        }
    }

    /**
     * Can the source's grade range be held here?
     *
     * The gradebook keeps grades in numeric(10,5) columns. A range that is
     * not finite, does not fit, or has its top below its bottom would make
     * the insert throw halfway through a pull. Only points items have one.
     *
     * @param \stdClass $remoteitem from grades_result
     * @return bool
     */
    protected static function range_fits(\stdClass $remoteitem): bool {
        if ($remoteitem->gradetype !== GRADE_TYPE_VALUE) {
            return true;
        }

        foreach ([$remoteitem->grademin, $remoteitem->grademax] as $bound) {
            if (!is_finite($bound) || abs($bound) > self::MAX_BOUND) {
                return false;
            }
        }

        return $remoteitem->grademax > $remoteitem->grademin;
    }

    /**
     * The manual grade item here that stands for one on the source.
     *
     * Found by its idnumber, so it still pairs after someone here renames it.
     * One that is not here yet comes back unsaved (no id), shaped like the
     * source's, and is only saved when a grade is about to be written to it,
     * so a preview creates nothing.
     *
     * @param int $courseid
     * @param \stdClass $remoteitem from grades_result
     * @return \grade_item|null null if the source's scale does not exist here
     */
    protected static function local_manual_item(int $courseid, \stdClass $remoteitem): ?\grade_item {
        $idnumber = self::MANUAL_IDNUMBER_PREFIX . $remoteitem->itemid;
        $found = \grade_item::fetch(['courseid' => $courseid, 'idnumber' => $idnumber, 'itemtype' => 'manual']);

        if ($found) {
            return $found;
        }

        $scaleid = null;

        if ($remoteitem->gradetype === GRADE_TYPE_SCALE) {
            $scaleid = self::find_scale($courseid, $remoteitem->scale);

            if ($scaleid === null) {
                return null;
            }
        }

        $isvalue = $remoteitem->gradetype === GRADE_TYPE_VALUE;
        $name = $remoteitem->itemname !== '' ? $remoteitem->itemname : $idnumber;

        return new \grade_item([
            'courseid' => $courseid,
            'itemtype' => 'manual',
            'itemname' => \core_text::substr($name, 0, self::MAX_ITEMNAME),
            'idnumber' => $idnumber,
            'gradetype' => $remoteitem->gradetype,
            'grademin' => $isvalue ? $remoteitem->grademin : 0,
            'grademax' => $isvalue ? $remoteitem->grademax : 100,
            'scaleid' => $scaleid,
            'hidden' => $remoteitem->hidden,
        ], false);
    }

    /**
     * A scale here, standard or in this course, with exactly these items.
     *
     * @param int $courseid
     * @param string[] $items the source scale's items
     * @return int|null the scale's id
     */
    protected static function find_scale(int $courseid, array $items): ?int {
        global $DB;

        $scales = $DB->get_records_select('scale', 'courseid = 0 OR courseid = :courseid', ['courseid' => $courseid], 'id');

        foreach ($scales as $scale) {
            if (grades_result::scale_items((string) $scale->scale) === $items) {
                return (int) $scale->id;
            }
        }

        return null;
    }

    /**
     * Bring the source's quiz attempts into the quizzes here, before any grades.
     *
     * Where the attempts can come into a quiz, they do, and that quiz then works
     * out its own grade. A source that predates attempts is noted, and grades
     * still come as overrides.
     *
     * @param grade_pull_result $result updated in place
     * @param \cm_info[] $copies the synced activities here, by course module id on the source
     * @param int $blockinstanceid
     * @param int $courseid
     * @param \stdClass $record the block's connection
     * @param string $token the source's web service token
     * @param bool $write false for a preview
     * @param http_client|null $client
     * @param bool[]|null $chosen see run()
     * @return grade_pull_result|null the failure to return, or null to carry on
     */
    protected static function bring_attempts(
        grade_pull_result $result,
        array $copies,
        int $blockinstanceid,
        int $courseid,
        \stdClass $record,
        string $token,
        bool $write,
        ?http_client $client,
        ?array $chosen = null
    ): ?grade_pull_result {
        $quizzes = array_filter($copies, static fn(\cm_info $cm) => $cm->modname === 'quiz');

        if (!$quizzes) {
            return null;
        }

        $attempts = attempt_pull::work($blockinstanceid, $courseid, $record, $token, $write, $client, $chosen);

        if ($attempts->success) {
            $result->entries = $attempts->entries;
            $result->attemptquizzes = $attempts->attemptquizzes;
        } else if ($attempts->errorkey === 'errorattemptsourceoutdated') {
            // The source predates attempts: grades still come, as
            // overrides, as they always have.
            $result->notes[] = 'attemptsunavailable';
        } else {
            return grade_pull_result::failure($attempts->errorkey);
        }

        return null;
    }

    /**
     * Note the grade items that are graded here but that the source said nothing
     * about: most often the original was deleted there.
     *
     * @param grade_pull_result $result
     * @param \cm_info $cm the copy here
     * @param \grade_item[] $localitems the copy's grade items here, by item number
     * @param \stdClass[] $remoteitems the source's grade items for it, by item number
     * @return void
     */
    protected static function skip_items_not_on_source(
        grade_pull_result $result,
        \cm_info $cm,
        array $localitems,
        array $remoteitems
    ): void {
        foreach ($localitems as $itemnumber => $gradeitem) {
            if (!isset($remoteitems[$itemnumber])) {
                $result->add(self::entry($cm, $itemnumber, $gradeitem, grade_pull_result::SKIPPED, 'gradeskipnotonsource'));
            }
        }
    }

    /**
     * Every username the source sent a grade for.
     *
     * @param \stdClass[] $items the source's grade items, from grades_result
     * @return string[]
     */
    protected static function usernames_in(array $items): array {
        $usernames = [];

        foreach ($items as $item) {
            foreach ($item->grades as $grade) {
                $usernames[] = $grade->username;
            }
        }

        return $usernames;
    }

    /**
     * The grade items of one synced activity that can hold a grade, by item number.
     *
     * @param int $courseid
     * @param \cm_info $cm the copy here
     * @return \grade_item[]
     */
    protected static function local_grade_items(int $courseid, \cm_info $cm): array {
        $localitems = [];
        $gradeitems = \grade_item::fetch_all([
            'courseid' => $courseid,
            'itemtype' => 'mod',
            'itemmodule' => $cm->modname,
            'iteminstance' => $cm->instance,
        ]) ?: [];

        foreach ($gradeitems as $gradeitem) {
            if ((int) $gradeitem->gradetype !== GRADE_TYPE_NONE) {
                $localitems[(int) $gradeitem->itemnumber] = $gradeitem;
            }
        }

        ksort($localitems);

        return $localitems;
    }

    /**
     * Every grade in one of the source's grade items.
     *
     * @param grade_pull_result $result
     * @param bool $write
     * @param int $blockinstanceid
     * @param int $courseid
     * @param int $remotecmid 0 for a manual grade item
     * @param \cm_info|null $cm the copy here; null for a manual grade item
     * @param \stdClass $remoteitem from grades_result
     * @param \grade_item|null $gradeitem the matching grade item here; a manual
     *      one not created yet has no id
     * @param \stdClass[] $students gradable users here, by username
     * @param bool[] $knownhere username => true for accounts that exist here
     * @param bool[] $outofreach username => true for students here outside
     *      the pulling person's groups, left out without a word
     * @param bool[]|null $byattempts for a quiz whose attempts come across:
     *      username => true for everyone with attempts on the source
     * @return void
     */
    protected static function pull_item(
        grade_pull_result $result,
        bool $write,
        int $blockinstanceid,
        int $courseid,
        int $remotecmid,
        ?\cm_info $cm,
        \stdClass $remoteitem,
        ?\grade_item $gradeitem,
        array $students,
        array $knownhere,
        array $outofreach,
        ?array $byattempts = null
    ): void {
        if (!$remoteitem->grades) {
            return;
        }

        $problem = self::item_problem($remoteitem, $gradeitem);

        if ($problem !== null) {
            $result->add(self::entry($cm, $remoteitem->itemnumber, $gradeitem, grade_pull_result::SKIPPED, $problem, $remoteitem));

            return;
        }

        [$localgrades, $ours] = self::existing_grades($gradeitem, $remoteitem, $students);

        foreach ($remoteitem->grades as $remotegrade) {
            $entry = self::entry($cm, $remoteitem->itemnumber, $gradeitem, grade_pull_result::SKIPPED, null, $remoteitem);
            $entry->username = $remotegrade->username;
            $user = $students[$remotegrade->username] ?? null;

            // Outside this person's groups: not theirs to see or grade, and
            // not even to hear of - a "skipped" line would still say that
            // this student has a grade over there.
            if (isset($outofreach[$remotegrade->username])) {
                continue;
            }

            // The student's attempts come into this quiz, and it works out
            // their grade from them. An override would hide that, so none
            // is written - and one an earlier pull wrote, still as it was, is
            // taken away. A grade someone here set is left alone, as ever.
            // (The attempt entries already say what happened to anyone who
            // cannot be matched.)
            if ($byattempts !== null && isset($byattempts[$remotegrade->username])) {
                self::release_pulled_override($result, $entry, $write, $gradeitem, $user, $localgrades, $ours);

                continue;
            }

            if (!$user) {
                $entry->reason = isset($knownhere[$remotegrade->username]) ? 'gradeskipnotenrolled' : 'gradeskipnouser';
                $result->add($entry);
                continue;
            }

            $entry->userid = (int) $user->id;

            // A marks pull has given this student the assignment's real grade,
            // and the gradebook shows it. Writing an override over it, or
            // flagging a difference, would only undo that.
            if ($cm && $cm->modname === 'assign' && self::marks_pulled($cm, (int) $user->id)) {
                $entry->reason = 'gradeskipmarks';
                $result->add($entry);
                continue;
            }

            $incoming = self::convert($remotegrade->grade, $remoteitem, $gradeitem);
            $existing = $localgrades[$user->id] ?? null;
            $entry->grade = $incoming;
            $entry->localgrade = self::has_grade($existing) ? self::finalgrade($existing) : null;

            self::classify_grade($entry, $existing, $incoming, $remotegrade->feedback, $ours[$user->id] ?? null);

            $writes = in_array($entry->outcome, [grade_pull_result::ADD, grade_pull_result::UPDATE], true);

            // Left unticked: not written, and nothing is recorded for it, so
            // the next preview offers it again.
            if ($writes && !$result->is_chosen($entry)) {
                $entry->outcome = grade_pull_result::SKIPPED;
                $entry->reason = 'gradeskipnotchosen';
                $writes = false;
            }

            if ($write && $writes) {
                if (!$gradeitem->id) {
                    $gradeitem->insert(self::SOURCE);
                    $entry->gradeitemid = (int) $gradeitem->id;
                }

                $hidden = $remotegrade->hidden ?: $remoteitem->hidden;

                if (!self::write($blockinstanceid, $courseid, $remotecmid, $gradeitem, $user, $incoming, $remotegrade, $hidden)) {
                    // Locked in the meantime, or its lock time has passed.
                    $entry->outcome = grade_pull_result::SKIPPED;
                    $entry->reason = 'gradeskiplocked';
                }
            }

            $result->add($entry);
        }
    }

    /**
     * Has a marks pull written this student's mark in this assignment?
     *
     * @param \cm_info $cm the assignment here
     * @param int $userid
     * @return bool
     */
    protected static function marks_pulled(\cm_info $cm, int $userid): bool {
        global $DB;

        return $DB->record_exists('block_coursesync_mark', ['assignid' => $cm->instance, 'userid' => $userid]);
    }

    /**
     * The grades already here for the students a source grade item names, and
     * what an earlier pull wrote for the item.
     *
     * @param \grade_item $gradeitem the matching grade item here
     * @param \stdClass $remoteitem from grades_result
     * @param \stdClass[] $students gradable users here, by username
     * @return array [the grades here by user id, the block_coursesync_grade rows by user id]
     */
    protected static function existing_grades(\grade_item $gradeitem, \stdClass $remoteitem, array $students): array {
        global $DB;

        $userids = [];

        foreach ($remoteitem->grades as $remotegrade) {
            if (isset($students[$remotegrade->username])) {
                $userids[] = (int) $students[$remotegrade->username]->id;
            }
        }

        // A manual grade item not created here yet has no grades and no history.
        if (!$gradeitem->id) {
            return [[], []];
        }

        $localgrades = $userids ? \grade_grade::fetch_users_grades($gradeitem, $userids, false) : [];
        $pulled = $DB->get_records('block_coursesync_grade', ['gradeitemid' => $gradeitem->id], '', '*');
        $ours = [];

        foreach ($pulled as $row) {
            $ours[(int) $row->userid] = $row;
        }

        return [$localgrades, $ours];
    }

    /**
     * Take away an override an earlier pull wrote for a quiz that now works out
     * its own grade from the attempts, if nobody has touched it since.
     *
     * @param grade_pull_result $result
     * @param \stdClass $entry the result entry for this student's grade
     * @param bool $write false for a preview
     * @param \grade_item $gradeitem
     * @param \stdClass|null $user the student here, if there is one
     * @param \grade_grade[] $localgrades the grades here by user id
     * @param \stdClass[] $ours what earlier pulls wrote, by user id
     * @return void
     */
    protected static function release_pulled_override(
        grade_pull_result $result,
        \stdClass $entry,
        bool $write,
        \grade_item $gradeitem,
        ?\stdClass $user,
        array $localgrades,
        array $ours
    ): void {
        $existing = $user ? ($localgrades[$user->id] ?? null) : null;
        $pulled = $user ? ($ours[$user->id] ?? null) : null;

        if ($existing && $pulled && !$existing->is_locked() && self::untouched($existing, $pulled)) {
            $entry->userid = (int) $user->id;
            $entry->outcome = grade_pull_result::RELEASED;
            $entry->localgrade = self::finalgrade($existing);

            // Not ticked - or an attempt of theirs is left out, in which case
            // the grade override is all they would have: it stays.
            if (!$result->is_chosen($entry) || $result->attempt_left_out((int) $entry->cmid, $entry->username)) {
                $entry->outcome = grade_pull_result::SKIPPED;
                $entry->reason = 'gradeskipnotchosen';
            } else if ($write) {
                self::release($gradeitem, $existing, $pulled);
            }

            $result->add($entry);
        }
    }

    /**
     * Decide what a pull would do with one grade: add it, leave it, update it,
     * or flag it.
     *
     * @param \stdClass $entry the result entry, given its outcome or reason here
     * @param \grade_grade|null $existing the grade here, if any
     * @param float|null $incoming the source's grade, converted for this item
     * @param string $feedback the source's feedback
     * @param \stdClass|null $pulled what an earlier pull wrote for this student, if anything
     * @return void
     */
    protected static function classify_grade(
        \stdClass $entry,
        ?\grade_grade $existing,
        ?float $incoming,
        string $feedback,
        ?\stdClass $pulled
    ): void {
        if ($existing && $existing->is_locked()) {
            $entry->reason = 'gradeskiplocked';
        } else if (!self::has_grade($existing)) {
            $entry->outcome = grade_pull_result::ADD;
        } else if (self::says($existing, $incoming, $feedback)) {
            $entry->outcome = grade_pull_result::SAME;
        } else if ($pulled !== null && self::untouched($existing, $pulled)) {
            $entry->outcome = grade_pull_result::UPDATE;
        } else {
            $entry->outcome = grade_pull_result::CONFLICT;
        }
    }

    /**
     * Why a grade item as a whole cannot take the source's grades, if it cannot.
     *
     * @param \stdClass $remoteitem
     * @param \grade_item|null $gradeitem
     * @return string|null language string identifier
     */
    protected static function item_problem(\stdClass $remoteitem, ?\grade_item $gradeitem): ?string {
        if (!$gradeitem) {
            return 'gradeskipnoitem';
        }

        if ((int) $gradeitem->gradetype !== $remoteitem->gradetype) {
            return 'gradeskiptype';
        }

        if ($remoteitem->gradetype === GRADE_TYPE_SCALE) {
            $scale = $gradeitem->load_scale();

            if (!$scale || grades_result::scale_items((string) $scale->scale) !== $remoteitem->scale) {
                return 'gradeskipscale';
            }
        }

        if ($remoteitem->gradetype === GRADE_TYPE_VALUE && $remoteitem->grademax <= $remoteitem->grademin) {
            return 'gradeskiprange';
        }

        if ($gradeitem->is_locked()) {
            return 'gradeskipitemlocked';
        }

        return null;
    }

    /**
     * Write one grade and remember that this plugin wrote it.
     *
     * @param int $blockinstanceid
     * @param int $courseid
     * @param int $remotecmid
     * @param \grade_item $gradeitem
     * @param \stdClass $user
     * @param float|null $grade in local terms
     * @param \stdClass $remotegrade from grades_result
     * @param int $hidden 0, 1, or a time it is hidden until
     * @return bool false if the gradebook refused it
     */
    protected static function write(
        int $blockinstanceid,
        int $courseid,
        int $remotecmid,
        \grade_item $gradeitem,
        \stdClass $user,
        ?float $grade,
        \stdClass $remotegrade,
        int $hidden
    ): bool {
        global $DB;

        $transaction = $DB->start_delegated_transaction();

        // A feedback-only item has no grade to set; false leaves it alone.
        $finalgrade = (int) $gradeitem->gradetype === GRADE_TYPE_TEXT ? false : $grade;

        $written = $gradeitem->update_final_grade(
            $user->id,
            $finalgrade,
            self::SOURCE,
            $remotegrade->feedback,
            $remotegrade->feedbackformat
        );

        if (!$written) {
            $transaction->allow_commit();

            return false;
        }

        $stored = \grade_grade::fetch(['itemid' => $gradeitem->id, 'userid' => $user->id]);

        // Hidden there, hidden here, so a pull never shows a student a grade
        // the source was keeping back. Set on every write, since the grade is
        // this plugin's until someone here changes it.
        if ((int) $stored->hidden !== $hidden) {
            $stored->grade_item = $gradeitem;
            $stored->set_hidden($hidden);
        }

        $row = (object) [
            'blockinstanceid' => $blockinstanceid,
            'courseid' => $courseid,
            'userid' => (int) $user->id,
            'gradeitemid' => (int) $gradeitem->id,
            'remotecmid' => $remotecmid,
            'itemnumber' => (int) $gradeitem->itemnumber,
            'finalgrade' => self::finalgrade($stored),
            'feedbackhash' => sha1((string) $stored->feedback),
            'remotetime' => $remotegrade->timemodified,
            'timepulled' => time(),
        ];

        $existing = $DB->get_record('block_coursesync_grade', [
            'gradeitemid' => $gradeitem->id,
            'userid' => $user->id,
        ]);

        if ($existing) {
            $row->id = $existing->id;
            $DB->update_record('block_coursesync_grade', $row);
        } else {
            $DB->insert_record('block_coursesync_grade', $row);
        }

        $transaction->allow_commit();

        return true;
    }

    /**
     * Take away an override an earlier pull wrote, so the activity's own
     * grade shows again - and the feedback with it, if that was the pull's
     * too and is still as it was written.
     *
     * @param \grade_item $gradeitem
     * @param \grade_grade $grade the pulled grade, untouched since
     * @param \stdClass $pulled its block_coursesync_grade row
     * @return void
     */
    public static function release(\grade_item $gradeitem, \grade_grade $grade, \stdClass $pulled): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        $grade->grade_item = $gradeitem;

        if ((string) $grade->feedback !== '' && sha1((string) $grade->feedback) === $pulled->feedbackhash) {
            $grade->feedback = null;
            $grade->feedbackformat = FORMAT_MOODLE;
        }

        // Saves the row without the override, then asks the activity for
        // its own grade for this student.
        $grade->set_overridden(false);
        $DB->delete_records('block_coursesync_grade', ['id' => $pulled->id]);
        $transaction->allow_commit();
    }

    /**
     * Put a source grade into this grade item's range.
     *
     * A scale grade is a position on the scale, which item_problem() has
     * already checked is the same scale, so it is used as it is.
     *
     * @param float|null $grade
     * @param \stdClass $remoteitem
     * @param \grade_item $gradeitem
     * @return float|null
     */
    protected static function convert(?float $grade, \stdClass $remoteitem, \grade_item $gradeitem): ?float {
        if ($grade === null || (int) $gradeitem->gradetype !== GRADE_TYPE_VALUE) {
            return (int) $gradeitem->gradetype === GRADE_TYPE_TEXT ? null : $grade;
        }

        $min = (float) $gradeitem->grademin;
        $max = (float) $gradeitem->grademax;

        if (!grade_floats_different($min, $remoteitem->grademin) && !grade_floats_different($max, $remoteitem->grademax)) {
            return $grade;
        }

        $scaled = $min + ($grade - $remoteitem->grademin) * ($max - $min) / ($remoteitem->grademax - $remoteitem->grademin);

        // The gradebook keeps five decimal places.
        return round($scaled, 5);
    }

    /**
     * Does a student have a grade here - a mark, or at least some feedback?
     *
     * @param \grade_grade|null $grade
     * @return bool
     */
    protected static function has_grade(?\grade_grade $grade): bool {
        return $grade !== null && ($grade->finalgrade !== null || trim((string) $grade->feedback) !== '');
    }

    /**
     * Does the grade here already say what the source says?
     *
     * @param \grade_grade $grade
     * @param float|null $incoming
     * @param string $feedback
     * @return bool
     */
    protected static function says(\grade_grade $grade, ?float $incoming, string $feedback): bool {
        return !grade_floats_different(self::finalgrade($grade), $incoming)
            && trim((string) $grade->feedback) === trim($feedback);
    }

    /**
     * Is a grade still exactly what an earlier pull wrote?
     *
     * @param \grade_grade $grade
     * @param \stdClass $pulled the block_coursesync_grade row
     * @return bool
     */
    public static function untouched(\grade_grade $grade, \stdClass $pulled): bool {
        $then = $pulled->finalgrade === null ? null : (float) $pulled->finalgrade;

        return !grade_floats_different(self::finalgrade($grade), $then)
            && sha1((string) $grade->feedback) === $pulled->feedbackhash;
    }

    /**
     * A grade's final value as a number, or null.
     *
     * @param \grade_grade $grade
     * @return float|null
     */
    protected static function finalgrade(\grade_grade $grade): ?float {
        return $grade->finalgrade === null ? null : (float) $grade->finalgrade;
    }

    /**
     * The students a pull by the current user may reach, and those it may not.
     *
     * Everyone is an active graded user of the course once the gradebook is
     * up to date. Someone in a course with separate groups who may not see
     * all groups reaches only their own groups' students - core's own list
     * already applies that rule, the gradebook's rule - and the rest are out
     * of reach: not previewed, not written, and not mentioned (a "skipped"
     * line would still say they have a grade on the other site).
     *
     * @param int $courseid
     * @return array [username => user within reach, username => true out of reach]
     */
    public static function reach(int $courseid): array {
        $students = [];
        $outofreach = [];

        foreach (local\gradebook::gradable_users($courseid) as $user) {
            $students[$user->username] = $user;
        }

        foreach (local\gradebook::gradable_users($courseid, true) as $user) {
            if (!isset($students[$user->username])) {
                $outofreach[$user->username] = true;
            }
        }

        return [$students, $outofreach];
    }

    /**
     * Of the usernames the source sent that are not students here, which
     * belong to an account on this site at all - so a skipped student can be
     * reported as "not in this course" rather than "no such account".
     *
     * @param string[] $usernames every username the source sent
     * @param \stdClass[] $students gradable users here, by username
     * @return bool[] username => true
     */
    public static function usernames_known_here(array $usernames, array $students): array {
        global $CFG, $DB;

        $unmatched = [];

        foreach ($usernames as $username) {
            if (!isset($students[$username]) && $username !== '') {
                $unmatched[$username] = true;
            }
        }

        if (!$unmatched) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal(array_keys($unmatched), SQL_PARAMS_NAMED);
        $params['mnethostid'] = $CFG->mnet_localhost_id;
        $known = $DB->get_fieldset_select(
            'user',
            'username',
            "username {$insql} AND deleted = 0 AND mnethostid = :mnethostid",
            $params
        );

        return array_fill_keys($known, true);
    }

    /**
     * A fresh entry for the result.
     *
     * @param \cm_info|null $cm null for a manual grade item
     * @param int $itemnumber
     * @param \grade_item|null $gradeitem
     * @param string $outcome
     * @param string|null $reason
     * @param \stdClass|null $remoteitem the source's grade item, which names a manual one
     * @return \stdClass
     */
    protected static function entry(
        ?\cm_info $cm,
        int $itemnumber,
        ?\grade_item $gradeitem,
        string $outcome,
        ?string $reason,
        ?\stdClass $remoteitem = null
    ): \stdClass {
        return (object) [
            'kind' => grade_pull_result::KIND_GRADE,
            'cmid' => $cm ? (int) $cm->id : 0,
            'remoteitemid' => $cm || !$remoteitem ? 0 : (int) $remoteitem->itemid,
            'activity' => $cm ? $cm->name : (string) $remoteitem->itemname,
            'itemnumber' => $itemnumber,
            'gradeitemid' => $gradeitem ? (int) $gradeitem->id : 0,
            'userid' => 0,
            'username' => '',
            'outcome' => $outcome,
            'reason' => $reason,
            'grade' => null,
            'localgrade' => null,
        ];
    }
}
