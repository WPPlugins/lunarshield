<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\ServiceProviderInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;

final class Kernel
{
    public function boot(): void
    {
        $container = new Container();

        foreach ($this->loadProviders() as $providerClass) {
            /** @var ServiceProviderInterface $provider */
            $provider = new $providerClass();
            $provider->register($container);
        }
    }

    /**
     * @return list<class-string<ServiceProviderInterface>>
     */
    private function loadProviders(): array
    {
        /** @var list<class-string<ServiceProviderInterface>> */
        return require LUNARSHIELD_PLUGIN_DIR . '/config/providers.php';
    }
}