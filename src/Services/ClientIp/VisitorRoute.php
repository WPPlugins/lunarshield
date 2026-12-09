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

    public const DIRECT = 'direct';
    public const CLOUDFLARE = 'cloudflare';
    public const PROXY = 'proxy';

    public const ROUTES = [self::DIRECT, self::CLOUDFLARE, self::PROXY];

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
            // The weekly download only matters while Cloudflare's addresses are trusted.
            'cloudflare_ranges_auto_update' => $trustCloudflare && $sanitized['cloudflare_ranges_auto_update'],
        ]);
    }
}
