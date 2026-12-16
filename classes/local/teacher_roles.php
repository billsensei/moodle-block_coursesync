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
 * The two roles that let a manager give a teacher what Moodle gives no teacher by default.
 *
 * "Course Sync connector" holds the one permission to set up the connection (block/coursesync:configure, manager-only in
 * core's defaults) and "Course Sync submission puller" the one that pulling students' assignment submissions needs
 * (mod/assign:editothersubmission, which no role has). They are the roles docs/TEACHER_SETUP.md used to tell an
 * administrator to make by hand, with the same short names, so a site that already made them keeps them.
 *
 * Neither is given to anyone: a manager assigns one, in a course or a category, from the course's own Participants page
 * (or the link in the block). Only Manager may assign them - not Editing teacher - and nothing about the Editing teacher
 * role changes. Installed with the plugin and by the upgrade that introduced them; nothing here runs on a page.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teacher_roles {
    /** @var string Short name of the role that may set up the connection. */
    public const CONNECTOR = 'coursesyncconnector';

    /** @var string Short name of the role that may pull students' assignment submissions. */
    public const PULLER = 'coursesyncsubmissions';

    /** @var int[] Where both may be assigned. */
    private const LEVELS = [CONTEXT_COURSECAT, CONTEXT_COURSE];

    /**
     * Make the two roles, or complete ones of those short names that are already there, and let managers assign them.
     *
     * Safe to run again, and on a site where an administrator made the roles by hand and ticked "Allow role assignments".
     *
     * @return void
     */
    public static function install(): void {
        // Moodle registers a plugin's capabilities after db/install.php and db/upgrade.php have run, and a role cannot be
        // given one that is not registered. On a site upgrading from a version before block/coursesync:configure existed that
        // matters in both places, so they are registered here first. Doing it twice is harmless.
        update_capabilities('block_coursesync');

        // Role names are data an administrator may change, stored once, so they are plain English here: the plugin's own
        // language files may not be readable by the string manager while the plugin is being installed.
        $connector = roles::ensure(
            self::CONNECTOR,
            'Course Sync connector',
            'May set up the Course Sync connection in a course.',
            ['block/coursesync:configure'],
            self::LEVELS
        );
        $puller = roles::ensure(
            self::PULLER,
            'Course Sync submission puller',
            'May pull students\' assignment submissions from the other site in a course.',
            ['mod/assign:editothersubmission'],
            self::LEVELS
        );

        roles::allow_managers($connector);
        roles::allow_managers($puller);
    }

    /**
     * What is wrong with the two roles, if anything. Reads the database only.
     *
     * @return string[] the short names of roles that are missing or incomplete, or whose assigning managers cannot
     */
    public static function problems(): array {
        global $DB;

        $wanted = [
            self::CONNECTOR => ['block/coursesync:configure'],
            self::PULLER => ['mod/assign:editothersubmission'],
        ];
        $problems = [];

        foreach ($wanted as $shortname => $capabilities) {
            $role = $DB->get_record('role', ['shortname' => $shortname]);

            if (!$role || !roles::ready((int) $role->id, $capabilities, self::LEVELS)) {
                $problems[] = $shortname;
                continue;
            }

            foreach (get_archetype_roles('manager') as $manager) {
                if (!$DB->record_exists('role_allow_assign', ['roleid' => $manager->id, 'allowassign' => $role->id])) {
                    $problems[] = $shortname;
                    break;
                }
            }
        }

        return $problems;
    }

    /**
     * The id of the connector role, if it exists.
     *
     * @return int|null
     */
    public static function connector_id(): ?int {
        global $DB;

        $id = $DB->get_field('role', 'id', ['shortname' => self::CONNECTOR]);

        return $id === false ? null : (int) $id;
    }

    /**
     * Remove every role Course Sync made, with the plugin.
     *
     * They hold core permissions (set up the connection, edit others' submissions, use REST) that would outlive the plugin
     * on whoever still holds them. Deleting a role also removes its assignments and its rows in the allow tables.
     *
     * @return void
     */
    public static function uninstall(): void {
        global $DB;

        foreach ([self::CONNECTOR, self::PULLER, source_setup::ROLE_REST, source_setup::ROLE_READER] as $shortname) {
            $role = $DB->get_record('role', ['shortname' => $shortname]);

            if ($role) {
                delete_role($role->id);
            }
        }
    }
}
