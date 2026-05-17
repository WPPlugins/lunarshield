<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;

final class HideWpVersionProvider implements HookProviderInterface
{
    private SettingsRepositoryInterface $settings;

    public function register(Container $container): void
    {
        /** @var SettingsRepositoryInterface $settings */
        $settings = $container->get(SettingsRepositoryInterface::class);
        $this->settings = $settings;

        add_filter('the_generator', [$this, 'filterGenerator']);
        add_filter('script_loader_src', [$this, 'stripVersionQueryArg'], 9999);
        add_filter('style_loader_src', [$this, 'stripVersionQueryArg'], 9999);
        add_filter('rss2_generator', [$this, 'filterGenerator']);
        add_filter('commentrss2_generator', [$this, 'filterGenerator']);
        add_filter('feed_generator', [$this, 'filterGenerator']);
        add_filter('rdf_generator', [$this, 'filterGenerator']);
        add_filter('atom_generator', [$this, 'filterGenerator']);
    }

    public function filterGenerator(string $generator): string
    {
        if (!$this->isEnabled()) {
            return $generator;
        }

        return '';
    }

    public function stripVersionQueryArg(string $src): string
    {
        if (!$this->isEnabled()) {
            return $src;
        }

        return remove_query_arg('ver', $src);
    }

    private function isEnabled(): bool
    {
        return (bool) $this->settings->get('hide_wp_version', true);
    }
}