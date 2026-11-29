<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Controllers\ExportController;
use MoonBaseOneIT\LunarShield\Controllers\ReportsController;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;

final class AdminReportsProvider implements HookProviderInterface
{
    public function register(Container $container): void
    {
        /** @var ReportsController $controller */
        $controller = $container->get(ReportsController::class);

        add_action('admin_enqueue_scripts', [$controller, 'enqueueAssets']);
        add_action('admin_post_' . ReportsController::ACTION_UNBLOCK, [$controller, 'handleUnblock']);

        /** @var ExportController $export */
        $export = $container->get(ExportController::class);
        add_action('admin_post_' . ExportController::ACTION, [$export, 'handleExport']);
    }
}