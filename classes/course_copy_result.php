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

/**
 * How making a course to copy into went.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_copy_result {
    /**
     * Use the success() and failure() factories instead.
     *
     * @param bool $success
     * @param string|null $errorkey why nothing was created
     * @param int $courseid the new course
     * @param int $blockinstanceid its block
     * @param string[] $notes language string identifiers for what could not be brought across
     * @param int $newsitems the number of announcements to set once the activities are in
     */
    protected function __construct(
        /** @var bool Whether a course was created. */
        public readonly bool $success,
        /** @var string|null Why none was. */
        public readonly ?string $errorkey,
        /** @var int The new course. */
        public readonly int $courseid,
        /** @var int The new course's block. */
        public readonly int $blockinstanceid,
        /** @var string[] What could not be brought across. */
        public readonly array $notes,
        /** @var int Announcements to show, set after the copy. */
        public readonly int $newsitems = 0
    ) {
    }

    /**
     * A course was created.
     *
     * @param int $courseid
     * @param int $blockinstanceid
     * @param string[] $notes
     * @param int $newsitems
     * @return self
     */
    public static function success(int $courseid, int $blockinstanceid, array $notes, int $newsitems = 0): self {
        return new self(true, null, $courseid, $blockinstanceid, $notes, $newsitems);
    }

    /**
     * Nothing was created.
     *
     * @param string $errorkey a language string identifier in block_coursesync
     * @return self
     */
    public static function failure(string $errorkey): self {
        return new self(false, $errorkey, 0, 0, []);
    }
}
