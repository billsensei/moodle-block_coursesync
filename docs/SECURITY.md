# Security notes

> Part of the Course Sync documentation set:
> [INSTALL.md](INSTALL.md) · [REMOTE_SETUP.md](REMOTE_SETUP.md) · [TEACHER_GUIDE.md](TEACHER_GUIDE.md) · [DEVELOPER.md](DEVELOPER.md) · **SECURITY.md**


Written during the phase 7 hardening pass. This records what is protected, how,
and which decisions were deliberate — so a later change does not quietly undo
one of them.

## Endpoint audit

Every entry point the plugin adds, and what guards it.

### Pages

| Page | Login | Capability | Sesskey | Changes state? |
| --- | --- | --- | --- | --- |
| `setup.php` (view) | yes | `block/coursesync:configure` | — | no |
| `setup.php` (form submissions) | yes | `block/coursesync:configure` | moodleform | yes |
| `setup.php?test=1` | yes | `block/coursesync:configure` | `require_sesskey()` | yes |
| `setup.php` (setup code form) | yes | `block/coursesync:configure` | moodleform | yes |
| `preparesource.php` (the choices, and the plan) | yes (`admin_externalpage_setup`) | `moodle/site:config` | moodleform | no: the plan changes nothing |
| `preparesource.php?confirm=1` | yes | `moodle/site:config` | `require_sesskey()`, POST | yes |
| `cli/prepare_source.php` | command line only (`CLI_SCRIPT`) | whoever can run it as the web server's user | — | yes |
| `preview.php` | yes | `block/coursesync:sync` | — | no |
| `sync.php` (the list of what could be copied) | yes | `block/coursesync:sync` | — | no |
| `sync.php?confirm=1` (the chosen activities) | yes | `block/coursesync:sync` | `require_sesskey()` | yes |
| `history.php` | yes | `block/coursesync:sync` | — | no |
| Block configuration form | yes | `moodle/block:edit` (Moodle); its connection fields are shown **and saved** only with `block/coursesync:configure` | moodleform | yes |

`block/coursesync:configure` (manager only by default, `RISK_CONFIG`) is
separate from `:sync` because the token usually reaches more than one course
on the source: choosing the site, token and course is choosing what this site
may read there. `:sync` (`RISK_XSS | RISK_DATALOSS`) runs syncs, and what a
sync may create is further held to the syncing person's own permissions for
each type - `course_allowed_module()` (enabled + `mod/<type>:addinstance`),
`moodle/course:manageactivities`, and `moodle/question:add` for types that
bring questions (`activity_handler::check_permission()`, final).

Only one run per block at a time: `syncer::run()` holds a `\core\lock` lock
and refuses a second run outright (`errorsyncinprogress`).

Every page also confirms that the block instance it was given actually belongs to
the course it was given, so an instance id from another course cannot be passed
in.

The list page makes an outbound request to the other site but writes nothing, so
it carries no sesskey; the form on it does. The chosen activity ids arrive as
`cmids[]` and are filtered against what the source reported for the mapped
course, so a selection can only narrow a run and never widen it. An id that was
not in that answer names nothing, and one that was - but was not offered, because
it is already here or of an unhandled type - still goes through the same
already-here and unsupported checks it always did.

Read-only pages do not carry a sesskey, which follows Moodle's convention for
report pages. `preview.php` is the one to think about, because viewing it makes
an outbound request to the other site — but it writes nothing, and the request it
makes is a read the caller is already entitled to perform.

**`confirm_sesskey()` returns a boolean; it does not throw.** Guarding an action
with `if (... && confirm_sesskey())` means a bad key silently does nothing.
Phase 7 replaced one such guard in `setup.php` with `require_sesskey()`.

### Web service functions

All thirteen check `block/coursesync:sync` in the relevant context and call
`validate_context()`. Sesskey does not apply: these are token-authenticated.

| Function | Capability checked in |
| --- | --- |
| `block_coursesync_ping` | system context, or any one course (so the role can be assigned in a category) |
| `block_coursesync_get_course` | the course's context |
| `block_coursesync_get_modified_activities` | the course's context |
| `block_coursesync_get_sections` | the course's context |
| `block_coursesync_get_course_settings` | the course's context |
| `block_coursesync_get_course_file` | the course's context (the description and image areas only) |
| `block_coursesync_get_section_file` | the course's context; the section must belong to that course and be an ordinary one, and only the `course`/`section` file area is read |
| `block_coursesync_get_activity` | the course's context |
| `block_coursesync_get_activity_file` | the course's context |
| `block_coursesync_get_grades` | the course's context, plus `block/coursesync:exportgrades` there |
| `block_coursesync_get_quiz_attempts` | the course's context, plus `block/coursesync:exportgrades` there |
| `block_coursesync_get_submissions` | the course's context, plus `block/coursesync:exportsubmissions` there |
| `block_coursesync_get_submission_file` | the course's context (found from the activity), plus `block/coursesync:exportsubmissions` there |
| `block_coursesync_get_marks` | the course's context, plus `block/coursesync:exportmarks` there |
| `block_coursesync_get_mark_file` | the course's context (found from the activity), plus `block/coursesync:exportmarks` there |

The capability is checked **before** `validate_context()` so a missing sync
permission is reported as that, rather than as the "course not accessible" that
`require_login()` raises.

`get_activity_file` additionally refuses any file area the activity's own handler
has not declared (`activity_handler::file_areas()`: the description's `intro`,
which every type has, plus `get_file_areas()`). Without that it would be a way to
read any file in any activity. An area may name a component other than the
activity's own - a workshop grading strategy's `workshopform_*` - and the
optional `component` parameter is checked against the same list, so it widens
nothing: it only reaches areas a handler already declared.

