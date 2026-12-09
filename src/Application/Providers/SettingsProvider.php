<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\NoticeDismissalStoreInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\DownloadInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventQueryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStreamInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\PersonalDataEventsInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\UserDirectoryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RendererInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\ServiceProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Export\EventExporter;
use MoonBaseOneIT\LunarShield\Application\Export\ExportFormats;
use MoonBaseOneIT\LunarShield\Application\Services\ConfigurationEventRecorder;
use MoonBaseOneIT\LunarShield\Application\Services\LoginThrottle;
use MoonBaseOneIT\LunarShield\Application\Services\ReportsOverview;
use MoonBaseOneIT\LunarShield\Controllers\ClientIpSettingsController;
use MoonBaseOneIT\LunarShield\Controllers\IpNoticeController;
use MoonBaseOneIT\LunarShield\Controllers\ExportController;
use MoonBaseOneIT\LunarShield\Controllers\SyslogSettingsController;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogOutbox;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogSender;
use MoonBaseOneIT\LunarShield\Controllers\PrivacyController;
use MoonBaseOneIT\LunarShield\Controllers\ReportsController;
use MoonBaseOneIT\LunarShield\Controllers\SettingsController;
use MoonBaseOneIT\LunarShield\Infrastructure\ClientIp\CloudflareRangesStoreInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;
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
                $c->get(ReportsController::class),
                $c->get(IpResolver::class)
            )
        );

        $container->bind(
            ClientIpSettingsController::class,
            static fn (Container $c): object => new ClientIpSettingsController(
                $c->get(SettingsRepositoryInterface::class),
                $c->get(RendererInterface::class),
                $c->get(IpResolver::class),
                $c->get(CloudflareRangesStoreInterface::class)
            )
        );

        $container->bind(
            IpNoticeController::class,
            static fn (Container $c): object => new IpNoticeController(
                $c->get(SettingsRepositoryInterface::class),
                $c->get(IpResolver::class),
                $c->get(NoticeDismissalStoreInterface::class),
                $c->get(RendererInterface::class)
            )
        );

        $container->bind(
            SyslogSettingsController::class,
            static fn (Container $c): object => new SyslogSettingsController(
                $c->get(SettingsRepositoryInterface::class),
                $c->get(RendererInterface::class),
                $c->get(SyslogSender::class),
                $c->get(ClockInterface::class),
                $c->get(SyslogOutbox::class)
            )
        );

        $container->bind(
            ReportsController::class,
            static fn (Container $c): object => new ReportsController(
                $c->get(RendererInterface::class),
                $c->get(SettingsRepositoryInterface::class),
                $c->get(EventQueryInterface::class),
                $c->get(ReportsOverview::class),
                $c->get(LoginThrottle::class),
                $c->get(ConfigurationEventRecorder::class),
                $c->get(ClockInterface::class),
                $c->get(RequestContextInterface::class)
            )
        );

        $container->bind(
            PrivacyController::class,
            static fn (Container $c): object => new PrivacyController(
                $c->get(PersonalDataEventsInterface::class),
                $c->get(UserDirectoryInterface::class),
                $c->get(RequestContextInterface::class),
                $c->get(SettingsRepositoryInterface::class)
            )
        );

        $container->bind(
            ExportController::class,
            static fn (Container $c): object => new ExportController(
                new EventExporter($c->get(EventStreamInterface::class)),
                ExportFormats::defaults(),
                $c->get(ConfigurationEventRecorder::class),
                $c->get(SettingsRepositoryInterface::class),
                $c->get(ClockInterface::class),
                $c->get(RequestContextInterface::class),
                $c->get(DownloadInterface::class)
            )
        );
    }
}