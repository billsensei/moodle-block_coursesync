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
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Part of one of a course's own files: its description's, or its image.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_course_file extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course id on this site.', VALUE_REQUIRED),
            'area' => new external_value(PARAM_ALPHA, 'summary or overviewfiles.', VALUE_REQUIRED),
            'filepath' => new external_value(PARAM_PATH, 'Path within the area.', VALUE_REQUIRED),
            'filename' => new external_value(PARAM_FILE, 'File name.', VALUE_REQUIRED),
            'offset' => new external_value(PARAM_INT, 'Byte to start reading at.', VALUE_DEFAULT, 0),
            'length' => new external_value(PARAM_INT, 'How many bytes to read.', VALUE_DEFAULT, get_activity_file::MAX_CHUNK),
        ]);
    }

    /**
     * Read part of a file.
     *
     * @param int $courseid
     * @param string $area
     * @param string $filepath
     * @param string $filename
     * @param int $offset
     * @param int $length
     * @return array
     */
    public static function execute(
        int $courseid,
        string $area,
        string $filepath,
        string $filename,
        int $offset = 0,
        int $length = get_activity_file::MAX_CHUNK
    ): array {
        [
            'courseid' => $courseid,
            'area' => $area,
            'filepath' => $filepath,
            'filename' => $filename,
            'offset' => $offset,
            'length' => $length,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'area' => $area,
            'filepath' => $filepath,
            'filename' => $filename,
            'offset' => $offset,
            'length' => $length,
        ]);

        if ($offset < 0 || $length < 1) {
            throw new \invalid_parameter_exception('offset must not be negative and length must be positive');
        }

        if (!in_array($area, course_settings::AREAS, true)) {
            throw new \invalid_parameter_exception('unknown area');
        }

        $course = get_course_settings::checked_course($courseid);
        $context = \context_course::instance($course->id);
        $file = get_file_storage()->get_file($context->id, 'course', $area, 0, $filepath, $filename);

        if (!$file || $file->is_directory()) {
            throw new \moodle_exception('errorfilenotfound', 'block_coursesync');
        }

        $filesize = (int) $file->get_filesize();
        $length = min($length, get_activity_file::MAX_CHUNK);
        $content = $offset >= $filesize ? '' : get_activity_file::read_part($file, $offset, $length);
        $read = strlen($content);

        return [
            'filesize' => $filesize,
            'offset' => $offset,
            'returned' => $read,
            'eof' => ($offset + $read) >= $filesize,
            'contenthash' => $file->get_contenthash(),
            'content' => base64_encode($content),
        ];
    }

    /**
     * Describes the return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return get_activity_file::execute_returns();
    }
}
