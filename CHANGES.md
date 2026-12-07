# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.38.0-beta (build 2026120704, 2026-12-07)

### Added

- **Assignment multiple marking settings are copied** (number of markers, optional markers, how the agreed grade is
  worked out and rounded). Needs Moodle 5.2, or 5.3 for optional markers.
- **A quiz's due date is copied** (Moodle 5.3).
- Where this site is too old to hold one of these, the result says so beside the activity.

### Fixed

- **A pulled mark now reaches the gradebook when the assignment uses marking workflow.** Since v1.22.0 the mark was
  saved and shown as Released, but the gradebook stayed empty. Marks already pulled this way are not repaired by
  pulling again: on the assignment's grading page, select those students and set the marking workflow state to
  Released (this repair step comes from reading Moodle's code and has not been tried).

### Changed

- Fewer database queries when previewing a course and when pulling submissions or marks.
- The set-up walk-through now describes plain HTTP for testing on a local network.

### Upgrade

- Update both sites to copy the new settings: the source sends them and the destination stores them. Copies made
  earlier gain them only when updated or copied again.

### Tested

- PHPUnit 814 tests with `--fail-on-warning` on Moodle 5.0 to 5.3.
- Behat 69 scenarios, 1778 steps, on Moodle 5.0 to 5.3.
