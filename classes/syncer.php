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

use block_coursesync\local\diagnostics;
use block_coursesync\local\file_sync;
use block_coursesync\local\section_map;
use core\http_client;
use block_coursesync\local\handler\activity_handler;
use block_coursesync\local\handler\handler_registry;

/**
 * Runs a sync: find what changed, fetch it, rebuild it locally.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class syncer {
    /** @var int Longest a run may hold its lock, in seconds, if it dies without releasing it. */
    public const LOCK_LIFETIME = 3600;

    /**
     * The ID number stamped on activities this plugin created.
     *
     * A generated marker rather than the source's own ID number, because a
     * source activity usually has none, and one that does could collide with
     * something already in the destination course. The remote course module id
     * is stable for the life of the activity, and only one Course Sync block is
     * allowed per course, so this is unique within the course it is used in.
     *
     * @param int $remotecmid course module id on the source site
     * @return string
     */
    public static function build_idnumber(int $remotecmid): string {
        return 'coursesync-' . $remotecmid;
    }

    /**
     * Has this remote activity already been pulled into this course?
     *
     * A module a teacher just deleted through the course editor is not
     * actually gone yet - the standard "Delete" action is asynchronous by
     * default (course_delete_module($cmid, true)): it flags the row
     * deletioninprogress = 1 and queues an adhoc task to do the real work,
     * which can sit unprocessed for a long time depending on the site's cron
     * schedule. The teacher already sees it gone from the course, so a row
     * only waiting on that task is treated the same way here - as gone -
     * rather than making "delete it, then sync it back" depend on when cron
     * next runs.
     *
     * A module with no section does not count either: it is what a copy that
     * failed partway left behind (see remove_leftovers()).
     *
     * @param int $courseid the destination course
     * @param int $remotecmid course module id on the source site
     * @return int the local course module id, or 0 if it is not here
     */
    public static function find_existing(int $courseid, int $remotecmid): int {
        global $DB;

        return (int) $DB->get_field_select(
            'course_modules',
            'id',
            'course = ? AND idnumber = ? AND deletioninprogress = 0 AND section > 0',
            [$courseid, self::build_idnumber($remotecmid)],
            IGNORE_MISSING
        );
    }

    /**
     * Take out what failed copies left behind in a course before v1.44.1, or
     * since then when PHP stopped partway through one.
     *
     * A leftover carries this plugin's ID number and has no section, which is
     * how create_course_module() makes a module before it is placed. A restore
     * also has modules without an instance for a moment, but never without a
     * section. One that has an instance is kept if anybody has anything in it.
     *
     * @param int $courseid the destination course
     * @return void
     */
    protected static function remove_leftovers(int $courseid): void {
        global $DB;

        $rows = $DB->get_records_select(
            'course_modules',
            'course = ? AND section = 0 AND deletioninprogress = 0 AND ' . $DB->sql_like('idnumber', '?'),
            [$courseid, 'coursesync-%'],
            'id ASC',
            'id, module, instance, idnumber'
        );

        foreach ($rows as $row) {
            if (!preg_match('/^coursesync-\d+$/', $row->idnumber)) {
                continue;
            }

            try {
                $modname = $DB->get_field('modules', 'name', ['id' => $row->module], MUST_EXIST);

                if (
                    $row->instance && $DB->record_exists($modname, ['id' => $row->instance])
                        && copy_update::has_people_data((int) $row->id)
                ) {
                    continue;
                }

                local\course_modules::discard((int) $row->id);
            } catch (\Throwable $e) {
                diagnostics::message('block_coursesync: could not remove leftover course module ' . $row->id . ': '
                    . $e->getMessage());
            }
        }
    }

    /**
     * Every copy already in a course, read once for a whole list.
     *
     * The same answer find_existing() gives one at a time. Not for use while a
     * run is creating copies.
     *
     * @param int $courseid the destination course
     * @return array<string, int> ID number => local course module id
     */
    protected static function existing_copies(int $courseid): array {
        global $DB;

        $copies = [];
        $rows = $DB->get_records_select(
            'course_modules',
            "course = ? AND deletioninprogress = 0 AND section > 0 AND idnumber <> ''",
            [$courseid],
            'id ASC',
            'id, idnumber'
        );

        foreach ($rows as $row) {
            $copies[$row->idnumber] ??= (int) $row->id;
        }

        return $copies;
    }

    /**
     * Was an activity modified after the run that pulled it started?
     *
     * Both times are compared as they are for the last synced marker: the
     * source's clock for the change, this site's for the run.
     *
     * A source that sends a content hash also catches what its times miss: the
     * hash differs from the one kept when the copy was made.
     *
     * @param activity $activity
     * @param int $pulledat
     * @param string $pulledfingerprint the hash kept with the copy, empty if none
     * @return bool
     */
    protected static function changed_since(activity $activity, int $pulledat, string $pulledfingerprint): bool {
        if ((int) $activity->timemodified > $pulledat) {
            return true;
        }

        return $pulledfingerprint !== '' && $activity->fingerprint !== '' && $activity->fingerprint !== $pulledfingerprint;
    }

    /**
     * What a sync would offer to copy, without copying any of it.
     *
     * This is the same change detection a run starts with, sorted into what is
     * new here, what is already here, and what this plugin cannot handle. It
     * writes nothing, so a teacher can look at it as often as they like.
     *
     * Deciding "already here" is the same question a run asks - does anything in
     * this course carry that activity's identity - so the list and the run agree
     * about what is on offer.
     *
     * @param int $blockinstanceid
     * @param int $courseid the destination course
     * @param bool $full look at every activity rather than only what has changed
     * @param http_client|null $client injected only by tests
     * @return sync_candidates
     */
    public static function list_candidates(
        int $blockinstanceid,
        int $courseid,
        bool $full = false,
        ?http_client $client = null
    ): sync_candidates {
        $record = connection::get($blockinstanceid);

        if (!connection::is_mapped($record)) {
            return sync_candidates::failure('errornotmapped');
        }

        $token = connection::get_token($blockinstanceid);

        if ($token === null) {
            return sync_candidates::failure('errortokenunreadable');
        }

        $since = $full ? 0 : (connection::get_last_sync($blockinstanceid) ?? 0);

        $found = remote_client::get_modified_activities(
            $record->remoteurl,
            $token,
            (int) $record->remotecourseid,
            $since,
            $client
        );

        if (!$found->success) {
            return sync_candidates::failure($found->errorkey);
        }

        $candidates = new sync_candidates();
        $candidates->since = $since;
        $pulled = history::pulled_map($blockinstanceid);
        $fingerprints = history::fingerprint_map($blockinstanceid);
        $copies = self::existing_copies($courseid);

        foreach ($found->activities as $activity) {
            $existing = $copies[self::build_idnumber($activity->cmid)] ?? 0;

            if ($existing > 0) {
                // Whether this plugin put it there decides which it is. One is
                // ordinary housekeeping; the other is something a person should
                // look at, and was worth flagging before this list existed.
                $pulledat = $pulled[(int) $activity->cmid][$existing] ?? null;

                if ($pulledat === null) {
                    $candidates->collisions[] = $activity;
                } else if (
                    self::changed_since($activity, $pulledat, $fingerprints[(int) $activity->cmid][$existing] ?? '')
                    && handler_registry::supports($activity->modname)
                ) {
                    $candidates->changed[] = $activity;

                    if (handler_registry::get($activity->modname)->updates_in_place()) {
                        $candidates->inplace[] = (int) $activity->cmid;
                    } else if (copy_update::has_people_data($existing)) {
                        $candidates->neweditions[] = (int) $activity->cmid;
                    }
                } else {
                    $candidates->present[] = $activity;

                    // Asked now so the page can say what ticking it would do.
                    // A type updated where it stands has no copy to keep.
                    $handler = handler_registry::get($activity->modname);

                    if (
                        $handler !== null && !$handler->updates_in_place()
                            && copy_update::has_people_data($existing)
                    ) {
                        $candidates->presentwithdata[] = (int) $activity->cmid;
                    }
                }

                continue;
            }

            if (!handler_registry::supports($activity->modname)) {
                $candidates->unsupported[] = $activity;

                continue;
            }

            $candidates->new[] = $activity;
        }

        self::match_existing($candidates, $courseid, $found->activities);

        return $candidates;
    }

    /**
     * How the source arranges its activities: section by section, in order.
     *
     * For showing the Choose page grouped the way the other course is. Null
     * whenever the source cannot say - an older one, a service without the
     * function, or any failure - and the page then lists them flat, as before.
     *
     * @param int $blockinstanceid
     * @param http_client|null $client injected only by tests
     * @return array[]|null in source order: [number => ['name' => string, 'cmids' => int[]]]
     */
    public static function source_layout(int $blockinstanceid, ?http_client $client = null): ?array {
        [$record, $token, $problem] = self::open_connection($blockinstanceid);

        if ($problem !== null) {
            return null;
        }

        $sections = remote_client::get_sections($record->remoteurl, $token, (int) $record->remotecourseid, $client);

        if ($sections === null) {
            return null;
        }

        $layout = [];

        foreach ($sections as $section) {
            if ($section['cmids'] === null) {
                // Sent without its activities: a source from before they were.
                return null;
            }

            $layout[$section['section']] = ['name' => $section['name'], 'cmids' => $section['cmids']];
        }

        ksort($layout);

        return $layout;
    }

    /**
     * Move the new activities that are already here under another guise -
     * same type and name, no marker - from new to matched, and mark the ones
     * whose name was ambiguous. See local\existing_match.
     *
     * @param sync_candidates $candidates
     * @param int $courseid
     * @param activity[] $remote everything the source listed
     * @return void
     */
    protected static function match_existing(sync_candidates $candidates, int $courseid, array $remote): void {
        if ($candidates->new === []) {
            return;
        }

        $found = local\existing_match::find(
            $courseid,
            $remote,
            array_map(static fn(activity $activity) => (int) $activity->cmid, $candidates->new)
        );
        $candidates->ambiguous = $found['ambiguous'];

        foreach ($candidates->new as $index => $activity) {
            $cm = $found['matched'][(int) $activity->cmid] ?? null;

            if ($cm === null) {
                continue;
            }

            $candidates->matched[] = $activity;
            $candidates->matchedlocal[(int) $activity->cmid] = (int) $cm->id;

            if ((string) $cm->idnumber !== '') {
                $candidates->matchedowned[] = (int) $activity->cmid;
            } else if (copy_update::has_people_data((int) $cm->id)) {
                $candidates->matchedwithdata[] = (int) $activity->cmid;
            }

            unset($candidates->new[$index]);
        }

        $candidates->new = array_values($candidates->new);
    }

    /**
     * What an automatic run may copy: the activities that are not here in any form.
     *
     * Decided from what is in the course now, inside the run's lock. Anything with a copy here, a clash with
     * something here, or a match by type and name is not copied, and is counted in $result->waiting, because
     * copying it again, replacing it or linking it is for a person to say. What the plugin cannot handle is left
     * out quietly: it would be reported again every run.
     *
     * @param int $courseid
     * @param int $blockinstanceid
     * @param activity[] $activities everything the source listed
     * @param sync_result $result its waiting list is filled in
     * @return activity[] the ones to copy
     */
    protected static function new_only(int $courseid, int $blockinstanceid, array $activities, sync_result $result): array {
        $copies = self::existing_copies($courseid);
        $pulled = history::pulled_map($blockinstanceid);
        $unrecognised = [];
        $unrecognisedactivities = [];

        foreach ($activities as $activity) {
            if (!handler_registry::supports($activity->modname)) {
                continue;
            }

            $existing = $copies[self::build_idnumber($activity->cmid)] ?? 0;

            if ($existing > 0) {
                $pulledat = $pulled[(int) $activity->cmid][$existing] ?? null;

                $fingerprint = $result->pulledfingerprints[(int) $activity->cmid][$existing] ?? '';

                // A clash, or a copy that has changed on the source since: for a person to decide.
                if ($pulledat === null || self::changed_since($activity, $pulledat, $fingerprint)) {
                    $result->waiting[] = (int) $activity->cmid;
                }

                continue;
            }

            $unrecognised[] = (int) $activity->cmid;
            $unrecognisedactivities[(int) $activity->cmid] = $activity;
        }

        if ($unrecognised === []) {
            return [];
        }

        $found = local\existing_match::find($courseid, $activities, $unrecognised);
        $held = array_merge(array_keys($found['matched']), array_map('intval', $found['ambiguous']));
        $new = [];

        foreach ($unrecognisedactivities as $cmid => $activity) {
            if (in_array($cmid, $held, true)) {
                $result->waiting[] = $cmid;

                continue;
            }

            $new[] = $activity;
        }

        return $new;
    }

    /**
     * Link the source's activities that are already here under another guise.
     *
     * A match (see local\existing_match) with an empty ID number here gets
     * this plugin's marker, and so from now on is this plugin's copy of the
     * original: changes on the source are offered as updates, and grades and
     * quiz attempts can be pulled into it. Only the course module's ID number
     * is set - the gradebook item's is left as it is. A match with an ID
     * number of its own is left exactly as it is; that number may be what a
     * gradebook calculation refers to.
     *
     * @param int $courseid
     * @param activity[] $activities everything the source listed
     * @param sync_result $result links are recorded here
     * @return array [remote cmid => linked cmid here, remote cmid => owned cmid here]
     */
    protected static function link_matches(int $courseid, array $activities, sync_result $result): array {
        global $CFG;

        require_once($CFG->dirroot . '/course/lib.php');

        $unrecognised = [];
        $byid = [];
        $copies = self::existing_copies($courseid);

        foreach ($activities as $activity) {
            $byid[(int) $activity->cmid] = $activity;

            if (handler_registry::supports($activity->modname) && !isset($copies[self::build_idnumber($activity->cmid)])) {
                $unrecognised[] = (int) $activity->cmid;
            }
        }

        $linked = [];
        $owned = [];

        if ($unrecognised === []) {
            return [$linked, $owned];
        }

        foreach (local\existing_match::find($courseid, $activities, $unrecognised)['matched'] as $remotecmid => $cm) {
            $activity = $byid[$remotecmid];

            if ((string) $cm->idnumber !== '') {
                $owned[$remotecmid] = (int) $cm->id;
                continue;
            }

            set_coursemodule_idnumber($cm->id, self::build_idnumber($remotecmid));
            $linked[$remotecmid] = (int) $cm->id;
            $result->add_linked($activity->name, $activity->modname, $remotecmid, (int) $cm->id);
        }

        return [$linked, $owned];
    }

    /**
     * Run a sync for one block instance.
     *
     * @param int $blockinstanceid
     * @param int $courseid the destination course
     * @param bool $full look at every activity rather than only what has changed
     * @param http_client|null $client injected only by tests
     * @param int[]|null $only remote course module ids the teacher chose; null means everything
     * @param int[]|null $questionsonly remote quiz ids whose questions, and not the quiz, were chosen
     * @param bool $updatesections also bring the sections already here into line with the source's
     * @param bool $newonly an automatic run: copy only what is not here in any form, decided inside the lock so a
     *      copy made a moment ago by someone else is left alone, link nothing, and move no marker. With nothing new
     *      it writes no history row.
     * @return sync_result
     */
    public static function run(
        int $blockinstanceid,
        int $courseid,
        bool $full = false,
        ?http_client $client = null,
        ?array $only = null,
        ?array $questionsonly = null,
        bool $updatesections = false,
        bool $newonly = false
    ): sync_result {
        global $USER;

        // One run per block at a time. Two at once - a double click on the
        // button, or two teachers - would each find an activity not yet here
        // and each create it, leaving two copies with the same identity. The
        // second is refused rather than made to wait: once the first has
        // finished, what the second was asked to copy is already here, and
        // running it then would replace the copies just made.
        $lock = \core\lock\lock_config::get_lock_factory('block_coursesync')
            ->get_lock('run-' . $blockinstanceid, 0, self::LOCK_LIFETIME);

        if (!$lock) {
            return self::finish(
                $blockinstanceid,
                $courseid,
                (int) $USER->id,
                time(),
                sync_result::failure('errorsyncinprogress')
            );
        }

        try {
            return self::run_locked(
                $blockinstanceid,
                $courseid,
                $full,
                $client,
                $only,
                $questionsonly,
                $updatesections,
                $newonly
            );
        } finally {
            $lock->release();
        }
    }

    /**
     * The block's connection and token, or why there is no usable one.
     *
     * @param int $blockinstanceid
     * @return array [the connection record, the token, the error identifier]; the
     *      error is null when the other two can be used
     */
    protected static function open_connection(int $blockinstanceid): array {
        $record = connection::get($blockinstanceid);

        if (!connection::is_mapped($record)) {
            return [null, null, 'errornotmapped'];
        }

        $token = connection::get_token($blockinstanceid);

        if ($token === null) {
            return [$record, null, 'errortokenunreadable'];
        }

        return [$record, $token, null];
    }

    /**
     * The activities with subsections first, so that anything inside one, copied
     * in the same run, finds this course's copy of it already there. Otherwise
     * the order is the source's: oldest change first.
     *
     * @param activity[] $activities
     * @return activity[]
     */
    protected static function subsections_first(array $activities): array {
        usort(
            $activities,
            static fn(activity $a, activity $b): int => ($b->modname === 'subsection') <=> ($a->modname === 'subsection')
        );

        return $activities;
    }

    /**
     * The run itself, once run() holds the lock for this block.
     *
     * @param int $blockinstanceid
     * @param int $courseid the destination course
     * @param bool $full
     * @param http_client|null $client
     * @param int[]|null $only
     * @param int[]|null $questionsonly remote quiz ids whose questions alone were chosen
     * @param bool $updatesections whether sections already here are to be brought into line
     * @param bool $newonly an automatic run: copy only what is not here in any form
     * @return sync_result
     */
    protected static function run_locked(
        int $blockinstanceid,
        int $courseid,
        bool $full,
        ?http_client $client,
        ?array $only,
        ?array $questionsonly = null,
        bool $updatesections = false,
        bool $newonly = false
    ): sync_result {
        global $USER;

        $timestarted = time();
        [$record, $token, $problem] = self::open_connection($blockinstanceid);

        if ($problem !== null) {
            return self::finish($blockinstanceid, $courseid, (int) $USER->id, $timestarted, sync_result::failure($problem));
        }

        $course = get_course($courseid);
        $lastsync = connection::get_last_sync($blockinstanceid);
        // A full re-check asks about everything, which is how an activity whose
        // conflict has been resolved by hand gets offered again: the last synced
        // marker has already moved past it.
        $since = $full ? 0 : ($lastsync ?? 0);

        // Taken before asking the source anything. Anything modified while this
        // run is in flight will have a later timestamp and so will be picked up
        // next time, rather than being skipped.
        $runstarted = time();

        $found = remote_client::get_modified_activities(
            $record->remoteurl,
            $token,
            (int) $record->remotecourseid,
            $since,
            $client
        );

        if (!$found->success) {
            $failure = sync_result::failure($found->errorkey);
            $failure->since = $since;

            return self::finish($blockinstanceid, $courseid, (int) $USER->id, $timestarted, $failure);
        }

        // Before anything asks what is already here. Read the course again, as
        // removing one changes it.
        self::remove_leftovers($courseid);
        $course = get_course($courseid);

        $result = new sync_result();
        $result->since = $since;

        // As the source listed them, before anything is fetched: an edit made
        // while the run is under way is then offered again, not lost.
        $result->pulledfingerprints = history::fingerprint_map($blockinstanceid);

        foreach ($found->activities as $activity) {
            $result->fingerprints[(int) $activity->cmid] = $activity->fingerprint;
        }

        // A chosen set is held to what was actually offered. An id that was not
        // on the list was not offered, so it is not acted on however it arrived
        // in the request.
        $chosen = $only === null ? null : array_map('intval', $only);

        $activities = self::subsections_first($found->activities);

        if ($newonly) {
            // Nothing is linked or updated: what is not clearly new is left for a person, and counted.
            $activities = self::new_only($course->id, $blockinstanceid, $activities, $result);
            $linked = [];
            $owned = [];
            $chosen = null;

            if ($activities === []) {
                // Nothing to do is not a run: no history row, or an hourly schedule would fill the history.
                return $result;
            }
        } else {
            // Activities already here under another guise - same type and name,
            // no marker - are linked now, ticked or not: see link_matches().
            [$linked, $owned] = self::link_matches($course->id, $activities, $result);
        }

        $questionsonly = array_map('intval', $questionsonly ?? []);

        // Where the source keeps its sections, so what is copied can go in the
        // same ones. Asked for only when there is something to place, and never
        // allowed to fail the run: a source that cannot say - an older one, or
        // one whose web service lacks the function - leaves activities going in
        // by section number, as they always did.
        $sectionsprimed = false;

        $result->updatesectionsasked = $updatesections;

        if ($activities !== [] || $updatesections) {
            $sections = remote_client::get_sections($record->remoteurl, $token, (int) $record->remotecourseid, $client);

            if ($sections === null) {
                $result->sectionsunavailable = true;
            } else {
                $sectionsprimed = section_map::prime($blockinstanceid, $course, $sections, [
                    'baseurl' => $record->remoteurl,
                    'token' => $token,
                    'courseid' => (int) $record->remotecourseid,
                    'client' => $client,
                ]);
            }
        }

        try {
            self::sync_each(
                $course,
                $record,
                $token,
                $activities,
                $result,
                $client,
                $chosen,
                $linked,
                $owned,
                $questionsonly,
                history::pulled_map($blockinstanceid)
            );

            if ($sectionsprimed && $updatesections) {
                section_map::update_existing($course);
            }
        } finally {
            if ($sectionsprimed) {
                $result->sectionsupdated = section_map::updated_count((int) $course->id);
                $result->sectionfilesfailed = section_map::files_failed_count((int) $course->id);

                // After the last activity is in: hiding a section reaches into
                // what is in it.
                section_map::apply_visibility($course);
                $result->sectionscreated = section_map::created_count((int) $course->id);
            }

            section_map::release((int) $course->id);
        }

        // The marker moves only when the run is trustworthy. Moving it after a
        // partial failure would hide the activities that did not make it, and
        // moving it past something the teacher deliberately left out would mean
        // never being offered it again.
        if (!$newonly && $result->is_clean() && !$result->has_deselected()) {
            connection::set_last_sync($blockinstanceid, $runstarted);
            $result->lastsyncupdated = true;
        }

        return self::finish($blockinstanceid, $courseid, (int) $USER->id, $timestarted, $result);
    }

    /**
     * Work through the activities a run was asked about, one at a time.
     *
     * @param \stdClass $course the destination course
     * @param \stdClass $record the block's connection record
     * @param string $token the source's web service token
     * @param activity[] $activities what the source reported, subsections first
     * @param sync_result $result updated in place
     * @param http_client|null $client injected only by tests
     * @param int[]|null $chosen remote course module ids the teacher chose; null means everything
     * @param int[] $linked remote course module id => the activity here that was just linked to it
     * @param int[] $owned remote course module id => the activity here, matched, that has its own ID number
     * @param int[] $questionsonly quizzes whose questions alone were chosen
     * @param array $pulled what earlier runs pulled, as history::pulled_map() gives it
     * @return void
     */
    protected static function sync_each(
        \stdClass $course,
        \stdClass $record,
        string $token,
        array $activities,
        sync_result $result,
        ?http_client $client,
        ?array $chosen,
        array $linked,
        array $owned,
        array $questionsonly,
        array $pulled
    ): void {
        $total = count($activities);

        foreach (array_values($activities) as $done => $activity) {
            \block_coursesync\local\progress::report($done, $total, (string) $activity->name);

            // One activity going wrong in a way nobody foresaw is reported
            // against that activity, not allowed to end the run: the rest
            // still get their turn, and the run is still written to the
            // history, with the marker held because of the failure.
            try {
                // A quiz whose questions alone were chosen. Ticking the quiz as
                // well wins: it brings the questions with it.
                if (
                    $activity->modname === 'quiz'
                    && in_array((int) $activity->cmid, $questionsonly, true)
                    && !in_array((int) $activity->cmid, $chosen ?? [], true)
                ) {
                    self::copy_questions_only($course, $record, $token, $activity, $result, $client);
                } else {
                    self::sync_activity($course, $record, $token, $activity, $result, $client, $chosen, $linked, $owned, $pulled);
                }
            } catch (\Throwable $e) {
                diagnostics::message('block_coursesync: unexpected failure on remote cmid ' . $activity->cmid . ': '
                    . $e->getMessage());

                $result->add_failed($activity->name, $activity->modname, $activity->cmid, 'errorcreatefailed');
            }
        }

        \block_coursesync\local\progress::report($total, $total);
    }

    /**
     * Decide what to do with one activity the source reported, and do it.
     *
     * @param \stdClass $course the destination course
     * @param \stdClass $record the block's connection record
     * @param string $token the source's web service token
     * @param activity $activity what the source reported
     * @param sync_result $result updated in place
     * @param http_client|null $client injected only by tests
     * @param int[]|null $chosen remote course module ids the teacher chose; null means everything
     * @param int[] $linked remote course module id => the activity here that was just linked to it
     * @param int[] $owned remote course module id => the activity here, matched, that has its own ID number
     * @param array $pulled what earlier runs pulled, as history::pulled_map() gives it
     * @return void
     */
    protected static function sync_activity(
        \stdClass $course,
        \stdClass $record,
        string $token,
        activity $activity,
        sync_result $result,
        ?http_client $client,
        ?array $chosen,
        array $linked,
        array $owned,
        array $pulled
    ): void {
        // Asked before the chosen set, and deliberately. Something this
        // plugin cannot handle was never on offer, so saying the teacher
        // chose to leave it out would be untrue - and worse, it would hold
        // the last synced marker back forever waiting for a choice that can
        // never be made.
        if (!handler_registry::supports($activity->modname)) {
            $result->add_skipped(
                $activity->name,
                $activity->modname,
                $activity->cmid,
                'syncskippedtype'
            );

            return;
        }

        $ticked = $chosen !== null && in_array((int) $activity->cmid, $chosen, true);

        // Matched with one here that has its own ID number: that is
        // never touched. Ticked, the original goes beside it as a
        // separate copy; otherwise it is simply already here.
        if (isset($owned[(int) $activity->cmid])) {
            if ($ticked) {
                self::copy_beside($course, $record, $token, $activity, $owned[(int) $activity->cmid], $result, $client);
            } else {
                $result->add_skipped($activity->name, $activity->modname, $activity->cmid, 'syncskippedowned');
            }

            return;
        }

        // Linked just now. Ticked, it is copied again as anything
        // already here is: replaced when nobody has work in it,
        // otherwise the original added beside it. The link itself is
        // already in the result.
        if (isset($linked[(int) $activity->cmid])) {
            if ($ticked) {
                $here = $linked[(int) $activity->cmid];
                self::handle_update($course, $record, $token, $activity, $here, $result, $client, true);
            }

            return;
        }

        if ($chosen !== null && !$ticked) {
            // Same reasoning again: something already in this course is not
            // on the list either, so it was not a choice the teacher made.
            // Calling it one would hold the marker back for good - it can
            // never be ticked, because it is never offered.
            // A changed one was on the list, though, so leaving it unticked
            // is a choice like any other, and it is offered again.
            $existing = self::find_existing($course->id, $activity->cmid);
            $pulledat = $pulled[(int) $activity->cmid][$existing] ?? null;
            $fingerprint = $result->pulledfingerprints[(int) $activity->cmid][$existing] ?? '';
            $changed = $pulledat !== null && self::changed_since($activity, $pulledat, $fingerprint);
            $alreadyhere = $existing > 0 && !$changed;

            $result->add_skipped(
                $activity->name,
                $activity->modname,
                $activity->cmid,
                $alreadyhere ? 'syncskippedpresent' : 'syncskippeddeselected'
            );

            return;
        }

        // Updating or copying again is only ever something a teacher
        // ticked. A run that was not given a choice keeps to what it always
        // did with a copy that is already here: flag it and leave it alone.
        $existing = self::find_existing($course->id, $activity->cmid);

        if ($chosen !== null && $existing > 0) {
            $pulledat = $pulled[(int) $activity->cmid][$existing] ?? null;

            if ($pulledat === null) {
                self::copy_beside($course, $record, $token, $activity, $existing, $result, $client);
            } else {
                // Unchanged there, this is a fresh copy asked for anyway.
                $fingerprint = $result->pulledfingerprints[(int) $activity->cmid][$existing] ?? '';
                $recopy = !self::changed_since($activity, $pulledat, $fingerprint);
                self::handle_update($course, $record, $token, $activity, $existing, $result, $client, $recopy);
            }

            return;
        }

        self::handle_one($course, $record, $token, $activity, $result, $client, $pulled);
    }

    /**
     * Copy the questions of a source quiz into this course's shared bank, without the quiz.
     *
     * Nothing is created that a later run would take for the quiz, so the quiz
     * stays on offer as new. The questions are tracked and updated like any
     * others, so asking again after an edit on the source gives them a new
     * version.
     *
     * @param \stdClass $course the destination course
     * @param \stdClass $record the block's connection record
     * @param string $token the source's web service token
     * @param activity $activity the quiz the source reported
     * @param sync_result $result updated in place
     * @param http_client|null $client injected only by tests
     * @return void
     */
    protected static function copy_questions_only(
        \stdClass $course,
        \stdClass $record,
        string $token,
        activity $activity,
        sync_result $result,
        ?http_client $client
    ): void {
        $fetched = remote_client::get_activity($record->remoteurl, $token, $activity->cmid, $client);

        if (!$fetched->success) {
            $result->add_failed($activity->name, $activity->modname, $activity->cmid, $fetched->errorkey);

            return;
        }

        $payload = $fetched->payload;
        $handler = handler_registry::get($payload->modname);

        if (!$handler instanceof local\handler\quiz_handler) {
            $result->add_failed($activity->name, $activity->modname, $activity->cmid, 'errorunsupportedtype');

            return;
        }

        $problem = $handler->check_permission($course) ?? $handler->check_payload($payload);

        if ($problem !== null) {
            $result->add_failed($activity->name, $activity->modname, $activity->cmid, $problem);

            return;
        }

        try {
            $handler->copy_questions_only($course, $payload);
        } catch (\Throwable $e) {
            diagnostics::message('block_coursesync: could not copy the questions of remote cmid ' . $activity->cmid . ': '
                . $e->getMessage());

            $result->add_failed($activity->name, $activity->modname, $activity->cmid, 'errorcreatefailed');

            return;
        }

        // The quiz's own notes, not notes_for(): the quiz's description and where it sat did not travel.
        $notes = self::handler_notes($handler, $payload, false);
        $result->add_questions_copied($payload->name, $payload->modname, $activity->cmid, $notes);
    }

    /**
     * Write the run to the history and hand the result back.
     *
     * Every run is recorded, including ones that did nothing and ones that could
     * not start, so the history answers "was this tried?" as well as "what did
     * it do?".
     *
     * @param int $blockinstanceid
     * @param int $courseid
     * @param int $userid
     * @param int $timestarted
     * @param sync_result $result
     * @return sync_result
     */
    protected static function finish(
        int $blockinstanceid,
        int $courseid,
        int $userid,
        int $timestarted,
        sync_result $result
    ): sync_result {
        $result->runid = history::record($blockinstanceid, $courseid, $userid, $timestarted, $result);

        return $result;
    }

    /**
     * Deal with one activity the source reported.
     *
     * @param \stdClass $course the destination course
     * @param \stdClass $record the connection record
     * @param string $token
     * @param activity $activity what change detection reported
     * @param sync_result $result collects the outcome
     * @param http_client|null $client injected only by tests
     * @param array $pulled what earlier runs pulled, as history::pulled_map() gives it
     * @return void
     */
    protected static function handle_one(
        \stdClass $course,
        \stdClass $record,
        string $token,
        activity $activity,
        sync_result $result,
        ?http_client $client,
        array $pulled
    ): void {
        if (!handler_registry::supports($activity->modname)) {
            $result->add_skipped($activity->name, $activity->modname, $activity->cmid, 'syncskippedtype');

            return;
        }

        $existing = self::find_existing($course->id, $activity->cmid);

        if ($existing > 0) {
            // Something is already carrying this activity's identity in this
            // course. It is never overwritten and never duplicated: the run
            // records what it found and leaves the decision to a person.
            $result->add_conflict(
                $activity->name,
                $activity->modname,
                $activity->cmid,
                $existing,
                isset($pulled[(int) $activity->cmid][$existing])
                    ? 'conflictchangedupstream'
                    : 'conflictlocalactivity'
            );

            return;
        }

        $created = self::create_copy($course, $record, $token, $activity, $result, $client, self::build_idnumber($activity->cmid));

        if ($created === null) {
            return;
        }

        [$cm, $payload, $handler] = $created;

        $result->add_created(
            $payload->name,
            $payload->modname,
            $activity->cmid,
            (int) $cm->id,
            self::notes_for($handler, $payload, $course)
        );
    }

    /**
     * Bring a copy this plugin made up to date with a changed source activity.
     *
     * A fresh copy is made first, without the identity, so that nothing about
     * the old one changes until the new one is known to be complete. Only then
     * is the old one either replaced or set aside - see copy_update for which,
     * and why - and the identity moved to the fresh copy.
     *
     * @param \stdClass $course
     * @param \stdClass $record the connection
     * @param string $token
     * @param activity $activity
     * @param int $existingcmid the copy already here
     * @param sync_result $result
     * @param http_client|null $client
     * @param bool $recopy true when the source has not changed and the teacher asked for a fresh copy anyway
     * @return void
     */
    protected static function handle_update(
        \stdClass $course,
        \stdClass $record,
        string $token,
        activity $activity,
        int $existingcmid,
        sync_result $result,
        ?http_client $client = null,
        bool $recopy = false
    ): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/course/lib.php');

        $handler = handler_registry::get($activity->modname);

        if ($handler !== null && $handler->updates_in_place()) {
            self::update_in_place($handler, $record, $token, $activity, $existingcmid, $result, $client);

            return;
        }

        // Rebuilt for an activity already here and then moved to its place, so
        // no sections are made on its account.
        $created = section_map::without_creating(
            static fn() => self::create_copy($course, $record, $token, $activity, $result, $client, '')
        );

        if ($created === null) {
            return;
        }

        [$cm, $payload, $handler] = $created;

        $old = $DB->get_record('course_modules', ['id' => $existingcmid], '*', MUST_EXIST);
        $idnumber = self::build_idnumber($activity->cmid);
        $newedition = copy_update::has_people_data($existingcmid);
        $name = $payload->name;

        try {
            copy_update::take_local_setup($old, $cm, !$newedition);

            if ($newedition) {
                // The old copy stays exactly as it is, people's work and all;
                // it only stops being the one this plugin tracks.
                copy_update::set_identity($existingcmid, '');
                $name = $recopy
                    ? copy_update::name_as_copy((int) $cm->id)
                    : copy_update::name_as_new_edition((int) $cm->id);
                copy_update::set_identity((int) $cm->id, $idnumber);
            } else {
                copy_update::repoint_references((int) $course->id, $existingcmid, (int) $cm->id);
                copy_update::set_identity((int) $cm->id, $idnumber);

                // Last, so that nothing after it can fail and leave neither copy.
                local\course_modules::delete((int) $existingcmid);
            }
        } catch (\Throwable $e) {
            diagnostics::message('block_coursesync: could not update ' . $payload->modname . ' from remote cmid '
                . $activity->cmid . ': ' . $e->getMessage());

            // Back to how it was: the old copy, still carrying the identity.
            self::remove_partial((int) $cm->id, $payload->modname);

            if ($DB->record_exists('course_modules', ['id' => $existingcmid, 'deletioninprogress' => 0])) {
                copy_update::set_identity($existingcmid, $idnumber);
            }

            $result->add_failed($activity->name, $activity->modname, $activity->cmid, 'errorupdatefailed');

            return;
        }

        $notes = self::notes_for($handler, $payload, $course);

        if ($recopy && $newedition) {
            // Nothing was updated: an unchanged activity was copied again,
            // beside the one people have work in.
            $result->add_created($name, $payload->modname, $activity->cmid, (int) $cm->id, $notes, 'syncrecopiedcopy');

            return;
        }

        $result->add_updated(
            $name,
            $payload->modname,
            $activity->cmid,
            (int) $cm->id,
            match (true) {
                $recopy => 'syncrecopiedreplaced',
                $newedition => 'syncupdatednewedition',
                default => 'syncupdatedreplaced',
            },
            $notes
        );
    }

    /**
     * Copy an activity again beside something here that carries its identity
     * but that this plugin did not put here.
     *
     * What is here is not this plugin's, so nothing about it changes - not
     * even its ID number. The fresh copy therefore carries no identity of its
     * own: it is not tracked for later updates, and what is here is still
     * flagged for review until a person deals with it.
     *
     * @param \stdClass $course
     * @param \stdClass $record the connection
     * @param string $token
     * @param activity $activity
     * @param int $existingcmid what is here
     * @param sync_result $result
     * @param http_client|null $client
     * @return void
     */
    protected static function copy_beside(
        \stdClass $course,
        \stdClass $record,
        string $token,
        activity $activity,
        int $existingcmid,
        sync_result $result,
        ?http_client $client = null
    ): void {
        global $DB;

        // Rebuilt for an activity already here and then moved to its place, so
        // no sections are made on its account.
        $created = section_map::without_creating(
            static fn() => self::create_copy($course, $record, $token, $activity, $result, $client, '')
        );

        if ($created === null) {
            return;
        }

        [$cm, $payload, $handler] = $created;

        try {
            copy_update::take_local_setup(
                $DB->get_record('course_modules', ['id' => $existingcmid], '*', MUST_EXIST),
                $cm,
                false
            );
            $name = copy_update::name_as_copy((int) $cm->id);
        } catch (\Throwable $e) {
            diagnostics::message('block_coursesync: could not copy ' . $payload->modname . ' from remote cmid '
                . $activity->cmid . ' beside an activity already here: ' . $e->getMessage());

            self::remove_partial((int) $cm->id, $payload->modname);
            $result->add_failed($activity->name, $activity->modname, $activity->cmid, 'errorcreatefailed');

            return;
        }

        $result->add_created(
            $name,
            $payload->modname,
            $activity->cmid,
            (int) $cm->id,
            self::notes_for($handler, $payload, $course),
            'syncrecopiedbeside'
        );
    }

    /**
     * Bring a copy up to date where it stands, for a type that is never
     * replaced (activity_handler::updates_in_place()).
     *
     * @param activity_handler $handler
     * @param \stdClass $record the connection
     * @param string $token
     * @param activity $activity
     * @param int $existingcmid the copy here
     * @param sync_result $result
     * @param http_client|null $client
     * @return void
     */
    protected static function update_in_place(
        activity_handler $handler,
        \stdClass $record,
        string $token,
        activity $activity,
        int $existingcmid,
        sync_result $result,
        ?http_client $client = null
    ): void {
        global $DB;

        $fetched = remote_client::get_activity($record->remoteurl, $token, $activity->cmid, $client);

        if (!$fetched->success) {
            $result->add_failed($activity->name, $activity->modname, $activity->cmid, $fetched->errorkey);

            return;
        }

        $payload = $fetched->payload;
        $problem = $handler->check_permission(get_course((int) $DB->get_field('course_modules', 'course', ['id' => $existingcmid])))
            ?? $handler->check_payload($payload);

        if ($problem !== null) {
            $result->add_failed($activity->name, $activity->modname, $activity->cmid, $problem);

            return;
        }

        try {
            $handler->update_in_place($DB->get_record('course_modules', ['id' => $existingcmid], '*', MUST_EXIST), $payload);
        } catch (\Throwable $e) {
            diagnostics::message('block_coursesync: could not update ' . $payload->modname . ' from remote cmid '
                . $activity->cmid . ' in place: ' . $e->getMessage());

            $result->add_failed($activity->name, $activity->modname, $activity->cmid, 'errorupdatefailed');

            return;
        }

        $result->add_updated($payload->name, $payload->modname, $activity->cmid, $existingcmid, 'syncupdatedinplace');
    }

    /**
     * Fetch one activity from the source and create it here.
     *
     * Anything that goes wrong is recorded against the activity, and a
     * half-made activity is taken back out.
     *
     * @param \stdClass $course
     * @param \stdClass $record the connection
     * @param string $token
     * @param activity $activity
     * @param sync_result $result
     * @param http_client|null $client
     * @param string $idnumber what to stamp on the new course module
     * @return array|null [course_modules record, activity_payload, activity_handler], or null if it failed
     */
    protected static function create_copy(
        \stdClass $course,
        \stdClass $record,
        string $token,
        activity $activity,
        sync_result $result,
        ?http_client $client,
        string $idnumber
    ): ?array {
        $fetched = remote_client::get_activity($record->remoteurl, $token, $activity->cmid, $client);

        if (!$fetched->success) {
            $result->add_failed($activity->name, $activity->modname, $activity->cmid, $fetched->errorkey);

            return null;
        }

        $payload = $fetched->payload;
        $handler = handler_registry::get($payload->modname);

        if ($handler === null) {
            $result->add_failed($activity->name, $activity->modname, $activity->cmid, 'errorunsupportedtype');

            return null;
        }

        $problem = $handler->check_permission($course)
            ?? $handler->check_payload($payload)
            ?? $handler->check_destination($course, $payload);

        if ($problem !== null) {
            $result->add_failed(
                $activity->name,
                $activity->modname,
                $activity->cmid,
                $problem,
                self::failure_notes_for($handler, $payload, $problem)
            );

            return null;
        }

        $cm = null;

        try {
            $cm = $handler->create_from_remote_data($course, $payload, $idnumber);

            // Files can only be written once the activity exists, because a file
            // area is addressed by the module's context id.
            if ($payload->has_files()) {
                file_sync::copy_files($cm, $handler, $payload, $record->remoteurl, $token, $client);
            }

            // Anything an activity can only finish once its files are here.
            $handler->post_files($cm, $payload);
        } catch (\Throwable $e) {
            diagnostics::message('block_coursesync: could not create ' . $payload->modname . ' from remote cmid '
                . $activity->cmid . ': ' . $e->getMessage());

            // An activity whose files did not arrive is worse than no activity
            // at all, because the next run would see it as already synced and
            // never fix it. Take it back out - including one the handler threw
            // partway through making, and so never returned.
            $partial = (int) ($cm->id ?? $handler->created_cmid());

            if ($partial > 0) {
                self::remove_partial($partial, $payload->modname);
            }

            $reason = $e instanceof \moodle_exception && get_string_manager()
                ->string_exists($e->errorcode, 'block_coursesync')
                ? $e->errorcode
                : 'errorcreatefailed';

            $result->add_failed(
                $activity->name,
                $activity->modname,
                $activity->cmid,
                $reason,
                self::failure_notes_for($handler, $payload, $reason)
            );

            return null;
        }

        return [$cm, $payload, $handler];
    }

    /**
     * What a teacher should be told about one copied activity.
     *
     * @param activity_handler $handler
     * @param activity_payload $payload
     * @param \stdClass $course where it was copied to
     * @return array
     */
    protected static function notes_for(activity_handler $handler, activity_payload $payload, \stdClass $course): array {
        $notes = [];

        // It sits in a subsection on the other site that is not in this
        // course, so it went in the section that subsection is in.
        if ($payload->subsectioncmid > 0 && activity_handler::local_subsection_section($course, $payload) === null) {
            $notes[] = 'syncsubsectionmissing';
        }

        if ($payload->references_files()) {
            // Named, so a teacher knows which pictures to put back by hand.
            // (Runs from before files embedded in text were copied recorded
            // the plain syncfilewarning, which their history still shows.)
            $notes[] = ['syncfilesmissing', implode(', ', $payload->missing_files())];
        }

        return array_merge($notes, self::handler_notes($handler, $payload));
    }

    /**
     * What the handler has to say about an activity it has just copied.
     *
     * Asked when the activity is already here, so a failure to answer must not
     * turn the copy into a failure. The teacher is told to check it instead.
     *
     * @param activity_handler $handler
     * @param activity_payload $payload
     * @param bool $scale whether a dropped grading scale is worth asking about
     * @return array
     */
    protected static function handler_notes(activity_handler $handler, activity_payload $payload, bool $scale = true): array {
        $notes = [];

        try {
            if ($scale && $handler->lost_scale($payload)) {
                $notes[] = 'syncscaledropped';
            }

            // Whatever this type in particular could not bring across.
            foreach ($handler->notes($payload) as $note) {
                $notes[] = $note;
            }
        } catch (\Throwable $e) {
            diagnostics::message('block_coursesync: could not get the notes for remote cmid ' . $payload->cmid . ': '
                . $e->getMessage());

            $notes[] = 'syncnotesfailed';
        }

        return $notes;
    }

    /**
     * What the handler can add to a refusal. It never replaces the reason.
     *
     * @param activity_handler $handler
     * @param activity_payload $payload
     * @param string $reason the language string identifier the activity failed with
     * @return array
     */
    protected static function failure_notes_for(activity_handler $handler, activity_payload $payload, string $reason): array {
        try {
            return $handler->failure_notes($payload, $reason);
        } catch (\Throwable $e) {
            diagnostics::message('block_coursesync: could not explain the failure of remote cmid ' . $payload->cmid . ': '
                . $e->getMessage());

            return [];
        }
    }

    /**
     * Undo a half-finished activity.
     *
     * @param int $cmid the course module that was created
     * @param string $modname
     * @return void
     */
    protected static function remove_partial(int $cmid, string $modname): void {
        try {
            local\course_modules::discard($cmid);
        } catch (\Throwable $e) {
            diagnostics::message(
                'block_coursesync: could not clean up a failed ' . $modname . ': ' . $e->getMessage()
            );
        }
    }
}
