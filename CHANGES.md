# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.44.2-beta (build 2026122601, 2026-12-26)

### Fixed

- **An update never deletes a copy it cannot check.** Course Sync asks an activity's privacy provider whether anyone has work
  in a copy before replacing it. If the activity has no such provider, or the provider fails, the copy is now kept and the
  update added beside it, instead of being treated as empty. Every activity type Course Sync supports today has a working
  provider, so nothing changes for them: this is a safeguard for types added later.
- Tests: `tests/copy_update_data_test.php`.
