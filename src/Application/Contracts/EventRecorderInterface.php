<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;

/**
 * Where code reports a security event (login flow, MFA, settings). Never throws: recording an
 * event must not break the request that caused it.
 */
interface EventRecorderInterface
{
    public function record(SecurityEvent $event): void;
}
