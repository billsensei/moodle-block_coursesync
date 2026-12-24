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

use block_coursesync\local\handler\page_handler;

/**
 * The page handler, made to fail wherever a test asks it to.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class faulty_page_handler extends page_handler {
    /** @var string[] Where to fail: unplaced, placed, lost_scale, notes, check_payload, failure_notes. */
    public static array $fail = [];

    /**
     * Throw if the test asked for a failure here.
     *
     * @param string $where
     * @return void
     */
    protected static function maybe_fail(string $where): void {
        if (in_array($where, self::$fail, true)) {
            throw new \coding_exception('Deliberate failure at ' . $where);
        }
    }

    /**
     * Fails before or after the finished activity is put in its section.
     *
     * @param \stdClass $course
     * @param int $cmid
     * @param int $sectionnum
     * @return \stdClass
     */
    protected function finish_creation(\stdClass $course, int $cmid, int $sectionnum): \stdClass {
        self::maybe_fail('unplaced');
        $cm = parent::finish_creation($course, $cmid, $sectionnum);
        self::maybe_fail('placed');

        return $cm;
    }

    /**
     * May fail, or refuse the payload so that failure_notes() is asked for.
     *
     * @param activity_payload $payload
     * @return string|null
     */
    public function check_payload(activity_payload $payload): ?string {
        return in_array('failure_notes', self::$fail, true) ? 'errorwronghandler' : parent::check_payload($payload);
    }

    /**
     * May fail.
     *
     * @param activity_payload $payload
     * @param string $reason
     * @return array
     */
    public function failure_notes(activity_payload $payload, string $reason): array {
        self::maybe_fail('failure_notes');

        return [];
    }

    /**
     * May fail.
     *
     * @param activity_payload $payload
     * @return bool
     */
    public function lost_scale(activity_payload $payload): bool {
        self::maybe_fail('lost_scale');

        return false;
    }

    /**
     * May fail.
     *
     * @param activity_payload $payload
     * @return array
     */
    public function notes(activity_payload $payload): array {
        self::maybe_fail('notes');

        return [];
    }
}
