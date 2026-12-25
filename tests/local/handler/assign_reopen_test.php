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

namespace block_coursesync\local\handler;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * How a copied assignment lets students have another attempt.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(assign_handler::class)]
final class assign_reopen_test extends advanced_testcase {
    /**
     * The methods every supported version has.
     *
     * @return array
     */
    public static function methods(): array {
        return ['manual' => ['manual'], 'automatically' => ['automatic'], 'until pass' => ['untilpass']];
    }

    /**
     * A method this site has is kept, with its number of attempts.
     *
     * @param string $method
     */
    #[DataProvider('methods')]
    public function test_a_known_method_is_kept(string $method): void {
        global $CFG;

        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $this->assertSame([$method, 3], assign_handler::reopen_settings($method, 3));
    }

    /**
     * "Never" stays where it exists. Where Moodle has removed it, it means what
     * Moodle's own upgrade made it mean: until pass, with one attempt.
     */
    public function test_never_still_means_one_attempt(): void {
        global $CFG;

        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $expected = defined('ASSIGN_ATTEMPT_REOPEN_METHOD_NONE') ? ['none', -1] : ['untilpass', 1];

        $this->assertSame($expected, assign_handler::reopen_settings('none', -1));
        $this->assertSame($expected, assign_handler::reopen_settings('nonsense', -1));
    }
}
