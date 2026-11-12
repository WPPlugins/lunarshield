<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\MetricsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RendererInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\ServiceProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Controllers\ClientIpSettingsController;
use MoonBaseOneIT\LunarShield\Controllers\ReportsController;
use MoonBaseOneIT\LunarShield\Controllers\SettingsController;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Renderer\PhpRenderer;
use MoonBaseOneIT\LunarShield\Infrastructure\Settings\WpOptionsSettingsRepository;
use MoonBaseOneIT\LunarShield\Services\IpResolver;

final class SettingsProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->bind(
            SettingsRepositoryInterface::class,
            static fn (Container $c): object => new WpOptionsSettingsRepository()
        );

        $container->bind(
            RendererInterface::class,
            static fn (Container $c): object => new PhpRenderer(plugin_dir_path(LUNARSHIELD_PLUGIN_FILE) . 'templates')
        );

        $container->bind(
            SettingsController::class,
            static fn (Container $c): object => new SettingsController(
                $c->get(SettingsRepositoryInterface::class),
                $c->get(RendererInterface::class),
                $c->get(ReportsController::class)
            )
        );

        $container->bind(
            ClientIpSettingsController::class,
            static fn (Container $c): object => new ClientIpSettingsController(
                $c->get(SettingsRepositoryInterface::class),
                $c->get(RendererInterface::class),
                $c->get(IpResolver::class)
            )
        );

        $container->bind(
            ReportsController::class,
            static fn (Container $c): object => new ReportsController(
                $c->get(RendererInterface::class),
                $c->get(SettingsRepositoryInterface::class),
                $c->get(MetricsRepositoryInterface::class)
            )
        );
    }
}