# Course Sync: a guide for teachers

> Part of the Course Sync documentation set:
> [INSTALL.md](INSTALL.md) · [REMOTE_SETUP.md](REMOTE_SETUP.md) · **TEACHER_GUIDE.md** · [DEVELOPER.md](DEVELOPER.md) · [SECURITY.md](SECURITY.md)


Course Sync brings activities from a course on **another Moodle site** into your
course here. You choose when it runs; nothing happens on its own.

It is careful by design. It will never change or delete anything already in your
course. If it finds something in the way, it stops and tells you rather than
guessing.

It can also bring across **students' grades** for the activities it copied, if
your site allows it — see [Pulling grades](#pulling-grades) — and the work they
handed in to copied assignments — see
[Pulling assignment submissions](#pulling-assignment-submissions).

## Before you start

**Setting up the connection needs a manager.** The setup wizard needs the
*Set up the Course Sync connection* permission, which only managers hold by
default: the connection decides what this site may read on the other one, not
just what lands in your course. If you are not a manager, add the block and ask
one to set it up - the block says so. (A manager can also give you the
**Course Sync connector** role in your course, so that you can; see
[TEACHER_SETUP.md](TEACHER_SETUP.md).) Once it is connected, you can preview,
sync and read the history yourself.

Whoever sets it up needs three things from whoever administers the **other** site:

1. **Its web address** — starting `https://`, for example
   `https://moodle.partner.edu`
2. **A security token** — a line of 32 letters and numbers. Treat it like a
   password.
3. **Which course** to pull from — its short name, like `HIST101`, or the number
   from its web address.

If you do not have these, your site administrator can arrange them. There is an
installation guide written for them.

## Adding the block

1. Open your course.
2. Turn on **Edit mode** (top right).
3. **Add a block** → **Course Sync**.

The block appears saying *"Course Sync — not yet configured"*. That is expected.
Without the setup permission it adds that a manager has to set up the connection.

## Setting up the connection

Choose **Set up the connection** in the block. The wizard has four steps and
shows you where you are.

### Step 1 — the other site

**If you were given a setup code** (a line starting `cs1.`), paste it into **Setup
code** and choose **Use this code**. That fills in the address, the token and, usually,
the course, tests the connection and takes you to the end of the wizard; skip the rest
of this section except step 4 if the code carried no course. Whoever runs the other
site makes the code with *Prepare this site as a source*. Treat it like a password.

Otherwise, enter the web address of the site you are pulling from. The front page address
only, with nothing after it.

It must start with `https://`. This is not fussiness: the token you are about to
use would otherwise travel across the network unprotected.

### Step 2 — the token

This step lists what has to be done on the **other** site — switching on its web
services and creating a token. You probably will not do this yourself; it is
there so you can send it to whoever will, or check it has been done.

When you have the token, paste it into the box and choose **Save and test**.

The token is encrypted before it is stored, and it is never shown again. Only the
last four characters are kept so you can tell which token is saved.

### Step 3 — the test

Course Sync contacts the other site and reports what happened.

Success looks like: *"Connected to Partner College, running Moodle 5.1."*

If not, the message says what to do. The common ones:

| What it says | What to do |
| --- | --- |
| The other site could not be reached | Check the address. It may be offline |
| Nothing that looks like a Moodle site answered | The address probably has something extra on the end |
| The security token was not accepted | Ask for a fresh token |
| The Course Sync service is not switched on | The other site's administrator has a step left to do |
| The account is not allowed to use Course Sync | Same — a permission is missing there |

### Step 4 — the course

Enter the short name or number of the course on the other site.

It is checked immediately, so a typo is caught straight away. When it works you
see *"Mapped to History 101 (HIST101) on the other site."*

That is setup finished. The block now shows what it is connected to.

## Running a sync

Choose **Check now** in the block. Course Sync asks the other site what it has
and shows you two groups of activities, each with a **Status** column saying
what will happen to it.

**Ready to copy** comes first: everything not already in your course, one row
each, ticked and ready. Untick anything you do not want and choose
**Copy the ticked activities**.

**Changed since it was copied** comes next, when there is anything in it:
activities Course Sync copied here before that have since been edited on the
other site. These can be ticked to bring your copy up to date, but they start
**unticked**, because updating changes something already in your course. The
Status column says which of two things will happen:

- **The copy here will be replaced** — nobody has done anything in your copy
  yet, so the updated version takes its place: same section, same position,
  and the same visibility, access restrictions, completion settings, group
  mode and grouping, indentation, permission overrides and grade category your
  course gave it. Other activities whose access restrictions
  depended on it now depend on the new one. The old copy goes to the recycle
  bin, if your site has one switched on. Any edits you made to the copy itself
  are replaced along with it.
- **Will be added as a new edition** — people already have something in your
  copy: attempts, submissions, posts, answers, grades, completion progress, or
  different dates set for a group.
  Your copy is left exactly as it is, and the updated version is added straight
  after it with **(New edition)** on the end of its name. From then on the new
  edition is the one Course Sync keeps up to date; the old one is yours to hide
  or remove when you are ready.

**Sections open and close.** Inside each group the activities are listed under
the section they are in on the other course. Click a section's name to fold its
activities away or open them again; the number beside the name says how many
activities are in it. A section starts **open** when it holds something new or
changed (or something that needs a look, such as an activity carrying a synced
identity Course Sync did not put there), and starts **closed** when it holds
only what is already here - but only when there is something new or changed to
look at; if there is not, every section starts open. Folding a section away
does not untick anything: what is ticked in a closed section is still copied.
**Select this section** next to a section's name ticks the new and changed
activities in that section only, and **Expand all** and **Collapse all** above
the lists open or close every section. Without JavaScript the sections simply
stay open.

**Already on this course** comes last. Nothing there starts ticked, and
**Select all** leaves it alone, but you can tick any of it to copy it again -
useful when your copy has been edited or broken and you want a clean one:

- **Already synced - if ticked, the copy here is replaced** — Course Sync
  copied it here before, and nobody has work or grades in it. A fresh copy
  takes its place, exactly as with "The copy here will be replaced" above.
- **Already synced - if ticked, a separate copy is added** — people have work
  or grades in your copy. It is left exactly as it is, and a fresh copy is
  added straight after it with **(copy)** on the end of its name (then
  **(copy 2)**, and so on). From then on the fresh copy is the one Course Sync
  keeps up to date.
- **Needs review** means something in your course already carries that
  activity's identity, but Course Sync did not put it there. It is named in a
  warning above this group until you have looked at it by hand. Course Sync
  never changes or replaces it; if you tick it, a separate **(copy)** is added
  after it instead. That copy is not kept up to date by later syncs.

**Activities you already had** — built by hand, restored from a backup or
imported — are recognised too, the first time you sync. If your course has an
activity of the **same type and the same name** (capitals and extra spaces do
not matter) as one on the other site, it is listed here rather than offered
under Ready to copy:

- **Already here, made outside Course Sync … will be linked to the original
  when you sync** — when you press the button (ticked or not), Course Sync takes
  it on as its own copy of the original. From then on, changes made on the other
  site are offered as updates, and **Pull grades** brings grades and quiz
  attempts into it. Nothing about the activity itself changes; only its ID
  number is set. If you tick it, it is also replaced by the original (or, if
  people have work in it, the original is added beside it and yours is kept).
- **… has its own ID number here, so Course Sync leaves it as it is** — the
  activity already has an ID number (perhaps used in a gradebook calculation),
  so Course Sync does not take it on and never changes it. It is listed so you
  are not offered a duplicate; ticking it adds the original beside it as a
  separate copy.

When the name is not enough to tell — two activities called "Quiz" here, or two
on the other site — Course Sync does not guess. That one stays under **Ready to
copy**, **unticked**, with a note saying so. Rename one of them if you want them
matched next time.

An activity of a type Course Sync has no handler for at all is not shown on
this page - there is nothing to choose about it here, so it is left off
rather than listed as one more thing you cannot act on.

Whatever you untick comes back next time. Leaving something out is not the
same as saying no forever: the next sync offers it again. Nothing is marked as
dealt with unless it was actually copied.

If something in your course already carries the identity of an activity on the
other site but Course Sync did not put it there, you get a warning naming it.
Nothing will be changed or copied over it — but it is worth a look, because it
usually means two things have ended up with the same ID number.

Course Sync copies every standard kind of activity - twenty-three:

| Type | What comes across | What stays behind |
| --- | --- | --- |
| **Page** | Text and content | — |
| **URL** | Web links | — |
| **Label** | Text shown on the course page | — |
| **File** | Including the uploaded file itself | — |
| **Folder** | All the files in it, sub-folders included | — |
| **Book** | Every chapter, in order, with its text and pictures | — |
| **Forum** | The forum and its settings | Existing discussions and posts |
| **Wiki** | The wiki and its settings | The pages people wrote in it |
| **Assignment** | The task, dates, grading and marking settings, and which submission and feedback types are switched on | Student submissions (they can be [pulled separately](#pulling-assignment-submissions)), grades, feedback and extensions |
| **Quiz** | All the settings: timing, attempts, review rules, grading, the overall feedback for each grade range — and its questions, of every standard Moodle question type | Questions of a type added to Moodle by a plugin, student attempts, and usage statistics |
| **Choice** | The question and every option, including any limits | The answers people gave |
| **Glossary** | All the settings | The entries people wrote |
| **Feedback** | Every question, in order, including questions that only appear depending on an earlier answer | The responses people gave |
| **Database** | Every field and the layout templates | The entries people added, and any custom CSS or JavaScript |
| **Workshop** | The settings and the whole assessment form reviewers fill in | Submissions, assessments and grades |
| **Lesson** | Every page, and every path between them, including where each answer leads | What students did in it, and the password |
| **H5P** | The interactive content itself and all its settings | Attempts and results |
| **Question bank** | Its categories, and questions of every standard Moodle question type | Questions of a type added to Moodle by a plugin, attempts, and usage statistics |
| **SCORM package** | The package, unpacked and checked that it opens here, and how it is shown and graded | Attempts and tracking data. A SCORM that is only a link to a package elsewhere cannot be copied — add it by hand with the same link |
| **IMS content package** | The current package, unpacked and checked that it opens here | Older versions of the package kept on the other site |
| **External tool** | The link and its settings, connected to the matching tool this site already has | The other site's keys and secrets. If this site has no matching tool, it is not copied and the results name the tool your administrator needs to add |
| **Subsection** | The subsection, and - when you copy them too - the activities inside it, placed inside the copy | Nothing; it only has a name |
| **BigBlueButton** | The room's settings, schedule, welcome message, presentation, and who joins as moderator by role | Recordings, the other site's passwords and dial-in number, and rules that named individual people |

Most of these copy the activity as a teacher set it up, not what anyone did in
it. That is on purpose: work students did belongs where they did it. Each copy
says on the results page what was left behind, so you are never left to find out
by opening it.

**Activities inside a subsection go inside its copy.** Tick the subsection and
what is in it in the same sync, or copy the subsection first - either way the
activities land inside it. If you copy an activity without its subsection, it is
put in the section the subsection is in, and the results page says so. A changed
subsection is only ever renamed here, never replaced, so nothing inside it is
disturbed.

**A copied quiz brings its questions with it.** Both kinds of slot a quiz can
hold come across: one that names an exact question, and one that draws
randomly from a category, tag filters included. They land in this course's
question bank alongside anything already there, so a question used by more
than one quiz — or also copied here via a separate **Question bank**
activity — is only ever added once. Every standard Moodle question type is
included; a slot naming a question of a type added to Moodle by a plugin, or a random slot whose category could not be rebuilt, is left
out and counted on the results page rather than silently dropped.

**A copied Question bank brings every standard Moodle question type** —
multiple choice, true/false, short answer, matching, essay, numerical,
embedded answers (Cloze), the three drag and drop types (background and drag
images included), select missing words, ordering, random short-answer
matching, description, and the three calculated types (with their variables
and every value set for them). Only a question of a type added to Moodle by
a plugin is left out, and it is named in the results, so you know it did not
come across. A random short-answer matching question picks its
short-answer questions from its own category, and those come across with
it; if it is set to include subcategories, a copied quiz only brings the
subcategories it uses elsewhere, so check it has enough to choose from. Only the current version of each question travels, not
its edit history, and student attempts and usage statistics never do. If you edit
a question on the other site, the quiz or Question bank using it shows as changed;
copying it again gives the question a new version here. A question you have
edited here yourself is left as you made it, and the results say so.

**Questions without the quiz.** The page has two sections. **Activities** is everything
to copy as an activity. **Question content** lists each Question bank, and a row "Questions in
<quiz>" for every quiz. Tick that row to copy the quiz's questions into this course's question bank and
nothing else: no quiz is made, and the quiz stays in the Activities list as something you can still copy.
If you tick the quiz in Activities as well, the whole quiz is copied and the questions row makes no
difference.

Anything else in the other course is listed as skipped, so you know it was seen
and left.

### What you get back

A table of everything considered:

| Outcome | Means |
| --- | --- |
| **Copied** | Created in your course |
| **Flagged** | Something was in the way — see below |
| **Skipped** | Not a type Course Sync can copy yet |
| **Failed** | Something went wrong; it will be tried again next time |

### Seeing what has changed first

**See changes** lists what a sync would consider, without copying
anything. Useful for a look before committing.

### Settings that need a newer Moodle

An assignment's **multiple marking** settings (Moodle 5.2; optional markers 5.3)
and a quiz's **due date** (Moodle 5.3) are copied when both sites have them. If
this site is older and cannot hold one, the result says so beside the activity.
Who is allocated to mark whom is not copied.

A copy made before version 1.38.0 does not gain these settings by itself. It
gets them when it is next updated or copied again.

### When the site runs syncs in the background

If your administrator has switched on **Run syncs in the background**, choosing **Copy the ticked activities** does not
copy inside the page. You see a page saying the sync is waiting, then running with a progress bar, then how it went. You
can leave the page: the run carries on, as you, and the activities appear in the course when it has finished.

- While a run is waiting or running, **Check now** takes you to its page instead of offering another run.
- If it has waited a long while, the page offers **Cancel this run**. Cancelling only stops one that has not started.
- If you are removed from the course or lose the permission before it starts, it does not run, and the page says so.
- If Moodle's background tasks are not running, nothing is queued: the sync runs in the page as it always has.

This covers the grade, quiz attempt, submission and marks pulls as well. You still see the preview and tick what to
pull on the page; choosing **Pull the ticked ...** queues it. When it has finished you see how many were written, kept as
they were and skipped for each activity, as in the sync history. Which students and what grades is not kept, so it is not
shown: the button **Look at what is left to pull** opens the preview again, which lists anything kept as it was.

### Automatic sync

If your administrator has allowed **Automatic syncs** and you may configure the block, the sync page has an **Automatic
sync** link. There you choose **Every hour**, **Every day** or **Every week**, or **Off**, and save.

- **Every day** and **Every week** run at a time you choose: set **Time of day** (every quarter of an hour), and for a
  weekly sync the **Day of the week**. For example, every Monday at 03:00, or every night at 00:00. **Every hour** has no
  time of day.
- The time is in **your** time zone, shown under the form, and the **Next run** line shows when it will next be started.
  It keeps the same hour on the clock when the clocks change. The first run is the next time that day and time comes
  round, not one already past today.
- It starts within about 15 minutes after the chosen time (the site checks every 15 minutes), and needs Moodle's cron.
  If the site was down at that time, it runs once when it is back, not once for every time it missed.
- A schedule saved before you could choose a time keeps running a day or a week after its last run, until you save it
  again with a day and time.

- It copies only what is **new**: not in the course in any form. It never replaces, updates or links anything.
- Anything that changed on the other site since it was copied, that clashes with something in the course, or that
  matches an activity here by name is left for you. You get a message when something was copied, or when what is waiting
  changes, and you decide on the sync page as usual. You are not told again about the same waiting items.
- It runs as **you**, the person who last saved the page, with your permissions. If you are suspended, leave the course
  or lose the permission to sync, it stops and the site administrators are told. Saving the page again, as someone who
  can sync the course, starts it again.
- Nothing new means nothing is recorded: no history entry and no message.

### Copy a whole course

For managers, and anyone an administrator has given the permissions. On the sync page of a course whose block is already
connected, choose **Copy a whole course**. Type the other site's course ID or short name, pick the category, and change
the names if you want to (leave them empty to use the source's). Press **Create the course and copy**.

- The new course is **hidden**. Look it over, then make it visible.
- It gets the source's settings, sections and activities, and its own Course Sync block, so you can sync it again later.
- If a course here already has that short name, type a different one. Nothing is made until you do.
- No people, enrolments, groups or grades are copied.
- The course image comes across only if this site's course-image settings accept it.
- The number of announcements is set when the copy finishes without failures; otherwise set it in the course settings.
- If something fails after the course is made, the course stays. Use **Sync now** on its block to carry on.

## Flagged activities

A flagged activity is one Course Sync would have copied, but something in your
course already claims its place. **It never overwrites and never makes a second
copy.** It stops and tells you.

There are two kinds:

**"Already in this course"** — an activity here carries the identity this one
would use, and Course Sync did not put it there. Usually somebody made it by
hand. Look at what is already there and decide whether you still want the copy.

**"Changed on the other site"** — Course Sync copied this here earlier, and it
has since been edited on the other site. You only see this from a sync nobody
made a choice for; on the sync page itself, a changed activity is offered for
updating instead (see "Running a sync" above). Your copy is untouched.

### After you have dealt with one

Once you have sorted it out — deleted the activity that was in the way, or
decided your version stands — just open **Check now** again. The sync page
always lists the whole of the other course, so it is offered there as usual.

## Pulling grades

If your students did an activity on the other site — the same students, with the
same usernames on both — Course Sync can bring their grades into your gradebook
here. It only works for activities Course Sync copied into your course.

You will only see a **Pull grades** button in the block if:

- an administrator has switched grade pulling on for this site, **and** one on
  the other site has switched grade sharing on there, and
- you are allowed to edit grades in this course (editing teachers are, by
  default; non-editing teachers are not).

If your course uses **separate groups** and you are not allowed to see all
groups, you only see and pull grades and attempts for students in your own
groups, just as in the gradebook.

### What happens

**Pull grades** first shows you what it *would* do. Nothing is written until you
press **Pull the ticked grades** (or **Pull the ticked grades and attempts**, when
quizzes are involved).

The page lists each student in a section of their own, with their grades and quiz
attempts together. Click a student's name to open or close their section; a
section opens by itself when it has something to pull or something that was kept.
Each line says what would happen to it:

- **New** or **Updated** — will be written. These have a tick box, ticked to
  begin with. **Untick** the ones you do not want; they are not pulled, nothing is
  remembered about them, and the next preview offers them again. The box at the top
  of a student's section ticks or unticks all of theirs, and **Select all / none**
  does the whole page. Closing a section does not untick anything in it.
- **Kept as they were** — a student already has a different grade here, given by
  someone on this site. That grade is **never replaced**. Both grades are shown
  side by side; if the other site's is the right one, change it in the gradebook
  yourself.
- **Skipped** — a grade that could not be used, and why: the grade is locked, or
  the activity is graded differently here (a different scale, say), or you left it
  unticked. Only your own students' grades are asked for, so students who are not
  in your course here do not appear at all. (If the other site's Course Sync is
  older, it may send everyone's; those show as skipped because nobody here has
  that username, or the student is not active in your course.)
- **Already the same** — nothing to do.

A grade out of a different maximum is converted: 40 out of 50 there becomes 80 out
of 100 here. If you leave one of a student's attempts at a quiz unticked, the grade
an earlier pull set for that quiz is left alone, so the student always has a grade.

Feedback comes across with each grade. A grade the other site keeps hidden from
the student is hidden here too.

**Manual grade items** — columns you added by hand in the other site's gradebook —
come across too, even though no activity was copied for them. The first time one
has a grade to write, Course Sync adds a matching item to your gradebook with the
same name and range. If you rename it, it is still recognised. A manual item on a
scale your site does not have is skipped.

### Pulling again

You can pull as often as you like. A grade Course Sync brought across, and that
nobody here has changed since, follows the other site: if it is regraded there,
the next pull updates it here. As soon as anyone here changes that grade or its
feedback, it is yours, and later pulls leave it alone.

Grades removed on the other site are **not** removed here.

### In the gradebook

Pulled grades show as **overridden** grades. That is deliberate: the activity in
your course has no attempts or submissions for these students, and an overridden
grade is what stops it wiping the grade the next time it recalculates. You can
edit or remove a pulled grade like any other.

Quizzes are the exception — see the next section.

Images inside feedback do not come across; the text does.

### Quiz attempts

For a quiz, the students' **finished attempts** come across too, and appear in
the quiz's own reports: when each was started and submitted, and the mark for
every question. The quiz then works out the grade from them, exactly as it does
for attempts made here — so for a quiz there is no overridden grade.

- **What does not come:** the students' actual answers. Opening an imported
  attempt shows each question with its mark and a comment, *"Answered on …
  Course Sync brought this mark across"*, but not what the student wrote or chose.
  For a question drawn at random, the question shown may not be the one they saw;
  the mark is theirs.
- **Attempts count.** They count towards the number of attempts your quiz allows,
  just as if they were made here. If that takes a student past the limit, the
  attempt still comes across and the page says so.
- **Not graded yet there.** An attempt still waiting for someone to mark it on the
  other site (an essay, say) is skipped, and comes on a later pull once it is marked.
- **Changed quizzes.** Attempts only come into a quiz that still matches the one
  on the other site — the same questions, worth the same marks. If you have
  changed yours, its attempts are refused (the page says why), and its grades come
  as overridden grades instead.
- **Pulling again** never brings an attempt twice. If one is regraded on the
  other site, and nobody here has changed its marks, it is updated here; if you
  have regraded it, yours stands. An imported attempt you delete stays deleted -
  but if the course is reset with "Delete all quiz attempts" ticked, the
  course starts afresh and the next pull brings the attempts back.
- **Nobody is emailed** about an imported attempt.
- If a quiz grade was pulled as an overridden grade before its attempts could
  come, and nobody has changed it, that override is removed so the quiz's own
  grade shows — the page lists these as **Now worked out from the quiz's
  attempts**. A grade you set yourself stays.

## Pulling assignment submissions

If your students handed work in to an assignment on the other site - the same
students, with the same usernames on both - Course Sync can bring that work into
the copy of the assignment in your course. It is separate from pulling grades,
and it only works for assignments Course Sync copied (or recognised as already
here).

You will only see a **Pull submissions** button in the block if:

- an administrator has switched submission pulling on for this site, **and** one
  on the other site has switched submission sharing on there, and
- you hold the Course Sync permission to pull submissions **and** are allowed to
  grade assignments and to edit other students' submissions in this course.
  Moodle gives that last permission to no role by default, so an administrator
  may need to grant it to teachers first.

### What comes across

For each student, the **latest attempt they handed in**: their online text, the
files they uploaded, and any files in the text. Not drafts, not team
assignments, and not marks or comments - pull marks and feedback for those. The student's
original times are kept, nobody is emailed, and handing work in counts for
activity completion as it would have if they had done it here.

### What happens

**Pull submissions** first shows you what it *would* do. Nothing is written until
you press **Pull the ticked work**.

The page starts with a table of counts for each assignment, then lists each
student in a section of their own. Click a student's name to open or close their
section; a section opens by itself when it has something to pull or something that
was kept. Each line says what would happen to it:

- **New** or **Updated** - will be written. These have a tick box, ticked to begin
  with. **Untick** the work you do not want; it is not pulled, nothing is
  remembered about it, and the next preview offers it again. Work that an earlier
  pull brought across and that has since been **removed here** is offered again as
  New, with a note saying so; leave it unticked if you removed it on purpose. The box at the top of a
  student's section ticks or unticks all of theirs, and **Select all / none** does
  the whole page. Closing a section does not untick anything in it.
- **Choosing files.** Work with uploaded files lists each file under **Files** with a tick box of its own.
  Untick the ones you do not want: only the ticked files come across, with the online text, if any.
  The images inside online text are not listed - they always come with the text. If you untick
  every file of work that has no online text, nothing is pulled and it is offered again. After a pull that left files out,
  the next preview shows that work as **Updated**, with the note "An earlier pull left some of these
  files out": the files already here are marked **already here** and keep no box, and ticking one of
  the others adds it without touching the rest. It is offered each time, so leave its files unticked
  if you meant to leave them out. A file over your course's upload limit still stops the whole piece of work.
- **Kept as they were** - the student already has different work here, or an
  earlier pull brought work across and someone has changed it since. It is **never
  replaced**; look at it and decide.
- **Skipped** - and why: the assignment here does not take that kind of
  submission (switch files or online text on in its settings), a file is larger
  than your course allows, the assignment is a team assignment, a file did not
  arrive intact, or you left it unticked.
- **Already the same** - nothing to do.

A pull brings up to 512 MB of files at a time; if there is more, the rest wait
for the next pull.

### Pulling again

Work Course Sync brought across, and that nobody here has changed, follows the
other site: if the student changes it there, the next pull updates it here. As
soon as anyone here touches it, it is yours and later pulls leave it alone.

### In the assignment

The work shows as *Submitted for grading*. The assignment's grader screen does
not know about any mark pulled with **Pull grades**, since those are gradebook
overrides, so it may show the work as ungraded while the gradebook has a grade.
**Pull marks and feedback** (below) gives it the real grade.

### Every attempt, not only the latest

If a teacher on the other site gave a student another go, the student may have
handed in more than once. By default only the latest attempt comes across. Where
your administrator has also allowed pulling every attempt, and the other site
shares them, the page shows a box - **Include every attempt each student handed
in, not only the latest** - above the preview. Tick it and press **Update the
preview**; nothing is written by that. Then each attempt is listed on its own
line, oldest first, and the counts are of attempts, not students.

- **Each attempt is kept here as the same attempt.** Attempt 2 on the other site
  is attempt 2 here, and the latest stays the latest. Course Sync does not
  reopen anything or change the assignment's settings.
- **Work that is already here comes first.** If a student already has different
  work for an attempt, it is kept (as above), and the attempts *after* it are
  left until you have sorted it out, so the two histories are not mixed. The
  attempts before it still come across.
- **No gaps.** If an attempt cannot be brought (a file did not arrive intact, or
  it is over the limit for one pull), that student's later attempts wait for the
  next pull. **The same goes for an attempt you leave unticked:** each attempt has
  its own tick box, but unticking one holds back that student's later attempts of
  the same assignment, so their history has no hole. Tick the earlier ones, or
  none of them. An attempt that is already here, and so has no tick box, holds
  nothing back.
- **A warning, not a stop.** If this assignment allows fewer attempts than the
  other site has, the page says so. They are all written; you just cannot give
  those students another attempt beyond that here.
- **Latest-only and every-attempt pulls do not mix for one student.** Once a
  student's attempts have been pulled, pulling only the latest would write the
  newest over the first, so it leaves that student alone and says why. Pulling
  every attempt again is always safe, and puts a copy made the old way back to
  the attempt it really was if nobody has touched it.

If the other site cannot share every attempt (its Course Sync is too old, or its
administrator has not switched it on), you are told, and a link takes you back to
the latest-only preview.

## Pulling assignment marks and feedback

If teachers on the other site marked the work, Course Sync can bring the **mark
and the written comment** into the copy of the assignment in your course. It is
separate from pulling grades and from pulling submissions, and it only works for
assignments Course Sync copied (or recognised as already here).

You will only see a **Pull marks and feedback** button in the block if an
administrator has switched marks pulling on for this site, **and** one on the
other site has switched marks sharing on there, **and** you hold the Course Sync
permission to pull marks and are allowed to grade assignments in this course.

### What comes across

For each student, the mark for their **latest handed-in attempt**, the comment
the teacher wrote, and any files in the comment. It is written as a real
assignment grade, **given by you** - the grader screen shows it, the gradebook
shows it, and the student sees it as they would any mark. The teacher's name on
the other site is not carried. The student does not need to have handed anything
in here: you can pull the marks without pulling the submissions.

From Moodle 5.3, an assignment that uses marker allocation can also hold each
**marker's own comment**. Those are not carried: only the **overall comment**
is. Where a student has no overall comment, the mark comes without one.

Only assignments graded **in points** on both sites. If the totals differ the
mark is scaled (80/100 becomes 40/50). Scales, ungraded assignments and team
assignments are skipped, and where a marking workflow is used only **released**
marks are pulled.

### What happens

**Pull marks and feedback** first shows you what it *would* do. Nothing is
written until you press **Pull the ticked marks**. Pulling marks writes grades, so
this is the place to hold one back.

Like the submissions page, it starts with a table of counts for each assignment,
then lists each student in a section of their own, which you can open or close.
Each line says what would happen to it:

- **New** or **Updated** - will be written. These have a tick box, ticked to begin
  with. **Untick** the marks you do not want; they are not pulled, nothing is
  remembered about them, and the next preview offers them again. The box at the top
  of a student's section ticks or unticks all of theirs, and **Select all / none**
  does the whole page.
- **Kept as they were** - the student already has a different mark or comment here
  (a marker's own comment counts), or an earlier pull brought a mark across and
  someone has changed it, or a marker has commented on it, since. It is **never
  replaced**; look at it and decide.
- **Skipped** - and why: the assignment here is not graded in points, the
  comments feedback is not switched on here, the grade is locked in the
  gradebook, a file did not arrive intact, or you left it unticked. A mark a
  teacher removed here after it was pulled is offered again as **New**, with a note;
  leave it unticked to keep it removed.
- **Already the same** - nothing to do.

**A mark missing from the gradebook.** Under a marking workflow, versions 1.22.0 to
1.37.1 showed a pulled mark as Released but never put it in the gradebook. If you pulled
marks that way, pulling again lists those students as **Updated**, with a note that the
mark never reached the gradebook. Tick them to put it there. Nothing else about the
mark changes, a grade already in the gradebook is left alone, and a mark you changed
here is left as it is. A mark that is only a comment is not covered. If the other site
no longer shares the assignment, select the students on the assignment's grading page
and set the marking workflow state to **Released** again.

If **Pull grades** had already put a gradebook override on that student's grade,
and nobody has changed it, it is removed once the real grade is in (the table
counts them as **Override removed**). From then on **Pull grades** leaves that
student's grade in this assignment alone. An override you set yourself stays.

### Pulling again

A mark Course Sync brought across, and that nobody here has changed, follows the
other site: if the teacher there changes it, the next pull updates it here. As
soon as anyone here touches the mark or the comment, it is yours and later pulls
leave it alone.

### Every attempt's mark

With the same box ticked on the marks page, the **mark for every attempt** a
student handed in comes across, each onto the same attempt here, with its
comment. The preview gains an **Attempt** column, and each attempt's mark has a tick
box of its own; the other attempts carry on if you leave one unticked.

- **Only onto the right work.** A mark goes onto an attempt only if that attempt
  is here, and - where the student's submissions were pulled - is the same
  attempt from the other site. It is never put on a student's own different
  work, and an attempt that is not here is not made up. Pull the submissions with
  every attempt first.
- **Only the newest attempt changes the gradebook.** The gradebook, the
  student's marking workflow state and a grade sync override are about the
  student's newest attempt; an earlier attempt's mark is kept as history and
  touches none of them.
- **A locked grade stops all of a student's attempts**, not only the newest.
- **Marking workflow on the other site:** only the newest attempt's mark is known
  to be released, so earlier ones are not pulled; the page says so once for the
  assignment.
- Pulling only the latest mark leaves a student whose attempts were pulled alone,
  for the same reason as for submissions.

## Sync history

**View sync history** lists every sync and every grade pull (marked **Grades**,
**Submissions** or **Marks**; when every attempt was pulled the counts say "attempts" and are
of attempts, not students),
newest first, with a coloured label:

- **Completed** — everything it set out to do
- **Needs review** — something was flagged or failed
- **Failed** — it could not run at all

Open any run to see who started it, what it looked at, and the full list of what
was copied and flagged. Runs that did nothing are recorded too, so you can always
tell whether a sync was tried.

A grade pull shows only how many grades each activity gained, kept or skipped —
and, for quizzes, how many attempts — not which students. Who got which grade is
in the gradebook's own history, and the attempts are in the quiz's reports.

## Things worth knowing

**Pictures and files inside text come across.** An image in an activity's
description, in a page, in a text and media area, in a book chapter, a lesson
page, a feedback label, a quiz's overall feedback, or a workshop's instructions
and assessment criteria
arrives with it, as do files attached to a **File** or **Folder** activity. If a
link in some text points at a file that could not be brought across, the results
page names that file, so you know which picture to put back by hand.

**Forum discussions, wiki pages and assignment submissions are not copied.** Those
activities arrive set up but empty. Anything people wrote or handed in stays on
the other site. Only the grades can follow, separately — see
[Pulling grades](#pulling-grades).

**A copied quiz brings its questions, but not every question.** See the table
above — every standard Moodle question type travels, fixed or drawn randomly
from a category; only a type added by a plugin does not. A slot the sync could not rebuild is named on the
results page rather than left for you to notice by opening the quiz.

**A copied database has no custom CSS or JavaScript.** If the original used
either, the copy is made without them and says so. Those two are run as code by
whichever site holds them, and Course Sync does not take code from another site
even when both sites are yours. Paste them across by hand if you wrote them.

**A copied H5P activity brings its content with it.** The interactive content is
a package file, and it is copied whole, so the copy works straight away without
anyone installing anything. If the other site's activity has somehow lost its
package, nothing is created and the sync says so rather than making an activity
that cannot be opened.

**A copied lesson is not password protected,** even if the original was. The
password itself is not copied, and leaving the setting on without it would let
anyone straight in, so the setting comes off too. Set a new one here if you need
it. The sync says so when this happens.

**A marking scale that does not exist here is dropped.** An assignment or forum
graded on a scale this site does not have arrives ungraded rather than pointed at
whatever scale happens to sit at that number. The sync says when it does this.

**Changing the other site's address clears the token and the course mapping.** A
token from one site means nothing on another, so Course Sync discards them rather
than leaving something that would fail confusingly later.

**Do not edit the ID number of a copied activity.** Course Sync uses it to
recognise what it has already brought across. Change it and the next sync will
make a second copy.

**Nothing is automatic.** Course Sync only runs when you choose **Check now**,
and grades only come across when you choose **Pull grades**.

## If you get stuck

The sync history shows exactly what happened and when, which is the first thing
to look at. Most connection problems are on the other site — a token that expired,
a permission not granted — and the message in the block usually names which.
