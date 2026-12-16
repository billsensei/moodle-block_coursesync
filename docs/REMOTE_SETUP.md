# Setting up the source site

> Part of the Course Sync documentation set:
> [INSTALL.md](INSTALL.md) (administrators) ·
> **REMOTE_SETUP.md** (source site) ·
> [TEACHER_GUIDE.md](TEACHER_GUIDE.md) (teachers) ·
> [DEVELOPER.md](DEVELOPER.md) · [SECURITY.md](SECURITY.md)

Course Sync pulls activities from a course on one Moodle site (the **source**)
into a course on another (the **destination**). Moodle core has no general
service for handing activity content between sites, so Course Sync brings its
own. That service runs on the source site, which means **the plugin has to be
installed on both sites**.

Everything on this page happens on the **source** site. Course Sync never
changes settings on another site for you — granting one site that much control
over another is a far bigger trust decision than a sync needs. What it can do,
since v1.41.0, is do steps 1 to 6 below **on the site where an administrator is
signed in** — see [the quick way](#the-quick-way) — and that is all it does.

The setup wizard in the block shows the same steps. This page exists for when
the screens do not look quite like the wizard describes, or when the person
doing the source-site work is not the person using the block.

## The quick way

*Site administration > Plugins > Blocks > Course Sync > **Prepare this site as a
source*** (or, from the command line, `php blocks/coursesync/cli/prepare_source.php`).
It does steps 1 to 6 below in one go and ends with a **setup code** to paste into
the other site.

1. Choose the **one course** (or one **category**) the other site may copy from,
   and the name of the sync account (`coursesyncservice` is made if it does not
   exist). **Use one account for each other site**: an account is reused only if
   it holds no role or enrolment outside the place you chose, so a second course
   for the same account, or a teacher's own account, is refused with the places it
   already reaches named. Give each destination its own username.
2. **Show what will change.** Nothing has been changed yet: each step is listed as
   already done (✔) or to be done (＋).
3. **Make these changes.** The page switches on web services and the REST
   protocol, enables the Course Sync service, makes the two roles of step 4, makes
   or reuses the account, gives it the REST role site-wide and the reader role in
   the one course or category only, authorises it, and creates its token.
4. Copy the **setup code** (it starts `cs1.`) and send it to whoever sets up the
   other site. They paste it at step 1 of the setup wizard; it fills in the
   address, the token and the course in one go.

What it does **not** do: it does not tick any of the three "let other sites read
..." switches or give any `export...` permission — sharing grades, submissions
and marks stays steps 8 to 11, a separate decision. It refuses an administrator's
account as the sync account (an administrator's token reads every course whatever
roles it is given). It can be run again: it only adds what is missing and shows
the same code. If something above blocks the account (a "Prohibit" set elsewhere),
it says so instead of handing over a code that will not work.

The **setup code is a secret**: it holds the token. Treat it like a password.
Deleting the token (*Server > Web services > Manage tokens*) cuts the other site
off.

The manual steps below (1 to 7) do the same thing and stay here as the fallback, for sites that want to do
it by hand, or whose screens differ. **If you used the quick way, skip to
[step 8](#8-optional-share-students-grades)** for the optional sharing switches (the quick way never touches them), or to
[If the test fails](#if-the-test-fails).

## What you need (by hand)

- Administrator access on the source site.
- Course Sync installed on the source site (the same plugin, any matching version).
- An account on the source site to act as the sync user. A dedicated account is
  better than a person's own login: it makes the access easy to audit and easy
  to revoke.

## 1. Enable web services

*Site administration > Advanced features*

Tick **Enable web services** and save.

## 2. Enable the REST protocol

*Site administration > Server > Web services > Manage protocols*

Enable **REST protocol**. Course Sync uses REST only; the other protocols can
stay off.

## 3. Enable the Course Sync service

*Site administration > Server > Web services > External services*

A service named **Course Sync** is already listed — the plugin defines it, so
there is no need to build one by hand. Edit it and tick **Enabled**.

Leave **Authorised users only** ticked. It limits the service to the accounts
you name in the next step.

Leave **Can download files** switched **off**. Course Sync does not use Moodle's
general file-serving endpoint: it carries files through its own function, which
will only serve a file belonging to an activity it is syncing. Turning the
setting on would let the token fetch anything its account can reach.

The service contains these functions:

| Function | What it does |
| --- | --- |
| `block_coursesync_ping` | Confirms the site is reachable and the token works. Returns the site name, the Moodle release and the installed plugin version. Nothing else. |
| `block_coursesync_get_course` | Resolves a course id or shortname, so the destination can confirm a mapping before saving it. Returns the id, shortname, full name, visibility and activity count. |
| `block_coursesync_get_modified_activities` | Lists activities in a course changed after a given time: course module id, type, name, ID number and modification time. Metadata only — no activity content. |
| `block_coursesync_get_sections` | Lists the course's ordinary sections - number, name, visibility, description, the activities in each in order and the files the description uses - so the destination can put copied activities in matching sections. |
| `block_coursesync_get_course_settings` | A course's description, format and its options, dates, language, group, completion and display settings, and the list of files the description and course image use. For copying a whole course; without it the copy gets only the name, sections and activities. |
| `block_coursesync_get_course_file` | Part of one of those files. |
| `block_coursesync_get_section_file` | Serves one chunk of one file used by a section's description. |
| `block_coursesync_get_activity` | Returns everything needed to rebuild one activity, plus a list of any files it holds. |
| `block_coursesync_get_activity_file` | Serves one chunk of one file belonging to a synced activity. |

## 4. Give the sync account permission

The sync account needs three capabilities on the source site:

| Capability | Where | Why |
| --- | --- | --- |
| `webservice/rest:use` | Site level | Moodle's permission to call anything over REST. No role grants it by default, so it has to be added deliberately. |
| `block/coursesync:sync` | **Only** the category or course to copy from | Course Sync's own permission, checked by every function in the service against the course asked about |
| `moodle/course:view` | Same place as `block/coursesync:sync` | Lets the account read a course it is not enrolled in. Moodle's own `require_login()` check runs for every course-scoped call, and a service account is never a course participant. |

Those three are the whole list for copying activities, whatever kinds of
activity the course holds. (Sharing students' grades is separate and optional —
see [step 8](#8-optional-share-students-grades).) In
particular the account does **not** need `mod/assign:view`, `mod/quiz:view`,
`mod/wiki:viewpage`, `mod/qbank:view`, `moodle/question:viewall`, or any other
per-activity permission: what authorises reading an activity is
`block/coursesync:sync` on its course. `SECURITY.md` explains why it is
checked there and what follows from that.

**Where you grant it is what the token can read.** An account holding
`block/coursesync:sync` and `moodle/course:view` on a course can read
everything in that course, including activities hidden from students and quiz
answers. Granted at site level, that is every course on this site. Grant them in
the category (or course) that destination is meant to copy from, and use a
separate account and token for each destination that should see something
different.

The tidiest way is two dedicated roles:

1. *Site administration > Users > Permissions > Define roles > Add a new role*,
   named something like `Course Sync REST`, assignable in **System** context,
   with `webservice/rest:use` set to **Allow**. Assign it to the sync account
   at *Assign system roles*.
2. A second role, `Course Sync reader`, assignable in **Category** and
   **Course** context, with `block/coursesync:sync` and `moodle/course:view`
   set to **Allow**. Assign it to the sync account in the category holding
   the source courses (*category > More > Assign roles*), or in one course.

## 5. Authorise the account on the service

*Site administration > Server > Web services > External services >
Course Sync > Authorised users*

Add the sync account to the authorised list.

Moodle may warn that the user is missing `block/coursesync:sync` or
`moodle/course:view` - it only looks at site level. With the reader role
assigned in a category, that warning is expected. A warning about
`webservice/rest:use` is not: go back to step 4.

## 6. Create the token

*Site administration > Server > Web services > Manage tokens > Create token*

- **User**: the sync account
- **Service**: Course Sync
- **Valid until**: set an expiry if your policy wants one, but remember the
  connection will stop working on that date

Copy the token. Moodle shows it in the token list afterwards, but treat it like
a password: anyone holding it can call the service as that account.

## 7. Paste it into the destination site

Back on the destination site, open the course, then the Course Sync block, and
choose **Set up the connection** (or **Manage the connection**). Enter the
source site's address, paste the token, and the wizard will test it.

The token is encrypted before it is stored, using Moodle's own secret storage
(`\core\encryption`, libsodium). The encryption key lives outside the database,
in the site's secret data directory. Two consequences worth knowing:

- The stored token is not readable from a database dump alone.
- If the destination site's database is restored somewhere without that key
  file, the token cannot be decrypted and has to be pasted in again. The block
  says so rather than failing silently.

## 8. Optional: share students' grades

*Steps 8 to 11 apply whichever way you did steps 1 to 7.*

Only do this if teachers on the destination site should be able to bring
students' grades across for the activities they copied. Skip it and Course Sync
never hands out anyone's grades — however the roles above are set.

**First, check the usernames.** The destination matches students by username
alone. If `jsmith` is one person here and a different person there, `jsmith`
there would get this `jsmith`'s grades. Only turn this on when the same username
is the same person on both sites (usually because both take accounts from the
same directory or student system).

Then two things, both on this source site:

1. *Site administration > Plugins > Blocks > Course Sync*: tick **Let other sites
   read grades from this site**. It is off by default.
2. Give the sync account `block/coursesync:exportgrades` ("Let another site read
   students' grades through Course Sync") in the **same** category or course as
   its other permissions — adding it to the `Course Sync reader` role from step 4
   is simplest. No role has it by default, not even manager, so an existing sync
   account gains nothing until you do this.

The sync account does not need to be in any group, or to be allowed to see all
groups: a course with separate groups still shares every student's grades.

This permission covers grades hidden from students as well. They travel with
their hidden flag and stay hidden on the destination, but the sync account can
read them - in effect it holds `moodle/grade:viewhidden` wherever you give it
`block/coursesync:exportgrades`.

What the destination can then read: for each activity it asks about, the final
gradebook grade, its feedback, and whether it is hidden, of each active student
**it names** — it asks only about its own students, by username. For a quiz (v1.19.0 and later), also each student's finished
attempts: when they were started and submitted, and the mark for each question.
Never the answers themselves, submissions, or anything else.

The destination site needs its own switch, **Let teachers pull grades into this
site**, ticked there. See [INSTALL.md](INSTALL.md#grade-sync).

## 9. Optional: share students' assignment submissions

Separate from grades, and off by default. Only turn it on if teachers on the
destination should be able to bring across what students handed in.

1. *Site administration > Plugins > Blocks > Course Sync*: tick **Let other
   sites read assignment submissions from this site**.
2. Give the sync account `block/coursesync:exportsubmissions` ("Let another site
   read students' assignment submissions through Course Sync") in the same
   category or course as its other permissions. No role has it by default, and
   `exportgrades` does not stand in for it.

What the destination can then read: for each assignment it asks about, the
online text and files of the **latest attempt each student it names has handed
in**. Drafts and team assignments are never shared. Usernames must be the same
people on both sites.

## 10. Optional: share assignment marks and feedback

Separate from grades and from submissions, and off by default. Only turn it on
if teachers on the destination should be able to bring across the marks and
comments teachers gave here.

1. *Site administration > Plugins > Blocks > Course Sync*: tick **Let other
   sites read assignment marks and feedback from this site**.
2. Give the sync account `block/coursesync:exportmarks` ("Let another site read
   assignment marks and feedback through Course Sync") in the same category or
   course as its other permissions. No role has it by default, and neither
   `exportgrades` nor `exportsubmissions` stands in for it.

What the destination can then read: for each assignment it asks about, the
**mark and written comment for each named student's latest handed-in attempt**,
and files embedded in the comment. Team assignments, scales and assignments with
no grade are never shared, and under a marking workflow only released marks are.
Who graded is never shared. Usernames must be the same people on both sites.

## 11. Optional: share every attempt of assignments

Separate from steps 9 and 10, which it needs, and off by default. Only turn it on
if teachers on the destination should be able to bring across every attempt a
student handed in, and the mark each was given, not only the latest.

1. *Site administration > Plugins > Blocks > Course Sync*: tick **Let other sites
   read every attempt of assignment submissions and marks from this site**.
2. Nothing else: the sync account's `exportsubmissions` and `exportmarks`
   permissions cover it, and it still needs the submissions and marks switches
   from steps 9 and 10.

What the destination can then read: **every attempt each named student handed
in** (never a draft, or an attempt reopened and not handed in), with the mark and
comment each was given. Under a marking workflow only the newest attempt's mark
is shared. This site tells the destination it offers this when the test is run,
so a destination never asks an older version for it.

## If the test fails

| What the block says | Usually means |
| --- | --- |
| The other site could not be reached | Wrong address, site down, or a firewall between the two sites |
| Nothing that looks like a Moodle site answered | The URL points somewhere else, or has an extra path on the end |
| The other site's security certificate could not be verified | The certificate is self-signed, expired, or issued for a different address |
| The other site did not accept the security token | Token mistyped, expired, or deleted on the source site |
| The token was accepted, but the Course Sync service is not switched on | Step 3 was missed, or the token belongs to a different service |
| The account the token belongs to is not allowed to use Course Sync | Step 4 or 5 was missed |
| The other site does not have Course Sync installed | Install the plugin on the source site |
| No course matches that id or shortname | Typo, or the sync account has no sync permission in that course |
| The sync account is not allowed to see that course | `moodle/course:view` is missing from the role |
| This site is not allowed to make connections to that address | The destination site's own outgoing-request rules blocked it — see below |
| The other site does not share grades | **Pull grades** only: step 8's setting is not ticked on this site |
| The account the token belongs to is not allowed to read grades on the other site | **Pull grades** only: step 8's permission is missing, or granted somewhere other than the course being copied from |
| The other site's Course Sync is too old to share grades | **Pull grades** only: upgrade the plugin on this site to v1.18.0 or later |

### Outgoing request rules on the destination site

Moodle filters the requests its own server makes, to stop a site being used to
reach things it should not. The relevant settings are at
*Site administration > General > Security > HTTP security*:

- **cURL blocked hosts** — must not cover the source site's address
- **cURL allowed ports** — must include the source site's port

The defaults allow ports 80 and 443 only. A source site on a non-standard port
needs that port adding, or the connection is refused before it leaves the
building.
