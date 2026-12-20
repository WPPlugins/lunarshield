<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\ClientIp;

defined('ABSPATH') || exit;

/**
 * The answer to "How do visitors reach your site?" on the Visitor IP tab. It isn't stored: it is
 * read from, and written to, the client IP settings (client_ip_source, trust_cloudflare,
 * cloudflare_ranges_auto_update), so existing sites need no migration.
 */
final class VisitorRoute
{
    public const FIELD = 'visitor_route';

    public const AUTOMATIC = 'automatic';
    public const DIRECT = 'direct';
    public const CLOUDFLARE = 'cloudflare';
    public const PROXY = 'proxy';

    public const ROUTES = [self::AUTOMATIC, self::DIRECT, self::CLOUDFLARE, self::PROXY];

    /**
     * Headers an admin can pick for "another proxy" (the first is the default).
     */
    public const PROXY_HEADERS = [
        ClientIpPolicy::SOURCE_X_FORWARDED_FOR,
        ClientIpPolicy::SOURCE_X_REAL_IP,
        ClientIpPolicy::SOURCE_CF_CONNECTING_IP,
    ];

    /**
     * @param array<string, mixed> $settings stored settings
     */
    public static function fromSettings(array $settings): string
    {
        $source = (string) ($settings['client_ip_source'] ?? ClientIpPolicy::SOURCE_REMOTE_ADDR);

        if ($source === ClientIpPolicy::SOURCE_AUTOMATIC) {
            return self::AUTOMATIC;
        }

        if ($source === ClientIpPolicy::SOURCE_REMOTE_ADDR || !in_array($source, ClientIpPolicy::SOURCES, true)) {
            return self::DIRECT;
        }

        if ($source === ClientIpPolicy::SOURCE_CF_CONNECTING_IP && !empty($settings['trust_cloudflare'])) {
            return self::CLOUDFLARE;
        }

        return self::PROXY;
    }

    /**
     * "Another proxy" with no proxy addresses listed and Cloudflare not trusted: the header is
     * never read, so LunarShield sees every visitor as the proxy. Shown on the Visitor IP tab and
     * in "At a glance".
     *
     * @param array<string, mixed> $settings stored settings
     */
    public static function proxyWithoutAddresses(array $settings): bool
    {
        $proxies = $settings['trusted_proxies'] ?? [];

        return self::fromSettings($settings) === self::PROXY
            && empty($settings['trust_cloudflare'])
            && (!is_array($proxies) || $proxies === []);
    }

    /**
     * Applies the chosen route to already-sanitized client IP settings. An unknown route is
     * treated as Directly, the safe default.
     *
     * @param array{client_ip_source: string, trust_cloudflare: bool, cloudflare_ranges_auto_update: bool, trusted_proxies: list<string>} $sanitized
     * @return array{client_ip_source: string, trust_cloudflare: bool, cloudflare_ranges_auto_update: bool, trusted_proxies: list<string>}
     */
    public static function apply(string $route, array $sanitized): array
    {
        [$source, $trustCloudflare] = match ($route) {
            self::AUTOMATIC => [ClientIpPolicy::SOURCE_AUTOMATIC, false],
            self::CLOUDFLARE => [ClientIpPolicy::SOURCE_CF_CONNECTING_IP, true],
            self::PROXY => [
                in_array($sanitized['client_ip_source'], self::PROXY_HEADERS, true)
                    ? $sanitized['client_ip_source']
                    : self::PROXY_HEADERS[0],
                $sanitized['trust_cloudflare'],
            ],
            default => [ClientIpPolicy::SOURCE_REMOTE_ADDR, false],
        };

        return array_merge($sanitized, [
            'client_ip_source' => $source,
            'trust_cloudflare' => $trustCloudflare,
            // The weekly download only matters while Cloudflare's list is used.
            'cloudflare_ranges_auto_update' => self::usesCloudflareList(['client_ip_source' => $source, 'trust_cloudflare' => $trustCloudflare])
                && $sanitized['cloudflare_ranges_auto_update'],
        ]);
    }

    /**
     * Whether Cloudflare's address list is in use: trusted by hand, or read by Automatic.
     *
     * @param array<string, mixed> $settings
     */
    public static function usesCloudflareList(array $settings): bool
    {
        return !empty($settings['trust_cloudflare'])
            || ($settings['client_ip_source'] ?? null) === ClientIpPolicy::SOURCE_AUTOMATIC;
    }

    /**
     * The update to 1.4.0 moves "Directly" to Automatic: the same address unless the site really
     * is behind Cloudflare or a load balancer, which it then fixes. Other answers already work and
     * are left alone (null).
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>|null
     */
    public static function upgradedToAutomatic(array $settings): ?array
    {
        if (($settings['client_ip_source'] ?? null) !== ClientIpPolicy::SOURCE_REMOTE_ADDR) {
            return null;
        }

        $upgraded = array_merge($settings, ['client_ip_source' => ClientIpPolicy::SOURCE_AUTOMATIC]);
        if (empty($settings['trust_cloudflare'])) {
            // A download box ticked before 1.3 (saved on its own, inert without "trust Cloudflare")
            // mustn't start a download the owner never chose for Automatic.
            $upgraded[CloudflareRangeSource::SETTING] = false;
        }

        return $upgraded;
    }

    /**
     * The Manual settings for an address the owner picked in the unclear case (V4): the connection
     * address means "Directly"; a header means "another proxy" with that header, trusted only on
     * connections from the address this visit came from. Null for anything else.
     *
     * @param string               $source     ClientIpPolicy::SOURCE_REMOTE_ADDR or one of PROXY_HEADERS
     * @param string               $connection the address this visit connected from
     * @param array<string, mixed> $settings   stored settings
     * @return array<string, mixed>|null
     */
    public static function forCandidate(string $source, string $connection, array $settings): ?array
    {
        $proxy = IpRange::fromString($connection);
        $isHeader = in_array($source, self::PROXY_HEADERS, true);
        if ($proxy === null || (!$isHeader && $source !== ClientIpPolicy::SOURCE_REMOTE_ADDR)) {
            return null;
        }

        $proxies = is_array($settings['trusted_proxies'] ?? null) ? array_values($settings['trusted_proxies']) : [];
        if ($isHeader && !in_array((string) $proxy, $proxies, true)) {
            $proxies[] = (string) $proxy;
        }

        return array_merge($settings, [
            'client_ip_source' => $source,
            'trust_cloudflare' => false,
            CloudflareRangeSource::SETTING => false,
            'trusted_proxies' => $proxies,
        ]);
    }
}
