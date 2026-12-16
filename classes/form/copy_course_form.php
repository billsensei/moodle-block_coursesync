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

namespace block_coursesync\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Which source course to copy, and where the new course goes.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class copy_course_form extends \moodleform {
    /**
     * The fields. Custom data: categories, instanceid, courseid.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;

        foreach (['instanceid', 'courseid'] as $name) {
            $mform->addElement('hidden', $name, $this->_customdata[$name]);
            $mform->setType($name, PARAM_INT);
        }

        $mform->addElement('text', 'remotecourse', get_string('remotecourse', 'block_coursesync'), ['size' => 40]);
        $mform->setType('remotecourse', PARAM_RAW_TRIMMED);
        $mform->addRule('remotecourse', null, 'required', null, 'client');

        $mform->addElement('select', 'category', get_string('coursecategory'), $this->_customdata['categories']);

        $mform->addElement('text', 'fullname', get_string('copycoursefullname', 'block_coursesync'), ['size' => 60]);
        $mform->setType('fullname', PARAM_TEXT);

        $mform->addElement('text', 'shortname', get_string('copycourseshortname', 'block_coursesync'), ['size' => 30]);
        $mform->setType('shortname', PARAM_TEXT);

        $this->add_action_buttons(true, get_string('copycoursebutton', 'block_coursesync'));
    }
}
