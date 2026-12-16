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
 * Making and completing the roles Course Sync uses, without disturbing roles an administrator already made.
 *
 * Roles are found by short name, so one an administrator made by hand (the guides in docs/ say how) is adopted rather than
 * duplicated. Everything here only adds: an existing role keeps its other permissions, its context levels and its names.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class roles {
    /**
     * Whether a role already holds what it should, in the places it should be assignable.
     *
     * @param int $roleid
     * @param string[] $capabilities allowed in the role's definition
     * @param int[] $levels context levels
     * @return bool
     */
    public static function ready(int $roleid, array $capabilities, array $levels): bool {
        global $DB;

        $systemid = \context_system::instance()->id;

        foreach ($capabilities as $capability) {
            if (
                !$DB->record_exists('role_capabilities', [
                    'roleid' => $roleid, 'capability' => $capability, 'contextid' => $systemid, 'permission' => CAP_ALLOW,
                ])
            ) {
                return false;
            }
        }

        return !array_diff($levels, array_map('intval', get_role_contextlevels($roleid)));
    }

    /**
     * Make a role, or bring an existing one (by short name) up to what is needed.
     *
     * @param string $shortname
     * @param string $name
     * @param string $description
     * @param string[] $capabilities allowed in the role's definition
     * @param int[] $levels context levels it must be assignable at
     * @return int the role id
     */
    public static function ensure(string $shortname, string $name, string $description, array $capabilities, array $levels): int {
        global $DB;

        $role = $DB->get_record('role', ['shortname' => $shortname]);

        if ($role) {
            $roleid = (int) $role->id;
        } else {
            // Role names are unique too; do not fail because someone already has a role with this one.
            if ($DB->record_exists('role', ['name' => $name])) {
                $name .= ' (Course Sync)';
            }

            $roleid = create_role($name, $shortname, $description);
        }

        $systemid = \context_system::instance()->id;

        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, $systemid, true);
        }

        $have = array_map('intval', get_role_contextlevels($roleid));
        $want = array_values(array_unique(array_merge($have, $levels)));

        if (array_diff($want, $have)) {
            set_role_contextlevels($roleid, $want);
        }

        return $roleid;
    }

    /**
     * Let the Manager role assign a role, and see it among the roles a person holds.
     *
     * Core fills in neither when a role is made in code (the Define roles page does, from its tick boxes), and a role
     * nobody may assign is of no use. Only managers: handing out a role is a decision for them, not for every teacher.
     * Core's own insert does not check for an existing row and the table's index would refuse a second one, so a role an
     * administrator already ticked by hand is left as it is.
     *
     * @param int $roleid
     * @return void
     */
    public static function allow_managers(int $roleid): void {
        global $DB;

        foreach (get_archetype_roles('manager') as $manager) {
            if (!$DB->record_exists('role_allow_assign', ['roleid' => $manager->id, 'allowassign' => $roleid])) {
                core_role_set_assign_allowed($manager->id, $roleid);
            }

            if (!$DB->record_exists('role_allow_view', ['roleid' => $manager->id, 'allowview' => $roleid])) {
                core_role_set_view_allowed($manager->id, $roleid);
            }
        }
    }
}
