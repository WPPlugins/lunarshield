<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\Syslog;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\SyslogTransportInterface;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;

/**
 * Formats and sends syslog messages from this site (its host is the RFC 5424 HOSTNAME).
 * Shared by the event sink and the "Send test event" button.
 */
final class SyslogSender
{
    public function __construct(
        private readonly Rfc5424Formatter $formatter,
        private readonly SyslogTransportInterface $transport,
        private readonly string $hostname
    ) {
    }

    /**
     * Sends the events as one batch (one connection for TCP and TLS).
     *
     * @param list<SecurityEvent> $events
     * @throws SyslogDeliveryFailed
     */
    public function sendEvents(array $events, SyslogConfig $config): void
    {
        $this->transport->send($config, array_map(fn (SecurityEvent $event): string => $this->formatter->format($event, $config, $this->hostname), $events));
    }

    /**
     * @throws SyslogDeliveryFailed
     */
    public function sendTest(SyslogConfig $config, int $time): void
    {
        $this->transport->send($config, [$this->formatter->formatTest($config, $this->hostname, $time)]);
    }
}
