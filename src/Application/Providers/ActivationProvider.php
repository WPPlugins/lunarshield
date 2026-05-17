<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;

final class ActivationProvider implements HookProviderInterface
{
    public function register(Container $container): void
    {
        /** @var SettingsRepositoryInterface $settings */
        $settings = $container->get(SettingsRepositoryInterface::class);

        register_activation_hook(
            LUNARSHIELD_PLUGIN_FILE,
            static fn () => $settings->ensureDefaults()
        );
    }
}