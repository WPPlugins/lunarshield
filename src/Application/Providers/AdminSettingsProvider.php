<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Controllers\ClientIpSettingsController;
use MoonBaseOneIT\LunarShield\Controllers\SettingsController;
use MoonBaseOneIT\LunarShield\Controllers\SettingsHelp;
use MoonBaseOneIT\LunarShield\Controllers\SyslogSettingsController;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;

final class AdminSettingsProvider implements HookProviderInterface
{
    public function register(Container $container): void
    {
        /** @var SettingsController $controller */
        $controller = $container->get(SettingsController::class);

        add_action('admin_menu', [$controller, 'registerMenu']);
        add_action('admin_init', [$controller, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$controller, 'enqueueAssets']);
        // The Help tab (top right) on the settings screen.
        add_action('load-toplevel_page_lunarshield', [new SettingsHelp(), 'addTabs']);

        /** @var ClientIpSettingsController $clientIp */
        $clientIp = $container->get(ClientIpSettingsController::class);

        // Runs after registerSettings, so the section appears below the existing ones.
        add_action('admin_init', [$clientIp, 'registerFields']);
        add_action('admin_post_' . ClientIpSettingsController::ACTION_USE_CLOUDFLARE, [$clientIp, 'handleUseCloudflare']);
        add_action('admin_post_' . ClientIpSettingsController::ACTION_CHOOSE_ADDRESS, [$clientIp, 'handleChooseAddress']);

        /** @var SyslogSettingsController $syslog */
        $syslog = $container->get(SyslogSettingsController::class);

        add_action('admin_init', [$syslog, 'registerFields']);
        add_action('admin_post_' . SyslogSettingsController::ACTION_TEST, [$syslog, 'handleTest']);
    }
}