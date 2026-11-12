<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\ServiceProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Contracts\FileSystemInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\FileSystem\LocalFileSystem;
use MoonBaseOneIT\LunarShield\Infrastructure\Logging\ErrorLogWriterInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Logging\PhpErrorLogWriter;
use MoonBaseOneIT\LunarShield\Infrastructure\RateLimit\RateLimitStoreInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\RateLimit\TransientRateLimitStore;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\SystemClock;
use MoonBaseOneIT\LunarShield\Services\IpResolver;
use MoonBaseOneIT\LunarShield\Services\UploadsPhpExecutionDisabler;

final class InfrastructureProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->bind(
            FileSystemInterface::class,
            static fn (Container $c): object => new LocalFileSystem()
        );

        $container->bind(
            UploadsPhpExecutionDisabler::class,
            static fn (Container $c): object => new UploadsPhpExecutionDisabler(
                $c->get(FileSystemInterface::class)
            )
        );

        $container->bind(
            RateLimitStoreInterface::class,
            static fn (Container $c): object => new TransientRateLimitStore()
        );

        $container->bind(
            ClockInterface::class,
            static fn (Container $c): object => new SystemClock()
        );

        $container->bind(
            IpResolver::class,
            static fn (Container $c): object => new IpResolver(
                $c->get(SettingsRepositoryInterface::class)
            )
        );

        $container->bind(
            ErrorLogWriterInterface::class,
            static fn (Container $c): ErrorLogWriterInterface => new PhpErrorLogWriter()
        );
    }
}