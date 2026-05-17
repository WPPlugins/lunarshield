<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\MetricsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\ServiceProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Services\MetricsRecorder;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Metrics\WpOptionsMetricsRepository;

final class MetricsProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->bind(
            MetricsRepositoryInterface::class,
            static fn (Container $c): object => new WpOptionsMetricsRepository()
        );

        $container->bind(
            MetricsRecorder::class,
            static fn (Container $c): object => new MetricsRecorder(
                $c->get(MetricsRepositoryInterface::class)
            )
        );
    }
}