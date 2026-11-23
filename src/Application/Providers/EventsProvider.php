<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Services\EventRetention;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Database\SchemaMigrator;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;

/**
 * Security events storage: keeps the table's schema current (on activation, and on every load
 * after an update) and runs the daily retention clean-up.
 */
final class EventsProvider implements HookProviderInterface
{
    public const RETENTION_HOOK = 'lunarshield_purge_events';

    private SchemaMigrator $migrator;
    private EventRetention $retention;
    private ClockInterface $clock;

    public function register(Container $container): void
    {
        /** @var SchemaMigrator $migrator */
        $migrator = $container->get(SchemaMigrator::class);
        /** @var EventRetention $retention */
        $retention = $container->get(EventRetention::class);
        /** @var ClockInterface $clock */
        $clock = $container->get(ClockInterface::class);

        $this->migrator = $migrator;
        $this->retention = $retention;
        $this->clock = $clock;

        register_activation_hook(LUNARSHIELD_PLUGIN_FILE, [$this, 'migrate']);
        register_deactivation_hook(LUNARSHIELD_PLUGIN_FILE, [$this, 'unschedule']);
        add_action('plugins_loaded', [$this, 'migrate']);
        add_action('init', [$this, 'scheduleRetention']);
        add_action(self::RETENTION_HOOK, [$this, 'purge']);
    }

    public function migrate(): void
    {
        $this->migrator->migrate();
    }

    public function scheduleRetention(): void
    {
        if (wp_next_scheduled(self::RETENTION_HOOK) === false) {
            wp_schedule_event($this->clock->now(), 'daily', self::RETENTION_HOOK);
        }
    }

    public function purge(): void
    {
        $this->retention->purge();
    }

    public function unschedule(): void
    {
        wp_clear_scheduled_hook(self::RETENTION_HOOK);
    }
}
