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
 * The Course Sync checklist: one line for each thing that has to be true on this site, in green or red.
 *
 * The same checks are in Moodle's System status report. Nothing here changes anything, and nothing here makes a request to
 * another site: each check reads this site's settings and tables.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use block_coursesync\local\checklist;
use core\output\html_writer;

admin_externalpage_setup('block_coursesync_checklist');

$PAGE->set_url(new moodle_url('/blocks/coursesync/checklist.php'));
$PAGE->set_title(get_string('checklisttitle', 'block_coursesync'));
$PAGE->set_heading(get_string('checklisttitle', 'block_coursesync'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('checklisttitle', 'block_coursesync'));
echo html_writer::tag('p', get_string('checklistintro', 'block_coursesync', (new moodle_url('/report/status/index.php'))->out()));

$table = new html_table();
$table->attributes['class'] = 'generaltable table-sm';
$table->head = [
    get_string('checklistcheck', 'block_coursesync'),
    get_string('checkliststatus', 'block_coursesync'),
    get_string('checklistdetails', 'block_coursesync'),
];

foreach (checklist::checks() as $check) {
    $result = $check->get_result();
    $details = s($result->get_details());
    $action = $check->get_action_link();

    if ($action && $result->get_status() !== core\check\result::OK && $result->get_status() !== core\check\result::NA) {
        $details .= ' ' . $OUTPUT->render($action);
    }

    $table->data[] = [
        s($check->get_name()),
        $OUTPUT->check_result($result),
        html_writer::tag('div', s($result->get_summary()), ['class' => 'fw-bold']) . $details,
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
