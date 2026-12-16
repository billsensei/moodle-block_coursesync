# Pilot checklist

> Part of the Course Sync documentation set:
> [INSTALL.md](INSTALL.md) · [REMOTE_SETUP.md](REMOTE_SETUP.md) · [TEACHER_GUIDE.md](TEACHER_GUIDE.md) · [DEVELOPER.md](DEVELOPER.md) · [SECURITY.md](SECURITY.md)

A short list for the first run between two real client sites. Everything here is
covered in more detail in the guides above; this is the order to do it in and the
things worth checking before teachers touch it.

## Before the pilot

**On both sites**

- [ ] Moodle 5.0 to 5.3, with PHP 8.2 or later (8.3 or later for 5.2 and 5.3)
- [ ] Plugin installed and the upgrade run
- [ ] Both sites on the **same plugin version** — the destination reports a
      mismatch it cannot work with

**On the source site**

- [ ] Web services enabled, REST protocol enabled
- [ ] Course Sync service enabled, **Authorised users only** ticked,
      **Can download files** left off
- [ ] A dedicated sync account, not a person's login
- [ ] That account holds `webservice/rest:use` at site level, and
      `block/coursesync:sync` + `moodle/course:view` in the category or course
      it should copy from
- [ ] Token created and handed over by a route that is not email in plain text
- [ ] Decide the scope: site-level permission means any course can be read.
      Assign in a category or specific courses to limit it

**On the destination site**

