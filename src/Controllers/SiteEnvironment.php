<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

/**
 * Whether this is a live site, from WordPress's environment type (WP_ENVIRONMENT_TYPE; Local
 * sets "local"). On a local or development site, a private visitor address is normal.
 */
final class SiteEnvironment
{
    public static function isLive(): bool
    {
        return !in_array(wp_get_environment_type(), ['local', 'development'], true);
    }
}
