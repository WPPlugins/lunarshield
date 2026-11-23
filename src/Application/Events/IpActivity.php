<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Events;

defined('ABSPATH') || exit;

/**
 * One IP's failed and blocked logins over a period (a row of "Top attacking IPs").
 */
final class IpActivity
{
    public const MAX_USERNAMES = 3;

    /**
     * @param list<string> $usernames the most-tried usernames, at most MAX_USERNAMES
     */
    public function __construct(
        public readonly string $ip,
        public readonly int $attempts,
        public readonly int $firstSeen,
        public readonly int $lastSeen,
        public readonly int $usernameCount,
        public readonly array $usernames
    ) {
    }
}
