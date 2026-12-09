<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\ClientIp;

defined('ABSPATH') || exit;

/**
 * Validates the "Client IP detection" settings submitted from the settings page.
 */
final class ClientIpSettings
{
    public const MAX_TRUSTED_PROXIES = 100;

    /**
     * @param array<string, mixed> $input   raw form values
     * @param array<string, mixed> $current stored settings
     * @return array{client_ip_source: string, trust_cloudflare: bool, cloudflare_ranges_auto_update: bool, trusted_proxies: list<string>}
     */
    public static function sanitize(array $input, array $current): array
    {
        $source = array_key_exists('client_ip_source', $input)
            ? (string) (is_scalar($input['client_ip_source']) ? $input['client_ip_source'] : '')
            : (string) ($current['client_ip_source'] ?? '');

        $proxies = array_key_exists('trusted_proxies', $input)
            ? self::parseRanges($input['trusted_proxies'])
            : (is_array($current['trusted_proxies'] ?? null) ? array_values($current['trusted_proxies']) : []);

        $sanitized = [
            'client_ip_source' => in_array($source, ClientIpPolicy::SOURCES, true) ? $source : ClientIpPolicy::SOURCE_REMOTE_ADDR,
            'trust_cloudflare' => !empty($input['trust_cloudflare']),
            'cloudflare_ranges_auto_update' => !empty($input['cloudflare_ranges_auto_update']),
            'trusted_proxies' => $proxies,
        ];

        // The settings form sends the "How do visitors reach your site?" answer; code that saves
        // the whole settings array doesn't, and keeps setting the fields directly.
        if (!array_key_exists(VisitorRoute::FIELD, $input)) {
            return $sanitized;
        }

        $route = is_string($input[VisitorRoute::FIELD]) ? $input[VisitorRoute::FIELD] : '';

        return VisitorRoute::apply($route, $sanitized);
    }

    /**
     * One range per line for the settings textarea.
     */
    public static function toText(mixed $ranges): string
    {
        return is_array($ranges) ? implode("\n", array_filter($ranges, 'is_string')) : '';
    }

    /**
     * Accepts the textarea text (commas or new lines separate entries) or an already-stored list
     * (programmatic saves of the whole settings array pass through this sanitizer too).
     *
     * @return list<string> canonical, unique, valid ranges
     */
    private static function parseRanges(mixed $input): array
    {
        if (is_string($input)) {
            $entries = preg_split('/[\s,]+/', $input, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        } elseif (is_array($input)) {
            $entries = array_filter($input, 'is_string');
        } else {
            return [];
        }

        $ranges = [];
        foreach ($entries as $entry) {
            $range = IpRange::fromString(trim($entry));
            if ($range !== null) {
                $ranges[(string) $range] = true;
            }
        }

        return array_slice(array_keys($ranges), 0, self::MAX_TRUSTED_PROXIES);
    }
}
