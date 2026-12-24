# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.44.1-beta (build 2026122501, 2026-12-25)

### Fixed

- **A copy that fails partway no longer leaves a broken activity behind.** If Moodle's own code for adding an activity threw an
  error, an unfinished activity could stay in the course carrying the source activity's ID number, so a later sync took it for a
  copy. It is now removed, and the activity is offered as new again. This covers every activity type, including a failure after
  the activity had already been placed in its section. (Data a module wrote to its own table before linking it to the course
  can still remain; it is not shown and does not affect later syncs.)
- **An activity that was copied is no longer reported as failed** when only working out its notes went wrong. It is reported as
  copied, with a note to check it.
- **The reason for a refusal is kept** if working out the extra advice for it goes wrong.
- **A failure while copying only a quiz's questions fails that quiz alone,** not the whole run.
- Unfinished activities left by failures before this version are not removed by the upgrade. Most do not show on the course
  page, but the source activity keeps being flagged as already here. An administrator has to remove those in the database:
  they are `course_modules` rows whose `idnumber` starts `coursesync-` with `instance` 0 or in no section.
- Tests: `tests/syncer_failure_test.php`.
