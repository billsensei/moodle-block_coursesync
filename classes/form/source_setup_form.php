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

use block_coursesync\local\source_setup;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * The choices for "Prepare this site as a source": which course or category the sync account may read, and its name.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class source_setup_form extends \moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('select', 'scope', get_string('preparescope', 'block_coursesync'), [
            'course' => get_string('prepare_scope_course', 'block_coursesync'),
            'category' => get_string('prepare_scope_category', 'block_coursesync'),
        ]);
        $mform->setDefault('scope', 'course');
        $mform->addHelpButton('scope', 'preparescope', 'block_coursesync');

        $mform->addElement('course', 'courseid', get_string('preparecourse', 'block_coursesync'), [
            'multiple' => false,
            'includefrontpage' => false,
        ]);
        $mform->hideIf('courseid', 'scope', 'eq', 'category');

        $mform->addElement(
            'autocomplete',
            'categoryid',
            get_string('preparecategory', 'block_coursesync'),
            \core_course_category::make_categories_list()
        );
        $mform->hideIf('categoryid', 'scope', 'eq', 'course');

        $mform->addElement('text', 'username', get_string('prepareusername', 'block_coursesync'), ['size' => 30]);
        $mform->setType('username', PARAM_USERNAME);
        $mform->setDefault('username', source_setup::DEFAULT_USERNAME);
        $mform->addHelpButton('username', 'prepareusername', 'block_coursesync');

        $this->add_action_buttons(false, get_string('prepareshowplan', 'block_coursesync'));
    }

    /**
     * Server-side validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        $options = self::options($data);
        $problem = source_setup::validate($options);

        if ($problem !== null) {
            $field = in_array($problem, ['errorprepareusername', 'errorprepareaccount', 'errorprepareadmin'], true)
                ? 'username'
                : ($options['scope'] === 'category' ? 'categoryid' : 'courseid');
            $errors[$field] = get_string($problem, 'block_coursesync');
        }

        return $errors;
    }

    /**
     * The options source_setup takes, from what the form posted.
     *
     * @param array|\stdClass $data
     * @return array
     */
    public static function options($data): array {
        $data = (array) $data;
        $scope = ($data['scope'] ?? '') === 'category' ? 'category' : 'course';
        $courseid = $data['courseid'] ?? 0;
        $courseid = is_array($courseid) ? (int) reset($courseid) : (int) $courseid;

        return [
            'scope' => $scope,
            'scopeid' => $scope === 'category' ? (int) ($data['categoryid'] ?? 0) : $courseid,
            'username' => (string) ($data['username'] ?? ''),
        ];
    }
}
