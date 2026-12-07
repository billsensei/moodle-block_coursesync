# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.36.5-beta (build 2026120701, 2026-12-07)

### Added

- The GPL v3 `LICENSE` file.

### Fixed

- **Courses with a long sync history.** Only the latest 200 content runs were read, runs that pulled nothing included.
  A copy last pulled before those was no longer known as Course Sync's own: it was listed as a name clash, changes on
  the source were not flagged, and ticking it added a second copy beside it. Every run is now read.

### Changed

- The history is read once for a preview or a sync, not once or twice for each activity.

### Unchanged

- No schema change, no new string, setting or permission, and what the two sites send each other is the same.

### Upgrade

- Only the destination site (the one that pulls) behaves differently.
- A second copy that an earlier version already added is not removed.

### Tested

- PHPUnit 803 tests with `--fail-on-warning` on Moodle 5.0, 5.1, 5.2 and 5.3; Behat 69 scenarios, 1778 steps, on all
  four (Firefox).
- **Not tried:** a pull between two separate sites, MariaDB, and any timing measurement.
