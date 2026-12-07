# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.37.0-beta (build 2026120702, 2026-12-07)

### Added

- **Plain HTTP for testing on a local network**, so test servers need no certificates. Off unless the destination's
  `config.php` has both `$CFG->block_coursesync_allowprivateurls = true;` and `$CFG->block_coursesync_allowhttp = true;`,
  and then only to an address on a local network. See
  [docs/INSTALL.md](docs/INSTALL.md#testing-over-plain-http-on-a-local-network). **Not for real students:** the token
  and everything synced travel unencrypted.
- A warning on the block and the setup pages while a connection uses `http://`.

### Changed

- The `https` rule is now checked before every request, not only when an address is saved. A saved `http://` address,
  however it got there, is no longer called unless both settings are on.

### Unchanged

- HTTPS connections, certificate checking, the database, permissions and what the two sites send each other.

### Upgrade

- Only the destination site behaves differently. Nothing to do unless you want plain HTTP.

### Tested

- PHPUnit 806 tests with `--fail-on-warning` on Moodle 5.0, 5.1, 5.2 and 5.3, and on 5.1 with neither setting; Behat
  69 scenarios, 1778 steps, on all four (Firefox).
- A live pull over plain HTTP between two test sites (5.2 source, 5.1 destination): two pages and a file copied; refused
  with the setting removed.
- moodle-plugin-ci (newest 4.x): phplint, phpcs, phpdoc, validate, savepoints, mustache, grunt.
- **Not tried:** MoodleBox or other physical machines, the setup wizard by hand over HTTP, MariaDB, Chrome Behat.
