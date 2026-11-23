<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Events\IpActivity;
use MoonBaseOneIT\LunarShield\Application\Events\UsernameActivity;

/**
 * Aggregates for the Reports page, separate from EventQueryInterface (listing and export).
 * "Attempts" are failed and blocked logins (ATTACK_TYPES); a null site means every site.
 * Ordering: most attempts first, then most recent, then by IP or username.
 */
interface EventStatsInterface
{
    public const ATTACK_TYPES = ['login.failed', 'login.blocked'];

    /**
     * @return array<string, int> event type value => number of events at or after $from
     */
    public function countByType(int $from, ?int $siteId = null): array;

    /**
     * @return list<IpActivity> IPs with the most attempts at or after $from; events without an IP are left out
     */
    public function topIps(int $from, int $limit, ?int $siteId = null): array;

    /**
     * @return list<UsernameActivity> usernames with the most attempts at or after $from; blank usernames are left out
     */
    public function topUsernames(int $from, int $limit, ?int $siteId = null): array;
}
