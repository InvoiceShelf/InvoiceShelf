<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeRemoteUrl implements ValidationRule
{
    /**
     * Addresses that are not a server on the public internet. The last IPv6
     * ones wrap an IPv4 address, which a gateway would unwrap again.
     */
    private const BLOCKED_RANGES = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
        'fc00::/7',
        'fe80::/10',
        'fec0::/10',
        'ff00::/8',
        '2001:db8::/32',
        '::/96',
        '64:ff9b::/96',
        '64:ff9b:1::/48',
        '2002::/16',
    ];

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isSafe($value)) {
            $fail('The :attribute must be a valid, publicly reachable http(s) URL.');
        }
    }

    /**
     * A URL is safe when it is http(s) and every IP its host resolves to is a
     * public address. This blocks SSRF to loopback, private, link-local
     * (including the cloud metadata endpoint 169.254.169.254) and reserved
     * ranges. Literal-IP hosts are checked directly.
     */
    public static function isSafe(string $url): bool
    {
        $parts = parse_url($url);

        if ($parts === false || empty($parts['host']) || empty($parts['scheme'])) {
            return false;
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return false;
        }

        $host = trim($parts['host'], '[]');

        $ips = self::resolve($host);

        // Unresolvable host — reject rather than risk the request.
        if (empty($ips)) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, string>
     */
    protected static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $ips = [];
        $records = @dns_get_record($host, DNS_A + DNS_AAAA);

        if ($records) {
            foreach ($records as $record) {
                if (! empty($record['ip'])) {
                    $ips[] = $record['ip'];
                } elseif (! empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if (empty($ips)) {
            $resolved = gethostbynamel($host);
            if ($resolved !== false) {
                $ips = $resolved;
            }
        }

        return $ips;
    }

    protected static function isPublicIp(string $ip): bool
    {
        $binary = @inet_pton($ip);

        if ($binary === false) {
            return false;
        }

        // An IPv4 address written as IPv6 is judged as the address it is.
        if (strlen($binary) === 16 && str_starts_with($binary, str_repeat("\x00", 10)."\xff\xff")) {
            $binary = substr($binary, 12);
        }

        foreach (self::BLOCKED_RANGES as $range) {
            [$subnet, $bits] = explode('/', $range);

            if (self::inRange($binary, inet_pton($subnet), (int) $bits)) {
                return false;
            }
        }

        return true;
    }

    private static function inRange(string $address, string $subnet, int $bits): bool
    {
        if (strlen($address) !== strlen($subnet)) {
            return false;
        }

        $bytes = intdiv($bits, 8);
        $mask = 0xFF << (8 - $bits % 8) & 0xFF;

        return strncmp($address, $subnet, $bytes) === 0
            && ($mask === 0 || (ord($address[$bytes]) & $mask) === (ord($subnet[$bytes]) & $mask));
    }
}
