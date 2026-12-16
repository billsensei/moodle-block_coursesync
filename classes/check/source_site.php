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

use block_coursesync\local\source_setup;
use core\check\check;
use core\check\result;

/**
 * If this site is a source, is it ready to be read?
 *
 * Reads only this site's own settings and tables: no request leaves the server and nothing is changed, so it is cheap to
 * show on any admin page.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class source_site extends check {
    /**
     * Where the one-page way to put it right is.
     *
     * @return \action_link|null
     */
    public function get_action_link(): ?\action_link {
        return new \action_link(
            new \moodle_url('/blocks/coursesync/preparesource.php'),
            get_string('preparetitle', 'block_coursesync')
        );
    }

    /**
     * The result.
     *
     * @return result
     */
    public function get_result(): result {
        if (!source_setup::is_source()) {
            return new result(result::NA, get_string('checksource_site_na', 'block_coursesync'));
        }

        $steps = source_setup::site_steps();

        $missing = [];

        foreach ($steps as $key => $done) {
            if (!$done) {
                $missing[] = get_string('checksource_site_' . $key, 'block_coursesync');
            }
        }

        if (!$missing) {
            return new result(result::OK, get_string('checksource_site_ok', 'block_coursesync'));
        }

        return new result(
            result::ERROR,
            get_string('checksource_site_error', 'block_coursesync'),
            get_string('checksource_site_error_details', 'block_coursesync', implode(', ', $missing))
        );
    }
}
