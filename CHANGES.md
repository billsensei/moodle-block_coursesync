# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.44.2-beta (build 2026122601, 2026-12-26)

### Fixed

- **An update never deletes a copy it cannot check.** Course Sync asks an activity's privacy provider whether anyone has work
  in a copy before replacing it. If the activity has no such provider, or the provider fails, the copy is now kept and the
  update added beside it, instead of being treated as empty. Every activity type Course Sync supports today has a working
  provider, so nothing changes for them: this is a safeguard for types added later.
- **Leftovers from failed copies are now cleared by the next sync.** A copy that failed before v1.44.1, or one PHP stopped
  partway through, could leave a course module with no section that carried the source activity's ID number. It no longer counts
  as a copy, so the activity is offered as new, and the next sync of that course removes it. One with anything recorded against
  it is kept. This replaces the advice under v1.44.1 to remove these in the database. Two kinds are not removed: leftovers of
  failed updates, which have no ID number and do not affect syncing, and an activity that failed after it was placed in a
  section, which looks like any other copy. The idea is from adamjenkins' pull request #1.
- **An assignment set to reopen "Automatically" keeps that setting.** It was copied as "Never" on Moodle 5.0 and 5.1, and as
  "Manually" on 5.2 and 5.3. A "Never" assignment copied to 5.2 or later now becomes "Until pass" with one attempt, as Moodle's
  own upgrade does, instead of "Manually". Copies already made are not changed.
- **A developer message no longer stops a sync.** On a site showing developer messages with detailed error pages, one could end
  the run before it was saved to the history. Such a message now goes to the PHP error log.
- The install instructions give the upgrade command as `php admin/cli/upgrade.php`, which is right on every supported version.
  These three were first reported in adamjenkins' pull request #1.
- Tests: `tests/copy_update_data_test.php`, `tests/syncer_failure_test.php`, `tests/developer_messages_test.php`,
  `tests/local/handler/assign_reopen_test.php`.
