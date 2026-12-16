# Setting up an editing teacher for Course Sync

> Part of the Course Sync documentation set:
> [INSTALL.md](INSTALL.md) (administrators) ·
> [REMOTE_SETUP.md](REMOTE_SETUP.md) (source site) ·
> [TEACHER_GUIDE.md](TEACHER_GUIDE.md) (teachers) ·
> **TEACHER_SETUP.md** (adding a teacher) ·
> [DEVELOPER.md](DEVELOPER.md) · [SECURITY.md](SECURITY.md)

This page is for the **administrator or manager of the destination site** (the
site the content is copied *into*). It explains what an editing teacher needs
before they can add the Course Sync block and use it, and what to do about the
permissions they are missing.

It is not about the sync account on the other site. That is
[REMOTE_SETUP.md](REMOTE_SETUP.md), steps 4 to 6.

## The short answer

Out of the box, an **Editing teacher** can add the block, preview, sync, and pull
grades and marks. They **cannot**:

1. **Set up the connection** (the other site's address, token and course). Only
   managers can. This is the part that confuses people.
2. **Pull assignment submissions.** No role in Moodle has the permission this
   needs.
3. **Copy a whole course** into a new course. That is for managers and course
   creators.

Everything below is how to give a teacher the first two, if you want to. The
third needs no teacher setup: see [Copying a whole course](#copying-a-whole-course).

## The quick way (v1.42.0 and later)

The plugin now makes the two roles itself, when it is installed or upgraded:
**Course Sync connector** (may set up the connection) and **Course Sync submission
puller** (may pull students' assignment submissions). Only **Manager** may hand them
out, and nothing about the Editing teacher role changes. Nobody holds either until a
manager gives it, so upgrading changes nothing for anyone.

1. Open the course. While the connection is not set up, the Course Sync block shows
   managers a link, **Let a teacher set up the connection**.
2. Choose it. Moodle's own *Assign roles* page opens for **Course Sync connector** in
   that course. Pick the teacher on the right and choose **Add**.
3. For submissions, open the course > **Participants**, click the pencil under
   **Roles** in the teacher's row, and add **Course Sync submission puller**.
4. For every course in a category at once, use the category's *Assign roles* page.

That is all: the teacher keeps the Editing teacher role and gains the one permission.
The sections after [the list of what a teacher is missing](#what-an-editing-teacher-is-missing)
explain why, and how to make the roles by hand on a version before v1.42.0, or if an
administrator deleted them. A role made by hand with these short names
(`coursesyncconnector`, `coursesyncsubmissions`) is kept and completed on upgrade.

## What an editing teacher gets by default

Nothing to do for these. They come with the stock **Editing teacher** role.

| Permission | What it lets the teacher do |
| --- | --- |
| Add a new Course Sync block (`block/coursesync:addinstance`) | Put the block on their course |
| Trigger a course sync (`block/coursesync:sync`) | Preview, sync, schedule, read the history |
| Pull students' grades (`block/coursesync:pullgrades`) | Pull grades, **if** the site allows it |
| Pull students' assignment submissions (`block/coursesync:pullsubmissions`) | Needed for submissions, but see below |
| Pull assignment marks and feedback (`block/coursesync:pullmarks`) | Pull marks, **if** the site allows it |
| Moodle's own `moodle/course:manageactivities`, `moodle/question:add`, and each activity type's *Add a new...* permission | Syncing creates activities the way adding them by hand does, so the teacher must be allowed to add that kind of activity |

Three more things must be true:

- The teacher is **enrolled in the course** (or has the role there) as Editing
  teacher. A teacher who only holds the role in a category above is fine too.
- Pulling grades, submissions or marks is **switched on for the site** under
  *Site administration > Plugins > Blocks > Course Sync*. All three are off by
  default. See [INSTALL.md](INSTALL.md#grade-sync).
- The activity type is **enabled** on this site (*Site administration > Plugins >
  Activity modules > Manage activities*). A type switched off is skipped.

## What an editing teacher is missing

| Missing | Why | Fix |
| --- | --- | --- |
| **Set up the Course Sync connection** (`block/coursesync:configure`) | The token usually reaches every course the other site's sync account can read. Choosing the course is choosing what this site may read there, so it is a manager's decision, not every teacher's. | [Role 1](#role-1-course-sync-connector) |
| **Edit other users' submissions** (`mod/assign:editothersubmission`) | Submissions are written as if the student had handed them in. Moodle gives this to no role. | [Role 2](#role-2-course-sync-submission-puller) |

### Why a separate role and not the Editing teacher role

Moodle adds roles together: a person who holds *Editing teacher* and a second
role gets the permissions of both. A small extra role means:

- you do not change the stock Editing teacher role, which every teacher on the
  site holds;
- you choose **who** gets the extra power, and **where** (one course, or a
  whole category);
- taking it away is one click.

Editing the Editing teacher role instead would hand `configure` to every
teacher in every course. Do that only if that is really what you want.

## Making the roles by hand (before v1.42.0)

From v1.42.0 the roles exist already (see [the quick way](#the-quick-way-v1420-and-later)).
Use the two sections below on an older version, or if the roles were deleted.

## Role 1: Course Sync connector

Lets a teacher run the setup wizard. Skip it if a manager will set up each
course for the teacher.

### Create the role

1. *Site administration > Users > Permissions > Define roles > Add a new role*.
2. **Use role or archetype**: *No role*. Continue.
3. **Short name**: `coursesyncconnector`. **Custom full name**: `Course Sync
   connector`. Description: *May set up the Course Sync connection in a course.*
4. **Context types where this role may be assigned**: tick **Course**. Tick
   **Category** as well if you want to assign it for a whole category at once.
   Leave **System** and the others unticked.
5. In the permissions table, use the filter to find `coursesync`. Set **Set up
   the Course Sync connection** (`block/coursesync:configure`) to **Allow**.
   Leave every other permission as *Not set*.
6. *Create this role*.

### Let someone assign it

This step is easy to miss. By default even a manager cannot hand out a role you
just made.

1. *Site administration > Users > Permissions > Define roles > Allow role
   assignments* tab.
2. In the row of the role that will do the assigning (usually *Manager*), tick
   the **Course Sync connector** column. Save.

Administrators can assign any role and can skip this.

### Assign it to the teacher

For one course:

1. Open the course > **Participants**.
2. In the teacher's row, click the pencil under **Roles**.
3. Add **Course Sync connector**. Keep *Editing teacher*. Save.

For every course in a category: *Courses > Manage courses and categories >*
the category *> Assign roles > Course Sync connector >* add the teacher. They
then hold it in every course below.

## Role 2: Course Sync submission puller

Needed only if teachers should pull students' **assignment submissions**. Marks
and grades do not need it.

### Create the role

1. *Site administration > Users > Permissions > Define roles > Add a new role*.
2. **Use role or archetype**: *No role*. Continue.
3. **Short name**: `coursesyncsubmissions`. **Custom full name**: `Course Sync
   submission puller`. Description: *May pull students' assignment submissions
   from the other site in a course.*
4. **Context types where this role may be assigned**: tick **Course**. Tick
   **Category** as well if you want to assign it for a whole category at once.
   Leave **System** and the others unticked.
5. In the permissions table, use the filter to find `editothersubmission`. Set
   **Edit another user's submission** (`mod/assign:editothersubmission`) to
   **Allow**. Leave every other permission as *Not set*.
6. *Create this role*.

### Let someone assign it

1. *Site administration > Users > Permissions > Define roles > Allow role
   assignments* tab.
2. In the row of the role that will do the assigning (usually *Manager*), tick
   the **Course Sync submission puller** column. Save.

Administrators can assign any role and can skip this.

### Assign it to the teacher

For one course:

1. Open the course > **Participants**.
2. In the teacher's row, click the pencil under **Roles**.
3. Add **Course Sync submission puller**. Keep *Editing teacher*. Save.

For every course in a category: *Courses > Manage courses and categories >*
the category *> Assign roles > Course Sync submission puller >* add the
teacher. They then hold it in every course below.

### What the teacher then needs

All of these must be true before the **Pull submissions** button appears:

- `block/coursesync:pullsubmissions` (Editing teachers have it);
- `mod/assign:grade` (Editing teachers have it);
- `mod/assign:editothersubmission` (this role);
- **Let teachers pull assignment submissions into this site** ticked in the
  plugin settings.

## Putting it together

Per teacher, in order:

1. The teacher is enrolled in the course as **Editing teacher**.
2. (Optional) They hold **Course Sync connector** in that course or its category.
3. (Optional) They hold **Course Sync submission puller** likewise.
4. The site-wide pull switches you want are ticked.
5. The teacher turns **Edit mode** on, then **Add a block > Course Sync**.
6. If they hold the connector role, the block shows **Set up the connection**.
   Whoever runs the other site can give them one **setup code** (made by *Prepare
   this site as a source* on that site), which they paste at the first step. Without
   it they need the other site's address, a token, and the course to copy from (see
   the [teacher guide](TEACHER_GUIDE.md#before-you-start)).
   If they do not hold it, the block says *A manager has to set up the connection*
   and a manager does it from the same block.

## Check it worked

Do not guess: Moodle will tell you what a person can do.

1. Open the course > **Participants**, open the drop-down at the top that says
   **Enrolled users**, choose **Permissions > Check permissions**, and pick the
   teacher.
2. Search for `coursesync`.
3. **Set up the Course Sync connection** should say **Yes** if you made Role 1.
   **Trigger a course sync** should say **Yes**.
4. For Role 2, search `editothersubmission`: **Yes**.

Or log in as the teacher (*Log in as*, from their profile) and look at the block.

## Copying a whole course

*Copy a whole course* creates a new course, so it asks for more than one
permission, and it is deliberately **not** something to hand a teacher casually:

- **Copy a whole course ... into a new course** (`block/coursesync:createcourse`)
  in the category: managers and course creators by default;
- Moodle's **Create courses** (`moodle/course:create`) in that category;
- **Set up the Course Sync connection** in the course the copy starts from.

A teacher who is also a *Course creator* in a category, and holds Role 1 in the
course they start from, can do it. Otherwise ask a manager.

## If it does not work

| What the teacher sees | Cause | Fix |
| --- | --- | --- |
| The Course Sync block is not in the **Add a block** list | They lack *Add a new Course Sync block*, or are not in edit mode, or the plugin is not installed on this site | Check the permissions above; confirm in *Plugins > Blocks > Manage blocks* |
| *Not yet configured*, but **no Set up button**; "A manager has to set up the connection" | No `block/coursesync:configure` | Give them [Role 1](#role-1-course-sync-connector), or a manager sets it up |
| They can see the setup page but are refused when saving | The role was assigned in the wrong place (another course) | Assign it in this course or its category |
| The role is not in the list on *Participants > Roles* | Before v1.42.0: **Course** was not ticked under context types, or *Allow role assignments* was not set. From v1.42.0 the roles are made for you, so the person assigning is not a Manager, or the role was deleted | Assign as a Manager or administrator; for a deleted role upgrade or reinstall the plugin, or see [Let someone assign it](#let-someone-assign-it) |
| *You are not allowed to add this kind of activity to this course, or it is turned off on this site, so it was not copied* | The teacher lacks that activity type's *Add a new...* permission, or the type is disabled | Enable the type, or give the permission; other activities still copy |
| No **Pull grades / submissions / marks** link | The site switch is off, or the teacher lacks the matching permission | Settings under *Plugins > Blocks > Course Sync*; [Role 2](#role-2-course-sync-submission-puller) for submissions |
| Pull submissions button missing but grades work | `mod/assign:editothersubmission` | [Role 2](#role-2-course-sync-submission-puller) |
| The test fails with *The other site did not accept the security token* (or similar) | Not a teacher problem: the sync account on the **other** site | [REMOTE_SETUP.md](REMOTE_SETUP.md#if-the-test-fails) |

## Checklist for the administrator

- [ ] Teacher enrolled as Editing teacher
- [ ] Block plugin installed and up to date on this site
- [ ] Course Sync connector given (v1.42.0+: it exists already; before that, made by hand with *Allow role assignments* ticked), if teachers set up the connection
- [ ] Course Sync submission puller given, if teachers pull submissions
- [ ] Pull switches ticked in the plugin settings (as wanted)
- [ ] *Check permissions* shows Yes for what you expect
- [ ] The other site's administrator has given you address, token and course
