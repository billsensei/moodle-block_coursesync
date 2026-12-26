# Changelog

All notable changes to Course Sync (`block_coursesync`). Newest first, and every
version stays here. [CHANGES.md](CHANGES.md) holds only the current version.
Dates are the commit dates in git. The plugin is **beta**.

Builds before v1.3.0 predate the git history. v1.14.0 was a real build but was
never committed on its own: its changes are in the v1.15.0 commit, so git's
version file goes from v1.13.0 straight to v1.15.0.

## v1.44.3-beta (build 2026122602, 2026-12-26)

**Update both sites.** The source site works out what changed, and this site remembers it.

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

## v1.44.2-beta (build 2026122601, 2026-12-26)

### Fixed

- **An update never deletes a copy it cannot check.** Course Sync asks an activity's privacy provider whether anyone has work
  in a copy before replacing it. If the activity has no such provider, or the provider fails, the copy is now kept and the
  update added beside it, instead of being treated as empty. Every activity type Course Sync supports today has a working
  provider, so nothing changes for them: this is a safeguard for types added later.
- **Leftovers from failed copies are now cleared by the next sync.** A copy that failed before v1.44.1, or one PHP stopped
  partway through, could leave a course module with no section that carried the source activity's ID number. It no longer counts
  as a copy, so the activity is offered as new, and the next sync of that course removes it. One with anything recorded against
  it is kept. This replaces the advice under v1.44.1 to remove these in the database. Two kinds are not removed: leftovers of
  failed updates, which have no ID number and do not affect syncing, and an activity that failed after it was placed in a
  section, which looks like any other copy. The idea is from adamjenkins' pull request #1.
- **An assignment set to reopen "Automatically" keeps that setting.** It was copied as "Never" on Moodle 5.0 and 5.1, and as
  "Manually" on 5.2 and 5.3. A "Never" assignment copied to 5.2 or later now becomes "Until pass" with one attempt, as Moodle's
  own upgrade does, instead of "Manually". Copies already made are not changed.
- **A developer message no longer stops a sync.** On a site showing developer messages with detailed error pages, one could end
  the run before it was saved to the history. Such a message now goes to the PHP error log.
- The install instructions give the upgrade command as `php admin/cli/upgrade.php`, which is right on every supported version.
  These three were first reported in adamjenkins' pull request #1.
- Tests: `tests/copy_update_data_test.php`, `tests/syncer_failure_test.php`, `tests/developer_messages_test.php`,
  `tests/local/handler/assign_reopen_test.php`.

## v1.44.1-beta (build 2026122501, 2026-12-25)

### Fixed

- **A copy that fails partway no longer leaves a broken activity behind.** If Moodle's own code for adding an activity threw an
  error, an unfinished activity could stay in the course carrying the source activity's ID number, so a later sync took it for a
  copy. It is now removed, and the activity is offered as new again. This covers every activity type, including a failure after
  the activity had already been placed in its section. (Data a module wrote to its own table before linking it to the course
  can still remain; it is not shown and does not affect later syncs.)
- **An activity that was copied is no longer reported as failed** when only working out its notes went wrong. It is reported as
  copied, with a note to check it.
- **The reason for a refusal is kept** if working out the extra advice for it goes wrong.
- **A failure while copying only a quiz's questions fails that quiz alone,** not the whole run.
- Unfinished activities left by failures before this version are not removed by the upgrade. Most do not show on the course
  page, but the source activity keeps being flagged as already here. An administrator has to remove those in the database:
  they are `course_modules` rows whose `idnumber` starts `coursesync-` with `instance` 0 or in no section.
- Tests: `tests/syncer_failure_test.php`.

## v1.44.0-beta (build 2026122101, 2026-12-21)

### Added

- **An automatic sync can run on a day and at a time you choose.** On the **Automatic sync** page, **Every day** and **Every week**
  now have a **Time of day** (every quarter of an hour) and, for a weekly one, a **Day of the week**: every Monday at 03:00,
  every night at 00:00, or any other. The time is in the time zone of the teacher who saves the page, which the page shows,
  and the **Next run** line shows the date, time and zone. **Every hour** has no time of day, as before.
- **It keeps the same hour on the clock when the clocks change.** The next time is worked out on the calendar in that zone, not by
  adding 24 hours, so a 03:00 run is still at 03:00 the day after the clocks go forward or back.
- **The first run is the next time the day and time comes round,** not one already past today: saved on Thursday afternoon for
  Monday at 03:00, nothing runs until Monday.
- **After a stop it runs once.** If the site or its cron was down at the chosen time, the run is started when it is back, and the
  next one is the next chosen time, not one run for each time it missed.
- A run still starts at the first check of the scheduled task after the chosen time (that task runs every 15 minutes), and still
  copies only what is new.
- **"Copy a whole course" and "Automatic sync" are buttons** on the sync page, side by side above the sync form, instead of plain links.
- An automatic sync saved before this version has no time set: it keeps running a day or a week after its last run, and the page
  says so, until it is saved again with a day and time.
- The privacy registry and a personal-data export now include the day, time, time zone and next run of an automatic sync.
- Database: four columns on `block_coursesync_schedule` (`runday`, `runtime`, `timezone`, `nextrun`), added by an upgrade step
  that leaves existing schedules as they were.
- Tests: `tests/schedule_time_test.php` (next time by day, week and zone; clock changes in Europe/London in March and October;
  a skipped and a repeated hour; a first run not set in the past; a long stop runs once; a held-back run keeps its place; a day,
  time or zone that is not one is refused; an old schedule keeps its timetable), the upgrade test, the privacy export, and a
  Behat scenario that picks a day and a time.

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

## v1.43.1-beta (build 2026121604, 2026-12-16)

### Fixed

- **The sync account's e-mail address is always an address that cannot receive mail** (`noreply@example.invalid`). It used to be
  the site's no-reply address, and Moodle's forgot-password form finds an account by username (`coursesyncservice` is in the docs)
  and mails the reset link to the account's address. Where the no-reply address reaches a mailbox someone reads, they could have
  set the account's password and signed in as it. The account holds no role outside the course or category chosen, and is never
  an administrator, but could read that place through the site. Accounts made by v1.41.0 to v1.43.0 keep the address they were
  made with: change it by hand on the account (those versions were not released).
- The privacy-page test class now says it covers no class, as the plugin's code-style check requires.

## v1.43.0-beta (build 2026121603, 2026-12-16)

### Added

- **A Course Sync checklist** (*Site administration > Plugins > Blocks > Course Sync*, then **See whether this site is set up as
  Course Sync needs**; or `/blocks/coursesync/checklist.php`). One line for each thing that has to be true on a site, with a
  status and a sentence on what to do:
  - **Stored tokens can be read** - the encryption key is there and readable (not applicable while no connection exists).
  - **Connections that work** - how many failed their last test (a count only, no names).
  - **Outgoing ports** - Moodle's allowed-ports list includes the ports the connections use.
  - **Cron** - when background sync or scheduled sync is on, cron has started recently.
  - **This site as a source** - when the Course Sync service is on or someone is authorised to use it: web services, REST and the
    service are all on, with a link to *Prepare this site as a source*. A site that was never prepared is "not applicable", not red.
  - **Teacher roles** - both v1.42.0 roles exist and managers may assign them.
  - **Switches meant for test sites** - the `config.php` flags for plain http and private addresses.
- **The same lines are in Moodle's own *Reports > System status* and its checks command line**, through the plugin's `status_checks`
  callback (`lib.php`).
- Reading only: the checklist changes nothing and sends nothing to another site. It also costs nothing on other admin pages: the
  settings page only links to it.

### Notes

- No database change and no upgrade step. Tools that read Moodle's status checks (heartbeat or monitoring plugins) will now see these
  lines too: a failed connection test is a warning there, and a missing encryption key is an error.

## v1.42.0-beta (build 2026121602, 2026-12-16)

### Added

