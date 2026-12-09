<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Controllers\IpNoticeController;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;

/**
 * The Visitor IP notice (Settings v2 S3) and its dismiss link.
 */
final class IpNoticeProvider implements HookProviderInterface
{
    public function register(Container $container): void
    {
        /** @var IpNoticeController $controller */
        $controller = $container->get(IpNoticeController::class);

        add_action('admin_notices', [$controller, 'maybeShow']);
        add_action('admin_post_' . IpNoticeController::ACTION_DISMISS, [$controller, 'handleDismiss']);
    }
}
