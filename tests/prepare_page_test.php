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

namespace block_coursesync;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Tests for who can reach the "Prepare this site as a source" page.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class prepare_page_test extends advanced_testcase {
    /**
     * The page is in the admin tree, and only someone who may change site configuration can open it.
     */
    public function test_page_needs_site_config(): void {
        global $CFG;

        require_once($CFG->libdir . '/adminlib.php');

        $this->resetAfterTest();

        // Plugin settings are only loaded into the tree for someone who may configure the site.
        $this->setAdminUser();
        $page = admin_get_root(true, false)->locate('block_coursesync_preparesource');

        $this->assertInstanceOf(\admin_externalpage::class, $page);
        $this->assertStringContainsString('/blocks/coursesync/preparesource.php', $page->url->out(false));

        $this->assertTrue($page->check_access());

        // A manager, who has most of the site but not the configuration, and a teacher, who has none of it.
        $manager = $this->getDataGenerator()->create_user();
        role_assign($this->get_role_id('manager'), $manager->id, \context_system::instance()->id);
        $this->setUser($manager);
        $this->assertFalse($page->check_access());

        $teacher = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);
        $this->assertFalse($page->check_access());

        $this->setUser(0);
        $this->assertFalse($page->check_access());
    }

    /**
     * The checklist page is in the admin tree on the same terms: administrators only.
     */
    public function test_checklist_page_needs_site_config(): void {
        global $CFG;

        require_once($CFG->libdir . '/adminlib.php');

        $this->resetAfterTest();

        $this->setAdminUser();
        $page = admin_get_root(true, false)->locate('block_coursesync_checklist');
        $this->assertInstanceOf(\admin_externalpage::class, $page);
        $this->assertStringContainsString('/blocks/coursesync/checklist.php', $page->url->out(false));
        $this->assertTrue($page->check_access());

        $manager = $this->getDataGenerator()->create_user();
        role_assign($this->get_role_id('manager'), $manager->id, \context_system::instance()->id);
        $this->setUser($manager);
        $this->assertFalse($page->check_access());
    }

    /**
     * The id of a role by its short name.
     *
     * @param string $shortname
     * @return int
     */
    private function get_role_id(string $shortname): int {
        global $DB;

        return (int) $DB->get_field('role', 'id', ['shortname' => $shortname], MUST_EXIST);
    }
}
