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

namespace block_coursesync\check;

use advanced_testcase;
use block_coursesync\connection;
use block_coursesync\local\checklist;
use block_coursesync\local\source_setup;
use block_coursesync\local\teacher_roles;
use core\check\result;
use core\encryption;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the checks that make up the Course Sync checklist.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(testing_flags::class)]
#[CoversClass(encryption_key::class)]
#[CoversClass(cron::class)]
#[CoversClass(source_site::class)]
#[CoversClass(teacher_roles::class)]
#[CoversClass(failed_connections::class)]
#[CoversClass(outgoing_ports::class)]
#[CoversClass(checklist::class)]
final class checks_test extends advanced_testcase {
    /**
     * Put a connection row in.
     *
     * @param string $url
     * @param string $status
     * @return void
     */
    private function connection(string $url = 'https://source.example.edu', string $status = connection::STATUS_OK): void {
        global $DB;

        static $next = 1;

        $DB->insert_record('block_coursesync_connection', (object) [
            'blockinstanceid' => 5000 + $next++,
            'courseid' => 2,
            'remoteurl' => $url,
            'status' => $status,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * The status of a check as it is now.
     *
     * @param \core\check\check $check
     * @return string
     */
    private function state_of(\core\check\check $check): string {
        return $check->get_result()->get_status();
    }

    public function test_testing_flags(): void {
        global $CFG;

        $this->resetAfterTest();
        unset($CFG->block_coursesync_allowhttp, $CFG->block_coursesync_allowprivateurls);
        $this->assertSame(result::OK, $this->state_of(new testing_flags()));

        $CFG->block_coursesync_allowhttp = true;
        $result = (new testing_flags())->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString('block_coursesync_allowhttp', $result->get_details());
        $this->assertStringNotContainsString('allowprivateurls', $result->get_details());

        $CFG->block_coursesync_allowprivateurls = true;
        $this->assertStringContainsString('allowprivateurls', (new testing_flags())->get_result()->get_details());
    }

    public function test_encryption_key(): void {
        global $CFG;

        $this->resetAfterTest();
        $CFG->secretdataroot = make_temp_directory('coursesync-check-secret');
        $this->assertSame(result::NA, $this->state_of(new encryption_key()), 'no connection, nothing stored');

        $this->connection();
        $this->assertFalse(encryption::key_exists());
        $this->assertSame(result::ERROR, $this->state_of(new encryption_key()));

        encryption::create_key();
        $this->assertSame(result::OK, $this->state_of(new encryption_key()));
    }

    public function test_cron(): void {
        $this->resetAfterTest();
        set_config('runinbackground', 0, 'block_coursesync');
        set_config('allowscheduledsync', 0, 'block_coursesync');
        set_config('lastcronstart', 0, 'tool_task');
        $this->assertSame(result::NA, $this->state_of(new cron()), 'not needed, not a problem');

        set_config('runinbackground', 1, 'block_coursesync');
        $this->assertSame(result::WARNING, $this->state_of(new cron()));

        set_config('lastcronstart', time(), 'tool_task');
        $this->assertSame(result::OK, $this->state_of(new cron()));

        set_config('runinbackground', 0, 'block_coursesync');
        set_config('allowscheduledsync', 1, 'block_coursesync');
        set_config('lastcronstart', 0, 'tool_task');
        $this->assertSame(result::WARNING, $this->state_of(new cron()), 'scheduled sync needs it too');
    }

    public function test_source_site(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $service = $DB->get_record('external_services', ['shortname' => source_setup::SERVICE], '*', MUST_EXIST);
        $DB->set_field('external_services', 'enabled', 0, ['id' => $service->id]);
        $DB->delete_records('external_services_users', ['externalserviceid' => $service->id]);
        $this->assertSame(result::NA, $this->state_of(new source_site()), 'never prepared: not a source');

        $DB->set_field('external_services', 'enabled', 1, ['id' => $service->id]);
        $CFG->enablewebservices = 0;
        set_config('webserviceprotocols', '');
        $result = (new source_site())->get_result();
        $this->assertSame(result::ERROR, $result->get_status());
        $this->assertStringContainsString('web services', $result->get_details());
        $this->assertStringContainsString('REST', $result->get_details());
        $this->assertStringNotContainsString('Course Sync service', $result->get_details());

        $CFG->enablewebservices = 1;
        set_config('webserviceprotocols', 'rest');
        $this->assertSame(result::OK, $this->state_of(new source_site()));

        // A service that was switched off after being used is still a source: someone is authorised to read it.
        $DB->set_field('external_services', 'enabled', 0, ['id' => $service->id]);
        $this->assertSame(result::NA, $this->state_of(new source_site()));
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('external_services_users', (object) [
            'externalserviceid' => $service->id,
            'userid' => $user->id,
            'timecreated' => time(),
        ]);
        $result = (new source_site())->get_result();
        $this->assertSame(result::ERROR, $result->get_status());
        $this->assertStringContainsString('Course Sync service', $result->get_details());
        $this->assertNotNull((new source_site())->get_action_link());
    }

    public function test_teacher_roles(): void {
        global $DB;

        $this->resetAfterTest();
        $this->assertSame(result::OK, $this->state_of(new \block_coursesync\check\teacher_roles()));

        $connector = (int) $DB->get_field('role', 'id', ['shortname' => teacher_roles::CONNECTOR]);
        $DB->delete_records('role_allow_assign', ['allowassign' => $connector]);
        $result = (new \block_coursesync\check\teacher_roles())->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString(teacher_roles::CONNECTOR, $result->get_details());
        $this->assertStringNotContainsString(teacher_roles::PULLER, $result->get_details());

        delete_role((int) $DB->get_field('role', 'id', ['shortname' => teacher_roles::PULLER]));
        $result = (new \block_coursesync\check\teacher_roles())->get_result();
        $this->assertStringContainsString(teacher_roles::PULLER, $result->get_details());

        teacher_roles::install();
        $this->assertSame(result::OK, $this->state_of(new \block_coursesync\check\teacher_roles()));
    }

    public function test_failed_connections(): void {
        $this->resetAfterTest();
        $this->assertSame(result::NA, $this->state_of(new failed_connections()));

        $this->connection();
        $this->assertSame(result::OK, $this->state_of(new failed_connections()));

        $this->connection('https://secret-name.example.edu', connection::STATUS_ERROR);
        $this->connection('https://other.example.edu', connection::STATUS_ERROR);
        $result = (new failed_connections())->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString('2 ', $result->get_summary());
        $this->assertStringNotContainsString('example.edu', $result->get_summary() . $result->get_details(), 'no names');
    }

    public function test_outgoing_ports(): void {
        $this->resetAfterTest();
        set_config('curlsecurityallowedport', '');
        $this->assertSame(result::NA, $this->state_of(new outgoing_ports()));

        $this->connection('https://source.example.edu');
        $this->connection('http://plain.example.edu:8080/moodle');
        $this->assertSame(result::OK, $this->state_of(new outgoing_ports()), 'no list: every port is allowed');

        set_config('curlsecurityallowedport', "443\n8443");
        $result = (new outgoing_ports())->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString('8080', $result->get_details());
        $this->assertStringNotContainsString('443', $result->get_details());

        set_config('curlsecurityallowedport', "443\n8080");
        $this->assertSame(result::OK, $this->state_of(new outgoing_ports()));
    }

    public function test_port_of(): void {
        $this->assertSame(443, outgoing_ports::port_of('https://a.example.edu'));
        $this->assertSame(80, outgoing_ports::port_of('http://a.example.edu/x'));
        $this->assertSame(8443, outgoing_ports::port_of('https://a.example.edu:8443'));
    }

    public function test_the_checks_are_in_moodles_status_report(): void {
        $refs = array_map(static fn($check) => $check->get_ref(), \core\check\manager::get_status_checks());

        foreach (checklist::checks() as $check) {
            $this->assertContains('block_coursesync_' . $check->get_id(), $refs);
        }
    }

    public function test_every_check_has_a_name_and_a_summary(): void {
        $this->resetAfterTest();

        foreach (checklist::checks() as $check) {
            $this->assertStringNotContainsString('[[', $check->get_name());
            $result = $check->get_result();
            $this->assertNotSame('', $result->get_summary());
            $this->assertStringNotContainsString('[[', $result->get_summary() . $result->get_details());
        }
    }
}
