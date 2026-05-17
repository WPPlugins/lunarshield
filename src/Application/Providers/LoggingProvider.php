<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\ServiceProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Logging\ErrorLogWriterInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Logging\WpErrorLogLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;

final class LoggingProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->bind(
            LoggerInterface::class,
            static function (Container $c): LoggerInterface {
                /** @var SettingsRepositoryInterface $settings */
                $settings = $c->get(SettingsRepositoryInterface::class);

                $enabled = (bool) $settings->get('logging_enabled', false);
                if (!$enabled) {
                    return new NullLogger();
                }

                $level = (string) $settings->get('logging_level', LogLevel::WARNING);

                /** @var ErrorLogWriterInterface $writer */
                $writer = $c->get(ErrorLogWriterInterface::class);

                return new WpErrorLogLogger($writer, $level);
            }
        );
    }
}