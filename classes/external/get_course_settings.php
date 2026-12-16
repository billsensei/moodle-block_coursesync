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

namespace block_coursesync\external;

use block_coursesync\local\course_settings;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * The settings of one course, for a site copying the whole course.
 *
 * Read only, and held to the same permission as the other read functions: block/coursesync:sync in the course.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_course_settings extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course id on this site.', VALUE_REQUIRED),
        ]);
    }

    /**
     * The course, if the caller may sync it.
     *
     * @param int $courseid
     * @return \stdClass the course record, with its context validated
     */
    public static function checked_course(int $courseid): \stdClass {
        global $DB, $SITE;

        $course = $DB->get_record('course', ['id' => $courseid]);

        if (!$course || $course->id == $SITE->id) {
            throw new \moodle_exception('errorcoursenotfound', 'block_coursesync');
        }

        $context = \context_course::instance($course->id);

        // As get_course: a course that may not be synced is reported as one that does not exist.
        if (!has_capability('block/coursesync:sync', $context)) {
            throw new \moodle_exception('errorcoursenotfound', 'block_coursesync');
        }

        self::validate_context($context);

        return $course;
    }

    /**
     * Read the settings.
     *
     * @param int $courseid
     * @return array
     */
    public static function execute(int $courseid): array {
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);

        $course = self::checked_course($courseid);
        $context = \context_course::instance($course->id);
        $format = course_get_format($course);
        $options = [];

        // What is stored for the format, not what the format would fill in.
        foreach ($format->get_format_options() as $name => $value) {
            if (is_scalar($value)) {
                $options[] = ['name' => (string) $name, 'value' => (string) $value];
            }
        }

        $files = [];
        $fs = get_file_storage();

        foreach (course_settings::AREAS as $area) {
            foreach ($fs->get_area_files($context->id, 'course', $area, 0, 'filepath, filename', false) as $file) {
                $files[] = [
                    'area' => $area,
                    'filepath' => $file->get_filepath(),
                    'filename' => $file->get_filename(),
                    'filesize' => (int) $file->get_filesize(),
                    'contenthash' => $file->get_contenthash(),
                ];
            }
        }

        $result = [
            'summary' => (string) $course->summary,
            'summaryformat' => (int) $course->summaryformat,
            'format' => (string) $course->format,
            'lang' => (string) $course->lang,
            'formatoptions' => $options,
            'files' => $files,
        ];

        foreach (course_settings::NUMBERS as $name) {
            $result[$name] = (int) ($course->$name ?? 0);
        }

        return $result;
    }

    /**
     * Describes the return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $keys = [
            'summary' => new external_value(PARAM_RAW, 'The course description, as stored.'),
            'summaryformat' => new external_value(PARAM_INT, 'The format of the description.'),
            'format' => new external_value(PARAM_PLUGIN, 'The course format.'),
            'lang' => new external_value(PARAM_ALPHANUMEXT, 'The forced language, empty for none.'),
            'formatoptions' => new external_multiple_structure(
                new external_single_structure([
                    'name' => new external_value(PARAM_ALPHANUMEXT, 'The option.'),
                    'value' => new external_value(PARAM_RAW, 'Its value.'),
                ]),
                'The course format\'s own settings.'
            ),
            'files' => new external_multiple_structure(
                new external_single_structure([
                    'area' => new external_value(PARAM_ALPHA, 'summary or overviewfiles.'),
                    'filepath' => new external_value(PARAM_PATH, 'Path within the area.'),
                    'filename' => new external_value(PARAM_FILE, 'File name.'),
                    'filesize' => new external_value(PARAM_INT, 'Size in bytes.'),
                    'contenthash' => new external_value(PARAM_ALPHANUM, 'SHA-1 of the content.'),
                ]),
                'The description\'s files and the course image.'
            ),
        ];

        foreach (course_settings::NUMBERS as $name) {
            $keys[$name] = new external_value(PARAM_INT, 'The course setting of this name.');
        }

        return new external_single_structure($keys);
    }
}
