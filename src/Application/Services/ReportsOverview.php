<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Services;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventStatsInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\UserDirectoryInterface;
use MoonBaseOneIT\LunarShield\Application\Events\IpActivity;
use MoonBaseOneIT\LunarShield\Application\Events\UsernameActivity;

/**
 * The Reports page's summary and top lists for one site from a time on, as plain values so the
 * controller can cache them. "Attempts" are failed plus blocked logins.
 */
final class ReportsOverview
{
    public const TOP_LIMIT = 10;

    /** How many recently active IPs the "blocked now" count checks at most. */
    public const MAX_ACTIVE_IPS = 100;

    public function __construct(
        private readonly EventStatsInterface $stats,
        private readonly UserDirectoryInterface $users
    ) {
    }

    /**
     * @return array{
     *     counts: array{attempts: int, failed: int, blocked: int, succeeded: int},
     *     top_ips: list<array{ip: string, attempts: int, first_seen: int, last_seen: int, username_count: int, usernames: list<string>}>,
     *     top_usernames: list<array{username: string, attempts: int, ip_count: int, last_seen: int, is_account: bool}>
     * }
     */
    public function build(int $from, int $siteId): array
    {
        $byType = $this->stats->countByType($from, $siteId);
        $failed = $byType['login.failed'] ?? 0;
        $blocked = $byType['login.blocked'] ?? 0;

        return [
            'counts' => [
                'attempts' => $failed + $blocked,
                'failed' => $failed,
                'blocked' => $blocked,
                'succeeded' => $byType['login.succeeded'] ?? 0,
            ],
            'top_ips' => array_map(static fn (IpActivity $a): array => [
                'ip' => $a->ip,
                'attempts' => $a->attempts,
                'first_seen' => $a->firstSeen,
                'last_seen' => $a->lastSeen,
                'username_count' => $a->usernameCount,
                'usernames' => $a->usernames,
            ], $this->stats->topIps($from, self::TOP_LIMIT, $siteId)),
            'top_usernames' => array_map(fn (UsernameActivity $a): array => [
                'username' => $a->username,
                'attempts' => $a->attempts,
                'ip_count' => $a->ipCount,
                'last_seen' => $a->lastSeen,
                'is_account' => $this->users->idFor($a->username) !== null,
            ], $this->stats->topUsernames($from, self::TOP_LIMIT, $siteId)),
        ];
    }

    /**
     * IPs with failed or blocked logins at or after $from, most attempts first, at most
     * MAX_ACTIVE_IPS: the only IPs that can be blocked right now.
     *
     * @return list<string>
     */
    public function ipsWithAttemptsSince(int $from, int $siteId): array
    {
        return array_map(static fn (IpActivity $a): string => $a->ip, $this->stats->topIps($from, self::MAX_ACTIVE_IPS, $siteId));
    }
}
