# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.43.2-beta (build 2026122001, 2026-12-20)

### Fixed

- **The privacy registry describes two things it left out or understated:** the notifications an automatic sync sends, and that a
  pull writes assignment submissions, files, marks and comments into activities, not only quiz attempts. Text only; what is
  stored, exported and deleted is unchanged.

- **An automatic sync can no longer be saved by someone its first run would stop on.** A manager who was not enrolled in the course
  could switch one on and was told it was saved; it then stopped, saying they were "no longer enrolled". The page now says so
  and refuses the save. It can still be switched off.
- **The course in a setup code is kept when the first connection test fails.** Once the other site answers "Test connection",
  the course is mapped without pasting the code again.
- **A sync where nothing failed no longer says that activities failed.** Automatic syncs, and syncs with something left
  unticked, showed that message in the history.

- **A course or activity the sync account may not sync is reported as one that does not exist** by every source-site function, not
  only `block_coursesync_get_course` and `block_coursesync_get_course_settings`. Before, a token limited to one course or
  category got "not found" for an id that does not exist but a permission error for one that does, so it could be used to find
  which course and activity ids exist elsewhere on the site. The export permissions (grades, submissions, marks) are still named
  in their errors once the account holds the sync permission in that course.

- **A copy of a whole course that fails part-way no longer leaves a half-made course.** Anything that went wrong after the new course
  was created (its settings, description files, general section or block) now removes the course again and says so, so the same short
  name can be tried again. Two quiet gaps now say something: a source that gives no sections, and an unclean first sync that left the
  source's announcements setting unapplied (shown when the copy runs on the page; a queued copy shows it in the sync history).
- Tests: the capability test now checks every capability in `db/access.php` for its language string, and two new tests cover the
  copy cleanup and the missing-sections note. No change to what the plugin does apart from the items above.
- Docs: `@param` added to the `require_export()` docblocks (`moodle-plugin-ci phpdoc` passes).
