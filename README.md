# Course Sync block (block_coursesync)

Pull activities from a course on a different Moodle site into a course on this
site — and, optionally, the students' grades for them. **Funded by the Moodle Association of Japan**

**Status: beta, ready for a pilot.** Every standard Moodle activity type (23)
syncs end to end, including quiz questions of every core type and embedded
files. The teacher chooses what to copy; a changed source activity can be
updated, never overwriting anyone's work. Every run is written to a sync
history, and the plugin has been through a security audit. Since v1.18.0,
**grade sync** (switched off by default on both sites) brings students' grades
for copied activities into the gradebook, matched by username, never replacing
a grade a teacher gave. Since v1.19.0 it also brings students' finished quiz
attempts - times and per-question marks - into the quiz's own reports. Since
v1.20.0 a course that already has the activities (restored, imported or built
by hand) is recognised on its first sync, by type and name, and linked rather
than copied again. Since v1.21.0 **submission sync** (also off by default, with
its own switches and permissions) brings students' assignment submissions - the
latest handed-in attempt, as online text and uploaded files - into copied
assignments, never replacing work that is already there. Since v1.22.0 **marks
sync** (off by default, with its own switches and permissions) brings the marks
and written comments teachers gave on those assignments, as real assignment
grades, never replacing a mark a teacher gave here. Of the written comments,
only the overall one travels, not the comments Moodle 5.3 lets each marker keep.
Since v1.30.0 both can also
bring **every attempt** a student handed in, each kept as the same attempt, with
the mark each was given (off by default, with its own switches; the latest
attempt alone is still the default).

## How it fits together

Moodle core has no general service for handing activity content between sites,
so Course Sync brings its own. That means the plugin is installed on **both**
sites and behaves differently at each end:

| Role | What it does |
| --- | --- |
| **Source** | Exposes the Course Sync external service. Needs web services enabled and a token issued to a sync account. |
| **Destination** | Holds the block, stores the source's address, token and course mapping, and makes the calls. |

The service contains fifteen functions, all read-only:

| Function | Returns |
| --- | --- |
| `block_coursesync_ping` | Site name, Moodle release, installed plugin version, and the optional features the site offers |
| `block_coursesync_get_course` | A course resolved from an id or shortname, with its activity count |
| `block_coursesync_get_modified_activities` | Activity metadata for changes after a given time: course module id, type, name, ID number, modification time |
| `block_coursesync_get_sections` | The course's ordinary sections - number, name (empty if nobody named it), visibility, description, the activities in each in order, and the files the description uses - so the destination can put activities in matching sections and match them |
| `block_coursesync_get_course_settings` | A course's description, format and settings, and the list of files its description and image use, for copying a whole course |
| `block_coursesync_get_course_file` | Part of one of those files |
| `block_coursesync_get_section_file` | One chunk of one file used by a section's description, base64 encoded; the course's own `section` file area only |
| `block_coursesync_get_activity` | Everything needed to rebuild one activity: the common envelope, type-specific settings, and a list of its files |
| `block_coursesync_get_activity_file` | One chunk of one file belonging to an activity, base64 encoded |
| `block_coursesync_get_quiz_attempts` | Students' finished quiz attempts - times and per-question marks, not answers - with each quiz's outline. Same gates as `get_grades` |
| `block_coursesync_get_submissions` | Describes students' latest handed-in assignment work (online text, and each file's name, size and SHA-1), by username - or every attempt handed in, when asked and the site shares them. Off unless the site allows it and the account holds `block/coursesync:exportsubmissions` |
| `block_coursesync_get_submission_file` | One chunk of one file from a student's handed-in work. Refuses unless the file is in that student's own latest submitted attempt (or the attempt named, where the site shares every attempt). Same gates as `get_submissions` |
| `block_coursesync_get_marks` | Describes teachers' marks and written comments on assignments (the number, the comment, each embedded file's name, size and SHA-1), by student username - for the latest attempt, or every attempt when asked and the site shares them. Off unless the site allows it and the account holds `block/coursesync:exportmarks` |
| `block_coursesync_get_mark_file` | One chunk of one file embedded in a comment on a student's mark. Refuses unless that mark would be described (for the attempt named, where the site shares every attempt). Same gates as `get_marks` |
| `block_coursesync_get_grades` | Students' gradebook grades and feedback for chosen activities, by username. Off unless the site allows it and the account holds `block/coursesync:exportgrades` |

The same code runs at both ends; which role a site plays depends only on how it
is configured.

## Documentation

