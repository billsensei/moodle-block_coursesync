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
use core\clock;
use core\di;

/**
 * A block's automatic sync: copy what is new on a timetable, as the teacher who switched it on.
 *
 * It copies only what is new, nothing more. What changed since it was copied, what clashes with something already in
 * the course, and what matches an activity here by name are left for a person, and the teacher is told they are
 * waiting - once, until the list changes. Every run is that teacher's: their account, their enrolment and their
 * permission are checked when it is queued and again when it runs, and when any fails the schedule stops and the
 * site's administrators are told, rather than carrying on as someone who no longer may.
 *
 * The scheduled task only queues. The fetching and the copying happen in the background job, as the teacher.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schedule {
    /** @var string Running on its timetable. */
    public const STATUS_ACTIVE = 'active';

    /** @var string Not running: it could not go on. The reason says why. */
    public const STATUS_STOPPED = 'stopped';

    /** @var int[] How often, in seconds, by name. */
    public const FREQUENCIES = ['hourly' => HOURSECS, 'daily' => DAYSECS, 'weekly' => WEEKSECS];

    /**
     * Has the site's administrator allowed automatic syncs?
     *
     * @return bool
     */
    public static function site_allows(): bool {
        return (bool) get_config('block_coursesync', 'allowscheduledsync');
    }

    /**
     * The schedule of a block, if it has one.
     *
     * @param int $blockinstanceid
     * @return \stdClass|null
     */
    public static function get(int $blockinstanceid): ?\stdClass {
        global $DB;

        $row = $DB->get_record('block_coursesync_schedule', ['blockinstanceid' => $blockinstanceid]);

        return $row ?: null;
    }

    /**
     * Switch a block's automatic sync on, as one teacher, or change how often it runs or who it runs as.
     *
     * @param int $blockinstanceid
     * @param int $courseid
     * @param int $userid the teacher whose permissions every run uses
     * @param string $frequency a key of FREQUENCIES
     * @param int|null $runtime daily and weekly: minutes after midnight to run at; null keeps the older timetable of
     *        running every day or week since the last run
     * @param int|null $runday weekly: the day to run on, 0 (Sunday) to 6
     * @param string|null $timezone the time zone the day and time are in; the teacher's own when empty
     * @return \stdClass
     */
    public static function enable(
        int $blockinstanceid,
        int $courseid,
        int $userid,
        string $frequency,
        ?int $runtime = null,
        ?int $runday = null,
        ?string $timezone = null
    ): \stdClass {
        global $DB;

        if (!isset(self::FREQUENCIES[$frequency])) {
            throw new \coding_exception('Not a frequency: ' . $frequency);
        }

        $now = di::get(clock::class)->time();
        $nextrun = 0;

        if ($frequency === 'hourly') {
            // An hour has no time of day.
            $runtime = null;
            $runday = null;
            $timezone = null;
        } else if ($runtime !== null) {
            if ($runtime < 0 || $runtime >= DAYSECS / MINSECS) {
                throw new \coding_exception('Not a time of day: ' . $runtime);
            }

            if ($frequency === 'weekly' && ($runday === null || $runday < 0 || $runday > 6)) {
                throw new \coding_exception('Not a day of the week: ' . var_export($runday, true));
            }

            if ($frequency === 'daily') {
                $runday = null;
            }

            $timezone = $timezone ?: \core_date::get_user_timezone(\core_user::get_user($userid));

            if (!in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
                throw new \coding_exception('Not a time zone: ' . $timezone);
            }

            // The first run is the next time that day and time comes round, not one already past today.
            $nextrun = self::next_occurrence($frequency, $runday, $runtime, $timezone, $now);
        } else {
            $runday = null;
            $timezone = null;
        }

        $fixed = [
            'runday' => $runday,
            'runtime' => $runtime,
            'timezone' => $timezone,
            'nextrun' => $nextrun,
        ];
        $row = self::get($blockinstanceid);

        if ($row) {
            $row->courseid = $courseid;
            $row->userid = $userid;
            $row->frequency = $frequency;

            foreach ($fixed as $name => $value) {
                $row->$name = $value;
            }

            $row->status = self::STATUS_ACTIVE;
            $row->stopreason = null;
            $row->lasterror = null;
            $row->timemodified = $now;
            $DB->update_record('block_coursesync_schedule', $row);

            return $row;
        }

        $row = (object) ([
            'blockinstanceid' => $blockinstanceid,
            'courseid' => $courseid,
            'userid' => $userid,
            'frequency' => $frequency,
            'status' => self::STATUS_ACTIVE,
            'lastrun' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ] + $fixed);
        $row->id = $DB->insert_record('block_coursesync_schedule', $row);

        return $row;
    }

    /**
     * Switch a block's automatic sync off.
     *
     * @param int $blockinstanceid
     * @return void
     */
    public static function disable(int $blockinstanceid): void {
        global $DB;

        $DB->delete_records('block_coursesync_schedule', ['blockinstanceid' => $blockinstanceid]);
    }

    /**
     * Does this one run at a set time of day, rather than every so often since its last run?
     *
     * @param \stdClass $schedule
     * @return bool
     */
    public static function has_set_time(\stdClass $schedule): bool {
        return isset($schedule->runtime) && $schedule->frequency !== 'hourly';
    }

    /**
     * The first time after a moment that a day and time of day comes round, in a time zone.
     *
     * Worked out on the calendar in that zone, not by adding a day's seconds, so that it stays at the same hour on
     * the clock when the clocks change. A time that does not exist that day (the hour skipped in spring) is run an hour
     * later; one that happens twice (autumn) is run once.
     *
     * @param string $frequency daily or weekly
     * @param int|null $runday weekly: 0 (Sunday) to 6
     * @param int $runtime minutes after midnight
     * @param string $timezone a time zone name
     * @param int $after a timestamp; the answer is later than this
     * @return int a timestamp
     */
    public static function next_occurrence(string $frequency, ?int $runday, int $runtime, string $timezone, int $after): int {
        $local = (new \DateTimeImmutable('@' . $after))->setTimezone(new \DateTimeZone($timezone));
        $hour = intdiv($runtime, 60);
        $minute = $runtime % 60;

        for ($days = 0; $days <= 7; $days++) {
            $candidate = $local->modify('+' . $days . ' day')->setTime($hour, $minute);

            if ($candidate->getTimestamp() > $after && ($frequency !== 'weekly' || (int) $candidate->format('w') === $runday)) {
                return $candidate->getTimestamp();
            }
        }

        throw new \coding_exception('No next time found for ' . $frequency);
    }

    /**
     * Is it time to run this one again?
     *
     * @param \stdClass $schedule
     * @return bool
     */
    public static function is_due(\stdClass $schedule): bool {
        if (self::has_set_time($schedule)) {
            return $schedule->status === self::STATUS_ACTIVE
                && (int) $schedule->nextrun > 0
                && (int) $schedule->nextrun <= di::get(clock::class)->time();
        }

        $interval = self::FREQUENCIES[$schedule->frequency] ?? DAYSECS;

        return $schedule->status === self::STATUS_ACTIVE
            && (int) $schedule->lastrun + $interval <= di::get(clock::class)->time();
    }

    /**
     * When it will next be queued, or 0 if it will not be.
     *
     * @param \stdClass $schedule
     * @return int
     */
    public static function next_run(\stdClass $schedule): int {
        if ($schedule->status !== self::STATUS_ACTIVE) {
            return 0;
        }

        if (self::has_set_time($schedule)) {
            return (int) $schedule->nextrun;
        }

        return max((int) $schedule->lastrun + (self::FREQUENCIES[$schedule->frequency] ?? DAYSECS), 0);
    }

    /**
     * Why the teacher can no longer run this, if they cannot.
     *
     * The account, the block and course, enrolment in the course (an administrator needs none) and the sync
     * permission there.
     *
     * @param \stdClass $schedule
     * @return string|null a language string identifier for the reason, or null if all is well
     */
    public static function problem(\stdClass $schedule): ?string {
        global $DB;

        $user = \core_user::get_user($schedule->userid);

        if (!$user || !job::user_can_run((int) $schedule->userid)) {
            return 'schedulestopuser';
        }

        $block = $DB->get_record('block_instances', ['id' => $schedule->blockinstanceid, 'blockname' => 'coursesync']);
        $course = $DB->get_record('course', ['id' => $schedule->courseid]);

        if (!$block || !$course) {
            return 'schedulestopblock';
        }

        $blockcontext = \context_block::instance($block->id, IGNORE_MISSING);

        if (!$blockcontext || $blockcontext->get_course_context(false)->instanceid != $course->id) {
            return 'schedulestopblock';
        }

        $context = \context_course::instance($course->id);

        if (!is_siteadmin($user) && !is_enrolled($context, $user, '', true)) {
            return 'schedulestopenrol';
        }

        if (!has_capability('block/coursesync:sync', $context, $user)) {
            return 'schedulestopcapability';
        }

        return null;
    }

    /**
     * Queue a run for every automatic sync that is due. What the scheduled task does.
     *
     * One block's trouble never stops the next block's run.
     *
     * @return int how many runs were queued
     */
    public static function tick(): int {
        global $DB;

        if (!self::site_allows()) {
            return 0;
        }

        $queued = 0;

        foreach ($DB->get_records('block_coursesync_schedule', ['status' => self::STATUS_ACTIVE], 'id') as $schedule) {
            try {
                if (!self::is_due($schedule)) {
                    continue;
                }

                // A run is waiting or running: leave this tick, and the last-run time, as they are.
                if (job::active_for((int) $schedule->blockinstanceid)) {
                    continue;
                }

                $reason = self::problem($schedule);

                if ($reason !== null) {
                    self::stop($schedule, $reason);

                    continue;
                }

                $job = job::queue_scheduled(
                    (int) $schedule->blockinstanceid,
                    (int) $schedule->courseid,
                    (int) $schedule->userid
                );

                if ($job) {
                    $now = di::get(clock::class)->time();
                    $DB->set_field('block_coursesync_schedule', 'lastrun', $now, ['id' => $schedule->id]);

                    if (self::has_set_time($schedule)) {
                        // From now, not from when it was due: after a long stop it runs once, not once for each missed time.
                        $DB->set_field('block_coursesync_schedule', 'nextrun', self::next_occurrence(
                            $schedule->frequency,
                            isset($schedule->runday) ? (int) $schedule->runday : null,
                            (int) $schedule->runtime,
                            $schedule->timezone,
                            $now
                        ), ['id' => $schedule->id]);
                    }

                    $queued++;
                }
            } catch (\Throwable $e) {
                diagnostics::message('block_coursesync: automatic sync of block ' . $schedule->blockinstanceid . ' failed: '
                    . $e->getMessage());
            }
        }

        return $queued;
    }

    /**
     * Stop an automatic sync that cannot go on, and tell the administrators. Once: a stopped one is not stopped again.
     *
     * @param \stdClass $schedule
     * @param string $reason a language string identifier
     * @return void
     */
    public static function stop(\stdClass $schedule, string $reason): void {
        global $DB;

        $current = $DB->get_record('block_coursesync_schedule', ['id' => $schedule->id]);

        if (!$current || $current->status !== self::STATUS_ACTIVE) {
            return;
        }

        $DB->update_record('block_coursesync_schedule', (object) [
            'id' => $schedule->id,
            'status' => self::STATUS_STOPPED,
            'stopreason' => $reason,
            'timemodified' => di::get(clock::class)->time(),
        ]);

        $course = $DB->get_record('course', ['id' => $schedule->courseid]);
        $teacher = \core_user::get_user($schedule->userid);

        foreach (get_admins() as $admin) {
            $a = (object) [
                'course' => $course
                    ? format_string($course->fullname, true, ['context' => \context_course::instance($course->id)])
                    : '#' . $schedule->courseid,
                'teacher' => $teacher ? fullname($teacher) : '#' . $schedule->userid,
                'reason' => (new \lang_string($reason, 'block_coursesync', null, $admin->lang))->out(),
            ];
            self::send(
                $admin,
                'schedulestopped',
                'schedulestoppedsubject',
                'schedulestoppedbody',
                $a,
                $course ? (int) $course->id : 0,
                (int) $schedule->blockinstanceid,
                'schedule.php'
            );
        }
    }

    /**
     * Tell the teacher what a finished automatic run did, if they need to know.
     *
     * When something was copied, when a run failed in a way they have not been told about, or when what waits for them
     * is not what they were last told: not otherwise, or an hourly schedule would be a nag.
     *
     * @param \stdClass $job
     * @param sync_result $result
     * @return void
     */
    public static function after_run(\stdClass $job, sync_result $result): void {
        global $DB;

        $schedule = self::get((int) $job->blockinstanceid);

        if (!$schedule || (int) $schedule->userid !== (int) $job->userid) {
            return;
        }

        $teacher = \core_user::get_user($schedule->userid);
        $course = $DB->get_record('course', ['id' => $schedule->courseid]);

        if (!$teacher || !$course) {
            return;
        }

        $a = (object) [
            'course' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
            'copied' => $result->count('created'),
            'flagged' => $result->count('conflict') + $result->count('failed'),
            'waiting' => count($result->waiting),
        ];

        if (!$result->success) {
            if ($result->errorkey !== $schedule->lasterror) {
                $DB->set_field('block_coursesync_schedule', 'lasterror', $result->errorkey, ['id' => $schedule->id]);
                $a->reason = (new \lang_string($result->errorkey, 'block_coursesync', null, $teacher->lang))->out();
                self::send(
                    $teacher,
                    'scheduledsync',
                    'schedulefailedsubject',
                    'schedulefailedbody',
                    $a,
                    (int) $course->id,
                    (int) $schedule->blockinstanceid,
                    'schedule.php'
                );
            }

            return;
        }

        $waiting = array_unique($result->waiting);
        sort($waiting);
        $hash = $waiting ? sha1(implode(',', $waiting)) : null;
        $changed = $hash !== $schedule->lastwaiting;

        $DB->update_record('block_coursesync_schedule', (object) [
            'id' => $schedule->id,
            'lasterror' => null,
            'lastwaiting' => $hash,
        ]);

        if ($a->copied > 0 || $a->flagged > 0 || ($hash !== null && $changed)) {
            self::send(
                $teacher,
                'scheduledsync',
                'schedulesyncsubject',
                'schedulesyncbody',
                $a,
                (int) $course->id,
                (int) $schedule->blockinstanceid,
                'sync.php'
            );
        }
    }

    /**
     * What happens to a deleted person's schedules: they stop, and the administrators are told; the person is removed.
     *
     * @param int $userid
     * @return void
     */
    public static function user_deleted(int $userid): void {
        global $DB;

        foreach ($DB->get_records('block_coursesync_schedule', ['userid' => $userid]) as $schedule) {
            self::stop($schedule, 'schedulestopuser');
            // The row no longer names anyone.
            $DB->set_field('block_coursesync_schedule', 'userid', 0, ['id' => $schedule->id]);
        }
    }

    /**
     * Remove a block's schedule, when the block goes.
     *
     * @param int $blockinstanceid
     * @return void
     */
    public static function delete_for_block_instance(int $blockinstanceid): void {
        self::disable($blockinstanceid);
    }

    /**
     * Send one message, in the language of the person it is for.
     *
     * @param \stdClass $to
     * @param string $provider
     * @param string $subjectkey
     * @param string $bodykey
     * @param \stdClass $a placeholders
     * @param int $courseid
     * @param int $blockinstanceid the block the message is about
     * @param string $page the page under /blocks/coursesync/ to link to
     * @return void
     */
    protected static function send(
        \stdClass $to,
        string $provider,
        string $subjectkey,
        string $bodykey,
        \stdClass $a,
        int $courseid,
        int $blockinstanceid,
        string $page
    ): void {
        $message = new \core\message\message();
        $message->component = 'block_coursesync';
        $message->name = $provider;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $to;
        $message->subject = (new \lang_string($subjectkey, 'block_coursesync', $a, $to->lang))->out();
        $message->fullmessage = (new \lang_string($bodykey, 'block_coursesync', $a, $to->lang))->out();
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->courseid = $courseid ?: SITEID;

        if ($courseid) {
            $message->contexturl = (new \moodle_url('/blocks/coursesync/' . $page, [
                'instanceid' => $blockinstanceid,
                'courseid' => $courseid,
            ]))->out(false);
            $message->contexturlname = get_string($page === 'sync.php' ? 'synctitle' : 'scheduletitle', 'block_coursesync');
        }

        message_send($message);
    }
}
