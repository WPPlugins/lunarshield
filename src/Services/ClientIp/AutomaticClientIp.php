<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\ClientIp;

defined('ABSPATH') || exit;

/**
 * The "Automatic" IP source: works out each visitor's address from the request itself, and says
 * what it found on a visit, so the owner doesn't have to describe their network
 * (docs/plans/visitor-ip.md).
 *
 * A visitor can fake headers but not the connection address, so a header is read only when the
 * connection comes from Cloudflare (its header) or from a private address, meaning the host's own
 * proxy or load balancer (X-Forwarded-For).
 */
final class AutomaticClientIp
{
    /** WordPress already gets the visitor's own address (no proxy, or something restored it). */
    public const FOUND_REAL = 'real';
    public const FOUND_CLOUDFLARE = 'cloudflare';
    /** A proxy or load balancer on the host's private network forwards the visitor. */
    public const FOUND_HOST_PROXY = 'host_proxy';
    /** A private address with nothing forwarded: normal on a local development site. */
    public const FOUND_LOCAL = 'local';
    /** Headers name an address Automatic doesn't read; only the owner can say which is theirs. */
    public const FOUND_UNCLEAR = 'unclear';

    /**
     * The host's own network: private, loopback, carrier-grade NAT and link-local addresses.
     * Trusting these is the accepted risk in the plan (decided 2026-12-13).
     */
    public const PRIVATE_RANGES = [
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '127.0.0.0/8',
        '100.64.0.0/10',
        '169.254.0.0/16',
        '::1/128',
        'fc00::/7',
        'fe80::/10',
    ];

    /** @var list<IpRange> */
    private readonly array $private;

    /**
     * @param list<IpRange> $cloudflare Cloudflare's published ranges
     */
    public function __construct(private readonly array $cloudflare)
    {
        $private = [];
        foreach (self::PRIVATE_RANGES as $range) {
            $parsed = IpRange::fromString($range);
            if ($parsed !== null) {
                $private[] = $parsed;
            }
        }
        $this->private = $private;
    }

    /**
     * The visitor's address for this request, or '' when the connection address isn't one.
     *
     * @param array<string, string> $headers forwarding headers keyed by ClientIpPolicy::SOURCE_*
     */
    public function resolve(string $remoteAddr, array $headers): string
    {
        $connection = IpRange::normalize($remoteAddr);
        if ($connection === null) {
            return '';
        }

        if (self::within($connection, $this->cloudflare)) {
            return (new ClientIpPolicy(ClientIpPolicy::SOURCE_CF_CONNECTING_IP, $this->cloudflare))
                ->resolve($connection, $headers);
        }

        if (self::within($connection, $this->private)) {
            // Cloudflare can sit in front of the host's load balancer, so skip its hops too.
            return (new ClientIpPolicy(ClientIpPolicy::SOURCE_X_FORWARDED_FOR, [...$this->private, ...$this->cloudflare]))
                ->resolve($connection, $headers);
        }

        return $connection;
    }

    /**
     * What this visit shows about how addresses reach WordPress (AutomaticClientIp::FOUND_*).
     *
     * @param array<string, string> $headers forwarding headers keyed by ClientIpPolicy::SOURCE_*
     */
    public function finding(string $remoteAddr, array $headers): string
    {
        $connection = IpRange::normalize($remoteAddr);
        if ($connection === null) {
            return self::FOUND_UNCLEAR;
        }

        if (self::within($connection, $this->cloudflare)) {
            return self::FOUND_CLOUDFLARE;
        }

        $isPrivate = self::within($connection, $this->private);
        if ($isPrivate && $this->resolve($connection, $headers) !== $connection) {
            return self::FOUND_HOST_PROXY;
        }

        foreach (self::forwardedAddresses($headers) as $forwarded) {
            if ($forwarded !== $connection) {
                return self::FOUND_UNCLEAR;
            }
        }

        return $isPrivate ? self::FOUND_LOCAL : self::FOUND_REAL;
    }

    /**
     * @param array<string, string> $headers
     * @return list<array{source: string, address: string}>
     */
    public function candidates(string $remoteAddr, array $headers): array
    {
        $connection = IpRange::normalize($remoteAddr);
        if ($connection === null) {
            return [];
        }

        $candidates = [['source' => ClientIpPolicy::SOURCE_REMOTE_ADDR, 'address' => $connection]];
        $seen = [$connection => true];
        foreach (self::forwardedAddresses($headers) as $source => $address) {
            if (!isset($seen[$address])) {
                $candidates[] = ['source' => $source, 'address' => $address];
                $seen[$address] = true;
            }
        }

        return $candidates;
    }

    /**
     * The address each forwarding header names: for X-Forwarded-For, the last entry, which the
     * nearest proxy added (entries to its left can come from the visitor).
     *
     * @param array<string, string> $headers
     * @return array<string, string> header (ClientIpPolicy::SOURCE_*) => address
     */
    private static function forwardedAddresses(array $headers): array
    {
        $addresses = [];
        // Cloudflare's header first: when two headers name the same address, it's the clearer source.
        foreach ([ClientIpPolicy::SOURCE_CF_CONNECTING_IP, ClientIpPolicy::SOURCE_X_FORWARDED_FOR, ClientIpPolicy::SOURCE_X_REAL_IP] as $source) {
            $value = $headers[$source] ?? '';
            if ($source === ClientIpPolicy::SOURCE_X_FORWARDED_FOR) {
                $entries = explode(',', $value);
                $value = (string) end($entries);
            }

            $address = IpRange::normalize(trim($value));
            if ($address !== null) {
                $addresses[$source] = $address;
            }
        }

        return $addresses;
    }

    /**
     * @param list<IpRange> $ranges
     */
    private static function within(string $ip, array $ranges): bool
    {
        foreach ($ranges as $range) {
            if ($range->contains($ip)) {
                return true;
            }
        }

        return false;
    }
}
