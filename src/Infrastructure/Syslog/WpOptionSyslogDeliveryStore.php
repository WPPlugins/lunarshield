<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Syslog;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\SyslogDeliveryStoreInterface;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogDeliveryFailed;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogDeliveryState;

/**
 * The syslog queue state in one site option, and the send lock in another. Neither is autoloaded:
 * only the queue and the settings page read them. The lock uses add_option(), which only one
 * request can win, because the options table has a unique key on the option name.
 */
final class WpOptionSyslogDeliveryStore implements SyslogDeliveryStoreInterface
{
    public const OPTION = 'lunarshield_syslog_delivery';
    public const LOCK_OPTION = 'lunarshield_syslog_lock';

    public function load(): SyslogDeliveryState
    {
        $stored = get_option(self::OPTION, []);
        if (!is_array($stored)) {
            return new SyslogDeliveryState();
        }

        $int = static fn (string $key): int => is_int($stored[$key] ?? null) ? max(0, $stored[$key]) : 0;
        $error = $stored['lastError'] ?? '';

        return new SyslogDeliveryState(
            $int('lastId'),
            $int('lastDeliveredAt'),
            is_string($error) && in_array($error, SyslogDeliveryFailed::REASONS, true) ? $error : '',
            $int('lastErrorAt'),
            $int('failures'),
            $int('retryAfter'),
            $int('startedAt')
        );
    }

    public function save(SyslogDeliveryState $state): void
    {
        update_option(self::OPTION, [
            'lastId' => $state->lastId,
            'lastDeliveredAt' => $state->lastDeliveredAt,
            'lastError' => $state->lastError,
            'lastErrorAt' => $state->lastErrorAt,
            'failures' => $state->failures,
            'retryAfter' => $state->retryAfter,
            'startedAt' => $state->startedAt,
        ], false);
    }

    public function lock(int $now): bool
    {
        if (add_option(self::LOCK_OPTION, $now + self::LOCK_SECONDS, '', false)) {
            return true;
        }

        // Held: take it over only if the request that took it must have died.
        $until = get_option(self::LOCK_OPTION, 0);
        if (is_numeric($until) && (int) $until >= $now) {
            return false;
        }
        delete_option(self::LOCK_OPTION);

        return add_option(self::LOCK_OPTION, $now + self::LOCK_SECONDS, '', false);
    }

    public function unlock(): void
    {
        delete_option(self::LOCK_OPTION);
    }
}
