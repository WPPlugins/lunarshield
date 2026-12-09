<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Services\EventRetention;
use MoonBaseOneIT\LunarShield\Services\ClientIp\CloudflareRangeSource;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogSettings;

/**
 * The tabs of LunarShield → Settings: their order, names, introductions and the settings each one
 * owns. Each tab is its own Settings API page (`lunarshield_<tab>`), so it shows only its own
 * sections, and saving it changes only its own settings (SettingsController::sanitizeState).
 */
final class SettingsTabs
{
    public const DEFAULT = 'login';

    /** Hidden field sent with each tab's form, inside the settings option. Never stored. */
    public const FIELD = '_lunarshield_tab';

    /** @var array<string, list<string>> tab slug => the settings it owns, in display order */
    private const KEYS = [
        'login' => ['rate_limiter_enabled', 'rate_limiter_attempts', 'rate_limiter_window_seconds'],
        'visitor-ip' => ['client_ip_source', 'trust_cloudflare', CloudflareRangeSource::SETTING, 'trusted_proxies'],
        'hardening' => ['hide_wp_version', 'disable_uploads_php_execution'],
        'reports-privacy' => [EventRetention::SETTING, 'anonymize_ips'],
        'logging' => ['logging_enabled', 'logging_level', ...SyslogSettings::KEYS],
    ];

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_keys(self::KEYS);
    }

    /**
     * The tab to show for a requested slug: the tab itself when it exists, otherwise the default.
     */
    public static function current(mixed $requested): string
    {
        return self::known($requested) ?? self::DEFAULT;
    }

    /**
     * The slug when it names a tab, otherwise null.
     */
    public static function known(mixed $tab): ?string
    {
        return is_string($tab) && isset(self::KEYS[$tab]) ? $tab : null;
    }

    /** @return list<string> */
    public static function keys(string $tab): array
    {
        return self::KEYS[$tab] ?? [];
    }

    public static function page(string $tab): string
    {
        return 'lunarshield_' . str_replace('-', '_', $tab);
    }

    public static function label(string $tab): string
    {
        return match ($tab) {
            'login' => __('Login protection', 'lunarshield'),
            'visitor-ip' => __('Visitor IP', 'lunarshield'),
            'hardening' => __('Hardening', 'lunarshield'),
            'reports-privacy' => __('Reports & privacy', 'lunarshield'),
            'logging' => __('Logging', 'lunarshield'),
            default => '',
        };
    }

    public static function intro(string $tab): string
    {
        return match ($tab) {
            'login' => __('Stops password guessing by pausing logins from an address after too many failed tries. Most sites only need to turn it on: the suggested numbers suit almost everyone.', 'lunarshield'),
            'visitor-ip' => __('Tells LunarShield how visitors reach your site, so it sees each visitor\'s real address and blocks the right people. Most sites are reached directly. If you aren\'t sure, check "What we see" below.', 'lunarshield'),
            'hardening' => __('Small changes that make your site harder to attack. Each one is safe to turn on for most sites.', 'lunarshield'),
            'reports-privacy' => __('How long LunarShield keeps its record of security events, and whether it shortens visitors\' IP addresses for privacy.', 'lunarshield'),
            'logging' => __('Copies security events to your server\'s log, or to your own syslog server or SIEM. This is optional: most sites can leave it off.', 'lunarshield'),
            default => '',
        };
    }
}
