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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the day and time of day of an automatic sync.
 *
 * What is pinned: the next time is found on the calendar in the teacher's time zone, so it stays at the same hour on
 * the clock when the clocks change; a schedule that has just been saved does not run for a time already past today;
 * a site that was down for days runs it once, not once for every time it missed; and a day or time that is not a day
 * or time is refused. A schedule saved before there was a time keeps its old timetable.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(schedule::class)]
final class schedule_time_test extends advanced_testcase {
    /** @var \stdClass The destination course. */
    protected \stdClass $course;

    /** @var \stdClass The teacher the schedule runs as. */
    protected \stdClass $teacher;

    /** @var int The block. */
    protected int $instanceid;

    /**
     * A mapped block in a course with a teacher who may sync, and the site allowing automatic syncs.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        set_config('allowscheduledsync', 1, 'block_coursesync');

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['numsections' => 3]);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher', ['timezone' => 'Europe/London']);
        $context = \context_course::instance($this->course->id);
        $roleid = $generator->create_role();
        assign_capability('block/coursesync:sync', CAP_ALLOW, $roleid, $context->id, true);
        $generator->role_assign($roleid, $this->teacher->id, $context->id);

        $page = new \moodle_page();
        $page->set_context($context);
        $page->set_course($this->course);
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-' . $this->course->format);
        $page->set_url('/course/view.php', ['id' => $this->course->id]);
        $page->blocks->add_region('side-pre');
        $page->blocks->load_blocks();
        $page->blocks->add_block('coursesync', 'side-pre', 0, false, 'course-view-*');
        $this->instanceid = (int) $DB->get_field('block_instances', 'id', [
            'blockname' => 'coursesync',
            'parentcontextid' => $context->id,
        ], MUST_EXIST);

        connection::set_url($this->instanceid, $this->course->id, 'https://source.example.edu');
        connection::set_token($this->instanceid, 'abcdef0123456789abcdef0123456789');
        connection::set_remote_course(
            $this->instanceid,
            'REMOTE1',
            course_result::success(42, 'REMOTE1', 'Remote Source Course', true, 1)
        );
    }

    /**
     * A moment, as a timestamp, from a date and time in a zone.
     *
     * @param string $when anything DateTime reads
     * @param string $zone
     * @return int
     */
    protected function time_at(string $when, string $zone): int {
        return (new \DateTimeImmutable($when, new \DateTimeZone($zone)))->getTimestamp();
    }

    /**
     * The next time, for a day and time that comes round in a zone.
     *
     * @return array[] [frequency, runday, runtime, zone, after, expected]
     */
    public static function occurrences(): array {
        return [
            'daily, later today' => ['daily', null, 180, 'UTC', '2026-06-10 01:00', '2026-06-10 03:00'],
            'daily, already past today' => ['daily', null, 180, 'UTC', '2026-06-10 04:00', '2026-06-11 03:00'],
            'daily, exactly at the time is not later' => ['daily', null, 180, 'UTC', '2026-06-10 03:00', '2026-06-11 03:00'],
            'midnight' => ['daily', null, 0, 'UTC', '2026-06-10 23:59', '2026-06-11 00:00'],
            'last minute of the day' => ['daily', null, 1439, 'UTC', '2026-06-10 23:58', '2026-06-10 23:59'],
            'weekly, from a Thursday to Monday' => ['weekly', 1, 180, 'UTC', '2026-06-11 14:00', '2026-06-15 03:00'],
            'weekly, Monday before the time' => ['weekly', 1, 180, 'UTC', '2026-06-15 02:59', '2026-06-15 03:00'],
            'weekly, Monday after the time' => ['weekly', 1, 180, 'UTC', '2026-06-15 03:01', '2026-06-22 03:00'],
            'weekly, Sunday is day 0' => ['weekly', 0, 600, 'UTC', '2026-06-10 12:00', '2026-06-14 10:00'],
            'weekly, Saturday is day 6' => ['weekly', 6, 600, 'UTC', '2026-06-10 12:00', '2026-06-13 10:00'],
            'a zone ahead of UTC: 03:00 in Tokyo is the day before in UTC' => [
                'daily', null, 180, 'Asia/Tokyo', '2026-06-10 04:00', '2026-06-11 03:00',
            ],
        ];
    }

