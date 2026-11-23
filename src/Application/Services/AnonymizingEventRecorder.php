<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Services;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventRecorderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;
use MoonBaseOneIT\LunarShield\Services\ClientIp\IpAnonymizer;

/**
 * Shortens each event's IP (IpAnonymizer) before any destination sees it, while the
 * `anonymize_ips` setting is on. Wraps the dispatcher, so the events table, the system log and
 * any later sink all get the same value. The rate limiter keeps using the full address.
 */
final class AnonymizingEventRecorder implements EventRecorderInterface
{
    public const SETTING = 'anonymize_ips';

    public function __construct(
        private readonly EventRecorderInterface $inner,
        private readonly SettingsRepositoryInterface $settings
    ) {
    }

    public function record(SecurityEvent $event): void
    {
        if ($event->ip !== '' && (bool) $this->settings->get(self::SETTING, false)) {
            $event = $event->withIp(IpAnonymizer::anonymize($event->ip));
        }

        $this->inner->record($event);
    }
}