`get_grades` is the one function that hands out people's data - students'
gradebook grades and feedback, keyed by username. It is **off** until an
administrator ticks "Let other sites read grades from this site"
(`block_coursesync | allowgradeexport`, default off); until then it refuses
every caller with `errorgradeexportdisabled` before looking up the course.
When on, it also requires
`block/coursesync:exportgrades` (`RISK_PERSONAL`), which **no role holds by
default**, not even manager. An account set up to copy activities therefore
gains nothing on upgrade; an administrator has to grant grade access
deliberately, in the same category or course as the sync permission. It only
reports students the gradebook itself lists (a graded role and an active
enrolment), only final gradebook grades (never attempts, submissions or
responses), and only for requested activities inside the checked course: a
cmid from another course is dropped silently, never answered. If the course's
gradebook is waiting to be recalculated it recalculates first, as core's own
user-grades web service does, so the grades sent are never stale.

Both grade functions accept at most 500 activities per request
(`MAX_CMIDS`); the destination sends longer lists in batches.

`get_quiz_attempts` (v1.19.0) sits behind exactly the same switch and the same
two permissions: the same people's data, in more detail. For each quiz asked
about it returns the outline (each slot's question type and maximum mark) and
every **finished, non-preview** attempt by an active graded student: attempt
number, start and finish times, total, and each slot's mark and question state.
Format version 1 carries **no responses** - what a student answered is stored
against ids that mean nothing on another site, and is left for a later version.

The other direction has its own switch, "Let teachers pull grades into this
site" (`allowgradepull`, default off), and `grade_pull::check_allowed()`
requires both `block/coursesync:pullgrades` and `moodle/grade:edit` in the
course - for a preview as well as a pull, since a preview shows another
site's grades. The check is inside the engine, not only in the pages.

The destination applies the same rule the other way. `file_sync` stores a file
only if its own handler declares that component and area, so a source cannot
place a file in an area of its choosing by listing it.

#### Why the course context, and not the activity's

`get_activity` and `get_activity_file` validate the **course** context, not the
context of the activity being read. That is deliberate, and it was a change: they
originally validated the activity's own context.

`validate_context()` on a module context calls `require_login($course, false,
$cm)`, which also requires the account to be allowed to *view that particular
activity*. The capability for that differs by activity type. An unenrolled sync
account holding only `moodle/course:view` can read a page, a book or a folder,
but not an assignment, a quiz or a wiki. The effect was that
`get_modified_activities` offered all ten types and `get_activity` then refused
three of them with a message about course enrolment that had nothing to do with
the real cause — and the list of extra capabilities to grant would have grown
with every type added.

What authorises these calls is `block/coursesync:sync` on the course. That is a
capability an administrator grants to a purpose-made account, on a service that
ships disabled and with `restrictedusers => 1`. The account is being trusted to
copy the course's activities elsewhere; being able to read them is that same
trust, not a wider one.

What this does mean:

- An account with `block/coursesync:sync` on a course can read every activity in
  it, including ones hidden from students or restricted by access conditions.
  Do not grant this capability to a role that should not see the whole course.
- It does **not** widen anything else. The capability is still required, the
  service is still restricted to named users, `get_activity_file` still refuses
  undeclared file areas, and the module context is still what files are read
  from, so nothing outside the named activity is reachable.

`get_activity_test::test_a_sync_account_can_read_every_supported_type()` builds
an account with exactly the two documented capabilities and reads one of every
supported type; `test_an_account_without_the_sync_permission_is_refused()` is the
other half.

`qbank_handler` (a question bank's categories and questions) follows the same
rule rather than adding to it: no new capability was introduced for it,
because the core calls it makes to read and write question data do no
capability enforcement of their own — those checks belong to the question
bank's editing UI, which this handler never goes through. See
`DEVELOPER.md`'s "Security" section.

`quiz_handler`'s random-slot import is the one deliberate exception, and it
is unrelated to and does not widen anything documented above — that account
is never the one checked here. Building a random slot calls core's own
`mod_quiz\structure::add_random_questions()`, which itself requires
`moodle/question:useall` on the System Bank's context. That capability is
evaluated against the *destination* teacher's own session, exactly as it
would be if that teacher added a random question to the quiz by hand — the
`editingteacher` archetype already holds it by default at the course
context. Fixed-question slots add no check at all, same reasoning as
`qbank_handler` above. See `DEVELOPER.md`'s "Security" section.

## Students' grades

Copying activities never moves anyone's data between sites. Grade sync
(v1.18.0) is the deliberate exception, and it is built so that nothing moves
unless four separate people-decisions have been made:

1. **Source switch** `allowgradeexport`, default off. Until it is on,
   `get_grades` refuses every caller before looking at anything.
2. **Source permission** `block/coursesync:exportgrades` (`RISK_PERSONAL`, no
   archetypes) for the sync account, in the course being read.
3. **Destination switch** `allowgradepull`, default off.
4. **Destination permission** `block/coursesync:pullgrades` **and**
   `moodle/grade:edit` for the teacher, in the course being written to — checked
   in `grade_pull::check_allowed()` for a preview as well as a pull.

### What travels

Per activity asked about: each active, graded student's **username**, final
gradebook grade, feedback text and format, and hidden flag; the grade item's
range, type and scale items. **Only for the students the destination names**
(v1.19.1): it sends the usernames of the students it can use - its own active
students within the puller's reach - and the source returns nobody else's. The
list is one parameter, one username per line, because an array parameter
longer than PHP's `max_input_vars` is silently truncated. An empty list (what
an older destination sends) means every student, so a destination with nobody
to ask about does not call at all. A source older than v1.19.1 refuses the
unknown parameter; the destination then asks again without it and gets every
student's data, as before - the minimisation needs both sites upgraded. For a quiz (v1.19.0), also each finished attempt's
times, total, and per-question marks and states - never the answers. Only activities in the course the sync account is
permitted on; only the ones the destination names. Never attempts,
submissions, responses, answers, or any other user data.

### What the destination trusts

A source with grade sharing on is trusted to report a student's grade — and
the destination writes it against **whoever has that username here**. That is
the design's one real assumption, and an administrator is told to check it
before switching either side on (INSTALL, REMOTE_SETUP step 8): usernames must
mean the same people on both sites. If they do not, grades reach the wrong
student.

A malicious or compromised source could send wrong grades. What bounds it:

- Only activities **Course Sync copied** into the course (the
  `coursesync-<remote cmid>` idnumber), matched to the source's own activity -
  or, since v1.20.0, **linked** to it: an activity here of the same type and
  name, with an empty ID number, when a teacher presses sync. The source
  chooses its own names, so it could only ever link an activity whose name it
  already matches exactly, of the same type, and never one with an ID number.
  The ID number is how a copy is recognised, and a teacher who may edit an
  activity may edit its ID number, so such a teacher can point a local assignment
  at another assignment of the mapped source course. That gives them nothing the
  pull does not already give them for the right assignment: the same students, the
  same source course, the same permissions, and (since v1.23.5) the permissions
  in that assignment itself are checked. Two activities with the same ID number
  are not told apart; Moodle's own form warns about duplicates.
- Only students who are already **active graded users** of the course here. No
  account is created and nobody is enrolled.
- **Separate groups** limit a pull as they limit the gradebook: someone who may
  not see all groups reaches only their own groups' students (core's
  gradable-users list applies the rule). The others are left out of the preview
  and the results altogether - not listed as skipped, which would still reveal
  that they have a grade on the other site. On the **source**, groups do not
  limit what is shared: the sync account's authority is
  `block/coursesync:exportgrades` on the whole course, so `get_grades` and
  `get_quiz_attempts` list every student (`local\gradebook::gradable_users($id,
  true)`), not just the account's (usually empty) groups.