    /**
     * Each of them, with the time worked out in the zone given.
     *
     * @param string $frequency
     * @param int|null $runday
     * @param int $runtime
     * @param string $zone
     * @param string $after
     * @param string $expected
     */
    #[DataProvider('occurrences')]
    public function test_the_next_time(
        string $frequency,
        ?int $runday,
        int $runtime,
        string $zone,
        string $after,
        string $expected
    ): void {
        $this->assertSame(
            $this->time_at($expected, $zone),
            schedule::next_occurrence($frequency, $runday, $runtime, $zone, $this->time_at($after, $zone))
        );
    }

    /**
     * When the clocks change the time stays the same on the clock, so the gap between runs is 23 or 25 hours.
     */
    public function test_the_clocks_changing_do_not_move_the_hour(): void {
        // Britain springs forward on 2026-03-29 and falls back on 2026-10-25.
        $springbefore = $this->time_at('2026-03-28 03:00', 'Europe/London');
        $spring = schedule::next_occurrence('daily', null, 180, 'Europe/London', $springbefore);
        $this->assertSame($this->time_at('2026-03-29 03:00', 'Europe/London'), $spring);
        $this->assertSame(23 * HOURSECS, $spring - $springbefore, 'a day is 23 hours long when the clocks go forward');

        $fallbefore = $this->time_at('2026-10-24 03:00', 'Europe/London');
        $fall = schedule::next_occurrence('daily', null, 180, 'Europe/London', $fallbefore);
        $this->assertSame($this->time_at('2026-10-25 03:00', 'Europe/London'), $fall);
        $this->assertSame(25 * HOURSECS, $fall - $fallbefore, 'and 25 when they go back');

        // The same week at the same hour, a week apart across the change.
        $week = schedule::next_occurrence('weekly', 1, 180, 'Europe/London', $this->time_at('2026-03-23 03:00', 'Europe/London'));
        $this->assertSame($this->time_at('2026-03-30 03:00', 'Europe/London'), $week);
        $this->assertSame(WEEKSECS - HOURSECS, $week - $this->time_at('2026-03-23 03:00', 'Europe/London'));
    }

    /**
     * The hour the clocks skip is run an hour later that day; the hour that happens twice, once.
     */
    public function test_a_time_that_is_skipped_or_repeated_is_run_once(): void {
        // 01:30 does not exist in London on 2026-03-29.
        $before = $this->time_at('2026-03-28 02:00', 'Europe/London');
        $skipped = schedule::next_occurrence('daily', null, 90, 'Europe/London', $before);
        $this->assertSame($this->time_at('2026-03-29 02:30', 'Europe/London'), $skipped);

        // 01:30 happens twice on 2026-10-25 (01:30 BST, then 01:30 GMT). It is run once: when it has, the next is tomorrow's.
        $first = schedule::next_occurrence('daily', null, 90, 'Europe/London', $this->time_at('2026-10-24 02:00', 'Europe/London'));
        $this->assertSame($this->time_at('2026-10-25 01:30', 'Europe/London'), $first);
        $after = schedule::next_occurrence('daily', null, 90, 'Europe/London', $first);
        $this->assertSame($this->time_at('2026-10-26 01:30', 'Europe/London'), $after);
    }

