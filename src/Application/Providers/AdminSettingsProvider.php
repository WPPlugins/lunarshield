<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Controllers\SettingsController;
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
    }
}