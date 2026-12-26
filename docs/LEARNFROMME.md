# LEARNFROMME.md

Running log of errors hit, how they were fixed, and traps to watch for when
testing `block_coursesync`.

Started: 2026-09-20 (Phase 1 of 8).
Entries so far:
- **Phase 1** — plugin scaffold, moodle-plugin-ci baseline, rebuild of the Docker
  test environment.
- **Phase 2** — cross-site connection: TLS on the test sites, encrypted token
  storage, custom external service, live ping between two servers.
- **Phase 3** — course mapping and change detection: two more external
  functions, a preview of what has changed, and a phase 2 bug found by writing
  the first test of the block's own configuration form.
- **Phase 4** — the full pull-and-rebuild pipeline for mod_page, the
  `activity_handler` extension pattern, and the first real Sync now button.
- **Phase 5** — handlers for the remaining v1 types (URL, Label, Resource with
  its files, Forum), and chunked file transfer with integrity checking.
- **Phase 6** — conflict flagging, a persistent sync history, and the real
  privacy provider that storing a user id made necessary.
- **Phase 7** — security hardening: SSRF protection at two layers, an XSS hole
  closed, an endpoint audit, and remote content treated as hostile.
- **Phase 8** — test coverage completed, three documentation deliverables, and a
  full-flow Behat test that found a bug phase 7 had introduced.
- **Phases 9-12** — more activity types, H5P, choosing what to sync.
- **Phase 13** — question banks, quiz questions, Cloze, repeatable sync
  (reconstructed from notes on 2026-09-23).
- **Phases 14-17** — every core question type.
- **Phase 15** — updating changed activities (replace or new edition).
- **Phases 18-19** — embedded files in text; quiz overall feedback.
- **Phases 20-21** — SCORM, IMS, LTI, BigBlueButton.
- **Phase 22** — subsections, and a placement bug that predated them.
- **Phase 23** — sync page always lists everything; already-synced activities
  can be copied again (replace, or "(copy)" when people have work in it).
- **Phases 24-33** — the full code review and security audit of 2026-09-24,
  one phase per finding: a stored XSS, a manager-only setup permission and
  category-scoped tokens, per-type permission checks, streamed file transfer,
  a run lock, replace keeping local set-up, crash-proof runs, the block form,
  outgoing-request hardening, and tidy-up.
- **Phase 136** — walkthrough of HEAD on Moodle 5.3: ten problems found.
- **Phase 137** — three of them fixed: unenrolled scheduler, setup code course,
  history wording.
- **Phase 138** — privacy registry text: messaging link, and what pulls write.
- **Phase 139** — v1.43.2-beta: the fixes of phases 134-138.
- **Phase 140** — Marketplace package and release walkthrough for v1.43.2-beta (no plugin code).
- **Phase 141** — v1.44.0-beta: a day and a time of day for automatic syncs.
- **Phase 142** — walk-through PDFs rebuilt for v1.44.0-beta (set-up guide now leads with the quick way).
- **Phase 143** — Moodle Marketplace package for v1.44.0-beta; README facts corrected.
- **Phase 144** — v1.44.1-beta: half-made activities removed; a handler failure no longer misreports a copy.
- **Phase 145** — v1.44.2-beta: a copy whose activity cannot say who has work in it is kept.
- **Phase 146** — v1.44.2-beta: leftovers from failed copies are cleared by the next sync.
- **Phase 147** — v1.44.2-beta: assignment reopen settings, developer messages that threw, the upgrade command.
- **Phase 148** — v1.44.3-beta: edits inside an activity are offered as changes.

---

## Part 1 — Errors found and fixed

### 1.1 Environment / tooling

**`moodle-plugin-ci` had no dependencies installed**
`../moodle-plugin-ci/vendor/` did not exist, so no CI command could run.
*Fix:* `composer install --no-interaction --no-progress` in `moodle-plugin-ci/`.

**`/tmp` is a 1.9 GB tmpfs — too small for a Moodle install**
A CI Moodle checkout plus `node_modules` and dataroot is ~1.4 GB and would have
filled it.
*Fix:* built the CI environment under `/home/vagrant/cs-pro/ci/` (44 GB free on
`/`) instead of the session scratchpad.

**`moodle-plugin-ci install` failed: `database "csci" already exists`**
I created the Postgres database by hand first. The `install` command creates it
itself and aborts if it is already there.
*Fix:* `DROP DATABASE csci`, delete the half-written `ci/moodle` and
`ci/moodledata`, re-run `install`. **Never pre-create the database.**

**`The "-m" option does not exist.`**
Not every moodle-plugin-ci subcommand takes `-m`. Standalone commands —
`phplint`, `codechecker`/`phpcs`, `phpmd`, `savepoints` — reject it. Only the
ones needing a bootstrapped Moodle accept it: `validate`, `phpdoc`, `phpunit`,
`behat`, `mustache`, `grunt`.

### 1.2 Coding standards and tests

**`PSR12.Classes.OpeningBraceSpace.Found` — 3 files**
A blank line sat between the class opening brace and the first member in
`block_coursesync.php`, `classes/privacy/provider.php` and the test class.
*Fix:* `moodle-plugin-ci codefixer ./`, which fixed all three automatically.

**`moodle.PHPUnit.TestCaseCovers.Missing` — 2 warnings**
`test_capabilities_are_defined()` and `test_sync_capability_defaults()` had no
coverage metadata.
*Fix:* marked both `#[CoversNothing]` — they exercise `db/access.php` data, not a
class method. **Note the trap:** this sniff only fired when `codechecker` was run
from inside the Moodle tree (`ci/moodle/public/blocks/coursesync`). Run from the
standalone source directory it reported a clean pass. Always run `codechecker`
from the in-Moodle path before believing it.

**PHPUnit reported 6 deprecations while still passing**
`OK, but there were issues! ... PHPUnit Deprecations: 6` — PHPUnit 11.5 deprecates
metadata in doc-comments (`@covers`, `@coversDefaultClass`, `@coversNothing`);
it is removed in PHPUnit 12.
*Fix:* converted to attributes — `use PHPUnit\Framework\Attributes\CoversClass;`
with `#[CoversClass(coursesync_block::class)]` on the class and `#[CoversNothing]`
on the two data tests. Matches what Moodle 5.1 core now does, e.g.
`public/blocks/recentlyaccesseditems/tests/helper_test.php`.

**Test bootstrap used `$CFG->dirroot`-relative requires**
`require_once($CFG->dirroot . '/blocks/coursesync/block_coursesync.php')` is
fragile under the Moodle 5.1 `public/` docroot split.
*Fix:* `__DIR__`-relative requires (`__DIR__ . '/../../moodleblock.class.php'`),
which is what core block tests do.

### 1.3 Behat

**Every scenario failed: `http://localhost:8000 is not available`**
An orphaned `php -S localhost:8000` (pid 244729, from a previous session,
serving the long-deleted `/home/vagrant/dev/moodle/ci-scratch/moodle/public`) held
`[::1]:8000`. moodle-plugin-ci's own web server could not bind and died silently
because its output is disabled — so the only symptom was the "not available"
message, three times over as it auto-reran.
*Fix, without killing the user's process:* set
`$CFG->behat_wwwroot = 'http://127.0.0.1:8001'` in the CI `config.php`, re-run
`php admin/tool/behat/cli/init.php` (the base URL is baked into the generated
`behat.yml`, so editing config alone is not enough), then start the web server
and Selenium by hand.

**`docker: Conflict. The container name "/selenium" is already in use`**
Even without `--start-servers`, the behat command tried to start Selenium.
Cause: `moodle-plugin-ci install` writes `MOODLE_START_BEHAT_SERVERS=YES` into
`moodle-plugin-ci/.env`, and `BehatCommand` honours it before it looks at the
flag.
*Fix:* prefix the invocation with `MOODLE_START_BEHAT_SERVERS=NO`. Shell
environment wins because the Dotenv loader does not override existing vars.

### 1.4 Docker test environment

**`docker exec` failed: `current working directory is outside of container mount
namespace root -- possible container breakout detected`**
Alarming message, mundane cause: the containers' bind-mount **sources** had been
deleted. `/home/vagrant/cs-dev/` (the compose project, the shared Moodle
checkout, the cleanroom tree and all three `config-*.php`) no longer existed —
it looks as if it was renamed to `cs-pro` while the stack was running. It is not
about the shell's own working directory; `cd /` does not help. The DB and
Selenium containers, which have no host bind mounts, exec'd fine.

**All three sites returned HTTP 403** — same root cause: Apache's docroot
`/var/www/html/public` resolved into a dangling mount.

*Fix:* reconstructed `env/docker-compose.yml` and `config-{a,b,c}.php` from
`docker inspect` of the orphaned containers, then `docker compose down` +
`up -d`. The nine named volumes were preserved, so every site came back with its
data. `cleanroom` had to be re-cloned from `../moodle` at the same commit.

**`Cannot downgrade block_coursesync from 2026092100 to 2026092000`**
All three sites still had a *later* `block_coursesync` (v2026092100, four
capabilities, three tables) plus a companion `local_coursesync_provider`
(v2026092101) registered from an earlier attempt whose code is gone.
*Fix (user's choice — purge, not version-bump):*
`admin/cli/uninstall_plugins.php --plugins=block_coursesync,local_coursesync_provider --run`
on A, B and C. Pre-purge dumps are in `backups/site-{a,b,c}-20260920.sql.gz`.

**The uninstaller left an orphaned block instance on site C**
`mdl_block_instances` id 6 survived on the XSITE course after the plugin was
deregistered from `mdl_block`.
*Fix:* `blocks_delete_instance()` via a CLI one-liner — **not** raw SQL, so
`block_positions` and the block context are cleaned up too.

**The uninstaller does not touch test-site table prefixes**
Site A kept `phpu_block_coursesync_*` and `bht_block_coursesync_*` after the
live-site uninstall, because `admin/cli/uninstall_plugins.php` only operates on
`$CFG->prefix`.
*Fix:* dropped them explicitly. Remember this whenever a plugin is uninstalled
from a site that has PHPUnit/Behat initialised.

### 1.5 Mistakes in my own throwaway scripts (logged so they are not repeated)

**`Trying to reference an unknown block region side-pre`**
`$page->blocks->add_block()` on a bare `moodle_page` throws unless the region is
registered first. Needs `$page->blocks->add_region('side-pre');` and
`$page->blocks->load_blocks();` before the call.

**`column "version" does not exist`** — `mdl_block` has no `version` column in
Moodle 5.1. Plugin versions live in `mdl_config_plugins` as
`plugin='block_coursesync', name='version'`.

**A `Monitor` until-loop never exited** — `until ! pgrep -f "moodle-plugin-ci
install --moodle"` matched *its own* command line, so the condition was never
true. Use a PID, a marker file, or `pgrep -f` with a pattern that cannot match
the watcher.

**Piping a command into `tail` hides its exit code** — `cmd | tail -50; echo $?`
reports `tail`'s status, so failures looked like successes. Use
`set -o pipefail` and `${PIPESTATUS[0]}`.

---

## Part 2 — Be cautious of these when testing

### 2.1 The two test servers are not independent

**Sites A and B share one Moodle checkout** (`../moodle`) and **both mount the
same plugin directory** (`../moodle-block_coursesync`). Consequences:

- A host edit is live on A *and* B simultaneously. There is no copy step, and no
  isolation — a syntax error takes down both sites at once.
- You **cannot** test plugin version X on A and version Y on B. If a phase needs
  a requester running one build against a provider running another, the compose
  file has to change first (give B its own checkout, or its own plugin mount).
- Site C (`../cleanroom`) is deliberately plugin-free. Keep it that way; it is
  the control for "what a site without the plugin sees".

### 2.2 Version numbers are a one-way ratchet

Sites A and B now hold `block_coursesync = 2026092000`. Moodle refuses any lower
number with `cannotdowngrade` — that is exactly how this session got blocked.

- Always **increase** `$plugin->version` when the schema or capabilities change.
- If you ever need to go backwards (e.g. reverting to an earlier phase), you must
  uninstall first, or restore from `backups/`.
- Editing `version.php` without bumping means `admin/cli/upgrade.php` silently
  does nothing — a real trap when `db/access.php` changed and you wonder why the
  new capability never appeared.

### 2.3 Capability context level

`block/coursesync:sync` is declared at **`CONTEXT_COURSE` (50)**, not
`CONTEXT_BLOCK` (80). This was a deliberate Phase 1 decision.

- If a later phase moves it, Moodle does **not** relocate an existing capability
  — it needs an explicit upgrade step, and role overrides made at the old level
  will not follow.
- The purged legacy plugin had `:sync` at context 80. Any old notes, screenshots
  or role exports from that build will disagree with the current site state.

### 2.4 The placeholder string contains a real em dash

`Course Sync — not yet configured` uses U+2014 (verified: bytes `e2 80 94`), in
the lang file, the PHPUnit test and the Behat feature.

- Copy-pasting through an editor or terminal that normalises punctuation will
  turn it into `-` or `--` and the assertion will fail with a diff that looks
  identical to the eye.
- If a string comparison fails for no visible reason, check the bytes first.

### 2.5 PHPUnit invocation traps

- Running `vendor/bin/phpunit path/to/test.php` **without** `-c <moodle>/phpunit.xml`
  dies with `Class "advanced_testcase" not found`. Always pass the config.
- Running the full config reports **~4150** deprecations from core. Scope with
  `--testsuite block_coursesync_testsuite` to see only this plugin's 0.
- `--display-deprecations` does **not** show PHPUnit *runner* deprecations. The
  flag you want is `--display-phpunit-deprecations`.
- `OK, but there were issues!` is not a pass in spirit. Investigate before
  calling a baseline clean.

### 2.6 The CI install is a separate copy — keep it in sync

`/home/vagrant/cs-pro/ci/moodle/public/blocks/coursesync` is a **copy**, not the
bind mount the Docker sites use. After every source edit:

```bash
rsync -a --delete --exclude '.git' \
  /home/vagrant/cs-pro/moodle-block_coursesync/ \
  /home/vagrant/cs-pro/ci/moodle/public/blocks/coursesync/
```

Forgetting this means CI happily tests the previous version and reports green.

### 2.7 Behat needs a manual setup dance

On the CI install, until pid 244729 is gone:

```bash
# 1. web server on the non-conflicting port
php -S 127.0.0.1:8001 -t /home/vagrant/cs-pro/ci/moodle/public &
# 2. selenium on the host network
docker run -d --rm --name=selenium --network=host --shm-size=2g \
  -v /home/vagrant/cs-pro/ci/moodle:/home/vagrant/cs-pro/ci/moodle \
  selenium/standalone-firefox:4
# 3. run, overriding the .env that forces server startup
cd /home/vagrant/cs-pro/ci/moodle/public/blocks/coursesync
MOODLE_START_BEHAT_SERVERS=NO \
  ../../../../../moodle-plugin-ci/bin/moodle-plugin-ci behat \
  -m /home/vagrant/cs-pro/ci/moodle --profile=firefox ./
```

Stop both afterwards. If `behat_wwwroot` is ever changed again, re-run
`admin/tool/behat/cli/init.php` — editing `config.php` alone is not enough.

Site A has its own Behat setup (`bht_` prefix, `behat_wwwroot = http://web-a`,
the `selenium` compose service). It has **not** been initialised since the
rebuild; `init.php` there will create `bht_` tables from scratch.

### 2.8 Destructive operations to avoid

- **Never `docker compose down -v`** in `env/`. The `-v` destroys all nine named
  volumes: every site's database, moodledata, phpunitdata and behatdata. Plain
  `down` is safe and was used for the rebuild.
- `coursesync-ci-db` (port 5433) is **not** part of the compose project — it has
  no compose labels and `down` will not touch it. It backs the `csci` CI
  database. Do not delete it expecting the sites to be unaffected, or vice versa.
- The `coursesync-shared` network was created by hand, has no labels and nothing
  attached. Leave it unless a later phase genuinely needs it.
- `backups/site-{a,b,c}-20260920.sql.gz` are point-in-time, taken **before** the
  legacy purge. Restoring one brings the old v2026092100 plugin registrations
  back with it.

### 2.9 Things still unresolved

- **Stale `php -S` (pid 244729)** is still running, serving a deleted directory
  and holding `[::1]:8000`. Harmless in itself, but it is why the Behat
  workaround exists. Killing it lets `--start-servers` work normally.
- **The environment does not match its description.** These are Docker/Apache
  containers, not native LEMP hosts with SSH. Worth reconciling before anyone
  writes deployment notes against the wrong assumption.
- **The purged schema is a hint, not a spec.** The old build's
  `block_coursesync_connection` columns (`remoteurl`, `token`, `tokenhint`,
  `remotecourseid`, `remotecoursename`, `remoterelease`, `providerversion`,
  `setupstage`, `status`) plus `_map` and `_run` tables and a whole
  `local_coursesync_provider` plugin show where phases 2–8 were heading. The code
  is gone, so treat it as a sketch to re-derive, not a design to restore.

---

# Phase 2 — cross-site connection

## P2.1 Errors found and fixed

### Every cross-site call was a redirect, not a call

`https://web-b/webservice/rest/server.php` from site A returned
`303 -> http://localhost:8081/...`. Moodle compares the request's host and port
against `$CFG->wwwroot` in `lib/setuplib.php:707` and redirects on any mismatch.
With `wwwroot = http://localhost:8081`, "localhost" inside container A is A
itself, so the two sites could never talk.

*Fix:* give both sites a `wwwroot` on the VM's static host-only IP,
`192.168.56.10`, which resolves the same from the host, from the containers and
from the desktop. Ports were re-bound from `127.0.0.1` to that address.

### Apache must listen on the same port the host publishes

Publishing `8443:443` looks natural and produces an endless redirect. Moodle
builds `$rurl['port']` from `SERVER_PORT`, which would be 443 inside the
container while `$CFG->wwwroot` says 8443 — a permanent mismatch.

*Fix:* `env/tls/10-coursesync-ssl.sh` makes Apache listen on `SITE_HTTPS_PORT`
and compose publishes it 1:1 (`8443:8443`, `8444:8444`, `8445:8445`).

### Moodle blocked its own outgoing call

`\core\http_client` runs `curl_security_helper` on every request. Two site
settings stopped the ping before it left the building:

- `curlsecurityallowedport` defaults to `443,80`. Our source site is on 8444.
- Site B additionally had `curlsecurityblockedhosts` covering `192.168.0.0/16`,
  which is the host-only network.

*Fix:* add 8444 to `curlsecurityallowedport` **on the calling site**. This is a
site configuration change, not a code weakening — the SSRF protection stays
fully active, and the `errorblocked` path was verified for real before the port
was allowed.

### `accesslib_clear_all_caches_for_unit_testing()` throws outside tests

`Coding error detected ... You must not call clear_all_caches outside of unit
tests`. Use `reload_all_capabilities()` (or `purge_caches()`) in CLI scripts.

### `webservice/rest:use` has no default archetypes

`webservice/rest/db/access.php` declares it with an **empty** `archetypes`
array, so no role grants it. A sync account needs both
`block/coursesync:sync` and `webservice/rest:use` explicitly, or Moodle refuses
the call. This was missing from the first draft of the wizard text and the docs.

### `get_content()` assumed `$this->page->course` exists

Phase 1's test caught it: `Attempt to read property "course" on null`, then
`dml_missing_record_exception` from `context_course::instance(null)`. A block can
be instantiated without a page.

*Fix:* `get_course_id()` / `get_course_context()` fall back to the block
instance's own context, and `get_content()` degrades to the placeholder when
neither is available.

### Guzzle options on the client behaved differently from options on the request

`HTTP_ERRORS => false` was set when constructing `http_client`, so the injected
mock client in tests did not have it and threw on a 404 — a 404 was classified
`errorunreachable` instead of `errornotmoodle`. The test only disagreed with
production because the setup differed.

*Fix:* move `timeout`, `connect_timeout`, `http_errors` and `verify` onto the
`post()` call, so they hold however the client was built.

### PHPUnit: "Unexpected debugging() call detected"

Any `debugging()` a test triggers must be acknowledged with
`$this->assertDebuggingCalled()`, or PHPUnit reports a notice and the run ends
with `OK, but there were issues!`.

### phpmd cyclomatic complexity

`remote_url::validate()` reached 11 and `remote_client::classify_moodle_error()`
reached 14 against a threshold of 10. Fixed by extracting
`has_required_parts()` / `has_valid_port()`, and by replacing a long `switch`
with a lookup array — which reads better anyway.

### `defined('MOODLE_INTERNAL') || die();` is wrong in `db/upgrade.php`

`moodle.Files.MoodleInternal.MoodleInternalNotNeeded` — a file that only defines
functions has no side effects to guard. No core block has it there either.

### The wizard never advanced past step 1

The forms were built as
`new remote_url_form($pageurl, null, 'post', '', null, true, [...])`. The 7th
parameter of `moodleform::__construct()` is **`$ajaxformdata`**, not
`$customdata` (which is the 2nd). Passing custom data there makes the form treat
it as submitted AJAX data and `get_data()` never returns.

*Fix:* `new remote_url_form($pageurl)` and populate via `set_data()`. Two forms
on one page are fine — Moodle distinguishes them by the hidden `_qf__<formname>`
field.

### `passwordunmask` was the wrong element

It is built for admin settings and depends on JavaScript. Replaced with a plain
`password` element, which works in a non-JS Behat run and is the right shape for
a write-only token anyway.

### CI Moodle has no live site

`php admin/cli/upgrade.php` in `ci/moodle` fails with *"Config table does not
contain the version"* — `moodle-plugin-ci install` only builds the PHPUnit and
Behat sites. After adding `db/install.xml`, re-run
`php admin/tool/phpunit/cli/init.php` so the test database picks up the new
table.

## P2.2 Be cautious of these when testing

### The site URLs have changed

| Site | Old | New |
| --- | --- | --- |
| A (destination) | http://localhost:8080 | **https://192.168.56.10:8443** |
| B (source) | http://localhost:8081 | **https://192.168.56.10:8444** |
| C (clean room) | http://localhost:8082 | **https://192.168.56.10:8445** |

Your browser will warn about the certificate until you import
`env/tls/ca.crt` into its trust store. The certificate covers
`IP:192.168.56.10`, `IP:127.0.0.1`, `DNS:localhost` and `DNS:web-a/b/c`, but
reaching a site by any name other than the one in its `wwwroot` still redirects.

**The certificate expires 2028-12-23.** Re-issue it from `env/tls/ca.key` before
then, or every cross-site call starts failing with `errorcertificate`.

### Port allowances are one-directional

Only site A has 8444 in `curlsecurityallowedport`. If you ever test **B calling
A** you must, on site B:

1. add `8443` to `curlsecurityallowedport`, and
2. clear `192.168.0.0/16` from `curlsecurityblockedhosts`, which currently
   covers the host-only network.

Forgetting either produces `errorblocked`, which reads like a bug in the plugin
but is Moodle protecting the site correctly.

### Changing the remote URL deliberately destroys the token

`connection::set_url()` wipes the token, the hint and the test result whenever
the normalised URL differs. A token from one site is meaningless to another, and
silently keeping it would produce a baffling failure later. Re-saving the *same*
URL (even with a different trailing slash) keeps it.

### The token cannot survive a database-only restore

The encryption key lives in the site's secret data directory, not the database.
Restore the database somewhere else and `connection::get_token()` returns null
and the block says so. That is intended behaviour, not a bug — but it means a
restore drill must copy the key file or plan to re-enter tokens.

### Two capabilities, two contexts

`block/coursesync:sync` is declared at `CONTEXT_COURSE` for role overrides, but
the source site checks it at **system** context for the token's account.
`has_capability()` does not enforce the declared context level — that only drives
the role-definition UI — so this works, and there is a test pinning the
behaviour. Do not "fix" the context level without reading that test.

### The ping says nothing about courses

`block_coursesync_ping` returns site name, release and plugin version only. If a
later phase needs more, add a *new* function rather than widening this one: it is
the function the token is scoped to, and it is called before trust is
established.

## P2.3 Things needing your attention

### A leftover admin token on site B (security) — RESOLVED 2026-09-20

Site B carried a hand-made external service from the abandoned earlier build:

| | |
| --- | --- |
| Service | `CourseSync Probe` (`coursesync_probe`), id 2 |
| Enabled | yes |
| Authorised users only | **no** — any user with `webservice/rest:use` could call it |
| File download / upload | **both enabled** |
| Functions | `core_course_get_contents`, `core_course_get_courses`, `core_course_get_course_module`, `core_course_check_updates`, `core_question_search_shared_banks`, `core_webservice_get_site_info` |
| Token | id 1, bound to **`admin`**, created 2026-09-20 00:59, **never expired** |

A standing administrator credential on an unrestricted service with file access,
unused by anything in phase 2.

**Deleted** at the user's instruction via `webservice::delete_service()`, which
removes the authorised users, the service functions, the tokens and the service
row together — rather than by raw SQL, which would have left orphans. A dump was
taken first: `backups/site-b-20260920-before-probe-delete.sql.gz`.

Verified afterwards: no orphaned rows in `external_services_functions` or
`external_services_users`, the phase 2 ping still succeeds, and an audit of all
three sites now shows only

- `moodle_mobile_app` (core, disabled) on each site
- `block_coursesync` — enabled and restricted on B (the source), installed but
  disabled on A (the destination, which does not need to expose it)
- exactly one token anywhere: `coursesync_service` on B's Course Sync service

**Worth noting:** that service's function list shows the earlier build tried to
move activity content using *core* web services. The phase 2 architecture note
rules that approach out, and this is evidence of why the question came up.

### Accounts and roles created during testing

On site B, following `docs/REMOTE_SETUP.md`:

- user `coursesync_service` (a service account, manual auth)
- role `coursesyncservice`, assigned at system level, granting
  `block/coursesync:sync` and `webservice/rest:use`
- a permanent token for that account on the `Course Sync` service

The token's plaintext was written to site B's moodledata during setup so the
destination could be configured; **that file has been deleted**. The only copy
now is encrypted in site A's database and hashed in site B's token table.

---

# Phase 3 — course mapping and change detection

## P3.1 Errors found and fixed

### Saving the block's own config form silently did nothing (a phase 2 bug)

`instance_config_save()` checked `$data->config_remoteurl`. Moodle strips the
`config_` prefix in `block_manager::save_block_data()`
(`lib/blocklib.php:1971-1977`) before calling it, so the field arrives as
`$data->remoteurl` and the branch was never entered. The URL fell through to
`parent::instance_config_save()` and was written into `configdata` instead of
the connection table.

It went unnoticed in phase 2 because every test drove the wizard or called
`connection::set_url()` directly — nothing exercised the block's **Configure**
form. Fixed, and `test_instance_config_save_stores_the_remote_url()` now pins
both halves: the URL reaches the table, and nothing is mirrored into
`configdata`.

**The lesson:** a form field and the method that saves it are two different
things. Test the save path, not just the validator.

### `validate_context()` on a course context demands enrolment

Both new functions failed with `require_login_exception: Course or activity not
accessible. (Not enrolled)`. `external_api::validate_context()` ends with
`require_login($course, ...)` (`lib/external/classes/external_api.php:520`), and
a sync service account is never enrolled in the courses it reads.

This was not just a test artefact — the live service account would have hit it
too. `ping` was unaffected because it validates the **system** context.

*Fix, in two parts:*

1. The sync account also needs **`moodle/course:view`** ("View courses without
   participation"). This is the same capability core requires of its own
   cross-course functions — `core_course_get_courses` checks it per course.
2. Check `block/coursesync:sync` **before** `validate_context()`, so a missing
   sync permission is reported as exactly that instead of the much more
   confusing "course not accessible".

`require_login_exception` carries errorcode `requireloginerror`, now mapped to
its own message naming `moodle/course:view`.

### Language strings were double-quoted

The generated strings came out as
`$string['coursemapped'] = "Mapped to {$a->fullname} ...";`. In a double-quoted
PHP string, `{$a->fullname}` interpolates **at parse time** against an undefined
`$a`. Moodle lang strings must be single-quoted so the placeholder survives to
`get_string()`. Six strings were affected.

### phpcs and phpmd, again

- `PSR12.Classes.OpeningBraceSpace.Found` — still the habit of a blank line after
  `{`. `codefixer` handles it; run it before believing anything.
- Multi-line call formatting in the tests — also auto-fixed.
- `moodle.Commenting.InlineComment.NotCapital` fires on a comment that starts
  with a function name, e.g. `// validate_context() calls ...`. Reword to start
  with a capitalised word.
- phpmd complains about `connection_test` having 17 public methods. Informational
  only; it exits 0.

## P3.2 Be cautious of these when testing

### The sync account now needs three capabilities

On the **source** site, at system level (or per course if you want to restrict
which courses can be pulled from):

| Capability | Why |
| --- | --- |
| `block/coursesync:sync` | The plugin's own gate, checked by every function |
| `webservice/rest:use` | No role grants it by default |
| `moodle/course:view` | `require_login()` runs for every course-scoped call and the account is never enrolled |

Site B's `coursesyncservice` role has all three. Miss the third and the
destination reports *"The sync account on the other site is not allowed to see
that course"* — which is accurate, but only if you know where to look.

### "Since" is exclusive, and that is deliberate

`get_modified_activities` returns activities with `timemodified > since`, not
`>=`. An activity modified in the same second as the last sync is **not**
reported.

The alternative is worse: with `>=`, every call would return the same items
forever once `lastsync` starts being written in phase 4. There is a test pinning
this (`test_boundary_is_exclusive`). If phase 4 ever sees an activity apparently
skipped, this is the first place to look — but changing it will reintroduce the
repeat-forever bug, so fix the timestamp being stored instead.

### Modification time does not come from `course_modules`

`course_modules` has `added` (creation) and no `timemodified`. The time comes
from each activity's own table, read one module type at a time. All 23 core
activity types have `timemodified`; a third-party type that does not falls back
to `added`, which means **edits to such an activity will not be detected** —
only its creation. Worth checking if you install an unusual activity type.

### `lastsync` is intentionally never written in phase 3

The preview reads `lastsync` to decide what to ask for and deliberately leaves
it alone. Writing it here would mark activities as synced when nothing had been
copied, hiding them from the first genuine run in phase 4. The live test asserts
it still reads "never" after a preview. **If you see `lastsync` set on a phase 3
connection, something is wrong.**

### Changing the remote URL now clears the course mapping too

Already true of the token; the course id, shortname, name and reference go with
it. A course id on one site means nothing on another, so keeping it would map
the block to whatever happened to share that id. Re-saving the *same* URL keeps
everything.

### Hidden activities are reported

`get_modified_activities` returns every activity in the course, including ones
hidden from students. The capability check is the gate, not per-activity
visibility. That is defensible — an administrator deliberately authorised this
account to sync the course — but it does mean a destination teacher sees the
names of hidden activities. Worth revisiting in the security phase.

### Test data added to site B, and removed again

The live test added two activities to the source site:

- `Phase 3 detection test` (assign, idnumber `PHASE3TEST`) in **REMOTE1** — the
  activity that proved change detection
- `Decoy in the wrong course` (page) in **CSB** — added to prove scoping, and it
  correctly never appeared on the destination

**Both were deleted on 2026-09-20** at the user's request, with
`course_delete_module($cmid, false)` so grades, files and completion data went
with them rather than leaving orphans. Each deletion was guarded by a check that
the module type, name and course matched what was expected, so a wrong cmid
would have been refused rather than silently removing something else. Dump kept
at `backups/site-b-20260920-before-testdata-delete.sql.gz`.

REMOTE1 is back to its original five activities (forum, page, label, url, qbank)
and CSB has none.

### Phase 3 does not detect deletions

Confirmed while cleaning up: after the test activity was deleted on the source,
the destination simply stopped listing it. There is no "removed" signal —
`get_modified_activities` reports what currently exists and has changed, so a
deletion is only visible as an absence.

That is fine for a preview, but a real sync needs to decide what to do about an
activity that disappears upstream. Worth settling deliberately in phase 4 or 5
rather than discovering it as a surprise.

---

# Phase 4 — pull and rebuild, for Page

## P4.1 Errors found and fixed

### `course/lib.php` is not loaded until something happens to load it

The live sync failed with:

```
Error: Call to undefined function block_coursesync\local\handler\add_course_module()
```

`add_course_module()`, `course_add_cm_to_section()` and friends live in
`course/lib.php`, which Moodle does **not** load during bootstrap. Measured
directly:

```
after bootstrap          : add_course_module=NO
after mod/page/lib.php   : add_course_module=NO
after get_course()       : add_course_module=NO
after get_fast_modinfo() : add_course_module=yes
```

So whether the function exists depends on what else the request happened to do
first. `get_fast_modinfo()` pulls it in; nothing else on that list does.

*Fix:* `require_once($CFG->dirroot . '/course/lib.php')` inside the handler
methods that use those functions, and call them as `\add_course_module()` etc.
so it is obvious they are global rather than namespaced.

**Worth noting honestly:** the *first* live sync created a page successfully with
the same code, and the second failed. I could not account for what loaded
`course/lib.php` on that first run. That inconsistency is the whole argument for
requiring the library explicitly rather than relying on ambient loading — a bug
that appears only sometimes is worse than one that always fails.

This is exactly the trap Momopda's own `block.md` guidance warns about under
"Required Library Includes". Worth re-reading before writing a handler.

### `FORMAT_HTML` is a string, not an integer

`lib/weblib.php` has `define('FORMAT_HTML', '1')` — the value is the **string**
`'1'`. `assertSame(FORMAT_HTML, $someint)` therefore fails with the unhelpful
*"Failed asserting that 1 is identical to '1'"*.

Only the test assertions were wrong here; the production code casts. But the same
trap will bite any `===` comparison against a FORMAT_* constant.

### `cm_info::sectionnum` is a string

`$cminfo->sectionnum` comes back as `'1'`, not `1`. Same class of failure as
above. Cast before comparing.

## P4.2 Be cautious of these when testing

### The ID number is the sync marker — do not edit it

A synced activity carries `idnumber = coursesync-<remote cmid>`. That is the only
record that it came from somewhere else. Change or clear it and the next sync
will create a **second** copy, because `syncer::find_existing()` will no longer
recognise it.

It is deliberately a generated marker rather than the source's own ID number:
source activities usually have none, and one that does could collide with
something already in the destination course.

### `lastsync` moves only on a clean run

One failure anywhere in the run holds `lastsync` where it was, so the failed
activities are retried next time. This was observed working for real: the run
that hit the `course/lib.php` bug reported `0 created, 0 skipped, 1 failed` and
left `lastsync` untouched.

The flip side is that a permanently failing activity will pin `lastsync` forever
and every run will re-report everything after it. Phase 6's conflict handling
needs an answer for that — probably a per-activity failure record rather than an
all-or-nothing marker.

### The exclusive boundary is easy to trip over in manual testing

A source activity touched **in the same second** as `lastsync` is not detected,
because the comparison is `timemodified > since`. This actually happened while
testing: a page touched immediately after a sync appeared not to be noticed.

It is correct behaviour, not a bug — with `>=` every run would re-report the same
items forever. When testing by hand, leave a clear gap or roll `lastsync` back
explicitly.

### Existing copies are skipped, not updated

If an activity already synced is changed on the source, the sync reports
*"Already copied into this course by an earlier sync"* and leaves the local copy
alone. Updating an existing copy is conflict territory and belongs to phase 6.
Do not read the skip as a failure.

### Embedded files are not copied

A page whose content references `@@PLUGINFILE@@` is still created, and the sync
says so explicitly. The links will not resolve until file transfer is
implemented. `activity_payload::references_files()` is what detects this, and it
checks the intro and every setting.

### Test data now on the live sites

- **Source (site B, REMOTE1):** `Week 2 Reading` (page, cmid 8) — added to prove
  the pipeline. Its `timemodified` was also poked several times during testing.
- **Destination (site A, CSA):** two synced pages, `Week 1 Notes`
  (`coursesync-2`) and `Week 2 Reading` (`coursesync-8`).

The destination copies are the proof that phase 4 works; deleting them means the
next sync recreates them, which is itself a reasonable re-test. `lastsync` on the
destination block is currently set, so a fresh full pull needs it cleared.

---

# Phase 5 — the rest of the v1 activity types

## P5.1 Decisions taken with the user

Three things were flagged before any code was written, because each had a
defensible answer that was not obviously right.

**File transfer.** Moodle's own convention is to fetch files through
`webservice/pluginfile.php` with the token. That endpoint requires
`downloadfiles = 1` on the service, and once enabled it serves **anything** the
token's user can reach through `file_pluginfile` — far wider than our three
narrow functions. Chosen instead: a dedicated chunked function,
`block_coursesync_get_activity_file`, which only serves files in a file area the
activity's own handler has declared. The service keeps `downloadfiles = 0`.

**Forum scales.** `forum.scale` is site-local: positive is a point score and
means the same anywhere, negative is minus the id of a row in that site's
`scale` table. Chosen: send the scale's name alongside the value and match by
name, falling back to an ungraded forum with a note in the sync result.

**Forum types.** The user chose to sync every forum type including `news`.
Note the consequence: Moodle auto-creates one news forum per course, so a
destination course that has (or later gets) its own will end up with two
Announcements forums.

## P5.2 Errors found and fixed

### `cmidnumber` is required by modules that create grade items

The first live five-type sync produced:

```
Warning: Undefined property: stdClass::$cmidnumber in mod/forum/lib.php on line 812
```

`forum_grade_item_update()` reads `$forum->cmidnumber` for the grade item's ID
number. Moodle's own `add_moduleinfo()` sets it; a handler building `$data` by
hand does not, and nothing complains until a warning surfaces inside another
module.

*Fix, deliberately not local to Forum:* a shared
`activity_handler::make_instance_data()` now builds the fields every module's
add-instance function expects — including `cmidnumber` — and all five handlers
start from it. That removes the repetition across handlers and stops the same
class of bug reaching phase 6's types.

### Phase 4 tests encoded "only Page is supported"

Four tests failed after the new handlers were registered:

- `add_created()` gained a notes array where it had a boolean
- `test_unsupported_type_is_refused` used **forum** as its unsupported example
- `test_registry` asserted `supported_modnames() === ['page']`

None were product bugs, but they are a reminder that a test asserting *what is
not supported yet* has a short shelf life. The replacements use `quiz` as the
stand-in for "no handler" and check membership rather than exact list equality
where the list is expected to grow.

## P5.3 Be cautious of these when testing

### Declaring a file area is what authorises reading it

`get_activity_file` refuses any area a handler has not declared in
`get_file_areas()`. There is a test proving that `intro` — a real Moodle file
area — cannot be read through it on a resource. If a future handler needs
another area, it must declare it; do not relax the check.

### File integrity is checked, and a failed file removes the activity

Every file is compared against the SHA1 the source reported. If it does not
match, or a chunk fails, the whole activity is deleted again rather than left
behind. This matters: an activity left in place with missing files would be
marked as synced by its ID number and **never repaired** by a later run.

### Verified live, not just in unit tests

The resource test on the live servers carried two files:

| File | Size | Chunks | Result |
| --- | --- | --- | --- |
| `/handbook.txt` | 20,481 B | 1 | sha1 identical |
| `/appendix/dataset.bin` | 1,510,500 B | 3 | sha1 identical |

That covers the multi-chunk path, a subdirectory file path, binary content, and
the sort order that tells mod_resource which file to open.

### Forum type "single" creates a post

A forum of type `single` makes an opening post out of the description when it is
created. That is how Moodle builds that forum type, not this plugin syncing
posts — but if you are checking that no discussion content crosses, expect to
see one there.

### Label names are derived, not copied

`label_add_instance()` generates the name from the text. The handler sends a
name but Moodle overwrites it. The round-trip test asserts the derived names
match rather than that the sent name survived.

### Test data now on the live sites

Source (site B, REMOTE1) gained a resource, `Course handbook` (cmid 9), with the
two files above. The destination (site A, CSA) holds one synced copy of each of
the five types. Both are the evidence phase 5 works.

---

# Phase 6 — conflicts and sync history

## P6.1 Things worth knowing about the design

### Recording who ran a sync made the plugin hold personal data

Up to phase 5 this plugin genuinely stored none, and declared
`null_provider` honestly. The history table records `userid`, so that
declaration became false and a full privacy provider was required —
`get_metadata`, `get_contexts_for_userid`, `get_users_in_context`,
`export_user_data`, and the three delete methods.

Nothing in the phase brief asked for this. It is not optional: a plugin that
stores user data behind a `null_provider` is misreporting itself to the site's
data requests. Core's own privacy suite (643 tests) passes against the new
provider.

The connection record — remote address and encrypted token — is deliberately
**not** reported as personal data. It is course configuration, not information
about a person.

### Conflicts must not hold the last synced marker

This was the sharpest design decision in the phase, and getting it backwards
would have been a slow-burning bug.

A conflict is a decision the run made and wrote down, not something that went
wrong, so `is_clean()` ignores conflicts and the marker still moves. Holding it
for a conflict would mean that on the **next** run every previously copied
activity is detected again, finds its own copy already present, and is flagged
as a conflict too. One unresolved conflict would cascade into flagging the whole
course, every run, forever.

The cost of moving the marker is that a conflict resolved by hand is never
re-offered by an ordinary sync. That is why the sync page has **Check everything
again**, which runs with `since = 0`. The live test walked exactly that path:
flagged → teacher deletes their local page → full re-check → copied.

### Two kinds of conflict, told apart by the history

| Reported as | Means |
| --- | --- |
| `conflictlocalactivity` | Something carries that identity which Course Sync did not put there |
| `conflictchangedupstream` | An earlier run copied it here, and it has since changed at the source |

The distinction comes from `history::was_pulled_here()`, which scans past runs
for a matching remote/local course module pair.

**A wrinkle worth expecting:** activities copied in phases 4 and 5, *before* the
history table existed, have no record. They are therefore reported as
`conflictlocalactivity` even though this plugin did create them. That is the
honest answer given the data — the history genuinely does not know — but it will
look wrong if you test with pre-phase-6 copies. Test with something copied since.

## P6.2 Be cautious of these when testing

### The safety property, and how it was proven

A local page was created by hand carrying `idnumber = coursesync-10`, the exact
identity the source's cmid 10 would claim. After the sync:

```
NOT OVERWRITTEN : name=My own hand-made page
                : content=THIS CONTENT MUST NOT BE OVERWRITTEN.
NOT DUPLICATED  : 1 activity carries idnumber coursesync-10
```

The changed-upstream case was proven the same way: the local copy still held
`Read the case study.` while the source had moved on to `Revised on the source
after it was copied.`

### Every run is recorded, including the boring ones

A run that pulled nothing still writes a history row, so the history answers
"was this ever tried?" as well as "what did it do?". Run #1 in the live test is
exactly that — `ok`, zero of everything.

### The idnumber is still the whole identity scheme

Everything in this phase rests on `idnumber = coursesync-<remote cmid>`. Edit or
clear it on a copied activity and the next sync will not recognise it, will not
flag it, and **will** create a second copy. That was true from phase 4 and
matters more now that conflict detection depends on it.

### Deleting the block deletes its history

`instance_delete()` now removes the run history alongside the connection. There
is no confirmation step beyond Moodle's own block deletion prompt.

## P6.3 Two bugs the web UI found that CLI testing had hidden

Everything up to this point was verified by running syncs through `docker exec
... php`, which runs as **root**. Driving the real pages over HTTPS as a logged-in
teacher found two things in the first attempt.

### The encryption key was unreadable by the web server

The sync page reported *"The saved token could not be read on this site."*

`core\encryption` creates its key as `0400`, owned by whoever creates it. My CLI
runs were root, so:

```
-r-------- 1 root root 32 /var/www/moodledata/secret/key/sodium.key
```

Apache serves as `www-data`, which cannot read that. Every sync through the web
UI failed at token decryption — for four phases — while every CLI run worked.

**This is a deployment trap, not a plugin bug.** The plugin behaved exactly as
designed: it reported the token as unreadable and told the user to paste it
again, which is the phase 2 behaviour for a missing key. Any site where an
administrator runs a CLI script as root before the web server first touches
encryption will hit the same thing.

*Fix in this environment:* `chown -R www-data:www-data /var/www/moodledata/secret`.
The existing ciphertext still decrypts, because the key itself did not change.

**The process lesson is the bigger one:** CLI verification is not a substitute
for driving the actual pages. Run at least one pass per phase through the real
UI as the real user.

### A silent no-op edit left conflicts showing as "Failed"

The conflict badge on the sync page rendered as **Failed** (red) rather than
**Flagged** (amber). The `'conflict'` arm had never been added: `codefixer` had
reformatted the `default =>` arm onto multiple lines between my reading the file
and editing it, so the string replacement matched nothing — and the script did
not assert that it had.

This is the same mistake as the phase 5 dynamic-property slip. **Every scripted
edit must assert its target was found.** A `str.replace()` that matches nothing
fails silently and looks like success.

## P6.4 Scope note

The phase brief said not to build automated test suites — those are phases 7 and
8. I kept the existing 141 tests passing and updated the three that encoded
phase-5 behaviour (`add_created()` signature, the `syncskippedexisting` reason
that conflicts replaced), but wrote **no new tests** for the conflict logic or
the history.

That leaves real gaps for phase 7 to close:

- `syncer` conflict branching — both kinds, and that neither overwrites
- `history::record()` / `get_runs()` / `was_pulled_here()`
- the privacy provider's export and all three delete paths
- the history UI, including the empty state

All of it was verified live instead, which is good evidence but not a regression
guard.

---

# Phase 7 — security hardening

## P7.1 Real problems found

### An XSS hole from a malicious source site

Core's notification template renders its message with `{{{ message }}}` — a
triple-stache, which is **not escaped**. The template's own docblock says "a
cleaned string (use `clean_text()`)".

`ping_result::get_message()` and `course_result::get_message()` built their
messages by interpolating the other site's name straight into a language string:

```php
get_string('teststatusok', 'block_coursesync', (object) [
    'sitename' => $this->sitename,   // straight from the other site
]);
```

A source site returning `sitename = <img src=x onerror=...>` would have run
script in the destination administrator's browser, on the destination's origin,
at exactly the moment they were testing a connection.

*Fixed in two places, on purpose:* the values are cleaned with `PARAM_TEXT` in
`remote_client` where they arrive, **and** escaped with `s()` where the message
is built. Either alone would do; both means a future call site that forgets one
is still covered.

**The general lesson:** `$OUTPUT->notification()` does not escape. Anything built
from data this site did not author must be escaped before it goes in.

### `javascript:` could have reached a rendered link

`mod_url` stores `externalurl` and renders it as a clickable link. The handler
was copying it across with a plain `(string)` cast, so a source site could have
sent `javascript:...` and had it rendered as a link on the destination.

Now `setting_url()` runs `PARAM_URL`, which rejects it, and a URL that does not
survive cleaning causes the activity to be refused rather than created with a
dangerous address.

### `confirm_sesskey()` returns a bool and does not throw

`setup.php` guarded the connection re-test with:

```php
if ($step === 3 && $test && confirm_sesskey()) {
```

A wrong key silently skipped the action and re-rendered the page unchanged. Not
exploitable, but it reads like a guard while behaving like a filter, and the user
gets no feedback. Replaced with `require_sesskey()` inside the branch.

**Worth checking anywhere you see `confirm_sesskey()` in a condition.**

### `address_in_subnet('0.0.0.0', '0.0.0.0/8')` is false in Moodle

Measured directly:

```
0.0.0.0    in 0.0.0.0/8    => NO
0.1.2.3    in 0.0.0.0/8    => yes
127.0.0.1  in 127.0.0.0/8  => yes
```

The all-zeros address is not matched by the range that contains it. The SSRF test
caught this, which is the whole argument for writing the attack cases rather than
assuming the helper does what its name suggests. Fixed with an explicit
`BLOCKED_ADDRESSES` list for `0.0.0.0`, `::` and `::1`.

### Configuring a block is not the same as being allowed to use its connection

The block configuration form validates the remote course by calling the other
site with the stored token. That was gated only by Moodle's `moodle/block:edit`.
Now it also requires `block/coursesync:sync` before making any outbound call on
the user's behalf.

## P7.2 A design decision that changed during the phase

My first implementation refused a hostname that did not resolve. The phase 2
tests failed immediately, because they used `moodle.example.edu`, which does not
exist.

That was the tests catching a real design mistake, not a stale expectation:

- Saving a configuration value would have depended on DNS being available.
- It bought nothing. A name that resolves safely when saved can resolve to
  `127.0.0.1` an hour later — classic DNS rebinding — and no save-time check can
  prevent that.

*Restructured into two layers:* `validate()` checks at save time and accepts a
name it cannot resolve; `check_before_request()` resolves and checks again inside
`remote_client::call()`, immediately before every outgoing request. The second is
the one that actually protects anything. Moodle's own `curl_security_helper`
inside `\core\http_client` is a third layer on top.

## P7.3 Be cautious of these when testing

### The test sites need the development override

The sites live on `192.168.56.10`, which is exactly what this phase now blocks.
`$CFG->block_coursesync_allowprivateurls = true;` has been added to all three
`config-*.php` files, with a comment saying what it is.

**Verified both ways on the live sites:** with the flag on, a sync runs normally;
with it off, the same call is refused with `[errorurlprivate]`.

It is a config.php flag rather than an admin setting deliberately. Switching off
a protection against the server being used to reach its own network should need
server access, not a checkbox that comes with any compromised admin account.

### New language strings need a cache purge

The first live check of the refusal printed `[[errorurlprivate]]` rather than the
message. The string was in the file; the site's string cache was stale.
`php admin/cli/purge_caches.php` after adding strings, or you will chase a
missing string that is not missing.

### Layer 2 costs a DNS lookup per request

`check_before_request()` resolves the host before every outgoing call. For an IP
literal it is free. For a hostname it is one lookup per web service call, which
during a sync means one per activity. If that ever shows up in a profile, cache
it for the life of the request — do not remove it.

### What the override does *not* relax

Only the private-address rules. Plain `http`, non-HTTP(S) schemes and credentials
embedded in the URL are still refused with the flag on. There is a test pinning
that (`test_override_does_not_relax_anything_else`).

## P7.4 Coverage added

The phase 6 note said conflict logic and history had no regression coverage.
Phase 7 added 27 tests, but they are the security cases the brief asked for —
SSRF ranges, schemes, the override, the request-time check — not the phase 6
gap. **That gap is still open** and belongs to phase 8:

- `syncer` conflict branching, both kinds
- `history::record()` / `get_runs()` / `was_pulled_here()`
- the privacy provider's export and delete paths
- the history UI

---

# Phase 8 — coverage and documentation

## P8.1 Bugs found by writing the tests

### The connection test never ran after pasting a token

The full-flow Behat scenario failed at **Save and test** with *"A required
parameter (sesskey) was missing"*, traced to `setup.php` line 157.

After the token form saves, the page redirects to the step that runs the
connection test:

```php
redirect(new moodle_url($pageurl, ['step' => 3, 'test' => 1]));   // no sesskey
```

Phase 7 changed that step's guard from `confirm_sesskey()` to
`require_sesskey()`. So:

- **Before phase 7:** the redirect arrived without a sesskey, `confirm_sesskey()`
  returned false, and the test was **silently skipped**. The user landed on step 3
  being told the connection had not been tested yet — and would press the button
  manually, which worked, so nobody noticed.
- **After phase 7:** the same redirect threw.

Phase 7 did not break this. It made a pre-existing bug visible, which is what
replacing a silent filter with a real guard is supposed to do. Fixed by carrying
the sesskey through the redirect.

**Neither unit tests nor live CLI testing could have found this** — it only
appears when a browser follows the redirect that a form submission issues.

### `normalise()` hardcoded `https://`

```php
$normalised = 'https://' . strtolower($parts['host']);
```

The scheme was assumed rather than kept, so any address normalised through this
came out as https whatever it was. Harmless in production, because `validate()`
requires https before this is ever reached — but it silently rewrote the Behat
fixture's address, and "silently sends the request somewhere else" is not a
property worth keeping. Now preserves the scheme, with a test.

## P8.2 Behat strips $CFG settings it does not recognise

The full-flow scenario refused its own loopback address even though
`$CFG->block_coursesync_allowprivateurls = true` was in `config.php` and
demonstrably visible from CLI.

`lib/behat/lib.php:231` deletes every `$CFG` key that is not on an allowlist or
prefixed `behat_`:

```php
foreach ($CFG as $key => $value) {
    if (!isset($allowed[$key]) && strpos($key, 'behat_') !== 0) {
        unset($CFG->{$key});
    }
}
```

The escape hatch is `$CFG->behat_extraallowedsettings`:

```php
$CFG->block_coursesync_allowprivateurls = true;
$CFG->behat_extraallowedsettings = ['block_coursesync_allowprivateurls'];
```

**Any plugin with a config.php flag needs this if Behat is to see it.** Added to
the CI install and all three live site configs.

Diagnosing it took a throwaway PHP file in the web root printing the flag, curled
over http, then deleted — worth remembering as a technique when CLI and web
disagree about configuration.

## P8.3 How the full-flow Behat test works

A teacher-facing end-to-end test needs a source site. Rather than depend on a
second server being up, **the Behat site is pointed at itself**: a step
definition enables web services, switches on the Course Sync service, issues a
token to an account holding the three required capabilities, and records the
site's own wwwroot as the remote address. Everything after that is a real web
service call over loopback.

One step is not driven through the interface: entering the remote address in
wizard step 1, because that field requires `https` and the Behat site is served
over plain http. The step definition records the address instead. Token, test,
course mapping, sync, results and history are all driven through the UI.

**If the Behat site ever gains https**, that step definition can be dropped and
the scenario can walk step 1 too.

## P8.4 `php -S` cannot serve a request that calls itself

The full-flow scenario timed out at **Save and test**:

```
cURL error 28: Operation timed out after 20002 milliseconds with 0 bytes
received for http://127.0.0.1:8001/webservice/rest/server.php
```

Not a plugin problem. `php -S` is **single-threaded**. Behat's request to
`setup.php` was still being served when that request made an HTTP call back to
the same server, so nothing was free to answer it — a self-deadlock that sits
there until the client's timeout.

Any self-referential test needs worker processes:

```bash
PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8001 -t /path/to/moodle/public
```

Note also that `nohup ... &` from a tool-run shell did not survive; `setsid`
with stdin redirected from `/dev/null` did.

## P8.5 Three stale-state traps in one session

All three cost a full Behat cycle each, and all three look like code failures:

1. **A killed task had skipped its rsync.** A command shaped
   `rsync ... && behat ...` was stopped; the next run used the *previous*
   feature file. The failure pointed at a line number that did not match the
   source — which is the tell. Check the deployed copy, not the source.
2. **The Behat site was outdated after a version bump.** Bumping
   `$plugin->version` invalidates the test site: *"Your behat test site is
   outdated"*. Re-run `init.php` after any version change.
3. **The same applies to PHPUnit.** Site A reported *"initialised for different
   version"* and needed re-initialising before its suite would run.

## P8.6 Be cautious of these when testing

### Running the suite on the live servers needs Composer

The shared Moodle checkout had no `vendor/`, so PHPUnit could not run there.
Installed inside the container (`composer install` under PHP 8.2) rather than on
the host (PHP 8.4), so the resolved dependencies match the runtime the sites
actually use. `vendor/` is gitignored by Moodle, so the checkout stays clean.

### PHPUnit assertions against Moodle values

Three separate test failures this phase were `assertSame()` against values Moodle
returns as strings: context ids, `pulledcount`, `cm_info::sectionnum`. Cast, or
use `assertEquals`.

### `PARAM_TEXT` leaves the text inside a stripped tag

`clean_param('Notes <script>alert(1)</script>', PARAM_TEXT)` gives
`Notes alert(1)`. The tags are gone, which is the security property; the word
`alert` remaining is not a finding. Assert that no `<` survives, not that a
particular word is absent.

### The full-flow Behat scenario needs the wizard's step 3 -> 4 navigation

Wizard step 3 (the connection test) and step 4 (the course) are separate pages.
A scenario that presses **Save and test** lands on step 3 and must then
`I follow "Next"` before the course field exists. Easy to miss, because the
wizard reads as one continuous flow.

### The plugin now has 208 unit tests and 18 Behat scenarios

Phase 6's coverage gap is closed: conflict branching (both kinds, and that
neither overwrites nor duplicates), history storage and lookup, the privacy
provider's export and all three delete paths, and payload sanitisation all have
tests now.

---

# Phase 9 — five more activity types

Book, Folder, Assignment, Quiz and Wiki, then a full code review and security
audit. The plugin now syncs ten types and has 230 unit tests and 20 Behat
scenarios.

## P9.1 The bug that only a real HTTP round trip could find

**Assignments, quizzes and wikis were listed as available and then refused when
asked for.** The message shown was "The sync account on the other site is not
allowed to see that course" — which was true of nothing.

`block_coursesync_get_modified_activities` validates the **course** context.
`block_coursesync_get_activity` validated the **activity's** context.
`validate_context()` on a module context calls `require_login($course, false,
$cm)`, which additionally requires the account to be allowed to *view that
particular activity*. That capability differs by type: an unenrolled sync account
holding `moodle/course:view` can read a page, a book or a folder, but not an
assignment, a quiz or a wiki.

So the listing offered ten types and the fetch refused three, and the error
classifier mapped `requireloginerror` to a message about course enrolment that
pointed nowhere near the cause.

Fixed by validating the course context in `get_activity` and
`get_activity_file`, matching the listing. `block/coursesync:sync` on the course
is what authorises the read. See `SECURITY.md` for the reasoning and what it
means.

**Why no unit test caught it:** PHPUnit called `get_activity::execute()` directly
as the admin user. The permission problem only exists for the sync account going
through the web service, which is what the Behat scenario does. There is now a
unit test that builds an account with exactly the two documented capabilities and
reads one of every supported type — but the Behat scenario is what found it.

**Be cautious of this when testing:** a unit test that calls an external
function's `execute()` directly proves the function's logic and nothing about who
is allowed to call it. If a capability matters, set the user.

## P9.2 `assign_plugin_config` names are not form field names

The first version of `assign_handler` rebuilt the assignment's subplugin settings
into the field names mod_assign's settings form submits, on the assumption that
a row `{subtype: assignsubmission, plugin: file, name: maxfiles}` corresponds to
the field `assignsubmission_file_maxfiles`.

It does not. `assignsubmission_file::save_settings()` reads
`$data->assignsubmission_file_maxfiles` and stores it under the name
`maxfilesubmissions`. The form name and the stored name are unrelated, and only
the subplugin knows the mapping.

The symptom was a PHP warning — `Undefined property:
stdClass::$assignsubmission_file_maxsizebytes` — and settings silently reverting
to this site's defaults.

Fixed by carrying the rows as stored and writing them into `assign_plugin_config`
directly, which is exactly what `restore_assign_activity_structure_step` does.
`nosubmissions` then has to be recomputed, because `add_instance()` worked it out
from this site's defaults before the real rows landed.

**Ordering trap:** recomputing it goes through `mod_assign`, which reads the
course cache, so it has to happen **after** `finish_creation()` — the new
activity is not in that cache until its section is set and the cache rebuilt.
Doing it before gives `Invalid course module ID`.

## P9.3 `quiz_add_instance()` does not take a quiz

It runs its argument through `quiz_process_options()` first, which expects what
the settings *form* submits. Two consequences:

- The password must be passed as `quizpassword`. The function does
  `$quiz->password = $quiz->quizpassword;` with no `isset()` guard, so omitting
  it is a PHP warning and a null password.
- **The eight review columns are ignored.** `quiz_process_options()` overwrites
  every one of them by calling `quiz_review_option_form_to_db()`, which rebuilds
  each from four form checkboxes named `{field}{during|immediately|open|closed}`.

Handing it the stored review bitmasks produces a quiz that reviews nothing, with
no error anywhere. `quiz_handler::review_checkboxes()` takes them apart again.

**Read `*_add_instance()` before writing any import half.** Several modules
expect form-shaped data, not stored-shaped data, and the two differ in ways that
fail silently rather than loudly.

## P9.4 Settings the export forgot

Three separate bugs, all the same shape: a field read on import that was never
written on export. Every one was caught by a round-trip test and would have been
invisible to a test of either side alone.

- `quiz`: `navmethod`, `overduehandling` and `preferredbehaviour` were read via
  `$payload->setting()` and never exported. Every copied quiz silently got the
  defaults.
- `assign`: `activity` (the extra instructions) and `attemptreopenmethod` were
  missing for the same reason. `attemptreopenmethod` is a `char` column, so it
  also could not go through the whole-number loop the other fields use.
- `quiz`: `grade` was carried with `setting_int()`, but the column is
  `number(10,5)`. A maximum grade of 12.5 arrived as 12.

**Write the round trip first.** It is the only test that catches this class of
bug, and it catches all of it.

## P9.5 Both test generators insert book chapters at page one

`mod_book`'s PHPUnit generator and its Behat generator both default `pagenum` to
1 and shift every existing chapter down:

```sql
UPDATE {book_chapters} SET pagenum = pagenum + 1 WHERE bookid = ? AND pagenum >= ?
```

So chapters created in the order A, B, C end up in the order C, B, A. Two tests
failed on this and both times the sync was correct and the test was wrong.

**Always pass an explicit `pagenum`** when the order matters. It works as an
extra column in the Behat table too, even though it is not in the generator's
`required` list.

## P9.6 A file area that cannot name its item ids

Every type before this kept its files under one known item id, so the source
could authorise a read by naming the area *and* the id. A book cannot: each
chapter's images are stored under that chapter's id.

The mechanism added is `['filearea' => 'chapter', 'anyitemid' => true]`, which
authorises by area name alone, plus `map_file_itemid()` to translate the source's
chapter id into the one created here.

**This is the only place the file rule is looser, so it is worth testing
precisely.** `book_files_test` pins all three halves: every chapter's files are
found, another area of the same book is still refused, and a handler that names
an item id still only allows that one. A file whose chapter did not arrive
returns `null` and is left behind rather than filed against whichever local
chapter happens to hold that number.

## P9.7 A scripted edit destroyed the language file

Adding four strings to `lang/en/block_coursesync.php` was done by splitting the
file into lines, sorting the ones starting with `$string[`, and reassembling.
Two strings in that file span multiple lines. Their continuation lines were not
`$string[` lines, so they were treated as header material and hoisted to the top
of the file, which stopped parsing.

There was no git repository to restore from. The file was recovered from the
rsynced copy in the CI tree, which had not yet been updated.

**Never sort or reorder a PHP file by lines.** Split it into statements — here,
on `^\$string\[` — and reorder those. And a plugin that is not in version control
has exactly one safety net: the copy in the CI tree, which is only as fresh as
the last rsync.

## P9.8 Tests that asserted the old type list

Four existing tests used `quiz` as their example of "an activity type nothing
handles". Adding a quiz handler broke all four. They now use `glossary`.

**A negative test needs a subject that will stay negative.** Naming a type the
project intends to support eventually guarantees the test breaks on the day it is
supported — at which point it looks like a regression rather than a stale
fixture.

## P9.9 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| Selenium reachability | The compose project's Selenium exposes 4444 but does not publish it. Behat on the host cannot reach it. A throwaway `--network host` container fixes both directions at once, because the browser also has to reach the site at `127.0.0.1:8001` |
| Behat and PHPUnit after a version bump | Both refuse to run against a site built for a different version. Re-run `public/admin/tool/behat/cli/init.php` and `public/admin/tool/phpunit/cli/init.php`. The plugin version went to 2026092007 this phase |
| `behat_dump` | When a step fails, the rendered page is written to `<behat_dataroot>/../behat_dump/<timestamp>/`. Reading it answered in one step what three rounds of guessing had not: it showed the sync results table with three rows marked Failed and the exact message |
| A copied quiz looks broken | It has no questions, on purpose. Check the note on the results page before assuming the sync failed |
| An empty wiki | Same. Settings only; pages stay on the source |
| Grading scales | An assignment or forum graded on a scale the destination does not have arrives **ungraded**, and the run says so. Worth setting up deliberately if you want to see that path |
| `@block_coursesync` Behat tag | Runs all 20 scenarios in about 26 seconds. There is no reason to run less than the whole set |

---

# Phase 10 — six more activity types

Choice, Glossary, Feedback, Database, Workshop and Lesson, then another code
review and security audit. The plugin now syncs sixteen types and has 243 unit
tests and 22 Behat scenarios.

Four of these six are made of records that refer to each other by id, which is
what most of this phase was actually about.

## P10.1 A real XSS hole in my own new code

`mod_feedback`'s `feedback_item.presentation` was carried with `PARAM_RAW`,
which is not cleaning at all. For a **label** item that column holds a block of
HTML, and mod_feedback renders it like this:

```php
// mod/feedback/item/label/lib.php:196
$formatoptions = array('overflowdiv' => true, 'noclean' => true);
$output = format_text($output, FORMAT_HTML, $formatoptions);
```

`'noclean' => true`. Nothing downstream cleans it, so a source site could have
put script in a feedback label and had it run on the destination.

The fix is not simply "clean it", because the same column holds something else
entirely for other question types. A multiple choice packs its options into it
separated by `|` after a marker like `r>>>>>`, and:

```
clean_text('r>>>>>Yes|No', FORMAT_HTML)  =>  'r&gt;&gt;&gt;&gt;&gt;Yes|No'
```

which silently breaks the question. So: labels are cleaned as HTML, everything
else goes through `PARAM_NOTAGS`, which strips markup and leaves separators
alone. Both halves have tests, because both failures are silent.

**The lesson:** *what a column is called tells you nothing about what it holds.*
Before choosing a cleaner, find where the field is rendered and check for
`noclean`, `trusted`, or a raw `echo`. `grep -rn "'noclean' => true" mod/<name>/`
is a two-second check that would have found this immediately.

## P10.2 Two fields that cannot be cleaned at all

`mod_data` stores `csstemplate` and `jstemplate`, and serves them verbatim:

```php
// mod/data/js.php
header('Content-type: application/javascript; charset=utf-8');
echo $content;
```

loaded into every page of the activity by `$PAGE->requires->js()`. There is no
cleaning that makes a block of script safe, because it is script. Accepting it
from another site is handing that site code execution here.

Both are refused, and `syncdatacodetemplates` tells the teacher. A teacher who
wrote them can paste them across by hand, which is a decision a person makes
rather than one a sync makes for them.

**Be cautious of this when testing:** a synced database will look different from
the original if the original was styled. That is correct behaviour, not a bug.

## P10.3 The lesson password needed more than the quiz treatment

A quiz's password is simply not carried; the access rule only applies when the
password is non-empty, so the copy is unprotected and consistent.

A lesson is different: `usepassword` and `password` are separate columns, and a
lesson with `usepassword = 1` and an empty password **lets anybody straight in**.
Carrying the setting without the secret would have produced a lesson that looks
protected and is not — worse than one that is plainly open. So `usepassword` is
turned off with it and `synclessonnopassword` says so.

**The lesson:** when you decline to carry a secret, check what the *flag* that
depends on it does with a blank value.

## P10.4 Six modules, six different ideas of what add_instance() takes

Every one of these was found the same way — run it once, read the PHP warnings.

| Module | What it expects that is not what is stored |
| --- | --- |
| `choice` | Options as two parallel arrays, `option` and `limit`, sharing an index |
| `feedback` | `page_after_submit_editor['itemid']`, read **without** an isset check |
| `workshop` | Three editor arrays, all read without a check, plus `gradecategory` and `gradinggradecategory` in `workshop_grade_item_update()` |
| `glossary` | A display format it actually has — it **throws** rather than falling back |
| `lesson` | `timespent`, `completed` and `gradebetterthan`; `lesson_process_pre_save()` serialises them into `conditions` and unsets them |
| `data` | Nothing unusual, the one straightforward insert of the six |

The lesson one is the same shape as the quiz's review columns in P9.3: a column
that exists in the table is *built* by the save path from form fields that do
not. Export has to take it apart; import has to hand over the pieces.

## P10.5 References between records, and why they need two passes

Four of these six store records that point at each other by id:

| Handler | The reference |
| --- | --- |
| `feedback_handler` | A question shown only if another was answered a certain way |
| `data_handler` | `defaultsort` names a field |
| `workshop_handler` | A rubric level names its criterion |
| `lesson_handler` | `prevpageid`, `nextpageid`, and every answer's `jumpto` |

All of them now use one mechanism on `activity_handler` — `remember_id()`,
`local_id()`, `mapped_id()` — and `book_handler` was moved onto it too, replacing
its own chapter map.

**Two passes are not optional.** A feedback question can depend on one further
down the list; a lesson page can jump forward. Fixing references as you create
records only works if nothing ever points forward, which is not true of any of
these.

**Resolve an unknown reference to a safe value, never pass the number through.**
An id from the other site *will* match some unrelated local record. A lesson jump
is the sharpest case — a wrong one sends a student somewhere the teacher never
intended — so an unresolvable jump goes to the next page rather than to whatever
holds that number.

`lesson_answers.jumpto` has one more trap: only a **positive** value is a page
id. Zero and the negatives are mod_lesson's own constants (`LESSON_NEXTPAGE` is
-1, `LESSON_EOL` is -9, and so on) and mean the same on any site. Core's own
restore uses exactly this rule; it is worth copying rather than inventing.

## P10.6 mod_lesson's generator also inserts at the front

Same trap as `mod_book` in P9.5, in a second module:

```sql
-- the lesson generator, creating a page
UPDATE {lesson_pages} SET prevpageid = ... -- new page becomes the first
```

Pages created A then B come out as B then A. A test that assumed creation order
failed, and — as with the book — the sync was right and the test was wrong.

The fix was better than pinning an order: the test now compares the **shape** of
the two chains, written in page titles rather than ids.

```php
$this->assertSame($this->chain_by_title($source), $this->chain_by_title($copy));
```

**The lesson:** ids are exactly what a sync is supposed to change, so never
compare them across sites. Compare structure, expressed in something stable —
titles, names, or the constants. The same trick made the live verification
meaningful: the source/destination dump writes the feedback dependency as the
name of the question depended on, the sort order as the field's name, and each
lesson jump as `page:Welcome` or `constant:-9`.

## P10.7 My "unsupported type" tests went stale again

Four tests named `quiz` as an example of a type with no handler in phase 9, and
four named `glossary` in phase 10. Both times, adding the handler broke them, and
both times it looked like a regression rather than a stale fixture.

Fixed properly this time with `handler_registry::first_unsupported_modname()`,
which asks the question instead of answering it in advance, and fails loudly if
this plugin ever handles everything installed.

**The lesson from P9.8, restated because I did not act on it hard enough:** a
negative test must not name its subject. Derive it.

## P10.8 A scripted edit split a function from its docblock

Inserting a helper method before `detected()` in `syncer_conflict_test.php` put
it between that function and its docblock, leaving two stacked docblocks and one
undocumented function. The anchor matched, so the assertion passed and the edit
looked fine.

`codechecker` caught it: *"Missing docblock for function detected in testcase"*.

**The lesson:** asserting that a scripted edit found its anchor (P6's lesson) is
necessary but not sufficient — it says the edit landed *somewhere*, not that it
landed *correctly*. When inserting before a function, anchor on the start of its
docblock, not on the function signature.

## P10.9 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| Live sites reset | The compose rebuild emptied the connection table and the source course. Setting the source up again needs `enablewebservices`, `webserviceprotocols=rest`, the service enabled, the sync account authorised in `external_services_users`, **and** a token |
| `curlsecurityblockedhosts` / `curlsecurityallowedport` | Both reset with the site. B calling A on `192.168.56.10:8443` needs the blocklist cleared and 8443 in the allowed ports, **on the calling site**. Already noted in phase 7, and it bit again |
| A text column in a `WHERE` | `set_field('choice_options', ..., ['text' => 'Monday'])` throws *"Comparisons of text column conditions are not allowed"*. Look the row up by id first. My test bug, not the plugin's |
| Creating test data with `*_add_instance()` | It runs the same form-shaped transformations described in P10.4, so the fixture may not hold what you passed. The phase 9 quiz review columns came out as defaults for exactly this reason. Verify the **source** before concluding the sync is wrong |
| Selenium | Same as P9.9: the compose Selenium does not publish 4444. A throwaway `--network host` container fixes both directions |
| `@block_coursesync` Behat tag | 22 scenarios, about 37 seconds |

---

# Phase 11 — H5P

One type, and the easiest of the whole project: `mod_h5pactivity` is a single
settings row plus one file. No child records, no ids to translate, no
form-shaped save path. The plugin now syncs seventeen types, with 246 unit tests
and 22 Behat scenarios.

## P11.1 The only interesting decision: refuse an activity with no package

An H5P activity *is* its package. A copy without one exists, appears in the
course, opens to an error, and — because it carries the synced ID number — is
treated as already done by every later run. That is worse than not creating it.

`h5pactivity_handler` is therefore the first handler to override
`check_payload()`:

```php
return $payload->has_files() ? null : 'errornopackage';
```

The activity is refused before anything is created, reported as a failure rather
than a conflict, and — because the run then has a failure in it — `lastsync` does
not move, so it is tried again next time. That chain of consequences is the whole
reason the check is worth having.

**The general lesson:** ask what happens on the *next* run when a copy is
half-made. If the answer is "nothing, ever", refuse the copy instead.

## P11.2 Copying the file is not the same as proving it works

The source/destination dump matched byte for byte, including the package's
contenthash. That proves the transfer, and it proves nothing about whether the
activity is usable.

H5P content has to be *deployed*: `core_h5p` unpacks the package, installs the
libraries it contains, and registers the content. That happens on first view, in
`core_h5p\player`, not at upload. So the check that actually matters is running
what `mod_h5pactivity/view.php` runs:

```php
$player = new \core_h5p\player($fileurl->out(false), $config, true, 'mod_h5pactivity', true);
$messages = $player->get_messages();   // ->error and ->exception
echo $player->get_title();
```

On the destination this returned `Fill in the Blanks` with no errors, and
`h5p_libraries` went from empty to 12 rows — the libraries came out of the
copied package and installed themselves. That is the evidence the sync works.

**Be cautious of this when testing:** for any activity whose content is a
packaged file, a passing contenthash comparison is a transfer test, not a
functional one. Find the module's own "open it" path and run that too. The same
applies to SCORM and IMS if they are ever added.

## P11.3 A 716 KB package is a genuine multi-chunk transfer

`file_sync::CHUNK` is 524288 bytes, so the fixture
(`h5p/tests/fixtures/filltheblanks.h5p`, 716126 bytes) crosses in two chunks and
exercises reassembly and the SHA1 check for real. Earlier live tests used files
of a few dozen bytes and never touched that path.

**Worth keeping:** when testing file transfer, use something over 512 KB. Small
fixtures silently skip the only interesting code.

## P11.4 What add_instance() wanted, for once, was almost nothing

After phases 9 and 10, the habit is to expect a form-shaped surprise.
`h5pactivity_add_instance()` has exactly one: `h5pactivity_set_mainfile()` reads
`$data->packagefile` as a draft area id, and does nothing at all when it is
falsy. Setting it to 0 and writing the package into the real area afterwards is
the same pattern `resource_handler` and `folder_handler` already use.

`displayoptions` is stored as an integer bitmask and inserted **as it is** —
unlike the quiz's review columns, which are rebuilt from form checkboxes. Two
modules, two opposite conventions for the same kind of field. There is no rule
here; read the function.

## P11.5 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| H5P fixtures | `public/h5p/tests/fixtures/*.h5p` are real packages and are what the generator uses by default. `filltheblanks.h5p` is a good size for exercising chunked transfer |
| The H5P generator needs a user | `mod_h5pactivity` generator throws `H5P activity generator requires a current user` if `$USER` is not set. `setAdminUser()` first |
| Library installation | Deploying a package installs its libraries site-wide. On a shared destination this is a real side effect of syncing, though the same one any upload would have |
| A copied H5P that will not open | Check `h5p_libraries` on the destination and run the `player` check in P11.2. The package arriving intact does not mean it deployed |

---

# Phase 12 — choosing what to sync

The sync page no longer offers all-or-nothing. It lists what is in the other
course but **not** in this one, each row a ticked checkbox, and copies only what
is left ticked. 260 unit tests, 23 Behat scenarios.

## P12.1 The same bug twice, and the second one was permanent

Leaving something out has to hold `lastsync`. Otherwise the marker moves past the
activity the teacher declined and it is never offered again — "not this one"
would silently become "not ever".

That rule is easy to state and easy to get wrong, because plenty of things are
*not chosen* without being *a choice*. Both of these turned up in live testing,
neither in unit tests:

**First:** an activity of a type this plugin cannot handle was reported as
*"You chose not to copy this one. It will be offered again next time."* It was
never on the list. The deselection check simply ran before the
`handler_registry::supports()` check.

**Second, and much worse:** anything already in the course was counted as
deselected too. That one is permanent. Deselect once, the marker holds; every
later run re-detects the same already-present activities, finds them "not
chosen", and holds the marker again — **forever**, however diligently the teacher
ticks everything on offer. The live run showed `held=true` when the teacher had
chosen every single thing they were given.

The fix is to decide *why* something was not chosen:

| Reason | Key | Holds the marker? |
| --- | --- | --- |
| No handler for the type | `syncskippedtype` | no |
| Already in this course | `syncskippedpresent` | no |
| The teacher unticked it | `syncskippeddeselected` | **yes** |

**The lesson:** when a flag means "the user decided something", check that the
user could actually have decided it. Anything they were never shown must not
feed that flag — and if the unshowable thing recurs on every run, the effect is
not a one-off glitch but a permanent stall.

## P12.2 Filtering a list can throw away a warning

The request was "only list what is not in the destination". Taken literally that
also hides the case phase 6 existed to catch: something in this course carrying a
synced activity's identity that Course Sync did **not** put there.

Before, that surfaced as a `conflictlocalactivity` after a run. Filter it into
"already here" and the warning disappears — the teacher is told nothing, and two
activities quietly share an ID number.

So `sync_candidates` has four groups, not three, and `list_candidates()` asks
`history::was_pulled_here()` — the same question `handle_one()` asks — to tell
ordinary housekeeping from something worth a look.

**The lesson:** before filtering something out of a view, ask what the old view
was *for*. A filter that removes noise can remove a signal that happened to be
travelling with it.

## P12.3 Conflicts became mostly unreachable, on purpose

Worth writing down because it changes what the code means rather than what it
does. Conflicts used to be how a teacher discovered an activity was already
here. Now the list filters those out beforehand, so in normal use a conflict
never happens: the situation is prevented rather than reported.

The path stays as a safety net — a race between listing and submitting, and any
`run()` called without a selection — and `syncer_conflict_test` still covers it.
But the Behat scenario that exercised conflict display had to change, because the
UI no longer reaches it. It now asserts the better behaviour: a second pass says
*"Everything in the other course is already here"* and offers no form at all.

**Be cautious of this when testing:** if you are looking for the conflict
display, you will not find it by syncing twice any more.

## P12.4 A Behat step already existed for unchecking

I wrote `When I uncheck the Course Sync activity "X"` before checking. Moodle's
`behat_form_checkbox::set_value()` treats anything `empty()` as unchecked, so:

```gherkin
When I set the field "Unwanted bits" to ""
```

does it with no custom step definition, as long as the checkbox has a `<label
for="...">` — which it needs for accessibility anyway. The label can be in a
different table cell; `for` is what links them.

## P12.5 A stale `php -S` server fails as HTTP 403, not as a connection error

*Update, 2026-09-22: restarting only hid it. The real cause was a Behat step
trusting `$CFG` across Moodle's per-scenario database reset - see P13.6.*

Seven Behat scenarios failed with `block_coursesync_ping got HTTP 403` after a
run that had passed 23/23 minutes earlier, with no relevant code change between.

The web server was still running and still served `/` with a 200. What it had was
a stale cached config, so `webservice/rest/server.php` reported *"the web
services or the REST protocol are not enabled"* and answered 403.

Restarting the server and re-running `admin/tool/behat/cli/init.php` fixed it,
unchanged code passing 23/23 again — and then it happened a second time, on the
very next round, which pinned the trigger:

> **After every `rsync` of the plugin into the CI tree, re-run
> `public/admin/tool/behat/cli/init.php` and restart `php -S` before running
> Behat.**

Between rounds the site is left in whatever state the last Behat run's teardown
put it in, and a long-lived server keeps serving from a config cache that no
longer matches. The first request still returns 200 for `/`, so the server looks
healthy; only the web service call fails.

**Be cautious of this when testing:** a 403 from the self-sync is an environment
symptom, not a plugin bug. The `php -S` log names the real cause in one line —
*"the web services or the REST protocol are not enabled"* — so `tail` it before
chasing anything in the plugin. Both times, the identical code passed once the
server was restarted.

## P12.6 Lang strings need a cache purge without a version bump

A new string added after the version had already been bumped rendered on the
live site as `[[syncskippedpresent]]`, with a debugging message asking whether it
was missing from the lang file. It was not; the cache was stale.

`php admin/cli/purge_caches.php` fixed it. A version bump does this as part of
the upgrade, which is why this only bites when editing strings *after* bumping.

## P12.7 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| Live testing found both P12.1 bugs | Unit tests passed throughout. What exposed them was printing `lastsync before/after` on a real run and reading the reason text on each row. Assert on the *reason*, not just the count |
| The preview page still lists everything | `preview.php` answers "what changed over there", the sync page answers "what can I bring over". Two lists, two questions — do not expect them to match |
| Deselecting holds the marker | So the next run re-detects everything since the *old* marker, including what was just copied. The list stays clean because those are filtered out, but the run's item list will mention them as already here |
| `php -S` and Behat | See P12.5. Restart it between rounds of work rather than trusting a long-lived one |


---

# Phase 13 — question banks, quiz questions and repeatable sync (2026-09-22)

*Reconstructed on 2026-09-23 from project notes, not written at the time: this
log was not kept up during that session. Details are as recorded then.*

Question bank activities (`qbank`) and a quiz's questions - fixed and random
slots - are synced through a shared `question_bank_sync_trait`, carrying each
question as a `qformat_xml` fragment. Later that day: Cloze, repeatable sync,
and the grouped sync page. 268 unit tests, 25 Behat scenarios.

## P13.1 A real teacher's quizzes arrived empty because every question was Cloze

The quiz synced "successfully" with no questions. The summary banner the user
pasted twice said nothing useful; the per-row detail named the unsupported
type. Adding `multianswer` needed no special code - `qformat_xml` already
round-trips the sub-questions through the parent's text.

**Lesson:** when a user reports a sync problem, get the exact text of the
failing row, not the summary. And ask *which site* - the user also runs the
plugin on a real install outside Docker and CI.

## P13.2 A deleted copy could not be synced back until cron ran

Moodle's "Delete" is asynchronous: the course module sits with
`deletioninprogress = 1` until an adhoc task runs. `find_existing()` saw it
and called the re-offered activity a conflict. It now ignores such rows.

## P13.3 Six real syncs showed as "collisions" on site A

The Docker rebuild on 2026-09-20 kept course data but lost one
`block_coursesync_run` row, so `was_pulled_here()` could not vouch for six
genuine copies. Backfilled one history row in the same JSON shape.

Then a later test ran `delete_records('block_coursesync_run', [])` on the same
shared site and silently destroyed the backfill, bringing the bug back.

**Be cautious of this:** never wipe a shared test site's history table
wholesale; delete only the rows your own test created.

## P13.4 Unsupported types left off the choose page

The page now groups "Ready to copy" (ticked) above "Already on this course"
(disabled). Types with no handler are not shown at all.

## P13.5 First Behat run on the CI install, and a server that deadlocked

Until 2026-09-22 Behat had never been run on the CI install at
`/home/vagrant/cs-pro/ci/moodle` - only PHPUnit's tables existed. Setup, once:
`php public/admin/tool/behat/cli/init.php`. Then, every session:

- `PHP_CLI_SERVER_WORKERS=2 php -S 127.0.0.1:8001` from `public/`. **A
  single-worker server deadlocks**: these scenarios point the site at itself
  as the sync source, so a request such as "Save and test" calls back into
  the same server while it is still busy serving the first. Two workers is
  enough.
- Selenium with `--network=host`, so it can reach `127.0.0.1:8001`. The
  Docker compose project's `selenium` container is on another network and
  cannot be reused.
- `MOODLE_START_BEHAT_SERVERS=NO`: moodle-plugin-ci's own server start
  clashes with an orphaned `php -S localhost:8000` from an earlier session.
- Tear both down afterwards.

## P13.6 The real cause of the intermittent 403 (corrects P12.5)

P12.5 blamed a long-lived `php -S` with stale config, because restarting it
made the 403 go away. It came back roughly every other run. Instrumenting both
the Behat step and `webservice/rest/server.php` found the actual cause:

The step `this site is set up as a Course Sync source` only wrote
`webserviceprotocols` if `$CFG->webserviceprotocols` did not already contain
`rest`. `$CFG` lives in the single Behat CLI process that runs every scenario
in a feature. Moodle resets the **database** between scenarios, but not that
process's `$CFG`. So scenario N set it; the reset wiped it from the database;
scenario N+1 saw `rest` still in `$CFG`, skipped the write, and the web service
refused - `$CFG` said `rest` while the database row did not exist.

**Fix:** read the current value from `$DB`, not `$CFG`, before deciding.
Eleven back-to-back full runs passed, against about half failing before.

**Lesson:** never gate a write on `$CFG->x` inside a Behat step. `$CFG`
outlives the per-scenario reset. Read the database, or call `set_config()`
unconditionally.

## P13.7 A Behat assertion that the grouped sync page made wrong

`sync_now.feature` ended with `I should not see "Wanted notes"`. Once the sync
page listed already-synced activities (disabled, "Already synced"), the copied
activity legitimately still appears. Now it checks the row exists and its
checkbox is disabled. Any scenario asserting an already-synced activity is
*absent* from that page is testing the old behaviour.

## P13.8 The Docker sites' bind mounts went stale again

After heavy file churn elsewhere under `/home/vagrant/cs-pro` (an `npm ci` of
1164 packages, and `rsync`/`chown` on a sibling path), sites A and B stopped
seeing edits to the plugin, though `docker inspect` still showed the right
source path. An inode mismatch and a probe file confirmed it.

**Fix**, from `env/`: `docker compose up -d --force-recreate --no-deps web-a
web-b` - only the two web containers, so no data or database is touched. Then
`admin/cli/upgrade.php` and `admin/cli/purge_caches.php`.

**Be cautious of this:** if a live page stops reflecting a host edit, write a
probe file to the host plugin path and `docker exec cat` it before suspecting
the code. `docker inspect` shows the mount as configured at creation, not
whether it is live.

## P13.9 The CI install's routine

Plugin source of truth is `moodle-block_coursesync`; the CI copy under
`ci/moodle/public/blocks/coursesync` must be refreshed with
`rsync -a --delete --exclude .git` after every edit, and
`public/admin/tool/phpunit/cli/init.php` re-run after any `version.php` bump
(PHPUnit refuses to run otherwise: "initialised for different version").

---

# Phase 14 — drag-and-drop question types (2026-09-23)

`ddwtos`, `ddimageortext`, `ddmarker` added to `SUPPORTED_QTYPES`. No other
code: each type's own `export_to_xml()` inlines its background and drag images
as base64. 269 unit tests.

## P14.1 Proving a one-line change

The new round-trip test was run once with the list reverted, to prove it fails
without the change (it did: the three questions were counted as unsupported).
Worth doing for every "just add it to the list" change - a test that passes
either way proves nothing.

## P14.2 The CI database had stopped overnight

`pg_connect ... Connection refused` on port 5433. Not a plugin fault:
`docker start coursesync-ci-db`, then wait for `pg_isready`. Stop it again
after testing.

## P14.3 Why no code was needed, and what the test checks

`ddimageortext` and `ddmarker` keep images in their own file areas
(`bgimage`, `dragimage`), not in the question text. Their `export_to_xml()`
writes those files as base64 inside the question's XML, `import_from_xml()`
turns them back into draft areas, and `save_question_options()` files them
under the new question - so the shared question code needed nothing.

The round-trip test (`test_drag_and_drop_types_round_trip`) checks drag
items and drop zones row for row - positions and marker coordinates
included - the background images byte for byte (content hash), and a drag
item that is an image. The core fixture has only word drag items, so the test
attaches an image to one drag itself.

## P14.4 A stale comment found on the way

`qbank_handler.php` said "Six supported types" while the list held seven
(Cloze had been added without updating it). Now kept in step whenever the list
changes; the docs say the number too. Released as v1.7.0-beta.

---

# Phase 15 — updating changed activities (2026-09-23)

A copy whose source changed after the run that pulled it is offered, unticked,
as "Changed since it was copied". The user chose the rule: replace the copy if
nobody has data in it, otherwise keep it and add the fresh copy beside it as
"(New edition)". `copy_update` decides using each activity's own privacy
provider plus completion states. 277 unit tests, 27 Behat scenarios.

## P15.1 Deleting the old copy has to be the last step

The first draft deleted the old copy and then set the identity on the new one.
If that later step threw, the error path removed the new copy too - leaving
neither. Reordered: everything on the new copy first, `course_delete_module()`
of the old one last.

## P15.2 `moveto_module()` wants modinfo, not a database row

`Undefined property: stdClass::$modname` from `course/lib.php`. It reads
`modname`, `section` and `visibleold`, so pass
`get_fast_modinfo($courseid)->get_cm($id)` after `rebuild_course_cache()`.

## P15.3 A flaky Behat test that was really a clock tick

The update scenario passed once, then failed every time. Behat copied the page
and edited it within the same second, and "changed" is measured to the second
(strict `>`), so the edit did not count. A new step,
`the Course Sync runs in course "X" happened a minute ago`, makes it
deterministic. Real users never edit within the second of a sync.

## P15.4 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| `pkill -f "php -S ..."` | Matches the shell running the command too (exit 144). Use `pgrep -f "^php -S ..." \| xargs -r kill` |
| Text columns in WHERE clauses | `get_field(..., ['text' => 'Yes'])` fails on Postgres: "Comparisons of text column conditions are not allowed" |
| Expected debugging() calls | A test that provokes an HTTP 500 must call `assertDebuggingCalled()` |

## P15.5 The decision was the user's

Updating an existing copy was on the "deliberately not built" list. When asked
for it, the user was given three options: replace the copy only if nobody has
data in it; always replace, with a warning; or update in place (weeks of
per-type work). Their answer combined the first with a new idea: **replace if
there is no student work; otherwise keep the old copy and add the fresh one
beside it as "(New edition)"**.

## P15.6 How it decides and what it keeps

- **Changed** means the source's `timemodified` is later than the start of
  the run that pulled the copy (`history::pulled_at()`, from the same history
  rows `was_pulled_here()` reads).
- **Offered unticked**, because it changes something already in the course.
  Unticking holds the last-synced marker like any other deselection, so it is
  offered again. A run with no choice (`$only === null`) never updates - it
  still flags `conflictchangedupstream`.
- **Somebody's data** is read from the activity's own privacy provider
  (`core_userlist_provider::get_users_in_context()`), so it needs nothing per
  type; completion states are checked separately because they belong to the
  course module; a question bank also counts as used when it holds questions
  added locally or used by a quiz. **Judgment call, stated to the user:**
  completion progress counts as student work, so a page someone has
  completed gets a new edition, not a replacement. A teacher's own data
  (a quiz preview, an announcement) counts too.
- **A replacement keeps the course's own set-up:** section and position,
  visibility, access restrictions, completion settings, grade categories; and
  other activities' restrictions and course completion criteria are repointed
  to the new copy (`update_dependency_id_across_course()`). The old copy goes
  to the recycle bin where that is enabled.
- **A new edition** leaves the old copy untouched except for clearing its ID
  number (course module and grade item), so the new one takes the identity.
- The fresh copy is always created first with an **empty** ID number, so any
  failure leaves the old copy exactly as it was.

## P15.7 Limits recorded at the time

- Edits a teacher made to the copy itself are lost when it is replaced.
- Editing a quiz's questions on the source does not change the quiz's own
  `timemodified`, and a replaced quiz reuses the questions already copied.
- Replacing deletes an activity with only `block/coursesync:sync`; bounded to
  copies this plugin made, with nobody's data, that a teacher ticked.
  Recorded in `SECURITY.md`.

Tests: `syncer_update_test.php` (8), including a failed fetch leaving the copy
alone, plus a Behat scenario. Released as v1.8.0-beta.

---

# Phase 16 — select missing words, ordering, random matching, description

Four more `SUPPORTED_QTYPES`. 278 unit tests.

## P16.1 My test compared against the form, not what Moodle saved

`gapselect` renumbered `[[3]]` to `[[2]]` in the copy. So did the source:
saving compacts around an empty choice. Compare copies with the saved record,
never with generator input.

## P16.2 A random-draw assertion that passed by luck

Random short-answer matching draws 2 of 3 questions. When it drew Frog and Toad
there was only one answer, "Amphibian", and my assertion wanted two. It passed
the first time by chance and was caught a round later. Assert what holds for
every draw, and re-run anything random 10-15 times before trusting it.

## P16.3 `randomsamatch` has no test generator

Created as a short-answer question and turned into one directly in the database
(`qtype` plus a `qtype_randomsamatch_options` row).

## P16.4 The tests' "unsupported" example had to move

`description` was the tests' example of an unsupported question type (unit
tests and `qbank_sync.feature`). Once supported, the example became
`calculated` - which lasted one phase (see P17.4).

## P16.5 A limit of random short-answer matching

It stores only settings (`choose`, `subcats`) and draws short-answer questions
from its own category at attempt time. Every question in a synced category
travels, so that works - but with "include subcategories" on, a quiz sync only
brings subcategories the quiz references elsewhere, so the copy may have fewer
to draw from. Syncing the whole question bank does not have this gap. In the
teacher guide. Released as v1.9.0-beta.

---

# Phase 17 — calculated question types

All 17 core question types are now supported. 279 unit tests.

## P17.1 Datasets are only loaded for export when you ask for an export

`get_question_options()` for the calculated types only reads dataset
definitions and values when `$question->export_process` is set.
`question_bank::load_question_data()` never sets it, so the XML had formulas
and nothing to calculate them from. Fix: `with_export_data()` sets it on a
**clone** (the data is cached; mutating it would change it for every reader).

## P17.2 I added an import flag that was not needed - and proved it

I also set `import_process` on the destination. A test with it removed still
passed: `qformat_xml` already sets it in `defaultquestion()`. Removed. Checking
each half of a two-part fix separately is what found this.

## P17.3 Core's calculated fixtures cannot even be attempted

The generator's `calculated` and `calculatedmulti` questions have dataset
definitions but no values ("Cannot get the specified dataset"). The test adds
values before copying.

## P17.4 No core type left to be "unsupported"

Tests that used an unsupported question type now relabel a question as
`qtype = 'notinstalled'` (a Behat step does the same). A quiz refuses to add an
unknown type to a slot, so relabel after adding.

## P17.5 Shared datasets stay shared, and the test answers each copy

A dataset shared across a category (two questions using one set of `{a}` and
`{b}` values) is recreated once in the new category by the first question and
found by name by the rest (`qtype_calculated::import_datasets()`); the test
checks both copies point at the same definitions.

Each copy is also attempted: loaded with `question_bank::load_question()`,
started, answered with `get_correct_response()` and graded - it must score 1.0.
That is the proof the values arrived; a structural comparison alone would not
be. The dataset values are drawn at random, so the test was run ten times.
Released as v1.10.0-beta.

---

# Phase 18 — files embedded in text

Every activity's `intro` area is now transferred automatically
(`activity_handler::file_areas()`), plus page content, feedback label items,
and workshop criteria (under their `workshopform_*` component). The warning now
names only files that really did not arrive. 286 unit tests.

## P18.1 Book and Lesson would have dropped description images

Both override `map_file_itemid()` and return null for areas they do not know.
`local_file_itemid()` now settles `intro` as item 0 before asking the handler.

## P18.2 The receiving site must check areas too

Only the source checked declared areas. Now `file_sync` refuses to store a file
in a component/area its own handler does not declare, whatever the source
lists.

## P18.3 Old history rows would show a literal `{$a}`

Changing `syncfilewarning` to take a parameter would break every stored run. A
new key `syncfilesmissing` takes the list; the old string stays for old rows.

## P18.4 Negative checks

Each of three safeguards was removed in the CI copy and its test failed: the
intro area, the base-class intro mapping, the destination area check.

## P18.5 A new optional `component`, compatible both ways

A workshop criterion's images are filed under its grading strategy's
component (`workshopform_*`), not `mod_workshop`, and file transfer assumed
`mod_<type>` everywhere. File areas can now name a component, listed files
carry it, and `get_activity_file` takes an optional `component` parameter.
A newer destination only sends it for a file that has one, which an older
source never lists - so a newer destination still works with an older source.
Both sites need this version for the new files to arrive at all.

## P18.6 Testing the whole path on one site

`tests/local/source_on_this_site.php` began here (inside
`embedded_files_test`): a mock HTTP client that answers each file request by
running the real `get_activity_file` on the same test site. Export, listing,
refusal rules, transfer and filing all run together. Three existing tests had
used `intro` as their example of an undeclared area; they now use areas that
really are undeclared (another module's component, a student-work subplugin).

## P18.7 A gap found on the way

A quiz's overall feedback was not copied at all, images or not. Recorded as a
known limitation, then done as Phase 19. Released as v1.11.0-beta.

---

# Phase 19 — quiz overall feedback

`quiz_feedback` bands travel as children and are inserted directly, keeping
exact `mingrade`/`maxgrade`, instead of going through the form's percentage
boundaries. 288 unit tests.

## P19.1 Why the bands are inserted directly

`quiz_add_instance()` only creates feedback when given the edit form's shape:
a list of boundaries, which `quiz_process_options()` re-derives from
percentages and re-validates. Given none, it creates none. So the handler
exports each `quiz_feedback` row - text, format, `mingrade`, `maxgrade`, id -
and inserts them exactly as stored right after the quiz is created. The top
band's upper limit is one more than the quiz's grade, as Moodle stores it,
and the grade travels with the quiz, so that stays true.

They are created before the questions, which can fail partway without undoing
the quiz; feedback does not depend on them.

## P19.2 Images follow their band

A band's images are in `mod_quiz` / `feedback` under the band's own id. The
area is declared with any item id, and `map_file_itemid()` maps each file to
the band created here for it.

## P19.3 What the tests check

`test_overall_feedback_is_copied_band_for_band` builds three bands the way the
form does (70% and 40% of a 10-mark quiz) and checks every band's text and
range match exactly, that a score of 5/10 gets the same message on the copy,
and that a quiz with no feedback gets none.
`test_a_quiz_feedback_bands_image_follows_the_band` checks an image lands under
the new band. Both were confirmed to fail without the change. Released as
v1.12.0-beta.

---

# Phase 20 — SCORM and IMS content packages

Only the zip travels. `post_files()` unpacks and parses it with Moodle's own
calls, then checks it would open (P11.2): a SCORM that parsed with a launch SCO
whose file exists, an IMS package whose first page exists. 295 unit tests,
28 Behat scenarios.

## P20.1 `has_files()` stopped meaning "the package came"

Once description images travel, an H5P activity with an image but no package
passed the package check. All package checks now use
`has_file_in('package', 0)`.

## P20.2 An IMS table of contents can start with a heading

My first check read the first entry's `href`; the fixture opens on
`shared/launchpage.html` in a subfolder, and entries can be headings with no
page. Search depth first and resolve folders.

## P20.3 Behat link click "out of bounds of viewport"

The course page drawer pushed the link off-screen. `change window size to
"large"` and click `in the "region-main" "region"`.

## P20.4 Why these differ from H5P

H5P content is deployed when first opened (P11.2). SCORM and IMS are unpacked
and parsed **when the activity is created** - inside `scorm_add_instance()` /
`imscp_add_instance()`, from the package area. But this plugin writes files
after creation (the context must exist first). So `post_files()` re-runs what
creation would have: `scorm_parse($scorm, true)`, or `extract_to_storage()`
plus `imscp_parse_structure()`. Only the zip travels; the source's unpacked
`content` area and parsed tables never do.

## P20.5 What "it opens" means for each

- **SCORM:** the parse did not end in `version = 'ERROR'`, and the launch SCO
  (`scorm.launch`) exists - checked by the handler; the tests also check the
  launch SCO's file exists in the unpacked content, the path `player.php`
  resolves. SCORM 2004 and SCORM 1.2 fixtures both round-trip with the same
  SCO structure.
- **IMS:** a table of contents was parsed (`view.php` refuses to show a package
  without one) and its first page exists, searching depth first because an
  entry can be a heading, and allowing an absolute web address.
- Otherwise `errorpackagenotdeployed`, and `syncer::create_copy()` removes the
  half-made activity. A test swaps in a package with no manifest to prove it.

## P20.6 SCORM types and settings

- Only an uploaded (`local`) package can be copied. `external` and `aiccurl`
  are links to packages elsewhere, with nothing to send: refused with
  `errorscormnotuploaded`, telling the teacher to add it with the same link.
- `localsync` (kept in sync with a web address) does have its latest package
  here, so it is copied as `local`, with a note that it will no longer update.
- The popup window's `options` string travels as separate `popup_*` settings,
  so `scorm_option2text()` rebuilds it in this site's own format.
- Choice settings (grading method, table of contents, navigation...) are
  checked against this site's SCORM lists. The SCORM constants are defined in
  `mod/scorm/locallib.php`, which a test must load before using them.

## P20.7 IMS keeps only the current package

`mod_imscp` keeps each upload under its revision number in `backup`, and a
source with "keep old packages" has several. `map_file_itemid()` keeps only
the current revision's, as revision 1 here; older ones are never fetched (a
test checks the fake source was asked for one file only).

## P20.8 Tests

`package_handlers_test.php` (7) and `package_sync.feature`, which syncs both
types and opens each copy in a browser: the SCORM player launches
(`#scorm_object`), the IMS table of contents shows. Removing the unpack step
made all four copy-and-open checks fail. The shared test trait
`source_on_this_site` was extracted from `embedded_files_test` here.

**Security note** (in `SECURITY.md`): a package from the source is unpacked
with Moodle's own zip packer and served by the module's own rules - exactly as
an uploaded one; its content is as trusted as a teacher's upload. Released as
v1.13.0-beta.

---

# Phase 21 — LTI and BigBlueButton

User-confirmed design: an external tool is only linked to a tool already set up
on the destination (Moodle's own `lti_get_tool_by_url_match()`), otherwise
refused naming the tool; secrets never travel. BigBlueButton rooms are set up
afresh; role participant rules kept by shortname, per-user rules dropped.
302 unit tests, 29 Behat scenarios.

## P21.1 Core's LTI generator makes tools no admin could

`create_tool_types()` leaves tools pending with no `tooldomain`, so nothing
matched. Real tools saved through the admin screens are configured and have a
domain. Tests pass `state => 1` and `lti_toolurl`; the Behat tool table needs
the same columns. The handler was not loosened to fit the fixture.

## P21.2 An expected refusal must not take the error path

Refusing inside `create_from_remote_data()` logged a developer `debugging()`
message, which Behat fails on. It was also semantically wrong: a missing tool is
expected. New hook `check_destination(course, payload)` runs before anything is
created; `failure_notes()` lets the refusal name the tool.

## P21.3 Two design decisions were the user's, not mine

Both were asked before any code was written, because each changes what
happens to real students' data:

- **LTI - which tool the copy uses.** Chosen: only a tool this site's
  administrator already set up, matched by address; otherwise refuse and
  name the tool. Rejected: creating it hidden with no tool, and copying the
  source's tool address as-is (student names or emails could go to a
  service this site never approved).
- **BigBlueButton - the participant list.** Chosen: keep "everyone" and role
  rules, drop rules naming individual people. Rejected: ignoring the list
  and using this site's default.

What was *not* asked, because it is not a choice: secrets never travel,
recordings stay on the source, each copy gets its own meeting.

## P21.4 LTI: this site's tool decides what is shared about people

The activity's own "send name / send email" choices are carried, but
`lti_add_instance()` runs `lti_force_type_config_settings()`, which overrides
them with whatever this site's matched tool enforces. A test has the source
allow both and the destination's tool forbid both; the copy sends neither.

An activity set up with its own key and secret and no site tool (`typeid` 0)
is refused (`errorltiownsecret`): without the secret, which never travels, it
could not launch. The generator gives every LTI activity a sample key and
secret, which usefully tests that none appear anywhere in the export.

**Security note:** outside tests, `lti_add_instance()` may request the tool
address to see whether it is a cartridge. By then the address has matched an
approved tool's domain, so that request can only go somewhere this site's
administrator already trusts - the same as a teacher adding the activity.

## P21.5 BigBlueButton: a fresh room, and what could not come

- `bigbluebuttonbn_add_instance()` generates the meeting id and the moderator,
  viewer and guest credentials itself. None of the source's are exported - a
  test checks each value is absent from the export - and two courses must
  never share a live room.
- Recordings live on the source's BigBlueButton server against the source's
  meeting, so they cannot come.
- A participant rule stores a *role id*, which is local to each site. The
  export turns it into the role's shortname and the destination turns it
  back; a rule naming a person, or a role this site lacks, is dropped and
  counted in the results.
- The dial-in number (`voicebridge`) belongs to one room on one server, so the
  copy gets none, with a note if the source had one.
- The preloaded presentation travels as a file (`presentation` area) and the
  room is pointed at it in `post_files()`.
- BigBlueButton is off in a new Moodle until an administrator enables it,
  which includes accepting its data-processing terms. On such a site the room
  is refused (`errorbbbnotenabled`) and comes across once it is enabled.
- Not tested: opening a copied room, which needs a BigBlueButton server.

## P21.6 Failures that name something

A failed item could only carry a fixed message. `sync_result::add_failed()`
now takes notes, and handlers supply them through `failure_notes()` - which is
how "the tool it needs: Quiz engine (https://...)" reaches the results page.

## P21.7 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| BigBlueButton in tests | Disabled by default: `\core\plugininfo\mod::enable_plugin('bigbluebuttonbn', 1)`, or Behat `I enable "bigbluebuttonbn" "mod" plugin` |
| A missing tool on one test site | Use a *course* tool in the source course; the destination course cannot see it |
| Refused LTI stays "failed" | By design - it holds the marker and is retried once the admin adds the tool |

Released as v1.14.0-beta, with `lti_bbb_handlers_test.php` (7) and
`lti_bbb_sync.feature`, which checks the results page: a tool with a match is
created, one without is refused naming the tool, and the room notes appear.

---

# Phase 22 — subsections, and where activities land

`mod_subsection` supported: every activity module in standard Moodle now has a
handler (23). Activities inside a subsection land inside its copy. 307 unit
tests (one deliberately skipped), 30 Behat scenarios.

## P22.1 A placement bug that already existed

A subsection's delegated section is numbered after the ordinary ones, and the
source reported an activity inside one by that number. The destination clamped
to its own highest section number - which, in a course with subsections, is a
delegated section. So an activity could land inside an unrelated subsection.
Now the source reports the subsection's ordinary section plus
`subsectioncmid`, and `resolve_section()` only ever returns ordinary sections.

## P22.2 Replacing a subsection would have deleted everything inside it

`subsection_delete_instance()` deletes its section with
`forcedeleteifnotempty = true`. The update feature (Phase 15) replaces a copy
when nobody has data in it - and a subsection itself never holds anyone's data.
So a renamed subsection would have been "replaced", taking every activity
inside with it. Subsections are updated in place instead
(`updates_in_place()` / `update_in_place()`), through Moodle's own rename.

**Lesson:** a generic rule ("replace if nobody has data in it") must be checked
against every type that *contains* other things, not just the activity itself.

## P22.3 A rule I added on a wrong premise, found by instrumenting

I assumed renaming a subsection's section left the subsection's `timemodified`
alone, so change detection would miss it, and added a rule to report the
section's time instead. The negative check showed the rule made no difference.
Instrumenting the test showed why: `preprocess_section_name()` renames the
module too, moving its `timemodified`. The rule was removed (as in P17.2).

**Lesson:** when a negative check still passes, the test is not testing what
you think - find out why before trusting either the code or the test.

## P22.4 Every test's "unsupported type" is gone

`first_unsupported_modname()` now returns null on a standard site. Tests that
only need a *name* use `?? 'thirdpartymodule'`. The source-side refusal test
needs an installed module without a handler, so it now skips with a reason
rather than passing vacuously. `handlers_test` instead asserts that every
module in `core_plugin_manager::standard_plugins_list('mod')` has a handler, so a
new Moodle module will fail loudly.

## P22.5 Two stale caches made broken code look fine

Both showed up while checking that the new Behat scenario fails without
subsection placement:

- **OPcache.** `php -S` runs with `opcache.revalidate_freq=2`. Editing a file
  and running Behat within two seconds served the old code: the negative
  check "passed". Wait a few seconds after editing, or restart the server.
- **Behat's gherkin cache**, `/tmp/behat_gherkin_cache`. It treats a cached
  feature as fresh unless the file is newer. `rsync -a` preserves timestamps,
  so restoring a file gave it an *older* mtime and Behat kept running my
  temporary debugging step. `rm -rf /tmp/behat_gherkin_cache` fixed it.

## P22.6 The "activity" selector, as core's own tests use

The first version checked `I should see "X" in the "Subsection" "section"`,
and it passed with placement switched off. That run was also hit by the stale
code cache (P22.5), so it is not proven that the selector itself was at fault.
It was changed anyway to what mod_subsection's own tests use -
`in the "Subsection" "activity"`, whose element holds the subsection's
contents and nothing else - and that version was then confirmed, with the
caches out of the way, to fail without placement and pass with it.

## P22.7 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| `get_fast_modinfo($id, 0, true)` | The third argument only resets the cache and returns null. Reset, then call again |
| A subsection's name | Is its section's name (`subsection_get_coursemodule_info()`). Renaming the `subsection` row directly changes nothing visible |
| Inline `python3 -c "..."` in bash | `$variables` inside get expanded by the shell, so a negative check can silently change nothing. Use a quoted heredoc and assert the pattern was found |
| `&&` chains | A failing `grep` check early in a chain silently skips everything after it - including writing the test file |

## P22.8 How it behaves, as built

- The source reports an activity inside a subsection by the ordinary section
  its subsection is in (`sectionnum`) plus the subsection's cmid
  (`subsectioncmid`, optional in the web service return - an older
  destination just ignores it and places the activity in that ordinary
  section, which is still better than before).
- Every handler places through `activity_handler::target_section()`: inside
  this course's copy of that subsection if there is one, otherwise the
  ordinary section, with the note `syncsubsectionmissing`. The question bank
  handler stays in section 0 on purpose - question banks are not shown on the
  course page.
- `syncer::run()` handles subsections before anything else, so ticking a
  subsection and its contents in one sync works whatever order they changed
  in. A test makes the page the older change to prove it.
- A changed subsection shows on the sync page as "Changed - its name will be
  updated here" and is renamed through `formatactions::cm()->rename()`; its
  section follows through mod_subsection's own hook.

## P22.9 Tests

`subsection_test.php` (5) runs whole `syncer::run()` calls between two
courses on one site - the shared trait was extended to answer
`get_modified_activities` and `get_activity` as well as file requests.
`subsection_sync.feature` checks on the course page that the page sits inside
the copied subsection; with placement switched off it fails, as confirmed once
the two stale caches (P22.5) were out of the way. Negative checks also showed
the subsection-first ordering and the ordinary-section-only rule are each
pinned by a test. Released as v1.15.0-beta.

---

# Phase 23 — copying again, and "There is nothing in the other course to copy"

2026-09-24, v1.16.0-beta (2026092400).

## P23.1 The bug: "Check now" said the other course was empty

`sync.php` asked the source only for activities modified since `lastsync`.
Once everything had been copied and nothing had changed, that list was
empty, and the page printed `syncnothingatall` - "There is nothing in the
other course to copy" - which is simply untrue. The teacher had to find
**Check everything again** (`since = 0`) to see anything. Behat never caught
it because `full_flow.feature`'s "run twice" scenario *followed that link*
before asserting, i.e. the test encoded the workaround.

Fix: `sync.php` always calls `list_candidates(..., true)` and
`run(..., true, ...)`. The `full` parameter and the **Check everything
again** link are gone (old bookmarks with `full=1` still work - the param is
just ignored). `lastsync` still moves after a clean run and still shows on
the block; it no longer filters the page. Cost: detection returns cmid +
timemodified for the whole course, cheap. `syncconfirmsince` now reads
"Last synced X." rather than "Only activities changed since X will be
considered", which is no longer true.

## P23.2 Already-here rows are selectable

User-confirmed design:

| Row | Ticked means |
| --- | --- |
| Already synced, nobody has data in the copy | Fresh copy **replaces** it in place (same path as an update: `handle_update(..., $recopy = true)`), detail `syncrecopiedreplaced` |
| Already synced, people have work/grades | Old copy left alone, identity cleared; fresh tracked copy after it named "Name (copy)", then "(copy 2)"...; outcome `created`, detail `syncrecopiedcopy` |
| Needs review (collision) | Local activity never touched, **not even its idnumber**; `syncer::copy_beside()` adds an *untracked* "(copy)" after it, detail `syncrecopiedbeside`; the collision stays flagged |
| Changed, people have data | Unchanged: still "(New edition)" - user chose to keep the two names distinct |

Nothing already-here is ever pre-ticked, and "Select all" only reaches rows
carrying `data-coursesync-bulk` (new + changed) - one click must never
duplicate or replace a whole course. "Select none" clears everything.
`sync_candidates::offered_cmids()` now includes present and collisions, so
the server-side "only what was offered" guard still holds.

`add_created()` gained an optional `$detailkey` - a re-copy beside people's
work is a creation, not an update, and the summary counts it that way.

## P23.3 "Has grades" was not fully covered before

`copy_update::has_people_data()` relied on the module's privacy provider +
completion. A grade entered or overridden **in the gradebook** lives in
`grade_grades` only; mod_assign's provider does not report it. Added a
`grade_grades` check (finalgrade/rawgrade not null, or overridden).
Verified necessary: with the new check disabled,
`test_a_gradebook_grade_counts_as_peoples_data` fails. This also tightens
the existing replace-vs-new-edition decision for changed activities.

## P23.4 Why the collision copy is untracked

Giving the new copy the identity would mean clearing the teacher's own
activity's idnumber (two course_modules rows with the same idnumber make
`find_existing()`'s `get_field` warn about multiple records). The user chose
"the local one is never replaced or changed", so the copy carries no
idnumber: later syncs won't update it, and the collision is still listed for
review. That trade-off is stated in the result text.

## P23.5 Traps hit

- **`pkill -f "php -S 127.0.0.1:8001"` kills the Bash tool's own shell**
  (exit 144): the pattern matches the shell's command line, which contains
  the same string. Use `ps -eo pid,args | grep "[p]hp -S ..."` and kill the
  pids, or run pkill in a call with nothing after it.
- **Behat named groups bind to parameters by name.** Shortening the regex
  groups (`username` -> `user`, to fit phpcs's 132-char line limit) means
  renaming the PHP parameters too.
- **`coursesync-ci-db` container was stopped** at session start - PHPUnit
  bootstrap fails with `pg_connect ... 5433 Connection refused`.
  `docker start coursesync-ci-db`.
- The CI tree's main site isn't installed (only `phpu_`/`bht_` prefixes), so
  `admin/cli/upgrade.php` says "Config table does not contain the version" -
  harmless; re-run the phpunit and behat `init.php` after a version bump.
- `grunt amd` must run from inside the plugin dir in the CI tree
  (`ci/moodle/public/blocks/coursesync`), then copy `amd/build/*` back to the
  source repo, or the next rsync --delete reverts it.

## P23.6 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| Any Behat asserting an already-synced checkbox "should be disabled" | Now enabled and unticked. Assert `matches value ""` |
| A Behat scenario that follows "Check everything again" | The link no longer exists |
| `offered_cmids()` in tests | Now includes present and collision cmids |
| New-edition vs "(copy)" names | Changed + data = "(New edition)"; unchanged re-copy + data = "(copy)" |
| `name_as_copy()` numbering | Looks at every cm name in the course except the copy itself, via `get_fast_modinfo()` |

## P23.7 Tests

313 unit tests (1 skipped): 6 new in `syncer_update_test` (replace, "(copy)",
numbering, collision copy-beside, unticked present doesn't hold lastsync,
gradebook grade), 4 existing assertions updated for `offered_cmids()`.
32 Behat scenarios: `sync_choose_page.feature` gained the replace and
"(copy)" scenarios plus a Select all check, and a new step
`"user" has completed the synced "X" in course "Y"`. `full_flow.feature`'s run-twice
scenario now asserts the fixed message directly. phpcs clean; phpdoc shows
only the 16 existing errors in untouched files.


---

# Phase 24 — stored XSS through "files that could not be brought across" (audit #1)

From the full code review and security audit of 2026-09-24. Phases 24-33
each fix one finding from that audit, in its order.

## P24.1 The hole

`activity_payload::missing_files()` scans the **raw** settings and child
fields (not only the cleaned intro) for `@@PLUGINFILE@@/...` links and
`rawurldecode()`s the path. `%3Cimg%20src%3Dx%20onerror%3Dalert%281%29%3E`
therefore decodes to live markup - the regex's `[^"'\s<>?#)]` guard runs
*before* decoding, so it stops nothing. The name went into
`['syncfilesmissing', $names]`, `sync_result::describe_note()` passed it to
`get_string()` unescaped, and `sync.php` / `history.php` print the note as
HTML. Stored in the run history, so every later viewer (admins included) ran
it. Anyone who can edit a page on the *source* site could plant it.

## P24.2 Fix, in two places

- `describe_note()` now `s()`-escapes a scalar parameter itself. Escaping at
  render time is the one that matters: history rows already written keep
  whatever they were recorded with.
- `missing_files()` holds each decoded name to `PARAM_FILE`, and drops a name
  that cleans to nothing.

The LTI note (`syncltitoolneeded`) goes through the same function, so a URL
with `&` now shows as `&amp;` in source, which renders correctly.

## P24.3 Traps hit

- The regex exclusion list looked like it made this safe. Any guard applied
  before a decode step guards nothing - check what the value is *after* the
  last transformation.
- `get_string()` never escapes `$a`. Every parameterised string whose `$a`
  can hold remote text needs escaping by whoever renders it.

## P24.4 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| A test asserting a note's exact text with `&`, `<`, `"` in the parameter | Now escaped |
| Old history rows with a hostile file name | Render as text now; nothing to migrate |
| A missing file whose name is only illegal characters | No longer listed at all |

## P24.5 Tests

New `tests/sync_result_test.php` (4): the parameter is escaped, counts are
unchanged, plain keys unchanged, and a percent-encoded markup file name
comes out of `missing_files()` without `<` or `>`.

# Phase 25 — a manager-only setup permission, and source tokens scoped to a category (audit #2)

## P25.1 The problem

Two halves that together let any destination teacher read any course on the
source site:

- **Source side:** `block_coursesync_ping` required `block/coursesync:sync`
  in the **system** context, so the documented setup gave the sync account
  the role site-wide (plus `moodle/course:view`). The docs even said "assign
  in specific courses to limit it" - which could never have worked, because
  ping would then refuse. The token therefore read every course on the source:
  hidden activities, quiz questions with their answers.
- **Destination side:** the setup wizard needed only `block/coursesync:sync`,
  which editing teachers hold. Step 4 (map a course) keeps the stored token
  when only the course changes, so a teacher could remap to any source course
  by id or shortname and pull it.

## P25.2 Fix

- New capability **`block/coursesync:configure`** (course level,
  `RISK_CONFIG`, **manager only** by default). `setup.php` requires it instead
  of `:sync`. The block, `sync.php` and `preview.php` only show the setup link
  to holders of it; a syncing teacher without it sees "A manager has to set up
  the connection" (`notconfiguredaskmanager` / `errornotmappedaskmanager`).
- **Ping** now passes if the account holds `:sync` at system level **or in any
  course** (`get_user_capability_course(..., limit 1)`). Every other function
  already checked the course asked about, so the role can now be assigned in a
  category and the token reaches only that category.
- `remotestep5`, `REMOTE_SETUP.md` (now two roles: `Course Sync REST` at system,
  `Course Sync reader` in the category), `INSTALL.md`, `PILOT_CHECKLIST.md`,
  `SECURITY.md`, `README.md` and `TEACHER_GUIDE.md` updated.
- Version 2026092401, release v1.17.0-beta.

## P25.3 Behaviour change to tell people about

An editing teacher can no longer run the setup wizard by default. On an
existing site, courses already connected keep working (syncing still needs
only `:sync`); new connections need a manager, or an override granting
`block/coursesync:configure` to editingteacher. The block edit form's own
URL/course fields are dealt with in Phase 31 (audit #8).

## P25.4 Traps hit

- Moodle's "Authorised users" screen warns if the user lacks a service's
  capabilities **at system level only**. With the reader role in a category,
  that warning is now expected; the docs say so, or admins will "fix" it by
  granting site-wide.
- A string containing "set up the connection" makes `I should not see "Set up
  the connection"` ambiguous. Assert on the **link** instead:
  `"Set up the connection" "link" should not exist in the ...`.

## P25.5 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| Behat that runs the wizard as `teacher1` | Needs a `permission overrides` row granting `block/coursesync:configure` (added to setup_wizard, course_mapping, full_flow) |
| Docker site A | teacher accounts can no longer open setup.php; use admin, or add the override |
| Upgrading | capability appears only after the version bump + upgrade.php |

## P25.6 Tests

`test_configure_capability_defaults` (teacher no, manager yes, RISK_CONFIG),
`test_capability_held_only_in_a_category_is_enough` (ping). Behat scenario
"A teacher without the setup permission is told to ask a manager". 319 unit
tests pass.

# Phase 26 — a sync is held to the syncing person's own permissions (audit #3)

## P26.1 The problem

Nothing on the destination asked whether the person running the sync may add
the activity being created. `activity_handler::create_course_module()` read
`modules` without looking at whether the type was enabled, and no code
checked `mod/<type>:addinstance`, `moodle/course:manageactivities` or (for
quiz/qbank questions) `moodle/question:add`. `block/coursesync:sync` was
therefore "create any type, even one the admin switched off" - and
`db/access.php` gave it no risk flags.

## P26.2 Fix

- `activity_handler::check_permission($course)` - **final**, so no handler
  can skip it. Uses core's `course_allowed_module()` (enabled plugin +
  `mod/<type>:addinstance`, the same test the activity chooser uses) and then
  every capability in `required_capabilities()` - default
  `moodle/course:manageactivities`; `question_bank_sync_trait` overrides it to
  add `moodle/question:add` (quiz and qbank).
- `syncer::create_copy()` asks it first (before `check_payload()` /
  `check_destination()`), and so does the update-in-place path. A refusal is
  a failure with `errormodulenotallowed`, so it is offered again once the
  permission is granted - same model as the LTI "no tool" refusal.
- `block/coursesync:sync` now declares `RISK_XSS | RISK_DATALOSS` (content
  from elsewhere; replacing a changed copy deletes the old one).

## P26.3 Traps hit

- A trait method **does** override a method inherited from the parent class
  (precedence: class > trait > parent), which is what lets
  `question_bank_sync_trait::required_capabilities()` replace the base one
  without touching quiz_handler or qbank_handler.
- `course_allowed_module()` lives in `course/lib.php` - require it first,
  same trap as `add_course_module()` in Phase 4.
- A Python insert "before the method" landed between a docblock and its
  function. Check where the docblock *starts*.

## P26.4 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| Tests that run a sync as a custom/limited role | Now fail with `errormodulenotallowed` unless the role can add the type |
| Disabling a module on site A | Its activities now fail to sync instead of appearing |
| A sync run from CLI/cron in future | `$USER` must be someone with the permissions - there is no bypass |

## P26.5 Tests

In `syncer_selection_test`: a teacher with `mod/page:addinstance` prohibited
is refused and nothing is created; a disabled type is refused; an ordinary
editing teacher still syncs. 322 unit tests pass. Version 2026092402.

# Phase 27 — large files no longer read whole, or held whole (audit #4)

## P27.1 The problem

- **Source:** `get_activity_file` did `substr($file->get_content(), $offset,
  $length)` - the *whole* file read into memory for every 512 KB piece. A
  200 MB SCORM package = 400 calls x 200 MB read: quadratic I/O and a memory
  limit hit per request.
- **Destination:** `file_sync::fetch()` concatenated every piece into one PHP
  string (up to `MAX_CHUNKS` x 512 KB = 1 GB), hashed it, then
  `create_file_from_string()` - the whole file in memory at least twice.

## P27.2 Fix

- Source: `get_activity_file::read_part()` opens
  `$file->get_content_file_handle()` and uses
  `stream_get_contents($handle, $length, $offset)` - reads only the piece.
  Falls back to the old substr only if a file system's stream cannot seek
  (returns false).
- Destination: `fetch()` now writes each piece to a file in
  `make_request_directory()` (`fetch_into()`), checks `sha1_file()` against
  the source's content hash, and `copy_files()` stores it with
  `create_file_from_pathname()` then unlinks it. Return value changed from
  "the content" to "a temp path"; `fetch()` is protected, so no caller
  outside the class was affected.

## P27.3 Traps hit

- `make_request_directory()` makes a fresh directory each call and removes
  it at the end of the request, so a failed transfer leaves nothing behind
  even when an exception skips the explicit unlink.
- `fwrite()` can write short; checked and treated as a failed transfer.

## P27.4 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| Memory measurements | Peak memory now ~one piece (plus base64/JSON overhead), not the file size |
| Alternative file systems (S3 etc.) | If their streams can't seek, the fallback reads the whole file - correct, just slow |
| The 1 GB cap | Still `MAX_CHUNKS`; a larger file fails with `errorfiletoobig` |

## P27.5 Tests

New `tests/external/get_activity_file_test.php`: a random file of
2 x MAX_CHUNK + 12345 bytes read in pieces reassembles to the same SHA1, and
reading at the end returns 0 bytes with eof. Existing `file_sync_test`
(reassembly, corruption, stalls, truncation, replacement) passes unchanged
against the disk-based path. 323 unit tests.

# Phase 28 — one sync per block at a time (audit #5)

## P28.1 The problem

Nothing stopped two runs of the same block overlapping: a double click on
"Copy the chosen activities", or two teachers at once. Both runs asked
`find_existing()` before either had created anything, both created the
activity, and the course ended up with two course modules carrying the same
`coursesync-<cmid>` identity - after which `find_existing()`'s `get_field()`
warns about multiple records and picks one arbitrarily.

## P28.2 Fix

- `syncer::run()` takes `\core\lock` lock `block_coursesync / run-<blockinstanceid>`
  with **timeout 0** and a one-hour lifetime (`LOCK_LIFETIME`), and releases it
  in `finally`. The body moved unchanged into `run_locked()`.
- A second run is **refused, not queued**, with `errorsyncinprogress`, and
  recorded in the history as a failed run. Waiting would be wrong: by the
  time the first finished, what the second was asked to copy would be here,
  and the second would then *replace* the copies just made.
- `amd/src/choose.js` also disables the submit button on submit and ignores a
  second submit, so the common case (double click) never reaches the lock -
  otherwise the browser would show the second request's "already running"
  page instead of the first one's results.

## P28.3 Traps hit

- **Postgres advisory locks are re-entrant within one DB session.** The
  default lock factory on Postgres is `postgres_lock_factory`, and PHPUnit is
  one session, so a test that takes the lock and then calls `run()` gets the
  lock *again* and the run goes ahead. The test sets
  `$CFG->lock_factory = '\core\lock\file_lock_factory'` (flock on a fresh
  file handle does conflict in-process). Between real requests (different
  sessions) the default factory works as intended.
- `grunt amd` again: run it inside `ci/moodle/public/blocks/coursesync`, copy
  `amd/build/*` back to the source repo.

## P28.4 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| A run that crashes hard (fatal, killed process) | The lock expires after an hour at most; DB-session locks go with the session sooner |
| Behat pressing the sync button twice quickly | Second press does nothing now |
| Any future CLI/cron sync | Must go through `run()` to get the lock |

## P28.5 Tests

`test_a_run_already_in_progress_refuses_a_second`: with the lock held, the
run fails with `errorsyncinprogress` and creates nothing; after release the
same run creates the activity. 324 unit tests.

# Phase 29 — replacing a copy keeps this course's set-up, and never deletes group overrides (audit #6)

## P29.1 The problem

`copy_update::take_local_setup()` carried position, visibility, availability,
completion and grade category from the old copy to its replacement - then
`course_delete_module()` deleted the old copy. Lost silently with it:

- group mode and grouping, indent, "show description", `downloadcontent`,
  forced language, AI settings (all course_modules columns);
- permission overrides and hand-made role assignments on the module context;
- **group overrides** (assign/lesson/quiz extensions for a group). Not
  anyone's personal data, so no privacy provider reports them, so
  `has_people_data()` said "nothing here" and the replace path deleted them.

## P29.2 Fix

- `LOCAL_SETUP_FIELDS` lists every course_modules column that is the
  course's choice; `take_local_setup()` copies each one the old record has
  (`property_exists()` guard, for columns newer than some sites).
- `take_permissions()` copies `role_capabilities` rows from the old module
  context (`assign_capability(..., overwrite true)`) and manual
  (`component = ''`) `role_assignments`. Component-managed assignments are
  left to their component.
- `has_group_overrides()` (`OVERRIDE_TABLES`: assign_overrides.assignid,
  lesson_overrides.lessonid, quiz_overrides.quiz) makes a group override
  count as people's data, so the old copy is **kept** and the update arrives
  as a new edition. Copying overrides across was rejected: each module keeps
  calendar events and cached dates in step with them, and getting that wrong
  would be worse than keeping the old copy.
- `TEACHER_GUIDE.md` lists what is kept and that a group's dates count.

## P29.3 Traps hit

- The override tables do not share a column name for the instance
  (`assignid`, `lessonid`, but plain `quiz`). Checked against each
  `install.xml` rather than guessed.
- An inserted helper again landed between a docblock and its function; moved
  it above the docblock's start.

## P29.4 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| A quiz/assign/lesson with a group override, ticked as changed | Now "new edition", not "replace" - the sync page label changes too |
| Role overrides on the replacement | Present on the new context; the old context goes with the old module |
| `take_local_setup()` in the new-edition path | Also copies permissions now - the new edition behaves like the old one |

## P29.5 Tests

`test_a_replacement_keeps_groups_and_permission_overrides` (groupmode,
grouping, indent, a prohibit override survive a replace) and
`test_a_group_override_counts_as_peoples_data`. 326 unit tests.

# Phase 30 — one activity's unforeseen error no longer ends the run (audit #7)

## P30.1 The problem

`syncer::update_in_place()` called `$handler->update_in_place()` with no
try/catch - the only creation path without one. An exception there (a
subsection renamed to more than 1333 characters makes core's
`cmactions::rename()` throw `maximumchars`) escaped `syncer::run()`: the
teacher got an error page, the remaining activities were never tried, and
`finish()` never ran, so **no history row** recorded the attempt.

## P30.2 Fix

- The in-place call is caught like every other path: `debugging()` +
  `add_failed(..., 'errorupdatefailed')`.
- Belt and braces: each activity in `run_locked()`'s loop is now wrapped in
  try/catch; anything unforeseen fails *that activity* with
  `errorcreatefailed`, the loop carries on, and the run is recorded with the
  marker held (a failure makes the result not clean).

## P30.3 Traps hit

- Core's `cmactions::rename()` returns false for an empty name but *throws*
  for one over 1333 characters, and `activity_payload` has no length limit on
  names - a quick way to force the failure in a test.
- The expected `debugging()` call has to be claimed with
  `assertDebuggingCalled()`, or PHPUnit reports a notice.

## P30.4 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| A bug in a handler | Now shows as a failed row (`errorcreatefailed`), not a stack trace - check the debug log for the cause |
| `continue` inside the new try block | Still continues the foreach; nothing else changed in the loop body |

## P30.5 Tests

`subsection_test::test_an_in_place_update_that_throws_fails_only_that_activity`:
the run returns a failed item, a history row is written, the marker is held
and the copy is untouched. 327 unit tests.

# Phase 31 — the block's own settings form follows the setup permission (audit #8)

## P31.1 The problem

The block edit form (`edit_form.php`) has its own "Remote site URL" and
"Remote course" fields. `block_coursesync::instance_config_save()` stored the
URL for anyone who could edit the block (`moodle/block:edit`), and cleared the
course mapping on an empty field, with no Course Sync permission at all. A
URL change wipes the token and mapping, and someone who can then talk a
syncing user into pasting a token gets it sent to their site. (The form did
check `:sync` - but only before *resolving* a course, not before saving.)

## P31.2 Fix

- `instance_config_save()` ignores `remoteurl` / `remotecourse` unless the
  user holds `block/coursesync:configure` in the course - checked at save time,
  so a hand-crafted POST gets nothing either.
- `edit_form.php` shows the two fields (and runs their validation) only for
  holders of `:configure`; anyone else editing the block sees
  `notconfiguredaskmanager` in their place. `can_configure()` asks in the
  course context of the page.
- The old `:sync` check in `validate_remote_course()` became redundant and was
  removed with its string `errornosyncpermission`.

## P31.3 Traps hit

- Hiding fields is not a permission check: `instance_config_save()` receives
  whatever `get_data()` returns, so the check has to live there too.

## P31.4 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| Behat that edits the block as teacher1 | Needs the `:configure` override (course_mapping.feature has it) |
| A teacher moving/renaming the block | Still works; the connection is untouched |

## P31.5 Tests

`test_instance_config_save_needs_the_configure_permission`: an editing
teacher saving an https URL through the block creates no connection. 328
unit tests.

# Phase 32 — outgoing requests: more ranges, no redirects, the checked address pinned (audit #9)

## P32.1 The gaps

- `BLOCKED_RANGES` missed IPv6 spellings of IPv4 addresses that Moodle's
  matcher does not unwrap: IPv4-compatible `::127.0.0.1`, NAT64
  `64:ff9b::a9fe:a9fe` (= 169.254.169.254 on a network with a NAT64 gateway),
  6to4 `2002:7f00:1::`; plus multicast/reserved/broadcast. (IPv4-*mapped*
  `::ffff:127.0.0.1` was already refused - Moodle's `address_in_subnet()`
  handles that one; verified before changing anything.)
- **DNS rebinding:** `check_before_request()` resolved and checked the name,
  then Guzzle/curl resolved it *again* to connect.
- **Redirects** were followed (Guzzle default). A 307/308 keeps the POST body,
  so the token would be re-sent to wherever the source pointed, http included.

## P32.2 Fix

- Added `224.0.0.0/4`, `240.0.0.0/4` (covers 255.255.255.255), `::/96`,
  `64:ff9b::/96`, `64:ff9b:1::/48`, `2002::/16`, `100::/64`, `ff00::/8`.
- `remote_url::check_and_pin()` resolves once, checks every address, and
  returns `host:port:address` for `CURLOPT_RESOLVE`; `remote_client::call()`
  passes it as the request's `curl` option. `check_before_request()` is kept
  as a thin wrapper. No pin when the host is already an IP, when it did not
  resolve, or when the private-address override is on.
- `RequestOptions::ALLOW_REDIRECTS => false`; any 3xx is `errorredirected`
  with a message telling the admin to enter the address it ends up at.
- `SECURITY.md` updated (also for phases 25, 26, 28, 29).

## P32.3 Traps hit

- **Blocking the documentation ranges broke a test on purpose:**
  `test_public_addresses_are_still_accepted` uses `203.0.113.10` (RFC 5737)
  as its stand-in public address. Documentation ranges are unrouted and
  harmless, so they stay allowed.
- Guzzle is not in `vendor/` in this tree - it is `public/lib/guzzlehttp`,
  loaded by Moodle's class loader. A standalone script needs `config.php`
  with `ABORT_AFTER_CONFIG` + `core_component::classloader`.
- **curl shares its DNS cache across requests on a reused handle.** Proving the
  pin by requesting `pinned-name.invalid` pinned and then unpinned in one
  process makes the unpinned one "succeed" off the cached pin. Run the
  unpinned request first. (Harmless in the plugin: the only entry ever
  cached is the address that was just checked.)
- Guzzle merges request options over client config non-recursively, so a
  per-request `curl` array would replace a client-level one. Core's
  `http_client` sets none today; worth re-checking on a core upgrade.

## P32.4 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| A source behind a redirect (www., http->https, a moved path) | Now fails with `errorredirected` instead of silently working or not |
| Sites behind an outbound HTTP proxy | The proxy resolves the name, so the pin has no effect there (no harm) |
| The Docker test sites | Use the private override, so no pin is set - the pin is only exercised with public names |

## P32.5 Tests

Seven new blocked-address cases (IPv4-compatible, NAT64, 6to4, multicast,
broadcast, reserved, v6 multicast); `test_check_and_pin`;
`test_a_redirect_is_not_followed` (asserts the request carried
`allow_redirects = false` and the 307 maps to `errorredirected`). Pin
behaviour proven with a real curl against a local `php -S`. 337 unit tests.

# Phase 33 — the informational findings, and code tidy-up (audit #10 + code quality)

## P33.1 Information the source gave away

- **Ping returned `$CFG->release`** ("5.1.7+ (Build: 20260916)") - exactly
  which point release, so exactly which security fixes the source lacks, to
  anyone holding a token. Now `ping::major_release()` sends "5.1", which is
  all the connection-test message ever needed.
- **`get_course` told "exists" from "not allowed":** a missing course was
  `errorcoursenotfound`, a course the account could not sync was
  `required_capability_exception`. With tokens now scoped to a category
  (Phase 25) that answered "is there a course with this shortname?" for every
  course on the site. A course the account may not sync is now reported as
  not found; the destination's `errorcoursenotfound` text already names both
  causes, and a token with no sync permission anywhere is still told so by
  ping. The id-based functions (`get_activity` etc.) were left as they are:
  they are only ever called with ids from the mapped course's own listing.

## P33.2 Code quality

- Three garbled docblocks (`/**` pasted onto the end of the summary line,
  then the summary repeated): `activity_handler` x2, `sync_result` x1.
- Stale phase comments that said the opposite of what the code now does:
  the block class ("Nothing is synced yet"), `preview.php` and
  `connection::get_last_sync()` ("lastsync is never written"), `ping`
  ("the only external function"), `activity`, `sync_result`.
- `public` added to every class constant: phpcs `moodle-extra` is now
  **0 errors, 0 warnings** (was 18 warnings).
- Left for the UX phase, deliberately: `preview.php` lists what changed since
  the last sync while `sync.php` lists everything. That is a design question,
  not a defect.

## P33.3 Traps hit

- phpcs's inline-comment rule rejects a comment starting with a function
  name in lower case (`// validate_context() ...`). Reword so it starts with
  a capital.
- A regex to repair the garbled docblocks had to match the repeated summary
  line exactly; checked afterwards with `grep '[^ ]    /\*\*$'`.

## P33.4 Be cautious of these when testing

| Thing | What to watch |
| --- | --- |
| Setup step 3 "Connected to X, running Moodle Y" | Y is now "5.1", not the full release |
| Mapping a course the sync account cannot read | Now "not found (or cannot see it)", not a permission message |

## P33.5 Tests, for the whole audit (phases 24-33)

- PHPUnit: **338** tests pass (1 skipped, as before) - up from 313 at the
  start of the audit.
- Behat: **33/33** scenarios pass. Nine more feature files needed the
  `block/coursesync:configure` permission-override row in their Background,
  because they open the setup page as `teacher1`; the first run after
  Phase 25 had 14 failures, all `nopermissions` at `setup.php:50`.
- phpcs clean; `php -l` clean on every file. Version 2026092403,
  release v1.17.0-beta.


---

# Phase 52 — release preflight: privacy declaration for usernames sent, lang order

Ran `moodle-release-preflight` and `moodle-definition-of-done` against
v1.20.0-beta (build 2026092505). Nothing blocked a tag; two things were fixed.

## P52.1 What was wrong

- **Privacy metadata described only one direction.** The `othersite` external
  location says what leaves the site *when it is the source*. When it is the
  *destination*, `remote_client::call_for_students()` sends the students'
  usernames to the source (`usernames`, one per line) - and nothing declared
  that. `docs/INSTALL.md` already said the provider declares it, so the docs
  were ahead of the code.
- **`lang/en/block_coursesync.php` was not sorted** (`errorlti*` keys sat after
  `errornogradepullpermission`). phpcs did not complain: the sorted-keys sniff
  only runs with `--runtime-set moodleBranch <n>`.

## P52.2 Fix

- `classes/privacy/provider.php`: second external location `sourcesite`
  (field `username`), with `privacy:metadata:sourcesite` and
  `privacy:metadata:sourcesite:username`.
- Lang file sorted by key. Content unchanged: sorted-lines diff before/after
  is empty. 342 keys, 0 out of order.
- `tests/privacy/provider_test.php`: `sourcesite` added to
  `test_metadata_is_declared`; new `test_usernames_sent_to_the_source_are_declared`
  and `test_every_metadata_string_exists`.

## P52.3 Traps hit

- **Which key is "the misplaced one" is not knowable from one pair.** The first
  report was `errorsyncinprogress > errorltinotool`; moving `errorsyncinprogress`
  just exposed `errornogradepullpermission > errorltinotool`, then
  `... > errorltiownsecret`. A whole group had been appended out of place.
  Moving keys one at a time is a loop; sort the whole file.
- **The lang file has multi-line strings** (`remotecourse_help`, `remoteurl_help`).
  A first attempt that assumed one line per string failed its own assertion
  (good) before touching the file. Sort *statements* (group continuation lines
  under the `$string[` line that starts them), and assert the multiset of
  statements is unchanged.
- **`moodle-plugin-ci phpcs/phplint/savepoints` take no `-m`** - passing it
  exits 1 with "The `-m` option does not exist", which looks like a plugin
  failure. `phpdoc`, `mustache`, `grunt` do take it.
- **`phpdoc` looked vacuous but is not - my test input was wrong.** The
  vendored `local_moodlecheck` (v1.3.2) registers only 5 rules (inline phpdoc
  tags, `functionarguments`, ...); the rest moved to moodle-cs. So an
  undocumented method gets no moodlecheck complaint by design - `phpcs` flags
  it (`moodle.Commenting.MissingDocblock.Function`). A docblock whose `@param`
  does not match the signature makes `moodle-plugin-ci phpdoc` print
  `Line 13: ... incomplete parameters list (error)` and exit 1; on the real
  plugin it lists the checked files with no `Line` rows and exits 0 - a true
  pass. (Earlier guess - "no `mdl_` tables" - was wrong; moodlecheck needs only
  a reachable database.) Remaining trap: with the CI database container
  stopped, `phpdoc` printed `dbconnectionfailed` and **still exited 0**, so
  always read the log, not the exit code.
  To prove it non-vacuous, use a signature/docblock mismatch, not a missing
  docblock.
- `moodle-plugin-ci phpmd` exits 0 with violations. (I first recorded this as
  "2 violations": I had read only the first two file blocks of a 42-file report.
  The real count, from Phase 57, is 85 in plugin code and 44 in tests.)

## P52.4 Tests

- New tests fail on the old provider (2 failures: `test_metadata_is_declared`,
  `test_usernames_sent_to_the_source_are_declared`) and pass on the new one.
- PHPUnit: **449** tests, 2151 assertions, 1 skipped (was 447 / 2114).
- phplint, phpcs `--max-warnings 0`, savepoints: clean. phpcs proven to fail on
  a deliberately bad file in a scratch copy.
- Behat: **40/40 scenarios, 866/866 steps** pass (1m35s, all 17 feature files).
  The first run did not run at all: "Your behat test site is outdated" (exit 1)
  - the plugin version had moved since the Behat site was built. Fix:
  `php public/admin/tool/behat/cli/init.php` (rebuilds only the `behat_` site),
  then rerun. An exit-1 with zero scenarios is a stale test site, not a plugin
  failure. Was 33/33 at v1.17.0; the count has grown with v1.18-v1.20.
- `coursesync-ci-db` was stopped when the session began; started for the runs
  (with `php -S 127.0.0.1:8001`, 2 workers, and host-network Selenium for
  Behat) and all three torn down again.

## P52.5 Not fixed (reported)

- No course-reset hook, no `db/events.php`: grade/attempt tracking rows survive
  a course reset and a user deletion. Attempt pull already skips a locally
  deleted attempt (`attemptskipdeletedhere`); not otherwise tested.
- No `.github` workflow and no changelog file.
- LEARNFROMME.md had no entries after Phase 33, although the plugin is at
  v1.20.0 - the work for v1.18-v1.20 is not logged here.


---

# Phase 53 — course reset and user deletion forget what pulls remembered

Finding 3 of the Phase 52 preflight. Build 2026100401 (release string left at
v1.20.0-beta: a release is a separate decision).

## P53.1 What was wrong

A pull remembers what it wrote: `block_coursesync_grade` (which grades),
`block_coursesync_attempt` (which quiz attempts). Core's course reset and user
deletion remove the grades and attempts but know nothing of that memory.

- **After a reset with quiz attempts removed, the attempts never came back.**
  `attempt_pull` found the tracking row, found no local attempt, and answered
  `attemptskipdeletedhere` ("somebody's decision, not a gap"). A real bug, not
  just stale rows. (Grades were harmless: no local grade means ADD.)
- Rows kept referring to deleted users and removed grade items.

## P53.2 Fix

- `db/events.php` + `classes/local/observer.php`:
  - `course_reset_ended`: `reset_quiz_attempts` forgets the course's attempt
    rows; `reset_gradebook_grades` or `reset_gradebook_items` forgets its grade
    rows. Only what was really reset, so an attempt deleted by hand with no
    reset is still respected.
  - `user_deleted`: forgets that user's grade and attempt rows in every course.
  - Run rows are kept: `history.php` already shows "unknown user"; the privacy
    provider still erases them on request.
- Docs: TEACHER_GUIDE, SECURITY ("deleted here is never brought back" now has
  the reset exception, plus a what-is-kept bullet), DEVELOPER (new subsection).

## P53.3 Traps hit

- **Core calls `<mod>_reset_userdata()` for activity modules only.** A block
  has no reset callbacks; `course_reset_ended` carries `other['reset_options']`
  and is the way in. Read `lib/moodlelib.php` `reset_course_userdata()` before
  assuming a hook exists.
- **A test helper named `count()` is a fatal error** in a PHPUnit 11 TestCase
  (`Cannot override final method TestCase::count()`). `php -l` passes it; only
  running it shows. Named it `rows()`.
- **Fixture rows hit the unique keys** `(quizid, remoteattemptid)` and
  `(gradeitemid, userid)`. Give each fake row its own ids.
- **A course with no grade items makes `grade_course_reset()` warn**
  (`foreach() argument must be ... false given`, `gradelib.php:1629`). Fixture
  artefact: create a graded activity in each test course.
- **I copied only 14 of the 15 header lines** into three new files, so phpcs
  failed `BoilerplateComment.CommentEndedTooSoon`. Diff a new file's first 15
  lines against an existing file's.
- **`PHPUnit Deprecations: 4144`** appears in every run now. It is core's own
  test classes (`core\advanced_test`, ...) using doc-comment metadata, not this
  plugin. Do not chase it.
- **A version bump makes the Behat site stale again** (exit 1, zero scenarios,
  "test site is outdated"): rerun `behat/cli/init.php` before Behat.

## P53.4 Tests

- `tests/local/observer_test.php` drives core's real `reset_course_userdata()`
  and `delete_user()`: reset quiz attempts, reset gradebook grades, reset
  gradebook items, an unrelated reset (forgets nothing), user deletion (other
  user, other course and run history untouched).
- `attempt_pull_test::test_an_attempt_removed_by_a_course_reset_comes_back`:
  pull, reset, attempt gone, pull again, attempt back.
- **Proven able to fail:** with `db/events.php` removed from the CI copy, 5 of
  the 6 new tests fail (the sixth, "unrelated reset", is a negative case and
  passes either way); with it, all pass.
- PHPUnit: **455** tests, 2171 assertions, 1 skipped (was 449 / 2151).
- phplint, phpcs `--max-warnings 0`, savepoints, validate, phpdoc (0 `Line`
  rows, database up): clean.
- Behat: **40/40** scenarios, 866/866 steps, after rebuilding the Behat site.
- Started `coursesync-ci-db`, `php -S 127.0.0.1:8001` and Selenium; all torn
  down again.

## P53.5 Not done

- (Phase 52/35 listed "unenrolling a student leaves their rows" as a gap.
  That was wrong - see Phase 54: leaving them is correct.)
- No `.github` workflow, no changelog file; LEARNFROMME has no v1.18-v1.20
  entries.


---

# Phase 54 — unenrolling a student: investigated, deliberately not handled

Asked to handle unenrolment after Phase 53. The investigation found there is
nothing to fix, and that "fixing" it would add bugs.

## P54.1 What core does on unenrol

- `grade_user_unenrol()` (lib/gradelib.php) deletes the student's grades into
  grade history; re-enrolling restores them (`recovergradesdefault`, default on).
- Their quiz attempts are not touched.

So `block_coursesync_grade` / `block_coursesync_attempt` rows still describe
real, recoverable data. Deleting them on `user_enrolment_deleted`:
- re-enrol, pull -> every attempt imported **a second time**;
- re-enrol (grade recovered), source changes -> grade no longer known as ours,
  so the pull says CONFLICT instead of UPDATE.

Unlike a reset or a user deletion (Phase 53), the data the rows point at is
not gone for good.

## P54.2 What was done

No plugin code change. Tests pin the behaviour, and a DEVELOPER.md paragraph
says why unenrolment is not observed:
- `grade_pull_test::test_a_pulled_grade_survives_unenrolling_and_reenrolling`
- `attempt_pull_test::test_an_unenrolled_students_attempts_are_not_imported_twice`

Both drive the real manual-enrol `unenrol_user()` / `enrol_user()`.

## P54.3 Traps hit

- **Mutation-tested, and the first mutation run proved nothing.** The tests
  passed on current code, and the mutant (a `user_enrolment_deleted` observer
  deleting the rows) printed *no result at all*: the CI database was still
  "starting up" after `docker start` (a fixed `sleep 6` was not enough this
  time) and my `grep` filtered the bootstrap failure away. Wait with
  `until docker exec coursesync-ci-db pg_isready -U postgres; do sleep 1; done`
  and look at the raw output when a filtered run prints nothing.
- Re-run result: current code passes; the mutant fails both (attempt count 2,
  expected 1; recovered grade reported as a conflict).
- The CI copy was edited for the mutation and restored; verified with
  `diff -r` against the source.
- A silent "no output" from a filtered test run is not a pass.

## P54.4 Tests

- PHPUnit: **457** tests, 2180 assertions, 1 skipped (was 455 / 2171).
- phplint, phpcs `--max-warnings 0`, savepoints, phpdoc (0 `Line` rows, DB up):
  clean. Behat not re-run: no runtime code changed since the Phase 53 run
  (40/40); only tests and docs.
- `coursesync-ci-db` started for the runs and stopped again.


---

# Phase 55 — GitHub Actions workflow (`.github/workflows/ci.yml`)

Started from `moodle-plugin-ci`'s `gha.dist.yml` (diffed against upstream `main`
first: identical). Changed only the matrix, the database images, the Behat web
server and the artifact name; everything else is the template.

## P55.1 Matrix, and how each axis was checked

The plugin supports Moodle 5.1 only (`$plugin->supported = [501, 501]`).

| Axis | Value | Source |
| --- | --- | --- |
| Branch | `MOODLE_501_STABLE` | `version.php` |
| PHP | 8.2 and 8.4 | 5.1 `public/admin/environment.xml` (min 8.2); core `push.yml` on 5.1 (MySQL job "lowest" 8.2, PostgreSQL job "highest" 8.4) |
| Database | `pgsql`, `mariadb`, crossed | |
| Images | `postgres:15`, `mariadb:10.11` | the 5.1 minimums in `environment.xml` (mysql is 8.4, not used) |

4 jobs, all keys present in each (no `include:` trap; checked by expanding the
matrix). Read from the local Moodle clone, not memory.

Left out, deliberately: an experimental `main` (5.3) row. Its requirements could
not be read from the checkout (no 5.3 block found), and an unverifiable pair is
worse than none.

## P55.2 Behat: two workers

`moodle-plugin-ci behat` starts `php -S localhost:8000` as a plain child
process (`BehatCommand::startServerProcesses`), which inherits the environment.
This plugin's Behat scenarios use the site as its own sync source, so one
request makes a second request back to it, and a single-worker built-in server
deadlocks (see the CI-environment notes). The Behat step sets
`PHP_CLI_SERVER_WORKERS: 2`. Untested against real CI.

## P55.3 Rehearsal - a real one, and it found three defects

Ran the workflow's steps exactly as written, from a fresh `composer create-project`
and a fresh `moodle-plugin-ci install` (nvm 0.40.8 installed into ~/.nvm with
`PROFILE=/dev/null`, so no shell profile was touched), against PostgreSQL 15.19
and MariaDB 10.11.19 in Docker, with `moodle-plugin-ci behat --profile chrome
--scss-deprecations` starting its own server on `localhost:8000`. PHP was the
local 8.4 only (8.2 not covered).

**Found by the rehearsal and fixed, none of which any local gate had caught:**

1. **`install.xml`: `remoteurl` CHAR NOT NULL with `DEFAULT=""`.** XMLDB refuses
   an empty-string default on a NOT NULL char column: a *fresh* install prints
   "XMLDB has detected one CHAR NOT NULL column (remoteurl)..." and PHPUnit
   initialisation treats the debugging as fatal, so **the CI install step would
   have failed on its very first run**. My local CI Moodle had been *upgraded*,
   never freshly installed, so it never showed. Fixed in `db/install.xml`, and in
   the old `upgrade.php` step that created the column. **No upgrade step and no
   version bump**: a fresh install ends up with the same column either way
   (PostgreSQL: `DEFAULT ''` is added by the generator; XMLDB had already dropped
   the declared default in memory), checked in the database. I first wrote an
   upgrade step with `change_field_default`, then reverted it once the column
   showed no difference.
2. **Behat: "address not permitted".** The SSRF guard refuses a loopback site
   address unless `$CFG->block_coursesync_allowprivateurls` is set in
   `config.php`. My local CI config has it (and `behat_extraallowedsettings`);
   the config `moodle-plugin-ci install` generates does not, so 23 of 40
   scenarios failed. The guard was right. New workflow step "Allow the Behat site
   to sync from itself" inserts both lines before `require_once(.../setup.php)`,
   placed *after* PHPUnit (the SSRF unit tests must run without the flag), and
   `grep -q`s that the edit landed. Tested: it edits the generated config, the
   edited file parses, and it exits 1 on a config without the anchor line.
3. **`.sr-only` (Bootstrap 4) in `sync.php` and `grades.php`**, found by the
   template's `--scss-deprecations`, which my local Behat runs never used. Core
   5.1 uses `visually-hidden`; `.sr-only` survives only in a bs4-compat shim.
   Replaced in all 3 places. 4 scenarios had failed on the Sync page.

**Result, both rows:** install, phplint, phpmd (85 violations in plugin code, non-fatal - see Phase 57),
phpcs `--max-warnings 0`, phpdoc, validate, savepoints, mustache (no templates),
grunt (eslint + rollup + gherkinlint), `phpunit --fail-on-warning` (457 tests,
2180 assertions, 1 skipped) all exit 0, and **Behat 40/40 scenarios, 866/866
steps with no reruns**. Zero XMLDB notices. The other steps were read, not
trusted: 117 files linted, no `dbconnectionfailed`, real grunt tasks.

Not covered: PHP 8.2; a real GitHub runner (ubuntu-24.04, x86-64 - this machine
is arm64); the `main` row, which was left out on purpose.

## P55.4 Traps hit

- **`moodle-plugin-ci grunt <path>` rewrites the directory you give it.** It
  mirrors the plugin to /tmp, deletes `amd/build`, runs grunt in the *Moodle
  copy*, then mirrors the backup back with `override => true`. Pointed at the
  real repo, the restore failed (`Failed to copy ... .git/objects/...
  Permission denied`: git's read-only objects) and left **`amd/build` deleted**
  from the working tree. Recovered from the /tmp backup (`diff -r` against it
  empty, `git diff -- amd` empty, `git fsck` clean). Never pass the real repo
  path. CI is not exposed to this: the installer copies the plugin into the
  Moodle tree, `.env` records that copy as `PLUGIN_DIR`, and a bare
  `moodle-plugin-ci grunt` runs against it (no `.git`).
  Same for any positional plugin path that has a `.git` (a shallow clone fails
  identically).
- **"Unable to find local grunt" was my path, not a missing install.** Run
  from outside the Moodle tree, grunt could not find `node_modules`. The bare
  command, against the installed copy, found it.
- A `sleep 6` after `docker start coursesync-ci-db` is not a readiness check;
  use `pg_isready` (Phase 54).
- No PyYAML here: validate YAML with `symfony/yaml` from
  `moodle-plugin-ci/vendor`.
- **A fresh install is a different test from an upgrade.** Every earlier local
  run used a Moodle that had been upgraded step by step; only a fresh
  `moodle-plugin-ci install` runs `install.xml` through XMLDB's checks.
- **The scratchpad is a 1.9 GB tmpfs.** The first rehearsal's Moodle tree
  (clone + node_modules + three test sites) filled it: `git clone` failed with
  "No space left on device" and looked like a plugin failure. Heavy
  rehearsals go on the real disk (here `~/ci-rehearsal`, deleted afterwards).
- **The local machine has no `mysql` client**, which runners have;
  `moodle-plugin-ci install --db-type mariadb` died with `exec: mysql: not
  found`. A three-line shim script that `docker exec`s the client inside the
  container, put first on PATH, was enough; no system package installed.
- **A stale monitor replays.** A `tail -F` on a path that is deleted and
  recreated re-emits the old file's lines as new events; do not read an old
  "install failed" as a new failure.
- **`moodle-plugin-ci behat` reruns failed scenarios twice** before reporting,
  so a Behat log holds three summaries. Read the first for what really failed.

## P55.4b The first real GitHub run (2026-10-04, run #1, commit 27259ba)

Pushed by the user. **All four jobs passed** (PHP 8.2 and 8.4 x PostgreSQL 15 and
MariaDB 10.11, 6.8 to 8.7 minutes each): every step succeeded, including the
rows the local rehearsal could not cover - **PHP 8.2** and a real x86 runner with
the Chrome Behat profile - and the "Allow the Behat site to sync from itself"
step. The two skipped steps (Behat faildump upload, cancelled-job marker) are the
failure-only ones. Caveat: "PHP Mess Detector" is `continue-on-error`, so its
success does not mean zero violations (85 in plugin code, 44 in tests; Phase 57).
Checked read-only through the public Actions API
(`/repos/<owner>/<repo>/actions/runs/<id>/jobs`); the `gh` CLI is not installed.

## P55.5 Not done

- (Changelog written in Phase 56.)
- Nothing pushed: `.github/` is untracked in the plugin repo.


---

# Phase 56 — `CHANGES.md`, and a numbering collision in this log

## P56.1 The changelog

New `CHANGES.md` at the plugin root (the name the Moodle plugin-release guidance
uses), newest first, Keep-a-Changelog sections. Reconstructed from git commit
dates and version bumps, the phase titles in this log, and the docs diffs of each
release commit; where git cannot say which release held what (v1.3.0-v1.4.1, the
first builds) it says so and points at phases 1-12. This session's work is under
**Unreleased (build 2026100401)**: the release string is still `v1.20.0-beta`,
because choosing the number is a release decision, not a changelog one.

Spot-checked against the commits before finishing: capabilities and
`get_grades` arrive in v1.18.0 (1794062), `get_quiz_attempts` and
`block_coursesync_attempt` in v1.19.0 (7f458f2), LTI/BigBlueButton/subsection
handlers in the v1.15.0 commit (308be42), SCORM/IMS in v1.13.0 (e2d8db0). Two
things were wrong and were corrected after cross-checking my own memory notes
(written at the time, so trusted over inference from git):
- **v1.14.0 existed** (LTI and BigBlueButton) but was never committed on its own;
  its content is in the v1.15.0 commit. I had written "there is no v1.14.0" and
  credited LTI/BBB to v1.15.0. Now: v1.14.0 = LTI + BBB, v1.15.0 = subsections.
- v1.16.0's "nothing to copy" message is not "nothing new": the sync page
  started always listing everything (a filter by `lastsync` had produced the
  message once all was copied), and already-copied activities became tickable.

## P56.2 This log has a hole, and I collided with it

Code comments and docs refer to phases 34-39 (grade sync), 35, 37, 40-44 (quiz
attempts), 41, 49-51 and 50 (matching existing activities) - the whole of
v1.18.0-v1.20.0 - but **this file has no entries between Phase 33 and mine**. I
had numbered this session's entries Phases 34-37, which collide with those
references (`db/upgrade.php` says "Phase 37: grade pulls..." and "Phase 41:
quiz attempts"). Renumbered to **52-55** (`P34.x` -> `P52.x`, and so on, with
the cross-references; phases 1-33 checked byte-identical before and after).
The highest phase referenced anywhere is 51, so 52 is the first free number; if
a phase 52+ exists outside this repo, expect another collision.

The missing entries (phases 34-51) are not reconstructed here: the changelog's
v1.18-v1.20 entries come from commits and docs, not from the phase log.

## P56.3 Traps hit

- **Phase numbers are an identifier, and other files cite them.** Grep the repo
  for `Phase N` before numbering a new one, not just the headings of this file.
- **Git history is not the release history.** A build (v1.14.0) can exist and be
  committed inside another release's commit, so "which version has X" cannot be
  read off version.php diffs alone; cross-check with notes written at the time.
- A changelog entry per release can look authoritative while resting on commit
  messages like "Bug fixes". Say what is inferred (v1.19.1's "bug fixes" line is
  generic on purpose).


---

# Phase 57 — full review pass: capability, privacy, string, security audits

Asked to run all the code-review and security checks again. Used the moodle-dev
skills (as the memory note says), inline, on the committed code (HEAD 27259ba,
working tree clean, identical to origin/main). Report only: **no file was
changed** except this log. GitHub run #1 for the same commit is green on all 4
jobs, which is where PHPUnit (457) and Behat (40/40) evidence comes from; they were
not re-run locally this time.

## P57.1 Results

- **Capabilities: clean.** 5 declared, all used (`sync` 20 places, `configure` 8,
  `exportgrades`, `pullgrades`, `addinstance` by the block framework). Nothing
  used-but-undeclared. One dynamic check (`activity_handler::check_permission`)
  checks core's own `mod/*:addinstance` capabilities on the destination course.
  Risk bitmasks right: `configure` RISK_CONFIG, `sync` XSS|DATALOSS,
  `exportgrades`/`pullgrades` PERSONAL. All 5 lang strings exist.
- **Privacy: green, with a yellow.** Provider has all 7 methods and 36 lang
  strings, none missing. Every user-identifying column (`userid`, x3 tables) is
  declared, exported and deleted on all three paths. Yellow: declared but not
  exported - `run.kind`, `grade.feedbackhash`, `grade.remotecmid`,
  `attempt.remotecmid`, `attempt.remoteattemptid` (bookkeeping, not personal);
  exported but not declared - `run.pulledcount`, `run.conflictcount`. Low.
  (Fixed in Phase 58.)
  The connection table holds no user data (a site token and mapping).
- **Strings: clean.** 148 literal keys used, all defined; 14 `moodle_exception`
  keys, all defined; the 32 dynamic `get_string` sites resolve (every key-like
  literal is defined; the only 3 hits were an array key, a web-service field and a
  DB column). No hard-coded user-facing text in PHP; no templates; `choose.js`
  holds no user-visible literals. Lang file sorted (0 of 342 out of order).
- **Security: no findings.**
  - Entry pages (5): `require_login` -> `require_capability` -> block-instance
    lookup bound to the course, in that order; `require_sesskey()` precedes every
    write; `preview`/`history` only read.
  - No `$_GET/$_POST/$_REQUEST/$_SERVER`, `eval`, raw curl, `file_get_contents` on a
    variable, `md5`, `print_error` or shell calls. `sha1` is a content fingerprint.
    4 `unserialize` calls, all `allowed_classes => false`. `fopen` path is
    `make_request_directory() . '/transfer'`.
  - SQL: 17 raw calls inspected, all placeholders; one (`gradebook.php:109`)
    interpolates fragments that come from core's `get_in_or_equal` /
    `get_enrolled_sql`.
  - Output: 7 unescaped-looking tag contents read; all ints, `get_string()`, or core
    grade formatting. Names `s()`, activity names `format_string()`, the remote site
    name `s()`.
  - Outbound: one choke point (`remote_client::call`): `check_and_pin`,
    `CURLOPT_RESOLVE` pinning, `ALLOW_REDIRECTS => false`, `VERIFY => true`,
    timeouts, token in the POST body only.
  - Secrets: token via `core\encryption`, only the last 4 characters kept; no
    token in any `debugging`/log/exception text.
  - External functions (7): all validate parameters/context, all registered in
    the service and its bundle; service is `restrictedusers` and disabled by
    default; `ping` and `get_course` check the capability with `has_capability()`
    (not `require_capability()`, which is why a grep for the latter shows 0), and
    `get_course` reports a refused course as "not found".
- **Preflight classes:** backup/restore N/A (no `backup/`; a restore needs the
  token re-entered, documented in INSTALL/PILOT_CHECKLIST), uninstall N/A (the
  plugin writes only its own tables and config), reset and user deletion handled
  (Phase 53), tests present (54 files), no `error_log`/TODO/placeholder holders.
- **Static gates now:** phplint, phpcs `--max-warnings 0`, savepoints exit 0.
- **phpmd: 85 violations in plugin code** (50 complexity/NPath/length, 16 unused
  parameters, 10 coupling/class size, 5 boolean flags, 4 too many parameters), 44
  in tests. Biggest: `activity_handler` 18 (the unused parameters are hook
  signatures subclasses override), `syncer` 12 (`run_locked` is 189 lines),
  `grade_pull` 9, `remote_client` 6, `quiz_handler` 6, `attempt_pull` 6. Non-fatal
  in the workflow (`continue-on-error`); maintainability, not correctness.

## P57.2 Not seen

Dependabot alerts, code scanning and secret scanning on GitHub: the fine-grained
token lacks the permissions, so the answers are "unknown", not "none". Check the
repo's Security tab, or add the read permissions to the token.

## P57.3 Traps hit

- **My own grep was the bug, three times**: a lang-key check with shell-quoted
  `$string[...]` printed 0 for strings that exist; a `require_capability`-only grep
  said `ping`/`get_course` check nothing (they use `has_capability`); an
  `allow_redirects` string grep missed `RequestOptions::ALLOW_REDIRECTS`. Every one
  was caught by reading the code. A zero from a grep is a question, not a result.
- **A truncated report read as the whole report** (phpmd: 2 violations vs 85).
  Count and categorise the full output before characterising it.


---

# Phase 58 — the privacy declarations and the export now match

The yellow from Phase 57 (P57.1): the metadata and the export had drifted apart.

## P58.1 Fix

- `classes/privacy/provider.php`: the run table now **declares** `pulledcount` and
  `conflictcount` (already exported), and its export includes `kind` (declared,
  not exported). The grade export adds `remoteactivity` (`remotecmid`) and
  `feedbackfingerprint` (`feedbackhash`); the attempt export adds `remotequiz`
  (`remotecmid`) and `remoteattempt` (`remoteattemptid`). All were declared but
  left out of the export; none is personal data in itself, but "declared" should
  mean "exported", and a person reading their own export should see all of it.
- Two new lang strings, `privacy:metadata:run:pulledcount` and `...:conflictcount`,
  inserted at their sorted positions (344 keys, 0 out of order).
- No schema change, so no version bump and no upgrade step; the release string is
  unchanged. `CHANGES.md` (Unreleased, Privacy) records it.

## P58.2 The guard test

`provider_test::test_the_export_matches_what_is_declared` maps, per table, each
declared field to the key that carries it in the export, then asserts the declared
fields equal the mapping's keys and the exported keys equal its values. Adding a
declaration or an export key on one side only now fails. `userid` is excluded: it
is who the export is for, not a field in it. **Proven able to fail:** against the
old provider from `HEAD` it is the one failing test (1 of 16); against the new one
all 16 pass.

## P58.3 Traps hit

- phpcs `LineLength.TooLong` (133 vs the 132 limit) on one assertion I wrote. The
  full PHPUnit run happened *before* that wrap and the gates after; the wrap
  changed formatting only, `php -l` and phpcs clean afterwards.
- A mechanical "declared vs exported" comparison needs the mapping: the export uses
  friendly keys (`gradeitem`, `timechangedonothersite`, `quiz`, `attempt`), so
  comparing column names to keys flags false drift. Keep the map in the test and
  make a missing mapping fail.

## P58.4 Tests

PHPUnit **458** tests, 2191 assertions, 1 skipped (was 457 / 2180). phplint,
phpcs `--max-warnings 0`, savepoints, validate and phpdoc (0 `Line` rows, database
up) all clean. Behat not re-run: no runtime code path changed, only the export
and metadata. `coursesync-ci-db` started and stopped again. Nothing committed.


---

# Phase 59 — splitting the seven long methods (phpmd)

Asked to refactor the long methods phpmd reports. **Scope, stated up front:** the
seven methods over phpmd's 100-line limit in plugin code. Left alone on purpose:
the upgrade function in `db/upgrade.php` (170 lines; upgrade steps are one linear
function by convention and splitting released steps adds risk for nothing), the
long test methods, and the class-level complexity findings. Pure extraction: no
logic change, public signatures unchanged, no test edited.

## P59.1 What was done

| Method | Lines | Extracted into |
| --- | --- | --- |
| `syncer::run_locked` | 189 | `sync_activity()` (the per-activity decisions), `open_connection()`, `subsections_first()` |
| `grade_pull::pull` | 133 | `bring_attempts()`, `usernames_in()`, `local_grade_items()`, `skip_items_not_on_source()` |
| `grade_pull::pull_item` | 120 | `existing_grades()`, `release_pulled_override()`, `classify_grade()` |
| `attempt_pull::pull_quiz` | 118 | `quiz_has_attempts_to_bring()`, `write_attempt()` |
| `quiz_handler::export_children` | 108 | `fixed_slot_child()`, `random_slot_child()` |
| `quiz_handler::create_from_remote_data` | 108 | `build_quiz_data()` |
| `remote_client::call` | 104 | `interpret_response()` |

phpmd, plugin code: **85 -> 74 violations**; long-method findings 8 -> 1 (the
excluded upgrade function). Cyclomatic complexity and NPath fell with them
(`pull_item` 31 -> 14 and 629,040 -> 868; `pull_quiz` 16 -> 13 and 3,900 -> 868;
`run_locked` 24 -> gone). One finding is genuinely new: `sync_activity()` has
complexity 15 / NPath 360 - the complexity moved out of `run_locked`, it was not
created. Not chased: the remaining complexity findings are a separate piece of
work.

## P59.2 Evidence

- **The block suite is unchanged**: 458 tests, **2191 assertions**, 1 skipped
  before and after - identical counts. No test file was touched.
- phplint, phpcs `--max-warnings 0`, savepoints, validate, phpdoc (0 `Line`
  rows, database up), lang order: all clean.
- **Behat 40/40 scenarios, 866/866 steps** locally (syncer drives nearly every
  browser flow, so unit tests alone were not enough).
- Each method was verified on its own before the next: sync, targeted tests,
  phpcs, and phpmd for that file with a before/after diff.

## P59.3 Traps hit

- **phpmd counts physical lines**, signature to closing brace, comments and blanks
  included (`pull_quiz` 178..295 = 118). So moving code *and its comments* is what
  shortens a method. `pull()` landed on exactly 100 and was still flagged: the
  limit is "100 or more". A second extraction (`skip_items_not_on_source`) fixed it.
- **The 10-parameter limit is real**: a naive extraction of `run_locked`'s loop body
  needed 10 parameters, which phpmd flags too. `sync_activity()` takes 9 by
  deriving `$blockinstanceid` from `$record->blockinstanceid` (the record is
  fetched `WHERE blockinstanceid = :param`, so they are identical by construction;
  commented in the method).
- **`attempt_pull` relies on late static binding**: `write_attempt()` still calls
  `static::create_attempt()`, and a test subclass overrides
  `next_attempt_number()` deeper in the chain. `self::` forwards the called class,
  so it still resolves; the clash test (`attemptskipbusy`) covers it and passed.
- **Unused `global $DB`**: after the grade loading moved out of `pull_item`, its
  `global $DB` would have been a new phpmd finding; removed.
- **A loose `--filter` runs core's tests too.** `quiz|qbank|...` matched 1,646
  tests, and two core tests failed (`mod_qbank restore_test`, `quiz_grading
  provider_test`). They pass alone, and the unchanged `HEAD` run still failed
  `quiz_grading`; the qbank restore test failed once and passed on rerun. Both
  are core, unrelated. Filter on the plugin's namespace (`block_coursesync`) for
  the block's own signal.
- **Counted wrongly before**: I earlier reported "two phpmd violations" from the
  first two blocks of a 42-file report (Phase 57). The baseline for this phase was
  counted from the full output: 85 in code, 44 in tests.
- My first `verify.sh` failed because `$S` was not defined inside the script
  (log paths became `/gates/...`): a script is not the shell that wrote it.

## P59.4 State

Nothing committed. `coursesync-ci-db`, the 8001 server and Selenium were started
for the runs and stopped again. A full local rehearsal against the GitHub workflow
was not repeated: the push will run it on 4 jobs.

# Phases 60-64 — importing assignment submissions (v1.21.0-beta)

Designed in `moodle-block_coursesync/docs/DESIGN_ASSIGN_SUBMISSIONS.md` (all six
open questions answered with the recommendation: latest attempt only, no drafts,
no team assignments, a separate pull button, grades left for later, course
`maxbytes` plus a per-run total). Built in one sitting, logged here by the five
phases the design named. Version 2026100501, release v1.21.0-beta.

## P60 Source side (switches, permissions, `get_submissions`, `get_submission_file`)

- `allowsubmissionexport` / `allowsubmissionpull`, capabilities
  `exportsubmissions` (no archetypes, `RISK_PERSONAL`) and `pullsubmissions`
  (editing teacher, manager). `local\submissions` holds what both ends share:
  the latest-submitted rule, the two file areas, the enabled plugins and the
  content fingerprint.
- `get_submission_file` is a new function, **not** an extension of
  `get_activity_file`: that one authorises "an area the handler declared", a
  promise about an activity, and a submission file belongs to one student.
- 32 new tests (18 + 14). Mutation checks on ten gates; nine failed the tests
  as they should. **The tenth (team gate in the file function) did not**: my team
  test used an assignment with no submission, so the call was refused for an
  unrelated reason. Fixed by giving the test a real file in an ordinary
  submission and flipping `teamsubmission` afterwards; mutation now caught.

## P61-P62 Destination: deciding, writing, files

- `submission_pull` (decides) and `local\submission_writer` (writes, in one
  transaction; files fetched to temp files first). Ledger table
  `block_coursesync_submission`, upgrade step 2026100501.
- **`(object) $by + [...]` is a TypeError**: the cast binds tighter than `+`, so
  it adds an array to an object. Wrote `(object) ($by + [...])`. Found by the
  first destination test run (16 of 38 failed on it).
- **A foreach variable shadowed a parameter**: adding `$kind` to
  `history::record_grade_pull()` collided with its own `foreach (... as $kind)`,
  so every grade pull was recorded as kind `submission`. Two existing tests caught
  it; renamed the parameter `$runkind`.
- **`get_max_upload_file_size()` was the wrong limit.** It folds in PHP's
  `upload_max_filesize`/`post_max_size`, which are about a browser's request. In
  the test run it silently capped files, and on a real site it would have refused
  files the source allowed. Now the site's and the course's `maxbytes` only.
- **`clean_param(PARAM_PATH)` mends rather than refuses**: `/../../` became `/`,
  and my "refuse unsafe paths" test failed because the answer was accepted.
  `submissions_result` now refuses any path, name or hash that cleaning changes.
- **`classify()` order mattered**: first version flagged a copy edited here on
  every pull even when the source had not changed. An unchanged source is now
  SAME before the "touched here" check.
- **`make_request_directory()` makes a new directory each call**, so holding
  several fetched files at once cannot collide on the name `transfer`.

## P63 UI and history

- `submissions.php` is a copy of the grades page's shape; the block offers
  **Pull submissions** only where `check_allowed()` passes. History gets
  `KIND_SUBMISSIONS` (`kind` is char(20); `submissions` fits) and a table.
- **My lang-string script destroyed multi-line strings.** I appended 58 strings and
  re-sorted by treating every `$string[` line as one string; three existing
  strings span lines, and their continuation lines ended up at the bottom of the
  file (parse error). The working tree had no other uncommitted changes, so I
  rebuilt from `git show HEAD:` with a regex that matches whole entries, and
  re-used the 58 new lines: `git diff --stat` 58 insertions, 0 deletions.
  *Rule: parse the real structure before rewriting a file; check `git status`
  first so a restore cannot lose someone's work.*

## P64 Privacy, reset, docs, tests

- Privacy provider (`TABLES` constant), `local\observer` (reset of
  `reset_assign_submissions`, user deletion), five docs and the design doc.
- Privacy export test maps each declared field to its export key, as before.
- **Fixtures vs the assign generator**: the generator's default
  `submissiondrafts` is 1, so a saved submission is a `draft`; fixtures set 0.
  And the online text plugin needs its editor in the data even for a
  files-only submission, or it raises deprecations and an error.
- **The fake source ran as whoever was pulling**, so a limited user's pull failed
  on the source's `exportsubmissions` check, which is not what happens between
  two sites. The test source now runs as admin and restores the puller.
- **Postgres advisory locks are re-entrant in one session**: the in-progress test
  switches to the file lock factory, as the grade pull test does.
- **Core gives `mod/assign:editothersubmission` to no role.** Behat's editing
  teacher could not see **Pull submissions** until the Background granted it.
  This is a real property of the design (documented in INSTALL, TEACHER_GUIDE,
  PILOT_CHECKLIST), not a test artefact.
- Behat step context: `$this->getDataGenerator()` does not exist there; use
  `testing_util::get_data_generator()`.
- `pkill -f "php -S ..."` killed my own shell (the pattern is in its own command
  line, exit 144). Use `pkill -f "[p]hp -S ..."`.
- `admin/cli/upgrade.php` says "Config table does not contain the version" on the
  CI install: it only has PHPUnit and Behat tables. `phpunit/cli/init.php` does
  the upgrade that matters, after the DB container has had time to start.

## P60-64 Evidence

- PHPUnit **531** tests, **2491** assertions, 1 skipped (was 458 / 2191): +73.
  New files: `get_submissions_test` (18), `get_submission_file_test` (14),
  `submission_pull_test` (38), plus privacy and observer tests.
- Mutation checks, ten gates: first run caught 9; after the fix all 10. Gates:
  existing work overwritable, SHA-1 check, export switch, export capability,
  student gate on the file function, drafts served, team gate on the file
  function, "deleted is not brought back", "changed here is kept", pull switch.
- Behat **43/43** scenarios, **958/958** steps (was 40 / 866); new feature
  `assignment_submission_pull.feature` (3 scenarios). First run failed three
  steps: the generator call and the capability above.
- phplint, phpcs `--max-warnings 0`, phpdoc (exit 0, no `Line` rows), validate,
  savepoints: clean. First phpcs run had 6 line-length warnings, fixed.
- phpmd (informational, exit 0): `submission_writer` clean after splitting
  `write()` (103 lines) into `save_row`/`save_files`/`save_record`;
  `pull_submission` went from 11 parameters to 5 with a per-run object. Left:
  `submission_pull` class complexity 57 (limit 50), coupling 16, `pull()`
  cyclomatic 12 / NPath 896 (the same shape as `grade_pull::pull`); the new
  test classes' method counts; `remote_client::get_submission_file` with 10
  parameters (as `get_activity_file` has 11).

## P60-64 State, and not done

- **Nothing committed.** Servers and Selenium started for Behat were stopped;
  `coursesync-ci-db` stopped.
- **Not run on the Docker sites A/B/C** (two real sites over HTTPS): everything
  above was on the CI site, whose "other site" is itself. A real two-site check
  is still worth doing before a pilot.
- Not done on purpose: marks/feedback (`assign_grades`), earlier attempts,
  drafts, team assignments, other submission plugins, submission statements.

## Phase 65 - Submission sync tried on the Docker sites (2026-10-10)

First real two-site run of v1.21.0-beta (2026100501): destination A
(`https://192.168.56.10:8443`, CLAUDEFRESH, block 10) pulling from source B
(`:8444`, REMOTE1) over HTTPS. Sites had been stopped for two weeks.

- **Start-up:** `docker compose up -d db-a db-b db-c`, then
  `up -d --force-recreate --no-deps web-a web-b` (the stale bind-mount trap),
  then `web-c`. `upgrade.php` on A and B registered the three new settings.
  Site C has no plugin and was only checked for HTTP 200.
- **Seed, B:** students student1-3 enrolled in REMOTE1; assignment `Pilot essay`
  (online text + file, not team); student1 submitted text + 5021-byte file,
  student2 text only, student3 a draft. `allowsubmissionexport` on;
  `exportsubmissions` + `exportgrades` granted to the `coursesyncservice` role.
- **Seed, A:** same three usernames enrolled; `teacher_csa` enrolled as editing
  teacher; `allowsubmissionpull` on; `mod/assign:editothersubmission` granted to
  `editingteacher` (core gives it to no role). Assignment copied by `syncer::run`.
- **Results:** preview = 2 add (draft not offered); run = 2 add, file arrived
  with the same SHA-1 as on B; second run = 2 same, no duplicates, ledger 2 rows;
  edit on B = update; edit on both = conflict (`subreasonchanged`), the local
  text kept; pull switch off = `errorsubmissionpulloff`; source switch off =
  `errorsubmissionexportoff`.
- **Traps:** `add_moduleinfo` needs `$mi->module` (module id) as well as
  `modulename`, else a NOT NULL violation on `course_modules.module`. CLI scripts
  that touch the token key must run as `www-data` (`docker exec -u www-data`);
  the first `syncer::run` ran as root, and the key stayed `www-data`-owned only
  because it already existed.
- **Not done:** the browser page `submissions.php` was not driven (no known
  teacher password); the engine calls are the same ones it makes. Marks/feedback,
  earlier attempts, drafts and team assignments remain out of scope.

## Phases 66-70 - Assignment marks and feedback sync (v1.22.0-beta, build 2026101001), 2026-10-10

Asked for as "next is marks and feedback sync". Two decisions asked of the user
first, both answered "recommended": **marks sync takes over from grade sync** for
assignments, and **mark + written comment** is the scope. Design:
`docs/DESIGN_ASSIGN_MARKS.md`.

**Why it exists.** Grade sync writes a gradebook override; the assignment's grader
screen does not see overrides, so after the submissions import it showed work as
ungraded beside a gradebook grade. This writes the real `assign_grades` row.

**What was built** (same shape as submissions, own switches `allowmarksexport` /
`allowmarkspull`, caps `exportmarks` (no role) / `pullmarks`, ledger
`block_coursesync_mark`, page `marks.php`, history kind `marks`):
- Source: `local\marks` (shared: which grade row counts, comment, fingerprint,
  scaling), `external\get_marks`, `external\get_mark_file` (separate from the
  submission file function: its gate is "a mark `get_marks` would describe").
- Destination: `marks_result`, `remote_client::get_marks/get_mark_file`,
  `marks_pull` (classify), `local\mark_writer`.
- Written through `assign::update_grade()` so the gradebook is pushed; the person
  pulling is the grader (a teacher on the other site is not a user here).
- Takes over from grade sync: after the grade is in, a grade-sync override that is
  still as written (`grade_pull::untouched()`, now public with `release()`) is
  removed; `grade_pull` skips students with a mark ledger row (`gradeskipmarks`).

**Traps found and how**
- `assign::get_user_grade($uid, true)` also creates a `new` submission row when
  there is none - that is what marking does, and the submissions pull already
  reuses such a row, so it was kept.
- `assign::grading_disabled()` is true for any *overridden* gradebook grade, so it
  cannot be the lock check (it would block the very grades we replace): the lock
  is read from `grade_item`/`grade_grade` directly.
- `update_grade()` only pushes to the gradebook for the latest attempt; the grade
  goes to the student's latest local attempt.
- The release of the grade-sync override must come **after** `update_grade()`:
  `set_overridden(false)` refreshes from the assignment, which must already hold it.
- `assign::add_attempt()` is protected; the test reopens an attempt by rows.
- The lang file's multi-line strings have blank lines inside them: a script that
  re-sorts the file must keep blank lines within a string (two were lost and caught
  by the diff showing deletions). Placeholders must be `{$a->x}`, not `{\$a->x}`.
- A Behat step regex over 132 characters is a phpcs warning; `.*?` groups shorten it.
- Moodle 5.x assignment page has a **Submissions** tab, not "View all submissions".
- `pkill -f "php -S ..."` inside a command that contains that text kills the
  shell itself (exit 144); use `pgrep -f "[p]hp -S ..." | xargs kill`.

**Evidence**
- PHPUnit **568** tests, **2703** assertions, 1 skipped (was 531 / 2491): +37
  (`external/get_marks_test` 14, `marks_pull_test` 22, privacy +1, observer extended).
- Behat **46/46** scenarios, **1052/1052** steps (was 43 / 958): new feature
  `assignment_marks_pull.feature` (3 scenarios).
- Mutation checks, 20 gates: first run caught 18 of 20 real ones (one "survivor" was
  an equivalent mutation); the other two were real gaps, closed by
  `test_no_files_where_comments_are_off` and
  `test_a_comment_only_mark_here_is_in_the_way`, then caught. Gates: changed-here
  kept, existing not overwritten, removed not brought back, workflow release gate,
  student gate on the file function, comments-off gate on the file function, both
  switches, both permissions, gradebook lock, override release only if untouched,
  grade-sync skip, scaling, comments-off-locally skip, placeholder rows, team reason,
  grader recorded, comment-only mark counts as a mark.
- phplint, phpcs `--max-warnings 0` (first run: 9 long-line warnings + 1 blank-line
  error in new code, fixed), phpdoc (0 `Line` rows), validate, savepoints: clean.
- **Real two-site run on the Docker sites** (A pulling from B, over HTTPS): grade
  sync first wrote overrides for student1/2; marks preview = 2 add + 2 "override
  removed"; run wrote `assign_grades` 85/62 with the comments, the 3020-byte comment
  file arrived with B's SHA-1, gradebook finalgrade 85/62 with `overridden = 0` and
  the grade-sync ledger empty; second run = 2 same; grade sync afterwards =
  `gradeskipmarks` for both; B edit = update (85 -> 90 and the comment), B edit + A
  edit = conflict, A's text and 66 kept; source switch off = `errormarksexportoff`;
  pull switch off = `errormarkspulloff`. Containers stopped afterwards.

**State, and not done**
- Committed? See git log; **not pushed** unless the user says so.
- Not done on purpose: other feedback plugins and feedback files, rubric detail,
  earlier attempts, team assignments, scales, per-assignment selection.
- The `marks.php` page was driven by Behat (CI site), not by a browser on the Docker
  sites; the Docker run used the engine from the CLI as `teacher_csa`.
- phpmd not run this time; `marks_pull` is smaller than `submission_pull`.
- The release zip was not rebuilt.

## Phase 71 - Choose which assignments a submissions or marks pull covers (v1.23.0-beta, build 2026101002), 2026-10-10

Recommended by me and chosen by the user ("do the assignment selection"). A pull used to
cover every copied assignment in one go; marks pulls write grades, so a teacher needs to
be able to hold one back.

**What was built.** `preview()`/`run()` of `submission_pull` and `marks_pull` take an
optional `?array $only` of source cmids; `pull()` narrows the copies with
`array_intersect_key()` before asking the source (so the source is asked only about the
ticked ones). The preview pages put the table inside the form with a tick box per
assignment (ticked where something would be written); the button is **Pull the ticked
assignments**; ticking nothing says so and runs nothing (so no history row). A selection
can only narrow: an unknown id matches nothing. No schema change, version bumped only.

**Traps**
- `marks.php` called `marks_pull::local_copies()`, which does not exist; the helper lives
  in `submission_pull` (both pulls copy only assignments).
- Behat's field locator did not find a checkbox that only had `aria-label`; a real
  `<label for>` (visually hidden) is found. Moodle has no `I uncheck` step: use
  `I set the field "..." to ""`. An undefined step makes behat stop and wait for
  interactive input with stdin attached: run it with `< /dev/null` and `timeout`.
- Making the button label count-free meant editing the old scenarios (`Pull the
  submissions (1)` etc.). A second assignment in the Background changes the expected
  counts in the existing submission scenario (Sam now has two submissions).
- `pgrep -f "[v]endor/bin/behat"` in a command that also contains `vendor/bin/behat`
  kills the shell (exit 144) - separate the kill from the run.

**Evidence.** PHPUnit **574** tests, **2733** assertions, 1 skipped (was 568 / 2703);
Behat **48/48** scenarios, **1121/1121** steps (was 46 / 1052); phplint, phpcs
`--max-warnings 0`, phpdoc (0 `Line` rows), validate, savepoints clean. Mutation checks
(4, all caught): narrowing removed in each engine, empty-selection-means-everything,
`run()` ignoring `only`.

**Not done.** Selection on grade sync (it covers every activity type and has its own
page); a combined "pull submissions then marks" action; not tried by hand on the Docker
sites (the engine is covered by the tests that drive the real source functions, and the
page by Behat). Committed? See git log. The v1.22.0 zip does not contain this; no new zip
was built.

## Phase 72 - Clean question XML from the other site (v1.23.1-beta)

**Trigger:** an automated review said `sync_question_bank_questions()` stored
the question XML fragment unchecked. SECURITY.md says every remote field is
cleaned in `activity_payload`; `child_field('xml')` returns the raw string, so
questions were the one path around that rule.

**Fix:** `local/question_cleaner` walks the question `qformat_xml` returns and
cleans every text that has a format (arrays with text+format, and strings next
to a `<name>format` sibling) with `activity_payload::clean_html()`; the name
goes through PARAM_TEXT. Called once, just before `save_question()`.

**Proof:** a round-trip test plants `<script>` and `onerror` in question text,
general feedback, option feedback, answers and a hint. With the call removed
the script is stored verbatim (mutation check), so the gap was real, not
theoretical. 575 PHPUnit tests, all plugin-ci gates clean.

**Traps:** the CI Postgres container (`coursesync-ci-db`) was stopped, so
PHPUnit failed with "Connection refused" until `docker start`. The table is
`qtype_multichoice_options.questionid`, not `question`. Questions already
copied are not rewritten. Cleaning cannot be done in `from_response`: the XML
is only parseable by the importer, so cleaning has to follow the parse.

## Phase 73 - Assignment selection tried on the Docker sites (v1.23.1-beta), 2026-10-10

Closes the "not tried by hand" item of Phase 71. Destination A (block 10, CLAUDEFRESH),
source B (REMOTE1), both on v1.23.1-beta (build 2026101003); `up -d db-a db-b web-a web-b`
found the bind mounts live this time (no force-recreate needed), `upgrade.php` was a no-op.

- **Seed, B:** second assignment `Pilot essay 2` (cmid 40, online text) with a submission
  by student2. `add_moduleinfo` also needs `requireallteammemberssubmit`, `blindmarking`
  and the other NOT NULL assign columns when no form supplies them; the failed attempt
  rolled back cleanly.
- **Results (engine calls, as `teacher_csa`):** `syncer::run(..., only=[40])` copied only
  the new assignment (A cmid 67). Submission preview `only=[37]` = 2 entries (same,
  conflict), `only=[40]` = 1 (same -> add on the real run), `only=[]` of an unknown id
  = 0, no selection = 3. `run(only=[40])` added exactly one ledger row (remotecmid 40) and
  left 37's rows and the kept local text alone. Marks preview narrows the same way
  (`[37]` = 2, `[40]` = 0 because nothing is marked there).
- **Traps:** the result object's rows are `->entries`, not `->items`; the ledger column is
  `remotecmid`, not `remoteassignid`. Mail from the seed script logs noreply warnings
  (harmless on the test sites).
- **Not done:** the browser page's tick boxes (covered by Behat 48/48, not driven by hand);
  marks `run()` with a selection (only the preview was run, to avoid altering the
  student2 conflict). The v1.23.1 zip was checked against `git archive HEAD`: identical,
  so no rebuild. Origin/main was already level with HEAD.

## Phase 74 - Bad marks from the other site (v1.23.2-beta, build 2026101004), 2026-10-10

**Trigger:** the `moodle-reviewer` pass before release (H1, M1). Both checked against the
code before fixing; H1 was reproduced by a test failing with `DivisionByZeroError`.

**H1.** `marks::convert()` divides by the source's maximum; `marks_result` let that be 0
(`max(0.0, ...)`), and `1e999` is numeric, so it became INF. `DivisionByZeroError` is not a
`moodle_exception`, so nothing caught it: the page died, no history row. **Fix:** a
`grademax` that is not finite or is negative makes the whole answer `errorbadresponse`; a
mark that is not finite is refused the same way; a zero maximum with no reason skips the
assignment (`markreasonbadmax`, checked in `assignment_problem()`).

**M1.** After scaling, nothing checked the mark against this assignment's maximum. **Fix:**
below zero or above `grade` here (plus half the rounding step) is skipped,
`markreasonoutofrange`; comment-only marks are unaffected.

**Traps**
- A zero maximum is legitimate in a *parsed* answer (a source with no grade says why
  instead), so the parser rejects only non-finite or negative; the pull refuses to scale
  by zero. Rejecting zero in the parser would have failed whole answers over one assignment.
- JSON cannot carry INF, so the test sends the string `'1e999'`, which `is_numeric()` accepts.
- Lang strings were added, so the build was bumped (no schema change).

**Evidence.** PHPUnit **578** tests, 2798 assertions, 1 skipped (was 575); marks_pull_test
28/28. Mutation checks, all caught: guard removed (Error: the division by zero), range check
removed, finite checks removed (two tests). phplint, phpcs `--max-warnings 0`, phpdoc
(0 `Line` rows), validate, savepoints clean. Not tried on the Docker sites or by Behat.

**Not done (from the same review):** M2 files deleted before the database write on an update,
M3 remote online text and comments not cleaned, M4 two `latest` attempts after a reopen, M5
per-module capability check and idnumber targeting, L1-L7.

## Phase 75 - Clean online text and feedback comments from the other site (v1.23.3-beta, build 2026101005), 2026-10-10

**Trigger:** reviewer finding M3, checked in the code: `submissions_result` and
`marks_result` cast `onlinetext` / `comment` to a string and nothing cleaned them before
`submission_writer` / `mark_writer` stored them. mod_assign cleans on output, so this is
defence in depth (exports, plagiarism plugins, raw reads), but it broke the rule in SECURITY.md.

**Fix:** both parsers call `activity_payload::clean_html()` with the text's own format.

**The trap the reviewer flagged, and how it plays out.** Three fingerprints exist: the
source's (of its raw text), the ledger's copy of that (source vs source, to see the source
changed), and the local one (of what is stored here). Only one comparison mixed them:
`submission_pull::classify()` asked "is the work already here the same as the source's?" by
comparing the local fingerprint with the *source's* - which is of the uncleaned text, so any
text that cleaning changes would have turned identical work into a conflict. It now works the
fingerprint out from the cleaned text it holds, as `marks_pull` already did. The ledger
comparison needs no change.

**Test traps.** The first "same after cleaning" test passed with the fix reverted: it left the
source's fingerprint alone, so both comparisons agreed. A source that sends script has a
fingerprint of the script-including text; the test now sets one (`sha1('with the script')`).
Only a test with that mismatch can tell the two comparisons apart.

**Not covered.** FORMAT_MARKDOWN text is cleaned like the rest (`clean_text` skips the purifier
when there is no `<`, `>` or `&`), so a `[x](javascript:...)` link would be stored; assign
renders markdown through `format_text`, which cleans the converted HTML, so it is not live
there. Work already pulled is not rewritten.

**Evidence.** submission_pull_test 43/43, marks_pull_test 29/29; three mutations, all caught
(each parser's cleaning removed; `classify()` back on the source's fingerprint).

## Phase 76 - Reopened attempts, and a review finding that did not hold (v1.23.4-beta, build 2026101006), 2026-10-10

**M4 (fixed).** `submission_pull::local_submission()` picks the highest submitted/draft
attempt; after a teacher reopens the assignment, attempt 0 has `latest = 0` and attempt 1 is
`reopened` with `latest = 1`. If the source then changed, `classify()` saw the ledger match and
an untouched fingerprint, returned UPDATE, and `save_row()` set `latest = 1` on attempt 0:
two latest rows. **Fix:** `classify()` reports CONFLICT (`subreasonchanged`) when the local row
is not `latest`, so only a row that is already the latest ever reaches an update. I first also
stopped `save_row()` setting `latest` on updates, then reverted that: after the classify change
no row that is not already latest can reach it, so it could not be tested and changed nothing.

**M2 (not a defect, tests kept as guards).** The finding said a failed update deletes the old
files and the rollback cannot bring them back. Reproduced: a write with one good and one missing
file path, on an update. The old file is still readable afterwards, in both the submission and
the marks writer. `stored_file::delete()` moves unreferenced content to the trash and the file
store recovers it on read (core's own comment: "we can still recover the file from trash"), and
the `files` rows roll back with the transaction. No code change. The two tests stay: with the
rollback replaced by a rethrow, both fail, so they guard the rollback.

**Test traps**
- Moodle's PHPUnit wraps each test in an outer transaction, so a writer's own transaction is
  nested and its rollback is only a mark: nothing is undone and a test of a failed write sees
  half-written state. Call `$this->preventResetByRollback()` first. My first run of the M2 test
  "failed" for exactly this reason, which looked like the reviewer being right.
- `text_here()` / `row()` read the latest row, so after a reopen they read the empty new attempt.

**Evidence.** submission_pull_test 45/45, marks_pull_test 30/30; mutations caught: the latest
check removed (M4), the rollback replaced by a rethrow (M2, both writers).

**Not done (same review):** M5 per-module capability check and idnumber targeting, L1-L7.

## Phase 77 - Permissions on the assignment itself (v1.23.5-beta, build 2026101007), 2026-10-10

**M5 (fixed, first half).** `check_allowed()` in both pulls used `has_all_capabilities()` on the
*course* context, so a prohibit or role override on one assignment was ignored: the pull could
still write submissions or marks into it. **Fix:** after the teacher's selection narrows the
copies, each remaining assignment is checked in its own module context
(`submission_pull::refused_by_permission()`, needs `mod/assign:grade` + `editothersubmission`
for submissions, `grade` for marks). A refused one gets a skipped entry
(`subreasonnomodulepermission`), is taken out of `$copies` *before* the source is asked (the test
checks the ids sent), and the rest of the pull continues. The block's own capabilities stay
course-level: they belong to the block, not the assignment.

**M5 (second half, not changed).** Copies are found by the teacher-editable idnumber
`coursesync-<cmid>`, so a teacher could point a local assignment at another remote cmid. It
gives nothing beyond what the legitimate pull gives them (same mapped source course, same
students, same permissions, now checked per assignment), and the idnumber is the design's
identity, so it is documented in SECURITY.md rather than redesigned. Duplicate idnumbers are
not detected (Moodle's form warns).

**Traps.** The test uses an editing teacher (an admin passes every capability check, so a
prohibit would show nothing) and needs `editothersubmission` granted to the role, as core
gives it to none. A first draft put a submission-kind entry into the marks result by sharing
one entry helper; each pull builds its own entry, the shared helper only says who is refused.

**Evidence.** submission_pull_test 46/46, marks_pull_test 31/31; both mutations caught (refusal
loop disabled in each pull).

**Not done:** L1-L7 from the review (allow-list of source `reason` values, download size by bytes
received, marks-to-attempt note, privacy wording for marks, tests incl. `question_cleaner`).

## Phase 78 - The low items from the review (L1-L7) (v1.23.6-beta, build 2026101008), 2026-10-10

Each checked against the code first. Fixed: L1, L2, L4, L6, L7. Documented only: L3, L5.

- **L1 (fixed).** A remote `reason` went through `PARAM_ALPHA` and into `'subreason' . $reason` as a
  language string key, so any word showed `[[subreasonxyz]]` and a debugging notice.
  `known_reason()` in both result classes keeps only the values the source can send (`REASONS`)
  and maps anything else to `unknown`, with `subreasonunknown` / `markreasonunknown`.
- **L2 (fixed).** `file_sync::download()` takes a `$maxbytes` and stops with `errorfiletoobig` once
  more has arrived than the source said (the writers pass the file's `filesize`). The budget and
  the course's limits only ever saw the claimed size. A failed transfer now deletes its partial
  file at once. `filesize` is a required field of both responses, so a genuine source always sends it.
- **L3 (documented).** Marks go to the student's latest attempt here whatever attempt the source
  gave. Skipping on a mismatch would block every mark on an assignment reopened on the source,
  because a submission pull always writes attempt 0 here. Written into DESIGN_ASSIGN_MARKS.md
  (which also still listed per-assignment selection as not done; corrected).
- **L4 (fixed).** `get_submission_file` served any file in the online-text area of the latest
  submitted attempt, though `get_submissions` describes those files only while the text is not
  empty. It now serves only files the submission is described as holding (`submissions::content()`).
- **L5 (no change).** `LOCK_LIFETIME` is 3600 s; a pull moves at most 512 MiB (`RUN_BYTES`), about nine
  minutes at 1 MB/s, and PHP's execution limit ends a web request before that matters. Not a risk
  worth code.
- **L6 (fixed).** The privacy descriptions said grades, attempts and submissions; marks are now named
  in `privacy:metadata:sourcesite`, `:username` and `:othersite`. Strings only.
- **L7 (fixed).** Tests added: hostile and unknown reasons (both pulls), an over-long transfer, the
  emptied-online-text file, and a unit test for `question_cleaner` (it had none). Hostile
  `grademax`, reopened attempts and failed updates were added in Phases 74-76.

**Mutation checks (all caught):** each result class's allow-list, the size limit, the described-file
check, and the cleaner's walk (two tests).

**Not covered.** The reviewer's remark that `question_cleaner` treats formatted strings whose format
key is not `<key>format` as plain data: none of the question types we copy use another scheme, but
a new type should be checked against it.

## Phase 79 - Manual grade items in grade sync (v1.24.0-beta, build 2026101501), 2026-10-15

A teacher noticed grade sync pulled nothing for items added by hand in the source gradebook.

- **Cause.** `get_grades` and `grade_pull` were keyed by course module id: the source looked up
  `itemtype = 'mod'` items for the cmids asked about, and the destination only asked about copies.
  A manual item (`itemtype = 'manual'`) has no cm, so there was nothing to ask about.
- **Fix.** cmid 0 among the requested ids (`get_grades::MANUAL`) now means "also the manual items".
  A sentinel rather than a new parameter so an older source still answers (it drops an id that is
  not an activity) instead of rejecting an unknown parameter. The response gains `itemid` and
  `itemname` (both optional, so older destinations are unaffected). `remote_client` sends the 0 once.
- **Pairing.** Destination items are found by idnumber `coursesync-manual-<source item id>`; if missing
  an unsaved `grade_item` stands in (so the preview creates nothing) and is inserted just before the
  first write. Scales are matched by items against site/course scales; no match skips, never creates one.
- **Traps.** `grade_pull::pull()` returned early with no copies, which would have hidden manual
  items in a course with none copied; `by_activity()` keyed on cmid, so every manual item (cmid 0)
  would have merged into one line - entries now carry `remoteitemid`; `existing_grades()` and
  the results page's `showgrade` both assumed a saved grade item. A batching test caught a first
  attempt that chunked by `MAX_CMIDS - 1` and changed batch sizes with no manual items.
- **Not done.** Pairing with a pre-existing manual item by name; deleting a created item when it
  disappears from the source; trying it on a real 5.1.8 site.

**Evidence.** Full suite 600 tests, OK (1 skipped, as before); phpcs clean.
**Docker A/B (2026-10-15).** Upgraded both to build 2026101501. Three manual items made on B's REMOTE1
(two point items on different maximums, one scale item) and pulled into A's CLAUDEFRESH: the preview
created nothing; the run created all three with matching ranges/scale, grades and feedback; a repeat
was all "same"; a source change was an "update"; a grade changed on A was a "conflict" and kept;
an item renamed on A was still found. Test items and grades are left on both sites. Grade pulls
by a CLI script, not the browser page.

## Phase 80 - Hostile ranges on manual items (v1.24.1-beta, build 2026101502), 2026-10-15

The release preflight and security audit of v1.24.0 found one real gap: a manual item's range and name
from the source went straight into a new grade item, unchecked.

- **Fix.** `grade_pull::range_fits()` skips a points item whose bounds are not finite, exceed
  `MAX_BOUND` (99999.99999, the numeric(10,5) limit) or whose top is not above its bottom, with the
  existing `gradeskiprange`. It runs before the item is looked up, so it also protects conversion for
  items already here. The name is cut to 255 characters with `core_text::substr`.
- **Proof.** With the check and the cut disabled, 4 of the 15 manual tests fail (three with the database
  exception the finding predicted), so the finding was real, not theoretical.
- **Test traps.** JSON cannot carry INF or NAN, so the mock source failed with `errornotmoodle` before
  reaching the code; a real source sends `1e999` as digits, which PHP reads as INF, so that is what the
  test sends. `@dataProvider` is deprecated in PHPUnit 11: use the `DataProvider` attribute.
- **Not done.** Same check for the scale item's items; the grade ranges of ordinary activity items are
  still compared rather than bounded (they are never written into a new item).

**Added to v1.24.1 (same day): category name and description.** An automated review flagged
`sync_question_bank_categories()` saving a category's `name`, `info` and `infoformat` raw. Every other
child field is cleaned where it is used; these two were missed, and `question_cleaner` only covers questions.
Checked first, not assumed: `clean_text('[x](javascript:alert(1))', FORMAT_MARKDOWN)` returns it unchanged and
it renders as a live `javascript:` link, so cleaning by format alone is not enough. Fix: name through
`PARAM_TEXT` cut to 255; Markdown converted with `markdown_to_html()` and stored as HTML; then `clean_html()`;
format through `clean_format()` (made public). A test with all three cases fails without the fix.
**Not done:** the same Markdown gap exists in `activity_payload::clean_html()` for every other Markdown
field (activity intros, page content, and the like), which this does not touch. The test traps: `FORMAT_*`
are strings, so `assertContains` needs casts.

## Phase 81 - The Markdown gap, everywhere (v1.24.2-beta, build 2026101503), 2026-10-15

Phase 80 fixed it for question categories and left the rest: `activity_payload::clean_html()` calls
`clean_text()`, which returns Markdown without `<`, `>` or `&` unchanged, so `[x](javascript:alert(1))`
survives and renders as a live link wherever core shows stored text without cleaning (question text,
category descriptions).

- **Fix.** New `activity_payload::clean_formatted($text, $format)` returns `[text, format]`: Markdown goes
  through `markdown_to_html()` and comes back as FORMAT_HTML, everything else is cleaned as before and its
  format clamped. Because the format has to be stored with the text, each site that stored text and format
  separately changed: the intro (constructor), `question_cleaner` (both shapes: array and string-next-to-format),
  the category insert, book chapters, quiz overall feedback, lesson pages and answers, page, assign,
  workshop and feedback settings, and the marks and submissions results. Helpers `child_formatted()` and
  `setting_formatted()` sit beside `child_html()` and `setting_html()`, which stay for fixed-HTML fields.
- **Not changed on purpose.** Fields whose format is fixed to HTML (data and workshop dimensions, feedback
  presentations) keep `child_html()`. Wiki's own `defaultformat` is a wiki setting, not a text format.
- **Side effect.** Markdown pulled across is stored as HTML, so it is edited in the HTML editor afterwards.
  A submission or mark comment pulled before this change as Markdown is compared by fingerprint with what is
  pulled now (HTML), so it can show once as changed on the first pull after the upgrade. Not checked on Docker.
- **Proof.** With the conversion disabled, 4 tests fail; the payload, cleaner and category tests cover a
  description, a setting, a child record and a question.

**Added to v1.24.2 (same day): fail closed on an unresolvable name.** An automated review pointed at
`remote_url::check_and_pin()` returning "nothing to pin, no error" when `resolve()` found no address. That
skipped the check and the CURLOPT_RESOLVE pin, so curl's own later lookup was unchecked (rebinding with a
first lookup that fails). Real: fixed to return `errorurlunresolvable` (an existing string) at request time
only; `validate()` at save time stays lenient on purpose. Moodle's `curl_security_helper` is a second layer
but does its own lookup, so it does not make this one redundant.
**Trap.** About 60 tests failed at once: they talk to fake `*.example.edu` hosts through a mock client and
relied on the old pass-through. Fixed with a PHPUnit-only branch in `resolve()` mapping `example.edu` names
to the RFC 5737 address 203.0.113.10 (the stand-in the tests already use), not by turning the SSRF checks
off in each test. A resolvable name is now also pinned in those tests; none depended on it not being.
**Effect.** A DNS outage at the moment of a request now reads "address could not be looked up" instead of
"could not be reached".

**Docker A/B (2026-10-15), v1.24.2.** Both upgraded to build 2026101503. A page made on B with a Markdown
description and Markdown body, each holding a `javascript:` link, was synced into A's CLAUDEFRESH: it arrived
as HTML with both formats set to HTML, the links stripped to bare `<a>` and the bold kept. With the private-
address override switched off inside the script: an unresolvable name was refused as "could not be looked up",
`web-b` and the IP were refused as private, and `example.org` came back pinned to the address that was checked.
The grade pull preview still ran as before (7 entries: 4 same, 1 conflict from the earlier test, 2 skipped).
Test page "Markdown probe" (cmid 41 on B, 68 on A) is left on both sites. Run by CLI script, not the browser.

## Phase 82 - Button order, title-case labels, and the run history's privacy columns (v1.24.3-beta, build 2026101504), 2026-10-15

**Buttons.** `mapping_summary()` in `block_coursesync.php` now builds them in the order Check Now, See Changes,
Pull Submissions, Pull Marks and Feedback, Pull Grades, View sync history, Manage the Connections (the last one
is added by `connection_summary()`). View sync history was not in the user's list, so it sits just above Manage.
Labels were changed to title case in the lang file (`syncnow`, `previewchanges`, `submissionspull`, `markspull`,
`gradespull`, `setupmanage`).
**Trap.** Behat's `I should see` and `I follow` are case-sensitive, so five features that quote these labels had
to change with the strings. "Pull grades and attempts" (the button on the grades page) and the grades page title
share the old wording but are different strings; they were left alone. No scenario asserts the order of the buttons.
**Behat.** First attempt stopped with "Your behat test site is outdated" because the plugin had been re-synced
into the CI install; `admin/tool/behat/cli/init.php` fixed it. Then 48 scenarios, 1,121 steps, all passed.

**Privacy audit.** `block_coursesync_run` had six columns in `install.xml` that the provider neither declared nor
exported: `skippedcount`, `failedcount`, `others`, `errorkey`, `since`, `lastsyncmoved`. Declared, given strings,
and exported (`others` decoded like `pulled`; `since` as a date; `lastsyncmoved` as yes/no).
**Trap.** `test_the_export_matches_what_is_declared` compares the declared fields with the exported keys, so it
had to be changed in the same step; it would fail if only one side were fixed. The privacy test file: 18 tests
passed. phpcs was not run (no binary in the CI install's vendor/bin).
**Audits with nothing to fix.** Security audit, release preflight and string check found no defects. Notes from
them: no `db/uninstall.php` on purpose (pulled data is real course data); web-service API descriptions are
English literals, as in core.

## Phase 83 - Pull Grades heading and the copyright holder (v1.24.4-beta, build 2026101505), 2026-10-15

`gradestitle` ('Pull Grades') is the page title, breadcrumb and heading of grades.php; it now matches the button.
"Pull grades and attempts (N)" was left as it was. The 90-odd file headers said `@copyright 2026 Course Sync project`
(a placeholder, flagged by the release preflight); all now say `2026 Bill White`, including `amd/src/choose.js`
and its `amd/build` output.
**Trap.** `amd/build/choose.min.js` and its `.map` carry the header too, and CI rebuilds them and compares, so
source and build had to change together (a sed over every file that held the text). `git grep` finds the lot, which
a search of only `*.php` would not. The audit's "subreasonnoplugins / subreasonnotassign look unused" was a false
alarm: `submission_pull.php` builds the key as `'subreason' . $item->reason`, so they are used.


## Phase 84 - Checking that manual grade items pull (no code change), 2026-10-15

A tester reported manual items were not pulled by Pull Grades. Checked on Docker A/B, both at build 2026101505
(v1.24.4-beta), by CLI script calling `grade_pull::preview()` / `run()` as admin (not through the browser page).
- **Works.** On B's REMOTE1, a new manual item in its own category with one student graded and feedback came
  across to A's CLAUDEFRESH: preview "add" and created nothing, the run created the item (idnumber
  `coursesync-manual-21`, range 100) and wrote 77 with the feedback. The three earlier items still read "same"/"conflict".
- **Silent cases, all by design but easy to read as "not pulled".** (1) A manual item nobody has graded yet sends no
  grades, and `pull_manual_items()` skips an item with no grades, so it is not listed and not created. (2) A destination
  course with no gradable students returns early with success and no entries (CLAUDEBTNS on A: no students). (3) A source
  running before v1.24.0 ignores the manual-items request and answers with activity grades only; nothing says so.
  (4) A manual item already here is not paired by name; only `coursesync-manual-<id>` items are.
- **Resolved.** The tester's site was running an older version than v1.24.0; with the current version it works. Nothing in
  the plugin told them: a source that is too old looks the same as a course with no manual items (a possible improvement:
  have ping report the plugin version and say so).
Test items "Verify empty" and "Verify in category" are left on B (and the second on A).

## Phase 85 - Pull Grades says when the source is too old for manual items (v1.24.5-beta, build 2026101506), 2026-10-15

Follows Phase 84: a tester saw no manual items because their source ran a build before v1.24.0, and nothing said so.
`grade_pull::pull()` now, only when no manual item came back, calls `remote_client::ping()` and adds the note
`manualunavailable` if the source's `pluginversion` is below `MANUAL_MIN_VERSION` (2026101501). Ping already
returned `pluginversion`; a source too old to report one reads as 0 and is also noted. A failed ping adds nothing.
The note is shown by grades.php's existing notes loop (the same one that carries `attemptsunavailable`), which runs
before the "nothing to pull" message, so it appears when there are no entries too.
**Trap.** Every fake source in grade_pull_test.php records its calls and several tests count them, so the new ping
broke `test_a_source_that_does_not_know_the_student_list` (3 calls, not 2). Pings are answered separately and not
recorded, in `source()` and in that test's own mock; `$pingbody` defaults to a current source so the other tests
are unchanged. Proof: with the version comparison disabled, the two "noted" tests fail and nothing else.
**Evidence.** Full suite 618 tests, OK (same 9 warnings and 1 skip as before). phpcs not run: no codechecker in
the local CI install, so CI is the first run of it. Not tried on Docker A/B (both sources are current, so the note
would not show); the note only shows against a source older than v1.24.0.


## Phase 86 - Moodle 5.0 to 5.3 (v1.24.5-beta, build 2026101506), 2026-10-15

The plugin was declared for 5.1 only. Three new Docker sites were added to the compose project
(`web-d` 5.0 on 8446 with PHP 8.2, `web-e` 5.2 on 8447 and `web-f` 5.3 on 8448 with PHP 8.3, each with
its own Postgres and PHPUnit data, checkouts in `moodle5.0`, `moodle5.2`, `moodle5.3`), and
`requires`/`supported` widened to 2025041400 / [500, 503].

**What the first PHPUnit run found** (618 tests; 5.0 was clean, 5.2 and 5.3 had 4 errors and 19 failures, identical on both):

- `ASSIGN_ATTEMPT_REOPEN_METHOD_NONE` no longer exists in 5.2. Four assign tests died with "Undefined constant".
  Fixed by taking the constant only when defined, and mapping an unknown method to "manual" otherwise.
- 5.2 reports a random quiz slot with `qtype` null and `->random` true; 5.0 and 5.1 say `'random'`. Every attempt
  test failed with `attemptskipchanged` because slot 4 (the random one) never matched. Nothing in the error pointed
  at it: finding it took logging both slot structures from inside `quiz_problem()`. The export side had the same
  bug, so a 5.2 source would have sent an empty type to any destination. `attempt_pull::slot_qtype()` now serves both.
- `course_delete_module()` and `moveto_module()` log a deprecation on 5.2+ (15 PHPUnit notices). They are called from
  production code, not just tests, so they go through `local\course_modules`, guarded by
  `method_exists(cmactions::class, 'move_before')`. After that every site reports the same 2 notices.

**Trap:** the green 5.0 run said nothing about 5.2. The `(string) $slot->qtype` cast hid the null.

**Live check.** `make_source.php` builds a COMPATSRC course (page, forum, assign, label, quiz with two questions and a
random slot) and a sync token; `pull_from.php` pulls it into a new course. All 12 pairs of 5.0 / 5.1 / 5.2 / 5.3 as
source and destination (same version excluded) created 5 activities, no failures, 3 quiz slots with marks 2, 3, 1.
Traps on the way: a peer on another port needs `curlsecurityallowedport` and an empty `curlsecurityblockedhosts`;
the data generator in a CLI script needs `vendor/autoload.php` required explicitly on 5.0; `add_random_questions()`
takes (page, number, filter), and my first call had the first two swapped and silently added nothing;
`admin/` is under `public/` on 5.1+ but not on 5.0.

**CI:** matrix is now MOODLE_500 to 503; 5.0/5.1 run PHP 8.2 and 8.4, 5.2/5.3 run 8.3 and 8.4, with Postgres
15/15/16/17 and MariaDB 10.11/10.11/10.11/11.4 from each branch's environment.xml. Not run yet: it needs a push.

**Phase 86 follow-up - the PHPUnit warnings and notices.** The 9 warnings ("Undefined array key filearea") and 2 notices
were Phase 85's doing, not 5.2's: the fake source in `tests/local/source_on_this_site.php` answered any function it did
not know as `get_activity_file`, so the new ping made by Pull Grades was read as a file request with no parameters
(and the real error, "offset must not be negative", was only logged as debugging). It now answers ping with the real
`ping::execute()` and throws on any other unknown function, so a new call can no longer be mistaken for a file read.
The last notice was `test_a_failed_version_check_adds_no_note` causing an expected `debugging()`; it now asserts it.
Result on 5.0, 5.1, 5.2 and 5.3 with `--fail-on-warning --fail-on-notice`: 618 tests, 0 warnings, 0 notices, 1 skipped.
Trap: the 5.1 CI had passed with these because the ping did not exist yet when it last ran.

**Phase 86 follow-up - privacy audit.** `/moodle-privacy-audit` found two small gaps. (1) `block_coursesync_grade.itemnumber`
was neither declared nor exported; the existing test `test_the_export_matches_what_is_declared` insists a declared field is also
exported, so declaring it failed that test until the export carried it too. (2) `observer::user_deleted` kept
`block_coursesync_run` rows, and the old observer test asserted "the history of runs stays" with a run started by the
deleted student themselves. That was a choice, now reversed: a run records who started it, so it goes with the user. The test
now has a second user's run and checks it survives. Without the observer line the test fails (checked).

**Phase 86 follow-up - the first 5.0 to 5.3 CI run.** 5.0 and 5.1 passed everything. On 5.2 and 5.3 PHPUnit, phpcs and
moodlecheck passed, and one Behat scenario (`quiz_sync.feature`, fixed and random slots) failed with "Question type random
does not have test helper code": 5.2 removed the "random" type from core's questions generator, so the Background row
`| Quiz pool | random | Random (Quiz pool) | 0 |` crashed. The plugin was fine; only the setup was. New plugin step
`quiz "X" has a random question from category "Y" on page N` adds the slot through `quiz_settings::get_structure()->add_random_questions(page, 1, filter)`,
which takes the same arguments on 5.0 to 5.3. The page assertions are unchanged. **Trap:** my earlier "works on 5.0 to 5.3"
covered PHPUnit and live syncs, not Behat; Behat on 5.2/5.3 only ever ran in CI.

**Phase 86 follow-up - IPv6 address hardening.** An automated review claimed IPv4-mapped IPv6 addresses (`::ffff:127.0.0.1`)
slipped past `remote_url::BLOCKED_RANGES`. Checked first, and that part was wrong: Moodle's `address_in_subnet()` already
unwraps them, so `::ffff:127.0.0.1`, `::ffff:7f00:1` and `::ffff:a9fe:a9fe` were refused. Two real gaps: `::ffff:0.0.0.0`
(the mapped all-zeros address, which `address_in_subnet` also misses in plain IPv4, hence `BLOCKED_ADDRESSES`) and the SIIT
form `::ffff:0:a.b.c.d`. Fix: `::ffff:0:0:0/96` joins the ranges and `is_blocked_address()` re-checks the IPv4 address inside
any mapped address. Eight new refused cases plus one "mapped public address is still accepted"; the four that were gaps fail
without the fix (checked by stashing it). Full suite on 5.0, 5.1, 5.2, 5.3: 626 tests, 0 warnings, 1 skipped; phpcs and phpdoc clean.
Local Behat on 5.1 before the change: 48 scenarios, 1122 steps, all passed. Trap: PHPUnit on the local CI install needed a
`phpunit/cli/init.php` run first, since the version had moved on.

## Phase 87 - Question edits on the source are carried across (v1.25.0-beta, build 2026101901), 2026-10-19

**Trigger:** the known gap in DEVELOPER.md: questions were reused by idnumber for ever, so a source edit never arrived,
and editing a question left its quiz's and bank's `timemodified` alone, so nothing was even offered as changed.

**Design:** two halves. Source: `get_modified_activities::with_question_times()` raises a `qbank`'s time to its newest ready
question, and a `quiz`'s to its fixed-slot questions and every question in its random slots' categories (subcategories
included). Destination: an existing entry is no longer just reused; `should_update_question()` compares a SHA-1 of the XML
fragment with `block_coursesync_question` and writes a new version on the same entry (`nextversion`), so slots that follow the
entry follow the edit. A newest version that is not the one we wrote means a local edit: kept, counted, never overwritten.
Questions copied before the table existed use the source's new `modified` field against the local copy's `timecreated`,
and an entry with `nextversion > 2` counts as edited here.

**Proof:** five new tests; with `should_update_question()` forced to return false, three of the four handler tests fail.
Full suite on the 5.1 CI install: 631 tests (626 before), 1 skipped. phpcs clean after fixing three long lines and the lang
string order. **Trap:** the CI database container had been stopped for days; `docker start coursesync-ci-db` first. Another:
my first extra test failed only because generator-made questions are "modified now", so a "since" baseline needs their
`timemodified` set old.

**Moodle 5.0 to 5.3:** the full suite on the web-d, web-e and web-f containers (5.0, 5.2, 5.3), after upgrading each to build 2026101901: 631 tests, 3071 assertions, 1 skipped, no warnings or notices, identical to 5.1.

**Live check (5.2 source, 5.3 destination).** Throwaway scripts built a course with a quiz and a Question bank on web-e,
pulled it into web-f, edited both questions on the source, and pulled again. Both activities showed as
`conflictchangedupstream` with their own rows untouched, so detection works across sites. Ticking the quiz gave
`coursesync-19` a v2 with the edited name on the same entry and the note "1 question(s) ... new version"; ticking it again
added no v3. **Found a real bug:** ticking the bank failed with "Modules with FEATURE_CAN_DISPLAY set to false can not be
moved from section 0", because `copy_update::take_local_setup()` moves the replacement into the old bank's place and 5.2+
refuse that for a Question bank. Not caused by this phase, but a bank is now flagged changed far more often, so it
surfaced. Fix: do not move a module whose type cannot be displayed. New test `test_a_question_bank_can_take_its_predecessors_setup`
errors on 5.3 without the fix (checked). A replaced bank has a new context, so its edited question arrives as a fresh v1,
not as v2 of the old entry; that is by design, the old bank is deleted. **Trap:** my pull script read the ticked ids from the
wrong argv position, so the first "ticked" run ticked nothing and looked like a no-op.

**Behat (5.1 CI install):** 48 scenarios, 1122 steps, all passed. Behat on 5.0, 5.2 and 5.3 only runs in the GitHub workflow.

**Trap:** `pkill -f` / `pgrep -f` with a pattern that appears in the command line kills or matches the shell running it.

## Phase 88 - Questions only (v1.26.0-beta, build 2026102001), 2026-10-20

**Trigger:** asked whether a question bank can be copied without the quizzes. A Question bank activity already can; questions
that live in a quiz could only come with it.

**Design:** a second checkbox on quiz rows (`questionsonly[]`), `syncer::copy_questions_only()` fetches the quiz payload and calls
the new `quiz_handler::copy_questions_only()`, which is the System Bank half of `create_from_remote_data()` with no quiz made.
New `questions` outcome; it counts as deselected so `lastsync` is held and the quiz is still offered as new. Stored in the history's
`others`. Ticking the quiz wins over the box. No schema change.

**Proof:** `tests/questions_only_test.php`, four tests; with the list ignored the first two fail (checked).
**Traps while writing the tests:** my first set-up deleted every `question_versions` row, the source's included; and a "no new
version" assertion compared against the whole table, which also grows when the test edits the source question. Count only the
destination's `coursesync-%` entries.

**Result:** PHPUnit 636 tests, 3090 assertions, 1 skipped on 5.0, 5.1, 5.2 and 5.3; phpcs and phpdoc clean (phpdoc caught the
missing `@param` on `run_locked()`); Behat on 5.1: 49 scenarios, 1150 steps, all passed, including the new questions-only
scenario. Not run: Behat on 5.0, 5.2, 5.3 (GitHub workflow), and a live pull between Docker sites.
Also: the v1.25.0-beta workflow finished green on the push to `main` and on the tag.

**Phase 88 follow-up - the v1.26.0 workflow was red.** All 16 jobs failed at the Grunt step, before any test ran: gherkinlint
`no-multiple-empty-lines` on `quiz_sync.feature`, a blank line at the end that my appended Behat scenario left. My local gate list
had phpcs, phpdoc, PHPUnit and Behat but not `moodle-plugin-ci grunt --max-lint-warnings 0`, which is what lints `.feature` files.
Fixed in v1.26.1-beta (tag v1.26.0-beta left where it was). **Rule:** run `moodle-plugin-ci grunt --max-lint-warnings 0` before
any push that touches a `.feature` or JS file.

## Phase 89 - Two sections on the Choose page (v1.27.0-beta, build 2026102003), 2026-10-20

**Decision (the user's):** keep one run and one engine, split the page into two sections. A separate button and run were
rejected: two runs would share one lock and one last-synced marker, a Question bank is still an activity on the source, and a
quiz copied before its questions would arrive with empty slots.
**Change:** `sync.php` only, plus strings. The qbank rows leave the activity groups and join a "Question content" table with one
`questionsonly` row per quiz; the extra column from v1.26.0 is gone. `syncer`, the form fields (`cmids[]`, `questionsonly[]`)
and the results are unchanged. **Rule from Phase 88:** run `moodle-plugin-ci grunt` before pushing a `.feature` change.
**Result:** Behat on 5.1: 49 scenarios, 1152 steps, all passed (the quiz scenario now uses the field "Questions in Unit quiz");
PHPUnit on 5.1 unchanged at 636; phpcs, phpdoc and grunt clean. Not run: Behat on 5.0, 5.2, 5.3 (workflow).

## Phase 90 - Activities go in the same section as on the source (v1.28.0-beta, build 2026110101), 2026-11-01

**Ask:** can a sync keep the sections, and what sits in them, as on the original site? **Done (step 1):** missing sections are
made, activities land in the matching one, new sections take the source's name and visibility. **Not done (step 2):** section
descriptions, the order of activities inside a section, updating names of sections that already exist (an opt-in), and grouping
the Choose page by section. Said so in the release notes rather than leaving it to be found.

**Design.** New source function `get_sections` (ordinary sections only: id, number, name or '', visible). Destination table
`block_coursesync_section` pairs source section id with local section id; `local\section_map` is primed per run from the source's
list and asked by `activity_handler::target_section()`, the one place every handler goes through, so no handler changed.
Pairing: use the existing pairing; else adopt the local section with the **same number** if unclaimed; else create. Creation is
lazy (only when an activity needs it) but fills **every** missing section up to that number, in source order.

**Advisor review before coding changed three things.** (1) My first rule adopted only an *unnamed, empty* section at the same
number, which would have left every course that already syncs by number (CSA and both pilot sites) with a second set of sections;
now any unclaimed same-number section is adopted and renamed only if unnamed. Same-name matching was dropped: it can pair source
section 5 with local section 2. (2) Creating one section per activity, appended, gives the wrong order when the first activity
copied is from section 7; now everything up to it is created in order. (3) Map by section **id**, look the number up at placement
time, unique index on (block, local section) so two source sections never share one.

**Found by the final advisor review, not by a test I had written.** A replacement and a "copy beside" are built through the same
create path as a new activity (`create_copy()`) and only then moved back to the old one's place (`copy_update`). So replacing an
activity an earlier version had clamped into the last section made every section up to its source number, and the result said
"Sections added" on a run that only refreshed something - contradicting the promise that a course that already syncs keeps its
sections. Reproduced first (2 sections made), then fixed with `section_map::without_creating()` around the two `create_copy()` calls
in `handle_update()` and `copy_beside()`; already-paired sections are still used there. `test_replacing_an_activity_does_not_create_sections`.
Also made `apply_visibility()` one transaction: set-arrivals-visible then hide must not be split, or a failure between them leaves
activities that were hidden on the source visible to students.

**Traps hit, in order.**
- `core_external\external_util` does not exist; it is `core_external\util`. The source function threw `Error`, `remote_client`
  swallowed it as "could not talk to it", and the symptom was only "no sections, falls back". Printing the direct call's exception
  found it in one step. **A fallback that hides a crash looks exactly like a working fallback** - test the primary path first.
- Every existing test that scripts the source with a `MockHandler` queue broke (24): the new call sits between detection and the
  first payload, so each response shifted by one. Fixed by queuing an empty `[]` after detection in five files. Tests built on
  the `source_on_this_site` trait broke differently: it threw `coding_exception` for an unknown function, and a mock that catches
  `moodle_exception` turned that into a "codingerror" answer. The trait now answers `get_sections` for real.
- Hiding a section writes each activity's *current* `visible` into `visibleold`. Activities from a hidden source section arrive
  hidden, so hiding the new section recorded "hidden" and showing it later left them hidden. Fixed twice: the payload now carries
  `visibleold` (optional, so old sources and destinations are unaffected), and before hiding a created section its arrivals whose
  own setting is visible are set visible so the hide records it. Sections are hidden **after** the run's activities are in.
- `formatactions::section()->set_visibility()` is 5.2+ only; `update($info, ['visible' => ...])` exists on 5.0-5.3, as does
  `update(..., ['name' => ...])` (5.0 caps a name at 255 characters, later 1333, so names are cut to 255).
  `move_section_to()` is deprecated in 5.2 and produced a notice; the test helper uses `move_after()` where it exists.
- `get_fast_modinfo($id, 0, true)` returns null (already noted in subsection_test); I used it as a chain twice more, in a script.
- The Behat `section` selector needs markup this version no longer has; core addresses sections as
  `[data-for='section'][data-number='N']` (css_element). Default section name is "Section N" on 5.0-5.3, not "Topic N".
- Wrote "3 new sections were added" in the scenario; the source's section 1 is *adopted*, so the count was 2. The string also read
  badly for 1 ("1 new sections"), so it is now "Sections added to match the other course: N."
- My Phase 88 gate list: `moodle-plugin-ci grunt --max-lint-warnings 0` run (this phase adds a `.feature`), exit 0.
- Stopping the PHP server: `pkill -f "php -S ..."` matches its own shell and kills it (exit 144). Use `ss -ltnp` for the PID and
  check `/proc/<pid>/cmdline`; `PHP_CLI_SERVER_WORKERS=2` leaves two listeners, kill both.
- phpdoc first ran with the CI database container stopped and **exited 0** after printing a connection error. Start
  `coursesync-ci-db` first. (It does fire on a real problem: it caught the missing `@param` for `visibleold`.)

**Proof of value.** New: `tests/local/section_sync_test.php` (18 tests) and `tests/behat/section_sync.feature`. With the
`section_map::local_number()` call removed from `target_section()` the Behat scenario fails (checked); the unit tests include the
case that matters most, a course already synced by number keeping its sections and its teacher's section name.

**Live check, 5.1 <-> 5.1 over HTTPS (site B source, site A destination).** A throwaway 5-section source with names and a hidden
fifth section, a 1-section destination. First run, before site B was upgraded: B's web service did not yet list the new function,
so this was the "function not in the service" case for real - the run succeeded, activities went in by number, and the result
said why. After `admin/cli/upgrade.php` on B (which adds the function to the built-in service) the same run created sections 2-5
(1 adopted and named), put each page in its own section, hid the fifth with its page still remembering it was visible. Both
courses were deleted afterwards. **A source whose web service was built by hand needs the function added.**

**Result:** PHPUnit 654 tests, 3167 assertions, 1 skipped, identical on 5.0, 5.1, 5.2 and 5.3 (was 636 / 3090); phplint, phpcs
(0 warnings), phpdoc, validate, savepoints and grunt clean; Behat on 5.1: 50 scenarios, 1175 steps, all passed. Schema: the
upgraded table and the fresh-install table (PHPUnit's) are identical columns and indexes. phpmd exits 0 as always; its new
findings are the test class (17 public methods) and one more constructor parameter on `activity_payload` (14).
Not run: Behat on 5.0, 5.2, 5.3 (the GitHub workflow), and live pulls involving sites on 5.0, 5.2 and 5.3.
Uncommitted: this phase, and the column-width change to `sync.php` from Phase 89's follow-up, as two separate diffs.

## Phase 91 - Section descriptions, order, opt-in update, grouped Choose page (v1.29.0-beta, build 2026110102), 2026-11-01

**What it does.** Step 2 of section sync. (1) `get_sections` also returns each section's `summary`, `summaryformat`, `cmids`
(its activities in display order) and `files`; a new `get_section_file` serves a description's files in chunks. (2) A section
made here gets the source's description and files; an adopted one only if its own description is empty. (3) A new activity is
placed with `course_add_cm_to_section($course, $cmid, $sectionnum, $beforemod)`, where `$beforemod` is the first activity that
follows it on the source and is already in that section here, so the final order is the source's whatever the copy order, and
nothing a teacher arranged is moved. (4) An unticked checkbox on the Choose page runs `section_map::update_existing()`: pairs
every source section, then gives each paired section the source's name and description. (5) The Choose page groups rows under
the source's section names (`syncer::source_layout()`), flat when the source cannot say.

**Decisions.**
- *Wire compatibility first.* The v1.28 client reads named keys only, so extra keys on the response are harmless; an unknown
  *parameter* would not be. So `get_sections` gained response fields and no parameters. A new destination reading an old source
  gets `null` for summary/cmids ("cannot tell"), which is deliberately not "empty": nothing is blanked or reordered.
- *Order by `$beforemod`, not a reorder pass.* A reorder-everything pass would undo a teacher's arrangement on every sync. The
  hook lives in `activity_handler::finish_creation()` and reads the new activity's idnumber (`coursesync-N`), so no handler
  needed changing. Replace/copy-beside run under `without_creating()` and return null; `copy_update` already puts those back.
- *Descriptions follow the name rule*: written on sections this plugin made, and on adopted ones only when empty.
- *The opt-in deliberately goes further than step 1*: it pairs every source section (adopting a same-number one even if named)
  and then overwrites name and description. It is explicit and unticked, and says so in its help text. Visibility is never
  touched, and a blank source name/description never blanks a local one.
- `get_section_file` takes a course id and a section id, never a context or item id; it checks the section belongs to the course
  and has no `component`, reads only `course`/`section`, and needs `block/coursesync:sync`.
- Section `summary`: HTML and Moodle format go through `clean_text()` before they are stored; plain is kept as sent (`clean_text` returns it unchanged; it is escaped on display) and Markdown is converted with
  `markdown_to_html()`, cleaned and stored as HTML (an automated review flagged raw Markdown). The format is
  the source's to name, so it is held to the four Moodle has. Found by the advisor, then proved by a failing test.

**Traps hit.**
- `get_message()` returned "Nothing new to copy." when no activity was copied, hiding that sections were updated. It now reports
  the section notes when there are no items.
- Test fixture: `Guzzle` mock closures must return a promise (`Create::promiseFor`), not a Response. A scripted-error test needs
  `assertDebuggingCalled()` because `remote_client` calls `debugging()` on HTTP 500.
- `FORMAT_HTML` is the string `'1'`; the client casts it to int, and the test must compare against an int.
- Language keys are sorted by `strcmp`: `syncsectionfilesfailed` goes before `syncsectionquestions`, and `syncsectionsupdated`
  after `syncsectionsunavailable`. Checked with a script over the whole file.
- phpcs: a multi-line `if (a && !preg_match(...))` fails PSR12; assign the condition to a variable.
- `moodle-plugin-ci` lives at `~/cs-pro/moodle-plugin-ci/bin/moodle-plugin-ci`, not on PATH.

**Proof of value.** New `tests/local/section_content_test.php` (16 tests, including exact counts: 3 created, 1 updated, so sections made by the same run are not counted or fetched twice) and two scenarios in `section_sync.feature`. Covers: description
and file copied to a made section, script stripped from a description, an adopted section keeps its own description, an old-shape
source changes nothing, activities copied in the order C,A,D,B end up A,B,C,D, a teacher's own activity is not moved, existing
sections untouched unless asked, the opt-in updates names/descriptions with no activity ticked, a blank source name never blanks
one, `get_section_file` serves chunks / refuses another course's section / needs the sync permission, `source_layout()` lists by
section and is null on a server error.

**Result:** PHPUnit 668 tests, 3201 assertions, 1 skipped, identical on 5.0, 5.1, 5.2 and 5.3 (was 654 / 3167); phplint, phpcs
(0 warnings), phpdoc, validate and savepoints clean; Behat on 5.1: 52 scenarios, 1215 steps, all passed. Not run locally: grunt /
gherkinlint (CI runs it). Committed as c9bf752 and tagged v1.29.0-beta.

**Follow-up (2026-11-01) - Behat on 5.0/5.2/5.3 and live pulls.** Decision kept: the opt-in stays as built (descriptions, description
files, adopting a named same-number section), as the user chose. Behat on the Docker sites web-d/e/f (selenium service started with
`docker compose up -d --no-deps selenium`): 52 scenarios, 1215 steps, all passed on each of 5.0, 5.2 and 5.3 (5.1 already passed).
Trap: the first 5.2/5.3 run failed 44/52 with "Short name is already used for another course (C1)". I had run the Behat init as
`php admin/tool/behat/cli/init.php`, which exists only on 5.0; on 5.1+ it is `public/admin/tool/behat/cli/init.php` (while
`admin/cli/*.php` such as cfg.php and upgrade.php stay at the root). The failed init was hidden by `>/dev/null`, so the stale test
database was reused. Re-running init with the right path fixed it. Do not discard init output.
Live pull: a throwaway source course SECSRC (topics format, 3 named sections with HTML summaries, one holding `<script>`, section 3
hidden, Page B created before Page A and the section's sequence set to A,B) on each of 5.0 (d), 5.1 (a), 5.2 (e), 5.3 (f), pulled
over HTTPS with the real `syncer::run(..., $updatesections = true)` into a new course. All 12 source/destination pairs: 4 copied,
0 failed, sections named as on the source, summaries copied, the `<script>` stripped, section 3 hidden, order A,B in section 1.
Traps: web-f's `curlsecurityallowedport` lacked 8443/8446 and had to be set to match the others; `course_add_cm_to_section()` on an
activity already in a section duplicates it in the sequence (set the sequence directly to reorder a fixture); the fixture scripts
were rebuilt because the earlier ones were gone (scratchpad). Not run: section description *files* over the wire (the fixture had
none), and the opt-in against already-named destination sections on live sites (covered by PHPUnit). The phase itself shipped as
c9bf752 (v1.29.0-beta); this follow-up only records the extra checks.

## Phase 92 - Collapsible groups on the Choose page (v1.29.1-beta, build 2026110301), 2026-11-03

**Ask.** The Choose page that Check Now opens runs long; scrolling past one group to reach the next was tedious. Make the
groups collapsible.

**Built (`sync.php` only; no schema, no new strings).** "Ready to copy", "Changed since it was copied", "Already on this
course" and "Question content" are each a native `<details>` with a `<summary>` carrying the title and a row-count badge. No
JavaScript, so no grunt rebuild. New and Changed start open. Already-here and Question content start closed, unless there is
nothing new or changed (then they open so the page is not a row of shut blocks) or the collision warning belongs to them
(a warning must not be hidden). Checkboxes inside a closed `<details>` are still submitted, and `choose.js` Select all / none
uses `querySelectorAll`, so it reaches them too. Left for later: collapsing the per-course-section rows inside a table (needs
one table per section) and Expand all / Collapse all buttons (needs `choose.js` and a grunt build).

**What broke, and why it was predicted.** Only JavaScript Behat scenarios care whether a row is visible. Two asserted on rows
that are now in a closed group: `sync_choose_page.feature` (the already-here row) and `quiz_sync.feature` ("Questions in a
quiz"). The first full 5.1 run failed exactly the quiz one (the choose-page one was fixed before it ran); both now click the
group title first, and the choose-page scenario also asserts the row is *not* visible before the click and visible after, so
the collapsing itself is tested. Non-JS scenarios were unaffected: the browser kit ignores visibility, so a field in a closed
block can still be set.

**Result.** Behat `@block_coursesync`: 52 scenarios, 1221 steps, all passed on 5.0, 5.1, 5.2 and 5.3 (5.1 in the CI install,
the others on web-d/e/f). phplint, phpcs, phpdoc and validate clean. Not run: PHPUnit (no PHP logic under test changed; the
page is rendered only), grunt/gherkinlint (CI runs them), and a look at the page in a real browser.

**Traps.**
- `pkill -f "php -S 127.0.0.1:8001"` (and `pgrep -f` piped to kill) matches the shell running that very command, because the
  pattern is in its command line, so the call dies with exit 144 and the rest of the line never runs. Write the pattern as
  `[p]hp -S ...`.
- `admin/cli/upgrade.php` in `ci/moodle` says "Config table does not contain the version"; the CI install only has the Behat and
  PHPUnit schemas, and `behat/cli/init.php` is what upgrades the test site. Not an error for this purpose.

## Phase 93 - Tests for a draft on the destination (no code change; still v1.29.1-beta, build 2026110301), 2026-11-03

**Ask.** The user asked what a submission pull does when the student's copy here is a draft or a reopened attempt. Reading
`submission_pull::classify()` answered it, but two cases had no test: a draft that holds no work, and a copy Course Sync wrote
that has since gone back to `draft`. Both were added to `tests/submission_pull_test.php` after `test_a_draft_here_is_kept`.

**What the code does (confirmed, nothing changed).** `local_submission()` counts `draft` the same as `submitted`, so a draft is
always "work in the way" and never an ADD. With no ledger row for it, the result is SAME if the content is identical, otherwise
CONFLICT `subreasonexists`. With a ledger row for that very submission, an unchanged source is SAME and a changed source is
CONFLICT `subreasonchanged`, because UPDATE needs status `submitted` and `latest = 1`. On the source side,
`submissions::latest_submitted()` filters on `status = 'submitted'`, so a newer draft or reopened attempt does not hide an
earlier submitted one. `empty_submission()` reuses only `new`/`reopened` rows at attempt 0, never a draft.

**Tests added.**
- `test_an_empty_draft_here_is_kept`: a content-less `draft` row inserted for the student; the pull gives CONFLICT
  `subreasonexists`, the row stays the only one, no text, no ledger row.
- `test_a_pulled_copy_that_became_a_draft_is_kept`: pull, set the copy's status to `draft`; next pull SAME (source unchanged),
  then after the source changes CONFLICT `subreasonchanged`, text and status untouched.

**Result.** `submission_pull_test.php`: 49 tests, 260 assertions, OK, on the 5.1 CI install and then on web-d (5.0, PHP 8.2),
web-e (5.2, PHP 8.3) and web-f (5.3, PHP 8.3): the same 49 tests / 260 assertions, OK, each after `phpunit/cli/init.php`.
Mutation check: removing
`|| $local->status !== submissions::STATUS_SUBMITTED` from `classify()` made the second test fail (49 tests, 1 failure), so it
depends on that guard. Not mutation-checked: the empty-draft test (it only exercises the "not written by Course Sync" branch).
Not run: phpcs on the test file, and the full 618-test suite on any version (only this file was run). Not committed or pushed. No version bump, so CHANGES.md and changelog.md are unchanged.

**Traps.**
- After the first `rsync` into `ci/moodle`, PHPUnit said "initialised for different version" because the CI install's code had
  moved; `php public/admin/tool/phpunit/cli/init.php` fixes it (takes under a second). `admin/cli/upgrade.php` again said
  "Config table does not contain the version" - see Phase 92, harmless here.
- The Docker sites were stopped (`Exited`) at the start; `docker compose -p coursesync up -d db-d db-e db-f web-d web-e web-f`
  in `env/` brings up what 5.0/5.2/5.3 need, then run phpunit with `docker exec coursesync-web-X-1` (5.0 has no `public/`).
- The mutation was made in the `ci/moodle` copy and restored from a backup; confirm with `diff -q` against the source tree.

## Phase 94 - Security review of the whole plugin, two LOW fixes (no version bump; still v1.29.1-beta, build 2026110301), 2026-11-03

**Ask.** The user ran `/moodle-dev:moodle-security-review` on the whole plugin (every PHP file outside `tests/` and `lang/`,
about 28k lines), then asked for the two LOW findings to be fixed.

**Method.** Greps for the mechanical checks (superglobals, raw drivers, `eval`/`unserialize`/`print_error`, SQL built from
strings, `LIKE`/`IN`, `echo`, `format_string` without context, Mustache `{{{`), then reading the code behind each hit and tracing
the main flows: the seven entry pages, the web service functions (`get_submission_file` in full), `remote_url`/`remote_client`
for outbound requests, `connection` for the token, and where remote text reaches output or the database.

**Result: 0 CRITICAL, 0 HIGH, 0 MEDIUM, 2 LOW.** Every page calls `require_login($course)`, `require_capability` on the course
context, checks that the block instance belongs to that course, and calls `require_sesskey()` on each state-changing branch. No
superglobals; all input typed. The three SQL strings that interpolate use `$insql` from `get_in_or_equal()`. Remote strings are
wrapped in `s()`/`format_string()`. No `pluginfile` callback (files travel only through the web service functions, which go
through `file_storage` and re-check the switch and capabilities). Outbound calls use `core\http_client`, private ranges are
blocked, redirects refused. Token encrypted with `core\encryption`. `unserialize` (4 places) always with
`allowed_classes => false`, on handler data.

**The two LOW findings (fixed).** `submissions.php:170` and `marks.php:172` called `format_string($activity['name'])` with no
`context` option, for the visually-hidden checkbox label. Output was still escaped; only site filters ran under the page context
instead of the course. Both now pass `true, ['context' => $coursecontext]`.

**Result of the fix.** Both files lint clean; `moodle-plugin-ci phpcs` clean. PHPUnit on 5.1: `submission_pull_test.php`
49 tests / 260 assertions, `marks_pull_test.php` 32 tests / 219 assertions, OK. Behat `@block_coursesync`: 52 scenarios,
1221 steps, all passed on 5.0 (web-d), 5.1 (CI install), 5.2 (web-e) and 5.3 (web-f). Not run: PHPUnit on 5.0/5.2/5.3 for these
two files, the full PHPUnit suite, phpdoc/validate. Not committed or pushed.

**Not covered by the review.** Only the paths above were read closely; the activity handlers (about 20 files) were checked by
grep and spot reads, not line by line. `edit_form.php` and `block_coursesync.php` have no `defined('MOODLE_INTERNAL') || die();`
line (class files, no side effects, CI phpcs passes), so it was not rated. No dynamic testing.

**Traps.**
- The first edit made the `get_string(...)` call 135 characters, over Moodle's 132-character line limit; it had to be wrapped
  over several lines. Check `awk 'length>132'` after an inline fix.
- `vendor/bin/phpcs` does not exist in `ci/moodle`; use `~/cs-pro/moodle-plugin-ci/bin/moodle-plugin-ci phpcs <path>`.
- A background shell command that starts Behat and then sleeps (`... & sleep 60; tail`) returns after the sleep, so its "completed" notice is not the
  Behat run ending; check `pgrep -f "[v]endor/bin/behat"` instead.
- Selenium allows one session, so 5.0/5.2/5.3 ran one at a time after 5.1. Docker sites and Selenium were stopped afterwards;
  `coursesync-ci-db` was left running.

## Phase 95 - Performance review: long runs and file chunks (no version bump; still v1.29.1-beta, build 2026110301), 2026-11-03

**Ask.** The user ran `/moodle-dev:moodle-performance` on the whole plugin (option 1: review everything), then asked for finding 2
fixed first, then finding 1, and for findings 3 and 4 to be recalled afterwards.

**Review result: 0 HIGH, 3 MEDIUM, 1 LOW.** Read from the code and greps only: no profiling, no `EXPLAIN`, nothing timed. Checked and fine:
no unbounded `get_records` (all scoped to one instance or activity; run history limited to 50/200), every lookup column indexed,
the block renders with about 3 cheap queries and no remote call, files stream to disk in chunks (max 2048) and are SHA-1 checked,
`syncer::run` holds a `\core\lock`. The plugin has no MUC definitions and no tasks; none were judged necessary.

**Fix 2 (MEDIUM): a long run on the request path.** `sync.php`, `grades.php`, `submissions.php` and `marks.php` ran the work in the
web request with no time limit, memory raise or session release, though a run may carry 512 MB in 512 KB pieces. New
`classes/local/long_run.php`, `long_run::begin()`: `core_php_time_limit::raise()`, `raise_memory_limit(MEMORY_EXTRA)`,
`\core\session\manager::write_close()`. Called once on each confirm branch, after `require_sesskey()`, just before the run, so
previews are untouched. Nothing after it may change the session: those pages use `$OUTPUT->notification()` and no `redirect()` with a
message, which was checked first. Test: `tests/local/long_run_test.php`. Core's time limit does nothing in a CLI script, so the test
reads core's unit test record (`core_php_time_limit::get_and_clear_unit_test_data()`) and checks `[0]`, and checks the memory limit
rose from just above current use to at least 512M. Removing either call makes it fail.

**Fix 1 (MEDIUM): every file chunk rebuilt the student list.** `get_submission_file` and `get_mark_file` called
`gradebook::gradable_users(..., true)` (regrade if needed, then an enrolment and role join over the course) on each 512 KB piece, to
find one student. New `gradebook::student(int $courseid, string $username)`: the same students, asked for by username in the query
(`all_gradable_users()` gained an optional `$username`), no regrade, and it returns null for a name that changes when cleaned
(`SAM`, `sam\nsue`), a teacher, a suspended enrolment, a student of another course. Both functions use it. Tests:
`tests/local/gradebook_test.php` (same answer as the whole list; does not clear the needs-regrade flag, while `gradable_users()`
does). Mutations caught: dropping the username filter, and putting `student()` back on the whole list.

**Result.** phplint, phpcs, phpdoc, validate and savepoints exit 0 (CI install, 5.1). PHPUnit, full suite: 675 tests, 3249
assertions, 1 skipped, identical on 5.0, 5.1, 5.2 and 5.3. Behat `@block_coursesync`: 52 scenarios, 1221 steps, all passed on all
four. Not run: a timing measurement of either fix (chunk requests per file, or a run past the web server's time limit), and
nothing was committed or pushed.

**Open - findings 3 and 4, deliberately not done (the user asked to be reminded).**
- Finding 3 (MEDIUM): `get_submissions` / `get_marks` answer every student for every assignment in one call, about 4 queries a
  student, under `remote_client::TIMEOUT` = 20 s for every call. A big course could time out or return a very large body. Whether
  the destination already sends `usernames` in batches was not traced. Fix idea: batch from the destination and/or a longer
  timeout for these two calls, and batch the per-student queries per assignment.
- Finding 4 (LOW): `submission_pull::pull_submission()` reads the ledger row, the local submission and the local content separately for
  every student (`submission_pull.php:378`). Fix idea: preload the ledger rows per assignment. `marks_pull` was not checked for the
  same pattern.

**Traps.**
- `ini_set('memory_limit', '128M')` fails (and the full suite reports it) when the run already uses more than that. Pick a value
  just above `memory_get_peak_usage(true)`.
- `grade_needs_regrade_final_grades()` returns a truthy value that is not `true` (`'1'`), so use `assertNotEmpty`/`assertEmpty`.
- `\core\session\manager::write_close()` cannot be seen from PHPUnit. If a page changed the session afterwards, developer
  debugging reports it ("defined READ_ONLY_SESSION but the following SESSION attributes were changed" and a shutdown check);
  Behat passed and the PHP server log had no such line, but it was not confirmed that Behat runs with developer debugging on.
- Docker sites, the Selenium containers and the PHP server on port 8001 were stopped afterwards; `coursesync-ci-db` is still up.

## Phase 96 - Finding 3: students in groups for submissions and marks (no version bump; still v1.29.1-beta, build 2026110301), 2026-11-03

**Ask.** "Start on Finding 3 and keep Finding 4 on the back burner" (Phase 95 review).

**What I had wrong in the review, and what was true.** The review said one call carried every student for every assignment. The
destination already sent only the students the teacher can reach, and already cut the assignments into batches of
`MAX_CMIDS` = 100 (and merged the answers). What was left: a batch of 100 assignments still named every student, so 100 assignments
and 500 students was 50,000 student-assignment pairs in one request under `remote_client::TIMEOUT` = 20 s. The source cost per pair
is about 4 queries plus the text and file list in one JSON body.

**Built (destination only; the source functions are unchanged).** `remote_client::student_batches()` cuts a request into
`[cmids, usernames]` calls: the assignments by `MAX_CMIDS` as before, then each batch's students into groups of
`intdiv(PAIRS_PER_CALL, count(cmids))`, at least 1. `PAIRS_PER_CALL` = 400 (public constant). With no student list (never sent by
a current destination) it is one call per assignment batch, as before. `get_submissions()` and `get_marks()` use it.
**Trap that mattered:** a split by student returns the same assignment in several answers, and `submissions_result::merge()` /
`marks_result::merge()` only appended items, so `submission_pull`/`marks_pull` (which key by cmid) would have kept the last
batch's students and silently dropped the rest. Both merges now combine items by cmid in first-seen order, add students in order,
and keep a student once if a source answers for them twice.

**Tests (`tests/remote_client_test.php`, +4).** 450 students and 2 assignments: calls of 200, 200, 50, two whole items, every
student once in order, for submissions and for marks. 100 assignments and 9 students: 3 calls of 4, 4, 1, each at most
`PAIRS_PER_CALL` pairs. No student list: one call, no `usernames`. A source that adds a student it was not asked about: held once.
Mutations caught: the old append merge (submissions, then marks separately), no dedupe, `PAIRS_PER_CALL` very large.

**Result.** phplint, phpcs, phpdoc, validate, savepoints exit 0 (5.1). PHPUnit, full suite: 679 tests, 3279 assertions, 1 skipped,
identical on 5.0, 5.1, 5.2, 5.3. Behat `@block_coursesync`: 52 scenarios, 1221 steps, all passed on all four. Not done: a real
pull of a large course (the Behat and PHPUnit courses have a handful of students, so they run one call per assignment batch); the
budget of 400 pairs is a judgement from the query count, not a measurement; `get_grades` and `get_quiz_attempts` have the same
shape and were not touched. Not committed or pushed. Together with Phases 93-95 the working tree now has uncommitted work.

**Still open: Finding 4** (LOW) - `submission_pull::pull_submission()` does one ledger query (and local lookups) per student;
preload per assignment. Whether `marks_pull` does the same was not checked. The user asked to leave it for now.

**Traps.**
- A mock source for batching tests has to answer for the usernames in the request and the cmids in the request, or the merge looks
  right while testing nothing; the shared `counting_source()` helper in `remote_client_test.php` does that.
- Docker sites, Selenium containers and the port 8001 PHP server were stopped afterwards; `coursesync-ci-db` is still up.

## Phase 97 - Phase 0 of the per-attempt design: a failing mark reopened the assignment (no version bump; still v1.29.1-beta, build 2026110301), 2026-11-04

**Ask.** `docs/DESIGN_ASSIGN_ATTEMPTS.md` (drafted the day before) listed one question to settle before any per-attempt work: reading core
suggested `mark_writer::write()` could add an attempt on the destination. The user said "start phase 0".

**Finding: real, on all four versions.** `assign::update_grade()` ends by calling `reopen_submission_if_required()`. With
`attemptreopenmethod = untilpass` (what `assign_handler` falls back to, and carries from the source), a pass mark set in the gradebook
and a grade that fails, it calls `add_attempt()`. A marks pull of a failing mark therefore gave the student a second, `reopened`
attempt here that the source never described. It also made the pulled mark look missing: `mark_writer::local_grade()` reads the
**latest** attempt, which was now the new empty one, so the grade (still on attempt 0) was no longer found. That is how the first
test failure showed itself (`grade_here()` returned null), before I put the attempt count first to see the cause.

**Test first.** `marks_pull_test::test_a_failing_mark_does_not_reopen_the_assignment_here` sets the destination assignment to
`untilpass` with unlimited attempts and `gradepass = 50`, pulls a mark of 20, then checks there is one `assign_submission` row and
that the grade is found. It failed with "The pull added an attempt that the source never described. Failed asserting that 2 is
identical to 1."

**Fix.** New `classes/local/mark_assign.php`: `mark_assign extends \assign`, overriding the protected
`reopen_submission_if_required()` to return false. `mark_writer::write()` builds that instead of `\assign`. Everything else in
`update_grade()` is unchanged (the save, the gradebook push, the event). Chosen over the alternatives because it touches no setting
on the destination, does not depend on `get_instance()` (which returns a cached per-user clone, so changing it in memory would be
fragile) and leaves the rest of core's behaviour alone. The method signature `($userid, $submission, $addattempt)` is identical in
5.0, 5.1, 5.2 and 5.3 (checked in the four sources), and `update_grade()` calls it on all four.

**Not covered by the test, deliberately.** A passing mark never reopened anything, so the test does not need a control for it.
`ASSIGN_ATTEMPT_REOPEN_METHOD_AUTOMATIC` (reopen after every grade) would also have been stopped by the override; it is not tested
separately. The override is global to the pull: a mark pull never adds an attempt for any reopen method, which is the intent.

**Result.** phplint, phpcs, phpdoc, validate, savepoints exit 0 (5.1). PHPUnit, full suite: 680 tests, 3284 assertions, 1 skipped,
identical on 5.0, 5.1, 5.2 and 5.3 (679 before plus this test). With the fix undone the new test fails on 5.0, 5.2 and 5.3 as well as
5.1 (same message). **Behat was not run** for this change: it touches only the writer's choice of class, and the marks feature is
covered by the 33 PHPUnit tests in `marks_pull_test`; run it before a release.

**Lessons.**
- A test helper that finds "the latest attempt" can hide a bug by reporting a missing grade. Assert the count of rows first, then the
  content, so the failure message names the cause.
- Any call into `update_grade()` can have side effects beyond saving the grade (gradebook push, event, reopen). When a plugin writes
  through core to "bring a value across", list what else that call does.
- This is a bug in the shipped marks pull (v1.22.0 onward), not only a design risk. It needs a release note when the next version
  is cut (CHANGES.md and changelog.md are not updated yet).

**Next.** The design note's other open questions are still open; nothing else from it is built. Phase 0 is done.

## Phase 98 - Per-attempt marks, phase 1: the source side (no version bump; still v1.29.1-beta, build 2026110301), 2026-11-04

**Ask.** "Start phase 1" of `docs/DESIGN_ASSIGN_ATTEMPTS.md`: `allattempts` on both describing functions, `attemptnumber` on both
file functions, source tests, the version gate. The user had not answered the note's open questions; I built on the recommended
answers to 3 (marking workflow), 5 (opt-in switch) and 6 (reuse the capabilities), and said so in the note and the report.
An advisor review before coding changed four things, below.

**Built (source side only; nothing on the destination reads `attempts[]` yet).**
- `get_submissions` and `get_marks`: optional `allattempts` (bool, default false). Each student's entry keeps today's fields (the
  latest attempt carried) and, when asked, gains `attempts[]` (oldest first, each shaped like the entry) and `historyfingerprint`.
  `get_marks` adds `attemptsreason: workflowhistory` on an assignment under a marking workflow, where only the latest mark is known to
  be released (the workflow state is per student, not per attempt), so only it is described.
- `get_submission_file` and `get_mark_file`: optional `attemptnumber` (-1 = the old behaviour, exactly). A named attempt must be one
  `submissions::submitted_attempts()` returns (the same helper the description uses), never a draft or a reopened attempt; a named mark
  must be in `marks::marks_for()`, and its file must be listed in that mark's comment.
- New helpers: `submissions::submitted_attempts()`, `marks::marks_for()`, `local\attempts` (`FEATURE`, `enabled()`, `require_export()`,
  `history_fingerprint()`). `marks_for()` is `mark_for()` applied per attempt; a test shows the last of one is the other.
- **A source-side switch, `allowattemptsexport`** (settings page, two language strings, one error string). The design had the switches
  in Phase 5, but with the parameter live a site that already shares submissions or marks would answer for every attempt. Every path
  that names an attempt checks it after the submissions or marks checks, so it cannot be a way round those. The destination's pull
  switch stays in Phase 5.
- **`ping` returns `features`**, and says `attempts1` only when the switch is on. `ping_result` has `features` and `offers()`;
  `remote_client::ping()` keeps only plain words from it, so a source that predates it, or sends junk, offers nothing.
  **Changed from the design:** the note planned to compare `pluginversion` with a build number. A feature word needs no version bump,
  so an unreleased build can never become a gate target, and the number in the word is the shape of `attempts[]`. `grade_pull` already
  pings at the start of a pull and has a version threshold of its own (`MANUAL_MIN_VERSION`); the destination's use of the new word is
  Phase 3.

**What the advisor changed.** (1) The switch moved into this phase. (2) One shared helper per side, so the file functions cannot drift
from the descriptions. (3) The answer stays nested with today's fields at the top, because the Phase 96 merge keeps a username once per
assignment and a flat list would drop every attempt after the first; and the workflow signal is `attemptsreason`. (4) No version bump
and a feature word for the gate. (5) Multi-attempt states are built from rows (`add_attempt()` is protected): new fixture
`submission_fixtures::reopen()`; row counts are asserted before content (the Phase 97 lesson); no `gradepass` in source fixtures.

**Tests.** `tests/external/every_attempt_test.php` (19), `ping_test` (+1), `remote_client_test` (+1). They cover: oldest-first order
and the top-level latest; no trace of history without the parameter or from a caller that omits it (`assertArrayNotHasKey`); a draft,
a reopened attempt and an empty handed-in attempt not described and not hiding others; the history fingerprint moving when only an
earlier attempt changes; every attempt's mark, comment and files; an unmarked newer attempt and a draft's mark not described;
a mark with nothing handed in; the marking workflow reason; `marks_for()` vs `mark_for()`; the switch refusing both functions and
all four file paths, and not being a way round the submissions or marks switch; named-attempt file reads from the right attempt only,
never a draft/reopened/missing attempt, never a teacher; a file left behind by an emptied comment; ping features.

**Mutation checks (18, all caught).** Each of the four switch checks removed; the status filter in `submitted_attempts()`; each file
function ignoring the named attempt; the workflow branch dropped; the listing check for a named mark file; the top level taking the
first attempt (twice); the history fingerprint ignoring content; ping always empty, and ping ignoring the switch; the workflow reason
never said; history always given; features not cleaned; a named attempt below -1 allowed. One check that was missing a test (the listing
check in `get_mark_file`) got one after the mutation list was drawn up: the file's absence in the other attempt's item was already
refused by `get_file()`, so the check only matters for a file left behind, which is the new test.

**Result.** phplint, phpcs (also with `--max-warnings 0`), phpdoc, validate, savepoints exit 0. PHPUnit, full suite: 701 tests,
3382 assertions, 1 skipped, identical on 5.0, 5.1, 5.2 and 5.3 (680 before plus 21). **Behat not run**: the only pages touched are the
admin settings page (one new heading and checkbox); run it before a release.

**Traps.**
- `reset(marks::marks_for(...))` is a notice ("only variables should be passed by reference"); assign to a variable first. The suite
  passed with the notice, so run PHPUnit with `--display-notices` after writing a test.
- A phpcs *warning* does not fail `moodle-plugin-ci phpcs`; the exit code was 0 with a 133-character line. Check with
  `--max-warnings 0`, and read the file name in the output (I fixed the wrong line first).
- All 18 new tests passed on the first run. That is why the mutation list was run: a first-time green says nothing about whether the
  tests can fail.

**Not done.** The destination does not send `allattempts` or read `attempts[]` (Phases 3 and 4). No ledger change (Phase 2). The pull
switch, the preview and the privacy provider are Phase 5. The `PAIRS_PER_CALL` batch size still counts students, not attempts (noted
in the design as needing a test once the destination asks for every attempt).

## Phase 99 - Per-attempt marks, phase 2: the ledgers become per attempt (build 2026110401; release still v1.29.1-beta), 2026-11-04

**Ask.** "Start phase 2" of `docs/DESIGN_ASSIGN_ATTEMPTS.md`: both pull ledgers get an `attemptnumber` and their unique key changes from
(assignid, userid) to (assignid, userid, attemptnumber). The design called this the riskiest step: a unique key changed on tables
that already hold rows, with an upgrade nobody can take back.

**Built.**
- `db/install.xml`: `attemptnumber` (int 10, not null, default 0) on `block_coursesync_submission` and `block_coursesync_mark`; the
  unique index is now `assignid-userid-attemptnumber`. `db/upgrade.php` step 2026110401, `version.php` build 2026110401 (the release
  string is unchanged: nothing is released).
- The step, for each table: add the column if it is not there; fill it from the submission or grade row the ledger row points at (a
  `JOIN` that only touches rows that differ); add the new unique key if it is not there; drop the old one if it is there. The new key
  goes in before the old one comes out, so the table never has no unique key if it stops between them, and every part checks first, so
  it can be run again.
- `submission_writer` and `mark_writer` record `attemptnumber` of the row they wrote. The lookups by (assignid, userid) are left alone:
  until Phase 3 there is one row per pair, and changing them now would only risk a mark ledger row at attempt 1 being missed.
- Privacy provider: declares the field (two language strings) and exports it as `attempt`; the drift test lists it.

**Changed from the design.** The note said existing rows would be backfilled with 0. That is only right for submissions. A mark is
written to the student's latest attempt here (`local_grade()`), so a mark written when the student already had a second attempt here
is for attempt 1; 0 would have put the record on the wrong attempt and Phase 4 would have treated the real attempt-1 mark as having no
record. So the backfill reads the number from the row the ledger row points at, and leaves 0 only where that row has gone. The note
is corrected.

**Tests (first upgrade tests in the plugin).** `tests/upgrade_test.php` (5). The DDL cannot run inside a rolled-back test, so it uses
`preventResetByRollback()`, rebuilds the old shape (drops the column and the new key, adds the old key), inserts legacy rows, and runs
the real `xmldb_block_coursesync_upgrade()`. Rows: a submission record whose other-site attempt is 2 but which is attempt 0 here with a
newer attempt present; a mark record written to attempt 1; and records whose submission/grade are gone. They check: the numbers above; the key is for each attempt
(a second attempt records, the same attempt twice is refused with `dml_write_exception`, the old key is gone); running the step twice
changes nothing; finishing from "column added, rows not filled, old key still there", and with both keys in place; and that the
result matches what `install.xml` makes (`check_database_schema()`, plus the index definitions read from `install.xml` itself,
because that check does not look at keys). Also: a pulled mark records the attempt it went to (a destination with two attempts) and is
not duplicated on a second pull; the submission test checks the record says attempt 0.

**Mutation checks (10, all caught).** Backfill from `remoteattempt`; backfill skipped; old key kept; new key not unique; no guard on
the column, on the new key, on the old key; the mark writer not recording the attempt; the privacy export and the privacy metadata
each missing the field. **Not caught, by nature:** the submission writer not recording the attempt, because a pull always writes
attempt 0 and 0 is the column's default; it has no observable effect until Phase 3 writes other attempts.

**Result.** phplint, phpcs (`--max-warnings 0`), phpdoc, validate, savepoints exit 0 (11 upgrade blocks). PHPUnit, full suite: 707
tests, 3413 assertions, 1 skipped, identical on 5.0, 5.1, 5.2 and 5.3 (701 before plus 6). The schema-related tests (upgrade, privacy,
marks pull, submission pull, every attempt: 125 tests) also pass on **MariaDB 10.11** (Moodle 5.1), run by pointing the CI install's
`config.php` at a throwaway `mariadb:10.11` container and putting the config back; the unique key came out as
(assignid, userid, attemptnumber). The CI matrix has MariaDB rows, so this was worth doing before a push. **Behat not run**: no page
changed.

**Traps.**
- `upgrade_block_savepoint()` refuses to run when the stored version already equals its target ("Cannot downgrade ... from X to X").
  A test that calls the step again must `set_config('version', <old>, 'block_coursesync')` first.
- `xmldb_structure` has no `loadXMLFile()`; use `xmldb_file::loadXMLStructure()` then `getStructure()`. And `check_database_schema()`
  does not look at indexes.
- **A mutation can silently hit the wrong place.** The mutation "remove the field guard" survived, and a `throw` put in the same place
  did not fail any test, which was the clue: the text I matched also appears in an earlier upgrade step, and `str.replace(a, b, 1)`
  changed the first one. Re-aimed at the last occurrence, it was caught (every test errored with "Field attemptnumber already
  exists"). Check that a mutation's pattern is unique, or aim it deliberately.
- The test's own tear-down has to delete the ledger rows before it restores the shape: rows a test added for "a second attempt" point
  at the same submission, and the step (correctly) would put them back on one attempt and collide.
- In an `UPDATE` through `set_field()` in a loop the new key can collide in a half-filled state; filling before adding the key avoids
  it, which is why the order is column, fill, new key, old key.

**Not done.** Nothing reads more than one record per student and assignment yet (Phases 3 and 4). `CHANGES.md` and `changelog.md` are
not updated (no release); the Phase 97 fix and this schema change both need notes when a version is cut. The lookups by
(assignid, userid) in `submission_pull` and `marks_pull` are the first thing Phase 3 changes.

## Phase 100 - Per-attempt marks, phase 3: pulling every attempt of a submission (build 2026110401; release still v1.29.1-beta), 2026-11-04

**Ask.** "Start phase 3" of `docs/DESIGN_ASSIGN_ATTEMPTS.md`: the destination side for submissions - per-attempt classify and write,
the `latest` rule, conflict handling. An advisor review before coding made ten points; all are in the build.

**Built.** `submission_pull::preview/run(..., bool $allattempts = false)`; nothing in a page passes `true` yet (Phase 5).
- **Gates in the engine.** `check_allowed(course, true)` needs a new switch `allowattemptspull` (moved up from Phase 5, same reason as
  the export switch in Phase 98). Then a ping: its own error if it fails, `errorattemptssourceunable` if the source does not offer
  `attempts1`. **Changed from the design:** it refuses rather than falling back to latest-only, because a fallback gives less than was
  asked for and would run into the mixing guard.
- **Each attempt as the same attempt.** Source attempt *n* is written as attempt *n* with a record of its own. The student's records and
  rows are read once. `submission_writer::write(..., $allattempts)` writes the source's number, reuses an empty `new`/`reopened` row of
  that number (any such row: the first version reused it only when marked latest, and a row with `latest = 0` made a second row for
  the same attempt and hit the unique key), and afterwards in the same transaction gives `latest = 1` to the student's highest row and 0
  to the rest (`keep_one_latest()`).
- **Where the histories part.** The highest submitted/draft row here that no record points at, and that is not exactly the other
  site's attempt of that number, is the limit; attempts above it are left (`subreasonreopenedhere`).
- **No holes.** A failed transfer, a bad checksum, a file too big, a content type the assignment does not take, or the run's byte
  budget holds back the student's later attempts (`subreasonearlierskipped`).
- **The two ways of pulling.** A latest-only pull skips a student with a record above attempt 0 (`subreasonattemptsdone`), because it
  writes the newest as attempt 0 and would overwrite the real one. The latest-only path is otherwise as it was (one lookup now says
  attempt 0), and the existing 41 submission-pull tests pass unchanged. An every-attempt pull mends an untouched latest-only copy.
- **Wire.** `remote_client::get_submissions(..., $allattempts)` and `get_submission_file(..., $attemptnumber)` send the new
  parameters only when asked (an old source refuses unknown ones); calls hold at most `ATTEMPT_PAIRS_PER_CALL` = 100 pairs (an
  estimate, not a measurement). `submissions_result::from_response($data, $allattempts)` requires `attempts[]` for every student when
  asked, strictly ascending with no repeats, at most 100, each cleaned like the latest.

**Tests.** `tests/submission_attempts_pull_test.php` (19), `tests/submissions_result_test.php` (5), one in `remote_client_test`; the fake
source in `tests/local/source_on_this_site.php` now passes `allattempts` and `attemptnumber` through. They cover: three attempts
arriving as 0, 1, 2 with their own text and files, one record each and exactly one latest (rows counted first); a preview writing
nothing; files asked for by attempt; a second pull all "same"; one changed attempt updating only itself; a later attempt added and
becoming the latest; an attempt changed here kept while the others go on; work of its own at attempt 0 (the rest wait); work of its own
at attempt 1 (attempt 0 still comes, attempt 2 waits); identical work here not stopping later attempts; opened rows used; the mixing
guard both ways, including mending a latest-only copy whose record says `remoteattempt` 2; a failed transfer and a file too big each
holding back later attempts and the next pull carrying on; the two switches and the ping failing; a latest-only pull sending neither new
parameter and not pinging; smaller call groups; and the strict parsing of `attempts[]`.

**Mutation checks (21, all caught).** The guard removed, and too wide; the latest rule still applied; no limit found; identical work
counted as a limit; a failed transfer and a content problem not holding back; opened rows treated as work; the source not required to
offer it, and no ping; the pull switch unchecked; `keep_one_latest()` not called; the number not kept; an opened row reused only at 0;
the file not asked for by attempt; `allattempts` and `attemptnumber` always sent; the same group size; the list not required; a repeat
believed; an endless history believed. Each pattern was checked to match exactly once (the Phase 99 lesson).

**Result.** phplint, phpcs (`--max-warnings 0`), phpdoc, validate, savepoints exit 0. PHPUnit, full suite: 732 tests, 3559 assertions,
1 skipped, identical on 5.0, 5.1, 5.2 and 5.3 (707 before plus 25). **Behat not run**: no page changed.

**A trace for Phase 4.** With a scratch test (not kept): a mark pulled while the student had one attempt here, then a second attempt
added here as an every-attempt submission pull does, then a marks pull again - the second pull reports `skipped / markreasondeleted`
(the grade row is still there at attempt 0; `local_grade()` reads the latest attempt, now the new one, and finds none). Nothing is
damaged, but changes to that mark stop coming. **Phase 3 must not be released without Phase 4.**

**Traps.**
- A test that counted database reads to prove "not a query per attempt" measured the wrong thing: in these tests the "source" is the
  same database, so the source's own reads were counted too. It was removed rather than kept; the one-read-per-student rule is by
  construction (two `get_records` before the loop), not tested.
- `+` on arrays keeps the left side: `$this->student(...) + ['attempts' => []]` did not empty the list, so a refusal test was passing
  for no reason until it failed the other way. Use `array_merge()` to override.
- phpcs: `if (<multi-line call>) {` is refused ("first expression must be on the line after the opening parenthesis"); assign the
  result first. A new language string must also be in alphabetical order by the whole key: `errorattemptsourceoutdated` sorts before
  `errorattemptspulloff` (after `errorattempts`, `o` is before `p`).

**Not done.** Nothing on the marks side (Phase 4). No page, preview grouping or history count (Phase 5): a preview lists one entry per
attempt, and the history counts entries. `maxattempts` lower than the number of attempts is written anyway, with no warning yet. Not
tried against a real pair of sites; the batch size is unmeasured. A limit at *m* when the source has no attempt *m* but some above it
leaves those attempts (noted in the design).

## Phase 101 - Per-attempt marks, phase 4: pulling every attempt's mark (build 2026110401; release still v1.29.1-beta), 2026-11-04

**Ask.** "Start phase 4" of `docs/DESIGN_ASSIGN_ATTEMPTS.md`: the destination side for marks - per-attempt classify and write, and the
marking-workflow reason. Phase 100 had ended with a warning that Phase 3 must not be released without this. An advisor review before
coding made four blocking points; all are in the build.

**Built.** `marks_pull::preview/run(..., bool $allattempts = false)`; no page passes `true` yet (Phase 5).
- **Gates and wire** as for submissions: `allowattemptspull`, the ping offering `attempts1` (refused, not cut down), `allattempts` and
  `attemptnumber` sent only when asked, `ATTEMPT_PAIRS_PER_CALL` pairs per call. `marks_result::from_response($data, $allattempts)` requires
  `attempts[]` when asked, strictly ascending with no repeats, at most 100, each held to what the latest mark is; `attemptsreason` is kept
  only if it is `workflowhistory`. The fake source now passes the new parameters through for marks and mark files (Phase 3 had done only the
  submission pair).
- **Each mark on the same attempt.** `mark_writer::write(..., $allattempts)` uses `get_user_grade($userid, true, $n)`. I read in core that this
  calls `get_user_submission(..., true, $n)`, which creates a submission row if there is none at *n* (an existing row comes back
  unchanged). So the engine only writes where attempt *n* exists here as `submitted` or `draft`; the exception is a student with no work
  here at all, who is marked at attempt 0 as before.
- **Pairing.** If the student has submission records here, a mark goes only onto an attempt recorded as pulled from that same source
  attempt, and the record must point at the row that is there now (`markreasonmismatch`). That keeps a mark off the student's own
  different work, off a latest-only copy, and off a row that replaced what was pulled. Without any submission records, pairing is by number
  alone, as it always was for the latest. Documented in the design note, including the limit that a submissions pull which wrote nothing
  looks the same as one that never ran.
- **Per-student state only for the newest attempt (advisor point 1).** `update_grade()` keeps an earlier attempt out of the gradebook, but
  `mark_writer::write()` also released the workflow state and took away a grade sync's override: both are about the student, not the
  attempt. Both, and the preview's "released" line, now happen only when the attempt written is the newest *here* (from the rows here, not
  the source's numbering). Writing is oldest first.
- **The latest-only guard.** A latest-only marks pull now leaves a student alone (`markreasonattemptsdone`) with several mark records, or
  any submission record above attempt 0 - the exact case traced at the end of Phase 3. The guard is before the lookup of the record, which
  can now find several rows (advisor point 2); the traced scenario is a real test, not a scratch one.
- **Decisions the advisor left to me.** The gradebook lock is checked for every attempt, not only the newest: an earlier write would not
  touch the gradebook, but a locked grade means nobody wants it changed, and the cost is a skipped history. A mark that fails leaves
  no hole, so there is no hold-back (a failed file on attempt 1 does not stop attempt 2: tested). The assignment-level note for a source
  marking workflow does not stop the students being worked through; the history counts it as one skipped entry per assignment, as it
  counts every whole-assignment reason.

**Tests.** `tests/marks_attempts_pull_test.php` (21), `tests/marks_result_test.php` (6); the batching test in `remote_client_test` now
covers marks as well as submissions. The 34 existing `marks_pull_test` tests pass unchanged (advisor: the regression check). Every pull test
asserts the student's submission row count and that exactly one row is latest. They cover: three marks arriving on attempts 0, 1, 2 with
comments and files, a record each, the gradebook showing only the newest; a preview writing nothing; files asked for by attempt; a second
pull all "same"; a change to an earlier mark updating it while the gradebook does not move; a mark changed here kept; an earlier mark
leaving a grade-sync override and the workflow state alone, and the newest mark then releasing both (preview and pull); no attempt made up
for a mark; a student with no work marked at attempt 0 only; a latest-only copy of the work, the student's own work, and a replaced row not
being marked; the latest-only guard from both of its causes (the traced scenario, and several marks with no submission ever pulled); a
latest-only copy mended; a source marking workflow; a failed file not holding back the others; the lock stopping every attempt; the two
switches and a failing ping; and a latest-only pull sending nothing about attempts.

**Mutation checks (24, all caught).** Pairing: no attempt made up when there is no work, an attempt that need not exist, any work will do,
the same row not required, another attempt will do. The guard's two causes. The record not kept per attempt; an earlier attempt looked up as
the latest. The preview counting an earlier mark as releasing; the writer releasing the workflow and the override for an earlier mark. The
workflow note not made. The two switches, the offer and the ping. Writing to the latest attempt; the file not asked for by attempt;
`allattempts` and `attemptnumber` always sent. The list not required, a repeat believed, an endless history believed, any reason kept.
**Three survived the first time, and each was a missing test, not a missing check:** the new test for the row-identity comparison had never
been added (my edit script asserted on an anchor that was not in the file and stopped without writing - twice; read the failure of the
script, not just the test run after it), the "several marks" guard was hidden by the "later work" guard in the same test, and the preview's
override line was never checked for an earlier mark. All three now have tests.

**Result.** phplint, phpcs (`--max-warnings 0`), phpdoc, validate, savepoints exit 0. PHPUnit, full suite: 759 tests, 3724 assertions,
1 skipped, identical on 5.0, 5.1, 5.2 and 5.3 (732 before plus 27). **Behat not run**: no page changed.

**Traps.**
- An entry's `attempt` is the *source's* attempt number, not where it was written: a latest-only mark for source attempt 2 written to
  local attempt 0 is reported under 2. Two of my expectations had it wrong.
- A script that edits a test file by `str.replace` after an `assert anchor in s` fails silently if its output is not read - the next
  command (the test run) still ran, on the old file. Check that "written" was printed.
- `ping`, `get_marks` and `get_mark_file` in the fake source each need the new parameters passed through; a fake that drops them makes
  every-attempt tests pass or fail for the wrong reason.

**Not done.** No page, preview grouping or history count (Phase 5). Not tried against a real pair of sites; the batch size is unmeasured.
The latest-only marks pull now makes two more queries per student (the guard), and the every-attempt pull reads a student's rows and
records once - the per-student queries of the parked Finding 4 are not made better or much worse. After the *destination's own* teacher
reopens an assignment, a latest-only marks pull still reports a mark it pulled as "removed here" (as v1.22.0 did): not about this
feature, left. **With Phases 3 and 4 both built, the feature is complete in code but reachable only from code**; Phase 5 adds the pages. It
should not be released before Phase 5, and a release needs `CHANGES.md` and `changelog.md` to say so, along with the Phase 97 fix.

## Phase 102 - Per-attempt marks, phase 5: the pages, the history and the docs (build 2026110401; release still v1.29.1-beta), 2026-11-04

**Ask.** "Start phase 5" of `docs/DESIGN_ASSIGN_ATTEMPTS.md`: make the all-attempts pull reachable. After Phases 3 and 4 it worked only from code.

**Built.**
- **The choice.** `submissions.php` and `marks.php` take `allattempts` (`PARAM_BOOL`). A small GET form above the preview, **Include every
  attempt each student handed in, not only the latest** and **Update the preview** (`attempts::choice_form()`), asks for another preview and
  writes nothing; it is offered only where `allowattemptspull` is on. The confirmation carries the choice as a hidden field next to the
  sesskey. The engine still checks the switch, so a value forced into the URL meets `errorattemptspulloff`. When the source cannot, the error
  has a link, **Preview the latest attempts instead**.
- **The preview.** A student's entries are sorted together, by assignment, student, then attempt. The counts are labelled as attempts. The
  marks tables gain an **Attempt** column in this mode only. The "done" messages say "attempts" too.
- **A warning is not an outcome.** `grade_pull_result::$warnings` (and `warn()`) carry notes that stop nothing and are not counted. The one
  use: an assignment here that allows fewer attempts than the source has (`submissionswarnmaxattempts`), shown in the preview and after the
  pull, with every attempt written all the same. That settles the design's open question 4 as "write anyway and warn". It is computed in the
  engine, once per assignment.
- **History.** `grade_pull_result::$everyattempt`; `history::record_grade_pull()` marks each activity `every`; the history page then words the
  counts "Submission attempts pulled" / "Mark attempts pulled". Counts only: the test checks neither a username nor the word "attempt" is in
  the stored record.
- **Docs.** TEACHER_GUIDE (two new subsections and the history paragraph), INSTALL, REMOTE_SETUP (step 11), PILOT_CHECKLIST, DEVELOPER (a map
  of the feature) and SECURITY (the gates, the hostile-source rules). They say "a release that has this feature": no version number is
  chosen, and the first version of the docs said "v1.30.0" until I noticed nobody had picked it and took it out. **At release the wording
  needs the real number, and `CHANGES.md` and `changelog.md` need notes** for the Phase 97 fix, the Phase 99 schema change and this feature.
- **Behat steps.** `Course Sync attempts (sharing|pulling) is switched on`; `"user" has handed in a further attempt "text" to "A" of "C"`
  (rows as `add_attempt()` makes them, then the data generator's `create_submission`); `the synced "A" in course "C" allows N attempts`;
  `"user" has N attempts in the synced ..., the last of them the latest`; `"user" has a mark of N for attempt M in the synced ...`.

**Tests.** `tests/behat/assignment_attempts_pull.feature` (5 scenarios): pulling every attempt of a submission (the default preview shows only
attempt 2, the choice shows 1 and 2, previewing writes nothing, the pull says "Submission attempts pulled: 2", the history says the same as
attempts, a latest-only preview then leaves the student alone with its reason); the mark of every attempt (the latest-only marks preview skips
with its reason, the Attempt column, each mark on its own attempt); a source that cannot share (the error and the way back); the warning; and
the choice not offered where this site has not allowed it. PHPUnit: the history record, warnings not being outcomes, `attempts::choice_form()`
(offered only where allowed, GET, carries the page's parameters), the warning from a real pull (3 attempts against a limit of 2, 3, 5 and
-1), `everyattempt` on both pulls.

**Mutation checks.** PHPUnit side: covered by the earlier phases' lists plus the tests above. Behat side, 10 breakages of the UI code, run
against the feature: the confirmation form dropping `allattempts` (submissions and marks separately), the choice always offered, warnings not
shown, the history not saying attempts, no way back to the latest, the marks page without its Attempt column (cells and header
separately), the page ignoring the choice, the counts note missing. **One survived: the marks table's Attempt *header***, because the
scenario only looked at the cells; a header check was added and the mutation caught.

**Result.** Static checks (phplint, phpcs `--max-warnings 0`, phpdoc, validate, savepoints) exit 0. PHPUnit, 5.1: 764 tests, 3769 assertions,
1 skipped (759 before plus 5). Behat, 5.1: 57 scenarios (52 plus 5), 1412 steps, passed. **5.0, 5.2 and 5.3** (Docker sites, one at a time because Selenium allows one
session): PHPUnit 764 tests, 3769 assertions, 1 skipped, and Behat 57 scenarios, 1412 steps, passed on each - identical to 5.1.

**Traps.**
- `pkill -f "php -S 127.0.0.1:8001"` run from a shell whose own command line contains that text kills the shell (exit 144) before anything
  after it runs. Use `pkill -f "[p]hp -S ..."`.
- Behat step docblocks cannot be wrapped, and phpcs has a 132-character limit on them. Use positional groups `([^"]*)` rather than
  `(?P<name>[^"]*)` where the pattern is long; named groups bind by name to the method's parameters, positional ones by order.
- A moodle_url's `params()` plus `out_omit_querystring()` is how a GET form carries a page's own parameters; `html_writer` escapes the
  values, which come from `required_param(PARAM_INT)` anyway.
- A scenario step like `"//table[...]/td[3]" should not exist` is a weak way to assert "this column is absent": the unchanged table has a
  third column too. Assert the header text instead, or the reason the table is not there.

**Not done.** No per-assignment choice (the choice is for the whole pull). No warning on the marks page for the attempt limit (a mark is written
onto an attempt that exists already, so the limit is not what constrains it). Not tried against a real pair of sites; the batch size is
unmeasured. Not pushed, tagged or released; no version bump.

## Phase 103 - Release notes for the every-attempt feature (no code; version.php still v1.29.1-beta, build 2026110401), 2026-11-04

**Ask.** "Update the release notes first", before bumping the version and pushing.

**Done.** `CHANGES.md` now holds the notes for the next release and `changelog.md` has the same entry at the top, headed
**Unreleased (build 2026110401, v1.30.0-beta, 2026-11-04)**. It covers everything unreleased since v1.29.1-beta (tagged 2026-11-03):
the every-attempt feature (Phases 98-102: two new switches, the optional web service parameters, the `ping` feature word, the
schema change in Phase 99, the pages), the performance changes (95, 96), the fix for a failing pulled mark adding an attempt (97) and
the two LOW findings from the security review (94). Phase 93 (a test) was already pushed and is not user-visible.

**Decisions I made, to be confirmed.**
- **The version number, v1.30.0-beta.** A new feature with a schema change is a minor version here (v1.28.0 and v1.29.0 were), and the
  build 2026110401 is already in `version.php` from Phase 99. `version.php`'s *release string* is **not** changed yet; it still says
  v1.29.1-beta. The docs say "a release that has this feature" until the number is confirmed.
- **The heading says Unreleased** because it is: it becomes a plain `## v1.30.0-beta (build 2026110401, <date>)` when it is tagged. The
  date is the commit date, as the file says, so it may need changing.

**Corrected.** `changelog.md` still headed v1.29.1-beta and v1.29.0-beta "Unreleased" although both are tagged (2026-11-03 and 2026-11-01).
Their headings now match the earlier ones. The same slip is easy to repeat: when a version is tagged, take "Unreleased" out of its heading.

**Checked.** Each number in the notes against the code or the logs: the 400 and 100 pairs per call, the 512 MB limit, the 100-attempt cap,
which pages raise the limits, the test counts (764 PHPUnit, 57 Behat, on 5.0-5.3). One claim was softened: "PostgreSQL 17" became
"PostgreSQL (17.11 on the main test site)", because the version of the Docker sites' databases was never looked at.

**Not done.** The notes do not say the feature has been tried between two real sites, because it has not; the notes say so.

## Phase 104 - Version bump to v1.30.0-beta (build 2026110401), 2026-11-04

**Ask.** After the release notes (Phase 103), "show me the bump commit's files and message", with v1.30.0-beta confirmed as the number.

**Done.** `version.php`: `$plugin->release` is `v1.30.0-beta`; the build, 2026110401, had been bumped in Phase 99 with the schema change, so it
does not move. The "Unreleased" headings in `CHANGES.md` and `changelog.md` became `## v1.30.0-beta (build 2026110401, 2026-11-04)`.
Everything that said "a release that has this feature" or "not yet released" now names the version: INSTALL, PILOT_CHECKLIST, SECURITY,
DEVELOPER. The design note's status line said **"proposed, not built"** - it had said so since Phase 98 - and now says it was built in
v1.30.0-beta and that every open question was settled by its recommendation. The README, which still described submissions and marks as
"the latest handed-in attempt" only, gained a sentence on every attempt and the five function rows that changed (`ping`, `get_submissions`,
`get_submission_file`, `get_marks`, `get_mark_file`).

**How the places were found.** `grep` for `v1.29.1`, "release that has", "not yet released" and "Unreleased" outside the history files
(LEARNFROMME and the older changelog entries keep their old versions on purpose: they are what was true then). The README and the design
note's status line were not on the list I started with; the README was found by reading it, the status line by reading the first lines of
the design note.

**Not done.** No tag, no push, no GitHub release; the commit message says so. The date in the heading is the commit date and may need
changing if the tag is made on another day.

## Phase 105 - Live trial of v1.30.0-beta between real sites (no code change; v1.30.0-beta is released), 2026-11-04

**Ask.** "Try it on a real pair of sites." The release notes said it had not been. **What "real" means here:** the Docker test sites, which are
separate Moodle installs with their own databases, talking HTTPS with a certificate checked against a local CA and a real web service token. I
have no access to the user's pilot sites. No production-sized site, no real network latency.

**1. A real upgrade, on five sites.** Sites A and B were at plugin version 2026110101 (v1.28.0) and D, E, F too. `admin/cli/upgrade.php` ran the
2026110401 step on all five (Moodle 5.0.11, 5.1.7, 5.2.4, 5.3): clean. Site A held real legacy records (3 submission, 2 mark, all attempt 0, pointing
at attempt-0 rows): they were kept, `attemptnumber` 0, and the unique key in PostgreSQL is now on (assignid, userid, attemptnumber).

**2. One pair end to end, B (5.1) to A (5.1).** A source built the way a teacher builds one (mark, then "allow another attempt" through
`update_grade($row, true)` - `process_add_attempt()` is protected and wants a sesskey, so that is the public route the grader form uses), 4 students
x 3 attempts, files for some, one attempt left unmarked. The destination connected with the real token, copied the assignment with the real
`syncer::run`, and pulled. Checked against what the source builder made: every attempt's text, file, status, mark, comment, the one latest flag,
the records and the gradebook. A preview wrote nothing; a second pull found everything "same". The verification was given a wrong expectation (no
files) to see it fail, and it did.

**3. Scale, the figure that was only an estimate.** Per describing call (100 pairs at most), time on the source over HTTPS:

| Source | Calls | Slowest call | Largest answer |
| --- | --- | --- | --- |
| 300 students x 3 attempts, every attempt | 3 | 0.16 s | 109 KB |
| 300 students, latest only (one call of 300) | 1 | 0.18 s | 81 KB |
| 100 students x 12 attempts | 1 | 0.48 s | 334 KB |
| 100 students x 100 attempts (the most the code accepts) | 1 | 3.8 s | 2.5 MB |

About 0.4 ms per attempt, linear, so the worst case the code allows is about 5x under the 20 s limit **on this VM with a warm database**. A normal
history (a handful of attempts) has a margin of 40x or more. A host several times slower with a very long history could still get near it.
The whole pull of the 100 x 100 source (10,000 attempts, 3,400 files, 9,975 marks) was verified correct: 156 s for the submissions, 30 s for the marks
on the command line; 210 s and 37 s through the page. Nearly all of it is the 3,402 one-file calls (0.05 s each).

**4. All 12 pairs of 5.0 / 5.1 / 5.2 / 5.3** (6 students x 3 attempts): the same verification, 12 of 12 passed. Source `ping` reported `attempts1` each time.

**5. The pages, over HTTPS with a logged-in session** (site E, 5.2, source B): 28 checks - the box is offered, the default preview lists 6 students and
the every-attempt preview 18 rows, the intro and the "counts are of attempts" note, the box stays ticked, the confirmation carries the choice, a
confirmation **without the sesskey is refused**, the pull message, a repeat pull "Nothing would change", the latest alone leaves the pulled students alone
and says why (submissions and marks), and the history reads "Submission attempts pulled: 18 ... Mark attempts pulled: 17" with no student names. 28 of 28.

**6. Two things only a real web request can show.** (a) The 10,000-attempt pull took 210 s through the page on a site whose web PHP has no
`max_execution_time` set (the default 30 s): it finished, so `long_run::begin()` works. (b) While a 19 s pull ran, a second page in the same session
answered in 0.1 s: the session lock is released. The command-line runs cannot show either (no time limit, no session).

**7. Source switch off.** With the source's every-attempt switch off, both pulls were refused with `errorattemptssourceunable`, no row changed, and the
latest-only preview still worked; switched back on, they ran.

**8. Cleanup.** The trial's courses and users (300 on three sites) were deleted. Site A went back to exactly its original 3 submission and 2 mark
records, so deleting a course and a user removes the pull records as designed. No history row for a deleted course was left by the trial (one on site E,
from 2026-11-01, was already there).

**Traps.**
- A CLI script that uses the data generator needs `lib/testing/generator/lib.php` and `module_generator.php` as well as `data_generator.php`
  ("Class testing_module_generator not found").
- On D, E and F the sync account's role is `syncrole`, not `coursesyncservice` (A and B). I granted the export permissions to the wrong role first, noticed
  because "users holding it at system level: none", and took them back before granting to the right one.
- Site F did not allow calls to the other sites' ports (`curlsecurityallowedport`); a destination there could not reach them until it was widened.
- Passing a Guzzle `on_stats` recorder in an injected `http_client` changes nothing about the request: timeout, TLS verification and the pinned address are
  per-request options in `remote_client::call()`.
- `pkill -f` and `pgrep -f` with a pattern that also occurs in your own command line match your own shell.

**Changed on the test sites and left that way:** the plugin is upgraded to 2026110401 on all five; B, D, E, F share every attempt (and D, E, F share
submissions and marks); A, D, E, F allow pulling every attempt; the export permissions are on `syncrole` on D, E, F; F's allowed ports include the others'.

**What this does not show.** Real latency or a production database; MariaDB or MySQL live (every site here is PostgreSQL 17; MariaDB was covered by
PHPUnit and CI); a source from before this version (all five run it - the refusal path is the same code as the switch-off case but the "no `features` at
all" shape is PHPUnit-only); the user's own pilot sites.

**Worth saying in the release notes.** A pull of thousands of attempts is one web request that can run for minutes (3½ minutes for 10,000 attempts here).
It finished inside Apache's 300 s, but a reverse proxy with a shorter timeout would cut the request. Nothing is lost: each attempt is written in its own
transaction and the next pull carries on from where it stopped. The sentence "Not yet tried between two real sites" is now out of date.

**Follow-up - release notes updated (same day).** `CHANGES.md` and `changelog.md` for v1.30.0-beta no longer say "not yet tried between two real
sites" or that the group size is an estimate. They now say what was tried (five installs, 12 pairs, the 10,000-attempt pull, the measured 3.8 s
worst-case call against the 20 s limit), that a very large pull is one long request that a shorter proxy timeout could cut (and that a cut pull
keeps what it wrote), and what was **not** tried (a production-sized site, real network delay, live MariaDB/MySQL, a source from before this
version, and cutting a long pull off part-way - the last is the design's behaviour, each attempt in its own transaction, but I did not kill a
request to see it). The published GitHub release body and the tag are unchanged: they still carry the earlier wording.

## Phase 106 - Collapsible sections on the Choose page (not yet released; version.php still v1.30.0-beta), 2026-11-05

A teacher asked for the sections on the "Choose what to copy" page to fold away, to scroll less. The page already had
collapsible *groups* (New / Changed / Already here / Question content, native `<details>`), and already had a heading row
per course section inside each table, but the heading did nothing.

**What was built.** The section heading row (`tr[data-coursesync-group]`) now holds a toggle button (`aria-expanded`, a count
badge, a caret from `styles.css`) and a **Select this section** button. Closing a section sets `hidden` on its rows - they
stay in the form, so what is ticked in a closed section is still sent. **Expand all** / **Collapse all** sit beside Select
all / Select none (Expand all also opens the groups). A section starts **open** if it holds a new or changed activity or a
collision; the rest start closed - but only when something is new or changed somewhere (`$attention`). With nothing new, every
section starts open, so the page that used to show everything still does. Without JavaScript everything stays open. Files:
`sync.php`, `amd/src/choose.js` (+ build), `styles.css` (new), three strings, `docs/TEACHER_GUIDE.md`,
`tests/behat/sync_choose_sections.feature` (5 scenarios).

**Why not `<details>` per section.** A section's rows live in one table with the other sections; `<details>` cannot sit inside
a `<tbody>`, and splitting into a table per section would have changed the markup the existing Behat steps rely on. Toggling
`hidden` on rows keeps the markup as it was.

**Trap hit.** The scenario "Expand all and Collapse all" failed on 5.3 only: `I press "Expand all"` picked another "Expand
all" button on the page (5.3 has one outside the form), so nothing on our page opened. Fixed by scoping the step to
`#coursesync-choose`. The same words in a button label can match a core control on a newer Moodle: scope button steps.

**Checked.** Static: phplint, phpcs --max-warnings 0, phpdoc, validate, savepoints, grunt amd (build copied back), gherkinlint.
Behat 62 scenarios (57 + 5 new), 1537 steps on 5.0, 5.1, 5.2 and 5.3 (the 5.3 run after the scoping fix: the new feature on all
four, 5/5 each). Mutation checks: with every section forced open, 2 scenarios fail; with "Select this section" ticking nothing,
1 fails. Not done: PHPUnit (nothing server-side changed except markup), a real browser look at the caret and spacing,
a very long course.

## Phase 107 - Choosing which grades to pull, and a section per student (v1.32.0-beta, build 2026111001, not committed), 2026-11-10

A teacher asked for two things on the Pull Grades page: tick which grades come across (some are not needed), and put them
in collapsible sections by student account.

**What was built.** `grade_pull::run()` and `attempt_pull::work()` take a last parameter `?array $chosen` (null = everything,
so every existing caller and test is unchanged). A key per grade/attempt, `grade_pull_result::key()`, is a sha1 of
kind, cmid, remote item id, item number, username and attempt number - never a row id, because a manual grade item a
preview would create has none yet. The key only narrows: it is checked after the pull has worked out ADD/UPDATE itself, so a
forged key, one for a student outside the groups, or one for a conflict writes nothing. An unticked entry becomes SKIPPED
(`gradeskipnotchosen` / `attemptskipnotchosen`), writes no ledger row and so is offered again. `grades.php` builds one
`<details>` per student (grades and attempts together), a toggle-all checkbox per student and for the page via core's
`core/checkbox-toggleall` (no new JavaScript), and a hidden `picking=1` so that "nothing ticked" is told from "an older
form". Files: `grades.php`, `classes/grade_pull.php`, `grade_pull_result.php`, `attempt_pull.php`, lang (18 added, 12 dead
list-heading strings and 2 button strings changed), `tests/grade_pull_test.php`, `grade_pull_quiz_test.php`, the grade and quiz
attempt Behat features, TEACHER_GUIDE, CHANGES, changelog.

**Data-loss trap, found by the advisor before coding.** A quiz whose attempts come across has the earlier grade override
released (taken away) so the quiz works the grade out itself. With one of a student's attempts unticked, releasing the
override leaves them with no grade at all. The release is therefore skipped when any of that student's attempts at that
quiz was left out (`grade_pull_result::attempt_left_out()`), and also when the release row itself is unticked.

**Traps hit.**
- `checkbox-toggleall` calls its roles `master`/`slave` before Moodle 5.1 and `toggler`/`target` from 5.1 (the old names
  still work there but warn). Using the new names everywhere passed on 5.1/5.2/5.3 and failed only on 5.0 - the JavaScript
  Behat scenario caught it. Fixed with `$CFG->branch >= 501`.
- Behat `the field "..."` finds a checkbox by its `<label>` text, not by `aria-label`: the boxes got visually hidden labels.
  There is no `I uncheck` step in Moodle's Behat - use `I set the field "..." to ""`.
- Existing Behat steps read `coursesync-grades-written` tables and a button called "Pull the grades (1)"; both are gone, so
  `"Pull the grades" "button" should not exist` would have passed vacuously. The steps were rewritten and the negative checks
  now name the new label.
- A `grade_here()->finalgrade` on a grade row that was never created is a PHP warning, not a failure: the tests use a
  helper that says whether any grade exists.
- A mistyped `--config` path made `behat` prompt for a context and wait on stdin for ten minutes. Always `</dev/null`.
- `phpunit/behat init` on the Docker sites fails inside `composer self-update` (the checkout's `composer.phar` is root's):
  use `--no-composer-self-update`, as `www-data`, and do not run it as root on the shared checkout.
- `jq` is not installed here; the doctor's first parse check reported "BAD" for two perfectly good files.

**Checked.** PHPUnit 771 tests (764 + 7 new) on 5.0, 5.1, 5.2 and 5.3. Behat `grade_pull` 6 scenarios / 189 steps (the
JavaScript one among them) and `quiz_attempt_pull` 2 / 75 on all four. phplint, phpcs `--max-warnings 0`, phpdoc, validate,
savepoints clean on 5.1. Mutations, each caught: gate on the grade write removed (2 tests fail), release coupling removed (1),
gate on the attempt write removed (2), null no longer meaning "all" (8 fail). **Follow-up, same day:** `moodle-plugin-ci grunt
--max-lint-warnings 0` (bare, on the CI copy) failed on `grade_pull.feature`: `no-multiple-empty-lines`, a second blank line
at the end of the file that I had written myself - the v1.26.0 trap again, caught before any push. Fixed; grunt then exit 0
with the JavaScript build identical to the source. The whole Behat suite then passed: 65 scenarios / 1634 steps on 5.0, 5.1,
5.2 and 5.3. **Not done:** the release-row-unticked gate has no mutation of its own; no look at the page in a real browser;
no pull between two real sites.

## Phase 108 - Escaping miss in Phase 107 found by the security review, fixed in v1.32.1-beta, 2026-11-10

After v1.32.0-beta was pushed and released, the automated security review of the commit flagged `grades.php`: the labels of the
new tick boxes (`html_writer::checkbox()` does not escape its label) were built from `$section['name']`, which for a student
with no match here is the **username the other site sent** - remote data. The section title next to them already used `s()`,
so the page escaped the same value in one place and not in two others. Valid finding; the repo's own rule (escape remote data
at render time) was already known and I still missed it because the name looked like a display name, not a remote value.

**Fix.** One `$safename = s($section['name'])` per section, used for the title and both label strings (`grades.php`). Version
bumped to v1.32.1-beta (build 2026111002); the release was already public with the flaw, so a new release rather than a rewrite.
**Lesson.** When a value goes into any string handed to `html_writer`, ask where it came from, not what it is called;
`checkbox()`/`label()` take raw HTML. **Trap in the release itself:** a script that did `open(f,'w').write(open(f).read()...)`
truncated `CHANGES.md` to nothing before reading it; caught at once (`ValueError`, then `wc -c` = 0) and restored with
`git checkout -- CHANGES.md`, which worked only because the file was committed. Read first, write second.
**Not done:** no test with a hostile username (the page cannot be rendered from PHPUnit, and the Behat source would need a
student whose username cannot exist here); verified by reading and by the existing scenarios. phpcs clean, grade and
quiz-attempt Behat 8 / 264 on 5.1.

## Phase 109 - Choosing which submissions and marks to pull, a section per student (v1.33.0-beta, build 2026111301, not committed), 2026-11-13

**Ask.** "For pulling assignments, can we make them selectable ... and put them into collapsible sections based on the
student's account." The Submissions and Marks pages already had one tick box per *assignment*, so the first question was what
"selectable" meant. Asked the user: per student's work (chosen, and for every-attempt pulls one box per attempt), on both pages.

**What changed.** `submission_pull::run()/preview()` and `marks_pull::run()/preview()` take a last parameter `?array $chosen`
(a set of `grade_pull_result::key()` values; null = everything), kept beside the old `$only` (assignments, still used by
tests). The key already included the attempt, so no new key was needed. The check sits where a write would begin
(`write_one()` for submissions, after `classify()` in `pull_mark()`): a line that would be ADD/UPDATE and is not in the set
becomes SKIPPED `subreasonnotchosen`, **before** any file is fetched or any of the 512 MB budget is taken, and no ledger row is
written. A new `classes/local/student_sections.php` draws the `<details>` per student, the per-line and per-student tick boxes
and the select-all (roles `master`/`slave` before 5.1, `toggler`/`target` from 5.1); both pages use it, `grades.php` is
untouched. The page forms send `pick[]` (`PARAM_ALPHANUM`) and `picking=1`, no longer `chosen[]` (`PARAM_INT`).

**Decisions.**
- *A form that says nothing pulls nothing.* Pull Grades treats a POST without `picking` as "everything" (old links); these
  two pages always refused an empty tick, so they keep that: no `picking`, or no keys, shows "Nothing was ticked".
- *Submissions: an unticked attempt that would be written holds back the later ones* (`subreasonnotchosen` is in `STOPS`),
  the same rule as a failed transfer, so a student's history has no hole. An attempt that is already the same has no box and
  holds nothing back. *Marks: each attempt on its own*, because `pull_attempt_marks()` has no hole rule ("a mark that cannot
  be brought leaves no hole to guard against").
- Ten strings that only the old three tables used were removed, seven added, and the button texts now say "work" and "marks".

**Traps hit.**
- The advisor's point that mattered: `write_one()` takes the file bytes off the budget *before* it looks at `$run->write`, so a
  not-chosen check placed after it would let unticked work push ticked work into `subreasonrunlimit`. There is a test for it.
- My first `lang` edit sorted the whole `$string` block and asserted the block held only strings; it holds comments, so the
  assertion stopped it before it wrote anything. The second version removed lines and inserted each new one at its sorted
  position, then checked the whole file is sorted with no duplicates (531 keys).
- phpcs caught what I wrote: four test files ended in two newlines (I appended with an extra `'\n'`), and four lines over 132
  characters in the new pages and helper. Fixed after the Behat run finished, not during it (the sites bind-mount the plugin).
- Behat found nothing wrong with the new pages, but five features needed rewriting: they read the old per-outcome tables
  (`coursesync-submissions-written` and friends) and the "Pull {assignment}" boxes. They now use the same ids as Pull Grades
  (`#coursesync-student-section-N`, `#coursesync-student-N`) and "Pull Essay one for Sam Student" labels. Student sections are
  ordered by name, so Sam is 1 and Sue is 2.
- The student's name goes into the tick-box labels through `s()` once per section, as the Phase 108 lesson says.

**Checked.** PHPUnit 779 tests on all four Moodle versions (771 + 8). Mutation: with the not-chosen check made unreachable in
both pulls, 7 of the 8 new tests fail (the eighth, "an attempt already here does not hold back the later ones", is meant to
pass both ways). Behat 67 scenarios / 1707 steps on 5.0, 5.1, 5.2, 5.3; after the line-length reformat the three assignment
features (15 scenarios) again on 5.1. phplint, phpcs `--max-warnings 0`, phpdoc, validate, savepoints, grunt clean.
**Not done:** no pull between two real sites; no look in a real browser; Pull Grades still has its own copy of the section
code (it could use `student_sections` later).

## Phase 110 - Removed submissions are offered again (v1.34.0-beta, build 2026111302, not committed), 2026-11-13

**Ask.** "When pulling submissions, if they have been pulled previously but removed they are not allowed to be pulled again.
Can you make them available to be pulled again if they are not on the receiving server."

**What changed.** One decision in `submission_pull::classify()`: nothing here but a ledger row (a pull wrote it, someone
removed it) used to be SKIPPED `subreasondeleted`; it is now ADD with reason `subreasonreturned` ("... offered again. Untick
it to leave it out."). Nothing else needed to change: `submission_writer::save_record()` already updates the ledger row when
one is passed, and `save_row()` reuses the emptied row for that attempt, so the work comes back into the same record, not a
second one. An ADD with a reason is fine for the pages (they print a reason when there is one) and for the pull code (it
looks at the outcome, and only looks at the reason of a SKIPPED). The page still needs the line ticked, so the not-chosen
check from Phase 109 applies: a removed submission left unticked stays removed. With every attempt, one removed attempt
comes back alone as the same attempt.

**Decisions.** Pull Marks keeps its "removed is not brought back" rule (`markreasondeleted`): only submissions were asked
for, and I said so in the release notes rather than guess. Version v1.34.0-beta rather than a patch: it reverses a rule
that was documented as a safeguard (SECURITY.md, DEVELOPER.md, the design doc and the teacher guide all said so, and are
updated). If a student has since started new work in the removed one's place, that is work "in the way" and is left alone,
as before.

**Traps hit.** The same two-newline ending in a test file I appended to (phpcs `EndFileNewline`) - the Phase 109 lesson, made
again. Checked against the old rule with a mutation (put the SKIPPED line back): both new/changed tests fail.
**Checked.** PHPUnit 780 on 5.0-5.3; Behat assignment features 15 scenarios / 519 steps on 5.0-5.3; gates clean.
**Not done:** a pull between two real sites; a Behat scenario (no step to remove a submission).

## Phase 111 - Removed marks are offered again (v1.35.0-beta, build 2026111401, not committed), 2026-11-14

**Ask.** "Change Pull Marks to bring back removed marks" - the open offer from Phase 110.

**What changed.** One decision in `marks_pull::classify()`: nothing here but a ledger row used to be SKIPPED
`markreasondeleted`; it is now ADD with reason `markreasonreturned` (string replaced, sorted position kept in the lang file).
`mark_writer::write()` already passes the ledger row to `save_record()`, which updates it, so the mark comes back into the
same ledger record (test asserts the row count is unchanged). It is ticked like any mark: unticked, it stays removed.
Docs that said "not brought back" for marks updated (TEACHER_GUIDE, SECURITY, DEVELOPER x2, DESIGN_ASSIGN_MARKS).

**Checked.** `test_a_removed_mark_is_not_brought_back` became `test_a_removed_mark_is_offered_again` (preview says ADD +
`markreasonreturned` and writes nothing; the pull writes the new mark). Mutation: with the SKIPPED line put back it fails on
5.0. marks/submission tests 154 on 5.0-5.3 pass. The CI site's Postgres (port 5433) was down; the Docker sites were stopped
too and were started with `docker compose up -d` (no `down -v`).
**Version v1.35.0-beta (build 2026111401), asked for by the user.** Full PHPUnit 780 / 3908 assertions on 5.0-5.3; full Behat 67
scenarios / 1707 steps on 5.0-5.3; phplint, phpcs, phpdoc, validate, savepoints, grunt clean (phpmd: 2 old findings).
**Not done:** a two-site pull. The "teacher reopened the assignment" case (Phase 99 note) is still guarded first by `mixing_problem()`.

## Phase 112 - Choose which uploaded files to pull (v1.36.0-beta, build 2026111402, not committed), 2026-11-14

**Ask.** "Add per-file selection, because I may only want or need one of the files submitted." Two decisions asked and
answered: files left out are offered again as "more files" (not treated as done), and only uploaded files are
selectable (online text and its images always come with the work). Per-file is its own version, v1.36.0-beta, apart from
v1.35.0-beta (removed marks), which was verified first and is also not committed.

**Design.** No schema change. The ledger already keeps the source's full fingerprint and the local one, so "an uploaded
source file is not here while the copy is untouched" means "left out on purpose": `classify()` returns UPDATE with
`subreasonmorefiles`. Ticks are `pickfile[]` -> `$chosenfiles` (set of `grade_pull_result::file_key()`; null = all).

**Trap found by the advisor before building.** `submission_writer::write()` deletes every file area and plugin row and
rewrites from the file list, so an update that passed only the newly ticked files would have wiped the files already
pulled. `files_to_bring()` now keeps files already here (copied from storage by `copy_here()`), fetches only the rest, and
only fetched bytes count against the run limit. A test pulls b, then adds a, and asserts a and b are both there.

**Also found.** Core's tick-all script matches `data-togglegroup` by prefix, so student 1's group `coursesync-s1` also took
`coursesync-s10`..`s19`. Groups now end in a dash (student_sections and grades.php). Not run with 10+ students.

**Left as it was, on purpose.** A file over the course limit still skips the whole line (`content_problem()` unchanged), and
a line whose files together exceed the 512 MB run limit is still skipped in the preview, so neither can be fixed by
unticking a file. Offered to the user as follow-ups.

**Traps hit.** Behat only finds a new feature file after `behat/cli/init.php`; the file plugin's generator needs
`assignsubmission_file_maxfiles` and `_maxsizebytes`; run Behat with the path relative to the web root
(`blocks/coursesync/tests/behat/x.feature`) after init. The CI site's Postgres and the Docker sites were stopped at the start.

**Checked.** PHPUnit 792 / 4002 assertions and Behat 69 scenarios / 1775 steps on 5.0-5.3; gates clean. **Not done:** a
two-site pull, a real-browser look.

## Phase 113 - Privacy wording for every-attempt sharing (v1.36.1-beta, build 2026111403, not committed), 2026-11-14

**Ask.** Found by the privacy audit: `privacy:metadata:othersite:submissions` said "latest submitted work" and `:marks` said "the
student's mark", but with "Let other sites read every attempt" switched on, every attempt and its mark can be read. The user
asked for the wording to be changed.

**What changed.** Two lang strings only (each now adds "or, when sharing every attempt is switched on, ... every attempt they
handed in"). No code, schema or setting. Version v1.36.1-beta (patch) since it is wording only.
**Checked.** PHPUnit 792 / 4002 assertions on 5.0-5.3 (the privacy tests that check every string exists included); gates clean.
**Not done:** Behat (no scenario reads these strings - grep found none).

## Phase 115 - Both walk-through PDFs redone from scratch (docs only, v1.36.1-beta), 2026-11-28

**Ask.** "Redo the whole thing from the beginning, make sure to update all of the screenshots. The previous ones seemed to be
cut off and it was confusing users." (Phase 114 is on the testing-http branch.)

**What was wrong.** Pictures were fixed-height frames of taller pages with circles placed by position: the button a circle
pointed at was often outside the frame, the block drawer was shut in block shots, and the teacher guide still showed the
pre-v1.32 pull pages. Both said v1.27.0-beta.

**How it is built now** (kept outside the repo, `~/cs-pro/walkthroughs/`, so it can be re-run): `./all.sh` rebuilds two
throwaway 5.1 sites (`sites/`, compose project `csguide`, ports 8461/8462), installs the release ZIP through the browser,
does the whole set-up and teacher flow with Playwright (in the `mcr.microsoft.com/playwright` image; the host lacks the
browser libraries) and takes 69 pictures; `python3 build.py && ./run.sh pdf.js` makes the PDFs. Each picture is clipped to
the elements it must show, the run fails if a circled element is not wholly inside, and any line of text an edge runs
through is printed as SLICED.

**Traps hit.** Login can be refused once just after a cache rebuild (retry). `networkidle` never arrives on the plugin
installer page. The REST protocol was already enabled after the web-services step, so clicking its eye (as the script first
did) switched it off and the wizard got HTTP 403 - the guide now says not to click an open eye. `moodledata` must be
re-chowned after uninstalling from the CLI. A closed `<details>` and the fixed navbar both spoil full-page clips. The data
generator needs `vendor/autoload.php` in a CLI script. Passing a token on `php -r` stdin needs `stream_get_contents(STDIN)`.

**Found in the plugin, not fixed:** the See Changes page says "pulling activities starts in a later version"
(`previewnotsynced`); `submissionsconflictsleft` / `marksconflictsleft` point to a "Kept as it was" list that the pages
no longer have. **Checked:** every page of both PDFs read; set-up 27 pages / 43 pictures, teacher 18 / 26. Pictures are
Moodle 5.1 only. **Not done:** a person following the guides.

## Phase 116 - Four stale notes reworded (v1.36.2-beta, build 2026112801), 2026-11-28

**Found by** the walk-through screenshots (Phase 115). `previewnotsynced` still said pulling activities "starts in a later
version"; `marksconflictsleft` and `submissionsconflictsleft` named a "Kept as it was" list that went away when the pages
became one section per student (v1.33.0), and `gradesconflictsleft` said "listed under" in the same way (v1.32.0) - the
third was not reported, found while fixing the other two. **Lesson:** when a page's layout changes, grep the lang file for
the old headings; the Behat steps only matched each note's first words, so they stayed green. Three steps now read the end
of the notes too. **Checked:** PHPUnit 792 and Behat 69 / 1778 on 5.0-5.3; static gates clean. The walk-through builder
still points at the v1.36.1 ZIP and its paragraph explaining "Kept as it was" must go when it is re-run for this version.

## Phase 117 - CI red on a newer code checker (v1.36.3-beta, build 2026112802), 2026-11-28

**What happened.** The v1.36.2-beta push failed all 16 CI jobs at "Moodle Code Checker". CI installs the newest
moodle-plugin-ci (4.5.13, moodle-cs 3.9.2, 2026-11-20); the local copy had moodle-cs 3.7.0 and passed. The same 17 errors
were on the last green commit, so the rules changed, not the code: `unserialize()` forbidden (4 handlers, 6 test lines) and
a blank line required after the `use` block (7 handlers). Steps after phpcs had not run.

**Fix.** `unserialize_array()` for page, resource and url (as those modules do), `unserialize_object()` for the lesson,
whose `conditions` column is a serialised stdClass - `unserialize_array()` would have turned every lesson condition into
zero without an error, and no test covered it until now. Both helpers call plain `unserialize()`, so a damaged column now
raises a notice (a warning on PHP 8.3) that `@` silences at run time; PHPUnit still reports it, which with
`--fail-on-warning` would fail CI, so the test takes it with its own error handler. `unserialize_array()` returns
`[false]`, not false, for a damaged string that starts like an array: url drops that.

**Lesson.** A local gate that is older than CI's is not a gate. Before a push, run the checker CI will install:
`composer create-project -n --no-dev moodlehq/moodle-plugin-ci ci-latest ^4` (kept at `~/cs-pro/ci-latest`).
**Checked.** PHPUnit 794 `--fail-on-warning` and Behat 69 / 1778 on 5.0-5.3; all static steps with 4.5.13 on 5.1; the two
new tests fail under mutation. Behat was run with `behat_block_coursesync.php` as committed (the uncommitted 5.3 guard set
aside and restored).

## Phase 118 - Walk-through PDFs regenerated for v1.36.3-beta (docs only), 2026-11-28

All 69 pictures re-taken from empty sites with the release ZIP built from the v1.36.3-beta tag; the See Changes picture now
includes the note under the table (it was cropped out while its wording was wrong) and the paragraph explaining the old
"Kept as it was" note is gone. Set-up 27 pages / 43 pictures, teacher 18 / 26, no SLICED lines; both read page by page.
The v1.36.2-beta pre-release (red CI) was deleted on GitHub at the user's request (its tag remains), and the long-standing
uncommitted change to `behat_block_coursesync.php` (a guard for `user_create_user()` on 5.3) was discarded at their
request; a patch is in `~/cs-pro/backups/discarded-2026-11-28/`.


## Phase 119 - Markers' comments broke marks sync on Moodle 5.3 (v1.36.4-beta, build 2026112901, not committed), 2026-11-29

**Found by** reading the plugin against the Moodle 5.3 change list. 5.3 added `assignfeedback_comments.mark`, so one grade
holds a row per marker beside the overall row (`mark` NULL). `marks::comment()` read by `grade` alone: it sent a marker's
comment in place of the overall one (only a "more than one record" debugging notice), and `write_comment()` deleted every
row for the grade. **One allocated marker is enough** (marking workflow + allocation, saved in the marker view); it does
not need `markercount` above 1. Every suite was green on 5.3 because no test saved feedback in the marker view.

**Fix.** `marks::overall_comment()` gives the conditions for both the read and the delete (`mark => null` becomes
`IS NULL`; no `mark` condition where the column does not exist). Narrowing the read alone would have opened a new hole: a
student with only a marker's comment here would have counted as "nothing here", and the pull would have written the grade
and **released the marking workflow** under the marker. `has_marker_comment()` keeps such a student, both in `has_mark()`
and before an UPDATE. A marker's row with empty text does not count, and is left in place.

**Also.** The Behat setup step uses `\core\user::create_user()` where it exists (the change set aside in Phase 118, now
asked for). **Lesson:** a new column that turns a one-row table into many rows breaks every `get_record()` and
`delete_records()` on the old key, with no deprecation to grep for. Compare `install.xml` between the two versions.
**Not looked at:** a marker here who has given a number but no comment is not counted as work here (same as before);
`assign_mark` also exists on 5.2. 5.3's quiz due date and optional marker count are not carried, nor 5.2's marker count
and multi-marking method.
**Test traps.** `init.php` on the Docker sites needs `--disable-composer` (composer self-update cannot write its cache,
and the run goes on against the old version). Mutations were run in a copy of the plugin mounted over the real one with
`docker compose run --rm --no-deps -v <copy>:/var/www/html/public/blocks/coursesync web-f`, so the repo was not touched.

**Checked.** PHPUnit 798 `--fail-on-warning` on 5.0-5.3 (5.3: 4048 assertions, 1 skipped; older: 4017, 5 skipped, the
four new tests skip there); Behat 69 / 1778 on 5.0-5.3; all static steps with 4.5.13 on 5.1; each of the four code changes,
removed alone, failed one new test. **Not tried:** a live pull between two sites, MariaDB, Chrome Behat.

## Phase 120 - Sync history read once, and no longer capped at 200 runs (v1.36.5-beta, build 2026120701), 2026-12-07

**Ask.** The user ran the performance skill on the plugin, then "Fix 1 and 2 together".

**Finding 1 (speed).** `history::pulled_at()` loaded and JSON-decoded up to 200 run rows on every call, and was called for
each activity: once in `list_candidates()`, up to twice in `sync_activity()`.

**Finding 2 (wrong result).** The 200 limit meant a copy last pulled more than 200 content runs ago was no longer known
as the plugin's: listed as a collision, source changes not flagged, and ticking it added a second copy beside it. Runs
that pulled nothing counted towards the 200. Phase 95 had noted "limited to 50/200" as a bound and not seen this.

**Fix.** `history::pulled_map()` reads every content run once (recordset, newest first, `??=` so the latest run wins).
`list_candidates()` and `run_locked()` take it once and hand it down; `syncer::is_changed()` is gone. `pulled_at()` and
`was_pulled_here()` stay, over the map, for single questions.

**Why no cache.** A memo or MUC cache would have to be cleared by everything that writes or deletes run rows (privacy
provider, observer, block deletion, tests that edit rows between two syncs). A value that lives only for one call chain
needs none of that. It matches the old behaviour in a run: the run's own copies reach the table only in `finish()`.

**Still per activity.** `find_existing()` and `copy_update::has_people_data()` query once per activity, so the preview's
query count still grows with the course. The new query test reports the activities as subsections (updated in place, so
no people's data check) and asserts at most one extra query per extra activity.

**Checked.** The five new tests failed on the old code; putting the limit back, overwriting instead of `??=`, and asking
the history inside the loop each failed a test (mutated copy mounted over the plugin). PHPUnit 803 `--fail-on-warning`
on 5.0-5.3; phplint, phpcs, phpdoc, validate, savepoints with 4.5.13 on 5.1. Behat 69 / 1778 on 5.0-5.3.
**Not tried:** a live sync between two sites, MariaDB, Chrome Behat, any timing measurement; mustache and grunt (no
template, JavaScript or feature file changed).

## Phase 121 - Plain HTTP for local network testing (v1.37.0-beta, build 2026120702), 2026-12-07

**Ask.** The user tests on a local network and does not want to set up TLS for every new server, and wants others to be
able to help. This replaces the phase 2 decision (https only, no escape hatch), by the user's choice.

**Chosen.** One build, not a second HTTP download: `$CFG->block_coursesync_allowhttp` (config.php only), which also needs
`allowprivateurls`. A warning shows on the block and setup pages for an `http://` connection.

**Ported from the temporary test build (phase 114 on branch testing-http), with two faults of that build fixed.**
It treated any "blocked" address as local, which includes 169.254.x and the 6to4 and NAT64 spellings of public
addresses: http now has its own `LOCAL_RANGES`. And it resolved a name twice, pinning the second, unchecked answer.

**Also closed.** `check_and_pin()` never looked at the scheme, so a saved `http://` address was called whatever the
rules said. Behat's self-pointing connections relied on that: CI and the test sites' configs now set the new flag.

**Traps.** A connection with no token is "not configured", so the first warning test saw no warning. In the live test a
temporary config gave `behat_wwwroot` the same value as `wwwroot` (every request answers "Behat config error", reported
as errornotmoodle), and `sed -i` on a bind-mounted file left the container reading the old one.

**Checked.** Each of five protections removed in turn failed a test. PHPUnit 806 on 5.0-5.3 and flag-free on 5.1; Behat
69 / 1778 on 5.0-5.3; gates with the newest toolkit; live pull web-e (5.2) to web-a (5.1) over http.

## Phase 122 - v1.37.0 turned CI red: http pinned to one address (v1.37.1-beta, build 2026120703), 2026-12-07

**Symptom.** Behat failed on GitHub: `cURL error 7: Failed to connect to localhost port 8000`. PHPUnit passed.

**Cause.** Phase 121 started pinning plain http requests (before, with private addresses allowed, curl was left to
resolve) and pinned only the first address. `localhost` is two addresses, and the runner's server listens on the other.

**Why local testing missed it.** The Docker Behat sites are reached by names with one IPv4 address, and this VM has no
`::1` at all. Reproduced in a container with `--sysctl net.ipv6.conf.lo.disable_ipv6=0`. A first attempt on the VM
"failed" only because the test server could not start - read the server's log before reading the client's error.

**Fix.** Pin every checked address (`host:port:a,b`). Also add the system resolver's answers, which see hosts-file and
mDNS names that `dns_get_record()` does not; it needs ext-sockets, which is optional and absent from moodlehq's image.

**Lesson.** The release was tagged before CI had run. A change to how requests connect should see CI first.

## Phase 123 - Newer Moodle settings, fewer queries, a gradebook fault found on the way (v1.38.0-beta, build 2026120704), 2026-12-07

**Ask.** Three suggestions, in this order: copy the settings 5.2 and 5.3 added, the rest of the speed work, tidy the docs.

**Settings.** Assignment multiple marking and quiz due date. Gate on the column, not a constant: 5.2 has the marking
constants but no `optionalmarkercount`. `assign::add_instance()` keeps `markercount` only if `multimarkmethod` is set on
the data too (removing that one line failed two tests). A due date outside the open times is refused by the quiz settings
form but not by `quiz_add_instance()`, so the handler leaves such a date unset itself.

**The fault.** Running the marks tests against a two-marker destination failed five of them with an empty gradebook. The
same five failed with marking workflow alone: `mark_writer` called `update_grade()` before releasing the workflow state,
so the gradebook was sent nothing. Present since v1.22.0. `test_marking_workflow` checked the flag and `assign_grades`
but never the gradebook. **Lesson: assert what the person sees, not the rows written on the way.**

**Queries.** Copies are read once per preview, this plugin's own pull records once per assignment, and the block reads its
connection row once. For 20 students and one assignment: submissions preview 214 to 175 queries, marks preview 533 to
475. Left per student on purpose: the student's own submission and grade, which can change during a long pull. Left per
activity: `has_people_data()`, which asks each module's privacy provider.

**Traps.** A filtered run of `handlers_test` fails on `RESOURCELIB_DISPLAY_NEW`, which some other test normally loads;
the full suite passes. A mutation run whose output was empty was not evidence: rerun per test class. ugrep reads `$` in a
`grep` pattern as an anchor; use `-F`.

## Phase 124 - Putting old marks into the gradebook (v1.38.1-beta, build 2026121101), 2026-12-11

**Ask.** "Start with 2": a repair for marks the Phase 123 fault left out of the gradebook.

**Design.** No new button or page. In the marks pull, a mark that classify() calls SAME becomes UPDATE with reason
`markreasongradebook` when it is demonstrably one of ours, untouched, released, the newest attempt, and the gradebook has
nothing (or a null, un-overridden grade). The ordinary write then repeats the same mark in the right order. The preview,
tick boxes and counts all work unchanged.

**Why it is gated so tightly.** The mark is rewritten with the source's values and the repairer as grader. So a mark changed
here, a gradebook override (even a cleared one), an unreleased mark, an earlier attempt and an assignment without workflow
are all left alone. The workflow-flag check is also what keeps assignments without workflow at the same query count (475
queries for a 20-student marks preview, as before).

**Tests.** The fixture reproduces the old order for real: save the grade with the state held back, then release it. Seven
checks: put there / preview writes nothing / second pull SAME; changed here; override with a value and cleared; no workflow;
not released; only the newest attempt with every attempt pulled. Mutants removed one at a time: local-untouched, newest-only,
released and override each failed a test. The override mutant first survived because the test never cleared a grade;
fixed. The workflow-flag gate is a query saver only and no test can tell it from the released check.

**Limits.** Needs the source to still have the assignment and share marks. A comment-only mark is not covered. The manual
fallback (grading page, set state Released again) was tried on 5.0 and 5.3 with Moodle's own batch code and works.

**Traps.** `$outcomes()` in the attempts test returns `update:reason` when a reason is set. The scratchpad is cleared when a
session restarts: recreate the test runner before running anything.

## Phase 125 - Background sync, part A (v1.39.0-beta, build 2026121201), 2026-12-11

**Ask.** "Could we start on 3 next": background and scheduled syncing. User's answers: scheduled runs copy new activities only,
run as the teacher who switched it on, and background manual sync is built first. This phase is only the first part, and only
for Sync now; the four pulls and the schedule follow on the same job table and task.

**Design.** `block_coursesync_job` (kind column so the pulls can reuse it), one adhoc task `run_job` run as the teacher,
site setting `runinbackground` off by default, a progress page `job.php`. Written with the advisor's checklist: never re-run
(one attempt, catch everything, record on the job), check the teacher's permission when it runs, one pending job per block,
queue only when cron has started lately (otherwise run in the page as before), no `long_run::begin()` in cron, messages built
from stored keys, privacy and block-deletion handled, pruning.

**Decision.** v1.38.1-beta was never committed (the user answered no), so this release carries the marks repair too; the
changelog says so.

**Errors.**
- The first Behat run failed on all queued scenarios: `redirect()` after `$OUTPUT->header()` ("redirect before you start page
  output"). The queue branch had been put with the sync call, after the header. Moved before any output. PHPUnit could not see
  this: it needs a real page. Lesson: a new redirect in an existing page needs a Behat step through it.
- My first crash tests failed: `syncer::run()` catches nearly everything and records a failed run, so a thrown Error in the
  mock client never reached the job's own safety net (job ended `done`). Added a test-only `$beforerun` hook so the test throws
  inside the job's own step. Mutant check: with the catch narrowed, two tests error.
- Lang strings written through a Python heredoc kept a literal backslash before `$a` (`{\$a}`): found by grep, fixed.
- Mutants removed one at a time: attempts, catch, capability, status check, one-at-a-time, same-user, suspended, cron alive,
  setting, stale, prune, cancel-running each failed a test. The block-belongs-to-course check survived at first (no test);
  added `test_a_job_for_another_course_than_its_block_does_not_run`.

**Limits.** Only Sync now is queued. No scheduled runs yet. Needs cron: with it stopped, runs happen in the page. The page
refreshes every five seconds with a header, no JavaScript.

**Found by the second advisor pass (all fixed, v1.39.0-beta).**
- `sync.php` fell through to an in-page run when queueing was refused (lock busy or a job just queued by a second click).
  Cron would then also run the queued job: the same ticks twice. Now a refusal redirects back to the page, which shows the
  waiting job. Never run in the page from inside the "background is available" branch.
- PHPUnit could not show this one: Moodle's cron cancels a task whose user is suspended or deleted *before* `execute()`
  (`Cancelling task`), so the job stayed `queued` for ever and blocked the block's Sync now. Reproduced with the real
  `admin/cli/adhoc_task.php --execute` on the 5.0 and 5.3 sites. Fix: `active_for()` (and the job page) finish a queued job
  whose user core would refuse as `errorjobuser`. Test: `test_a_job_whose_user_was_suspended_does_not_hold_up_the_block`.
- Real-cron checks used a throwaway script that inserts a `block_instances` row directly: `block_manager::add_block()` refuses
  in CLI (no user). The block was unmapped, so the sync stopped at "not mapped"; no live pull between two sites was run.
- Test runs: the first "all tests" run had no filter and started on Moodle core's 28,967 tests. Use
  `--testsuite block_coursesync_testsuite`.

## Phase 126 - Background pulls (v1.39.0-beta, same build as Phase 125, uncommitted), 2026-12-11

**Ask.** "Let's work on the pull pages next." The user chose the finish page: counts only, re-open the preview for detail.
So no student or grade is stored for it, and `params` (hashed keys that identify students) is cleared when a run ends.

**Design.** One job kind per pull (history::KIND_*), a capability per kind, one queue path, `job::go_to()` for refusals, the
counts table moved to `local\pull_counts_table` so the history and the finish page read alike, `local\progress` as a neutral
reporter, `grade_pull_result::runid` set by the three engines so the job can point at its history row. A pull the engine
refuses at run time has no history row, so the job ends failed with the engine's key.

**Tests.** `tests/job_pull_test.php` (through `runAdhocTasks`, as a person holding only that pull's rights): marks, submissions,
grades; a choice matching nothing pulls nothing; the other kind's right is not enough; switched off while waiting; progress;
empty/null choices refused. Seven mutants each failed a test (kind->capability, params cleared, dispatch, failed-without-run,
picked rebuild, null-only-for-grades, runid assignment). Behat: one queued scenario in each pull feature.

**Traps.** The three pages print the header before their confirm branch: the queue branch had to go before it (as Phase 125's
sync.php). The submissions Behat count was 3, not the 2 I guessed: guessing a count from another scenario is not a test; found
by trying candidates. Progress is reported at the start of each activity, so a pull ends with done = total - 1 on the job row;
the finish page does not use it.

**Real cron for the pulls (2026-12-11).** `admin/cli/adhoc_task.php --execute` on the 5.0 and 5.3 live sites, with the site as
its own mapped source over real HTTPS: a marks job queued as a teacher holding only `pullmarks` + `mod/assign:grade` was done,
the grade (77) was written, the history row had the teacher's id, `params` was NULL; a grades job for the same teacher failed
`errorjobcapability`. A throwaway script (not in the repo) did the setup: `\core\user::create_user` is 5.3-only, so it needs
the `user_create_user` fallback on 5.0, as the Behat step has. Still not tested: two separate sites, MariaDB, GitHub CI.

## Phase 127 - Automatic (scheduled) syncs (v1.39.0-beta, build 2026121203, uncommitted), 2026-12-11

**Ask.** "Yes, start on the scheduled runs." Decided earlier: new activities only; changed/flagged items wait for a
teacher and the teacher is told; runs as the teacher who switched it on, re-checked each run; stop and tell an
administrator if they can't.

**Design.** `block_coursesync_schedule` (one per block), `schedule` class, a task that only queues, a scheduled job
kind-of-activities with `params.scheduled`. `syncer` got a trailing `$newonly` flag: the new/not-new decision is inside
the lock. Nothing new = no history row, job row deleted, no message. Messages: `scheduledsync` to the teacher (copied,
flagged, or waiting set changed by hash; a repeat failure once by `lasterror`), `schedulestopped` to administrators.

**Traps.** (1) `MESSAGE_DEFAULT_LOGGEDIN/LOGGEDOFF` no longer exist: `MESSAGE_PERMITTED + MESSAGE_DEFAULT_ENABLED`; it broke
the PHPUnit init on all four sites, so init after any new `db/messages.php`. (2) `existing_match::find()['ambiguous']` is a
list of ids, not a map. (3) phpdoc wants every param of the protected `run_locked()` documented. (4) The first
"teacher leaves" test passed even with the enrolment check removed, because the role also gave the permission: a
mutant found it; the test now grants the permission at site level so only enrolment can stop the run. (5) `behat` on
5.1+ needs the `public/blocks/coursesync/...` path, or it says "No scenarios".

**Tests.** `tests/schedule_test.php` (21 with data provider), privacy and upgrade tests, Behat `automatic_sync.feature`.
18 mutants over `schedule`, `job` and `syncer`; two survived. The enrolment guard in `job::refusal()` got the fix above and then
died. The `active_for` skip in `schedule::tick()` is equivalent: `job::queue()` returns null for a block with an active job, so the
last-run time still does not move; it is kept as an early, clear exit and is not a gap.

## Phase 128 - Copy a whole course (v1.40.0-beta, build 2026121301, uncommitted), 2026-12-12

**Ask.** Item 4 of the ideas list. Decided: start from a course with a connected block (its token is reused); new course
hidden; managers and course creators; and keep the rule that choosing a source course needs `block/coursesync:configure`,
so by default it is a manager's job.

**Design.** `course_copy::create()` makes the course, block and connection; the copying is an ordinary full sync with
section updates, so sections, activities, background running and history needed nothing new. Two source functions for the
settings and course files.

**Traps.** (1) A new course with `newsitems` above 0 gets an announcements forum from mod_forum's observer; the sync then
matches it by name and links it, so the source's forum is silently never copied. Counting news forums did not catch it (still
one); only checking the forum's own description did. (2) The front-page and category-filter guards survived mutation until
tests aimed at them exactly. Review then found: the sync had only ever been run as an administrator; `overviewfiles` was
written without asking `course_overviewfiles_options()`; and writing `newsitems` before a queued sync left the forum trap
open to any course edit, so it is written after a clean run. (3) A restart cleared the scratchpad, taking the test runner scripts with it, and a version
bump needs the PHPUnit sites re-initialised.

**Tests.** `tests/course_copy_test.php` (16): the source is the same site, the mock running the real external functions, so
both ends are exercised together. Behat `copy_course.feature` (6 scenarios).

## Phase 129 - Prepare a source site, and the setup code (v1.41.0-beta, build 2026121601, uncommitted), 2026-12-16

**Ask.** Users find setting up a quicker, easier path hard (eleven manual source-site steps, three values to copy). Plan was
phases 1 and 2 of a five-phase idea: the source-site steps done by one admin page (and a CLI), and one setup code pasted into
the destination wizard. User approved those two on top of an uncommitted v1.40.0. Two questions went unanswered and the
defaults taken were: yes to the page changing this site's own settings (it only ever changes the site the admin is signed in
to), and the sync account is a username field that is created if missing and reused if it exists.

**Design.** `local/source_setup` (`validate`, `plan` - changes nothing, `apply` - idempotent, one transaction), `local/pairing_code`
(`cs1.` + base64url JSON + six check characters), admin page `preparesource.php` (plan, then a POST confirm with sesskey; the
token is shown on that response only), `cli/prepare_source.php`, `setup_code_form` and a branch in `setup.php`.

**Errors and traps.**
1. `user_create_user()` no longer exists on Moodle 5.3 (`\core\user::create_user()`); found by reading before writing, because
   an advisor asked for the 5.1-5.3 signatures to be checked. The existing Behat step already had the guard.
2. First real run on site A failed: a site that never saved its no-reply address has `$CFG->noreplyaddress` unset, so the
   account's e-mail was NULL (not-null violation). PHPUnit's site has the setting, so no test could have found it. Fallback is
   a reserved `noreply@example.invalid`; a test unsets the setting.
3. The failed run left a database transaction open ("active database transaction detected at shutdown"). Now caught and rolled
   back. **PHPUnit runs each test inside a transaction, so the rollback cannot be seen there** (counts after a rollback were
   unchanged); it was proved on site A by forcing the token step to fail and checking users, roles, assignments and tokens were
   unchanged. The PHPUnit test only checks the failure is reported.
4. A "Prohibit" test failed because `apply()` repairs its own role's definition: a Prohibit written into the role itself is
   overwritten with Allow (right: it is our role). The test now uses an override in the course, which `apply()` leaves alone and
   reports as `errorpreparecheckreader`.
5. Behat: a textarea is only a findable field with a real `<label for>` (an `aria-label` is not matched); "matches value" is
   equality, not a regex; the `definition_exact` selector is not registered; and Behat fails any step that lands on an access
   denied page, so "a teacher cannot open it" is a PHPUnit test (`prepare_page_test`: `check_access()`), not a Behat scenario. The
   plugin settings are only added to the admin tree when the current user may configure the site, so the test signs in as admin
   before building it.
6. **Review found the account-reuse hole.** Tests had only used an account `apply()` made itself. Running it for a second
   course with the default username added a second reader assignment and reused the first token, so the first partner's
   token read both courses while the plan still said "only this course"; and naming a teacher's own account would carry
   their courses into the token. New plan step `accountscope` (blocked when the account holds a role other than the site-wide
   REST role, or an enrolment, outside the chosen course or category; checked by context path so a re-run for the same place
   is still all done). Four tests, and a mutant that empties the check is killed by three of them. Also from review: a
   course named in the code that the other site would not give was silently dropped (now a warning with the reason), and
   core's `generate_token()` leaves a token id in the session (now cleared). **A language string added after the last cache
   purge shows as `[[key]]` on a live site; purge caches before looking at the page.** Not tested: a ping with a site policy
   switched on (`policyagreed` is set on the account, but whether a new policy version resets it is unknown).
7. **Environment.** After a VM restart the host-only address 192.168.56.10 was missing, so the web containers would not start
   (`cannot assign requested address`); added with `sudo ip addr add 192.168.56.10/24 dev eth1` (lost at reboot). The web
   containers then could not resolve `db-*` until recreated with `docker compose up -d --force-recreate --no-deps`. PHPUnit init
   must be run as root (as www-data composer cannot write its cache and the init stops).

**Checked live (site A source, site F 5.3 reader).** The CLI created the account, roles, token and code; a second run changed
nothing and gave the same code. From site F the code decoded, the ping and course lookup succeeded over HTTPS, and three other
courses were refused (`errorcoursenotfound`). The account holds the REST role at site level, the reader role in the one course,
is not an administrator, holds none of the export permissions, and the three export switches stayed off.

**Tests.** `tests/local/pairing_code_test.php` (round trip, whitespace, 20 bad codes), `tests/local/source_setup_test.php` (13),
`tests/prepare_page_test.php`, Behat `prepare_source.feature` (3) and `setup_code.feature` (6).

## Phase 130 - The teacher roles made for you (v1.42.0-beta, build 2026121602, committed 1b8186f), 2026-12-16

**Ask.** Phase 3 of the quick-setup plan: the two roles from `TEACHER_SETUP.md` exist already, and an easy way to give one to a
teacher. I had meant to make them on request, not silently at install; the advisor reversed that (the plan said install, and
roles nobody holds are inert) and also said to hand out with core's own assign page instead of a page of ours. Both taken.

**Design.** `local/roles` (`ensure`, `ready`, `allow_managers`, shared with `source_setup`), `local/teacher_roles` (`install`,
`uninstall`), `db/install.php`, upgrade step 2026121602, `db/uninstall.php`, a link in the block to `/admin/roles/assign.php`
shown only when `get_assignable_roles()` includes the role.

**Errors and traps.**
1. Moodle registers a plugin's capabilities after `db/install.php`, and `assign_capability()` refuses one that is not
   registered ("Capability ... was not found"). `install.php` calls `update_capabilities()` first. **Proved with a mutant**: with
   that line removed a fresh install stops. **The same trap is in the upgrade step** (upgrade.php also runs before the
   capabilities are registered), which matters to a site upgrading from before `configure` existed; found by review, so the
   call moved into `teacher_roles::install()` and a test deletes the capability and runs the step. (PHPUnit init was dropped and rebuilt on one site to see it; the rebuilt site was
   restored.)
2. `core_role_set_assign_allowed()` / `core_role_set_view_allowed()` insert without looking, and `role_allow_assign` has a unique
   index on (roleid, allowassign), so a site that had followed the old guide and ticked "Allow role assignments" would have
   failed `upgrade.php`. Both inserts check first. Checked live: on site A a hand-made `coursesyncconnector` with that tick was
   adopted by the real upgrade - one role, its name kept, its levels merged, one allow row.
3. `create_role()` fills in none of the allow tables (the Define roles page does, from its tick boxes), so a role made in code is
   assignable by nobody, not even a manager; and Manager needs an allow-view row to see the role among a person's roles.
4. An uninstall that leaves the roles leaves `mod/assign:editothersubmission` and `webservice/rest:use` with whoever held them:
   `db/uninstall.php` deletes all four roles Course Sync makes.
5. Role names are stored text, so they are plain English constants, not language strings: the string manager may not be able to
   read the plugin's strings while it is being installed.
6. Side effect seen: `auth_ldap` makes a "context" setting for every role, so the upgrade reported `New setting:
   auth_ldap/coursesyncrestcontext` and the like. Harmless; noted in CHANGES.
7. The new Behat scenarios passed first time, so a mutant (the block link removed) was run and failed the one that needed it.

**Tests.** `tests/local/teacher_roles_test.php` (9): installed with the plugin, only managers assign, the permission is held in
that course only, running twice changes nothing, a hand-made role adopted, a taken name, the upgrade step, uninstall, the block
link. Behat `teacher_roles.feature` (3), including a real manager assigning through Moodle's page.

## Phase 131 - The settings-page checklist (v1.43.0-beta, build 2026121603), 2026-12-16

**Ask.** Phase 4 of the quick-setup plan. The advisor's steer: use Moodle's own status-check system, so the lines also show in
*Reports > System status*; never show red for something the site does not do; no network calls; nothing computed on the settings page.

**Built.** Seven `core\check\check` classes in `classes/check/`, a `lib.php` with `block_coursesync_status_checks()`,
`local/checklist` (the list), an admin page `checklist.php` linked from the settings page, `source_setup::site_steps()` and
`is_source()` (so the source check and the setup plan share one reading of the three switches), `teacher_roles::problems()`.

**Errors and traps.**
1. `core\check\result` on 5.0 has three constructor arguments; 5.3 added an action link. Links go through `check::get_action_link()`, which
   exists on both, and the page renders it.
2. Plugin checks are found through `get_plugins_with_function('status_checks', 'lib.php')`, and the plugin had no `lib.php`. A mutant
   with the function renamed fails the registration test.
3. `set_config('name', 'value', 'core')` in a test does NOT change `get_config('core', 'name')`: with a plugin name given it writes to the
   plugins table, while core settings live in `$CFG`. Leave the plugin out. The first two failures of the new tests were this.
4. A helper named `status()` in a test class clashes with a final PHPUnit method.
5. Behat's "Plugins > Blocks > Course Sync" navigation step did not land on the settings page once the plugin added more admin pages
   (cause NOT confirmed; a guess is that "Course Sync checklist" and the other new pages also match "Course Sync"). The scenario visits
   `/admin/settings.php?section=blocksettingcoursesync`.
6. Checked for the same `'core'` mistake in older code and tests (`grep set_config` with `'core'`): none. `source_setup::apply()` uses
   `set_config('enablewebservices', 1)`.
7. Live: after `upgrade.php` all seven lines are listed by `admin/cli/checks.php --type=status --verbose` on 5.1, 5.2 and 5.3 (found
   through `lib.php`; on 5.1+ the CLI scripts are in `admin/cli`, not `public/admin/cli`). The test sites show the test-switches line as
   WARNING, as they should. Site F is a source as well as a destination (service on, two authorised users), so its source line is OK,
   not N/A; the N/A case is covered by the unit test only.
8. Not-applicable, not red: no connections means no key, ports or failure to report; a site that was never prepared is not a source.

**Tests.** `tests/check/checks_test.php` (10: each check in each state, no connection names leak, registration in the status
report, no `[[` missing strings), a page-access test, Behat `checklist.feature` (2). Mutants: no registration, `is_source` with `&&`
for `||`, ports check always true: each fails exactly its test.

## Phase 132 - Shorter install docs (quick-setup phase 5, docs only, no version bump), 2026-12-16

`INSTALL.md` now opens with a five-line "In short" (install, Prepare this site as a source, paste the setup code, open the checklist,
optional roles); `REMOTE_SETUP.md` says steps 1 to 7 are the fallback and that steps 8 to 11 apply either way; `README.md`'s
"Setting up a connection" leads with run-this-paste-that. The manual steps, headings and anchors are unchanged, so no link
elsewhere breaks (checked: every in-page and cross-file anchor in the three files resolves). Tests for phases 1-4 were written with
each phase. NOT done: refreshing the walkthrough PDFs in `~/cs-pro/walkthroughs` - that needs the demo sites driven by Playwright
and is a separate job; they still describe v1.36.

## Phase 133 - The sync account could be reached by password reset (v1.43.1-beta, build 2026121604), 2026-12-16

Found by the security audit of v1.41-1.43 (read in Moodle's `core_login_process_password_reset()`): the account made by *Prepare this
site as a source* took the site's no-reply address as its e-mail, and the code comment said "a reset goes nowhere", true only if
nobody reads that mailbox. The forgot-password form finds users by username, and the default username is in the docs. Fix: always
`noreply@example.invalid`; the test now sets a "real" no-reply address and requires the account to still end in `.invalid`.
Same release: `#[CoversNothing]` on `prepare_page_test`, which the plain `phpcs --standard=moodle` run did not report but
`moodle-plugin-ci phpcs --max-warnings 0` does (use the latter before a push). Lesson: a comment that states a security property
("goes nowhere") needs a test that pins it, and a privacy audit finding in the same sweep (two undeclared schedule columns) was left
alone on purpose.


## Phase 134 - Functions told a token which courses exist (unreleased, after v1.43.1-beta), 2026-12-19

Found reviewing the source-site web service functions against moodle-web-services. `get_course` and `get_course_settings` already
answered a course the account may not sync exactly as one that does not exist, and said why in comments. Eleven others did not:
`get_grades`, `get_quiz_attempts`, `get_marks`, `get_submissions`, `get_sections`, `get_section_file`, `get_modified_activities`
(unknown id gave "not found", real but unsynced id gave a permission error) and `get_activity`, `get_activity_file`,
`get_mark_file`, `get_submission_file` (same, by activity id). A token scoped to one category could therefore map which course and
activity ids exist elsewhere. Fix: one place, `classes/local/sync_access.php` (`course()`, `activity()`), used by all of them;
`marks::require_export` and `submissions::require_export` take it too (with `erroractivitynotfound` for the file functions, which
start from an activity id). The export-permission check (`exportgrades` etc.) is unchanged: it runs only after the account is known
to hold sync in that course, so it reveals nothing. The admin on/off switch is still checked before anything else.
Tests: seven expectations changed from `required_capability_exception` to the not-found message; new
`tests/local/sync_access_test.php` (unsynced course/activity gives the same message as a missing one, deleted-in-progress too).
Trap: a first edit put the activity check before `require_export`, which would have answered "no such activity" ahead of the
admin switch for an unsynced account and so broken "a site that does not share marks answers every caller alike"; the checks go
through `require_export` only. Trap 2: the Docker web containers bind 192.168.56.10, which is absent on this host after a reboot,
so `compose up` fails for web-*; a scratchpad override with `ports: !reset []` starts them for PHPUnit (no Behat/browser).


## Phase 135 - A failed copy left a half-made course (unreleased, after Phase 134), 2026-12-19

Found scanning copy-course (`course_copy::create`, shipped v1.41.0-beta) against the moodle-field-lessons index. Everything after
`create_course()` (enrolling the creator, format options, summary and files, general section, the new block) ran with no cleanup:
a throw there left a course with no block, and a retry was refused with "short name taken", so the teacher had to delete it by hand.
The existing "a failing source makes nothing" test only covered failures before the course exists. Fix: the post-create steps run in
a try/catch that calls `delete_course($course, false)` and returns the new failure `errorcopyfailed` (a debugging line keeps the
cause for developers). Test seam: an optional `$aftercreate` callable on `create()`, as `syncer::run()` has `$beforerun`; the new
test throws from it, asserts the course count is unchanged and that the same short name copies afterwards. Mutant check: removing
the `delete_course()` call makes the test fail ("4 identical to 3").
Two silent gaps got notes: a source that gives no sections now says so (`copycoursenosections`), and an unclean first sync of a
copied course says the announcements setting was not applied (`copycoursenewsitems`, shown by the in-page path only: a queued copy
runs in the task, which has no page to show it on; the history row is what the teacher sees there).
Gates: PHPUnit 961 on 5.0-5.3 (--fail-on-warning), phpcs and phplint clean. Not run: Behat, GitHub CI, MariaDB.
Trap: `moodle-plugin-ci phpcs | tail` hid a lang-file ordering warning (`errorcopyfailed` must sit in alphabetical order); read the
whole output. Trap 2: `moodle-plugin-ci phpdoc` exited 1 from Phase 134's `marks::require_export` and
`submissions::require_export` (they had no `@param string $notfound`); fixed the same day, phpdoc now exits 0. Its output was a
list of every file with no messages when the CI database was down, so start `coursesync-ci-db` first.
Also added: `test_capabilities_are_defined` now reads `db/access.php` and checks every capability's lang string directly
(`get_capability_string()` falls back to the name, so the old assertion could not fail); a renamed string makes it fail.

## Phase 136 - Walkthrough of HEAD on Moodle 5.3 (no code change), 2026-12-20

Full report with screenshots, outside the repo: `~/cs-pro/walkthroughs/block_coursesync/WALKTHROUGH-2026-12-20.md`.
Ten problems found, all open. The two that matter most: an automatic sync saved by a manager who is not enrolled stops on
its first run (`schedule::problem()` wants an active enrolment, the page does not check it on save); and a setup code loses
its course when the first ping fails (`setup.php` redirects before saving it). Also `table-secondary` is unreadable in dark
mode, and `badge bg-secondary` is white on light grey. An automatic run never moves
the last synced time, and the history blames that on failed activities.

## P136.1 Be cautious of these when testing

| Trap | What to do |
|---|---|
| Fixes committed without a version bump | Check deployment by a file or its content, not the version |
| Background runs stay in the page | Run cron once first on a fresh site |
| Element screenshots of a tall `#region-main` came out cut | Take full-page shots |
| Login filled before the page settled failed now and then | Wait for the page before filling |

## Phase 137 - Three walkthrough findings fixed (unreleased, after Phase 136), 2026-12-20

1. `schedule.php` now asks `schedule::problem()` about the person saving, so the page refuses what the run would stop on.
2. `setup.php` keeps the code's course (`connection::set_pending_course()`) when the first ping fails, and the re-test maps it
   (`map_pending_course()`).
3. `history.php` and `sync.php` use `synclastsyncheldnofail` when nothing failed. No schema change: the run row does not say
   whether it was automatic, so the sentence covers both cases.

The three new Behat scenarios fail with the source changes reversed and pass with them.
`sync_choose_page.feature` pins the result-page wording (fails with `sync.php` reversed).

Checked: PHPUnit 962 on 5.0-5.3; Behat for the touched and neighbouring features only (automatic_sync, setup_code,
setup_wizard, sync_now, course_mapping, full_flow, sync_choose_page) on 5.0-5.3; phplint, phpcs, phpdoc, validate,
savepoints, grunt. Not run: the rest of Behat, GitHub CI, MariaDB, a re-shoot on the walkthrough sites.
Choice made: saving is refused; letting an unenrolled manager's run go ahead was the other option. Schedules already
stopped this way still say "no longer enrolled". Two new strings without a version bump: purge caches until one ships.

## P137.1 Be cautious of these when testing

| Trap | What to do |
|---|---|
| Forcing a failed ping in Behat with web services off: the HTTP 403 calls `debugging()`, which fails the step | Switch the Course Sync service off; the source answers with a clean error |
| The 5.0 PHPUnit run segfaulted once part-way | Re-run it; the second run finished |
| The four sites mount the same plugin folder | Do not reverse source files while another site is running tests |

## Phase 138 - Privacy registry text (unreleased, after Phase 137), 2026-12-20

A privacy audit found no data that is stored and not exported or erased. Two descriptions were short: `add_plugintype_link('mod')`
spoke only of quiz attempts, and the notifications from `schedule::send()` had no `core_message` link. Both fixed; the metadata
test asserts the link. Left as is: a queued pull holds the ticked students in the asking teacher's job row until the run ends.
Core's `test_table_coverage` is site-wide and was not run.

## P138.1 Be cautious of these when testing

| Trap | What to do |
|---|---|
| `--filter block_coursesync` on core's privacy `provider_test.php` runs only the per-component tests | Do not call it a full compliance run |

## Phase 139 - v1.43.2-beta (build 2026122001), 2026-12-20

A patch release of phases 134-138. No schema change and no upgrade step; the bump makes sites reload the new strings, so the
cache-purge warnings in phases 137 and 138 end here.


## Phase 140 - Marketplace package and release walkthrough for v1.43.2-beta, 2026-12-20

No plugin code changed. Both sets of files are outside the repository, under `cs-pro/walkthroughs/block_coursesync/`.

- `marketplace-v1.43.2-beta/`: listing.txt, listing.md, 10 screenshots, the ZIP of the tag. Not submitted. The ZIP still
  carries the three docs/ PDFs, which describe v1.36, and `.github/`.
- `WALKTHROUGH-2026-12-20-v1.43.2.md` (PDF in `pdf/`, scripts in `tool2/`): 106 screenshots on two new 5.3 sites
  (Compose project `cswalk2`, stopped). The three fixes of phase 137 behaved as described.

Open after it: dark mode, a choose-page section row on a striped line stays near-white; white badges on light grey; sideways
scroll and colliding columns at phone width; "Sync now" left in some texts; internal type names in result and history tables;
"Mapped to ..." shown twice after a setup code; "Manage the Connections" plural; "1 activities modified since".

Not walked: Moodle 5.0-5.2, most of the 23 activity types, keyboard and screen reader use. `tool2/all.sh` was edited after
the run and has not been run in that form.

## P140.1 Be cautious of these when testing

| Trap | What to do |
|---|---|
| Colour modes are off on a new 5.3 site, so "dark" screenshots come out light | Set `theme_boost/enablecolourmodes` first |
| With cron never run, background syncs run inside the page | Run `admin/cli/cron.php` before the background steps |
| The default blocked hosts and ports refuse the test source; restoring them breaks later shots | Restore last, and check any shot taken after |
| A screenshot script that parks the mouse over the page leaves a row or button hovered | Rule out hover before calling a colour a defect |
| A snapshot of settings written again on a second run saves the changed values | Write it once, or restore to the known defaults |

## Phase 141 - A day and a time of day for automatic syncs (v1.44.0-beta, build 2026122101, not committed), 2026-12-21

**Asked for:** "every Monday at 3:00AM, or every night at 12:00AM, or whenever they choose". Automatic syncs (phase 127) only had
hourly, daily and weekly, counted from the last run.

**Design (after the advisor).** Store the next run, do not derive it from `lastrun + interval`. New columns on
`block_coursesync_schedule`: `runday` (0 = Sunday), `runtime` (minutes after midnight), `timezone` (a name, nullable: XMLDB
rejects `DEFAULT=""` on a NOT NULL char) and `nextrun`. `schedule::next_occurrence()` works on the calendar in the zone
(`DateTimeImmutable`, `modify('+N day')` then `setTime()`), never `+ DAYSECS`. `enable()` sets the first `nextrun` to the next
occurrence, so a schedule saved on Thursday for Monday 03:00 does not run for a time already past; `tick()` sets the next one from
*now*, so three days of downtime give one run. A row with `runtime` NULL (every row from before, and every hourly one) keeps the
interval-since-`lastrun` code path untouched, so the 46 old schedule tests double as the regression proof. The zone is the
saving teacher's, stored as a name (a profile change later must not move a saved schedule). The time choices are every 15
minutes because the scheduled task is.

**Traps hit.**
- `(object) [...] + $fixed` is a TypeError (the cast binds first): `(object) ([...] + $fixed)`. 24 tests failed at once.
- PHP resolves a time that happens twice (01:30 on 2026-10-25 in London) to the *second* one (GMT), not the first, as I had
  assumed and written into a test. It does not matter for the schedule (once it has run, `after` is that moment and the next
  is tomorrow's), but the test and the docblock had to say "once", not "the first time".
- Behat shows the time as `3:15 AM`, with no leading zero; the first scenario looked for `03:15 AM`.
- Export of a privacy row gave `'1'`, not `1`, from the database: cast in `export_schedule()`.
- The test class helper named `at()` is a phpmd "short method name" violation; `time_at()`.
- phpcs: copying the licence header with `sed -n 1,16p` brought a blank line, so two blank lines before `namespace`.
- After the version bump, PHPUnit init had to be re-run on all four sites; and the host-only IP 192.168.56.10 was gone after a
  restart (web containers would not start until `sudo ip addr add 192.168.56.10/24 dev eth1`).

**Mutants (all killed).** `<=` to `<` in `is_due()`; the next run worked from the old `nextrun` instead of now; the first run
set to now instead of the next occurrence; the day added as 86,400 seconds instead of on the calendar.

**Checked.** PHPUnit 988 with `--fail-on-warning` on 5.0, 5.1, 5.2 and 5.3 (5 skipped, 1 on 5.3, as before). Behat: see CHANGES.
phplint, phpcs `--max-warnings 0`, phpdoc, validate, savepoints, mustache, grunt with moodle-plugin-ci 4.x (`ci-latest`) on the
5.1 CI copy, which was identical to the repo afterwards. **Not run:** GitHub CI, MariaDB, a real cron run at the chosen time,
the walkthrough PDFs (they still describe the old page).

## P141.1 Be cautious of these when testing

| Trap | What to do |
|---|---|
| A test of a clock change in a zone with no clock change (Asia/Tokyo) proves nothing | Use Europe/London, 2026-03-29 and 2026-10-25 |
| An old row is only an old row if the new columns are NULL | Drop the columns, insert, run the step, and assert `runtime` is NULL |
| "Runs once after downtime" passes if `tick()` is only called once | Call it again and count the jobs |
| A Behat scenario that waits for the wall clock | Assert the saved page, not the firing; firing is in PHPUnit with a frozen clock |

## Phase 142 - Walk-through PDFs rebuilt for v1.44.0-beta (docs only), 2026-12-21

The builder in `~/cs-pro/walkthroughs` last ran for v1.38.0-beta. Six releases changed what the guides describe, so this was a
rewrite of the text and new pictures, not a version bump. No plugin code changed.

- **Set-up guide** (37 pages, 51 pictures): Part 2 is now *Prepare this site as a source* and ends with a setup code; Part 3
  pastes the code (step 3.3) and runs the checklist (3.5); new Part 5 for *Run syncs in the background* and *Allow automatic
  syncs*; the by-hand source steps (the two roles, the token) are Appendix A (steps A.1-A.8) and typing the address, token and
  course is Appendix B. Part 4 now gives the *Course Sync submission puller* role (v1.42) first. Part 6 has a row for a refused
  setup code.
- **Teacher guide** (21 pages, 31 pictures): new Part 5 - Automatic sync with a day and time, and Copy a whole course; the
  "Nothing happens on its own" line is qualified.
- New scripts: `tool/part6.js` (phases src, dst, sched, settings), `quick.sh`, `sites/schedprep.php`; `all.sh` ends with it.
- Also: `FEATURES.pdf` (one page) updated to v1.44.0. PDFs copied to `docs/SETUP_WALKTHROUGH.pdf` and `TEACHER_WALKTHROUGH.pdf`.

**Traps hit.**
- The old wizard script failed at once: since v1.41 wizard step 1 has a second form, so `#id_submitbutton` matches two buttons.
- `passwordunmask`: the setup code field must be opened with `[data-passwordunmask="edit"]` before it can be filled.
- A helper `q(selector)` that took one argument silently ignored `{ hasText }`, so a wait matched two chips.
- The first sync page picture is only 111 px tall; the buttons are the whole point, so it is kept small on purpose.
- The checklist on a test site shows a *Warning* for "switches meant for test sites"; the text says so.
- The link on the settings page is "See whether this site is set up as Course Sync needs", not what I first wrote from memory:
  every UI name in the new text was checked against `lang/en/block_coursesync.php`.

**Checked.** No SLICED lines; every picture used; 0 images too wide; every bolded plugin label found in the language file; the
set-up and teacher text read from screenshots of the HTML (there is no PDF rasteriser here, so page breaks were not looked at).
**Not done.** `docs/TEACHER_SETUP.pdf` is not made by this builder and is still deleted in the working tree; the two copies the
README mentions in `~/cs-pro/` no longer exist and were not recreated. Moodle 5.0, 5.2 and 5.3 look not walked (pictures are 5.1).

## Phase 143 - Moodle Marketplace package for v1.44.0-beta, 2026-12-22

- **P143.1** The Plugins Directory is replaced by Moodle Marketplace, with its own account and rules. The official pages
  are Confluence pages that show nothing without JavaScript: render them in the Playwright container.
- **P143.2** Limits found: short description 270 characters, description 7,000, screenshots listed as 128-480 px wide,
  no SVG, a free listing cannot become paid, versions uploaded by hand.
- **P143.3** The automatic sync screenshot needs `block_coursesync/allowscheduledsync` = 1 on the demo site.
- **P143.4** README corrected: 15 web service functions (not 13), 23 activity types (not 5), 10 tables (not 2).
- Package: `~/cs-pro/walkthroughs/block_coursesync/marketplace-v1.44.0-beta/`. No plugin code changed.

| Be cautious of these when testing |
| --- |
| A tag can be behind `main`: check which commit the release ZIP is built from. |

## Phase 144 - Half-made activities and misreported failures (v1.44.1-beta, build 2026122501, not committed), 2026-12-25

Found while sketching a way for other plugins to ship handlers (GitHub issue 3).

- **P144.1** `create_copy()` only cleaned up when the handler had *returned* a course module. A throw inside the handler left
  the `course_modules` row, with the sync ID number. `create_course_module()` now remembers the cmid and the syncer discards it.
- **P144.2** `course_delete_module()` refuses a module with no instance. For one with an instance but no section it deletes the
  instance, *then* throws `cannotdeletemodulefromsection`. `discard()` places such a module in section 0 first, and removes
  directly whatever Moodle cannot.
- **P144.3** The first account of this overstated the other fix: `sync_each()` already caught per activity. The real gaps were
  `copy_questions_only()` running outside that `try`, `notes_for()` running after the copy existed (so a throw reported a copied
  activity as failed), and `failure_notes()` able to replace the reason.
- **P144.4** To make `page_add_instance()` throw for real in a test, send a name longer than the column (1333).
- **P144.5** To fail anywhere else, `handler_registry::replace_for_testing()` with `tests/fixtures/faulty_page_handler.php`.
- **P144.6** The test VM lost `192.168.56.10` again. PHPUnit only needs it for the containers to bind their ports, so
  `ip addr add 192.168.56.10/32 dev lo` is enough and touches no real network.

## P144.1 Be cautious of these when testing

| Be cautious of these when testing |
| --- |
| A test that replaces a handler must put it back in `tearDown()`. |
| A handler that catches and deletes only the `course_modules` row still leaves its instance rows. |
| Stray modules left by failures before v1.44.1 are not removed by upgrading. |

## Phase 145 - Unknown counts as holding work (v1.44.2-beta, build 2026122601, not committed), 2026-12-26

- **P145.1** `component_class_callback()` returns null, silently, for a component without the interface, so
  `has_people_data()` read "cannot say" as "nobody" and an update could delete the copy. No shipped type was affected:
  all 23 implement `core_userlist_provider` or `null_provider`, which a test now holds them to.
- **P145.2** A provider that throws counts as holding data too. `handle_update()` calls this after the fresh copy exists and
  before its `try`, so a throw there left a second, untracked copy.
- **P145.3** Before handlers from other plugins: the new-edition and status strings say "people have work", which is not
  known for a type that could not be asked. Reword them then.

## P145.1 Be cautious of these when testing

| Be cautious of these when testing |
| --- |
| Every core module has a provider: test "none" with a made-up component, or a `modules` row for a table such as `scale`. |
| A fixture provider must implement every method of the interface, or PHPUnit dies with a fatal error. |

## Phase 146 - Clearing old leftovers (v1.44.2-beta, not committed), 2026-12-26

- **P146.1** `instance = 0` alone is not safe to delete on: restore inserts the module with `instance = 0` and keeps the
  ID number, filling the instance in a later step. It sets `section` first, so the rule is `section = 0`. Age is no guide,
  as `added` comes from the backup.
- **P146.2** `find_existing()` and `existing_copies()` require a section too, so the Choose page offers the activity as new
  without deleting anything while showing a page. Removal happens in `run_locked()`, under the block's lock.
- **P146.3** No upgrade step: doing it at sync time also covers a run that PHP kills partway. The idea of ignoring and then
  clearing leftovers is from adamjenkins' PR #1.

## P146.1 Be cautious of these when testing

| Be cautious of these when testing |
| --- |
| A test that inserts a `course_modules` row and expects `find_existing()` to find it must give it a section. |

## Phase 147 - Three items left from PR #1 (v1.44.2-beta, not committed), 2026-12-26

- **P147.1** `automatic` was missing from the known reopen methods on every version, since the first commit; no test
  covered the method. A marks pull cannot open attempts on such a copy, because it writes through `mark_assign`.
- **P147.2** With Whoops on (developer messages displayed, not CLI, AJAX, PHPUnit or Behat), `debugging()` throws
  `Whoops\Exception\ErrorException`. Reproduced with a probe script on site A. Always use
  `local\diagnostics::message()`; a test refuses a direct call.
- **P147.3** `admin/cli` stays at the site root on 5.1 and later; there is no `public/admin/cli`.

## P147.1 Be cautious of these when testing

| Be cautious of these when testing |
| --- |
| PHPUnit and Behat turn Whoops off, so neither can show the throw. |
| `http://web-a` is the Behat address: probe the `https://` one. |

## Phase 148 - Edits inside an activity went unnoticed (v1.44.3-beta, not committed), 2026-12-26

- **P148.1** Change detection used the activity row's `timemodified`. Child content saved on its own pages leaves it alone, and
  a deletion leaves no time at all. Reproduced for book, lesson, feedback and data before the fix.
- **P148.2** The source now lists a `fingerprint` for the types in `get_activity::FINGERPRINTED`; history keeps it per copy.
  A new handler whose content is saved outside its settings form must be added to that list.
- **P148.3** Hashing the full quiz export took 1.2s and 6800 reads for ten quizzes of thirty questions. `listing_children()`
  runs the same export with each question named by id. Measure anything added to the listing.
- **P148.5** A first, hand-written SQL version of the quiz hash missed a hidden question and included unused categories.
  Fingerprint from the handler's own export. Sort anything the database may return in any order (files tie on sortorder).
- **P148.4** Copies made before have no fingerprint; only book chapters and lesson pages have times to fall back on.

## P148.1 Be cautious of these when testing

| Be cautious of these when testing |
| --- |
| Generators stamp child rows "now": backdate them, or the time fallback hides a missing fingerprint. |

