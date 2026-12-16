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
 * Where a long run says how far it has got.
 *
 * Nothing listens unless a background job asks to: a run in the page reports to nobody.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /** @var callable|null Told (done, total, name of what it is on). */
    protected static $listener = null;

    /**
     * Listen for progress, or stop listening.
     *
     * @param callable|null $listener
     * @return void
     */
    public static function listen(?callable $listener): void {
        self::$listener = $listener;
    }

    /**
     * Say how far a run has got.
     *
     * @param int $done how many activities are finished
     * @param int $total how many there are
     * @param string $name the one it is on
     * @return void
     */
    public static function report(int $done, int $total, string $name = ''): void {
        if (self::$listener !== null) {
            (self::$listener)($done, $total, $name);
        }
    }
}
