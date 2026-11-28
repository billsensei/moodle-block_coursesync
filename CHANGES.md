# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.36.3-beta (build 2026112802, 2026-11-28)

### Changed

- **Passes the newer Moodle code checker.** The checker used by the automated tests (moodle-cs 3.9.2) now forbids PHP's
  `unserialize()` and asks for a blank line after the `use` lines. The page, file (resource), URL and lesson handlers now
  read a module's stored settings with Moodle's own safe readers, `unserialize_array()` (as the page, file and URL
  modules do) and `unserialize_object()` (the lesson's conditions are a stored object). Seven handler files gained the
  blank line, and four test files use the same readers.

### Unchanged

- What is copied is the same, and a damaged stored value still sends the defaults. No schema change, no new string,
  setting or permission. v1.36.2-beta's own changes (four reworded notes) are included.

### Upgrade

- Nothing to do. The automated tests for v1.36.2-beta stopped at the style check; its tests had passed locally on
  Moodle 5.0 to 5.3.

### Tested

- PHPUnit 794 tests, 4017 assertions, 1 skipped, with `--fail-on-warning`, identical on Moodle 5.0, 5.1 (PHP 8.2), 5.2
  and 5.3 (PHP 8.3), no warnings or notices. Two new tests: the lesson's stored conditions are read, and damaged stored
  settings send the defaults. Both fail with the wrong reader or without the guard.
- Behat, the whole suite: 69 scenarios, 1778 steps, all passed on 5.0, 5.1, 5.2 and 5.3 (Firefox).
- With moodle-plugin-ci 4.5.13 (moodle-cs 3.9.2), as the automated tests use: phplint, phpcs and phpdoc with no
  warnings, validate, savepoints, mustache and `grunt --max-lint-warnings 0` clean on 5.1.
- **Not tried:** the automated tests' own Behat settings (Chrome, SCSS deprecations), which run when pushed.
