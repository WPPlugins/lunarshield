<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\Syslog;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventSinkInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;

/**
 * Tells the syslog queue that this request stored an event to forward. Nothing is sent here: the
 * queue sends the stored row (with its ID) after the response, so the server can never slow a
 * login down. It sits behind the anonymizing recorder like the other sinks.
 */
final class RemoteSyslogSink implements EventSinkInterface
{
    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly SyslogOutbox $outbox
    ) {
    }

    public function accept(SecurityEvent $event): void
    {
        $config = SyslogSettings::config($this->settings->getAll());
        if ($config !== null && $config->accepts($event->severity())) {
            $this->outbox->notePending();
        }
    }
}
