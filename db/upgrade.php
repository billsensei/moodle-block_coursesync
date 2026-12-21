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

/**
 * Upgrade steps for block_coursesync.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the block_coursesync plugin.
 *
 * @param int $oldversion the version we are upgrading from
 * @return bool
 */
function xmldb_block_coursesync_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026092001) {
        // Phase 2: the connection between this block instance and a remote source site.
        $table = new xmldb_table('block_coursesync_connection');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('blockinstanceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remoteurl', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('token', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('tokenhint', XMLDB_TYPE_CHAR, '8', null, null, null, null);
        $table->add_field('remotesitename', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('remoterelease', XMLDB_TYPE_CHAR, '50', null, null, null, null);
        $table->add_field('setupstage', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'url');
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'new');
        $table->add_field('lasterror', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('lastcheck', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $table->add_index('blockinstanceid', XMLDB_INDEX_UNIQUE, ['blockinstanceid']);
        $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026092001, 'coursesync');
    }

    if ($oldversion < 2026092002) {
        // Phase 3: which remote course this block is mapped to, and when it was
        // last actually synced.
        $table = new xmldb_table('block_coursesync_connection');

        $fields = [
            new xmldb_field('remotecourseref', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'remoterelease'),
            new xmldb_field('remotecourseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'remotecourseref'),
            new xmldb_field('remotecourseshortname', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'remotecourseid'),
            new xmldb_field('remotecoursename', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'remotecourseshortname'),
            new xmldb_field('lastsync', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'lastcheck'),
        ];

        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_block_savepoint(true, 2026092002, 'coursesync');
    }

    if ($oldversion < 2026092005) {
        // Phase 6: a record of every sync run, so a teacher can see what was
        // pulled and what was flagged for review.
        $table = new xmldb_table('block_coursesync_run');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('blockinstanceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timestarted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timefinished', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'ok');
        $table->add_field('errorkey', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('since', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lastsyncmoved', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('pulledcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('conflictcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('skippedcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('failedcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('pulled', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('conflicts', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('others', XMLDB_TYPE_TEXT, null, null, null, null, null);

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $table->add_index('blockinstanceid-timestarted', XMLDB_INDEX_NOTUNIQUE, ['blockinstanceid', 'timestarted']);
        $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026092005, 'coursesync');
    }

    if ($oldversion < 2026092405) {
        // Phase 35: what each grade pull wrote, so a later pull can update
        // its own grades and leave everyone else's alone.
        $table = new xmldb_table('block_coursesync_grade');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('blockinstanceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('gradeitemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remotecmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('itemnumber', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('finalgrade', XMLDB_TYPE_NUMBER, '10, 5', null, null, null, null);
        $table->add_field('feedbackhash', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remotetime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timepulled', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $table->add_index('gradeitemid-userid', XMLDB_INDEX_UNIQUE, ['gradeitemid', 'userid']);
        $table->add_index('blockinstanceid', XMLDB_INDEX_NOTUNIQUE, ['blockinstanceid']);
        $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026092405, 'coursesync');
    }

    if ($oldversion < 2026092407) {
        // Phase 37: grade pulls are written to the same history as syncs,
        // told apart by kind. Every earlier run copied activities.
        $table = new xmldb_table('block_coursesync_run');
        $field = new xmldb_field('kind', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'activities', 'userid');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_block_savepoint(true, 2026092407, 'coursesync');
    }

    if ($oldversion < 2026092502) {
        // Phase 41: which quiz attempts a pull brought across, so a later
        // pull neither duplicates them nor overwrites a teacher's marks.
        $table = new xmldb_table('block_coursesync_attempt');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('blockinstanceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remotecmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remoteattemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('marks', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timeimported', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $table->add_index('quizid-remoteattemptid', XMLDB_INDEX_UNIQUE, ['quizid', 'remoteattemptid']);
        $table->add_index('attemptid', XMLDB_INDEX_NOTUNIQUE, ['attemptid']);
        $table->add_index('blockinstanceid', XMLDB_INDEX_NOTUNIQUE, ['blockinstanceid']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026092502, 'coursesync');
    }

    if ($oldversion < 2026100501) {
        // Phase 60: which assignment submissions a pull brought across, so a
        // later pull neither duplicates them nor overwrites work changed here.
        $table = new xmldb_table('block_coursesync_submission');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('blockinstanceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('assignid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('submissionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remotecmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remoteattempt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('fingerprint', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('localfingerprint', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remotetime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timeimported', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $table->add_index('assignid-userid', XMLDB_INDEX_UNIQUE, ['assignid', 'userid']);
        $table->add_index('submissionid', XMLDB_INDEX_NOTUNIQUE, ['submissionid']);
        $table->add_index('blockinstanceid', XMLDB_INDEX_NOTUNIQUE, ['blockinstanceid']);
        $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026100501, 'coursesync');
    }

    if ($oldversion < 2026101001) {
        // Phase 66: which assignment marks a pull brought across, so a later
        // pull neither duplicates them nor overwrites a mark changed here.
        $table = new xmldb_table('block_coursesync_mark');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('blockinstanceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('assignid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('gradeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remotecmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remoteattempt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('fingerprint', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('localfingerprint', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remotetime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timeimported', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $table->add_index('assignid-userid', XMLDB_INDEX_UNIQUE, ['assignid', 'userid']);
        $table->add_index('gradeid', XMLDB_INDEX_NOTUNIQUE, ['gradeid']);
        $table->add_index('blockinstanceid', XMLDB_INDEX_NOTUNIQUE, ['blockinstanceid']);
        $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026101001, 'coursesync');
    }

    if ($oldversion < 2026101901) {
        $table = new xmldb_table('block_coursesync_question');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('entryid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('questionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('fingerprint', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timesynced', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $table->add_index('entryid', XMLDB_INDEX_UNIQUE, ['entryid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026101901, 'coursesync');
    }

    if ($oldversion < 2026110101) {
        $table = new xmldb_table('block_coursesync_section');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('blockinstanceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('remotesectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('localsectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timesynced', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        $table->add_index('blockinstanceid-remotesectionid', XMLDB_INDEX_UNIQUE, ['blockinstanceid', 'remotesectionid']);
        $table->add_index('blockinstanceid-localsectionid', XMLDB_INDEX_UNIQUE, ['blockinstanceid', 'localsectionid']);
        $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026110101, 'coursesync');
    }

    if ($oldversion < 2026110401) {
        // A pull can now bring a student's earlier attempts across, so the
        // record of what was brought is kept for each attempt, not for each
        // student. Written to be run again if it stopped half way: every
        // part checks first.
        foreach (
            [
                'block_coursesync_submission' => ['submissionid', 'assign_submission'],
                'block_coursesync_mark' => ['gradeid', 'assign_grades'],
            ] as $tablename => [$rowfield, $localtable]
        ) {
            $table = new xmldb_table($tablename);
            $field = new xmldb_field('attemptnumber', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', $rowfield);

            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }

            // Every existing row is for the attempt it was actually written
            // to here - the number on the submission or grade it points at -
            // whatever attempt the other site called it (remoteattempt). A
            // row whose submission or grade has since gone stays at 0.
            $rows = $DB->get_recordset_sql(
                "SELECT l.id, t.attemptnumber
                   FROM {{$tablename}} l
                   JOIN {{$localtable}} t ON t.id = l.{$rowfield}
                  WHERE t.attemptnumber <> l.attemptnumber"
            );

            foreach ($rows as $row) {
                $DB->set_field($tablename, 'attemptnumber', $row->attemptnumber, ['id' => $row->id]);
            }

            $rows->close();

            // The new key first and the old one after, so the table is never
            // left without a unique key if this stops between the two.
            $new = new xmldb_index('assignid-userid-attemptnumber', XMLDB_INDEX_UNIQUE, ['assignid', 'userid', 'attemptnumber']);

            if (!$dbman->index_exists($table, $new)) {
                $dbman->add_index($table, $new);
            }

            $old = new xmldb_index('assignid-userid', XMLDB_INDEX_UNIQUE, ['assignid', 'userid']);

            if ($dbman->index_exists($table, $old)) {
                $dbman->drop_index($table, $old);
            }
        }

        upgrade_block_savepoint(true, 2026110401, 'coursesync');
    }

    if ($oldversion < 2026121201) {
        // Runs that happen in the background.
        $table = new xmldb_table('block_coursesync_job');

        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('blockinstanceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('kind', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'activities');
            $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'queued');
            $table->add_field('params', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('progressdone', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('progresstotal', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('progressname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('runid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('errorkey', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timestarted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timefinished', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('blockinstanceid-status', XMLDB_INDEX_NOTUNIQUE, ['blockinstanceid', 'status']);
            $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
            $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026121201, 'coursesync');
    }

    if ($oldversion < 2026121203) {
        // Automatic syncs.
        $table = new xmldb_table('block_coursesync_schedule');

        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('blockinstanceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('frequency', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'daily');
            $table->add_field('status', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'active');
            $table->add_field('stopreason', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('lastrun', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('lastwaiting', XMLDB_TYPE_CHAR, '40', null, null, null, null);
            $table->add_field('lasterror', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('blockinstanceid', XMLDB_INDEX_UNIQUE, ['blockinstanceid']);
            $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
            $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $dbman->create_table($table);
        }

        upgrade_block_savepoint(true, 2026121203, 'coursesync');
    }

    if ($oldversion < 2026121602) {
        // The roles that let a manager give a teacher the permissions Moodle gives no teacher (v1.42.0). They were made by
        // hand before; one made by hand with the same short name is completed, not duplicated.
        \block_coursesync\local\teacher_roles::install();

        upgrade_block_savepoint(true, 2026121602, 'coursesync');
    }

    if ($oldversion < 2026122101) {
        // A day and a time of day for automatic syncs (v1.44.0). A schedule saved before this has no time set and
        // keeps running every hour, day or week since its last run, until it is saved again.
        $table = new xmldb_table('block_coursesync_schedule');
        $fields = [
            new xmldb_field('runday', XMLDB_TYPE_INTEGER, '1', null, null, null, null, 'lastrun'),
            new xmldb_field('runtime', XMLDB_TYPE_INTEGER, '4', null, null, null, null, 'runday'),
            new xmldb_field('timezone', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'runtime'),
            new xmldb_field('nextrun', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timezone'),
        ];

        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_block_savepoint(true, 2026122101, 'coursesync');
    }

    return true;
}
