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
use block_coursesync\local\diagnostics;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A developer message must never end what was running.
 *
 * On a site that shows them with detailed error pages, debugging() throws.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(diagnostics::class)]
final class developer_messages_test extends advanced_testcase {
    /**
     * The message is given to debugging() as usual.
     */
    public function test_a_message_reaches_debugging(): void {
        diagnostics::message('block_coursesync: probe');

        $this->assertDebuggingCalled('block_coursesync: probe', DEBUG_DEVELOPER);
    }

    /**
     * Whatever showing it throws goes no further; the message goes to the PHP log instead.
     */
    public function test_a_message_that_cannot_be_shown_does_not_throw(): void {
        global $CFG;

        $this->resetAfterTest();
        $log = make_request_directory() . '/php.log';
        $previous = ini_set('error_log', $log);

        diagnostics::message('block_coursesync: probe', static function (): void {
            throw new \ErrorException('shown as an error');
        });

        ini_set('error_log', (string) $previous);
        $this->assertStringContainsString('block_coursesync: probe', file_get_contents($log));
    }

    /**
     * Nothing in the plugin calls debugging() past this, which would bring the problem back.
     */
    public function test_nothing_calls_debugging_directly(): void {
        global $CFG;

        $root = $CFG->dirroot . '/blocks/coursesync';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $direct = [];

        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);

            if ($file->getExtension() !== 'php' || str_starts_with($path, 'tests/') || $path === 'classes/local/diagnostics.php') {
                continue;
            }

            if (preg_match('/(?<![\w>:])\\\\?debugging\(\s*[^)\s]/', file_get_contents($file->getPathname()))) {
                $direct[] = $path;
            }
        }

        $this->assertSame([], $direct);
    }
}
