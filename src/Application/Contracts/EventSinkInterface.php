<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;

/**
 * One destination for security events (the events table, the system log, later remote syslog).
 * A new destination is a new sink registered with the dispatcher. A sink may throw; the
 * dispatcher contains it.
 */
interface EventSinkInterface
{
    public function accept(SecurityEvent $event): void;
}
