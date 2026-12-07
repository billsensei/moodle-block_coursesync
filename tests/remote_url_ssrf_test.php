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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests that the remote site address cannot be pointed at this server's own network.
 *
 * A destination site makes server-side requests to whatever address is stored,
 * so an address an attacker chooses is an attacker asking this server to make
 * requests on their behalf. These are the cases that must be refused.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(remote_url::class)]
final class remote_url_ssrf_test extends advanced_testcase {
    /**
     * Addresses that must be refused, and why.
     *
     * @return array
     */
    public static function blocked_provider(): array {
        return [
            'loopback v4' => ['https://127.0.0.1/moodle', 'errorurlprivate'],
            'loopback v4 elsewhere in range' => ['https://127.9.9.9/', 'errorurlprivate'],
            'loopback by name' => ['https://localhost/moodle', 'errorurlprivate'],
            'loopback v6' => ['https://[::1]/moodle', 'errorurlprivate'],
            'private 10/8' => ['https://10.1.2.3/', 'errorurlprivate'],
            'private 172.16/12' => ['https://172.16.5.5/', 'errorurlprivate'],
            'private 192.168/16' => ['https://192.168.1.50/', 'errorurlprivate'],
            'link-local' => ['https://169.254.10.10/', 'errorurlprivate'],
            'cloud metadata endpoint' => ['https://169.254.169.254/latest/meta-data/', 'errorurlprivate'],
            'unspecified address' => ['https://0.0.0.0/', 'errorurlprivate'],
            'carrier grade nat' => ['https://100.100.100.100/', 'errorurlprivate'],
            'unique local v6' => ['https://[fd00::1]/', 'errorurlprivate'],
            'link local v6' => ['https://[fe80::1]/', 'errorurlprivate'],
            'private with a port' => ['https://192.168.56.10:8443/', 'errorurlprivate'],
            'ipv4-compatible v6 loopback' => ['https://[::127.0.0.1]/', 'errorurlprivate'],
            'nat64 metadata endpoint' => ['https://[64:ff9b::a9fe:a9fe]/', 'errorurlprivate'],
            '6to4 loopback' => ['https://[2002:7f00:1::]/', 'errorurlprivate'],
            'multicast' => ['https://224.0.0.1/', 'errorurlprivate'],
            'broadcast' => ['https://255.255.255.255/', 'errorurlprivate'],
            'reserved' => ['https://240.1.2.3/', 'errorurlprivate'],
            'mapped loopback' => ['https://[::ffff:127.0.0.1]/', 'errorurlprivate'],
            'mapped loopback in hex' => ['https://[::ffff:7f00:1]/', 'errorurlprivate'],
            'mapped metadata endpoint' => ['https://[::ffff:a9fe:a9fe]/', 'errorurlprivate'],
            'mapped private 10/8' => ['https://[::ffff:10.0.0.1]/', 'errorurlprivate'],
            'mapped unspecified address' => ['https://[::ffff:0.0.0.0]/', 'errorurlprivate'],
            'mapped unspecified address in hex' => ['https://[::ffff:0:0]/', 'errorurlprivate'],
            'siit loopback' => ['https://[::ffff:0:127.0.0.1]/', 'errorurlprivate'],
            'siit metadata endpoint' => ['https://[::ffff:0:a9fe:a9fe]/', 'errorurlprivate'],
            'multicast v6' => ['https://[ff02::1]/', 'errorurlprivate'],
        ];
    }

    /**
     * Addresses on this server's own networks are refused.
     *
     * @param string $url
     * @param string $expected
     */
    #[DataProvider('blocked_provider')]
    public function test_private_addresses_are_refused(string $url, string $expected): void {
        $this->resetAfterTest();

        $this->assertSame($expected, remote_url::validate($url), "Should have refused {$url}");
        $this->assertNotEmpty(get_string($expected, 'block_coursesync'));
    }

    /**
     * Schemes other than http and https are refused before anything else.
     *
     * @return array
     */
    public static function scheme_provider(): array {
        return [
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html;base64,PHNjcmlwdD4='],
            'file' => ['file:///etc/passwd'],
            'gopher' => ['gopher://example.edu:70/'],
            'ftp' => ['ftp://example.edu/'],
            'dict' => ['dict://example.edu:2628/'],
        ];
    }

    /**
     * A scheme that is not http or https is refused.
     *
     * @param string $url
     */
    #[DataProvider('scheme_provider')]
    public function test_other_schemes_are_refused(string $url): void {
        $this->resetAfterTest();

        $problem = remote_url::validate($url);

        $this->assertNotNull($problem, "Should have refused {$url}");
        $this->assertContains($problem, ['errorurlbadscheme', 'errorurlmalformed']);
    }

    /**
     * Plain http is still refused, separately from the address checks, because
     * a token must never travel unencrypted.
     */
    public function test_http_is_still_refused(): void {
        $this->resetAfterTest();

        $this->assertSame('errorurlnothttps', remote_url::validate('http://moodle.example.edu'));
    }

