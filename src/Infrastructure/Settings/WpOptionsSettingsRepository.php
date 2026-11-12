<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Settings;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;

final class WpOptionsSettingsRepository implements SettingsRepositoryInterface
{
    public const OPTION_KEY = 'lunarshield_state';

    /** @var array<string, mixed> */
    private array $defaults = [
        'hide_wp_version' => false,
        'disable_uploads_php_execution' => false,

        'rate_limiter_enabled' => false,
        // After 5 failed attempts in 5 minutes, block further attempts
        'rate_limiter_attempts' => 5,
        'rate_limiter_window_seconds' => 300,

        // Logging
        'logging_enabled' => false,
        'logging_level' => 'warning', // debug|info|notice|warning|error|critical|alert|emergency

        // Client IP detection (see ClientIpPolicy). Safe default: the connection address only.
        'client_ip_source' => 'remote_addr',
        'trust_cloudflare' => false,
        'trusted_proxies' => [],
    ];

    public function getAll(): array
    {
        $raw = get_option(self::OPTION_KEY, []);
        return is_array($raw) ? array_merge($this->defaults, $raw) : $this->defaults;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->getAll();
        return $all[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $all = $this->getAll();
        $all[$key] = $value;
        update_option(self::OPTION_KEY, $all, false);
    }

    public function replace(array $settings): void
    {
        $merged = array_merge($this->defaults, $settings);
        update_option(self::OPTION_KEY, $merged, false);
    }

    public function ensureDefaults(): void
    {
        if (false === get_option(self::OPTION_KEY, false)) {
            add_option(self::OPTION_KEY, $this->defaults, '', false);
            return;
        }

        // Ensure new defaults get added over time without wiping user choices.
        $current = $this->getAll();
        update_option(self::OPTION_KEY, $current, false);
    }
}