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

use block_coursesync\remote_url;

/**
 * The one-line setup code that carries a connection from the source site to the destination.
 *
 * The source site's "prepare this site" page makes it; the destination's setup wizard reads it. It holds the three
 * things the wizard would otherwise ask for one at a time: the source site's address, the security token and,
 * if the source site was set up for one course, that course. It is a secret, exactly as the token is: anyone who
 * holds it can read what the token can read.
 *
 * Form: <code>cs1.</code> + base64url(JSON) + <code>.</code> + the first six hex characters of the JSON's SHA-256.
 * The check characters are there to catch a code cut short by a copy and paste, not to protect it.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pairing_code {
    /** @var string What every code of this version starts with. */
    public const PREFIX = 'cs1.';

    /** @var int The longest code read. A real one is a few hundred characters. */
    private const MAXLENGTH = 2000;

    /**
     * Make a code.
     *
     * @param string $url the source site's address
     * @param string $token the security token
     * @param string $course the source course (short name or id); empty when the site was set up for a category
     * @return string
     */
    public static function encode(string $url, string $token, string $course = ''): string {
        $json = json_encode(['u' => $url, 't' => $token, 'c' => $course], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return self::PREFIX . self::base64url_encode($json) . '.' . self::check($json);
    }

    /**
     * Read a code.
     *
     * Everything inside is checked with the rules the wizard's own fields use, so a code cannot carry in
     * something those fields would refuse.
     *
     * @param string $code what the person pasted; spaces and line breaks are ignored
     * @return array{0: ?\stdClass, 1: ?string} [url, token and course, null] or [null, language string key]
     */
    public static function decode(string $code): array {
        $code = preg_replace('/\s+/', '', $code);

        if ($code === '' || strlen($code) > self::MAXLENGTH) {
            return [null, 'errorcodemalformed'];
        }

        if (!str_starts_with($code, self::PREFIX)) {
            // A different version of the code, or not a code at all.
            return [null, preg_match('/^cs\d+\./', $code) ? 'errorcodeversion' : 'errorcodemalformed'];
        }

        $parts = explode('.', substr($code, strlen(self::PREFIX)));

        if (count($parts) !== 2 || !preg_match('/^[A-Za-z0-9_-]+$/', $parts[0]) || !preg_match('/^[a-f0-9]{6}$/', $parts[1])) {
            return [null, 'errorcodemalformed'];
        }

        $json = self::base64url_decode($parts[0]);

        if ($json === null || !hash_equals(self::check($json), $parts[1])) {
            return [null, 'errorcodechecksum'];
        }

        $data = json_decode($json, true);

        if (
            !is_array($data) || !is_string($data['u'] ?? null) || !is_string($data['t'] ?? null)
            || !is_string($data['c'] ?? null)
        ) {
            return [null, 'errorcodemalformed'];
        }

        $problem = remote_url::validate($data['u']);

        if ($problem !== null) {
            return [null, $problem];
        }

        if (!preg_match('/^[a-f0-9]{32}$/i', $data['t'])) {
            return [null, 'errortokenmalformed'];
        }

        $course = trim($data['c']);

        if (strlen($course) > 255 || preg_match('/[\x00-\x1f]/', $course)) {
            return [null, 'errorcodemalformed'];
        }

        return [(object) ['url' => trim($data['u']), 'token' => $data['t'], 'course' => $course], null];
    }

    /**
     * The check characters of a payload.
     *
     * @param string $json
     * @return string
     */
    private static function check(string $json): string {
        return substr(hash('sha256', $json), 0, 6);
    }

    /**
     * Base64 that is safe in a URL and has no padding.
     *
     * @param string $data
     * @return string
     */
    private static function base64url_encode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * The reverse of base64url_encode().
     *
     * @param string $data
     * @return string|null null when it is not valid base64
     */
    private static function base64url_decode(string $data): ?string {
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
