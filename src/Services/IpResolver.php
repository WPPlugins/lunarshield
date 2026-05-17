<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services;

defined('ABSPATH') || exit;

final class IpResolver
{
    public function resolve(): string
    {
        // REMOTE_ADDR only (avoid trusting spoofable headers by default)
        if (!isset($_SERVER['REMOTE_ADDR'])) {
            return '';
        }

        $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
        $ip = trim($ip);

        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '';
    }
}
