<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Events;

defined('ABSPATH') || exit;

/**
 * One username's failed and blocked logins over a period (a row of "Most-targeted usernames").
 */
final class UsernameActivity
{
    public function __construct(
        public readonly string $username,
        public readonly int $attempts,
        public readonly int $ipCount,
        public readonly int $lastSeen
    ) {
    }
}
