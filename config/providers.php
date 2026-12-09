<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Providers\ActivationProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\AdminReportsProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\AdminSettingsProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\CloudflareRangesProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\DomainProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\EventsProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\HideWpVersionProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\InfrastructureProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\IpNoticeProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\LoggingProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\LoginEventsProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\PrivacyProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\SettingsAuditProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\SettingsProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\SyslogDeliveryProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\UploadsPhpExecutionProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\RateLimiterProvider;

return [
    SettingsProvider::class,
    InfrastructureProvider::class,
    LoggingProvider::class,
    DomainProvider::class,
    ActivationProvider::class,
    AdminReportsProvider::class,
    AdminSettingsProvider::class,
    IpNoticeProvider::class,
    HideWpVersionProvider::class,
    UploadsPhpExecutionProvider::class,
    RateLimiterProvider::class,
    LoginEventsProvider::class,
    SettingsAuditProvider::class,
    CloudflareRangesProvider::class,
    SyslogDeliveryProvider::class,
    EventsProvider::class,
    PrivacyProvider::class,
];