- **The teacher roles are made for you.** Installing or upgrading the plugin now makes **Course Sync connector** (may set up
  the connection) and **Course Sync submission puller** (may pull students' assignment submissions), the two roles
  `docs/TEACHER_SETUP.md` used to tell an administrator to make by hand, with the same short names. **Only Manager may
  assign them**; the Editing teacher role is unchanged; **nobody holds either until a manager gives it**, so upgrading changes
  nothing for anyone. A role an administrator already made by hand with those short names is kept and completed, not
  duplicated, and any "Allow role assignments" they ticked is left as it is.
- **A link in the block.** While the connection is not set up, anyone who may assign the connector role in the course sees
  **Let a teacher set up the connection**, which opens Moodle's own *Assign roles* page for it. Nothing of our own does the
  assigning, so there is no new permission or session-key code.
- **Uninstalling the plugin deletes the roles it made** (these two and the two source-site roles from *Prepare this site as a
  source*), so the core permissions they hold - edit others' submissions, use REST - do not outlive it on whoever held them.
  Tokens are not touched; delete them at *Manage tokens*.
- The plugin settings page has a short **Teachers** note naming the roles; `docs/TEACHER_SETUP.md` now starts with the quick way.

### Notes

- A manager can now give a teacher `mod/assign:editothersubmission` (through the submission puller role), which no stock role
  allows. It lets the holder write a submission for any student in that course or category.
- Uninstalling deletes these roles even if an administrator made them by hand: a hand-made `coursesyncconnector` with other
  permissions in it goes too, with its assignments.
- Moodle's LDAP authentication settings list one "context" box for every role on the site, so two new boxes appear there for these
  roles. They do nothing unless LDAP course creation is in use.
- No database change.

Includes everything listed under v1.41.0-beta below, which was not released on its own.

## v1.41.0-beta (build 2026121601, 2026-12-16)

### Added

- **Prepare this site as a source.** *Site administration > Plugins > Blocks > Course Sync > Prepare this site as a
  source* does the source-site steps of REMOTE_SETUP.md (1 to 6) in one go: web services, the REST protocol, the Course
  Sync service, the two roles, a dedicated sync account, its roles, its authorisation on the service and its token. The
  administrator chooses the **one course or category** the account may read, sees a plan of what will change (nothing has
  changed yet), confirms, and gets a **setup code**. It can be run again and only adds what is missing. From the command
  line: `php blocks/coursesync/cli/prepare_source.php --course=SHORTNAME` (`--dry-run`, `--yes`, `--category`,
  `--username`).
- **Paste a setup code.** Step 1 of the setup wizard has a **Setup code** box. One paste fills in the other site's address,
  the token and the course, tests the connection and takes the teacher to the end of the wizard (or to the course step, if
  the source was set up for a category). The three separate fields stay below it.
- One sync account for each other site: an existing account is used only if it holds no role or enrolment outside the
  course or category chosen, so a second run for another course, or a teacher's own account, is refused and names the places
  it already reaches.
- What it will not do: it never ticks the three "let other sites read..." switches or gives any `export...` permission; it
  never gives the account a role anywhere but the chosen course or category; it refuses a site administrator's account as
  the sync account. A permission set elsewhere that stops the account is reported rather than hidden.
- Step 2 of the wizard now says an administrator on the other site can do its steps for them.
- New guide, `docs/TEACHER_SETUP.md` (and a PDF): what an editing teacher needs before they can use the block, with two small
  roles for the permissions Moodle does not give them.

### Notes

- The setup code is a secret, like the token inside it. The page shows it once, on the page that answers the
  confirmation; deleting the token at *Manage tokens* cuts the other site off.
- No database change; the version is raised only because there are new files, pages and strings.

Includes everything listed under v1.40.0-beta below, which was not released on its own.

## v1.40.0-beta (build 2026121301, 2026-12-12)

Includes everything listed under v1.39.0-beta below, which was not released on its own.

### Added

- **Copy a whole course in one step.** A new link, **Copy a whole course**, on the sync page of a course whose block is
  connected. Choose a course on the other site (ID or short name), a category and, if wanted, new names; a new course is
  created **hidden**, with the source's description and its files, course image, format and format options, start and
  end dates, language, group, gradebook and completion settings and number of announcements, its sections (empty ones
  too) and general section, and its activities. It gets its own Course Sync block, connected to the same source course,
  so it can be synced again later. The copying is an ordinary full sync, in the background when the site allows.
  The course image follows this site's own course-image settings, and the number of announcements is set once the
  copy has finished without failures.
- **Who may.** The new capability `block/coursesync:createcourse` (category level; managers and course creators by
  default) **and** `moodle/course:create` in the chosen category **and** `block/coursesync:configure` in the course
  started from, because that course's stored token is what reads the source. By default that means managers and
  administrators; to let course creators use it, give them `configure` on the starting course.
- Not copied: the course ID number, enrolment methods, people, groups, upload size limit, visibility.
- Two new source functions, `block_coursesync_get_course_settings` and `block_coursesync_get_course_file`. A source
  running an older version still gives the name, sections and activities, and the page says the settings were left. A
  source with its own custom web service needs the two functions added to it.

## v1.39.0-beta (build 2026121203, 2026-12-11)

### Added

- **Sync now can run in the background.** A new site setting, **Run syncs in the background** (Site administration >
  Plugins > Blocks > Course Sync), is off by default. With it on, and Moodle's cron running, choosing **Copy the ticked
  activities** no longer runs inside the page. It records what was ticked, queues the run, and shows a progress page that
  looks again every few seconds. The teacher can leave the page; the run carries on, as the same teacher, with the same
  permission checks and the same lock as a run in the page. A long course therefore no longer meets the web server's time
  limit or holds the teacher's session.
- **Safeguards.** A run is never repeated: the task is given one attempt, and whatever goes wrong is written on the job,
  not thrown. It is checked when it runs, not when it was asked for: if the teacher has lost the sync permission, has been
  suspended or removed, or the block has gone from the course, it does not run and the page says why. One run waits or runs
  per block at a time. If cron has not started lately, nothing is queued and the sync runs in the page as before. A waiting
  run can be cancelled once it has waited a while, and a run whose worker was killed is shown as stopped and can be
  replaced.
- **The grade, quiz attempt, submission and marks pulls run in the background too**, under the same setting. Previewing
  and ticking stay on the page; choosing **Pull the ticked ...** queues the pull. It runs as the teacher who asked, with
  that pull's own permission (`pullgrades`, `pullsubmissions` or `pullmarks`, plus what the pull itself needs) checked
  again when it starts, so a pull switched off or a right lost while it waited ends as a failed run saying why. The
  finish page shows the count for each activity, as the history does, and a button back to the preview, which lists
  anything kept as it was. It never shows which students or what grades, and what was ticked is deleted from the job
  when the run ends.
- Opening any of the four pages while a run is waiting or running for the block shows that run instead.
- **Automatic syncs.** A second site setting, **Allow automatic syncs** (off by default), lets a teacher who may configure
  the block open **Automatic sync** from the sync page and choose how often: every hour, day (the default) or week. A
  scheduled task (every 15 minutes) queues the run that is due; the run itself happens in the background, as the teacher
  who last saved the page, with that teacher's permissions. It copies only what is **new**: not in the course in any form.
  Anything that has changed on the source since it was copied, that clashes with something already in the course, or that
  matches an existing activity by name is left exactly as it is, for the teacher to decide on the sync page. The teacher
  is sent a message when something was copied, or when what is waiting is not what they were last told, so an hourly
  schedule is not a nag. Nothing new means no history row, no message and no job left behind. Which items count as new
  is decided inside the run's lock, so a copy made a moment earlier by hand is never copied twice, and an automatic run
  never moves the "last synced" marker.
- **Automatic syncs stop rather than run as someone who may not.** Every run re-checks the teacher: active account,
  enrolled in the course (an administrator needs no enrolment), holding the sync permission, and still the one the
  schedule is for. If any fails, or the teacher is deleted, the schedule stops and the site administrators are sent a
  message once. A teacher saving the page again starts it. A failure that repeats is told once. One block's trouble never
  holds up the next block's run. Needs Moodle's cron; a category manager who is not enrolled in the course is stopped by
  the enrolment check, by design.
- New table `block_coursesync_schedule` (one row per block, removed with the block, covered by the privacy provider), two
  message providers (`scheduledsync`, `schedulestopped`) and the task `run_schedules`.
- New table `block_coursesync_job` (the last ten finished runs of each block are kept), covered by the privacy provider and
  removed with the block.

### Also in this version

- Everything built as v1.38.1-beta, which was never released on its own (see below).

### Unchanged

- Nothing changes on an existing site until an administrator turns the setting on.

## v1.38.1-beta (build 2026121101, never released on its own: shipped inside v1.39.0-beta)

### Fixed

- **Marks that never reached the gradebook are put there by pulling marks again.** Versions 1.22.0 to 1.37.1 saved a
  pulled mark under a marking workflow without sending it to the gradebook, and v1.38.0 stopped that for new pulls.
  Now **Pull marks** also finds the old ones: a mark that an earlier pull brought across, that is released, that nobody
  has changed since, and that the gradebook has no grade for, is listed as **Updated** with the reason, and ticking it
  puts the grade in the gradebook. Nothing else about the mark changes. A grade a teacher or a grade sync put in the
  gradebook is never touched, and a mark changed here is left as it is.

### Unchanged

- Assignments without a marking workflow, and everything else about marks. The page asks no extra questions of the
  database for them.

### Upgrade

- Update the **destination** site. The source must still have the assignment and share marks for the repair to be
  offered; otherwise, on the assignment's grading page, select the students and set the marking workflow state to
  Released.

### Tested

- PHPUnit 820 tests with `--fail-on-warning` and Behat 69 scenarios, 1778 steps, on Moodle 5.0 to 5.3.
- Each safeguard (mark changed here, not released, newest attempt only, override left alone) failed a test when removed.
- The manual Released step was tried on Moodle 5.0 and 5.3: the gradebook went from empty to the grade.
- A mark that is only a comment, with no number, is not covered.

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

## v1.36.1-beta (build 2026111403, 2026-11-14)

### Changed

- **The privacy declaration says what leaves the site when every attempt is shared.** The notes on what another site can
  read (Site administration > Users > Privacy and policies > Plugin privacy registry) said "latest submitted work" and
  "the student's mark". When an administrator has ticked "Let other sites read every attempt of assignment submissions
  and marks from this site", every attempt each student handed in, with its mark, can be read. Both notes now say so.
  Only the wording changed: nothing is sent or stored differently.

### Unchanged

- No code, schema, setting or permission changed. Two strings were reworded.

### Upgrade

- Nothing to do. If you keep your own copy of the privacy registry text, update it to match.

### Tested

- PHPUnit 792 tests, 4002 assertions, 1 skipped, identical on Moodle 5.0, 5.1, 5.2 and 5.3. That includes the privacy tests
  that check every declared string exists and that the export matches what is declared. phplint, phpcs with no warnings,
  phpdoc, validate, savepoints and `grunt --max-lint-warnings 0` clean.
- Behat was not re-run: only two privacy strings were reworded, and no Behat scenario reads them.

## v1.36.0-beta (build 2026111402, 2026-11-14)

### Added

- **Choose which files of a submission to pull.** On **Pull Submissions**, each uploaded file now has its own tick box
  under **Files**, ticked to begin with. Untick the files you do not need and only the ticked ones come across, with the
  student's online text, if any. The images inside online text are not listed: they always come with the text.
- **Files left out are offered again.** After a pull that left files out, the next preview shows that work as
  **Updated**, with the note "An earlier pull left some of these files out". The files already here are marked
  "already here" and have no box; tick the ones you now want and they are added without touching the rest. It stays on
  offer each time, so leave its files unticked if you meant to leave them out.
- If every file of work with no online text is unticked, nothing is pulled and it is offered again as it was. With
  **Include every attempt**, that holds back the same student's later attempts, as an unticked attempt does.

### Fixed

- **Ticking one student's box could also tick another's.** Core's tick-all script matches groups by the start of their
  name, so student 1's box also reached students 10 to 19 on a page with ten or more students. The groups now end in a
  dash. This is on Pull Submissions, Pull Marks and Pull Grades.

### Unchanged

- Nothing is overwritten, flagged or skipped differently. A file over your course's upload limit still stops the whole
  piece of work (it is not offered file by file). No schema change, no new setting or permission. Two strings are new
  (`subreasonmorefiles`, `submissionsfilehere`) and the two tick-box introductions say more.

### Upgrade

- Nothing to do. An earlier pull is not touched. Work that was pulled complete shows no new offer.

### Tested

- PHPUnit 792 tests, 4002 assertions, 1 skipped, identical on Moodle 5.0, 5.1, 5.2 and 5.3 (780 + 12 new, in
  `submission_files_pull_test`). Each of five deliberate breaks (not keeping files already here, no "more files" offer,
  ignoring the file ticks, counting every file against the run limit, no "nothing left" rule) makes at least one of the
  new tests fail.
- Behat: the whole suite, 69 scenarios and 1775 steps (67 + 2 new, in `assignment_submission_files.feature`), passes on
  5.0, 5.1, 5.2 and 5.3. phplint, phpcs with no warnings, phpdoc, validate, savepoints and `grunt --max-lint-warnings 0`
  clean. phpmd reports older findings in test classes and the upgrade test.
- **Not tried:** a pull between two real sites; a look in a real browser; a page with ten or more students (the
  tick-all fix follows from how core's script matches group names, and is not run with that many).

## v1.35.0-beta (build 2026111401, 2026-11-14)

### Changed

- **Marks removed here are offered again.** Before, a mark that an earlier pull had brought across and that someone then
  removed here (the grade and comment taken off) was skipped for good with "It is not brought back". Now the next preview
  lists it as **New**, with the note "An earlier pull brought this mark across and it has since been removed here, so it is
  offered again. Untick it to leave it out." It has a tick box like any other mark, so it is written only if ticked, and it
  is written into the same record, so nothing is counted twice.
- This applies to **Pull Marks and Feedback**. Pull Submissions already did the same since v1.34.0-beta.

### Unchanged

- A mark that is still here is judged as before: never overwritten, flagged when someone has changed it, skipped when the
  gradebook is locked. No schema change, no new setting or permission. One string was replaced by another
  (`markreasondeleted` by `markreasonreturned`).

### Upgrade

- Nothing to do. A teacher who removed a pulled mark on purpose will see it offered on the next preview and should leave it
  unticked; an unticked mark is not pulled and is offered again each time.

### Tested

- PHPUnit 780 tests, 3908 assertions, 1 skipped, identical on Moodle 5.0, 5.1, 5.2 and 5.3 (one test changed from
  "not brought back" to "offered again", and now also checks the preview and that the ledger row count stays the same).
  With the old rule put back, that test fails.
- Behat: the whole suite, 67 scenarios and 1707 steps, passes on 5.0, 5.1, 5.2 and 5.3. phplint, phpcs with no warnings,
  phpdoc, validate, savepoints and `grunt --max-lint-warnings 0` clean. phpmd reports 2 older findings in code this
  version did not touch.
- **Not tried:** a pull between two real sites, and a Behat scenario for a removed mark (Behat has no step to remove one;
  PHPUnit covers it).

## v1.34.0-beta (build 2026111302, 2026-11-13)

### Changed

- **Submissions removed here are offered again.** Before, work that an earlier pull had brought across and that someone
  then removed here (a teacher removing the submission, say) was skipped for good with "It is not brought back". Now the
  next preview lists it as **New**, with the note "An earlier pull brought this across and it has since been removed here,
  so it is offered again. Untick it to leave it out." It has a tick box like any other line, so it is written only if
  ticked, and it is written into the same record, so nothing is counted twice. With "Include every attempt", a single
  removed attempt comes back on its own as the same attempt, without touching the others.
- This applies to **Pull Submissions** only. A mark removed here after it was pulled is still not brought back by
  **Pull Marks and Feedback**; say if you want the same for marks.

### Unchanged

- Work that is still here is judged as before: never overwritten, flagged when someone has changed it. If a student has
  since started new work in the removed one's place, that new work is the one in the way and is left alone. No schema
  change, no new setting or permission. One string was replaced by another (`subreasondeleted` by `subreasonreturned`).

### Upgrade

- Nothing to do. A teacher who removed pulled work on purpose will see it offered on the next preview and should leave it
  unticked; unticked work is not pulled and is offered again each time.
### Tested

- PHPUnit 780 tests, 3902 assertions, 1 skipped, identical on Moodle 5.0, 5.1, 5.2 and 5.3 (779 + 1 new; one test changed
  from "not brought back" to "offered again"). With the old rule put back, both the changed test and the new one fail.
- Behat: the three assignment features (15 scenarios, 519 steps) pass on 5.0, 5.1, 5.2 and 5.3. The rest of the suite was
  not re-run: nothing else reads the changed rule. phplint, phpcs with no warnings, phpdoc, validate, savepoints and
  `grunt --max-lint-warnings 0` clean.
- **Not tried:** a pull between two real sites, and a Behat scenario for a removed submission (Behat has no step to remove
  one; it is covered by PHPUnit).

## v1.33.0-beta (build 2026111301, 2026-11-13)

### Changed

- **Pull Submissions and Pull Marks and Feedback: choose which work to pull, one collapsible section per student.** The
  two pages now work as Pull Grades does. After a table of counts per assignment, each student has a section of their
  own - click the name to open or close it; it opens by itself when it has something to pull or something that was kept.
  Every line that would be written (**New** or **Updated**) has a tick box, ticked to begin with; the box at the top of a
  student's section ticks or unticks all of theirs and **Select all / none** does the whole page. This replaces the
  one box per assignment, so a single student's work in an assignment can now be left out.
- **What is left unticked is not pulled and is not remembered.** It is skipped with its own reason ("You left this
  unticked"), writes nothing and records nothing, so the next preview offers it again. It is also not fetched and does
  not use up the pull's 512 MB limit for file data, so it cannot push ticked work out.
- **Every attempt: a box for each attempt.** With "Include every attempt" on, each attempt has its own box. For
  submissions, an attempt that would be written but is left unticked holds back that student's later attempts of the
  same assignment, as a failed one does, so their history has no hole (an attempt that is already here has no box and
  holds nothing back). Marks leave no hole to guard against, so each attempt's mark is pulled on its own.
- **Ticking nothing still pulls nothing**, as before. A form that did not come from the preview (no tick information at
  all) also pulls nothing, rather than everything.
- The three tables per page (kept, skipped, to pull) are gone: every line now shows its own result, and the section
  header counts them. Button texts are now **Pull the ticked work** and **Pull the ticked marks**.

### Unchanged

- What is pulled, and what is never overwritten, is as in v1.32.1-beta. No schema change, no new setting or permission.
  Ten strings that only the old tables used were removed; seven were added.

### Upgrade

- Nothing to do. Pull Grades is as in v1.32.1-beta.

### Tested

- PHPUnit 779 tests, 3877 assertions, 1 skipped, identical on Moodle 5.0, 5.1, 5.2 and 5.3 (771 + 8 new). Seven of the
  eight fail when the not-chosen check is removed; the eighth asserts that nothing is held back and so passes either way.
- Behat, the whole suite: 67 scenarios, 1707 steps, all passed on 5.0, 5.1, 5.2 and 5.3. phplint, phpcs with no warnings,
  phpdoc, validate, savepoints and `grunt --max-lint-warnings 0` clean.
- **Not tried:** a pull between two real sites with this version, and a look at the pages in a real browser beyond the
  JavaScript scenario that switches the boxes.

## v1.32.1-beta (build 2026111002, 2026-11-10)

### Fixed

- **A student's name was not escaped in the new tick-box labels on the Pull Grades page (v1.32.0-beta).** For a student
  with no matching account here, the name shown is the username the other site sent, and the labels of the tick boxes
  (one per grade or attempt, and the select-all for a student) put it into the page as it came. A username with markup
  in it could have run script in a teacher's browser. The student's section title already escaped it; the labels now do
  too, from one escaped copy per section. **Upgrade from v1.32.0-beta** if you installed it.

### Unchanged

- Everything else is as in v1.32.0-beta (choosing which grades to pull, a section per student): see
  [changelog.md](changelog.md). No schema change, no new string, setting or permission.

### Upgrade

- Tested on Moodle 5.0, 5.1, 5.2 and 5.3: the whole Behat suite (65 scenarios, 1634 steps) on each with the v1.32.0-beta
  code; after the fix, phpcs with no warnings and the grade and quiz-attempt pull features (8 scenarios, 264 steps) on 5.1.
- **Not tried:** a test that feeds in a hostile username (the fix is checked by reading the code and by the existing
  tests still passing), and the fix on 5.0, 5.2 and 5.3 (plain PHP, no version-specific code).

## v1.32.0-beta (build 2026111001, 2026-11-10)

### Added

- **You choose which grades to pull.** On the **Pull Grades** page every grade, and every quiz attempt, that would be
  written now has a tick box, ticked to begin with. Untick what you do not want and press **Pull the ticked grades**
  (**Pull the ticked grades and attempts** when quizzes are involved). Only what is ticked is written. What you left
  out is not remembered as pulled, so the next preview offers it again, and the page says "You left this unticked".
  Pressing the button with nothing ticked writes nothing and says so.
- **The page is grouped by student, and each student folds away.** Grades and quiz attempts for one person sit in one
  section, headed by their name and username and small counts ("1 to pull", "1 kept", "1 skipped"). A section opens
  by default when it has something to pull or something kept as it was; the rest start closed. Closing a section
  does not untick anything in it. Each section has its own select-all box, and there is one for the whole page.
  What is not about one student - a whole activity skipped, say - is listed last. The per-activity count tables
  stay as they were. Without JavaScript the sections stay open and the boxes still work.
- **Attempts and the quiz grade stay together.** If one of a student's attempts at a quiz is left unticked, the grade
  an earlier pull set for that quiz is **not** taken away, so the student is never left without a grade.

### Changed

- The button no longer shows a count (it could not follow your ticks): **Pull the grades (3)** is now **Pull the
  ticked grades**, and **Pull grades and attempts (3)** is **Pull the ticked grades and attempts**.
- The old lists "Grades to pull", "Kept as they were" and "Skipped", and the same three for attempts, are replaced by
  the student sections; the same facts are in each row's result and reason.

### Unchanged

- A pull still decides for itself what may be written. A tick can only narrow a pull: it cannot make a locked grade,
  a grade someone here set, or a student outside your groups get written. A pull started without the form (older
  links) pulls everything as before.
- No schema change, no new setting and no new permission. The upgrade only refreshes the plugin's caches, for the
  new strings.

### Upgrade

- Tested on Moodle 5.0, 5.1, 5.2 and 5.3: PHPUnit 771 tests (7 new) on each; Behat for the grade and quiz-attempt
  pull features on each (grade pull 6 scenarios / 189 steps including the new JavaScript one; quiz attempts 2 / 75),
  then the whole Behat suite on each: 65 scenarios, 1634 steps, all passing. phplint, phpcs with no warnings, phpdoc,
  validate, savepoints, the JavaScript build and the Gherkin lint on 5.1. Four mutations of the new code were each
  caught by a test.
- **Not tried:** the page in a real browser for spacing and the folding, a course with hundreds of students, and a
  pull between two real sites.

## v1.31.0-beta (build 2026110501, 2026-11-05)

### Added

- **The sections on the "Choose what to copy" page can be opened and closed.** Inside each group the activities are
  listed under the section they are in on the other course. A section's name is now a button: it folds that section's
  activities away or opens them again, and a count beside the name says how many activities it holds. This is for
  courses with many sections, where the page was a long scroll.
  - **What starts open.** A section starts **open** when it holds a new or changed activity, or one that carries the
    identity of a synced activity Course Sync did not put there. The rest start **closed** - but only when there is
    something new or changed to look at. With nothing new anywhere, every section starts open, so the page still shows
    everything it did before.
  - **Closing a section does not untick anything.** The activities of a closed section are hidden, not removed, so
    what is ticked in them is still copied.
  - **Select this section** next to a section's name ticks the new and changed activities in that section only (never
    what is already here, as with Select all). **Expand all** and **Collapse all** sit beside Select all and Select
    none; Expand all also opens the four groups.
  - Without JavaScript every section stays open.

### Unchanged

- Nothing is copied differently: the same activities are offered, in the same order and the same state, and the form
  sends the same fields. Only how the lists are shown changes.
- No schema change, no new setting and no new permission. The upgrade only refreshes the plugin's caches, for the
  three new strings and the new `styles.css`.

### Upgrade

- Tested on Moodle 5.0, 5.1, 5.2 and 5.3: Behat 62 scenarios (the 5 new ones among them) and 1537 steps on each,
  phplint, phpcs with no warnings, phpdoc, validate, savepoints, the JavaScript build and the Gherkin lint. PHPUnit was
  not re-run: nothing on the server side changed except the page's markup, and the 764 tests of v1.30.0-beta do not
  touch it.
- **Not tried:** a look at the arrow and spacing in a real browser, and a course with a very long list of sections.

## v1.30.0-beta (build 2026110401, 2026-11-04)

### Added

- **Pull every attempt of an assignment, not only the latest.** Until now a submissions pull and a marks pull brought
  across one attempt per student, the latest they handed in. With this version a teacher can tick **Include every
  attempt each student handed in, not only the latest** on the *Pull submissions* and *Pull marks and feedback* pages
  and press **Update the preview**. Nothing is written by that. It is **off** unless both sites switch it on (below).
  - **Each attempt arrives as the same attempt.** Attempt 2 on the other site is attempt 2 here, with a record of its
    own, and exactly one attempt is left marked as the latest. Nothing is reopened and no setting of the assignment
    is changed. Drafts, and attempts that were reopened but not handed in, never travel.
  - **Work already here is never replaced.** If a student already has different work for an attempt it is kept and
    listed, and the attempts *after* it wait until it is sorted out, so the two histories are not mixed. The attempts
    before it still come across. An attempt that cannot be brought (a file that does not arrive intact, a file over
    the course's limit, the 512 MB limit for one pull) holds back that student's later attempts, so there is no gap.
    The next pull carries on.
  - **A mark goes onto the same attempt, and only onto work it was given for.** If the student's submissions were
    pulled, a mark goes only onto an attempt recorded as that same attempt from the other site. It is never put on the
    student's own different work, and no attempt is made up to hold a mark. Only the **newest** attempt's mark changes
    the gradebook, the student's marking workflow state or a grade sync override; an earlier attempt's mark is history.
    A gradebook grade that is locked stops all of a student's attempts. Under a marking workflow on the other site only
    the newest mark is known to be released, so earlier ones are not pulled, and the page says so.
  - **The two ways of pulling do not mix for one student.** A pull of the latest alone writes the newest attempt over
    the first, so once a student's attempts or marks have been pulled it leaves that student alone and says why.
    Pulling every attempt again is always safe, and it puts a copy made the old way back to the attempt it really was,
    if nobody has touched it.
  - **The preview and the history.** A student's attempts are listed together, oldest first, with an **Attempt** column
    on the marks tables, and the counts are labelled as attempts. An assignment here that allows fewer attempts than
    the other site has gets a warning, not a stop: every attempt is still written. The history says "Submission
    attempts pulled" or "Mark attempts pulled", and still keeps counts only.
- **Two new settings**, both **off**: *Let other sites read every attempt of assignment submissions and marks from this
  site* (the source) and *Let teachers pull every attempt of assignment submissions into this site* (the destination).
  They are in addition to the submissions and marks switches and permissions, which still apply. There is **no new
  permission**.
- **The source tells the destination what it offers.** `block_coursesync_ping` returns a list of features, which
  contains `attempts1` while the source's switch is on. A destination asks for every attempt only of a source that
  says so, and otherwise refuses with a message, rather than pulling less than it was asked for or sending a
  parameter an older source would reject.
- **Web service functions.** `block_coursesync_get_submissions` and `block_coursesync_get_marks` take an optional
  `allattempts`, and `block_coursesync_get_submission_file` and `block_coursesync_get_mark_file` an optional
  `attemptnumber`. Without them every answer is exactly as before. The functions that describe an attempt and the
  ones that serve its files use the same rule for which attempts exist, so a file is served only for an attempt that
  was described: never a draft, never a student the gradebook does not list.

### Changed

- **Long pulls no longer time out or lock the session.** Confirming a sync, a grade pull, a submissions pull or a marks
  pull now raises the time and memory limits for that request, and releases the session lock, so the teacher's other
  tabs keep working during it. Previews are untouched.
- **Large courses are asked about in groups.** A submissions or marks pull of many students sends them to the source in
  groups of at most 400 student-and-assignment pairs per call (100 when every attempt is asked for), instead of naming
  every student in one request. The answers are put back together per assignment, so no student is dropped. The group
  size was estimated from the number of queries and then measured on test sites (see Upgrade, below).
- **Serving a file no longer rebuilds the student list for every piece.** `get_submission_file` and `get_mark_file`
  look up the one student named, with the same checks as before.

### Fixed

- **A failing pulled mark could add an attempt here.** Since v1.22.0, pulling a mark that fails the pass mark into an
  assignment set to reopen until the student passes made mod_assign add a new, empty attempt for the student - one the
  other site never described - and the pulled mark then looked missing. A marks pull now never reopens an assignment.
  It only affected assignments with that setting and a pass mark in the gradebook.
- Two LOW findings from a security review of the whole plugin (no critical, high or medium findings): the pull pages
  called `format_string()` without the course context for a checkbox label. Output was already escaped.

### Unchanged

- A source from before this version is pulled from as before, one attempt per student. Asking it for every attempt is
  refused with a message.
- Submissions and marks pulled with earlier versions are kept and keep working: the upgrade gives each record the
  attempt it was written to, read from the submission or grade it points at.
- The latest-only pull is the default and works as it did, except for the student whose attempts were pulled (above).

### Upgrade

- **Schema change.** `block_coursesync_submission` and `block_coursesync_mark` gain `attemptnumber`, and their unique key
  changes from (assignment, user) to (assignment, user, attempt). The upgrade step (2026110401) adds the column, fills
  it, adds the new key and only then drops the old one, checking each part first, so it can be run again if it stops
  part-way. It was tried on PostgreSQL (17.11 on the main test site) and MariaDB 10.11.
- To use the feature, upgrade **both** sites, then switch it on on both. Nothing needs doing on a source that is not
  asked for it. The built-in "Course Sync" web service already contains the functions; a service built by hand needs
  nothing added.
- Tested on Moodle 5.0, 5.1, 5.2 and 5.3: PHPUnit 764 tests and Behat 57 scenarios on each.
- **Tried between separate test sites over HTTPS** (five Moodle installs, 12 pairs: every source against every destination
  of a different version). Attempts, files, marks, comments, the latest flag and the gradebook arrived as the source had
  them, and the pages worked in a logged-in session. A pull of 10,000 attempts with 3,400 files was checked the same way.
  On those small test servers the slowest call that describes attempts took 3.8 seconds when it was asked about 100
  students with 100 attempts each, the most a source will describe, against the 20-second limit; a call for 100 students
  with 3 attempts each took 0.16 seconds.
- **A very large pull is one long request.** Pulling 10,000 attempts and their files took about 3½ minutes through the
  page. The time limit is raised for it, so PHP does not stop it, but a reverse proxy in front of the site with a shorter
  timeout would. Each attempt is saved on its own, so a pull that is cut off keeps what it had written and the next pull
  carries on from there.
- **Not tried:** a production-sized site, real network delay, a live MariaDB or MySQL pair (those are covered by PHPUnit
  and CI), a source from before this version, or cutting a long pull off part-way.

## v1.29.1-beta (build 2026110301, 2026-11-03)

### Changed

- **The Choose page folds.** "Ready to copy", "Changed since it was copied", "Already on this course" and "Question
  content" are each a collapsible block (a native `<details>`, no script) with the number of rows in its title, so
  a long list no longer has to be scrolled past to reach the next one. "Ready to copy" and "Changed" start open;
  "Already on this course" and "Question content" start closed, except when there is nothing new or changed to look
  at, or the already-here group carries the collision warning. Ticks inside a closed block still count: Select all,
  Select none and the form submit reach them as before.

### Unchanged

- No schema change, no new strings, no change to what is copied or how. Nothing needs doing on the source site.

## v1.29.0-beta (build 2026110102, 2026-11-01)

### Added

- **Sections carry more across.** `block_coursesync_get_sections` now also returns each section's description, the
  activities in it in order, and the files its description uses; a new function `block_coursesync_get_section_file`
  serves those files in chunks (course context, `course`/`section` area only, the section must belong to the course
  asked about). A section made here gets the source's description and its files; one adopted from a same-number
  section gets them only if its description is empty. Descriptions are cleaned; a file that cannot be fetched is
  counted in the result and never fails the run.
- **Activities keep their order within a section.** A new activity is placed before the next one that follows it on
  the source and is already in that section here, whatever order they are copied in. Only the new activity is
  placed, so an arrangement made here is not undone.
- **The Choose page groups activities by section**, in the other course's order, under the section names. If the
  source cannot say, the list is flat as before.
- **Update existing sections (opt-in).** An unticked checkbox on the Choose page: pairs every source section (a
  missing one is made) and gives each the source's name and description. A source section with no name or
  description never blanks one here; visibility is never touched. It works even when no activity is ticked.

### Unchanged

- A source from before this version sends none of the new fields; nothing about descriptions or order is touched,
  and activities still go in the right sections.

### Upgrade

- No schema change. Upgrade both sites; on the source the built-in "Course Sync" web service gains
  `block_coursesync_get_section_file`, but a service built by hand needs it added (without it, descriptions arrive
  without their files).

## v1.28.0-beta (build 2026110101, 2026-11-01)

### Added

- **Copied activities go in the same section as on the other site.** The destination now asks the source for its
  sections (new function `block_coursesync_get_sections`) and pairs each with a section here. An activity lands
  in the section that stands for its source section; sections that are missing are made, up to the one needed
  and in source order, with the source's names, and hidden if the source's are. A source section with no pairing
  takes the section here with the same number if nothing has claimed it (so a course that already syncs keeps
  its sections), and is renamed only if it had no name. Sections someone named or arranged are never renamed,
  hidden or moved. The result says how many sections were added.
- The pairing is stored by section, not by number (new table `block_coursesync_section`), so it survives
  sections being moved or inserted on either site. Deleting a paired section here just pairs it again next time.
- `block_coursesync_get_activity` also returns `visibleold`: what the activity goes back to when its section is
  shown. An activity from a hidden source section now comes back as it was when the section here is shown.

### Fixed

- **The "Choose what to copy" tables now line up.** Every table on the page (the activity groups and *Question
  content*) uses the same fixed column widths, so Activity, Type, Modified and Status start in the same place from
  one table to the next instead of each table sizing its own columns. Layout only (`sync.php`).

### Unchanged

- A source that cannot list its sections - an older version, or a web service built by hand without the new
  function - changes nothing: activities go in by section number as before, and the result says so.
- Not in this version: section descriptions, the order of activities within a section, updating the names of
  sections that already exist, and grouping the Choose page by section.

### Upgrade

- Adds one table. On the source site the built-in "Course Sync" web service gains the new function when the plugin
  is upgraded; a service built by hand needs `block_coursesync_get_sections` added to it.

## v1.27.0-beta (build 2026102003, 2026-10-20)

### Changed

- **"Choose what to copy" is now two sections, still one form and one button.** *Activities* is the list as
  before. *Question content* is new: each Question bank, and, for each quiz, a row "Questions in <quiz>" that
  copies the quiz's questions without the quiz (this replaces the "Questions only" column of v1.26.0).
  A Question bank no longer appears among the activities; a quiz is in both lists, ticked in the first it is
  copied whole, ticked in the second only its questions are. Question banks are ticked, selected and updated
  exactly as before. Nothing changes in the run, the lock, the last-synced marker or the history.
  Behat's field for a quiz's questions is now "Questions in <quiz>".

## v1.26.1-beta (build 2026102002)

### Fixed

- **The v1.26.0 workflow stopped at the Grunt step.** The Gherkin lint refused `tests/behat/quiz_sync.feature`
  for a blank line left at the end of the file ("Multiple empty lines are not allowed"), so no job reached
  PHPUnit or Behat. Tests only; no plugin code changed since v1.26.0.

## v1.26.0-beta (build 2026102001)

### Added

- **Copy a quiz's questions without the quiz.** Each quiz on the "Choose what to copy" page has a new
  "Questions only" checkbox. Ticking it copies the quiz's questions, and the categories they sit in, into this
  course's shared question bank, and creates no quiz. Nothing is left behind that a later run would take for the
  quiz, so the quiz stays on offer as new, and the run does not move the last-synced marker past it.
  - The questions are treated as they are with a whole quiz: reused by their ID number, and given a new version
    when the source has edited them since (v1.25.0).
  - Ticking the quiz itself as well copies the whole quiz and the questions-only box is ignored.
  - The results show a "Questions copied" row for the quiz, and the history lists it under the other results.
  - A Question bank activity could already be copied alone; this is for questions that sit in a quiz.
  - No schema change.

### Tests

- The questions arrive and no quiz is made; a second run after a source edit adds a version, and one with no
  edit adds none; ticking the quiz too copies the quiz; another activity type is untouched. The first two fail
  with the feature off (checked). A Behat scenario copies a quiz's questions alone.

## v1.25.0-beta (build 2026101901)

### Added

- **A question edited on the source is carried across.** Until now a question was copied once and then
  reused by its idnumber for ever, so editing it on the source never reached the destination, and editing
  a question did not even mark its quiz or Question bank as changed.
  - The source now counts a quiz as changed when a question it uses changed (the questions in its fixed
    slots, and everything in the categories its random slots draw from), and a Question bank as changed
    when a question in it did. Both then show as "Changed since it was copied" as any other change does.
  - On the destination, a question that was edited gets a **new version on the same bank entry**, so every
    quiz that uses it follows, and nothing is duplicated. The results page says how many were updated.
  - A question somebody edited **here** is not overwritten: if the newest version is not the one Course
    Sync wrote, it is left as it is and the results page counts it.
  - New table `block_coursesync_question` remembers, per bank entry, the version Course Sync wrote and a
    fingerprint of what the source sent. It holds nothing about a person. A question copied before this
    version has no row: it is updated if the source changed it after the copy and nobody edited it here,
    and otherwise its current state becomes the baseline. A source on an older version sends no change
    time for a question, so its questions only get a baseline, never an update.
  - A quiz kept as the old edition (because people have attempted it) points at the same bank entries, so
    it too uses the newest version of an edited question for new attempts.

### Fixed

- **Replacing a Question bank failed on Moodle 5.2 and 5.3.** The new bank was moved into the old one's place, and
  5.2+ refuse to move a module that is never shown on the course page (a Question bank sits hidden in section 0):
  "Modules with FEATURE_CAN_DISPLAY set to false can not be moved from section 0". The copy was rolled back and the
  results page said the update failed. Such a module is no longer moved. Found by the live check of question edits.

### Tests

- A Question bank can take its predecessor's setup (fails on 5.2 and 5.3 without the fix).
- A source edit makes a new version on the same entry; an unchanged question adds none; a question edited
  here is kept and counted; a question from before tracking is updated only if untouched here; a question
  edit makes its quiz and its bank count as changed. The version tests fail without the change (checked).

## v1.24.5-beta (build 2026101506), v1.24.5-beta)

### Changed

- **Supports Moodle 5.0 to 5.3** (`$plugin->requires` 2025041400, `$plugin->supported` 500-503;
  it was 5.1 only). Found by running the whole PHPUnit suite on 5.0, 5.2 and 5.3 sites, then
  pulling a course with a page, forum, assignment, label and a quiz with a random slot between
  every pair of 5.0, 5.1, 5.2 and 5.3:
  - 5.2 removed `ASSIGN_ATTEMPT_REOPEN_METHOD_NONE`, so every assignment sync failed. A source's
    "none" now becomes "manual" on a 5.2+ site.
  - 5.2 no longer gives a random quiz slot the question type "random" (it is null, with a
    `random` flag), so Pull Attempts treated every quiz with a random question as changed and
    skipped all its attempts. Both ends now say "random" for such a slot.
  - 5.2 deprecated `course_delete_module()` and `moveto_module()`. They now go through
    `local\course_modules`, which uses the course format actions where they exist.
- The CI workflow runs MOODLE_500 to MOODLE_503, each with its own PHP and database minimums.
- The Behat quiz scenario adds its random question with a new step, `quiz "X" has a random question from
  category "Y" on page N`. 5.2 removed the "random" type from core's questions generator, so the old setup row
  failed there. Tests only; no plugin code changed. Behat passes on 5.1, 5.2 and 5.3 locally and on 5.0 to 5.3 in CI.

### Fixed

- **Privacy: the grade `itemnumber` is declared and exported, and a deleted user's runs go with them.**
  `block_coursesync_grade.itemnumber` was the one column of the pull tables the provider did not
  declare or export (it only says which grade of an activity a row is). The `user_deleted` observer
  forgot a user's pulled grades, attempts, submissions and marks but kept the sync runs they started,
  leaving a user id that pointed at nobody; it now removes those too. Another user's runs stay.
- **The private-address check refuses `::ffff:0.0.0.0` and the SIIT form `::ffff:0:a.b.c.d`.** Every other
  IPv4-mapped address (`::ffff:127.0.0.1`, `::ffff:169.254.169.254`, ...) was already refused, because
  Moodle's `address_in_subnet()` unwraps it, but the mapped all-zeros address and the SIIT twin got through.
  `remote_url` now judges any mapped address by the IPv4 address inside it and blocks `::ffff:0:0:0/96`.
  Only an address an administrator enters is checked, and the private-address override is still off by default.

### Added

- **Pull Grades says when the other site is too old to send manual grade items.** A source
  from before v1.24.0 ignores the request for manual items and answers with activity grades
  only, which looked exactly like a course with none. When no manual item comes back, the
  pull now asks the other site's ping for its Course Sync version, and if it is older than
  v1.24.0 (or reports none) the results page says so and tells the teacher to upgrade it
  there. A source that did send manual items is never asked, and a ping that fails adds no
  note. This costs one extra small request only on pulls that returned no manual items.

### Tests

- A source reporting an older version, and one reporting no version, are noted; a current
  source with no manual items, one that sent manual items, and a ping that fails are not.
  The first two fail without the check.

## v1.24.4-beta (build 2026101505)

### Changed

- **The Pull Grades page heading** (and its page title and breadcrumb) now uses title case,
  to match the button that leads to it.
- **The copyright holder in every file header** is now Bill White, in place of the
  placeholder "Course Sync project".

## v1.24.3-beta (build 2026101504)

### Changed

- **The block's buttons are in a new order**, following the way a teacher works: Check Now,
  See Changes, Pull Submissions, Pull Marks and Feedback, Pull Grades, View sync history,
  Manage the Connections. Their labels now use title case. The Pull submissions, marks and
  grades buttons still appear only where that pull is switched on and allowed.

### Privacy

- **The sync history's privacy declaration and export now cover every column.** Six columns
  of `block_coursesync_run` were stored against the person who started a run but were
  neither declared nor exported: the skipped and failed counts, the list of skipped and
  failed activities, the error, the point in time the run asked about, and whether it moved
  the last-synced marker. All six are declared (with strings) and exported.

### Tests

- The privacy test that compares the export with the declaration expects the six new fields.
- The Behat features look for the new button labels.

## v1.24.2-beta (build 2026101503)

### Security

- **Markdown from the other site is converted to cleaned HTML on the way in.** Moodle's
  `clean_text()` leaves Markdown that has no tags in it untouched, so a link such as
  `[click](javascript:alert(1))` stayed live, and question text and a question
  category's description are shown by core without cleaning. Every text that arrives
  with a format - activity descriptions, question text, feedback and answers, book
  chapters, lesson pages and answers, quiz overall feedback, page content, assignment
  and workshop and feedback text, assignment mark comments and online text - is now
  turned into HTML if it is Markdown, cleaned, and stored with the HTML format. Other
  formats are cleaned as before.

- **A request to a site name that cannot be looked up is refused.** Just before each
  request the address is checked and the connection pinned to what was checked. A
  name that gave no address skipped both, and the connection then looked the name up
  again unchecked, so a name that failed once and answered `127.0.0.1` the next time
  would get through. It is now refused with the "address could not be looked up"
  message. Saving an address still does not need DNS. Sites given as an IP address
  are unaffected.

### Changed

- Text the other site sent as Markdown is stored here as HTML. It reads the same, but
  it is edited in the HTML editor from then on.

### Tests

- A name that does not resolve is refused at request time and one that does is
  pinned (the first fails without the change).
- Markdown with `javascript:` links in a description, a setting, a child record and a
  question (four places in all); other formats keep their format; each fails without
  the conversion.

## v1.24.1-beta (build 2026101502)

### Security

- **A manual grade item with a grade range this site cannot hold is skipped.** The
  other site's range and name for a manual item went straight into a new gradebook
  item. A range that is not a finite number, is larger than the gradebook's columns
  hold, or has its top at or below its bottom made the insert fail partway through a
  pull, leaving an error page and the grades before it already written. Such an item
  is now skipped with the usual "grade range cannot be converted" reason, and a name
  longer than 255 characters is cut.

- **A question category's name and description are cleaned when they arrive.** They
  were saved as the other site sent them, and core shows a category's description
  without cleaning it, so script from a modified source could run in a teacher's
  browser. The name is cleaned as text and cut to 255 characters. The description is
  cleaned for its format, and a Markdown one is converted to HTML first, because
  Moodle's own cleaning leaves a Markdown link such as `[x](javascript:...)` alone.
  An unknown format becomes HTML.

### Tests

- A category planted with script (HTML and Markdown) and an unknown format.
- Skipped for each kind of unusable range (too large, too small, overflowing,
  top below bottom, empty) and a long name cut; each fails without the fix.

## v1.24.0-beta (build 2026101501)

### Added

- **Grade sync now pulls manual grade items.** Items added by hand in the source
  course's gradebook (no activity behind them) were never pulled, because grade sync
  only looked at activities Course Sync had copied. They now come across with their
  grades and feedback. A manual item that is not here yet is created in the course's
  gradebook the first time a grade is written to it, named as on the other site and
  with the same range or scale; the preview creates nothing. It is found again by
  its idnumber (`coursesync-manual-<id on the other site>`), so renaming it here does
  not break the pairing. The same rules as any pulled grade apply: a different grade
  given here is kept and flagged, and a locked grade or item is skipped.
- Pulling grades now asks the other site even when nothing in the course was copied,
  since manual items need no copy.

### Notes

- A manual item on a scale this site does not have is skipped with the usual
  "different scale" reason; no scale is made up.
- A manual item already in the gradebook here is not paired by name with one on the
  other site; only items this plugin created are.
- The other site must run this version to send manual items. An older one ignores
  the request and sends activity grades only.

### Tests

- Source side: manual items sent only when asked for. Pull side: create and grade,
  preview creates nothing, found again and updated, a changed grade kept as a
  conflict, two items counted separately, unknown scale skipped, and a real source
  course end to end.

## v1.23.6-beta (build 2026101008)

### Security

- **The other site's reason for skipping an assignment is checked against a list.**
  The reason became part of a language string name, so a made-up or newer one showed
  as a broken "[[subreason...]]" with a debugging notice. A reason this version does
  not know is now shown as "unknown" with a note to update Course Sync on both sites.
- **A file transfer stops once it is longer than the other site said the file was.**
  Only the sizes the other site claimed were checked, so a site that kept sending
  could fill the temporary disk before the checksum was tried. The partial file is
  removed on any failed transfer.
- **A site no longer serves a file left behind in emptied online text.** A file in an
  assignment's online-text area is served only while the submission's text is not
  empty, which is exactly what the submission is described as holding.

### Changed

- The privacy descriptions now say assignment marks are shared and that their
  usernames are sent, as submissions already were.

### Tests

- A unit test for `question_cleaner` (every place text can sit, each format, files
  and unformatted strings), and tests for each change above.

## Unreleased (build 2026101007, v1.23.5-beta)

### Security

- **A permission taken away on one assignment is now respected by submission and
  marks pulls.** A pull checked the right to grade and to edit submissions for
  the whole course only, so a prohibit or override set on a single assignment was
  ignored and work could still be written into it. Each assignment is now checked
  itself; one that fails is skipped with its own reason
  (`subreasonnomodulepermission`) and the other site is not asked about it. The
  rest of the pull carries on.

## Unreleased (build 2026101006, v1.23.4-beta)

### Fixed

- **A pulled submission that a teacher has since reopened is no longer replaced.**
  Reopening an assignment for another attempt makes the earlier submission "not the
  latest". If the source then changed, the next pull treated the earlier copy as
  untouched, replaced it, and marked it the latest again, leaving it and the new
  attempt both marked latest, so assign could pick the wrong one (and a mark could
  land on it). A copy that is no longer the latest attempt is now reported as
  changed here (`subreasonchanged`) and left alone.

## Unreleased (build 2026101005, v1.23.3-beta)

### Security

- **Online text and feedback comments from the other site are now cleaned.** An
  assignment submission's online text and a mark's written comment were stored
  exactly as the source sent them, against the rule that everything from the
  other site is cleaned. Both are now cleaned with the rest of the answer, in
  their own format, before anything is written. mod_assign already cleans these
  when it shows them; this protects what reads the stored text directly
  (exports, plagiarism tools, downloads). Work already pulled is not changed.
  Deciding whether work already here is "the same" as the source's now compares
  the cleaned text, so cleaning does not turn identical work into a conflict.

## Unreleased (build 2026101004, v1.23.2-beta)

### Fixed

- **A source with no usable maximum could stop a marks pull with a fatal error.**
  A mark was scaled by dividing by the source assignment's maximum; a maximum of
  zero (or one that arrived as infinity, such as `1e999`) gave a division by zero
  that nothing caught, so the page died and no history row was written. A
  maximum that is not a finite number, or is negative, now makes the whole answer
  bad (`errorbadresponse`); a zero maximum skips that assignment with its own
  reason (`markreasonbadmax`). A mark that is not a finite number is refused the
  same way.
- **A mark outside what the assignment can hold is no longer written.** After
  scaling, a mark below zero or above the assignment's maximum here was written
  as it came (a negative grade is what assign reads as "not graded"). It is now
  skipped with `markreasonoutofrange`.

## Unreleased (build 2026101003, v1.23.1-beta)

### Security

- **Question text from the other site is now cleaned.** A question bank or quiz
  sync stored the text of each question exactly as the source's XML fragment
  held it, so script placed in question text, feedback, an answer or a hint on
  the source was stored on this site, against the rule that everything from
  the other site is cleaned. `question_cleaner` now cleans every formatted
  field (and the name) after the XML is parsed and before it is saved. Questions
  already copied are not changed.

## Unreleased (build 2026101002, v1.23.0-beta)

### Added

- **Choose which assignments a submissions or marks pull covers.** The preview
  now has a tick box beside each assignment (ticked where there is something to
  write), and **Pull the ticked assignments** pulls only those; the others wait
  for a later pull. Ticking nothing pulls nothing, and says so. The source is
  asked only about the ticked assignments. A selection can only narrow a pull:
  `submission_pull` and `marks_pull` take an optional list of source course
  module ids, and an id that is not one of the course's copies matches nothing.
  No schema change.

### Changed

- The buttons on the two preview pages read **Pull the ticked assignments**
  (they used to carry a count, which a selection would make wrong).

## Build 2026101001, v1.22.0-beta

### Added

- **Assignment marks and written feedback can be pulled.** Off by default on
  both sites, with its own switches (`allowmarksexport`, `allowmarkspull`) and
  permissions (`block/coursesync:exportmarks`, held by no role;
  `block/coursesync:pullmarks`, editing teachers and managers) - sharing grades
  or submissions does not share what a teacher wrote. A teacher previews, then
  pulls: for each student of a copied or linked assignment, the **mark for the
  attempt the submission pull carries** (their latest handed-in attempt), the
  teacher's written comment, and files embedded in the comment.
  - Written through mod_assign's own `update_grade()`, so the **grader screen
    and the gradebook agree** - this is what grade sync's override could not do.
    The person pulling is recorded as the grader; who graded on the other site
    is not carried.
  - **Marks sync takes over from grade sync for an assignment.** A gradebook
    override that grade sync wrote, and nobody has touched since, is removed
    once the real grade is in; an override a teacher changed stays. Grade sync
    then leaves a student alone once a marks pull has written their mark (the
    page says so).
  - A mark is written only where the student has none here, or where an earlier
    pull wrote it and nobody has touched it since; anything else is flagged and
    left as it is, a mark a teacher removed is not brought back, and a change
    made here is not flagged again while the source is unchanged.
  - Point grades only: a scale, an ungraded assignment, a team assignment, a
    locked gradebook grade, or a comment where this assignment's comments
    feedback is off are skipped with the reason. A mark is scaled if the two
    assignments are out of different totals. Under a marking workflow only a
    released mark is sent, and it lands released.
  - The person pulling needs `mod/assign:grade` in the course as well.
- New external functions `block_coursesync_get_marks` and
  `block_coursesync_get_mark_file` (a comment's file, for a mark that would be
  described, never a teacher's or an unreleased one).
- New table `block_coursesync_mark` (the upgrade step creates it); course reset
  of assignment submissions, user deletion and the privacy provider cover it.

### Changed

- `grade_pull::release()` and `untouched()` are public, so the marks pull can
  take away a grade sync override by the same rule.
- Sync history labels a marks pull **Marks**.

## Unreleased (build 2026100501, v1.21.0-beta)

### Added

- **Assignment submissions can be pulled.** Off by default on both sites, with
  its own switches (`allowsubmissionexport`, `allowsubmissionpull`) and its own
  permissions (`block/coursesync:exportsubmissions`, held by no role;
  `block/coursesync:pullsubmissions`, editing teachers and managers) - sharing
  grades does not share the work. A teacher previews, then pulls: for each
  student of a copied or linked assignment, the **latest attempt they handed
  in**, as online text and uploaded files (and files embedded in the text).
  - Work is written only where the student has nothing here, or where an
    earlier pull wrote it and nobody has touched it since. Anything else is
    flagged and left exactly as it is; work a teacher removed is not brought
    back; a change made here is not flagged again while the source is unchanged.
  - Drafts, team assignments and other submission plugins are not carried; the
    page says why. A pull stops at 512 MB of files and carries on next time.
  - The person pulling needs `mod/assign:grade` and
    `mod/assign:editothersubmission` in the course as well. **Core gives the
    second to no role**, so an administrator has to grant it before editing
    teachers see the button.
  - Written straight into the assignment's tables and file storage (as
    mod_assign's own restore does), so deadlines and locks do not apply to
    work handed in elsewhere, and nobody is notified. Handing in counts for
    activity completion.
  - Marks are a separate pull: the grader screen shows work as ungraded while
    the gradebook may show a grade.
- New external functions `block_coursesync_get_submissions` and
  `block_coursesync_get_submission_file`. The file function is separate from
  `get_activity_file` because its promise is about a student, not an activity.
- New table `block_coursesync_submission` (the upgrade step creates it); course
  reset of assignment submissions and deleting a user forget its rows.
- Privacy provider, history ("Submissions" kind, counts per assignment only),
  Behat feature `assignment_submission_pull.feature`, and 73 new PHPUnit tests.

- **The plugin forgets what it remembered when the data is gone.**
  - A course reset that removes quiz attempts forgets the course's imported-attempt
    records, and one that removes the gradebook's grades or items forgets its
    pulled-grade records.
  - Deleting a user forgets their pulled-grade and imported-attempt records.
  - The sync history is kept; it already shows "unknown user" for someone who no
    longer exists, and the privacy provider still erases it on request.
  - Unenrolling a student deliberately changes nothing: their grades are
    restored from grade history if they return, and their quiz attempts never
    left, so the records must stay (otherwise a returning student's attempts
    would be imported a second time).
- **GitHub Actions workflow** (`.github/workflows/ci.yml`): Moodle 5.1 on PHP 8.2
  and 8.4, against PostgreSQL 15 and MariaDB 10.11. Includes a step that allows
  the Behat site to sync from itself.
- Tests for all of the above, including the real reset, delete-user and
  unenrol-then-re-enrol paths.

### Changed

- Internal: the chunked download loop in `local\file_sync` is a public
  `download()` shared by activity files and submission files, and
  `remote_client` parses a file chunk in one place. No change in behaviour.
- Internal only, no change in behaviour: the seven longest methods in the plugin
  (sync run, grade pull, quiz-attempt pull, remote calls, quiz export and import)
  are split into smaller named steps. Behaviour is pinned by the existing tests,
  which were not changed.

### Fixed

- **A fresh install no longer prints an XMLDB warning.** `remoteurl` was declared
  NOT NULL with an empty-string default, which XMLDB rejects. A fresh install
  raised a debugging notice, and PHPUnit's initialisation treats that as fatal,
  so the CI install step would have failed. The database column is unchanged, so
  there is no upgrade step.
- **Quiz attempts removed by a course reset come back on the next pull.** The
  plugin remembered which attempts it had imported, and after a reset it read
  "no attempt here" as "somebody deleted it" and never brought them back. An
  attempt a teacher deletes by hand, without a reset, still stays deleted.
- **Deprecated Bootstrap 4 class** `sr-only` replaced by `visually-hidden` on the
  Sync and Grades pages (table captions), as Moodle 5.1 expects.
- The language file is sorted by key again.

### Privacy

- The privacy provider now declares the other direction of data flow: when this
  site is the destination, it sends the usernames of the students it wants grades
  and attempts for to the source site (`sourcesite` external location).
- What the provider declares and what a data export contains now match. The
  sync-run record also declares its two counts (`pulledcount`, `conflictcount`),
  which were already exported, and its export now includes `kind`; a pulled grade
  and an imported attempt now export the other site's activity and attempt ids and
  the feedback fingerprint, which were declared but left out. A test fails if the
  two drift apart again.

## v1.20.0-beta (2026-09-25)

### Added

- **Activities that are already in the course are recognised on the first sync**
  (restored from a backup, imported, or built by hand). An activity with the same
  type and the same name (capitals and extra spaces ignored) as one on the other
  site is listed as "Already here" and linked to the original when you sync,
  instead of being copied again. From then on it receives updates, grades and quiz
  attempts like any other synced activity.
  - An activity that already has its own ID number here is left exactly as it is.
  - When the name is not enough to tell (two activities called "Quiz"), nothing is
    guessed: it stays under "Ready to copy", unticked, with a note.

### Changed

- Sync page and history wording and layout (UX improvements).

## v1.19.1-beta (2026-09-25)

### Changed

- **Only the students that are needed are asked about.** The destination now sends
  the usernames of its own active students within the puller's reach, one per
  line, and the source returns nobody else's grades or attempts. With nobody in
  reach, the source is not called at all. A source older than this version refuses
  the unknown parameter, and the destination then asks as before, so both sites
  need upgrading for this to take effect.
- Separate groups limit a grade pull the way they limit the gradebook; students
  outside the puller's groups are not previewed, written, or mentioned.
- The sync account's `exportgrades` capability is documented as also covering
  grades hidden from students (they stay hidden on the destination).

### Fixed

- Bug fixes to grade and quiz-attempt pulls.

## v1.19.0-beta (2026-09-25)

### Added

- **Quiz attempts can be synced.** Students' finished quiz attempts come across as
  times and per-question marks (never answers) into the quiz's own reports. An
  attempt is never brought twice, one deleted here is not brought back, and one
  a teacher has regraded here is never overwritten. No messages are sent to
  anyone. The quiz's outline (slots, maximum marks, question types) must match the
  source's, or the quiz is refused as a whole.
- New external function `block_coursesync_get_quiz_attempts`.

## v1.18.0-beta (2026-09-25)

### Added

- **Grades can be synced.** Off by default on both sites. Students' gradebook
  grades and feedback for copied activities are matched by username and written
  as overridden grades, never replacing a grade a teacher gave. A grade pull is
  previewed first, flags conflicts, and is recorded in the sync history (counts
  per activity, never which students).
- New external function `block_coursesync_get_grades`, and capabilities
  `block/coursesync:exportgrades` and `block/coursesync:pullgrades`.

## v1.17.0-beta (2026-09-24)

### Security

The result of a security audit; all ten findings fixed.

- Stored XSS through the "files that could not be brought across" message.
- A manager-only setup permission (`block/coursesync:configure`), and source
  tokens scoped to a category.
- A sync is held to the syncing person's own permissions.
- Large files are no longer read or held whole.
- Only one sync per block at a time.
- Replacing a copy keeps the course's own set-up and never deletes group
  overrides.
- One activity's unforeseen error no longer ends the whole run.
- The block's own settings form follows the setup permission.
- Outgoing requests: more address ranges refused, no redirects followed, and the
  checked address is the one connected to.
- Informational findings and code tidy-up.

## v1.16.0-beta (2026-09-24)

### Added

- **Copying again.** Syncs can be repeated. The sync page now always lists every
  activity, not only changed ones (filtering by the last sync made "Check now"
  report "There is nothing in the other course to copy" once everything was
  copied), and activities already in the course can be ticked and copied again:
  replaced when nobody has data in the old copy, otherwise added beside it as
  "(copy)".

## v1.15.0-beta (2026-09-23)

### Added

- **Subsections** sync, with the activities inside them. Every standard Moodle
  activity type now has a handler: **all 23** sync. A subsection is never
  replaced on update (deleting one deletes its contents); it is renamed in place.

### Fixed

- Placing an activity into a section now ignores sections owned by another
  component (such as a subsection's), as an ordinary placement should.

## v1.14.0-beta (2026-09-23, committed together with v1.15.0)

### Added

- **LTI and BigBlueButton.** An LTI activity is linked only to a tool the
  destination site's administrator has already set up, and is refused (naming the
  tool) when there is none; a key and secret of its own are refused and secrets are
  never exported. A BigBlueButton room gets a fresh meeting ID and passwords;
  role-based participant rules are kept, per-user rules are dropped and counted.

## v1.13.0-beta (2026-09-23)

### Added

- SCORM and IMS content packages.

## v1.12.0-beta (2026-09-23)

### Added

- Quiz overall feedback.

## v1.11.0-beta (2026-09-23)

### Added

- Files embedded in text fields travel with the activity.

## v1.10.0-beta (2026-09-23)

### Added

- Calculated question types.

## v1.9.0-beta (2026-09-23)

### Added

- More question types: select missing words, ordering, random matching, and
  description.

## v1.8.0-beta (2026-09-23)

### Added

- **Updating changed activities.** An edited source activity can be offered as an
  update, either replacing the copy or adding a new edition beside it, never
  overwriting anyone's work.

## v1.7.0-beta (2026-09-23)

### Added

- Drag-and-drop question types.

## v1.6.1-beta, v1.6.0-beta, v1.5.0-beta (2026-09-22)

### Added

- **Question banks and quiz questions** sync, with their categories.
- A cleaned-up "what to sync" page.

## v1.4.1-beta, v1.4.0-beta, v1.3.0-beta (2026-09-20 to 2026-09-22)

The first builds in git: the cross-site connection and setup wizard, mapping a
course on the other site, change detection, pulling and rebuilding activities,
conflict flags and the sync history, security hardening, a long list of activity
types, H5P, and choosing what to sync with checkboxes. See `LEARNFROMME.md`,
phases 1-12, for the detail.
