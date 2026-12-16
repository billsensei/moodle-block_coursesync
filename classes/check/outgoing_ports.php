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

use core\check\check;
use core\check\result;

/**
 * Does Moodle's list of allowed outgoing ports include the ones the connections use?
 *
 * Reads only this site's own settings and tables: no request leaves the server and nothing is changed, so it is cheap to
 * show on any admin page.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class outgoing_ports extends check {
    /**
     * The ports Moodle may call, from the site's HTTP security settings.
     *
     * @return int[] empty when any port is allowed
     */
    public static function allowed_ports(): array {
        $ports = [];

        foreach (preg_split('/\R/', (string) get_config('core', 'curlsecurityallowedport')) as $line) {
            if (trim($line) !== '' && ctype_digit(trim($line))) {
                $ports[] = (int) trim($line);
            }
        }

        return $ports;
    }

    /**
     * The port a stored site address is reached on.
     *
     * @param string $url
     * @return int
     */
    public static function port_of(string $url): int {
        $parts = parse_url($url);

        if (!empty($parts['port'])) {
            return (int) $parts['port'];
        }

        return strtolower($parts['scheme'] ?? 'https') === 'http' ? 80 : 443;
    }

    /**
     * The result. The port numbers are shown and nothing else about a connection.
     *
     * @return result
     */
    public function get_result(): result {
        global $DB;

        if (!$DB->record_exists('block_coursesync_connection', [])) {
            return new result(result::NA, get_string('checkoutgoing_ports_na', 'block_coursesync'));
        }

        $allowed = self::allowed_ports();

        if (!$allowed) {
            return new result(result::OK, get_string('checkoutgoing_ports_ok', 'block_coursesync'));
        }

        $refused = [];

        foreach ($DB->get_fieldset_select('block_coursesync_connection', 'remoteurl', 'remoteurl <> ?', ['']) as $url) {
            $port = self::port_of((string) $url);

            if (!in_array($port, $allowed, true)) {
                $refused[$port] = $port;
            }
        }

        if (!$refused) {
            return new result(result::OK, get_string('checkoutgoing_ports_ok', 'block_coursesync'));
        }

        sort($refused);

        return new result(
            result::WARNING,
            get_string('checkoutgoing_ports_warning', 'block_coursesync'),
            get_string('checkoutgoing_ports_warning_details', 'block_coursesync', implode(', ', $refused))
        );
    }
}