- A grade **anyone here gave is never overwritten** — it is reported as a
  conflict. The only grade a pull replaces is one an earlier pull wrote that is
  still exactly as written (value and a SHA-1 of the feedback, kept in
  `block_coursesync_grade`).
- A locked grade or grade item is never written.
- A teacher sees a **preview** of every write, and every write is recorded in
  the gradebook's own history with source `block_coursesync`.
- Feedback is cleaned on arrival with `clean_text()` in its own format; the
  username with `PARAM_USERNAME`; the format limited to the four core formats.
  Everything is escaped again where the page shows it.

### Quiz attempts (v1.19.0)

For a copied quiz, a pull also builds the source's finished attempts here as
real attempts (`attempt_pull`), marks only. The same four gates apply, plus
`mod/quiz:grade` in each quiz for the person pulling. What bounds a wrong or
hostile source, in addition to the grade rules above:

- Attempts only come into a quiz whose outline still matches the source's:
  same number of slots, same maximum mark and question type in each. Anything
  else refuses the whole quiz.
- Only finished, fully graded attempts. Marks are clamped to 0..the slot's
  maximum, and rescaled from the attempt's own maximum.
- An attempt is never brought twice (`block_coursesync_attempt`, unique per
  quiz and source attempt id); one deleted here is never brought back, unless
  the course was reset with the quiz attempts removed (see "What is kept, and
  where"); one a teacher has regraded here is never overwritten.
- **No messages.** The attempt is built directly - started, its questions
  finished and manually graded, the row set to finished - rather than through
  `process_submit()`, so no `attempt_submitted` (teacher notifications) and no
  `attempt_graded` fire. `gradednotificationsenttime` is set, or the quiz's
  `quiz_notify_attempt_manual_grading_completed` task would email students
  about attempts weeks old (tested by mutation). Only `attempt_started` fires,
  which logs the attempt as started by the teacher who pulled.
- No responses are imported, so nothing a student typed on the source is ever
  rendered here. The comment on each question is this plugin's own string with
  the source site's name, which was cleaned (`PARAM_TEXT`) when the connection
  test stored it and is escaped again with `s()` before it goes into the
  comment; the comment is then shown through `format_text()` like any other.

## Students' assignment submissions

v1.21.0. What a student *handed in* - online text and uploaded files - is more
than a mark, so it has **its own four decisions**, apart from grades: switching
on grade sharing shares no work (`test_the_grades_switch_is_not_enough`).

1. **Source switch** `allowsubmissionexport`, default off. Checked first, before
   anything is looked up, so a site that does not share answers every caller the
   same and reveals nothing about its courses.
2. **Source permission** `block/coursesync:exportsubmissions` (`RISK_PERSONAL`,
   no archetypes, so held by no role) as well as `:sync`; `exportgrades` does
   not stand in for it.
3. **Destination switch** `allowsubmissionpull`, default off.
4. **Destination permission**: `block/coursesync:pullsubmissions` **and**
   `mod/assign:grade` **and** `mod/assign:editothersubmission` in the course,
   checked in `submission_pull::check_allowed()` for a preview as well as a
   pull. Core gives the last one to **no role**, so an administrator has to
   grant it on purpose: a pull writes work on students' behalf.

**What travels:** for each requested assignment, each student's *latest
submitted* attempt: the online text and format, and each file's name, path,
size and SHA-1, then the file bytes in chunks. Only students the gradebook lists
**and the destination names**. Never drafts, never team assignments (the answer
says why and describes nothing), never a submission plugin that is switched off
for the assignment, never marks, feedback or other students' work.

**`get_submission_file` is not `get_activity_file`.** The activity function
only asks "is this area one the handler declared?". A submission file belongs to
one person, so this one asks, in order: switch, `:sync`, `:exportsubmissions`;
is the activity an assignment in that course; is the area one of the two
submission areas; is it not a team assignment and is that plugin on; is the
named user a gradebook student; is the file in *that student's* latest
submitted attempt. A file name that belongs to someone else's submission gets
"not found" (`test_a_file_must_be_in_the_named_students_submission`).

**What the destination trusts:** nothing the source says about a file.
`submissions_result` refuses the whole answer if a file names an area other
than the two, a path that cleaning would change or that is not a plain
slash-bounded folder path, a name that cleaning would change (so no `/`, `..`
or NUL), or a hash that is not 40 hex characters. Every file is checked against
its SHA-1 before it is stored, and a mismatch writes nothing for that student.
Where a file goes is decided here, from the area, not by what the source
listed. Online text is stored as the source holds it, as mod_assign stores what
a student types, and is cleaned where it is shown (`format_text()`), as
mod_assign does; so anything showing it must not skip that.

**Never overwritten.** Work is written only where the student has nothing, or
where an earlier pull wrote it and nobody has touched it since (compared by
fingerprint). Anything else is flagged and left as it is. Work a person removed
after a pull is offered again on the next preview (with a reason, ticked like
any other, and written only if ticked); that is the one case where a
record exists and the work does not, and it writes into the same record. Limits: the site's and the course's `maxbytes` per
file, 512 MB of files per pull, 100 assignments per request.

### What is kept, and where

- The grades themselves: the core gradebook (overrides), reported and deleted
  by `core_grades`.
- `block_coursesync_grade`: which grades a pull wrote, and what it wrote — in the
  privacy provider, block context.
- Imported quiz attempts: ordinary attempts in the quiz, reported and deleted by
  `mod_quiz`. `block_coursesync_attempt` records which ones, and the marks given —
  in the privacy provider, block context.
- **When a course is reset or a user is deleted**, `local\observer` forgets
  what a pull remembered, so nothing lingers about people who are gone:
  `block_coursesync_attempt` rows for the course when its quiz attempts are
  reset; `block_coursesync_grade` rows when the gradebook's grades or items are
  reset; both tables' rows for a user when the user is deleted. The run history
  is kept (it records what was copied into a course, and shows "unknown user"
  for a person who no longer exists); the privacy provider still erases it on
  request.
- The run history for a grade pull holds **counts per activity only**, never
  students, so there is no second copy of anyone's grades outside the
  gradebook's reach.
- The source's privacy provider declares the external location: usernames,
  grades and feedback are sent to another site when sharing is on.
- Brought-across submissions: ordinary submissions in the assignment, reported
  and deleted by `mod_assign`. `block_coursesync_submission` records which ones
  and two fingerprints of their content (never the content), in the privacy
  provider, block context. A course reset of assignment submissions, and
  deleting a user, forget those rows (`local\observer`). The history of a
  submission pull holds counts per assignment only, never students.
- Brought-across marks: ordinary grades and comments in the assignment, reported
  and deleted by `mod_assign` (and the gradebook). `block_coursesync_mark`
  records which ones and two fingerprints (never the mark or the comment), in the
  privacy provider, block context. A course reset of assignment submissions (which
  removes the grades with them), and deleting a user, forget those rows. The
  history of a marks pull holds counts per assignment only, never students.

## Assignment marks and feedback

v1.22.0. What a teacher *gave and wrote* about a student's work is more than a
grade and more than the work, so it has **its own four decisions**; sharing grades
or submissions shares no marks (`test_needs_its_own_permission`,
`test_switches_and_permission`).

1. **Source switch** `allowmarksexport`, default off. Checked first, before
   anything is looked up (`marks::require_export()`).
2. **Source permission** `block/coursesync:exportmarks` (`RISK_PERSONAL`, no
   archetypes) as well as `:sync`.
3. **Destination switch** `allowmarkspull`, default off.
4. **Destination permission**: `block/coursesync:pullmarks` **and**
   `mod/assign:grade` in the course, checked in `marks_pull::check_allowed()`
   for a preview as well as a pull. A pull writes grades as if the person pulling
   had given them.

**What travels:** for each requested assignment and each named student the
gradebook lists, the mark (a number) and the comments-plugin text and format of
the grade for the student's latest submitted attempt, and each embedded file's
name, path, size and SHA-1, then the bytes in chunks. **Never who graded**: a
teacher on the other site is not a user here. Never a team assignment, a scale,
or an ungraded assignment (the answer says why and describes nothing), never a
mark under a marking workflow that is not yet released, never other feedback
plugins, rubrics, annotations or feedback files. From Moodle 5.3, never a
marker's own comment or its files: the overall comment only.

**`get_mark_file` is not `get_submission_file`.** It asks, in order: switch,
`:sync`, `:exportmarks`; is the activity an assignment in that course; is it a
point-graded, non-team assignment with the comments plugin on; is the named user a
gradebook student; does that student have a mark that `get_marks` would describe
(`test_files_only_where_a_mark_is_described`, `test_no_files_where_comments_are_off`);
only then the file in the area of *that* grade.

**What the destination trusts:** nothing the source says about a file.
`marks_result` refuses the whole answer for a file outside the one area, a path
or name that cleaning would change, or a hash that is not 40 hex characters
(`test_a_dishonest_file_description_is_refused`); each file is checked against
its SHA-1 before storage and a mismatch writes nothing for that student. A
non-numeric mark refuses the answer. A mark is converted to this assignment's
range before it is compared or written and never exceeds it (mod_assign's
`update_grade()` refuses a value above the maximum).

**Never overwritten.** A mark is written only where the student has no mark and
no comment here (a marker's own comment counts), or where an earlier pull wrote it
and nobody has touched it since (compared by fingerprint, including the comment,
and no marker has commented on it). Markers' own comments are never deleted.
Anything else is flagged and left as it is; one a person removed is offered again (ticked by the teacher, written into the same record). The one thing it does
remove is a **gradebook override that grade sync wrote and nobody has changed**
(`grade_pull::untouched()`), and only after the real grade is in; a teacher's own
override stays (`test_an_override_changed_here_stays`). Grade sync in turn skips a
student whose mark a marks pull wrote.

## Every attempt of assignments

Added in v1.30.0-beta. A student's earlier attempts are more history than the latest attempt, so
they have **their own switch on each site**, on top of the submissions and marks
decisions above (which still apply, and are checked first):

- **Source:** `allowattemptsexport`, default off. `allattempts=true` on
  `get_submissions` / `get_marks`, and `attemptnumber >= 0` on either file
  function, are refused without it. There is no new capability: the existing
  export permissions cover it. Tested for each of the four functions, and that it
  is not a way round the submissions or marks switch.
- **Which attempts exist** is decided by one helper per side
  (`submissions::submitted_attempts()`, `marks::marks_for()`), used by the
  description and by the file functions alike, so a file can be served only for an
  attempt that was described: never a draft, never a reopened attempt, never a
  student the gradebook does not list. A named mark file must also be listed in
  that mark's comment. Under a marking workflow only the newest mark exists.
- **`ping` reports `attempts1` only while the switch is on**, which tells a token
  holder one setting they could learn by asking. Nothing else about the site.
- **Destination:** `allowattemptspull`, default off, checked by the engine, not
  only the pages, and a source that does not offer it is refused. The pages take
  `allattempts` as `PARAM_BOOL`; a preview (GET) writes nothing, the write is a
  POST with `require_sesskey()` as before, and a value forced into the URL still
  meets the engine's check.
- **A hostile source:** `attempts[]` is required when asked for, strictly
  ascending, at most 100 (a longer history is not believed), and every attempt is
  cleaned as strictly as the latest. A repeated attempt number would be written as
  two rows, so it is refused.
- **Nobody's work is overwritten, and a mark is not put on work it was not given
  for.** Per attempt the old rules hold. A mark goes only onto an attempt that is
  recorded as pulled from the same source attempt (or, where no submission was
  pulled, the attempt of that number), and never creates an attempt. A pull of the
  latest alone cannot overwrite the history of a student whose attempts were
  pulled.

## Outgoing requests

A destination site makes server-side requests to whatever address is stored, so
an address an attacker chooses is an attacker asking this server to make requests
for them.

Three layers:

1. **When the address is saved** — `remote_url::validate()` refuses non-HTTP(S)
   schemes, plain `http`, credentials in the URL, and any host that resolves into
   a loopback, link-local, private or carrier-grade-NAT range.
2. **Immediately before every request** — `remote_url::check_and_pin()`
   resolves and checks again, inside `remote_client::call()`, and returns a
   `CURLOPT_RESOLVE` entry so curl connects to **the address just checked**
   instead of resolving the name a second time (DNS rebinding). This is the
   layer that matters: a host can resolve differently after it was saved, and
   no save-time check can prevent that.

The ranges refused include IPv6 spellings of IPv4 addresses - IPv4-mapped
(`::ffff:a.b.c.d`, handled by Moodle's matcher), IPv4-compatible (`::/96`),
NAT64 (`64:ff9b::/96`, `64:ff9b:1::/48`) and 6to4 (`2002::/16`) - plus
multicast, reserved and broadcast. Documentation ranges are not refused.

**Redirects are never followed** (`allow_redirects => false`). The endpoint
is a fixed path; following a 307/308 would re-send the token to an unchecked
address, possibly over plain http. A 3xx is reported as `errorredirected`.
3. **Moodle's own** — `\core\http_client` runs `curl_security_helper` on every
   request, governed by the site's *cURL blocked hosts* and *cURL allowed ports*
   settings.

A host that does not resolve **is accepted at save time**. Refusing would make
saving a setting depend on DNS being up, and would buy nothing, because layer 2
checks again when it counts.

### The development override

```php
// config.php
$CFG->block_coursesync_allowprivateurls = true;
```

Relaxes the private-address rules in layers 1 and 2, and nothing else — `http`,
bad schemes and embedded credentials are still refused.

### Plain HTTP for testing

```php
// config.php
$CFG->block_coursesync_allowhttp = true;
```

With **both** flags, layers 1 and 2 also accept `http`, but only where every
address of the host is in `remote_url::LOCAL_RANGES` (RFC 1918, carrier-grade
NAT, loopback, IPv6 unique local). That list is separate from the refused ranges
on purpose: link-local (cloud metadata) and IPv6 spellings of public addresses
are not "local". The name is looked up once and the checked address pinned.

Layer 2 checks the scheme on every request, so removing the flag stops saved
`http` addresses. The token and everything synced then travel unencrypted and can
be read or altered by anyone on that network.

It is a config.php flag rather than an administration setting on purpose:
switching off a protection against the server being used to reach its own network
should need access to the server, not a checkbox that comes with any compromised
administrator account.

**Do not set it on a production site.**

## The token

| Question | Answer |
| --- | --- |
| At rest | Encrypted with `\core\encryption` (libsodium), key outside the database |
| In the UI | Entered into a `password` element, never set as form data, never rendered back. Only the last four characters are kept in the clear, as a hint |
| In logs | Never logged. `remote_client::redact()` strips anything token-shaped from transport error messages before they reach `debugging()` |
| In backtraces | Moodle's `format_backtrace()` prints `line N of file: call to Class::method()` with no arguments, so a token passed as a parameter does not appear. The plugin never calls `getTraceAsString()` |
| In transit | POST body over HTTPS with certificate verification; never in a URL. Unencrypted only with the testing flag above |

## Preparing a source site (v1.41.0)

`classes/local/source_setup.php` does the source-site steps of REMOTE_SETUP.md on the site it runs on. The decisions:

- **Administrator only.** The page is an `admin_externalpage` needing `moodle/site:config`; the change is a POST with
  `require_sesskey()`, and the plan page that precedes it changes nothing. A test (`prepare_page_test`) checks a manager
  and a teacher are refused.
- **One place, never the site.** The reader role (`block/coursesync:sync` + `moodle/course:view`) is assigned in the one
  course or category chosen; a site-level choice is refused (`errorpreparescope`). Only `webservice/rest:use` is given
  site-wide. A test checks the account cannot sync in any other course or category.
- **No sharing.** The three export switches and the `export...` permissions are never touched.
- **Never an administrator, and never an account that already reaches elsewhere.** An existing site administrator's
  account is refused, because its token reads every course whatever roles it is given. So is any account that holds a
  role (other than the REST role, site-wide) or an enrolment outside the chosen course or category (`accountscope`):
  otherwise a second run for another course would widen the first token, and a teacher's own account would carry their
  courses into it. What is inside the chosen place does not count, so a re-run for the same place is a no-op. One
  account for each other site.
- **The account.** Made with ordinary (`manual`) authentication because a web service refuses `nologin` accounts; a random
  40-character password that is never shown or kept; a reserved `noreply@example.invalid` address, always (v1.43.1;
  before that the site's no-reply address was used, and a reset requested by the documented username would have been mailed
  there). A reset mail goes nowhere. It holds no role in any course but the chosen one.
- **The token and the code.** The token is shown on the page that answers the confirmation POST, in a code the page
  builds, and nowhere else: not in a URL, a redirect, the session or a log. (`generate_token()` notes the new token's
  id in `$SESSION->webservicenewlycreatedtoken` so core's token page can announce it; `apply()` clears that.) The token
  itself is kept by Moodle in `external_tokens` as for any token, and can be deleted at *Manage tokens*.
- **Atomic.** Everything is in one transaction and rolled back if a step fails (checked on a real site: nothing is left
  behind). It is safe to run again: only what is missing is added.
- **Reading a code** (`pairing_code::decode()`, the destination wizard). The code is checked with the same rules as the
  wizard's fields: the address through `remote_url::validate()` (so plain HTTP and private addresses still need their
  `config.php` flags), the token as 32 hex characters, the course as plain text without control characters. It is read
  from a password field and never echoed back, a rejected code included. Its check characters are for a pasted code cut
  short, not protection: the code is a secret, as the token is.

## The teacher roles (v1.42.0)

`classes/local/teacher_roles.php` makes two roles when the plugin is installed or upgraded: **Course Sync connector**
(`block/coursesync:configure`) and **Course Sync submission puller** (`mod/assign:editothersubmission`). The decisions:

- **Nobody holds them.** Creating a role gives nothing to anyone; the permission arrives only when a manager assigns the role.
- **Only Manager may assign them.** `role_allow_assign` gets a row for each role with `manager` archetype roles as the
  assigner, never Editing teacher, so a teacher cannot hand the connection permission on. The Editing teacher role is not
  changed (a test checks it has neither permission nor the right to assign them).
- **Moodle does the assigning.** The block's link goes to core's `/admin/roles/assign.php`, offered only when
  `get_assignable_roles()` includes the role for the viewer. There is no assignment code of our own, so no new sesskey or IDOR
  surface.
- **A new way to hold `mod/assign:editothersubmission`.** No stock role allows it; this role does, in whatever course or category
  it is given. It lets its holder write a submission for any student there, and is what submission pulling needs (with
  `mod/assign:grade`). Give it only to those who should pull.
- **Adopting, not overwriting.** A role an administrator made by hand with the same short name is completed (the one
  permission and the context levels are added) and keeps its name and everything else. The allow rows are inserted only if
  missing: core's insert does not check, and the table's unique index would otherwise stop an upgrade on a site that had
  followed the old guide.
- **Uninstall deletes them**, and the two source-site roles (`coursesyncrest`, `coursesyncreader`), through `db/uninstall.php`,
  so the core permissions (`webservice/rest:use`, `mod/assign:editothersubmission`) do not outlive the plugin on whoever held
  them. Tokens are not touched: they stop working with the plugin and are deleted at *Manage tokens*.

## Remote content is untrusted

Everything from the other site is treated as hostile input, whoever owns that
site today.

`activity_payload::from_response()` is the single place a payload is built, and
cleans every field there so nothing downstream has to remember to:

| Field | Cleaned as |
| --- | --- |
| `name`, `idnumber` | `PARAM_TEXT` |
| `modname` | `PARAM_PLUGIN`, then matched against the handler registry |
| `cmid`, `sectionnum`, `timemodified` | `PARAM_INT`, floored at zero |
| `intro`, and any HTML setting | `clean_text()` for the declared format |
| `introformat` | restricted to the formats this site implements |
| file `filename` / `filepath` / `filearea` | `PARAM_FILE` / `PARAM_PATH` / `PARAM_AREA`; a file that does not survive cleaning is dropped |
| setting names | `PARAM_ALPHANUMEXT` |

Sections come through `remote_client::get_sections()` and `section_map`, not the
payload, and are cleaned the same way:

| Field | Cleaned as |
| --- | --- |
| `id`, `section`, `cmids` | `PARAM_INT` |
| `name` | `PARAM_TEXT`, cut to 255 characters |
| `summary` | `clean_text()` for HTML and Moodle format; Markdown is converted to HTML and cleaned; plain text is kept as sent and escaped on display |
| `summaryformat` | held to Moodle's four formats; anything else is read as HTML |
| description `files` | `filepath`/`filename`/`contenthash` as `PARAM_PATH`/`PARAM_FILE`/`PARAM_ALPHANUM`; at most 50 per section, each at most 50 MB, each checked against its SHA-1, stored only in this course's `course`/`section` area under the paired section |

Handlers use the cleaned accessors for anything that reaches a sensitive place:

- `setting_url()` for `mod_url`'s external address — `PARAM_URL` rejects
  `javascript:` and `data:`, which would otherwise be script running on this site
  chosen by the other one. A URL that does not survive is refused rather than
  stored.
- `setting_html()` for `mod_page`'s body and `mod_assign`'s extra instructions.
- `question_cleaner::clean()` for questions. A question travels as an XML
  fragment that only `qformat_xml` can take apart, so it cannot be cleaned when
  the payload is built. It is cleaned straight after parsing and before
  `save_question()`: every text with a format (question text, general and
  option feedback, answers, hints, sub-questions) goes through the same
  `clean_html()` as `intro`, and the name through `PARAM_TEXT`.
- `forum_handler::clean_type()` keeps the forum type to one this site implements,
  and `wiki_handler`, `quiz_handler` and `assign_handler` do the same for wiki
  mode and format, quiz navigation, overdue handling and question behaviour, and
  the assignment reopen method. Anything unrecognised falls back to a safe
  default rather than reaching the database.
- `wiki_handler::clean_first_page_title()` uses `PARAM_TEXT`: the title becomes a
  page title on this site.

### Content that is code, not content

Two fields are refused outright rather than cleaned, because there is no cleaning
that makes them safe.

**mod_data's `csstemplate` and `jstemplate`.** These are served by `css.php` and
`js.php` verbatim, as `text/css` and `application/javascript`, and mod_data loads
them into every page of the activity. A block of script is not markup with script
in it that can be stripped out - it *is* script. Accepting them from another site
would hand that site the ability to run code in a reader's browser on this one,
which is the single thing the rest of this document is about preventing. They are
dropped, and `syncdatacodetemplates` tells the teacher so.

**mod_lesson's password.** Not refused for injection reasons but for the same
reason a quiz's is not carried: it is a shared secret of the other site, and not
sending it keeps it out of requests, logs and responses on both. The difference
from the quiz is that a lesson with `usepassword` on and an empty password lets
anybody through, so the setting is turned off with it and
`synclessonnopassword` says so.

`more_handlers_test::test_data_code_templates_are_refused()` and
`test_lesson_password_is_not_carried()` pin both.

### Cleaning depends on what a field is for

`mod_feedback`'s `presentation` column is the case that shows why a single rule
does not work. What it holds depends on the question type:

- For a **label** it is a block of HTML written in an editor, and mod_feedback
  renders it with `'noclean' => true`. Nothing downstream will clean it, so it
  must be cleaned here.
- For a **multiple choice** it is the options packed into one string, separated
  by `|` after a marker such as `r>>>>>`. Running that through `clean_text()`
  turns the marker into `r&gt;&gt;...` and the question stops working.

So the label's is cleaned as HTML and the rest are put through `PARAM_NOTAGS`,
which removes markup without touching the separators; their contents reach the
page through `format_string()`, which escapes. Both halves are pinned by tests,
because getting either one wrong is silent: the first is a hole, the second is a
broken question.

The same reasoning applies to `mod_data`'s field parameters, which hold things
like a menu's options one per line. Those use `PARAM_NOTAGS` too.

### Child records

An activity that is not a single row — a book with chapters, an assignment with
its submission and feedback plugin settings — carries those as child records.
They are cleaned in `activity_payload::clean_children()` the same way settings
are: the record type and every field name through `PARAM_ALPHANUMEXT`, values
kept raw for the handler to interpret. Handlers then clean what they read:
`book_handler` puts chapter titles through `PARAM_TEXT` and chapter content
through `clean_html()`.

Several handlers write child records into their module's tables directly, which
is what those modules' own restore steps do. Each filters first: a feedback
question's type must be one mod_feedback has, a database field's type must be an
installed `datafield` plugin, a workshop's grading strategy must be an installed
`workshopform` plugin, and a lesson page's type must be one mod_lesson can
display. A record naming something this site does not have is dropped rather than
stored where nothing would read it back.

`assign_handler::restore_plugin_config()` is the one that writes remote values
into a table directly, which is what mod_assign's own restore does and is needed
because a subplugin's form field names and its stored setting names are unrelated.
It is filtered three ways before anything is written: the subtype must be one of
the two an assignment has, the plugin name must survive `PARAM_PLUGIN`, and the
plugin must actually be installed here. A row for a plugin this site does not
have is dropped rather than left in the table to come alive later.

### File areas addressed by a child record

`mod_book` stores each chapter's files under that chapter's id, so it cannot name
its item ids in advance. It declares `['filearea' => 'chapter', 'anyitemid' =>
true]`, which tells `get_activity_file` to authorise by area name alone.

This is the one place the file rule is looser, so it is worth being precise about
what it does and does not allow. It allows any item id **within that one declared
area of that one activity**, which is exactly the set of files that belong to the
book's chapters. It does not allow any other area of the same activity, and it
changes nothing for handlers that name an item id — both are pinned by
`book_files_test`. On the way in, `book_handler::map_file_itemid()` translates the
source's chapter id into the one created here, and a file whose chapter did not
arrive is dropped rather than filed against whichever local chapter happens to
hold that number.

`mod_lesson` does the same for three areas at once - `page_contents` keyed by
page, `page_answers` and `page_responses` keyed by answer - alongside `mediafile`,
which does name its item id. Its `map_file_itemid()` therefore dispatches on the
area, and returns null for any area it does not recognise rather than guessing.

### References between records

An activity that is more than one row usually has those rows pointing at each
other by id, and an id means nothing on another site. Four of these handlers have
to translate such references: a feedback question's dependency on another
question, a database's sort field, a rubric level's criterion, and a lesson's
page chain and answer jumps.

They all use the same mechanism on `activity_handler` - `remember_id()`,
`local_id()`, `mapped_id()` - and the same shape: create the records first,
remembering each pairing, then fix the references, because a reference can point
forward as easily as backward.

This is correctness rather than security, with one exception worth stating: a
reference that failed to translate must not be left pointing at a raw number from
the other site, because that number will quietly match some unrelated local
record. Every one of these resolves an unknown reference to a safe value -
nothing, or the next page - rather than passing it through. A lesson jump is the
sharpest case, since a wrong one sends a student somewhere the teacher did not
intend.

Values from `ping`, `get_course` and `get_modified_activities` are cleaned in
`remote_client` where they arrive.

**Output escaping:** core's notification template renders its message with
`{{{ message }}}`, which is **not** escaped. Any message built from remote data
must escape it — `ping_result::get_message()` and `course_result::get_message()`
do. Table cells use `s()`.

## Known limitations

- Embedded files in text fields are transferred only from declared areas; a
  link to anything else arrives broken, and the sync names the file.
- Hidden activities on the source are reported to the destination, and are read
  and copied. The capability check is the gate, not per-activity visibility — see
  "Why the course context, and not the activity's" above. The copy keeps the
  source's visibility, so a hidden activity arrives hidden.
- A quiz's password and IP restriction are deliberately never exported, so they
  do not exist in a request, a log or a response on either site. The copy is
  created without them and the teacher sets their own.
- Updating a copy can **delete** an activity with no capability beyond
  `block/coursesync:sync`, the same gate that lets a teacher create one. It is
  bounded three ways: only a copy this plugin itself made (the sync history
  must say so), only when nobody has data in it (its own privacy provider plus
  completion), and only when a teacher ticked it. Deletion goes through
  `course_delete_module()`, so the recycle bin keeps it where that is enabled.
  Since audit phase 26 a sync also needs `moodle/course:manageactivities` and
  the type's `addinstance`, so a role without them can no longer replace
  synced activities. A group override (assign/lesson/quiz) counts as data, so
  an activity with one is kept and the update arrives as a new edition.
- An External tool copy is only linked to a tool this site's administrator
  set up (matched by Moodle's own launch matcher), and that tool's privacy
  settings override what the activity asked to send. So a source cannot
  direct this site's students' details to a service of its choosing. Tool
  keys, secrets and service salts are never exported. `lti_add_instance()`
  may request the tool address to check for a cartridge; by then the address
  has matched an approved tool's domain.
- A BigBlueButton copy gets fresh meeting credentials from this site; the
  source's meeting id and moderator, viewer and guest passwords are never
  exported, and participant rules naming a source user are dropped.
- A SCORM or IMS package from the source is unpacked on this site with
  Moodle's own zip packer, exactly as an uploaded package is, and served by
  the module's own pluginfile rules. Its content is as trusted as a package a
  teacher uploads; nothing about it is cleaned, as nothing is for an upload.
- A source site is trusted not to send an enormous file. `file_sync::MAX_CHUNKS`
  caps a single file at 1 GB. Pieces are streamed to a temporary file, not
  held in memory, and the source reads each piece with a seek rather than
  loading the whole file.
- Grade sync matches students by username only (see
  [Students' grades](#students-grades)). There is no second check that the
  person is the same, because there is nothing both sites would reliably share
  beyond it.
- Images embedded in grade feedback are not transferred; the text is, and a
  `@@PLUGINFILE@@` link in it arrives broken.
- A grade removed on the source is not removed on the destination.
- An imported quiz attempt carries marks, not responses: its review shows each
  question unanswered, with the mark and a comment saying where it was answered.
  A random slot shows whichever question the attempt drew here. The manual-grade
  steps carry the time of the import, not of the marking on the source.
- A question's own files (its text, feedback, answers) do not go through
  `file_sync` at all — `qbank_handler` relies on `qformat_xml` inlining them
  as base64 inside each question's own XML, so `file_sync::MAX_CHUNKS`'s cap
  does not apply to them. A question bank with unusually large embedded
  images produces one correspondingly large `get_activity` response instead
  of many small file transfers.
