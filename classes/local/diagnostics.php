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
 * The plugin's developer messages.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class diagnostics {
    /**
     * Give a developer message without letting it end what is running.
     *
     * Where detailed error pages are on and developer messages are displayed,
     * debugging() throws. Most of these messages are given while catching one
     * failed activity, so that would end the whole run before it was recorded.
     * A message that cannot be shown goes to the PHP error log.
     *
     * @param string $message
     * @param callable|null $show stands in for debugging(), in tests only
     * @return void
     */
    public static function message(string $message, ?callable $show = null): void {
        try {
            $show === null ? debugging($message, DEBUG_DEVELOPER) : $show($message);
        } catch (\Throwable $e) {
            error_log($message); // phpcs:ignore moodle.PHP.ForbiddenFunctions.FoundWithAlternative
        }
    }
}
