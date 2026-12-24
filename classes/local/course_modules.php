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

/**
 * Deleting and moving course modules on Moodle 5.0 to 5.3.
 *
 * Moodle 5.2 deprecated course_delete_module() and moveto_module() in favour
 * of course format actions, which 5.0 and 5.1 do not have. These use the new
 * actions where they exist and the old functions where they do not, so no
 * version logs a deprecation.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_modules {
    /**
     * Delete a course module.
     *
     * @param int $cmid
     * @param bool $async true to have a task do it later
     * @return void
     */
    public static function delete(int $cmid, bool $async = false): void {
        global $CFG;

        require_once($CFG->dirroot . '/course/lib.php');

        if (self::has_format_actions()) {
            $courseid = \context_module::instance($cmid)->get_course_context()->instanceid;
            \core_courseformat\formatactions::cm($courseid)->delete($cmid, $async);
            return;
        }

        \course_delete_module($cmid, $async);
    }

    /**
     * Take out a course module whose creation did not finish.
     *
     * It may have got no further than its own row, have an instance but no
     * section yet, or be complete. Moodle's own deletion refuses the first, so
     * that one, and anything it fails on, is removed directly. It refuses the
     * second too, after removing the instance, so such a module is put in a
     * section first.
     *
     * @param int $cmid
     * @return void
     */
    public static function discard(int $cmid): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/course/lib.php');

        $cm = $DB->get_record('course_modules', ['id' => $cmid], 'id, course, instance, section');

        if ($cm && $cm->instance) {
            try {
                if (!$cm->section) {
                    \course_add_cm_to_section($cm->course, $cmid, 0);
                }

                self::delete($cmid);
            } catch (\Throwable $e) {
                debugging(
                    'block_coursesync: Moodle could not delete course module ' . $cmid . ': ' . $e->getMessage(),
                    DEBUG_DEVELOPER
                );
            }
        }

        $left = $DB->get_record('course_modules', ['id' => $cmid], 'id, section');

        if ($left) {
            $sequence = (string) $DB->get_field('course_sections', 'sequence', ['id' => $left->section]);

            if ($sequence !== '') {
                $others = array_diff(explode(',', $sequence), [(string) $cmid]);
                $DB->set_field('course_sections', 'sequence', implode(',', $others), ['id' => $left->section]);
            }

            $DB->delete_records('course_modules', ['id' => $cmid]);
        }

        // Also where a handler removed the row itself and left the context.
        \context_helper::delete_instance(CONTEXT_MODULE, $cmid);

        if ($cm) {
            \rebuild_course_cache($cm->course, true);
        }
    }

    /**
     * Move a course module to a section, before another module or to the end.
     *
     * @param \cm_info $cm the module to move, as modinfo knows it
     * @param \stdClass $section the section row to move it to
     * @param \stdClass|null $beforemod the module it goes in front of
     * @return void
     */
    public static function move(\cm_info $cm, \stdClass $section, ?\stdClass $beforemod = null): void {
        global $CFG;

        require_once($CFG->dirroot . '/course/lib.php');

        if (self::has_format_actions()) {
            $actions = \core_courseformat\formatactions::cm($cm->course);

            if ($beforemod) {
                $actions->move_before((int) $cm->id, (int) $beforemod->id);
            } else {
                $actions->move_end_section((int) $cm->id, (int) $section->id);
            }

            return;
        }

        \moveto_module($cm, $section, $beforemod);
    }

    /**
     * Whether this Moodle has the course format actions for modules (5.2+).
     *
     * @return bool
     */
    protected static function has_format_actions(): bool {
        return method_exists(\core_courseformat\local\cmactions::class, 'move_before');
    }
}
