<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventOutboxInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventRecorderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStatsInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStoreInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\ServiceProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SyslogDeliveryStoreInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SyslogTransportInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\UserDirectoryInterface;
use MoonBaseOneIT\LunarShield\Application\Services\AnonymizingEventRecorder;
use MoonBaseOneIT\LunarShield\Application\Services\ConfigurationEventRecorder;
use MoonBaseOneIT\LunarShield\Application\Services\EventRetention;
use MoonBaseOneIT\LunarShield\Application\Services\LoginEventRecorder;
use MoonBaseOneIT\LunarShield\Application\Services\LoginThrottle;
use MoonBaseOneIT\LunarShield\Application\Services\ReportsOverview;
use MoonBaseOneIT\LunarShield\Application\Services\SecurityEventDispatcher;
use MoonBaseOneIT\LunarShield\Infrastructure\ClientIp\CloudflareRangesStoreInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Contracts\HttpClientInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Events\DatabaseEventSink;
use MoonBaseOneIT\LunarShield\Infrastructure\Logging\SystemLogSink;
use MoonBaseOneIT\LunarShield\Infrastructure\RateLimit\RateLimitStoreInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;
use MoonBaseOneIT\LunarShield\Services\ClientIp\CloudflareRangesParser;
use MoonBaseOneIT\LunarShield\Services\ClientIp\CloudflareRangesUpdater;
use MoonBaseOneIT\LunarShield\Services\RateLimiter;
use MoonBaseOneIT\LunarShield\Services\Syslog\RemoteSyslogSink;
use MoonBaseOneIT\LunarShield\Services\Syslog\Rfc5424Formatter;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogOutbox;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogSender;
use Psr\Log\LoggerInterface;

final class DomainProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->bind(
            RateLimiter::class,
            static fn (Container $c): object => new RateLimiter(
                $c->get(RateLimitStoreInterface::class),
                $c->get(ClockInterface::class)
            )
        );

        $container->bind(
            LoginThrottle::class,
            static fn (Container $c): object => new LoginThrottle(
                $c->get(SettingsRepositoryInterface::class),
                $c->get(RateLimiter::class),
                $c->get(RateLimitStoreInterface::class)
            )
        );

        $container->bind(
            ReportsOverview::class,
            static fn (Container $c): object => new ReportsOverview(
                $c->get(EventStatsInterface::class),
                $c->get(UserDirectoryInterface::class)
            )
        );

        $container->bind(
            CloudflareRangesUpdater::class,
            static fn (Container $c): object => new CloudflareRangesUpdater(
                $c->get(HttpClientInterface::class),
                new CloudflareRangesParser(),
                $c->get(CloudflareRangesStoreInterface::class),
                $c->get(ClockInterface::class)
            )
        );

        $container->bind(
            EventRetention::class,
            static fn (Container $c): object => new EventRetention(
                $c->get(SettingsRepositoryInterface::class),
                $c->get(EventStoreInterface::class),
                $c->get(ClockInterface::class),
                $c->get(RequestContextInterface::class),
                // Hosts with plenty of database room can keep more during a long attack.
                max(1000, (int) apply_filters('lunarshield_events_max_rows', EventRetention::DEFAULT_MAX_ROWS))
            )
        );

        $container->bind(
            SyslogSender::class,
            static fn (Container $c): object => new SyslogSender(
                new Rfc5424Formatter(),
                $c->get(SyslogTransportInterface::class),
                // The RFC 5424 HOSTNAME: this site's host.
                (string) wp_parse_url(home_url(), PHP_URL_HOST)
            )
        );

        // One queue per request: the sink marks it, the end-of-request flush and the cron job send.
        $container->bind(
            SyslogOutbox::class,
            static fn (Container $c): object => new SyslogOutbox(
                $c->get(SettingsRepositoryInterface::class),
                $c->get(EventOutboxInterface::class),
                $c->get(SyslogDeliveryStoreInterface::class),
                $c->get(SyslogSender::class),
                $c->get(ClockInterface::class),
                $c->get(RequestContextInterface::class)
            )
        );

        // Every destination for security events. A new destination is one more sink here.
        $container->bind(
            EventRecorderInterface::class,
            static fn (Container $c): object => new AnonymizingEventRecorder(
                new SecurityEventDispatcher(
                    [
                        new DatabaseEventSink($c->get(EventStoreInterface::class)),
                        new SystemLogSink($c->get(LoggerInterface::class)),
                        new RemoteSyslogSink($c->get(SettingsRepositoryInterface::class), $c->get(SyslogOutbox::class)),
                    ],
                    $c->get(LoggerInterface::class)
                ),
                $c->get(SettingsRepositoryInterface::class)
            )
        );

        $container->bind(
            LoginEventRecorder::class,
            static fn (Container $c): object => new LoginEventRecorder(
                $c->get(EventRecorderInterface::class),
                $c->get(RequestContextInterface::class),
                $c->get(UserDirectoryInterface::class),
                $c->get(ClockInterface::class),
                $c->get(RateLimitStoreInterface::class)
            )
        );

        $container->bind(
            ConfigurationEventRecorder::class,
            static fn (Container $c): object => new ConfigurationEventRecorder(
                $c->get(EventRecorderInterface::class),
                $c->get(RequestContextInterface::class),
                $c->get(ClockInterface::class)
            )
        );
    }
}
