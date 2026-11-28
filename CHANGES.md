# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.36.2-beta (build 2026112801, 2026-11-28)

### Fixed

- **See Changes no longer says copying is not available.** The note under the preview said "pulling activities starts in a
  later version", left from an early build. It now says nothing has been copied, the last synced time has not changed,
  and to use **Check Now** to choose what to copy.
- **The "kept" notes after a pull point to the right place.** After pulling submissions or marks the note referred to a
  list called "Kept as it was", and after pulling grades to things "listed under" a heading; since the pages show one
  section per student there is no such list. All three now say to look for **Kept as they were** in each student's
  section.

### Unchanged

- No code, schema, setting or permission changed. Four strings were reworded.

### Upgrade

- Nothing to do.

### Tested

- PHPUnit 792 tests, 4002 assertions, 1 skipped, identical on Moodle 5.0, 5.1, 5.2 and 5.3.
- Behat, the whole suite: 69 scenarios, 1778 steps, all passed on 5.0, 5.1, 5.2 and 5.3, including three new steps that
  read the reworded notes after pulling grades, submissions and marks. The See Changes note has no scenario of its own.
- phplint, phpcs with no warnings, phpdoc, validate, savepoints and `grunt --max-lint-warnings 0` clean.
- The walk-through PDFs in `docs/` were made with v1.36.1-beta and show the old notes where they appear.
