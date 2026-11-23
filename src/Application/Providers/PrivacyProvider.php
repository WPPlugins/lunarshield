<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Controllers\PrivacyController;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;

/**
 * WordPress's privacy tools: the personal data exporter and eraser for security events, and the
 * suggested privacy policy text.
 */
final class PrivacyProvider implements HookProviderInterface
{
    public function register(Container $container): void
    {
        /** @var PrivacyController $controller */
        $controller = $container->get(PrivacyController::class);

        add_filter('wp_privacy_personal_data_exporters', [$controller, 'registerExporter']);
        add_filter('wp_privacy_personal_data_erasers', [$controller, 'registerEraser']);
        add_action('admin_init', [$controller, 'addPolicyContent']);
    }
}
