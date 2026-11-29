<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogConfig;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogDeliveryFailed;

/**
 * Sends formatted syslog messages to the configured server, a batch at a time (one connection for
 * TCP and TLS).
 */
interface SyslogTransportInterface
{
    /**
     * @param list<string> $messages
     * @throws SyslogDeliveryFailed when the server can't be resolved, reached, trusted or written to
     */
    public function send(SyslogConfig $config, array $messages): void;
}
