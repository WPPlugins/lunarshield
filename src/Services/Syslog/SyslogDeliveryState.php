<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\Syslog;

defined('ABSPATH') || exit;

/**
 * Where this site's syslog queue stands: the ID of the last event sent, the last delivery, the
 * last failure (a SyslogDeliveryFailed reason word, or ''), when the next attempt is allowed, and
 * when forwarding started (0: never, so nothing has been sent and history must be skipped).
 */
final class SyslogDeliveryState
{
    public function __construct(
        public readonly int $lastId = 0,
        public readonly int $lastDeliveredAt = 0,
        public readonly string $lastError = '',
        public readonly int $lastErrorAt = 0,
        public readonly int $failures = 0,
        public readonly int $retryAfter = 0,
        public readonly int $startedAt = 0
    ) {
    }
}