    /**
     * The development override lets a private address through, and only then.
     */
    public function test_override_allows_private_addresses(): void {
        global $CFG;

        $this->resetAfterTest();

        $private = 'https://192.168.56.10:8443';

        // Off by default, whatever the site is.
        $this->assertFalse(remote_url::private_addresses_allowed());
        $this->assertSame('errorurlprivate', remote_url::validate($private));

        $flag = remote_url::ALLOW_PRIVATE_FLAG;
        $CFG->$flag = true;

        $this->assertTrue(remote_url::private_addresses_allowed());
        $this->assertNull(remote_url::validate($private));
    }

    /**
     * The override relaxes the address rules and nothing else. It is a way to
     * reach a test server, not a way to switch the validator off.
     */
    public function test_override_does_not_relax_anything_else(): void {
        global $CFG;

        $this->resetAfterTest();

        $flag = remote_url::ALLOW_PRIVATE_FLAG;
        $CFG->$flag = true;

        $this->assertSame('errorurlnothttps', remote_url::validate('http://192.168.56.10:8443'));
        $this->assertSame('errorurlbadscheme', remote_url::validate('javascript:alert(1)'));
        $this->assertSame('errorurlcredentials', remote_url::validate('https://admin:pw@192.168.56.10/'));
        $this->assertSame('errorurlempty', remote_url::validate('   '));
    }

    /**
     * A public address is accepted, so the checks have not simply refused
     * everything.
     */
    public function test_public_addresses_are_still_accepted(): void {
        $this->resetAfterTest();

        // A documentation address from RFC 5737, which is public but not routed.
        $this->assertNull(remote_url::validate('https://203.0.113.10/moodle'));

        // Wrapping a public address in the mapped form does not make it private.
        $this->assertNull(remote_url::validate('https://[::ffff:203.0.113.10]/moodle'));
    }

    /**
     * A host name that does not resolve is accepted when the address is saved.
     *
     * Refusing here would make saving a setting depend on DNS being available,
     * and would buy nothing: a name that resolves safely today can resolve to
     * 127.0.0.1 tomorrow. The check that matters runs again immediately before
     * each request - see test_request_time_check_catches_private_addresses().
     */
    public function test_unresolvable_host_is_accepted_when_saved(): void {
        $this->resetAfterTest();

        $this->assertNull(remote_url::validate('https://this-name-does-not-exist.invalid/'));
    }

    /**
     * The request-time check refuses a private address whatever was saved.
     *
     * This is the one that protects against a host whose answer changed after
     * it was saved, which no amount of checking at save time can catch.
     */
    public function test_request_time_check_catches_private_addresses(): void {
        global $CFG;

        $this->resetAfterTest();

        $endpoint = remote_url::webservice_endpoint('https://127.0.0.1:8443');

        $this->assertSame('errorurlprivate', remote_url::check_before_request($endpoint));

        // And honours the same development override.
        $flag = remote_url::ALLOW_PRIVATE_FLAG;
        $CFG->$flag = true;

        $this->assertNull(remote_url::check_before_request($endpoint));
    }

    /**
     * A request to a private address is refused by the client, not merely by the
     * form that saved it.
     */
    public function test_client_refuses_a_private_address(): void {
        $this->resetAfterTest();

        $result = remote_client::ping('https://169.254.169.254', 'abcdef0123456789abcdef0123456789');

        $this->assertFalse($result->success);
        $this->assertSame('errorurlprivate', $result->errorkey);
        $this->assertDebuggingCalled();
    }

    /**
     * An address given as an IP is connected to as it is, so there is nothing
     * to pin; a refused one is refused with nothing to pin either.
     */
    public function test_check_and_pin(): void {
        $this->resetAfterTest();

        $this->assertSame(
            ['error' => null, 'resolve' => null],
            remote_url::check_and_pin('https://203.0.114.10/webservice/rest/server.php')
        );
        $this->assertSame(
            ['error' => 'errorurlprivate', 'resolve' => null],
            remote_url::check_and_pin('https://10.0.0.1/webservice/rest/server.php')
        );
    }

    /**
     * A name that gives no address cannot be checked or pinned, and curl would look
     * it up again unpinned, so a request to it is refused rather than waved through
     * (a name that fails one lookup and answers 127.0.0.1 the next must not get by).
     */
    public function test_an_unresolvable_name_is_refused_at_request_time(): void {
        global $CFG;

        $this->resetAfterTest();

        $endpoint = remote_url::webservice_endpoint('https://this-name-does-not-exist.invalid');

        $this->assertSame(
            ['error' => 'errorurlunresolvable', 'resolve' => null],
            remote_url::check_and_pin($endpoint)
        );

        $result = remote_client::ping('https://this-name-does-not-exist.invalid', 'abcdef0123456789abcdef0123456789');
        $this->assertFalse($result->success);
        $this->assertSame('errorurlunresolvable', $result->errorkey);
        $this->assertDebuggingCalled();

        // The development override still switches every check off.
        $flag = remote_url::ALLOW_PRIVATE_FLAG;
        $CFG->$flag = true;
        $this->assertSame(['error' => null, 'resolve' => null], remote_url::check_and_pin($endpoint));
    }

