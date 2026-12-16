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

use block_coursesync\local\pairing_code;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Step 1 of the setup wizard, the quick way: paste the one-line setup code made on the source site.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup_code_form extends \moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    public function definition() {
        $mform = $this->_form;

        // A password field, so the token inside is not left on screen, and so a rejected code is not shown again.
        $mform->addElement('passwordunmask', 'setupcode', get_string('setupcode', 'block_coursesync'), ['size' => 60]);
        $mform->setType('setupcode', PARAM_RAW);
        $mform->addHelpButton('setupcode', 'setupcode', 'block_coursesync');

        $mform->addElement('hidden', 'instanceid');
        $mform->setType('instanceid', PARAM_INT);

        $mform->addElement('hidden', 'courseid');
        $mform->setType('courseid', PARAM_INT);

        $mform->addElement('hidden', 'step', 1);
        $mform->setType('step', PARAM_INT);

        $mform->addElement('hidden', 'usecode', 1);
        $mform->setType('usecode', PARAM_INT);

        $this->add_action_buttons(false, get_string('setupcodesave', 'block_coursesync'));
    }

    /**
     * Server-side validation: the code must read, and everything in it must pass the wizard's own rules.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        [$decoded, $problem] = pairing_code::decode((string) ($data['setupcode'] ?? ''));

        if ($decoded === null) {
            $errors['setupcode'] = get_string($problem, 'block_coursesync');
        }

        return $errors;
    }
}
