<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

use MoonBaseOneIT\LunarShield\Infrastructure\Container;

defined('ABSPATH') || exit;

interface HookProviderInterface extends ServiceProviderInterface
{
    public function register(Container $container): void;
}