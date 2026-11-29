<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogDeliveryState;

/**
 * Keeps this site's syslog queue state, and a short lock so two requests never send the same
 * events at once.
 */
interface SyslogDeliveryStoreInterface
{
    public const LOCK_SECONDS = 60;

    public function load(): SyslogDeliveryState;

    public function save(SyslogDeliveryState $state): void;

    /**
     * Takes the lock unless another sender holds it. A lock older than LOCK_SECONDS (a request
     * that crashed mid-send) is taken over.
     */
    public function lock(int $now): bool;

    public function unlock(): void;
}
