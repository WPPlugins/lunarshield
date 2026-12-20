<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;
use MoonBaseOneIT\LunarShield\Services\ClientIp\CloudflareRangeSource;
use MoonBaseOneIT\LunarShield\Services\ClientIp\VisitorRoute;
use MoonBaseOneIT\LunarShield\Services\ClientIp\CloudflareRangesUpdater;

/**
 * The opt-in weekly WP-Cron job that downloads Cloudflare's ranges. It is scheduled only while
 * both "Trust Cloudflare" and "Update Cloudflare ranges" are on, and removed otherwise.
 */
final class CloudflareRangesProvider implements HookProviderInterface
{
    public const CRON_HOOK = 'lunarshield_refresh_cloudflare_ranges';

    private SettingsRepositoryInterface $settings;
    private ClockInterface $clock;
    private CloudflareRangesUpdater $updater;

    public function register(Container $container): void
    {
        /** @var SettingsRepositoryInterface $settings */
        $settings = $container->get(SettingsRepositoryInterface::class);
        /** @var ClockInterface $clock */
        $clock = $container->get(ClockInterface::class);
        /** @var CloudflareRangesUpdater $updater */
        $updater = $container->get(CloudflareRangesUpdater::class);

        $this->settings = $settings;
        $this->clock = $clock;
        $this->updater = $updater;

        add_action(self::CRON_HOOK, [$this, 'refresh']);
        add_action('init', [$this, 'syncSchedule']);
        register_deactivation_hook(LUNARSHIELD_PLUGIN_FILE, [$this, 'unschedule']);
    }

    public function syncSchedule(): void
    {
        $scheduled = wp_next_scheduled(self::CRON_HOOK) !== false;

        if ($this->enabled() && !$scheduled) {
            wp_schedule_event($this->clock->now(), 'weekly', self::CRON_HOOK);
        } elseif (!$this->enabled() && $scheduled) {
            wp_clear_scheduled_hook(self::CRON_HOOK);
        }
    }

    public function refresh(): void
    {
        if ($this->enabled()) {
            $this->updater->refresh();
        }
    }

    public function unschedule(): void
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    private function enabled(): bool
    {
        return VisitorRoute::usesCloudflareList($this->settings->getAll())
            && (bool) $this->settings->get(CloudflareRangeSource::SETTING, false);
    }
}
