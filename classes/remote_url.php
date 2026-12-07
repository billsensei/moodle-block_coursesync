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
 * Validation and normalisation of the remote site URL.
 *
 * As well as checking the shape of the address, this refuses to point the site
 * at itself or at anything else on the network it sits in. A destination site
 * makes server-side requests to whatever address is stored here, so an address
 * an attacker chooses is an attacker asking this server to make requests on
 * their behalf.
 *
 * Two layers do this work. The check here happens when an administrator saves
 * the address, and produces a message they can act on. Moodle's own
 * curl_security_helper runs again on every outgoing request through
 * \core\http_client, which is what actually protects against a hostname whose
 * answer changes between being saved and being used.
 *
 * A development override exists because test sites legitimately sit on private
 * networks - see ALLOW_PRIVATE_FLAG below.
 *
 * @package    block_coursesync
 * @copyright  2026 Bill White
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remote_url {
    /**
     * The config.php flag that permits private addresses.
     *
     * Set `$CFG->block_coursesync_allowprivateurls = true;` in config.php to let
     * this site connect to an address on a private or loopback range.
     *
     * It is deliberately a config.php flag rather than an administration
     * setting. Turning off a protection against the server being used to reach
     * its own network is a decision that should need access to the server, not
     * a checkbox that comes with any compromised administrator account.
     *
     * @var string
     */
    public const ALLOW_PRIVATE_FLAG = 'block_coursesync_allowprivateurls';

    /**
     * The config.php flag that permits plain http on a local network, for testing.
     *
     * Set `$CFG->block_coursesync_allowhttp = true;` together with the private
     * address flag. The token and any student data then cross the network
     * unencrypted. Only an address in LOCAL_RANGES may be called this way,
     * whatever the flags say. The request-time check asks again, so removing
     * the line stops addresses already saved.
     *
     * @var string
     */
    public const ALLOW_HTTP_FLAG = 'block_coursesync_allowhttp';

    /**
     * The only addresses plain http may reach: local networks and this machine.
     *
     * Deliberately not BLOCKED_RANGES, which also holds link-local addresses
     * (the cloud metadata endpoint) and IPv6 forms that carry a public IPv4
     * address. 100.64.0.0/10 is what Tailscale and similar private networks use.
     *
     * @var string[]
     */
    public const LOCAL_RANGES = [
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '::1',
        'fc00::/7',
    ];

    /**
     * Address ranges a remote site may not live on, unless the override is set.
     *
     * Loopback and private ranges would let the address point back at this
     * server or at its neighbours. The link-local range covers the cloud
     * metadata endpoint at 169.254.169.254, which is the usual prize in an
     * attack of this shape.
     *
     * @var string[]
     */
    public const BLOCKED_RANGES = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        // Multicast, reserved and broadcast: never something to connect to.
        // (The documentation ranges are left alone: unrouted, so harmless,
        // and the tests use them as a stand-in public address.)
        '224.0.0.0/4',
        '240.0.0.0/4',
        '::1',
        // IPv4-compatible (::a.b.c.d), NAT64 (64:ff9b::a.b.c.d) and 6to4
        // (2002:aabb:ccdd::) addresses all carry an IPv4 address inside -
        // a way to spell 127.0.0.1 or 169.254.169.254 that the IPv4 ranges
        // above never see.
        '::/96',
        '64:ff9b::/96',
        '64:ff9b:1::/48',
        '2002::/16',
        // SIIT (::ffff:0:a.b.c.d) is the translated twin of the IPv4-mapped form.
        '::ffff:0:0:0/96',
        '100::/64',
        'fc00::/7',
        'fe80::/10',
        'ff00::/8',
    ];

    /**
     * Addresses that are always refused, matched exactly.
     *
     * The all-zeros addresses need naming explicitly because
     * address_in_subnet('0.0.0.0', '0.0.0.0/8') is false in Moodle, even though
     * 0.1.2.3 in the same range is true.
     *
     * @var string[]
     */
    public const BLOCKED_ADDRESSES = [
        '0.0.0.0',
        '::',
        '::1',
    ];

    /**
     * Host names that are never a remote site, whatever they resolve to.
     *
     * @var string[]
     */
    public const BLOCKED_HOSTS = [
        'localhost',
        'localhost.localdomain',
        'ip6-localhost',
        'ip6-loopback',
    ];

    /**
     * Check a URL entered by an administrator.
     *
     * @param string $url the raw value from the form
     * @return string|null a language string identifier describing the problem, or null if the URL is acceptable
     */
    public static function validate(string $url): ?string {
        $url = trim($url);

        if ($url === '') {
            return 'errorurlempty';
        }

        $parts = parse_url($url);

        if (!is_array($parts) || empty($parts['scheme'])) {
            return 'errorurlmalformed';
        }

        // The scheme is checked before the host, because javascript: and data:
        // addresses have no host at all and would otherwise be reported as
        // merely malformed rather than as the thing they are.
        $scheme = strtolower($parts['scheme']);

        if (!in_array($scheme, ['http', 'https'], true)) {
            return 'errorurlbadscheme';
        }

        if (empty($parts['host'])) {
            return 'errorurlmalformed';
        }

        if ($scheme === 'http') {
            $host = strtolower(trim($parts['host'], '[]'));

            if (!self::http_enabled() || !self::all_local(static::local_candidates($host))) {
                return 'errorurlnothttps';
            }
        }

        // Credentials in the URL would end up in logs and error messages.
        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'errorurlcredentials';
        }

        if (!self::has_valid_port($parts)) {
            return 'errorurlmalformed';
        }

        return self::check_address($parts['host']);
    }

    /**
     * Is this host somewhere a remote site is allowed to be?
     *
     * @param string $host the host part of the URL
     * @return string|null a language string identifier describing the problem, or null if the host is acceptable
     */
    protected static function check_address(string $host): ?string {
        if (self::private_addresses_allowed()) {
            return null;
        }

        $host = strtolower(trim($host, '[]'));

        if (in_array($host, self::BLOCKED_HOSTS, true)) {
            return 'errorurlprivate';
        }

        foreach (self::resolve($host) as $address) {
            if (self::is_blocked_address($address)) {
                return 'errorurlprivate';
            }
        }

        // A name that does not resolve right now is accepted rather than
        // refused. Saving a setting should not fail because DNS happened to be
        // unavailable, and refusing here would buy nothing: a name that resolves
        // safely today can resolve to 127.0.0.1 tomorrow. That is why the same
        // check runs again in remote_client immediately before each request,
        // which is the point at which the answer actually matters.
        return null;
    }

    /**
     * Would this site refuse to make a request to this URL right now?
     *
     * Called immediately before an outgoing request rather than when the
     * address was saved, so a host whose answer has changed since - or which did
     * not resolve at all then - is still caught.
     *
     * @param string $url
     * @return string|null a language string identifier, or null if the request may proceed
     */
    public static function check_before_request(string $url): ?string {
        return self::check_and_pin($url)['error'];
    }

    /**
     * Check a URL immediately before a request, and say which address to use.
     *
     * The name is resolved once, here, and every address it gives is checked.
     * The caller then tells curl to connect to one of those same addresses
     * (CURLOPT_RESOLVE) instead of looking the name up again. Otherwise a
     * name could answer with a public address to this check and a private
     * one a moment later to curl - DNS rebinding.
     *
     * @param string $url
     * @return array{error: string|null, resolve: string|null} a language
     *         string identifier if refused (including a name that gives no
     *         address to check); and a CURLOPT_RESOLVE entry
     *         ("host:port:address"), or null when there is nothing to pin (an
     *         address given as an IP, or https with private addresses allowed)
     */
    public static function check_and_pin(string $url): array {
        $parts = parse_url($url);

        if (!self::has_required_parts($parts)) {
            return ['error' => 'errorurlmalformed', 'resolve' => null];
        }

        // The scheme is asked about on every request, not only when the address
        // was saved.
        $scheme = strtolower($parts['scheme']);
        $plain = $scheme === 'http';

        if ($scheme !== 'https' && !($plain && self::http_enabled())) {
            return ['error' => 'errorurlnothttps', 'resolve' => null];
        }

        if (!$plain && self::private_addresses_allowed()) {
            return ['error' => null, 'resolve' => null];
        }

        $host = strtolower(trim($parts['host'], '[]'));

        if (!$plain && in_array($host, self::BLOCKED_HOSTS, true)) {
            return ['error' => 'errorurlprivate', 'resolve' => null];
        }

        // Looked up once: what is checked here is what gets pinned below.
        $addresses = $plain ? static::local_candidates($host) : self::resolve($host);

        if ($plain) {
            if ($addresses !== [] && !self::all_local($addresses)) {
                return ['error' => 'errorurlnothttps', 'resolve' => null];
            }

            if (!self::private_addresses_allowed()) {
                return ['error' => 'errorurlprivate', 'resolve' => null];
            }
        } else {
            foreach ($addresses as $address) {
                if (self::is_blocked_address($address)) {
                    return ['error' => 'errorurlprivate', 'resolve' => null];
                }
            }
        }

        if (\core\ip_utils::is_ip_address($host)) {
            // Nothing to pin: an IP is already what will be connected to.
            return ['error' => null, 'resolve' => null];
        }

        // A name that gives no address now cannot be checked, and curl would
        // look it up again by itself a moment later, unpinned and unchecked:
        // a name that fails the first lookup and answers 127.0.0.1 the second
        // would get through. So it is refused, not waved on. (Saving the
        // address does not need DNS and stays lenient: see check_address().)
        if ($addresses === []) {
            return ['error' => 'errorurlunresolvable', 'resolve' => null];
        }

        $port = (int) ($parts['port'] ?? ($plain ? 80 : 443));
        // Over http every address is pinned, all of them checked above: a local
        // server often listens on only one of a name's addresses.
        $pinned = array_map(
            fn(string $address): string => str_contains($address, ':') ? '[' . $address . ']' : $address,
            $plain ? $addresses : [$addresses[0]]
        );

        return ['error' => null, 'resolve' => $host . ':' . $port . ':' . implode(',', $pinned)];
    }

    /**
     * Every address a host resolves to.
     *
     * All of them are checked, not just the first: a name that answers with one
     * public address and one private one is still a way to reach the private one.
     *
     * @param string $host
     * @return string[]
     */
    protected static function resolve(string $host): array {
        if (\core\ip_utils::is_ip_address($host)) {
            return [$host];
        }

        // Under PHPUnit the fake sites the tests talk to (example.edu) have
        // no DNS. They stand in as an RFC 5737 documentation address, the
        // same stand-in the tests use for a public address elsewhere.
        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST && preg_match('/(^|\.)example\.edu$/', $host)) {
            return ['203.0.113.10'];
        }

        $addresses = [];

        foreach (['A', 'AAAA'] as $type) {
            $records = @dns_get_record($host, $type === 'A' ? DNS_A : DNS_AAAA);

            if (!is_array($records)) {
                continue;
            }

            foreach ($records as $record) {
                $address = $record['ip'] ?? ($record['ipv6'] ?? null);

                if ($address !== null) {
                    $addresses[] = $address;
                }
            }
        }

        if ($addresses === []) {
            // Fall back to the resolver Moodle itself uses.
            $address = \core\ip_utils::get_ip_address($host);

            if ($address !== null) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /**
     * Every address a plain http request to this host might be sent to.
     *
     * A local name may be known only to this machine (its hosts file, mDNS),
     * which a DNS query does not see, so the system's own answer is added.
     *
     * @param string $host
     * @return string[]
     */
    protected static function local_candidates(string $host): array {
        $addresses = self::resolve($host);

        if (!\core\ip_utils::is_ip_address($host)) {
            $addresses = array_merge($addresses, static::system_addresses($host));
        }

        return array_values(array_unique($addresses));
    }

    /**
     * The addresses the operating system gives for a name, as curl would get them.
     *
     * @param string $host
     * @return string[] empty where PHP's sockets extension is not installed
     */
    protected static function system_addresses(string $host): array {
        if (!function_exists('socket_addrinfo_lookup')) {
            return [];
        }

        $addresses = [];

        foreach (@socket_addrinfo_lookup($host) ?: [] as $info) {
            $socket = socket_addrinfo_explain($info)['ai_addr'];
            $address = $socket['sin_addr'] ?? ($socket['sin6_addr'] ?? null);

            if ($address !== null) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /**
     * Does this address sit in a range a remote site may not live on?
     *
     * @param string $address an IPv4 or IPv6 address
     * @return bool
     */
    protected static function is_blocked_address(string $address): bool {
        $address = self::unmap($address);

        if (in_array($address, self::BLOCKED_ADDRESSES, true)) {
            return true;
        }

        foreach (self::BLOCKED_RANGES as $range) {
            if (address_in_subnet($address, $range)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Write an address in the one form the lists above are matched against.
     *
     * An IPv4-mapped address (::ffff:a.b.c.d) is judged as the IPv4 address
     * inside it. address_in_subnet() does this for ranges but misses the
     * all-zeros address, which BLOCKED_ADDRESSES has to name.
     *
     * @param string $address an IPv4 or IPv6 address
     * @return string
     */
    protected static function unmap(string $address): string {
        $address = strtolower(trim($address, '[]'));
        $packed = @inet_pton($address);

        if ($packed !== false && strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return inet_ntop(substr($packed, 12));
        }

        return $address;
    }

    /**
     * Is every one of these addresses on a local network? None at all is not.
     *
     * @param string[] $addresses
     * @return bool
     */
    protected static function all_local(array $addresses): bool {
        foreach ($addresses as $address) {
            $address = self::unmap($address);
            $local = false;

            foreach (self::LOCAL_RANGES as $range) {
                $local = $local || address_in_subnet($address, $range);
            }

            if (!$local) {
                return false;
            }
        }

        return $addresses !== [];
    }

    /**
     * Has this site been told that plain http is acceptable on a local network?
     *
     * @return bool
     */
    public static function http_enabled(): bool {
        global $CFG;

        $flag = self::ALLOW_HTTP_FLAG;

        return !empty($CFG->$flag);
    }

    /**
     * Would calls to this address travel unencrypted?
     *
     * @param string $url a stored site address
     * @return bool
     */
    public static function is_unencrypted(string $url): bool {
        return str_starts_with(strtolower($url), 'http://');
    }

    /**
     * Has this site been told that private addresses are acceptable?
     *
     * @return bool
     */
    public static function private_addresses_allowed(): bool {
        global $CFG;

        $flag = self::ALLOW_PRIVATE_FLAG;

        return !empty($CFG->$flag);
    }

    /**
     * Does parse_url() give us the pieces a site address must have?
     *
     * @param array|false|null $parts the result of parse_url()
     * @return bool
     */
    protected static function has_required_parts($parts): bool {
        return is_array($parts) && !empty($parts['scheme']) && !empty($parts['host']);
    }

    /**
     * Is the port, if one was given, inside the valid range?
     *
     * @param array $parts the result of parse_url()
     * @return bool
     */
    protected static function has_valid_port(array $parts): bool {
        if (!isset($parts['port'])) {
            return true;
        }

        return $parts['port'] >= 1 && $parts['port'] <= 65535;
    }

    /**
     * Reduce a URL to the base the web service endpoint hangs off.
     *
     * Trailing slashes and anything the administrator pasted after the host and
     * path - a query string, a fragment, or the path of the page they happened
     * to be on - are discarded.
     *
     * @param string $url a URL that has already passed validate()
     * @return string
     */
    public static function normalise(string $url): string {
        $parts = parse_url(trim($url));

        // The scheme is kept rather than assumed: silently rewriting it would
        // send a request somewhere it was not asked to go. Which schemes may be
        // used is decided by validate() and check_and_pin().
        $scheme = strtolower($parts['scheme'] ?? 'https');
        $normalised = $scheme . '://' . strtolower($parts['host']);

        if (!empty($parts['port'])) {
            $normalised .= ':' . (int) $parts['port'];
        }

        if (!empty($parts['path'])) {
            $normalised .= rtrim($parts['path'], '/');
        }

        return $normalised;
    }

    /**
     * The REST endpoint on the remote site.
     *
     * @param string $baseurl a normalised base URL
     * @return string
     */
    public static function webservice_endpoint(string $baseurl): string {
        return $baseurl . '/webservice/rest/server.php';
    }
}
