<?php

namespace CobraAI\Features\Recaptcha\Includes;

defined('ABSPATH') || exit;

/**
 * Visitor IP address used by the reCAPTCHA feature.
 *
 * Only REMOTE_ADDR can be trusted: proxy headers are sent by the client and can be forged.
 * X-Forwarded-For is read only when REMOTE_ADDR is a proxy declared by the site:
 *
 *     add_filter('cobra_trusted_proxies', function () {
 *         return ['10.0.0.0/8', '203.0.113.7'];
 *     });
 */
class ClientIp
{
    public static function get(): string
    {
        $remote = self::valid($_SERVER['REMOTE_ADDR'] ?? '');
        $proxies = (array) apply_filters('cobra_trusted_proxies', []);

        if ($remote === '' || !self::in_list($remote, $proxies)) {
            return $remote;
        }

        // The right-most address that is not one of our proxies is the visitor
        $chain = array_reverse(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')));
        foreach ($chain as $candidate) {
            $ip = self::valid($candidate);
            if ($ip === '') {
                break;
            }
            if (!self::in_list($ip, $proxies)) {
                return $ip;
            }
        }

        return $remote;
    }

    /**
     * Is the visitor in an allowlist? Accepts an array or one address per line.
     */
    public static function is_allowlisted($list): bool
    {
        if (is_string($list)) {
            $list = preg_split('/[\r\n,]+/', $list);
        }

        $ip = self::get();
        return $ip !== '' && self::in_list($ip, (array) $list);
    }

    private static function valid($ip): string
    {
        $ip = trim((string) $ip);
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
    }

    /**
     * Exact address or CIDR range, IPv4 and IPv6
     */
    private static function in_list(string $ip, array $list): bool
    {
        $address = inet_pton($ip);

        foreach ($list as $entry) {
            $parts = explode('/', trim((string) $entry), 2);
            if (self::valid($parts[0]) === '') {
                continue;
            }
            $network = inet_pton($parts[0]);
            if (strlen($network) !== strlen($address)) {
                continue;
            }
            $max = strlen($network) * 8;
            $bits = isset($parts[1]) ? (int) $parts[1] : $max;
            if (isset($parts[1]) && (!ctype_digit($parts[1]) || $bits < 1 || $bits > $max)) {
                continue;
            }
            $bytes = intdiv($bits, 8);
            if (substr($address, 0, $bytes) !== substr($network, 0, $bytes)) {
                continue;
            }
            $rest = $bits % 8;
            if ($rest === 0) {
                return true;
            }
            $mask = (0xff << (8 - $rest)) & 0xff;
            if ((ord($address[$bytes]) & $mask) === (ord($network[$bytes]) & $mask)) {
                return true;
            }
        }

        return false;
    }
}