- [ ] Reachable over HTTPS with a certificate the destination will accept
      (a local test with made-up students can use
      [plain HTTP](INSTALL.md#testing-over-plain-http-on-a-local-network) instead)
- [ ] The source's port is in **cURL allowed ports** if it is not 443
- [ ] The source's address is not covered by **cURL blocked hosts**
- [ ] `$CFG->block_coursesync_allowprivateurls` is **not** set unless the source
      genuinely sits on a private network
- [ ] `$CFG->block_coursesync_allowhttp` is **not** set on any site with real
      students
- [ ] `<dataroot>/secret/key/` is readable by the web server user — see below

**If the pilot includes grades** (optional — leave all of this off otherwise)

- [ ] **Usernames are the same people on both sites.** Grade sync matches by
      username alone; check a handful of real students on each side first
- [ ] Source: **Let other sites read grades from this site** ticked, and
      `block/coursesync:exportgrades` given to the sync account where it has
      its other permissions
- [ ] Destination: **Let teachers pull grades into this site** ticked
- [ ] Pilot teachers are editing teachers (or hold `block/coursesync:pullgrades`
      and `moodle/grade:edit`)

**If the pilot includes assignment submissions** (optional, separate from grades)

- [ ] Source: **Let other sites read assignment submissions from this site**
      ticked, and `block/coursesync:exportsubmissions` given to the sync account
- [ ] Destination: **Let teachers pull assignment submissions into this site**
      ticked
- [ ] Pilot teachers hold `block/coursesync:pullsubmissions`, `mod/assign:grade`
      **and `mod/assign:editothersubmission`** - core gives the last to no role,
      so grant it deliberately
- [ ] The pilot assignments are not team assignments, and have file and/or
      online text submissions switched on **here** as well as there

**If the pilot includes assignment marks and feedback** (optional, separate from grades and submissions)

- [ ] Source: **Let other sites read assignment marks and feedback from this
      site** ticked, and `block/coursesync:exportmarks` given to the sync account
- [ ] Destination: **Let teachers pull assignment marks and feedback into this
      site** ticked
- [ ] Pilot teachers hold `block/coursesync:pullmarks` and `mod/assign:grade`
- [ ] The pilot assignments are graded **in points** on both sites and are not
      team assignments, and the **comments** feedback is switched on **here** as
      well as there
- [ ] Decide who owns the grade: after a marks pull the real assignment grade
      wins over a grade sync override nobody has changed, and grade sync leaves
      that student alone

**If the pilot includes every attempt of assignments** (optional, needs the two lists above)

- [ ] Both sites are on v1.30.0-beta or later: the destination refuses
      a source that does not offer it
- [ ] Source: **Let other sites read every attempt of assignment submissions and
      marks from this site** ticked
- [ ] Destination: **Let teachers pull every attempt of assignment submissions into
      this site** ticked; the page then shows **Include every attempt each student
      handed in, not only the latest**
- [ ] Pull the **submissions** with every attempt before the **marks**: a mark goes
      only onto work that is the same attempt from the other site
- [ ] Decide for each assignment which way to pull and stay with it: a student whose
      attempts were pulled is left alone by a pull of the latest only
- [ ] Check the assignment here allows as many attempts as the source (a warning
      says if not); they are written anyway, but no one here can add another
- [ ] Try a reopened assignment with two or three attempts first, and read the
      preview before confirming

## The encryption key

The token is encrypted with a key created on first use, owned by whichever
account created it. If a CLI script running as `root` gets there first, the web
server cannot read it and every sync fails with *"The saved token could not be
read"*.

- [ ] Check `ls -la <dataroot>/secret/key/`
- [ ] Include that directory in backups, or accept that tokens must be re-entered
      after a restore

## First run

- [ ] Add the block to one real course, not a scratch one — the point is to see
      it behave against real content
- [ ] Run the wizard and confirm the test reports the source site's name
- [ ] Use **See changes** before the first **Check now**
- [ ] Check the results table: copied, flagged, skipped, failed
- [ ] Open the synced activities and compare them with the source
- [ ] Optional, on the destination: switch on *Run syncs in the background* (*Plugins → Blocks → Course Sync*), confirm cron
      is running, then **Check now** on a course with a few activities: you should see "waiting", then the progress
      bar, then "The run has finished". With cron stopped it should run in the page instead

## What to tell teachers up front

- Every activity type in standard Moodle is copied - twenty-three: Page, URL,
  Label, File, Folder, Book, Forum, Wiki, Assignment, Quiz, Choice, Glossary,
  Feedback, Database, Workshop, Lesson, H5P, Question bank, SCORM package, IMS
  content package, External tool, BigBlueButton and Subsection. A SCORM that is
  only a link to a package elsewhere is refused with a message. An activity
  type added to Moodle by a plugin is not offered; check for any before the
  pilot
- **Before the pilot, set up on the destination any external tools the pilot
  courses use**, with the same addresses. An External tool activity is only
  ever linked to a tool this site's administrator has set up; without one it is
  refused, naming the tool, and comes across on the next sync once it is added
- **BigBlueButton must be enabled on the destination** (it is off in a new
  Moodle). Copied rooms get their own meeting and passwords; recordings stay on
  the source
- Forum, Wiki and Assignment **settings** come across; discussions, wiki pages
  and student submissions do not
- A copied **Quiz brings its questions with it** — fixed slots and random
  (draw-from-category) slots both come across, landing in this course's
  question bank alongside anything already there. A question used by more
  than one quiz, or also synced via a separate Question bank activity, is
  only ever added once
- Both **Quiz** and **Question bank** carry every standard Moodle question
  type, calculated ones included, and only each question's current version.
  A question of a type added by a plugin (a third-party question type) is
  named in the results, not silently dropped. If the pilot site uses any,
  check them before the pilot. Tell pilot teachers this before they open a copied quiz, not
  after
- A copied **Database has no custom CSS or JavaScript**, and a copied **Lesson
  has no password**. Both are deliberate and both are reported on the results
  page; see `SECURITY.md`
- Images embedded in text come across - descriptions, pages, text and media
  areas, book chapters, lesson pages, feedback labels, workshop instructions and
  criteria. Any link whose file could not come is named on the results page
- Nothing is overwritten unless a teacher ticks it. A copy changed on the
  source is offered for updating, unticked; it is replaced only if nobody has
  anything in it, and otherwise added beside the old one as a "(New edition)".
  Tell pilot teachers a replaced copy loses any edits they made to it
- Nothing happens automatically — a sync only runs when someone asks for it
- A course that already has the activities (restored from a backup, imported,
  or built by hand) is recognised on its first sync: same type and same name
  counts as already here, and pressing sync links it rather than copying it
  again. Two activities with the same name are not guessed at
- If grades are on: **Pull grades** shows a preview before writing anything,
  never replaces a grade someone gave on this site (it lists it instead), and
  pulled grades show as **overridden** in the gradebook — that is what keeps
  them from being wiped by the activity here
- For quizzes, the students' attempts come across and show in the quiz reports,
  with the marks but **not the answers**; they count towards the attempt limit,
  and the quiz works out the grade itself

## Known limitations to set expectations on

| Limitation | Effect on a pilot |
| --- | --- |
| Updates are a fresh copy, never an in-place edit | A copy with people's work in it gets a "(New edition)" beside it rather than an update |
| Quiz question edits are not picked up | Editing a question on the source does not mark the quiz as changed, and a replaced quiz reuses the questions already here |
| Deletions are not detected | An activity removed from the source simply stops being offered |
| Hidden activities are reported | Teachers see the names of hidden activities on the source |
| Third-party activity types with no `timemodified` | Edits to them are not detected, only their creation |
| Existing activities match by type and name only | A renamed activity is offered as new; two with the same name are not matched |
| Grades match by username only | A username that is a different person on each site gets the wrong grades — check before switching grades on |
| Grades removed on the source stay here | Pulling only adds and updates; clear a grade here by hand |
| Images in grade feedback do not come across | The feedback text does; pictures in it arrive as broken links |
| Quiz attempts carry marks, not answers | Reviewing an imported attempt shows each question unanswered, with its mark |
| A copied quiz changed here takes no attempts | Its grades come as overrides instead - the page says why |

## After the pilot

- [ ] Read the sync history with the teacher — it is the record of what happened
- [ ] If grades were pulled: compare a few in the gradebook with the source,
      and go through the "Kept as they were" list with the teacher
- [ ] Note which activity types were skipped most; that is the next priority list
- [ ] Ask quiz users whether an empty quiz with correct settings is useful to
      them, or whether question banks need solving first
- [ ] Revoke the token if the pilot is paused
      (*Server → Web services → Manage tokens* on the source)
