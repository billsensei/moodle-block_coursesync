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

namespace block_coursesync\local;

use core\output\html_writer;

/**
 * The table of what a grade, attempt, submission or marks pull did to each activity: counts only.
 *
 * Shown in the sync history and on the page a background pull finishes on, so the two read alike.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pull_counts_table {
    /**
     * Render a pull's per-activity counts - gradebook grades, then quiz attempts, submissions and marks - or a line
     * saying there were none. A run from before attempts came has no kind on its rows: they are all grades.
     *
     * @param array $activities the run's recorded activities
     * @param \context $coursecontext where the activity names are shown
     * @return string
     */
    public static function render(array $activities, \context $coursecontext): string {
        if ($activities === []) {
            return html_writer::tag('p', get_string('historynothing', 'block_coursesync'));
        }

        $tables = [
            'grade' => [
                'gradessectiongrades',
                ['gradescolactivity', 'gradescoladd', 'gradescolupdate', 'gradescolsame', 'gradescolconflict',
                    'gradescolskipped', 'gradescolreleased'],
                ['add', 'update', 'same', 'conflict', 'skipped', 'released'],
            ],
            'submission' => [
                'submissionssection',
                ['submissionscolassignment', 'gradescoladd', 'gradescolupdate', 'submissionscolsame', 'gradescolconflict',
                    'gradescolskipped'],
                ['add', 'update', 'same', 'conflict', 'skipped'],
            ],
            'mark' => [
                'markssection',
                ['submissionscolassignment', 'gradescoladd', 'gradescolupdate', 'submissionscolsame', 'gradescolconflict',
                    'gradescolskipped', 'markscolreleased'],
                ['add', 'update', 'same', 'conflict', 'skipped', 'released'],
            ],
            'attempt' => [
                'attemptssection',
                ['attemptscolquiz', 'gradescoladd', 'gradescolupdate', 'attemptscolsame', 'gradescolconflict',
                    'gradescolskipped'],
                ['add', 'update', 'same', 'conflict', 'skipped'],
            ],
        ];
        $out = '';

        foreach ($tables as $kind => [$headingkey, $columns, $outcomes]) {
            $rows = '';

            foreach ($activities as $activity) {
                if (($activity['kind'] ?? 'grade') !== $kind) {
                    continue;
                }

                $cells = html_writer::tag('td', format_string($activity['name'] ?? '', true, ['context' => $coursecontext]));

                foreach ($outcomes as $outcome) {
                    $cells .= html_writer::tag('td', (int) ($activity[$outcome] ?? 0));
                }

                $rows .= html_writer::tag('tr', $cells);
            }

            if ($rows === '') {
                continue;
            }

            $head = '';

            foreach ($columns as $key) {
                $head .= html_writer::tag('th', get_string($key, 'block_coursesync'));
            }

            $out .= html_writer::tag('h5', get_string($headingkey, 'block_coursesync'), ['class' => 'mt-3'])
                . html_writer::tag(
                    'table',
                    html_writer::tag('thead', html_writer::tag('tr', $head)) . html_writer::tag('tbody', $rows),
                    ['class' => 'table table-sm table-striped']
                );
        }

        return $out;
    }
}