    /**
     * A schedule just saved for a time already past today waits for the next one.
     */
    public function test_a_new_schedule_does_not_run_for_a_time_already_past(): void {
        // Thursday 2026-06-11, 14:00 in London (13:00 UTC).
        $clock = $this->mock_clock_with_frozen($this->time_at('2026-06-11 14:00', 'Europe/London'));
        $row = schedule::enable($this->instanceid, (int) $this->course->id, (int) $this->teacher->id, 'weekly', 180, 1);

        $this->assertSame('Europe/London', $row->timezone, 'the teacher\'s own zone');
        $this->assertSame($this->time_at('2026-06-15 03:00', 'Europe/London'), (int) $row->nextrun);
        $this->assertSame((int) $row->nextrun, schedule::next_run($row));
        $this->assertFalse(schedule::is_due($row));
        $this->assertSame(0, schedule::tick());

        $clock->set_to($this->time_at('2026-06-15 02:59', 'Europe/London'));
        $this->assertFalse(schedule::is_due($row));
        $clock->set_to($this->time_at('2026-06-15 03:00', 'Europe/London'));
        $this->assertTrue(schedule::is_due(schedule::get($this->instanceid)));
    }

    /**
     * It runs when the time comes, and the next time is the following one, not another today.
     */
    public function test_the_task_runs_it_at_the_time_and_sets_the_next(): void {
        global $DB;

        $clock = $this->mock_clock_with_frozen($this->time_at('2026-06-10 12:00', 'Europe/London'));
        schedule::enable($this->instanceid, (int) $this->course->id, (int) $this->teacher->id, 'daily', 0);

        $this->assertSame(0, schedule::tick(), 'noon, it is for midnight');

        $clock->set_to($this->time_at('2026-06-11 00:07', 'Europe/London'));
        $this->assertSame(1, schedule::tick());
        $row = schedule::get($this->instanceid);
        $this->assertSame($clock->time(), (int) $row->lastrun);
        $this->assertSame($this->time_at('2026-06-12 00:00', 'Europe/London'), (int) $row->nextrun);
        $this->assertSame(1, $DB->count_records('block_coursesync_job'));
        $this->assertSame(0, schedule::tick(), 'not again until tomorrow');
    }

    /**
     * Down for three days: one run when it is back, and the one after it at the next time, not three in a row.
     */
    public function test_a_long_stop_runs_it_once(): void {
        global $DB;

        $clock = $this->mock_clock_with_frozen($this->time_at('2026-06-10 12:00', 'Europe/London'));
        schedule::enable($this->instanceid, (int) $this->course->id, (int) $this->teacher->id, 'daily', 180);

        $clock->set_to($this->time_at('2026-06-13 09:00', 'Europe/London'));
        $this->assertSame(1, schedule::tick());
        $this->assertSame($this->time_at('2026-06-14 03:00', 'Europe/London'), (int) schedule::get($this->instanceid)->nextrun);

        // The job is finished and gone, as after a run; still nothing more is due.
        $DB->delete_records('block_coursesync_job');
        $this->assertSame(0, schedule::tick());
        $this->assertSame(0, $DB->count_records('block_coursesync_job'));
    }

    /**
     * A run held back by one already going is still due, and the time does not move on.
     */
    public function test_a_run_held_back_keeps_its_place(): void {
        $clock = $this->mock_clock_with_frozen($this->time_at('2026-06-10 12:00', 'Europe/London'));
        $row = schedule::enable($this->instanceid, (int) $this->course->id, (int) $this->teacher->id, 'daily', 180);
        $due = (int) $row->nextrun;

        $manual = job::queue_activities($this->instanceid, (int) $this->course->id, (int) $this->teacher->id, null, [], false);
        $this->assertNotNull($manual);
        $clock->set_to($due + 60);

        $this->assertSame(0, schedule::tick());
        $this->assertSame($due, (int) schedule::get($this->instanceid)->nextrun);
        $this->assertTrue(schedule::is_due(schedule::get($this->instanceid)));
    }

