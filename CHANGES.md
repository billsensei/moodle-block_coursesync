# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## Unreleased

- Added the GPL v3 `LICENSE` file. No code change.

## v1.36.4-beta (build 2026112901, 2026-11-29)

### Fixed

- **Marks and feedback with markers' comments, on Moodle 5.3.** 5.3 keeps each marker's own comment beside the overall
  comment on a grade. Course Sync took them for one: it could send a marker's comment in place of the overall one, and
  writing a pulled mark deleted every comment on that grade, the markers' too. Now only the overall comment is read,
  sent and replaced, and markers' own comments are left where they are. This needs only a marking workflow with marker
  allocation; one marker is enough.
- **A marker's comment counts as work here.** A student who has one on this site is kept as they are: nothing is
  written or released, and a mark pulled earlier is not updated.

### Changed

- On Moodle 5.3 a marker's own comment does not travel. Where there is no overall comment, the mark travels without
  one, and a student with neither a number nor an overall comment is not offered.
- Tests only: the Behat setup step creates its user with `\core\user::create_user()` where it exists, as Moodle 5.3
  asks.

### Unchanged

- Moodle 5.0 to 5.2 behave as before. No schema change, no new string, setting or permission, and what the two sites
  send each other has the same shape.

### Upgrade

- Upgrade both sites: the source decides what is sent, the destination what is written.
- Where an earlier pull brought across a marker's comment, the next preview offers the mark as **Updated** (with the
  overall comment, or none) if it is untouched here, and keeps it if it has been changed here. A student with neither a
  number nor an overall comment on the source is not offered, so check those by hand.
- Markers' comments that an earlier version already deleted are not brought back.

### Tested

- PHPUnit 798 tests with `--fail-on-warning`, all passing on Moodle 5.0, 5.1 (PHP 8.2), 5.2 and 5.3 (PHP 8.3): 4048
  assertions and 1 skipped on 5.3; 4017 and 5 skipped before it. Four new tests, which need 5.3 and are the four extra
  skips elsewhere. Each of the four changes to the code was removed in turn, and a new test failed each time.
- Behat, the whole suite: 69 scenarios, 1778 steps, all passed on 5.0, 5.1, 5.2 and 5.3 (Firefox).
- With moodle-plugin-ci 4.5.13 (moodle-cs 3.9.2): phplint, phpcs and phpdoc with no warnings, validate, savepoints,
  mustache and `grunt --max-lint-warnings 0` clean on 5.1.
- **Not tried:** a pull between two separate sites, MariaDB, and the automated tests' own Behat settings (Chrome, SCSS
  deprecations), which run when pushed.
