# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## v1.44.3-beta (build 2026122602, 2026-12-26)

**Update both sites.** The source site works out what changed, and this site remembers it.

### Fixed

- **Edits inside an activity are now offered as changes.** Adding, editing or removing a book chapter, lesson page, feedback
  question, database field or workshop criterion left the activity looking unchanged, so the two sites drifted apart without
  any sign. So did adding an existing question to a quiz, removing, reordering or re-marking quiz questions, hiding, moving or
  deleting a question, renaming a question category, editing an H5P package in place, and changing an external tool's name or
  address. The source now sends a fingerprint of each such activity's content.
- **More activities may be offered than before.** Copying one again replaces changes made to it in this course, if nobody has
  work in it. Nothing is ticked for you, and automatic syncs only report changes.
- **Copies made before this version have no fingerprint yet.** A book chapter or lesson page added or edited since the copy is
  still offered. Other earlier edits, including anything deleted, cannot be detected: tick those activities once to copy them
  again, and later changes will be noticed.
- Not covered: quiz section headings and shuffling are not copied by Course Sync, so editing them is not offered either.
- Tests: `tests/change_detection_test.php`.
