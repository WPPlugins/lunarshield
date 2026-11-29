<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Settings\WpOptionsSettingsRepository;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogOutbox;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogSettings;

/**
 * When the syslog queue sends: after the response of a request that stored an event (one batch),
 * and from a WP-Cron job every 15 minutes that retries what is left (up to 500 events). The job
 * is scheduled only while forwarding is on. Turning forwarding on starts the queue at the newest
 * event, so stored history is never sent.
 */
final class SyslogDeliveryProvider implements HookProviderInterface
{
    public const CRON_HOOK = 'lunarshield_syslog_flush';
    public const SCHEDULE = 'lunarshield_fifteen_minutes';

    private const RETRY_LIMIT = 500;

    private SettingsRepositoryInterface $settings;
    private ClockInterface $clock;
    private SyslogOutbox $outbox;

    public function register(Container $container): void
    {
        /** @var SettingsRepositoryInterface $settings */
        $settings = $container->get(SettingsRepositoryInterface::class);
        /** @var ClockInterface $clock */
        $clock = $container->get(ClockInterface::class);
        /** @var SyslogOutbox $outbox */
        $outbox = $container->get(SyslogOutbox::class);

        $this->settings = $settings;
        $this->clock = $clock;
        $this->outbox = $outbox;

        // After WordPress flushes its output buffers (priority 1), so the page is complete.
        add_action('shutdown', [$this, 'flushAfterResponse'], 1000);
        add_filter('cron_schedules', [$this, 'addSchedule']);
        add_action(self::CRON_HOOK, [$this, 'retry']);
        add_action('init', [$this, 'syncSchedule']);
        // Before the settings audit (priority 10) records the change, so that event is sent too.
        add_action('update_option_' . WpOptionsSettingsRepository::OPTION_KEY, [$this, 'settingsUpdated'], 5, 2);
        add_action('add_option_' . WpOptionsSettingsRepository::OPTION_KEY, [$this, 'settingsAdded'], 5, 2);
        register_deactivation_hook(LUNARSHIELD_PLUGIN_FILE, static fn () => wp_clear_scheduled_hook(self::CRON_HOOK));
    }

    /**
     * @return array<string, mixed>
     */
    public function addSchedule(mixed $schedules): array
    {
        $schedules = is_array($schedules) ? $schedules : [];
        $schedules[self::SCHEDULE] = [
            // The shortest interval WordPress.org accepts; events normally leave at the end of the request.
            'interval' => 900,
            'display' => __('Every 15 minutes (LunarShield syslog retries)', 'lunarshield'),
        ];

        return $schedules;
    }

    public function syncSchedule(): void
    {
        $scheduled = wp_next_scheduled(self::CRON_HOOK) !== false;
        $on = SyslogSettings::config($this->settings->getAll()) !== null;

        if ($on && !$scheduled) {
            wp_schedule_event($this->clock->now(), self::SCHEDULE, self::CRON_HOOK);
        } elseif (!$on && $scheduled) {
            wp_clear_scheduled_hook(self::CRON_HOOK);
        }
    }

    public function flushAfterResponse(): void
    {
        if (!$this->outbox->hasPending()) {
            return;
        }

        // Hand the visitor their page first (PHP-FPM), so the server is never waited on.
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        $this->outbox->flush(SyslogOutbox::BATCH_SIZE);
    }

    public function retry(): void
    {
        $this->outbox->flush(self::RETRY_LIMIT);
    }

    public function settingsUpdated(mixed $old, mixed $new): void
    {
        if (!$this->forwards($old) && $this->forwards($new)) {
            $this->outbox->start();
        }
    }

    public function settingsAdded(string $option, mixed $value): void
    {
        if ($this->forwards($value)) {
            $this->outbox->start();
        }
    }

    private function forwards(mixed $state): bool
    {
        return is_array($state) && SyslogSettings::config($state) !== null;
    }
}
