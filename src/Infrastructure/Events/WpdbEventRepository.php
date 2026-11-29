<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Events;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventOutboxInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventQueryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStatsInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStoreInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStreamInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\PersonalDataEventsInterface;
use MoonBaseOneIT\LunarShield\Application\Events\DataSubject;
use MoonBaseOneIT\LunarShield\Application\Events\EventFilter;
use MoonBaseOneIT\LunarShield\Application\Events\EventPage;
use MoonBaseOneIT\LunarShield\Application\Events\EventSort;
use MoonBaseOneIT\LunarShield\Application\Events\IpActivity;
use MoonBaseOneIT\LunarShield\Application\Events\UsernameActivity;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEventType;
use MoonBaseOneIT\LunarShield\Infrastructure\Database\EventsTable;

/**
 * Security events in the plugin's own table. Every query is prepared (%i for the table name).
 *
 * - IPs are stored as 4 or 16 raw bytes and pass through UNHEX()/HEX(), so binary data never
 *   meets a charset conversion.
 * - Times are stored as UTC DATETIME and converted in PHP; MySQL's session time zone is not
 *   guaranteed to be UTC, so UNIX_TIMESTAMP() is not used.
 * - Usernames match exactly (case and accents count), whatever the table's collation.
 * - The row cap deletes the exact IDs it selected, so two overlapping runs remove the same rows
 *   instead of each removing "the oldest" and dropping below the cap.
 * - $wpdb is copied to a local variable before use: Plugin Check only recognizes $wpdb->prepare().
 * - Aggregates group usernames by the table's collation, so "Admin" and "admin" count together.
 * - Only types this version knows are read, so a row from a newer version (after a downgrade)
 *   can't break the list or make the total disagree with the rows returned.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table; no core API covers it, and results change on every login attempt, so object caching would only serve stale data.
final class WpdbEventRepository implements EventStoreInterface, EventQueryInterface, EventStatsInterface, PersonalDataEventsInterface, EventStreamInterface, EventOutboxInterface
{
    private const DATETIME = 'Y-m-d H:i:s';

    /**
     * Passed for "no site filter" in `(%d = 0 OR site_id = %d)`: site IDs start at 1. Once
     * prepared, MySQL drops the constant `0 = 0` or `0 = 1` part, so the site index still applies.
     */
    private const ALL_SITES = 0;

    public function __construct(private readonly \wpdb $wpdb, private readonly EventsTable $table)
    {
    }

    /**
     * @throws EventNotRecorded when the insert fails. wpdb's own error output is suppressed for
     *                          the insert, because it would log the SQL with the username in it.
     */
    public function record(SecurityEvent $event): void
    {
        $wpdb = $this->wpdb;
        $suppressed = $wpdb->suppress_errors(true);
        try {
            $result = $wpdb->query($wpdb->prepare(
                'INSERT INTO %i (site_id, occurred_at, type, severity, ip, username, user_id, user_agent, channel, context)
                 VALUES (%d, %s, %s, %s, UNHEX(%s), %s, NULLIF(%d, 0), %s, %s, %s)',
                $this->table->name(),
                $event->siteId,
                gmdate(self::DATETIME, $event->occurredAt),
                $event->type->value,
                $event->severity(),
                $event->ip === '' ? '' : bin2hex((string) inet_pton($event->ip)),
                $event->username,
                $event->userId ?? 0,
                $event->userAgent,
                $event->channel,
                (string) wp_json_encode($event->context)
            ));
        } finally {
            $wpdb->suppress_errors($suppressed);
        }

        if ($result === false) {
            throw new EventNotRecorded('The security event could not be saved to the events table.');
        }
    }

    public function purgeOlderThan(int $cutoff, int $limit, ?int $siteId = null): int
    {
        $wpdb = $this->wpdb;

        return (int) $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE occurred_at < %s AND (%d = 0 OR site_id = %d) ORDER BY occurred_at, id LIMIT %d',
            $this->table->name(),
            gmdate(self::DATETIME, max(0, $cutoff)),
            $siteId ?? self::ALL_SITES,
            $siteId ?? self::ALL_SITES,
            max(0, $limit)
        ));
    }

    public function purgeOldestBeyond(int $maxRows, int $limit, ?int $siteId = null): int
    {
        $excess = min(max(0, $limit), $this->count($siteId) - max(0, $maxRows));
        if ($excess <= 0) {
            return 0;
        }

        $wpdb = $this->wpdb;
        $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            'SELECT id FROM %i WHERE (%d = 0 OR site_id = %d) ORDER BY occurred_at, id LIMIT %d',
            $this->table->name(),
            $siteId ?? self::ALL_SITES,
            $siteId ?? self::ALL_SITES,
            $excess
        )));
        if ($ids === []) {
            return 0;
        }

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        return (int) $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')',
            $this->table->name(),
            ...$ids
        ));
    }

    public function count(?int $siteId = null): int
    {
        $wpdb = $this->wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE (%d = 0 OR site_id = %d)',
            $this->table->name(),
            $siteId ?? self::ALL_SITES,
            $siteId ?? self::ALL_SITES
        ));
    }

    /** EventSort column => ORDER BY expression (IPv4's 4 bytes sort before IPv6's 16). */
    private const SORT_COLUMNS = [
        'type' => 'type',
        'ip' => 'LENGTH(ip) %s, ip',
        'username' => 'username',
        'channel' => 'channel',
    ];

    public function find(EventFilter $filter, int $page = 1, int $perPage = 50, ?EventSort $sort = null): EventPage
    {
        $page = max(1, $page);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        [$where, $args] = $this->where($filter);
        $wpdb = $this->wpdb;

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        $total = (int) $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built only from fixed fragments and placeholders (see where()).
            "SELECT COUNT(*) FROM %i WHERE {$where}",
            $this->table->name(),
            ...$args
        ));

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        $rows = $total === 0 ? [] : (array) $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where and orderBy() are built only from fixed fragments and placeholders.
            "SELECT id, site_id, occurred_at, type, HEX(ip) AS ip_hex, username, user_id, user_agent, channel, context FROM %i WHERE {$where} ORDER BY {$this->orderBy($sort ?? new EventSort())} LIMIT %d OFFSET %d",
            $this->table->name(),
            ...[...$args, $perPage, ($page - 1) * $perPage]
        ), ARRAY_A);

        return new EventPage(array_values(array_filter(array_map($this->toEvent(...), $rows))), $total, $page, $perPage);
    }

    public function latestId(int $siteId): int
    {
        $wpdb = $this->wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(id) FROM %i WHERE site_id = %d', $this->table->name(), $siteId));
    }

    public function after(int $afterId, int $siteId, int $limit): array
    {
        $wpdb = $this->wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            'SELECT id, site_id, occurred_at, type, HEX(ip) AS ip_hex, username, user_id, user_agent, channel, context FROM %i WHERE id > %d AND site_id = %d ORDER BY id ASC LIMIT %d',
            $this->table->name(),
            $afterId,
            $siteId,
            max(1, min(self::MAX_PER_PAGE * 10, $limit))
        ), ARRAY_A);

        $events = [];
        $lastId = $afterId;
        foreach ($rows as $row) {
            $lastId = (int) $row['id'];
            $event = $this->toEvent($row);
            if ($event !== null) {
                $events[] = $event;
            }
        }

        return ['events' => $events, 'lastId' => $lastId];
    }

    public function countAfter(int $afterId, int $siteId): int
    {
        $wpdb = $this->wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE id > %d AND site_id = %d', $this->table->name(), $afterId, $siteId));
    }

    public function each(EventFilter $filter, int $batchSize = 1000): iterable
    {
        [$where, $args] = $this->where($filter);
        $batchSize = max(1, min(self::MAX_PER_PAGE * 10, $batchSize));
        // Start after the newest possible row; each batch continues after the last one read.
        $afterTime = '9999-12-31 23:59:59';
        $afterId = PHP_INT_MAX;
        $wpdb = $this->wpdb;

        do {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
            $rows = (array) $wpdb->get_results($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built only from fixed fragments and placeholders (see where()).
                "SELECT id, site_id, occurred_at, type, HEX(ip) AS ip_hex, username, user_id, user_agent, channel, context FROM %i WHERE {$where} AND (occurred_at < %s OR (occurred_at = %s AND id < %d)) ORDER BY occurred_at DESC, id DESC LIMIT %d",
                $this->table->name(),
                ...[...$args, $afterTime, $afterTime, $afterId, $batchSize]
            ), ARRAY_A);

            foreach ($rows as $row) {
                $afterTime = (string) $row['occurred_at'];
                $afterId = (int) $row['id'];
                $event = $this->toEvent($row);
                if ($event !== null) {
                    yield $event;
                }
            }
        } while (count($rows) === $batchSize);
    }

    public function findForPerson(DataSubject $person, int $page, int $perPage): EventPage
    {
        $page = max(1, $page);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        [$siteId, $userId, $byUsername, $first, $second] = $this->personArgs($person);
        $wpdb = $this->wpdb;

        $total = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE site_id = %d AND (user_id = %d OR (%d = 1 AND username IN (%s, %s) AND CAST(username AS BINARY) IN (CAST(%s AS BINARY), CAST(%s AS BINARY))))',
            $this->table->name(),
            $siteId,
            $userId,
            $byUsername,
            $first,
            $second,
            $first,
            $second
        ));

        $rows = $total === 0 ? [] : (array) $wpdb->get_results($wpdb->prepare(
            'SELECT id, site_id, occurred_at, type, HEX(ip) AS ip_hex, username, user_id, user_agent, channel, context FROM %i WHERE site_id = %d AND (user_id = %d OR (%d = 1 AND username IN (%s, %s) AND CAST(username AS BINARY) IN (CAST(%s AS BINARY), CAST(%s AS BINARY)))) ORDER BY occurred_at ASC, id ASC LIMIT %d OFFSET %d',
            $this->table->name(),
            $siteId,
            $userId,
            $byUsername,
            $first,
            $second,
            $first,
            $second,
            $perPage,
            ($page - 1) * $perPage
        ), ARRAY_A);

        return new EventPage(array_values(array_filter(array_map($this->toEvent(...), $rows))), $total, $page, $perPage);
    }

    public function eraseForPerson(DataSubject $person, int $limit): int
    {
        [$siteId, $userId, $byUsername, $first, $second] = $this->personArgs($person);
        $wpdb = $this->wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            'SELECT id, context FROM %i WHERE site_id = %d AND (user_id = %d OR (%d = 1 AND username IN (%s, %s) AND CAST(username AS BINARY) IN (CAST(%s AS BINARY), CAST(%s AS BINARY)))) ORDER BY occurred_at ASC, id ASC LIMIT %d',
            $this->table->name(),
            $siteId,
            $userId,
            $byUsername,
            $first,
            $second,
            $first,
            $second,
            max(0, $limit)
        ), ARRAY_A);

        $erased = 0;
        foreach ($rows as $row) {
            $context = json_decode((string) ($row['context'] ?? ''), true);
            $context = is_array($context) ? array_diff_key($context, array_flip(self::PERSONAL_CONTEXT_KEYS)) : [];
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE %i SET ip = '', username = '', user_id = NULL, user_agent = '', context = %s WHERE id = %d",
                $this->table->name(),
                (string) wp_json_encode((object) $context),
                (int) $row['id']
            ));
            if ($updated !== false) {
                $erased++;
            }
        }

        return $erased;
    }

    /**
     * The values for the person queries: their site, their account (0 for none: IDs start at 1),
     * and whether to match a username tried, with exactly two usernames (DataSubject holds the
     * email and the login name; one is repeated when there is only one). The plain IN uses the
     * index; the binary one makes the match exact.
     *
     * @return array{0: int, 1: int, 2: int, 3: string, 4: string}
     */
    private function personArgs(DataSubject $person): array
    {
        $usernames = array_slice($person->usernames, 0, 2);

        return [
            $person->siteId,
            $person->userId ?? 0,
            $usernames === [] ? 0 : 1,
            $usernames[0] ?? '',
            $usernames[1] ?? $usernames[0] ?? '',
        ];
    }

    public function countByType(int $from, ?int $siteId = null): array
    {
        $wpdb = $this->wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            'SELECT type, COUNT(*) AS n FROM %i WHERE occurred_at >= %s AND (%d = 0 OR site_id = %d) GROUP BY type',
            $this->table->name(),
            gmdate(self::DATETIME, max(0, $from)),
            $siteId ?? self::ALL_SITES,
            $siteId ?? self::ALL_SITES
        ), ARRAY_A);

        // Only types this version knows (a newer version's rows, after a downgrade, are left out).
        $counts = [];
        foreach ($rows as $row) {
            if (SecurityEventType::tryFrom((string) $row['type']) !== null) {
                $counts[(string) $row['type']] = (int) $row['n'];
            }
        }

        return $counts;
    }

    public function topIps(int $from, int $limit, ?int $siteId = null): array
    {
        [$failed, $blocked] = self::ATTACK_TYPES;
        $since = gmdate(self::DATETIME, max(0, $from));
        $site = $siteId ?? self::ALL_SITES;
        $wpdb = $this->wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT HEX(ip) AS ip_hex, COUNT(*) AS attempts, MIN(occurred_at) AS first_seen, MAX(occurred_at) AS last_seen, COUNT(DISTINCT NULLIF(username, '')) AS usernames FROM %i WHERE type IN (%s, %s) AND occurred_at >= %s AND (%d = 0 OR site_id = %d) AND ip <> '' GROUP BY ip ORDER BY attempts DESC, last_seen DESC, LENGTH(ip), ip LIMIT %d",
            $this->table->name(),
            $failed,
            $blocked,
            $since,
            $site,
            $site,
            max(0, $limit)
        ), ARRAY_A);

        // The most-tried usernames, one small query per listed IP (at most the top-list limit).
        $usernames = [];
        foreach ($rows as $row) {
            $usernames[(string) $row['ip_hex']] = array_map('strval', (array) $wpdb->get_col($wpdb->prepare(
                "SELECT username FROM %i WHERE ip = UNHEX(%s) AND type IN (%s, %s) AND occurred_at >= %s AND (%d = 0 OR site_id = %d) AND username <> '' GROUP BY username ORDER BY COUNT(*) DESC, username ASC LIMIT %d",
                $this->table->name(),
                (string) $row['ip_hex'],
                $failed,
                $blocked,
                $since,
                $site,
                $site,
                IpActivity::MAX_USERNAMES
            )));
        }

        return array_map(fn (array $row): IpActivity => new IpActivity(
            (string) inet_ntop((string) hex2bin((string) $row['ip_hex'])),
            (int) $row['attempts'],
            $this->toTime((string) $row['first_seen']),
            $this->toTime((string) $row['last_seen']),
            (int) $row['usernames'],
            $usernames[(string) $row['ip_hex']] ?? []
        ), $rows);
    }

    public function topUsernames(int $from, int $limit, ?int $siteId = null): array
    {
        [$failed, $blocked] = self::ATTACK_TYPES;
        $site = $siteId ?? self::ALL_SITES;
        $wpdb = $this->wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT username, COUNT(*) AS attempts, COUNT(DISTINCT NULLIF(ip, '')) AS ips, MAX(occurred_at) AS last_seen FROM %i WHERE type IN (%s, %s) AND occurred_at >= %s AND (%d = 0 OR site_id = %d) AND username <> '' GROUP BY username ORDER BY attempts DESC, last_seen DESC, username ASC LIMIT %d",
            $this->table->name(),
            $failed,
            $blocked,
            gmdate(self::DATETIME, max(0, $from)),
            $site,
            $site,
            max(0, $limit)
        ), ARRAY_A);

        return array_map(fn (array $row): UsernameActivity => new UsernameActivity(
            (string) $row['username'],
            (int) $row['attempts'],
            (int) $row['ips'],
            $this->toTime((string) $row['last_seen'])
        ), $rows);
    }

    private function toTime(string $datetime): int
    {
        return (int) strtotime($datetime . ' UTC');
    }

    /**
     * ORDER BY from fixed fragments only: EventSort has already reduced the column to a known one.
     */
    private function orderBy(EventSort $sort): string
    {
        $direction = $sort->ascending ? 'ASC' : 'DESC';
        if ($sort->column === 'time') {
            return "occurred_at {$direction}, id {$direction}";
        }

        $expression = sprintf(self::SORT_COLUMNS[$sort->column], $direction);

        return "{$expression} {$direction}, occurred_at DESC, id DESC";
    }

    /**
     * The WHERE clause is built only from fixed fragments and placeholders; values go in $args.
     *
     * @return array{0: string, 1: list<string|int>}
     */
    private function where(EventFilter $filter): array
    {
        $types = $filter->types !== [] ? $filter->types : SecurityEventType::cases();
        $clauses = ['type IN (' . implode(', ', array_fill(0, count($types), '%s')) . ')'];
        $args = array_map(static fn (SecurityEventType $type): string => $type->value, $types);

        if ($filter->ip !== null) {
            if ($filter->ip === '') {
                $clauses[] = '1 = 0';
            } else {
                $clauses[] = 'ip = UNHEX(%s)';
                $args[] = bin2hex((string) inet_pton($filter->ip));
            }
        }
        if ($filter->username !== null) {
            // The plain comparison uses the index; the binary one makes it exact.
            $clauses[] = 'username = %s AND CAST(username AS BINARY) = CAST(%s AS BINARY)';
            $args[] = $filter->username;
            $args[] = $filter->username;
        }
        if ($filter->ipRange !== null) {
            // Same length first, so an IPv4 range never matches IPv6 bytes that compare between.
            $clauses[] = 'LENGTH(ip) = %d AND ip BETWEEN UNHEX(%s) AND UNHEX(%s)';
            $args[] = strlen($filter->ipRange->firstPacked());
            $args[] = bin2hex($filter->ipRange->firstPacked());
            $args[] = bin2hex($filter->ipRange->lastPacked());
        }
        if ($filter->usernamePrefix !== null) {
            $clauses[] = 'username LIKE %s';
            $args[] = $this->wpdb->esc_like($filter->usernamePrefix) . '%';
        }
        if ($filter->channel !== null) {
            $clauses[] = 'channel = %s';
            $args[] = $filter->channel;
        }
        if ($filter->siteId !== null) {
            $clauses[] = 'site_id = %d';
            $args[] = $filter->siteId;
        }
        if ($filter->from !== null) {
            $clauses[] = 'occurred_at >= %s';
            $args[] = gmdate(self::DATETIME, max(0, $filter->from));
        }
        if ($filter->to !== null) {
            $clauses[] = 'occurred_at <= %s';
            $args[] = gmdate(self::DATETIME, max(0, $filter->to));
        }

        return [implode(' AND ', $clauses), $args];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toEvent(array $row): ?SecurityEvent
    {
        $type = SecurityEventType::tryFrom((string) ($row['type'] ?? ''));
        if ($type === null) {
            return null;
        }

        $ipHex = (string) ($row['ip_hex'] ?? '');
        $packed = $ipHex === '' ? false : hex2bin($ipHex);
        $context = json_decode((string) ($row['context'] ?? ''), true);

        return new SecurityEvent(
            $type,
            $this->toTime((string) $row['occurred_at']),
            $packed === false ? '' : (string) inet_ntop($packed),
            (string) ($row['username'] ?? ''),
            isset($row['user_id']) ? (int) $row['user_id'] : null,
            (string) ($row['user_agent'] ?? ''),
            (string) ($row['channel'] ?? ''),
            is_array($context) ? $context : [],
            (int) $row['id'],
            (int) ($row['site_id'] ?? 1)
        );
    }
}
