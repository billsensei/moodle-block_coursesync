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
use block_coursesync\local\progress;
use core\http_client;

/**
 * A sync that runs in the background instead of inside the web page.
 *
 * A sync can take longer than a web request is allowed, and holds the
 * teacher's session while it does. With this switched on, the page records what
 * was ticked, queues an ad hoc task, and shows progress; Moodle's cron runs it
 * as the teacher who asked, with the same checks and the same lock as a run in
 * the page.
 *
 * Three things matter more than speed. A run is never repeated: the task is
 * allowed one attempt, and whatever goes wrong is recorded rather than thrown,
 * because a repeat would act on the ticks again - replacing the copy the first
 * attempt just made. Only one job is waiting or running for a block at a time.
 * And nothing is queued when cron does not seem to be running, so a page never
 * promises a run that nobody will start.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class job {
    /** @var string Waiting for cron to pick it up. */
    public const STATUS_QUEUED = 'queued';

    /** @var string Being run now. */
    public const STATUS_RUNNING = 'running';

    /** @var string Finished: the history row says how it went. */
    public const STATUS_DONE = 'done';

    /** @var string Never ran, or did not finish; the error key says why. */
    public const STATUS_FAILED = 'failed';

    /** @var string A copy of activities from the other site. The kinds are the history's, so the two cannot drift apart. */
    public const KIND_ACTIVITIES = history::KIND_ACTIVITIES;

    /** @var int How recently cron must have started for a job to be queued. */
    public const CRON_FRESH = 600;

    /** @var int How long a job may wait before the page offers to give up on it. */
    public const WAIT_LONG = 600;

    /** @var int Finished jobs kept for each block. */
    public const KEEP = 10;

    /** @var http_client|null A stand-in for the source site, set only by tests. */
    protected static ?http_client $testclient = null;

    /** @var callable|null Something to do just before a run starts, set only by tests. */
    protected static $testbeforerun = null;

    /**
     * Have jobs talk to a stand-in for the source site. Tests only.
     *
     * @param http_client|null $client
     * @param callable|null $beforerun called just before the run, so a test can make it fail
     * @return void
     */
    public static function use_client_for_tests(?http_client $client, ?callable $beforerun = null): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('Only tests may replace the client a job uses.');
        }

        self::$testclient = $client;
        self::$testbeforerun = $beforerun;
    }

    /**
     * Does Moodle's cron seem to be running?
     *
     * @return bool
     */
    public static function cron_alive(): bool {
        return (int) get_config('tool_task', 'lastcronstart') > time() - self::CRON_FRESH;
    }

    /**
     * Should a sync be run in the background right now?
     *
     * Both the site switch and a running cron: a queued job on a site whose cron
     * is not running would simply never happen.
     *
     * @return bool
     */
    public static function available(): bool {
        return (bool) get_config('block_coursesync', 'runinbackground') && self::cron_alive();
    }

    /**
     * One job of a block.
     *
     * @param int $id
     * @return \stdClass|null
     */
    public static function get(int $id): ?\stdClass {
        global $DB;

        $job = $DB->get_record('block_coursesync_job', ['id' => $id]);

        return $job ?: null;
    }

    /**
     * Is a running job older than any run is allowed to be?
     *
     * A worker that was killed leaves its job saying it is running, for ever.
     *
     * @param \stdClass $job
     * @return bool
     */
    public static function is_stale(\stdClass $job): bool {
        return $job->status === self::STATUS_RUNNING && (int) $job->timestarted < time() - syncer::LOCK_LIFETIME;
    }

    /**
     * The job that is waiting or running for a block, if there is one.
     *
     * A stale one does not count: the person is offered a new run.
     *
     * @param int $blockinstanceid
     * @return \stdClass|null
     */
    public static function active_for(int $blockinstanceid): ?\stdClass {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal([self::STATUS_QUEUED, self::STATUS_RUNNING], SQL_PARAMS_NAMED);
        $params['blockinstanceid'] = $blockinstanceid;
        $jobs = $DB->get_records_select(
            'block_coursesync_job',
            "blockinstanceid = :blockinstanceid AND status {$insql}",
            $params,
            'id DESC'
        );

        foreach ($jobs as $job) {
            // Core's cron cancels, without running it, a task whose user has been suspended or deleted since: the job
            // would wait for ever, and hold up every later run of the block.
            if ($job->status === self::STATUS_QUEUED && !self::user_can_run((int) $job->userid)) {
                $scheduled = self::is_scheduled($job);
                self::finish($job, self::STATUS_FAILED, 0, 'errorjobuser');

                // A schedule's teacher who can no longer be run as ends the schedule.
                if ($scheduled && ($schedule = schedule::get((int) $job->blockinstanceid))) {
                    schedule::stop($schedule, 'schedulestopuser');
                }

                continue;
            }

            if (!self::is_stale($job)) {
                return $job;
            }
        }

        return null;
    }

    /**
     * Can cron still run something as this person? Core refuses a user who is deleted, suspended or not confirmed.
     *
     * @param int $userid
     * @return bool
     */
    public static function user_can_run(int $userid): bool {
        $user = \core_user::get_user($userid);

        if (!$user) {
            return false;
        }

        try {
            \core_user::require_active_user($user, true, true);
        } catch (\moodle_exception $e) {
            return false;
        }

        return true;
    }

    /**
     * Was this job queued by an automatic sync, not by a person's click?
     *
     * @param \stdClass $job
     * @return bool
     */
    public static function is_scheduled(\stdClass $job): bool {
        $params = json_decode((string) $job->params, true);

        return is_array($params) && !empty($params['scheduled']);
    }

    /**
     * Queue an automatic run: copy what is new, as the teacher who switched the schedule on.
     *
     * @param int $blockinstanceid
     * @param int $courseid
     * @param int $userid
     * @return \stdClass|null the job; null when one is already waiting or running for this block
     */
    public static function queue_scheduled(int $blockinstanceid, int $courseid, int $userid): ?\stdClass {
        return self::queue(self::KIND_ACTIVITIES, $blockinstanceid, $courseid, $userid, ['scheduled' => true]);
    }

    /**
     * The permission a person needs, in the course, to run this kind of job.
     *
     * @param string $kind
     * @return string
     */
    public static function capability_for(string $kind): string {
        return match ($kind) {
            history::KIND_GRADES => 'block/coursesync:pullgrades',
            history::KIND_SUBMISSIONS => 'block/coursesync:pullsubmissions',
            history::KIND_MARKS => 'block/coursesync:pullmarks',
            default => 'block/coursesync:sync',
        };
    }

    /**
     * Queue a copy of activities, for the signed-in person.
     *
     * @param int $blockinstanceid
     * @param int $courseid
     * @param int $userid who asked, and who it will run as
     * @param int[]|null $only the remote course module ids ticked; null means everything
     * @param int[] $questionsonly quizzes whose questions alone were ticked
     * @param bool $updatesections whether sections already here are to be brought into line
     * @param int $newsitems a copied course's number of announcements, set when the run ends clean
     * @return \stdClass|null the job; null when one is already waiting or running for this block
     */
    public static function queue_activities(
        int $blockinstanceid,
        int $courseid,
        int $userid,
        ?array $only,
        array $questionsonly,
        bool $updatesections,
        int $newsitems = 0
    ): ?\stdClass {
        return self::queue(self::KIND_ACTIVITIES, $blockinstanceid, $courseid, $userid, [
            'only' => $only === null ? null : array_map('intval', $only),
            'questionsonly' => array_map('intval', $questionsonly),
            'updatesections' => $updatesections,
        ] + ($newsitems > 0 ? ['newsitems' => $newsitems] : []));
    }

    /**
     * Queue a pull of grades, submissions or marks, for the signed-in person.
     *
     * What was ticked is kept as the page sent it and turned into the map the pull wants when it runs, so "everything"
     * (null, grades only) and "nothing" (an empty list, which is never queued) stay different things.
     *
     * @param string $kind history::KIND_GRADES, KIND_SUBMISSIONS or KIND_MARKS
     * @param int $blockinstanceid
     * @param int $courseid
     * @param int $userid who asked, and who it will run as
     * @param string[]|null $picked the ticked keys; null means everything
     * @param string[] $pickedfiles the ticked file keys (submissions)
     * @param bool $allattempts whether every attempt was asked for
     * @return \stdClass|null the job; null when one is already waiting or running for this block
     */
    public static function queue_pull(
        string $kind,
        int $blockinstanceid,
        int $courseid,
        int $userid,
        ?array $picked,
        array $pickedfiles,
        bool $allattempts
    ): ?\stdClass {
        if (!in_array($kind, [history::KIND_GRADES, history::KIND_SUBMISSIONS, history::KIND_MARKS], true)) {
            throw new \coding_exception('Not a kind of pull: ' . $kind);
        }

        if ($picked !== null && $picked === []) {
            throw new \coding_exception('An empty choice is never queued.');
        }

        // Only grades take "everything" as no choice at all; the other two pages always say what was ticked.
        if ($picked === null && $kind !== history::KIND_GRADES) {
            throw new \coding_exception('A choice is needed for ' . $kind);
        }

        return self::queue($kind, $blockinstanceid, $courseid, $userid, [
            'picked' => $picked === null ? null : array_values(array_map('strval', $picked)),
            'pickedfiles' => array_values(array_map('strval', $pickedfiles)),
            'allattempts' => $allattempts,
        ]);
    }

    /**
     * Go to the job page after asking for a run: the new job, or the one that is already waiting.
     *
     * Never runs anything in the page. Called before any output.
     *
     * @param \stdClass|null $queued what queueing returned
     * @param int $blockinstanceid
     * @param \moodle_url $backto where to go if there is nothing to show
     * @return void
     */
    public static function go_to(?\stdClass $queued, int $blockinstanceid, \moodle_url $backto): void {
        $job = $queued ?? self::active_for($blockinstanceid);

        redirect($job ? new \moodle_url('/blocks/coursesync/job.php', ['id' => $job->id]) : $backto);
    }

    /**
     * Queue a job of any kind.
     *
     * @param string $kind
     * @param int $blockinstanceid
     * @param int $courseid
     * @param int $userid
     * @param array $params
     * @return \stdClass|null
     */
    protected static function queue(string $kind, int $blockinstanceid, int $courseid, int $userid, array $params): ?\stdClass {
        global $DB;

        // Two clicks at once must not queue two runs of the same ticks.
        $lock = \core\lock\lock_config::get_lock_factory('block_coursesync')->get_lock('job-queue-' . $blockinstanceid, 5);

        if (!$lock) {
            return null;
        }

        try {
            if (self::active_for($blockinstanceid)) {
                return null;
            }

            $id = $DB->insert_record('block_coursesync_job', (object) [
                'blockinstanceid' => $blockinstanceid,
                'courseid' => $courseid,
                'userid' => $userid,
                'kind' => $kind,
                'status' => self::STATUS_QUEUED,
                'params' => json_encode($params),
                'timecreated' => time(),
            ]);

            $task = new task\run_job();
            $task->set_custom_data(['jobid' => $id]);
            $task->set_userid($userid);
            // One attempt. A second would act on the same ticks again.
            $task->set_attempts_available(1);

            try {
                \core\task\manager::queue_adhoc_task($task);
            } catch (\Throwable $e) {
                $DB->delete_records('block_coursesync_job', ['id' => $id]);

                throw $e;
            }

            self::prune($blockinstanceid);

            return self::get($id);
        } finally {
            $lock->release();
        }
    }

    /**
     * Run a queued job, as the person who asked, if it should still run.
     *
     * Never throws. Whatever goes wrong is written on the job, because the
     * task system would run it again, and a sync must not run twice.
     *
     * @param int $jobid
     * @param http_client|null $client injected only by tests
     * @return void
     */
    public static function run(int $jobid, ?http_client $client = null): void {
        global $DB;

        $lock = \core\lock\lock_config::get_lock_factory('block_coursesync')
            ->get_lock('job-' . $jobid, 0, syncer::LOCK_LIFETIME);

        if (!$lock) {
            return;
        }

        try {
            $job = self::get($jobid);

            // Gone with its block, or taken by someone else, or cancelled.
            if (!$job || $job->status !== self::STATUS_QUEUED) {
                return;
            }

            $refusal = self::refusal($job);

            if ($refusal !== null) {
                $scheduled = self::is_scheduled($job);
                self::finish($job, self::STATUS_FAILED, 0, $refusal);

                // An automatic run that may not go ahead ends the schedule, and the administrators are told. The one
                // that is merely out of date - turned off or handed to someone else - does not.
                if ($scheduled && $refusal !== 'errorjobschedule' && ($schedule = schedule::get((int) $job->blockinstanceid))) {
                    schedule::stop($schedule, match ($refusal) {
                        'errorjobblock' => 'schedulestopblock',
                        'errorjobcapability' => 'schedulestopcapability',
                        'errorjobenrol' => 'schedulestopenrol',
                        default => 'schedulestopuser',
                    });
                }

                return;
            }

            $DB->update_record('block_coursesync_job', (object) [
                'id' => $job->id,
                'status' => self::STATUS_RUNNING,
                'timestarted' => time(),
            ]);

            self::run_job($job, $client);
        } catch (\Throwable $e) {
            diagnostics::message('block_coursesync: background job ' . $jobid . ' failed: ' . $e->getMessage());

            if (!empty($job)) {
                self::finish($job, self::STATUS_FAILED, 0, 'errorjobcrashed');
            }
        } finally {
            progress::listen(null);
            $lock->release();
        }
    }

    /**
     * Why this job must not run, if it must not.
     *
     * Checked when it runs, not when it was asked for: the person may have left
     * the course, lost the permission or been removed since.
     *
     * @param \stdClass $job
     * @return string|null a language string identifier, or null if it may run
     */
    protected static function refusal(\stdClass $job): ?string {
        global $DB, $USER;

        $user = \core_user::get_user($job->userid);

        if (!$user || !self::user_can_run((int) $job->userid)) {
            return 'errorjobuser';
        }

        // The task system sets the user up. If it did not, or set up someone
        // else, this does not run as a person it was not asked by.
        if ((int) $USER->id !== (int) $job->userid) {
            return 'errorjobuser';
        }

        $block = $DB->get_record('block_instances', ['id' => $job->blockinstanceid, 'blockname' => 'coursesync']);
        $course = $DB->get_record('course', ['id' => $job->courseid]);

        if (!$block || !$course) {
            return 'errorjobblock';
        }

        $blockcontext = \context_block::instance($block->id, IGNORE_MISSING);

        if (!$blockcontext || $blockcontext->get_course_context(false)->instanceid != $course->id) {
            return 'errorjobblock';
        }

        if (!has_capability(self::capability_for($job->kind), \context_course::instance($course->id), $user)) {
            return 'errorjobcapability';
        }

        if (self::is_scheduled($job)) {
            // Still the schedule it was queued for, run by the person it was queued for, and that person still in the
            // course: a teacher who left has no business running anything there.
            $schedule = schedule::get((int) $job->blockinstanceid);

            if (!$schedule || $schedule->status !== schedule::STATUS_ACTIVE || (int) $schedule->userid !== (int) $job->userid) {
                return 'errorjobschedule';
            }

            if (!is_siteadmin($user) && !is_enrolled(\context_course::instance($course->id), $user, '', true)) {
                return 'errorjobenrol';
            }
        }

        return null;
    }

    /**
     * Do the sync the job stands for.
     *
     * @param \stdClass $job
     * @param http_client|null $client
     * @return void
     */
    protected static function run_job(\stdClass $job, ?http_client $client): void {
        raise_memory_limit(MEMORY_EXTRA);

        $client ??= self::$testclient;

        if (self::$testbeforerun !== null) {
            (self::$testbeforerun)();
        }

        $params = json_decode((string) $job->params, true) ?: [];

        progress::listen(function (int $done, int $total, string $name) use ($job): void {
            global $DB;

            $DB->update_record('block_coursesync_job', (object) [
                'id' => $job->id,
                'progressdone' => $done,
                'progresstotal' => $total,
                'progressname' => \core_text::substr($name, 0, 255),
            ]);
        });

        $blockid = (int) $job->blockinstanceid;
        $courseid = (int) $job->courseid;

        if ($job->kind === self::KIND_ACTIVITIES && !empty($params['scheduled'])) {
            // Everything the source has, held to what is new inside the run's lock; nothing linked, updated or marked.
            $result = syncer::run($blockid, $courseid, true, $client, null, [], false, true);
            schedule::after_run($job, $result);

            if (!$result->runid) {
                // Nothing new, or the run could not even start: the job has nothing to show. A failed run has its history row.
                self::forget($job);

                return;
            }

            self::finish($job, self::STATUS_DONE, (int) $result->runid, null);

            return;
        }

        if ($job->kind === self::KIND_ACTIVITIES) {
            $only = isset($params['only']) && is_array($params['only']) ? array_map('intval', $params['only']) : null;
            $questionsonly = array_map('intval', (array) ($params['questionsonly'] ?? []));
            $result = syncer::run($blockid, $courseid, true, $client, $only, $questionsonly, !empty($params['updatesections']));

            if (!empty($params['newsitems']) && $result->is_clean()) {
                course_copy::finish_announcements($courseid, (int) $params['newsitems']);
            }

            // The history row says how it went, whether or not it worked.
            self::finish($job, self::STATUS_DONE, (int) $result->runid, null);

            return;
        }

        $picked = isset($params['picked']) && is_array($params['picked']) ? array_fill_keys($params['picked'], true) : null;
        $files = array_fill_keys((array) ($params['pickedfiles'] ?? []), true);
        $every = !empty($params['allattempts']);

        $result = match ($job->kind) {
            history::KIND_GRADES => grade_pull::run($blockid, $courseid, $client, $picked),
            history::KIND_MARKS => marks_pull::run($blockid, $courseid, $client, null, $every, $picked ?? []),
            history::KIND_SUBMISSIONS => submission_pull::run($blockid, $courseid, $client, null, $every, $picked ?? [], $files),
            default => throw new \coding_exception('Unknown kind of job: ' . $job->kind),
        };

        // A pull that was never allowed to begin (switched off, or the teacher lost the right since) has no history
        // row: the job says why instead.
        if (!$result->success && !$result->runid) {
            self::finish($job, self::STATUS_FAILED, 0, $result->errorkey);

            return;
        }

        self::finish($job, self::STATUS_DONE, (int) $result->runid, null);
    }

    /**
     * Give up on a job that has not started, or whose worker has gone.
     *
     * @param int $jobid
     * @return bool whether it was cancelled
     */
    public static function cancel(int $jobid): bool {
        $lock = \core\lock\lock_config::get_lock_factory('block_coursesync')->get_lock('job-' . $jobid, 0);

        if (!$lock) {
            return false;
        }

        try {
            $job = self::get($jobid);

            if (!$job) {
                return false;
            }

            if ($job->status === self::STATUS_QUEUED) {
                self::finish($job, self::STATUS_FAILED, 0, 'errorjobcancelled');

                return true;
            }

            if (self::is_stale($job)) {
                self::finish($job, self::STATUS_FAILED, 0, 'errorjobstopped');

                return true;
            }

            return false;
        } finally {
            $lock->release();
        }
    }

    /**
     * Write how a job ended.
     *
     * @param \stdClass $job
     * @param string $status
     * @param int $runid the history row, when there is one
     * @param string|null $errorkey
     * @return void
     */
    protected static function finish(\stdClass $job, string $status, int $runid, ?string $errorkey): void {
        global $DB;

        $DB->update_record('block_coursesync_job', (object) [
            'id' => $job->id,
            'status' => $status,
            'runid' => $runid,
            'errorkey' => $errorkey,
            // What was ticked can name students: it is kept only while the run waits to happen.
            'params' => null,
            'timefinished' => time(),
        ]);
    }

    /**
     * Forget the oldest finished jobs of a block.
     *
     * @param int $blockinstanceid
     * @return void
     */
    protected static function prune(int $blockinstanceid): void {
        global $DB;

        $finished = $DB->get_fieldset_select(
            'block_coursesync_job',
            'id',
            'blockinstanceid = ? AND status IN (?, ?)',
            [$blockinstanceid, self::STATUS_DONE, self::STATUS_FAILED],
            'id DESC'
        );
        $old = array_slice($finished, self::KEEP);

        if ($old) {
            $DB->delete_records_list('block_coursesync_job', 'id', $old);
        }
    }

    /**
     * Drop a job that has nothing to show: an automatic run that found nothing new.
     *
     * @param \stdClass $job
     * @return void
     */
    protected static function forget(\stdClass $job): void {
        global $DB;

        $DB->delete_records('block_coursesync_job', ['id' => $job->id]);
    }

    /**
     * Remove a block's jobs, when the block goes.
     *
     * @param int $blockinstanceid
     * @return void
     */
    public static function delete_for_block_instance(int $blockinstanceid): void {
        global $DB;

        $DB->delete_records('block_coursesync_job', ['blockinstanceid' => $blockinstanceid]);
    }
}
