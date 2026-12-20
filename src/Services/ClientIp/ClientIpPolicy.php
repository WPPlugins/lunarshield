<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\ClientIp;

defined('ABSPATH') || exit;

/**
 * Decides which IP address is the real client.
 *
 * A forwarded header is only believed when the connection itself comes from a trusted proxy;
 * anyone else can send any header they like.
 */
final class ClientIpPolicy
{
    public const SOURCE_REMOTE_ADDR = 'remote_addr';
    public const SOURCE_CF_CONNECTING_IP = 'cf-connecting-ip';
    public const SOURCE_X_FORWARDED_FOR = 'x-forwarded-for';
    public const SOURCE_X_REAL_IP = 'x-real-ip';
    /** Works the address out per request (AutomaticClientIp); IpResolver handles it, not this policy. */
    public const SOURCE_AUTOMATIC = 'auto';

    public const SOURCES = [
        self::SOURCE_REMOTE_ADDR,
        self::SOURCE_CF_CONNECTING_IP,
        self::SOURCE_X_FORWARDED_FOR,
        self::SOURCE_X_REAL_IP,
        self::SOURCE_AUTOMATIC,
    ];

    /**
     * @param list<IpRange> $trustedProxies
     */
    public function __construct(private readonly string $source, private readonly array $trustedProxies)
    {
    }

    /**
     * @param array<string, string> $headers lower-case header name => raw value
     */
    public function resolve(string $remoteAddr, array $headers): string
    {
        $connection = self::normalize($remoteAddr);
        if ($connection === null) {
            return '';
        }

        if ($this->source === self::SOURCE_REMOTE_ADDR
            || $this->source === self::SOURCE_AUTOMATIC
            || !in_array($this->source, self::SOURCES, true)
            || !$this->isTrustedProxy($connection)) {
            return $connection;
        }

        $value = trim($headers[$this->source] ?? '');

        $client = $this->source === self::SOURCE_X_FORWARDED_FOR
            ? $this->clientFromForwardedFor($value)
            : self::normalize($value);

        return $client ?? $connection;
    }

    public function isTrustedProxy(string $ip): bool
    {
        foreach ($this->trustedProxies as $range) {
            if ($range->contains($ip)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Each proxy appends the address it received the request from, so walk from the right and
     * stop at the first hop we don't operate: everything left of it may be client-forged.
     */
    private function clientFromForwardedFor(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        // Entries left of the first untrusted hop are never parsed, so junk the visitor sent there
        // can't hide them behind the proxy's address.
        $ip = null;
        foreach (array_reverse(explode(',', $value)) as $entry) {
            $ip = self::normalize(trim($entry));
            if ($ip === null) {
                return null;
            }
            if (!$this->isTrustedProxy($ip)) {
                return $ip;
            }
        }

        // Every hop is a trusted proxy: the leftmost is the closest we know to the visitor.
        return $ip;
    }

    private static function normalize(string $ip): ?string
    {
        return IpRange::normalize($ip);
    }
}
