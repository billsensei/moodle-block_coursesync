<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace block_coursesync;

/**
 * What one run of a sync did.
 *
 * Built up during a run, shown on the result page, and written to the sync
 * history by history::record().
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_result {
    /** @var string[] remote cmid => the content hash the source listed, before anything was fetched */
    public array $fingerprints = [];

    /** @var array remote cmid => [local cmid => the content hash kept with that copy] */
    public array $pulledfingerprints = [];

    /** @var bool Whether the run got far enough to be trusted. */
    public bool $success = true;

    /** @var string|null Language string identifier for a run that failed outright. */
    public ?string $errorkey = null;

    /** @var array[] One entry per activity the run considered. */
    public array $items = [];

    /** @var bool Whether lastsync was moved forward. */
    public bool $lastsyncupdated = false;

    /** @var int The time the run asked the source about. */
    public int $since = 0;

    /** @var int The history row this run was written to. */
    public int $runid = 0;

    /** @var int How many sections the run created here to match the source's. */
    public int $sectionscreated = 0;

    /**
     * @var int[] After an automatic run: the source's activities it left for a person to decide about - changed since
     *      they were copied, clashing with something here, or matching something here by name.
     */
    public array $waiting = [];

    /** @var bool Whether the teacher asked for the sections already here to be updated. */
    public bool $updatesectionsasked = false;

    /** @var int How many sections already here were brought into line, at the teacher's request. */
    public int $sectionsupdated = 0;

    /** @var int How many files used by section descriptions could not be copied. */
    public int $sectionfilesfailed = 0;

    /** @var bool Whether the source could not list its sections, so activities went in by number. */
    public bool $sectionsunavailable = false;

    /**
     * The run could not start or could not finish.
     *
     * @param string $errorkey a language string identifier in block_coursesync
     * @return self
     */
    public static function failure(string $errorkey): self {
        $result = new self();
        $result->success = false;
        $result->errorkey = $errorkey;

        return $result;
    }

    /**
     * Record an activity that was created.
     *
     * @param string $name
     * @param string $modname
     * @param int $remotecmid
     * @param int $localcmid
     * @param string[] $notes language string identifiers for anything the user should know
     * @param string|null $detailkey a language string identifier, when how it was created needs saying
     * @return void
     */
    public function add_created(
        string $name,
        string $modname,
        int $remotecmid,
        int $localcmid,
        array $notes = [],
        ?string $detailkey = null
    ): void {
        $this->items[] = [
            'outcome' => 'created',
            'name' => $name,
            'modname' => $modname,
            'remotecmid' => $remotecmid,
            'localcmid' => $localcmid,
            'notes' => $notes,
            'detail' => $detailkey,
        ];
    }

    /**
     * Record a quiz whose questions were copied without the quiz.
     *
     * @param string $name
     * @param string $modname
     * @param int $remotecmid
     * @param string[] $notes language string identifiers for anything the user should know
     * @return void
     */
    public function add_questions_copied(string $name, string $modname, int $remotecmid, array $notes = []): void {
        $this->items[] = [
            'outcome' => 'questions',
            'name' => $name,
            'modname' => $modname,
            'remotecmid' => $remotecmid,
            'localcmid' => 0,
            'notes' => $notes,
            'detail' => 'syncquestionsonlydetail',
        ];
    }

    /**
     * Record an activity whose local copy was brought up to date.
     *
     * @param string $name
     * @param string $modname
     * @param int $remotecmid
     * @param int $localcmid the fresh copy, which carries the identity from now on
     * @param string $howkey a language string identifier: replaced, or added as a new edition
     * @param string[] $notes language string identifiers for anything the user should know
     * @return void
     */
    public function add_updated(
        string $name,
        string $modname,
        int $remotecmid,
        int $localcmid,
        string $howkey,
        array $notes = []
    ): void {
        $this->items[] = [
            'outcome' => 'updated',
            'name' => $name,
            'modname' => $modname,
            'remotecmid' => $remotecmid,
            'localcmid' => $localcmid,
            'notes' => $notes,
            'detail' => $howkey,
        ];
    }

    /**
     * Record an activity that was already here, not made by this plugin, and
     * is now linked to the original: it carries the marker from now on.
     *
     * @param string $name
     * @param string $modname
     * @param int $remotecmid
     * @param int $localcmid the activity here, now linked
     * @return void
     */
    public function add_linked(string $name, string $modname, int $remotecmid, int $localcmid): void {
        $this->items[] = [
            'outcome' => 'linked',
            'name' => $name,
            'modname' => $modname,
            'remotecmid' => $remotecmid,
            'localcmid' => $localcmid,
            'notes' => [],
            'detail' => 'synclinked',
        ];
    }

    /**
     * Record an activity that was left alone.
     *
     * @param string $name
     * @param string $modname
     * @param int $remotecmid
     * @param string $reasonkey a language string identifier explaining why
     * @return void
     */
    public function add_skipped(string $name, string $modname, int $remotecmid, string $reasonkey): void {
        $this->items[] = [
            'outcome' => 'skipped',
            'name' => $name,
            'modname' => $modname,
            'remotecmid' => $remotecmid,
            'localcmid' => 0,
            'notes' => [],
            'detail' => $reasonkey,
        ];
    }

    /**
     * Record an activity that was left alone because something is already there.
     *
     * A conflict is never resolved automatically. The existing activity is not
     * overwritten and a second copy is not made; the run records what it found
     * and leaves the decision to a person.
     *
     * @param string $name
     * @param string $modname
     * @param int $remotecmid
     * @param int $localcmid the activity already in the destination course
     * @param string $reasonkey a language string identifier explaining what was found
     * @return void
     */
    public function add_conflict(
        string $name,
        string $modname,
        int $remotecmid,
        int $localcmid,
        string $reasonkey
    ): void {
        $this->items[] = [
            'outcome' => 'conflict',
            'name' => $name,
            'modname' => $modname,
            'remotecmid' => $remotecmid,
            'localcmid' => $localcmid,
            'notes' => [],
            'detail' => $reasonkey,
        ];
    }

    /**
     * Record an activity that could not be created.
     *
     * @param string $name
     * @param string $modname
     * @param int $remotecmid
     * @param string $reasonkey a language string identifier explaining why
     * @param array $notes anything more a person needs to act on it, as for add_created()
     * @return void
     */
    public function add_failed(string $name, string $modname, int $remotecmid, string $reasonkey, array $notes = []): void {
        $this->items[] = [
            'outcome' => 'failed',
            'name' => $name,
            'modname' => $modname,
            'remotecmid' => $remotecmid,
            'localcmid' => 0,
            'notes' => $notes,
            'detail' => $reasonkey,
        ];
    }

    /**
     * How many activities had a given outcome.
     *
     * @param string $outcome one of created, updated, linked, questions, conflict, skipped, failed
     * @return int
     */
    public function count(string $outcome): int {
        return count(array_filter($this->items, static fn(array $item): bool => $item['outcome'] === $outcome));
    }

    /**
     * Did the teacher leave anything out of this run?
     *
     * This is what stops the last synced marker moving past an activity that
     * was deliberately not copied. Without it, choosing "not this one" would
     * mean never being offered it again, which is not what not-this-one means.
     *
     * @return bool
     */
    public function has_deselected(): bool {
        foreach ($this->items as $item) {
            // Copying only a quiz's questions leaves the quiz itself not copied.
            if (($item['detail'] ?? null) === 'syncskippeddeselected' || $item['outcome'] === 'questions') {
                return true;
            }
        }

        return false;
    }

    /**
     * Did everything the run attempted actually work?
     *
     * Conflicts do not count against this. A conflict is a decision the run
     * made and wrote down, not something that went wrong, and holding the last
     * synced marker for one would re-flag every previously pulled activity on
     * the next run.
     *
     * @return bool
     */
    public function is_clean(): bool {
        return $this->success && $this->count('failed') === 0;
    }

    /**
     * Is there anything here a person needs to look at?
     *
     * @return bool
     */
    public function needs_review(): bool {
        return $this->count('conflict') > 0 || $this->count('failed') > 0;
    }

    /**
     * A sentence summarising the run.
     *
     * @return string
     */
    public function get_message(): string {
        if (!$this->success) {
            return get_string($this->errorkey, 'block_coursesync');
        }

        if ($this->items === []) {
            // Nothing copied, but sections may have been brought into line.
            $notes = [];

            if ($this->sectionscreated > 0) {
                $notes[] = get_string('syncsectionscreated', 'block_coursesync', $this->sectionscreated);
            }

            if ($this->sectionsupdated > 0) {
                $notes[] = get_string('syncsectionsupdated', 'block_coursesync', $this->sectionsupdated);
            }

            if ($this->sectionfilesfailed > 0) {
                $notes[] = get_string('syncsectionfilesfailed', 'block_coursesync', $this->sectionfilesfailed);
            }

            return $notes === [] ? get_string('syncnothingtodo', 'block_coursesync') : implode(' ', $notes);
        }

        $message = get_string('syncsummary', 'block_coursesync', (object) [
            'created' => $this->count('created'),
            'updated' => $this->count('updated'),
            'conflicts' => $this->count('conflict'),
            'skipped' => $this->count('skipped'),
            'failed' => $this->count('failed'),
        ]);

        if ($this->count('linked') > 0) {
            $message .= ' ' . get_string('synclinkedsummary', 'block_coursesync', $this->count('linked'));
        }

        if ($this->count('questions') > 0) {
            $message .= ' ' . get_string('syncquestionsonlysummary', 'block_coursesync', $this->count('questions'));
        }

        if ($this->sectionscreated > 0) {
            $message .= ' ' . get_string('syncsectionscreated', 'block_coursesync', $this->sectionscreated);
        }

        if ($this->sectionsupdated > 0) {
            $message .= ' ' . get_string('syncsectionsupdated', 'block_coursesync', $this->sectionsupdated);
        }

        if ($this->sectionfilesfailed > 0) {
            $message .= ' ' . get_string('syncsectionfilesfailed', 'block_coursesync', $this->sectionfilesfailed);
        }

        if ($this->sectionsunavailable && ($this->count('created') > 0 || $this->updatesectionsasked)) {
            $message .= ' ' . get_string('syncsectionsunavailable', 'block_coursesync');
        }

        return $message;
    }

    /**
     * Render one entry from a handler's notes(): a plain language string
     * key, or a [key, $a] pair when the string takes a parameter.
     *
     * The result is HTML, and the parameter is escaped here, once, for every
     * caller: it can carry text from the other site - the names of files a
     * description links to - and both sync.php and history.php print the
     * result as it is. The history keeps notes as they were recorded, so
     * escaping where they are made would not protect runs already stored.
     *
     * @param string|array{0:string,1:mixed} $note
     * @return string HTML
     */
    public static function describe_note($note): string {
        if (is_array($note)) {
            $a = is_scalar($note[1] ?? null) ? s((string) $note[1]) : '';

            return get_string((string) $note[0], 'block_coursesync', $a);
        }

        return get_string($note, 'block_coursesync');
    }
}
