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

use block_coursesync\job;

/**
 * Runs one queued background sync, as the person who asked for it.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_job extends \core\task\adhoc_task {
    /**
     * What this task is called in the task list.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskrunjob', 'block_coursesync');
    }

    /**
     * Run the job. It records its own failures and never throws, so the task
     * system has nothing to retry.
     *
     * @return void
     */
    public function execute(): void {
        $data = $this->get_custom_data();

        if (!empty($data->jobid)) {
            job::run((int) $data->jobid);
        }
    }
}
