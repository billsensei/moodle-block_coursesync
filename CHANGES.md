# Changes in this version

What is new or changed in the current version of Course Sync (`block_coursesync`)
only. The full running history is in [changelog.md](changelog.md).

## Unreleased (after v1.43.1-beta)

### Fixed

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


## Also in this version (from v1.43.0-beta, build 2026121603)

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

## Also in this version (from v1.42.0-beta, build 2026121602)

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

## Also in this version (from the unreleased v1.41.0-beta, build 2026121601)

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

## Also in this version (from the unreleased v1.40.0-beta, build 2026121301)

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

## Also in this version (from the unreleased v1.39.0-beta)

### Background and automatic syncs

- **Sync now can run in the background.** A new site setting, **Run syncs in the background** (Site administration >
  Plugins > Blocks > Course Sync), is off by default. With it on, and Moodle's cron running, choosing **Copy the ticked
  activities** no longer runs inside the page. It records what was ticked, queues the run, and shows a progress page that
  looks again every few seconds. The teacher can leave the page; the run carries on, as the same teacher, with the same
  permission checks and the same lock as a run in the page. A long course therefore no longer meets the web server's time
  limit or holds the teacher's session.
- **Safeguards.** A run is never repeated: the task is given one attempt, and whatever goes wrong is written on the job,
  not thrown. It is checked when it runs, not when it was asked for: if the teacher has lost the sync permission, has been
  suspended or removed, or the block has gone from the course, it does not run and the page says why (a suspended teacher's
  job is cancelled by Moodle's cron before it can run; the page then shows it as failed). One run waits or runs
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

### Also in this version (from the unreleased v1.38.1-beta)

- **Marks that never reached the gradebook are put there by pulling marks again.** Versions 1.22.0 to 1.37.1 saved a
  pulled mark under a marking workflow without sending it to the gradebook, and v1.38.0 stopped that for new pulls.
  Now **Pull marks** also finds the old ones: a mark that an earlier pull brought across, that is released, that nobody
  has changed since, and that the gradebook has no grade for, is listed as **Updated** with the reason, and ticking it
  puts the grade in the gradebook. Nothing else about the mark changes. A grade a teacher or a grade sync put in the
  gradebook is never touched, and a mark changed here is left as it is.

### Unchanged

- Nothing changes on an existing site until an administrator turns the setting on. The previews of the pulls, and the
  choosing of what to pull, always happen in the page.

### Upgrade

- Adds one table. Update the **destination** site. For the marks repair the source must still have the assignment and
  share marks; otherwise, on the assignment's grading page, select the students and set the marking workflow state to
  Released.

### Tested

- PHPUnit 854 tests with `--fail-on-warning` and Behat 76 scenarios, 1973 steps (seven of them background runs), on Moodle
  5.0 to 5.3 (Behat ran at build 2026121201; the build 2026121202 bump only refreshes strings). Run through the real command-line cron (`admin/cli/adhoc_task.php --execute`) on 5.0 and 5.3: a queued job runs
  as the teacher who asked and is recorded in the history under them; for a teacher suspended after queueing, core cancels
  the task before it runs and the job is marked failed the next time the block's page is opened.
- A marks pull queued as a teacher holding only the marks permissions ran through the real command-line cron on 5.0 and
  5.3, over real HTTPS to a mapped source (the site as its own source): the grade arrived, the history row is under the
  teacher and the stored ticks were cleared. A grades job for the same teacher was refused ("errorjobcapability").
- Not run: GitHub CI, MariaDB, and a pull between two separate sites.