    /**
     * Saving again with another day or time moves the next run; changing to hourly drops the time.
     */
    public function test_saving_again_replaces_the_time(): void {
        $this->mock_clock_with_frozen($this->time_at('2026-06-10 12:00', 'Europe/London'));
        $id = (int) $this->teacher->id;
        schedule::enable($this->instanceid, (int) $this->course->id, $id, 'daily', 180);
        $row = schedule::enable($this->instanceid, (int) $this->course->id, $id, 'weekly', 1350, 5, 'America/New_York');

        $this->assertSame('weekly', $row->frequency);
        $this->assertSame(5, (int) $row->runday);
        $this->assertSame(1350, (int) $row->runtime);
        $this->assertSame('America/New_York', $row->timezone);
        $this->assertSame($this->time_at('2026-06-12 22:30', 'America/New_York'), (int) $row->nextrun);
        $this->assertSame(1, $this->count_rows());

        $hourly = schedule::enable($this->instanceid, (int) $this->course->id, $id, 'hourly', 180, 5, 'Europe/London');
        $this->assertNull($hourly->runtime);
        $this->assertNull($hourly->runday);
        $this->assertNull($hourly->timezone);
        $this->assertSame(0, (int) $hourly->nextrun);
        $this->assertFalse(schedule::has_set_time(schedule::get($this->instanceid)));

        $daily = schedule::enable($this->instanceid, (int) $this->course->id, $id, 'daily', 60, 3);
        $this->assertNull($daily->runday, 'a daily one has no day');
    }

    /**
     * How many schedule rows there are.
     *
     * @return int
     */
    protected function count_rows(): int {
        global $DB;

        return $DB->count_records('block_coursesync_schedule');
    }

    /**
     * A day, time or zone that is not one is refused.
     *
     * @return array[]
     */
    public static function nonsense(): array {
        return [
            'a time of 24:00' => ['daily', 1440, null, 'UTC'],
            'a negative time' => ['daily', -1, null, 'UTC'],
            'weekly with no day' => ['weekly', 180, null, 'UTC'],
            'a day 7' => ['weekly', 180, 7, 'UTC'],
            'a day -1' => ['weekly', 180, -1, 'UTC'],
            'a made-up zone' => ['daily', 180, null, 'Mars/Olympus'],
        ];
    }

    /**
     * Nothing is saved from them.
     *
     * @param string $frequency
     * @param int $runtime
     * @param int|null $runday
     * @param string $zone
     */
    #[DataProvider('nonsense')]
    public function test_nonsense_is_refused(string $frequency, int $runtime, ?int $runday, string $zone): void {
        try {
            schedule::enable(
                $this->instanceid,
                (int) $this->course->id,
                (int) $this->teacher->id,
                $frequency,
                $runtime,
                $runday,
                $zone
            );
            $this->fail('should have been refused');
        } catch (\coding_exception $e) {
            $this->assertSame(0, $this->count_rows());
        }
    }

    /**
     * A schedule saved with no time, as before this version, keeps running a day or a week after its last run.
     */
    public function test_a_schedule_with_no_time_keeps_the_old_timetable(): void {
        global $DB;

        $clock = $this->mock_clock_with_frozen($this->time_at('2026-06-10 12:00', 'Europe/London'));
        $row = schedule::enable($this->instanceid, (int) $this->course->id, (int) $this->teacher->id, 'daily');
        $this->assertFalse(schedule::has_set_time($row));
        $this->assertNull($row->runtime);
        $this->assertSame(0, (int) $row->nextrun);

        // As an upgraded row is: the new columns hold nothing.
        $this->assertTrue(schedule::is_due($row), 'never run: due');
        $DB->set_field('block_coursesync_schedule', 'lastrun', $clock->time(), ['id' => $row->id]);
        $row = schedule::get($this->instanceid);
        $clock->bump(DAYSECS - 1);
        $this->assertFalse(schedule::is_due($row));
        $clock->bump(1);
        $this->assertTrue(schedule::is_due($row));
        $this->assertSame((int) $row->lastrun + DAYSECS, schedule::next_run($row));
    }
}
