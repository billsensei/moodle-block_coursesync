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

namespace block_coursesync\task;

use block_coursesync\schedule;

/**
 * Queues the automatic syncs that are due. It only queues: each run happens in the background, as its teacher.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_schedules extends \core\task\scheduled_task {
    /**
     * What this task is called in the task list.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskrunschedules', 'block_coursesync');
    }

    /**
     * Queue what is due.
     *
     * @return void
     */
    public function execute(): void {
        $queued = schedule::tick();

        if ($queued > 0) {
            mtrace("Course Sync: queued {$queued} automatic sync(s).");
        }
    }
}
