# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.37.1-beta (build 2026120703, 2026-12-07)

### Fixed

- **Plain HTTP to a host name with more than one address.** v1.37.0-beta connected to only the first, so a server
  listening on another (`localhost` as `::1`, say) could not be reached. Every address is now checked and any of them
  may be used. Addresses typed as numbers, and HTTPS, were not affected.

### Unchanged

- Everything else, including which addresses plain HTTP may reach.

### Upgrade

- Only the destination site behaves differently.

### Tested

- PHPUnit 807 tests with `--fail-on-warning` and Behat 69 scenarios, 1778 steps, on Moodle 5.0 to 5.3.
- The failure and the fix reproduced with a server listening only on `::1`.
