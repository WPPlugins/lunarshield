<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\ClientIp;

defined('ABSPATH') || exit;

/**
 * Shortens an IP address so it names a network, not a person: IPv4 to /24 (203.0.113.77 →
 * 203.0.113.0), IPv6 to /48. An IPv4-mapped IPv6 address (::ffff:a.b.c.d) is cut like IPv4, or the
 * /48 would keep the whole IPv4 address.
 */
final class IpAnonymizer
{
    private const IPV4_PREFIX = 24;
    private const IPV6_PREFIX = 48;

    public static function anonymize(string $ip): string
    {
        $normalized = IpRange::normalize($ip);
        if ($normalized === null) {
            return '';
        }

        $packed = (string) inet_pton($normalized);
        // IpRange::normalize already turned an IPv4-mapped address into IPv4.
        $prefix = strlen($packed) === 4 ? self::IPV4_PREFIX : self::IPV6_PREFIX;

        $range = IpRange::fromString($normalized . '/' . $prefix);

        return $range === null ? '' : (string) inet_ntop($range->firstPacked());
    }
}