| For | Read |
| --- | --- |
| Administrators installing it | [docs/INSTALL.md](docs/INSTALL.md) |
| Administrators setting up the source site | [docs/REMOTE_SETUP.md](docs/REMOTE_SETUP.md) |
| Teachers using it | [docs/TEACHER_GUIDE.md](docs/TEACHER_GUIDE.md) |
| Administrators adding an editing teacher | [docs/TEACHER_SETUP.md](docs/TEACHER_SETUP.md) |
| Developers extending it | [docs/DEVELOPER.md](docs/DEVELOPER.md) |
| Reviewing the security posture | [docs/SECURITY.md](docs/SECURITY.md) |
| Running a first pilot | [docs/PILOT_CHECKLIST.md](docs/PILOT_CHECKLIST.md) |

## Requirements

* Moodle 5.0 (2025041400 or later) up to 5.3
* PHP 8.2+
* HTTPS on the source site. The destination refuses a plain `http://` address, so
  a token is never sent unencrypted - unless a server administrator switches on
  [plain HTTP for local network testing](docs/INSTALL.md#testing-over-plain-http-on-a-local-network).

## Installation

Copy this directory to `public/blocks/coursesync` in your Moodle docroot on
both sites (`blocks/coursesync` on Moodle 5.0, which has no `public` folder),
then run the upgrade on each:

```bash
php public/admin/cli/upgrade.php --non-interactive   # admin/cli/upgrade.php on 5.0
```

## Setting up a connection

**Run this, paste that (v1.41.0 and later):**

1. On the **source** site, an administrator opens *Site administration > Plugins > Blocks > Course Sync > Prepare this site as a
   source* (or runs `php blocks/coursesync/cli/prepare_source.php --course=SHORTNAME`), sees what it will change, confirms, and
   gets one **setup code**. It only ever changes the site where the administrator is signed in, and never switches on the
   sharing of grades, submissions or marks.
2. On the **destination** site, add the block to a course, choose **Set up the connection**, and paste the code into **Setup
   code**. It fills in the address, the token and the course in one go.
3. *Site administration > Plugins > Blocks > Course Sync > See whether this site is set up as Course Sync needs* shows what, if
   anything, is still missing (v1.43.0). A manager can let a teacher set up the connection or pull submissions by giving them
   one of the roles the plugin makes ([docs/TEACHER_SETUP.md](docs/TEACHER_SETUP.md)).

**By hand**, when the screens differ or you would rather do each step yourself: the wizard's three steps are the source site's
address, the manual steps to perform on the source site, and a connection test. The source-site steps are also written out in
[docs/REMOTE_SETUP.md](docs/REMOTE_SETUP.md), for when the person doing that work is not the person using the block.

Course Sync never changes settings on the other site for you. Granting one site
that much control over another is a much larger trust decision than a sync
needs, so those steps happen on the source site itself, by an administrator signed in
there: by hand, or with the quick way above.

## Capabilities

| Capability | Context | Default |
| --- | --- | --- |
| `block/coursesync:addinstance` | Block | editingteacher, manager |
| `block/coursesync:configure` | Course | manager |
| `block/coursesync:sync` | Course | editingteacher, manager |

`block/coursesync:configure` gates the setup wizard: the other site's address,
its token, and which course over there this one copies from. It is separate
from syncing because the token usually reaches more than one course on the
other site, so choosing the course is choosing what this site may read.

`block/coursesync:sync` gates the change preview, the history and running a
sync. On the source it is what the token's account must hold for the service to
answer - in the category or course it should copy from; site level makes every
course readable.

The sync account on the source also needs `webservice/rest:use` and
`moodle/course:view`. The second is easy to miss: Moodle's `require_login()`
runs for every course-scoped call, and a service account is never enrolled in
the courses it reads.

## How the token is stored

The token is encrypted with `\core\encryption` (libsodium `crypto_secretbox`),
Moodle's supported secret storage. The key lives outside the database, in the
site's secret data directory, created automatically with restricted permissions.

Two things follow from that:

* A database dump on its own does not reveal the token.
* A database restored somewhere without that key file cannot decrypt it. The
  block reports this plainly and asks for the token again rather than failing
  in a way nobody can interpret.

Only the last four characters are kept in the clear, so an administrator can
tell which token is stored without being able to reconstruct it.

**Course backups do not carry the connection.** The plugin has no backup or
restore step of its own, so the remote address, token and course mapping stay
out of a course backup (`.mbz`) and a token never travels inside one. A course
restored or imported from a backup has the block set up again from the start;
its activities are recognised and linked on the first sync rather than copied
twice.

## Database

| Table | Purpose |
| --- | --- |
| `block_coursesync_connection` | One row per configured block: the remote address, the encrypted token, the mapped remote course, the result of the last connection test, and when the block last synced. |
| `block_coursesync_run` | One row per sync or pull: when, who started it, what it copied, what it flagged, and the outcome. |
| `block_coursesync_grade` | Which grades a grade pull wrote, so a later pull can tell them from grades a teacher gave. |
| `block_coursesync_attempt` | Which quiz attempts a pull brought across. |
| `block_coursesync_submission` | Which assignment submissions a pull brought across. |
| `block_coursesync_mark` | Which assignment marks and written comments a pull brought across. |
| `block_coursesync_question` | Which questions a sync wrote into a question bank here. |
| `block_coursesync_section` | Which section here stands for which section on the source. |
| `block_coursesync_job` | Syncs queued to run in the background, kept for a short while. |
| `block_coursesync_schedule` | A block's automatic sync: how often, the day and time, and the teacher it runs as. |

Because the run table records who started each sync, this plugin holds personal
data and implements a full privacy provider. It was a `null_provider` up to phase
5, when it genuinely stored none.

`lastsync` is null until a real sync happens. Phase 3 reads it to decide what to
ask for, but never writes it: marking activities as seen before anything has
been copied would hide them from the first genuine run.

## Adding an activity type

Activity types plug in through one class. To add support for, say, mod_book:

1. Create `classes/local/handler/book_handler.php` extending `activity_handler`.
2. Implement `get_modname()`, `export_settings()` and `create_from_remote_data()`.
3. If the type keeps files, also implement `get_file_areas()`.
4. Add the class to `handler_registry::HANDLERS`.

Nothing else changes. The external function, the syncer, the block UI and the
language strings are all type-agnostic — they ask the registry what is supported
rather than naming types themselves. `page_handler` is the worked example, and
`activity_handler` carries the full contract in its docblock.

### Sections

An activity goes in the section that stands for its section on the source. Each
source section is paired with a section here (table `block_coursesync_section`),
so the pairing survives either site inserting or moving a section.

- A source section with no pairing yet takes the section here with the same
  number, if nothing has claimed it - that is where earlier versions put the
  activity, so a course that already syncs keeps its sections. It is renamed
  only if nobody had named it.
- Otherwise a new section is made. Every missing section up to the one an
  activity needs is made, in source order, so numbers here match numbers there.
  New sections take the source's name, and are hidden if the source's is - after
  the run, so each activity keeps its own setting for when the section is shown.
- Sections a teacher has named, arranged or shown are never renamed, hidden or
  moved. Only ordinary sections are used; a subsection's own section is handled
  by the subsection.
- A source that cannot list its sections (an older version, or a web service
  built by hand without the function) changes nothing: activities go in by
  section number as before, and the result says so.

- **Descriptions.** A section made here gets the source's description, and the
  files it uses (copied the way an activity's files are, checked against their
  SHA-1; a file that cannot be fetched is counted in the result, never fatal).
  A section adopted from a same-number one gets it only if its description is
  empty. Descriptions are cleaned like any other remote text: HTML is cleaned before
  it is kept, Markdown is turned into HTML and cleaned, plain text is kept as sent
  and escaped whenever it is shown, and an unknown format is read as HTML.
- **Order.** A new activity is placed before the next activity that follows it on
  the source and is already in the same section here, so the order matches
  whatever order they are copied in. Only the new activity is placed: anything
  a teacher arranged here is not moved. (Order inside a subsection is not kept.)
- **Choose page.** Activities are grouped under their source section's name, in
  source order. If the source cannot say, the list is flat as before.
- **Update existing sections (opt-in).** A checkbox on the Choose page, unticked
  by default. When ticked, every source section is paired (a missing one is
  made), and each paired section takes the source's name and description. A
  source section with no name or description never blanks one here. Visibility
  is never touched.

The payload that travels between sites is a fixed envelope (name, intro, section,
visibility) plus a flat map of type-specific settings. That is what lets one
external function carry any activity type without its return structure changing
when a type is added.

### Supported types

All 23 standard activity types: Assignment, BigBlueButton, Book, Choice, Database, External tool, Feedback,
File, Folder, Forum, Glossary, H5P, IMS content package, Lesson, Page, Question bank, Quiz, SCORM package,
Subsection, Text and media area, URL, Wiki and Workshop. What students or other users add to an activity
(forum posts, wiki pages, glossary and database entries, responses) is not copied with it. See
[docs/DEVELOPER.md](docs/DEVELOPER.md), "Known limitations", for what else stays behind.

### Files

A handler that declares a file area in `get_file_areas()` gets its files carried
across without writing any transfer code. Declaring an area is also what
authorises reading it: the source refuses to serve a file that is not in an area
its own handler declared, so the file function cannot be used to read anything
else.

Files travel a chunk at a time through `block_coursesync_get_activity_file`,
rather than through Moodle's `webservice/pluginfile.php`. That endpoint would
serve anything the token's user can reach, and would need file downloading
enabled for the whole service; this keeps the service's permissions narrow and
avoids holding a whole file in memory at either end.

Every file is checked against the SHA1 the source reported before it is stored.
A transfer that does not match is refused and the activity is removed rather
than left with missing or corrupted content.

### Forum grading and scales

`forum.scale` is site-local: a positive number is a maximum point score and means
the same anywhere, but a negative number is minus the id of a row in that site's
scale table. The source sends the scale's **name** alongside the value, and the
destination matches by name. If no scale of that name exists locally the forum is
created ungraded and the sync says so, rather than attaching whatever scale
happens to hold that id.

## What a sync does

**Sync now** asks the source what has changed since `lastsync`, then for each
activity:

| Situation | What happens |
| --- | --- |
| No handler for that type | Skipped, and reported as skipped |
| Something already carries this identity | **Flagged for review.** Never overwritten, never duplicated |
| Copied here before, changed on the source since, and ticked by the teacher | **Updated.** Replaced in place if nobody has data in the copy, otherwise added beside it as a "(New edition)" — see `docs/DEVELOPER.md`, "Updating a copy" |
| New, with a handler | Full payload fetched and the activity rebuilt locally |

### Conflicts

A conflict is anything the destination course already holds under the identity a
remote activity would claim. Course Sync never resolves one by itself: it leaves
the local activity exactly as it is, creates nothing, and records what it found.

There are two kinds, told apart by looking in the sync history:

| Kind | Means |
| --- | --- |
| Changed on the other site | An earlier run copied this here, and it has since changed at the source |
| Already in this course | Something carries that identity which Course Sync did not put there |

Conflicts do **not** hold the last synced marker back. Holding it would re-flag
every previously copied activity on the next run. The consequence is that once a
conflict has been dealt with by hand, a sync nobody chose for will not look at
that activity again. The sync page is not affected: it always lists the whole
of the other course, so it is offered there as usual.

### Sync history

Every run is written to `block_coursesync_run`, including runs that did nothing
and runs that could not start, so the history answers "was this tried?" as well
as "what did it do?". **View sync history** on the block shows them newest
first, each expandable to what was copied, what was flagged, and what else was
considered.

A synced activity is stamped with an ID number of the form `coursesync-<remote
course module id>`, which is how the next run recognises it. That is a generated
marker rather than the source's own ID number: source activities usually have
none, and one that does could collide with something already in the destination.

`lastsync` moves forward **only if nothing failed**. A partial failure leaves it
where it was, so the activities that did not make it are tried again next time
rather than being silently skipped forever.

### Embedded files

Files embedded in text fields (`@@PLUGINFILE@@` links) are transferred along
with the activity: every type's description, and each type's own text areas.
A link whose file does not arrive is named on the results page. See
`docs/DEVELOPER.md`, "Known limitations", for exactly which areas travel.

## Change detection

`course_modules` has no modification time of its own, only `added`, so the time
comes from each activity's own table. Those are read one activity type at a
time rather than one activity at a time. An activity type whose table has no
`timemodified` column — some third-party ones do not — falls back to when the
activity was added to the course.

"Since X" is exclusive: an activity whose modification time is exactly X is not
reported. That keeps a repeated call from returning the same items forever once
`lastsync` starts being written.

## Development

```bash
# Static analysis and unit tests
moodle-plugin-ci phplint ./
moodle-plugin-ci codechecker ./
moodle-plugin-ci phpmd ./
moodle-plugin-ci phpunit -m /path/to/moodle ./
moodle-plugin-ci behat  -m /path/to/moodle ./
```

The cross-site call itself cannot be unit tested honestly — TLS verification and
Moodle's outgoing-request rules only mean something against a real server — so
`remote_client` accepts an injected HTTP client for tests, and the real path is
exercised between two live sites.

## License

GNU GPL v3 or later.