    /**
     * A name that does resolve is pinned to the address that was checked.
     */
    public function test_a_resolvable_name_is_pinned(): void {
        $this->resetAfterTest();

        $this->assertSame(
            ['error' => null, 'resolve' => 'source.example.edu:8443:203.0.113.10'],
            remote_url::check_and_pin('https://source.example.edu:8443/webservice/rest/server.php')
        );
    }

    /**
     * Plain http reaches a local address only with both flags, at save time and
     * again before each request.
     */
    public function test_http_to_a_local_address_needs_both_flags(): void {
        global $CFG;

        $this->resetAfterTest();

        $url = 'http://192.168.56.10';
        $endpoint = $url . '/webservice/rest/server.php';
        $http = remote_url::ALLOW_HTTP_FLAG;
        $private = remote_url::ALLOW_PRIVATE_FLAG;
        unset($CFG->$http, $CFG->$private);

        // Neither flag.
        $this->assertSame('errorurlnothttps', remote_url::validate($url));
        $this->assertSame('errorurlnothttps', remote_url::check_before_request($endpoint));

        // The private address flag alone does not allow http.
        $CFG->$private = true;
        $this->assertSame('errorurlnothttps', remote_url::validate($url));
        $this->assertSame('errorurlnothttps', remote_url::check_before_request($endpoint));

        // The http flag alone is not enough to reach a private address.
        unset($CFG->$private);
        $CFG->$http = true;
        $this->assertSame('errorurlprivate', remote_url::validate($url));
        $this->assertSame('errorurlprivate', remote_url::check_before_request($endpoint));

        // Both.
        $CFG->$private = true;
        foreach (['10.1.2.3', '100.64.0.1', '127.0.0.1', '172.16.0.1', '192.168.56.10', '[::1]', '[fd00::1]'] as $host) {
            $this->assertNull(remote_url::validate("http://{$host}"), $host);
            $this->assertSame(
                ['error' => null, 'resolve' => null],
                remote_url::check_and_pin("http://{$host}/webservice/rest/server.php"),
                $host
            );
        }

        // Taking the flag away stops an address already saved, and https is unaffected.
        unset($CFG->$http);
        $this->assertSame('errorurlnothttps', remote_url::check_before_request($endpoint));
        $this->assertNull(remote_url::check_before_request('https://192.168.56.10/webservice/rest/server.php'));
    }

    /**
     * Whatever the flags say, http never reaches an address that is not on a
     * local network, and other schemes stay refused.
     */
    public function test_http_never_leaves_the_local_network(): void {
        global $CFG;

        $this->resetAfterTest();

        $http = remote_url::ALLOW_HTTP_FLAG;
        $private = remote_url::ALLOW_PRIVATE_FLAG;
        $CFG->$http = true;
        $CFG->$private = true;

        $hosts = [
            '203.0.113.10',
            'source.example.edu',
            // The cloud metadata endpoint, and IPv6 spellings of a public address.
            '169.254.169.254',
            '[2002:cb00:710a::1]',
            '[64:ff9b::cb00:710a]',
            '[::ffff:203.0.113.10]',
        ];

        foreach ($hosts as $host) {
            $this->assertSame('errorurlnothttps', remote_url::validate("http://{$host}"), $host);
            $this->assertSame('errorurlnothttps', remote_url::check_before_request("http://{$host}/server.php"), $host);
        }

        $this->assertSame('errorurlnothttps', remote_url::validate('http://nothing.invalid'));
        $this->assertSame('errorurlunresolvable', remote_url::check_before_request('http://nothing.invalid/server.php'));
        $this->assertSame('errorurlbadscheme', remote_url::validate('ftp://192.168.56.10'));
        $this->assertSame('errorurlnothttps', remote_url::check_before_request('ftp://192.168.56.10/'));
    }

    /**
     * A local name with more than one address is pinned to all of them, and one
     * public address among them refuses the lot.
     */
    public function test_http_pins_every_address_of_a_name(): void {
        global $CFG;

        $this->resetAfterTest();

        $http = remote_url::ALLOW_HTTP_FLAG;
        $private = remote_url::ALLOW_PRIVATE_FLAG;
        $CFG->$http = true;
        $CFG->$private = true;

        // A name DNS does not know, which the system resolver does.
        $local = new class extends remote_url {
            /** @var string[] what the system resolver answers */
            public static array $answer = ['192.168.1.5', 'fd00::5'];

            #[\Override]
            protected static function system_addresses(string $host): array {
                return self::$answer;
            }
        };
        $url = 'http://box.invalid:8000/webservice/rest/server.php';

        $this->assertNull($local::validate('http://box.invalid:8000'));
        $this->assertSame(
            ['error' => null, 'resolve' => 'box.invalid:8000:192.168.1.5,[fd00::5]'],
            $local::check_and_pin($url)
        );

        $local::$answer = ['192.168.1.5', '203.0.113.10'];
        $this->assertSame('errorurlnothttps', $local::validate('http://box.invalid:8000'));
        $this->assertSame('errorurlnothttps', $local::check_before_request($url));
    }
}
