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

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the setup code that carries a connection from one site to the other.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(pairing_code::class)]
final class pairing_code_test extends advanced_testcase {
    /** @var string A well-formed token. */
    private const TOKEN = '0123456789abcdef0123456789abcdef';

    /**
     * A code reads back as what went in.
     */
    public function test_round_trip(): void {
        $code = pairing_code::encode('https://moodle.example.edu/lms', self::TOKEN, 'HIST 101 / é');

        $this->assertStringStartsWith('cs1.', $code);

        [$data, $problem] = pairing_code::decode($code);

        $this->assertNull($problem);
        $this->assertSame('https://moodle.example.edu/lms', $data->url);
        $this->assertSame(self::TOKEN, $data->token);
        $this->assertSame('HIST 101 / é', $data->course);
    }

    /**
     * No course is allowed: the source was set up for a category.
     */
    public function test_empty_course(): void {
        [$data, $problem] = pairing_code::decode(pairing_code::encode('https://moodle.example.edu', self::TOKEN));

        $this->assertNull($problem);
        $this->assertSame('', $data->course);
    }

    /**
     * Spaces and line breaks from a copy and paste are ignored.
     */
    public function test_whitespace_is_ignored(): void {
        $code = pairing_code::encode('https://moodle.example.edu', self::TOKEN, 'X');
        $messy = "  " . substr($code, 0, 20) . "\r\n" . substr($code, 20, 15) . "\n " . substr($code, 35) . "  ";

        [$data, $problem] = pairing_code::decode($messy);

        $this->assertNull($problem);
        $this->assertSame(self::TOKEN, $data->token);
    }

    /**
     * Things that are not a usable code, and the message each gets.
     *
     * @return array
     */
    public static function bad_code_provider(): array {
        $good = pairing_code::encode('https://moodle.example.edu', self::TOKEN, 'X');
        $parts = explode('.', $good);
        $encode = static fn(array $payload): string => 'cs1.' . rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=')
            . '.' . substr(hash('sha256', json_encode($payload)), 0, 6);
        $site = 'https://moodle.example.edu';

        return [
            'empty' => ['', 'errorcodemalformed'],
            'spaces only' => ["  \n ", 'errorcodemalformed'],
            'not a code' => ['hello', 'errorcodemalformed'],
            'a bare token' => [self::TOKEN, 'errorcodemalformed'],
            'a url' => ['https://moodle.example.edu', 'errorcodemalformed'],
            'another version' => ['cs2.' . $parts[1] . '.' . $parts[2], 'errorcodeversion'],
            'no check characters' => ['cs1.' . $parts[1], 'errorcodemalformed'],
            'cut short' => [substr($good, 0, -12), 'errorcodemalformed'],
            'payload cut short' => ['cs1.' . substr($parts[1], 0, -4) . '.' . $parts[2], 'errorcodechecksum'],
            'wrong check characters' => ['cs1.' . $parts[1] . '.000000', 'errorcodechecksum'],
            'not base64' => ['cs1.!!!!.abcdef', 'errorcodemalformed'],
            'too long' => ['cs1.' . str_repeat('A', 3000) . '.abcdef', 'errorcodemalformed'],
            'javascript url' => [$encode(['u' => 'javascript:alert(1)', 't' => self::TOKEN, 'c' => '']), 'errorurlbadscheme'],
            'plain http' => [$encode(['u' => 'http://moodle.example.edu', 't' => self::TOKEN, 'c' => '']), 'errorurlnothttps'],
            'credentials in url' => [
                $encode(['u' => 'https://a:b@moodle.example.edu', 't' => self::TOKEN, 'c' => '']),
                'errorurlcredentials',
            ],
            'short token' => [$encode(['u' => $site, 't' => 'abc123', 'c' => '']), 'errortokenmalformed'],
            'token with symbols' => [$encode(['u' => $site, 't' => str_repeat('z', 32), 'c' => '']), 'errortokenmalformed'],
            'control character in course' => [$encode(['u' => $site, 't' => self::TOKEN, 'c' => "a\x00b"]), 'errorcodemalformed'],
            'huge course' => [$encode(['u' => $site, 't' => self::TOKEN, 'c' => str_repeat('c', 300)]), 'errorcodemalformed'],
            'a number in place of the token' => [$encode(['u' => $site, 't' => 5, 'c' => '']), 'errorcodemalformed'],
            'a list in place of the object' => [$encode(['https://moodle.example.edu']), 'errorcodemalformed'],
        ];
    }

    /**
     * Each bad code is refused with the right message, and nothing is returned.
     *
     * @param string $code
     * @param string $expected
     */
    #[DataProvider('bad_code_provider')]
    public function test_bad_codes_are_refused(string $code, string $expected): void {
        [$data, $problem] = pairing_code::decode($code);

        $this->assertNull($data);
        $this->assertSame($expected, $problem);
    }

    /**
     * The token is not a secret from the code, but the code never shows it in plain text in the wrong place: the
     * encoded form is one opaque line.
     */
    public function test_code_is_one_line_of_url_safe_characters(): void {
        $code = pairing_code::encode('https://moodle.example.edu', self::TOKEN, 'a b/c+d');

        $this->assertMatchesRegularExpression('/^cs1\.[A-Za-z0-9_-]+\.[a-f0-9]{6}$/', $code);
    }
}
