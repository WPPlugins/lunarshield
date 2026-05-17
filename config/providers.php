<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Providers\ActivationProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\AdminReportsProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\AdminSettingsProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\DomainProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\HideWpVersionProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\InfrastructureProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\LoggingProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\MetricsProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\SettingsProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\UploadsPhpExecutionProvider;
use MoonBaseOneIT\LunarShield\Application\Providers\RateLimiterProvider;

return [
    SettingsProvider::class,
    InfrastructureProvider::class,
    LoggingProvider::class,
    MetricsProvider::class,
    DomainProvider::class,
    ActivationProvider::class,
    AdminReportsProvider::class,
    AdminSettingsProvider::class,
    HideWpVersionProvider::class,
    UploadsPhpExecutionProvider::class,
    RateLimiterProvider::class,
];
