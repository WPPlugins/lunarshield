<?php /** @noinspection PhpDefineCanBeReplacedWithConstInspection */

declare(strict_types=1);

/**
 * Plugin Name: LunarShield
 * Description: Security hardening utilities for WordPress (MoonBase One IT).
 * Version: 1.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.3
 * Text Domain: lunarshield
 * Domain Path: /languages
 * Author: MoonBase One IT
 * Author URI: https://moonbaseoneit.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined('ABSPATH') || exit;
define('LUNARSHIELD_VERSION', '1.1.0');
define('LUNARSHIELD_PLUGIN_FILE', __FILE__);
define('LUNARSHIELD_PLUGIN_DIR', __DIR__);

require_once __DIR__ . '/vendor/autoload.php';

use MoonBaseOneIT\LunarShield\Application\Kernel;

final class LunarShieldPlugin
{
    public static function boot(): void
    {
        (new Kernel())->boot();
    }
}

LunarShieldPlugin::boot();
