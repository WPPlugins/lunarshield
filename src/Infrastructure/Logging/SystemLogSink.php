<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Logging;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventSinkInterface;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;
use Psr\Log\LoggerInterface;

/**
 * Writes security events to the PHP/system log through the PSR-3 logger (the "Logging" setting;
 * a NullLogger when it's off). Usernames and user agents stay out: the log isn't covered by the
 * retention setting.
 */
final class SystemLogSink implements EventSinkInterface
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function accept(SecurityEvent $event): void
    {
        $this->logger->log($event->severity(), 'LunarShield security event: ' . $event->type->value, [
            'type' => $event->type->value,
            'ip' => $event->ip,
            'channel' => $event->channel,
        ]);
    }
}
