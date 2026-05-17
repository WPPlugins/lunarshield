<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\ServiceProviderInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\RateLimit\RateLimitStoreInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;
use MoonBaseOneIT\LunarShield\Services\RateLimiter;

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
    }
}
