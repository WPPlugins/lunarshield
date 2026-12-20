<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\DownloadInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventOutboxInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventQueryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStatsInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStoreInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStreamInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\NoticeDismissalStoreInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\PersonalDataEventsInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\ServiceProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SyslogDeliveryStoreInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SyslogTransportInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\UserDirectoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\ClientIp\CloudflareRangesStoreInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\ClientIp\WpOptionCloudflareRangesStore;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Contracts\FileSystemInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Contracts\HttpClientInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Database\EventsTable;
use MoonBaseOneIT\LunarShield\Infrastructure\Database\SchemaMigrator;
use MoonBaseOneIT\LunarShield\Infrastructure\Events\WpdbEventRepository;
use MoonBaseOneIT\LunarShield\Infrastructure\FileSystem\LocalFileSystem;
use MoonBaseOneIT\LunarShield\Infrastructure\Http\WpDownload;
use MoonBaseOneIT\LunarShield\Infrastructure\Http\WpHttpClient;
use MoonBaseOneIT\LunarShield\Infrastructure\Http\WpRequestContext;
use MoonBaseOneIT\LunarShield\Infrastructure\Logging\ErrorLogWriterInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Logging\PhpErrorLogWriter;
use MoonBaseOneIT\LunarShield\Infrastructure\Notices\WpUserMetaNoticeDismissalStore;
use MoonBaseOneIT\LunarShield\Infrastructure\RateLimit\RateLimitStoreInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\RateLimit\TransientRateLimitStore;
use MoonBaseOneIT\LunarShield\Infrastructure\Syslog\SocketSyslogTransport;
use MoonBaseOneIT\LunarShield\Infrastructure\Syslog\WpOptionSyslogDeliveryStore;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\SystemClock;
use MoonBaseOneIT\LunarShield\Infrastructure\Users\WpUserDirectory;
use MoonBaseOneIT\LunarShield\Services\ClientIp\CloudflareRangeSource;
use MoonBaseOneIT\LunarShield\Services\ClientIp\CloudflareRangesParser;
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
                $c->get(SettingsRepositoryInterface::class),
                $c->get(CloudflareRangeSource::class)
            )
        );

        $container->bind(
            RequestContextInterface::class,
            static fn (Container $c): object => new WpRequestContext($c->get(IpResolver::class))
        );

        $container->bind(
            UserDirectoryInterface::class,
            static fn (Container $c): object => new WpUserDirectory()
        );

        $container->bind(
            HttpClientInterface::class,
            static fn (Container $c): object => new WpHttpClient('LunarShield/' . LUNARSHIELD_VERSION)
        );

        $container->bind(
            CloudflareRangesStoreInterface::class,
            static fn (Container $c): object => new WpOptionCloudflareRangesStore()
        );

        $container->bind(
            CloudflareRangeSource::class,
            static fn (Container $c): object => new CloudflareRangeSource(
                $c->get(SettingsRepositoryInterface::class),
                $c->get(CloudflareRangesStoreInterface::class),
                new CloudflareRangesParser()
            )
        );

        $container->bind(
            ErrorLogWriterInterface::class,
            static fn (Container $c): ErrorLogWriterInterface => new PhpErrorLogWriter()
        );

        $container->bind(
            EventsTable::class,
            static function (Container $c): object {
                global $wpdb;

                return new EventsTable($wpdb);
            }
        );

        $container->bind(
            SchemaMigrator::class,
            static fn (Container $c): object => new SchemaMigrator(
                $c->get(EventsTable::class),
                $c->get(ClockInterface::class),
                $c->get(SettingsRepositoryInterface::class)
            )
        );

        $container->bind(
            WpdbEventRepository::class,
            static function (Container $c): object {
                global $wpdb;

                return new WpdbEventRepository($wpdb, $c->get(EventsTable::class));
            }
        );

        // One repository serves every port, so the reports page reads what the login flow wrote.
        $container->bind(
            EventStoreInterface::class,
            static fn (Container $c): object => $c->get(WpdbEventRepository::class)
        );

        $container->bind(
            EventQueryInterface::class,
            static fn (Container $c): object => $c->get(WpdbEventRepository::class)
        );

        $container->bind(
            EventStatsInterface::class,
            static fn (Container $c): object => $c->get(WpdbEventRepository::class)
        );

        $container->bind(
            PersonalDataEventsInterface::class,
            static fn (Container $c): object => $c->get(WpdbEventRepository::class)
        );

        $container->bind(
            EventStreamInterface::class,
            static fn (Container $c): object => $c->get(WpdbEventRepository::class)
        );

        $container->bind(
            EventOutboxInterface::class,
            static fn (Container $c): object => $c->get(WpdbEventRepository::class)
        );

        $container->bind(DownloadInterface::class, static fn (): object => new WpDownload());
        $container->bind(SyslogDeliveryStoreInterface::class, static fn (): object => new WpOptionSyslogDeliveryStore());
        $container->bind(NoticeDismissalStoreInterface::class, static fn (): object => new WpUserMetaNoticeDismissalStore());
        $container->bind(SyslogTransportInterface::class, static fn (): object => new SocketSyslogTransport(ABSPATH . WPINC . '/certificates/ca-bundle.crt'));
    }
}
