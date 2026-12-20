<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\ClientIp;

defined('ABSPATH') || exit;

/**
 * An IPv4 or IPv6 network in CIDR notation (a bare address is a single-host range).
 */
final class IpRange
{
    /** The first 12 bytes of an IPv4-mapped IPv6 address (::ffff:0:0/96). */
    private const IPV4_MAPPED_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    private function __construct(
        private readonly string $network,
        private readonly int $prefix
    ) {
    }

    public static function fromString(string $range): ?self
    {
        $parts = explode('/', $range);
        if (count($parts) > 2) {
            return null;
        }

        $packed = self::pack($parts[0]);
        if ($packed === null) {
            return null;
        }

        $maxPrefix = strlen($packed) * 8;
        $prefix = $maxPrefix;

        if (count($parts) === 2) {
            if (!ctype_digit($parts[1])) {
                return null;
            }
            $prefix = (int) $parts[1];
            if ($prefix > $maxPrefix) {
                return null;
            }
        }

        // ::ffff:a.b.c.d/96+ is an IPv4 range written the IPv6 way: keep it IPv4, the form that
        // normalize() gives the addresses it has to match.
        if (self::isIpv4Mapped($packed) && $prefix >= 96) {
            return new self(self::mask(self::unmap($packed), $prefix - 96), $prefix - 96);
        }

        return new self(self::mask($packed, $prefix), $prefix);
    }

    public function contains(string $ip): bool
    {
        $packed = self::pack($ip);
        $packed = $packed === null ? null : self::unmap($packed);

        return $packed !== null
            && strlen($packed) === strlen($this->network)
            && self::mask($packed, $this->prefix) === $this->network;
    }

    /** The range's first address as packed bytes (4 for IPv4, 16 for IPv6). */
    public function firstPacked(): string
    {
        return $this->network;
    }

    /** The range's last address as packed bytes. */
    public function lastPacked(): string
    {
        return $this->network | ~self::mask(str_repeat("\xFF", strlen($this->network)), $this->prefix);
    }

    public function prefix(): int
    {
        return $this->prefix;
    }

    public function isIpv4(): bool
    {
        return strlen($this->network) === 4;
    }

    public function __toString(): string
    {
        return inet_ntop($this->network) . '/' . $this->prefix;
    }

    /**
     * Canonical text form of an IP address (e.g. `2001:0DB8::0001` → `2001:db8::1`), or null if
     * it is not a valid address. One client must always map to one string, so an IPv4-mapped
     * IPv6 address (`::ffff:198.51.100.9`, from dual-stack servers) becomes its IPv4 form.
     */
    public static function normalize(string $ip): ?string
    {
        $packed = self::pack($ip);

        return $packed === null ? null : (string) inet_ntop(self::unmap($packed));
    }

    private static function isIpv4Mapped(string $packed): bool
    {
        return strlen($packed) === 16 && str_starts_with($packed, self::IPV4_MAPPED_PREFIX);
    }

    /** An IPv4-mapped address as its 4 IPv4 bytes; anything else unchanged. */
    private static function unmap(string $packed): string
    {
        return self::isIpv4Mapped($packed) ? substr($packed, 12) : $packed;
    }

    private static function pack(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = inet_pton($ip);

        return $packed === false ? null : $packed;
    }

    private static function mask(string $packed, int $prefix): string
    {
        $fullBytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;

        $masked = substr($packed, 0, $fullBytes);
        if ($remainingBits > 0) {
            $masked .= chr(ord($packed[$fullBytes]) & (0xFF << (8 - $remainingBits)) & 0xFF);
        }

        return str_pad($masked, strlen($packed), "\0");
    }
}
