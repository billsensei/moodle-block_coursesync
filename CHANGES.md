# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.44.0-beta (build 2026122101, 2026-12-21)

### Added

- **An automatic sync can run on a day and at a time you choose.** On the **Automatic sync** page, **Every day** and **Every week**
  now have a **Time of day** (every quarter of an hour) and, for a weekly one, a **Day of the week**: every Monday at 03:00,
  every night at 00:00, or any other. The time is in the time zone of the teacher who saves the page, which the page shows,
  and the **Next run** line shows the date, time and zone. **Every hour** has no time of day, as before.
- **It keeps the same hour on the clock when the clocks change.** The next time is worked out on the calendar in that zone, not by
  adding 24 hours, so a 03:00 run is still at 03:00 the day after the clocks go forward or back.
- **The first run is the next time the day and time comes round,** not one already past today: saved on Thursday afternoon for
  Monday at 03:00, nothing runs until Monday.
- **After a stop it runs once.** If the site or its cron was down at the chosen time, the run is started when it is back, and the
  next one is the next chosen time, not one run for each time it missed.
- A run still starts at the first check of the scheduled task after the chosen time (that task runs every 15 minutes), and still
  copies only what is new.
- **"Copy a whole course" and "Automatic sync" are buttons** on the sync page, side by side above the sync form, instead of plain links.
- An automatic sync saved before this version has no time set: it keeps running a day or a week after its last run, and the page
  says so, until it is saved again with a day and time.
- The privacy registry and a personal-data export now include the day, time, time zone and next run of an automatic sync.
- Database: four columns on `block_coursesync_schedule` (`runday`, `runtime`, `timezone`, `nextrun`), added by an upgrade step
  that leaves existing schedules as they were.
- Tests: `tests/schedule_time_test.php` (next time by day, week and zone; clock changes in Europe/London in March and October;
  a skipped and a repeated hour; a first run not set in the past; a long stop runs once; a held-back run keeps its place; a day,
  time or zone that is not one is refused; an old schedule keeps its timetable), the upgrade test, the privacy export, and a
  Behat scenario that picks a day and a time.
