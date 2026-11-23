<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Events;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventQueryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStatsInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStoreInterface;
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
final class WpdbEventRepository implements EventStoreInterface, EventQueryInterface, EventStatsInterface, PersonalDataEventsInterface
{
    private const DATETIME = 'Y-m-d H:i:s';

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
        [$site, $siteArgs] = $this->siteClause($siteId);
        $wpdb = $this->wpdb;

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        return (int) $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $site is a fixed fragment from siteClause().
            "DELETE FROM %i WHERE occurred_at < %s{$site} ORDER BY occurred_at, id LIMIT %d",
            $this->table->name(),
            gmdate(self::DATETIME, max(0, $cutoff)),
            ...[...$siteArgs, max(0, $limit)]
        ));
    }

    public function purgeOldestBeyond(int $maxRows, int $limit, ?int $siteId = null): int
    {
        $excess = min(max(0, $limit), $this->count($siteId) - max(0, $maxRows));
        if ($excess <= 0) {
            return 0;
        }

        [$site, $siteArgs] = $this->siteClause($siteId);
        $wpdb = $this->wpdb;
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $site is a fixed fragment from siteClause().
            "SELECT id FROM %i WHERE 1 = 1{$site} ORDER BY occurred_at, id LIMIT %d",
            $this->table->name(),
            ...[...$siteArgs, $excess]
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
        [$site, $siteArgs] = $this->siteClause($siteId);
        $wpdb = $this->wpdb;

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        return (int) $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $site is a fixed fragment from siteClause().
            "SELECT COUNT(*) FROM %i WHERE 1 = 1{$site}",
            $this->table->name(),
            ...$siteArgs
        ));
    }

    /**
     * " AND site_id = %d" for one site, nothing for every site.
     *
     * @return array{0: string, 1: list<int>}
     */
    private function siteClause(?int $siteId): array
    {
        return $siteId === null ? ['', []] : [' AND site_id = %d', [$siteId]];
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

    public function findForPerson(DataSubject $person, int $page, int $perPage): EventPage
    {
        $page = max(1, $page);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        [$where, $args] = $this->personWhere($person);
        $wpdb = $this->wpdb;

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        $total = (int) $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built only from fixed fragments and placeholders (see personWhere()).
            "SELECT COUNT(*) FROM %i WHERE {$where}",
            $this->table->name(),
            ...$args
        ));

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        $rows = $total === 0 ? [] : (array) $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built only from fixed fragments and placeholders (see personWhere()).
            "SELECT id, site_id, occurred_at, type, HEX(ip) AS ip_hex, username, user_id, user_agent, channel, context FROM %i WHERE {$where} ORDER BY occurred_at ASC, id ASC LIMIT %d OFFSET %d",
            $this->table->name(),
            ...[...$args, $perPage, ($page - 1) * $perPage]
        ), ARRAY_A);

        return new EventPage(array_values(array_filter(array_map($this->toEvent(...), $rows))), $total, $page, $perPage);
    }

    public function eraseForPerson(DataSubject $person, int $limit): int
    {
        [$where, $args] = $this->personWhere($person);
        $wpdb = $this->wpdb;
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built only from fixed fragments and placeholders (see personWhere()).
            "SELECT id, context FROM %i WHERE {$where} ORDER BY occurred_at ASC, id ASC LIMIT %d",
            $this->table->name(),
            ...[...$args, max(0, $limit)]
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
     * The person's events on their site: their account, or a username tried that is exactly one
     * of theirs (the plain IN uses the index; the binary one makes it exact). Fixed fragments and
     * placeholders only.
     *
     * @return array{0: string, 1: list<string|int>}
     */
    private function personWhere(DataSubject $person): array
    {
        $types = SecurityEventType::cases();
        $args = array_map(static fn (SecurityEventType $type): string => $type->value, $types);
        $where = 'type IN (' . implode(', ', array_fill(0, count($types), '%s')) . ') AND site_id = %d AND (user_id = %d';
        $args[] = $person->siteId;
        $args[] = $person->userId ?? 0;

        if ($person->usernames !== []) {
            $list = implode(', ', array_fill(0, count($person->usernames), '%s'));
            $binary = implode(', ', array_fill(0, count($person->usernames), 'CAST(%s AS BINARY)'));
            $where .= " OR (username IN ({$list}) AND CAST(username AS BINARY) IN ({$binary}))";
            array_push($args, ...$person->usernames, ...$person->usernames);
        }

        return [$where . ')', $args];
    }

    public function countByType(int $from, ?int $siteId = null): array
    {
        [$where, $args] = $this->where(new EventFilter(from: $from, siteId: $siteId));
        $wpdb = $this->wpdb;
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built only from fixed fragments and placeholders (see where()).
            "SELECT type, COUNT(*) AS n FROM %i WHERE {$where} GROUP BY type",
            $this->table->name(),
            ...$args
        ), ARRAY_A);

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['type']] = (int) $row['n'];
        }

        return $counts;
    }

    public function topIps(int $from, int $limit, ?int $siteId = null): array
    {
        [$where, $args] = $this->attacksSince($from, $siteId);
        $wpdb = $this->wpdb;
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built only from fixed fragments and placeholders (see where()).
            "SELECT HEX(ip) AS ip_hex, COUNT(*) AS attempts, MIN(occurred_at) AS first_seen, MAX(occurred_at) AS last_seen, COUNT(DISTINCT NULLIF(username, '')) AS usernames FROM %i WHERE {$where} AND ip <> '' GROUP BY ip ORDER BY attempts DESC, last_seen DESC, LENGTH(ip), ip LIMIT %d",
            $this->table->name(),
            ...[...$args, max(0, $limit)]
        ), ARRAY_A);
        if ($rows === []) {
            return [];
        }

        $hexes = array_map(static fn (array $row): string => (string) $row['ip_hex'], $rows);
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        $tried = (array) $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built only from fixed fragments and placeholders; the IN list is placeholders.
            "SELECT HEX(ip) AS ip_hex, username, COUNT(*) AS n FROM %i WHERE {$where} AND username <> '' AND ip IN (" . implode(', ', array_fill(0, count($hexes), 'UNHEX(%s)')) . ') GROUP BY ip, username ORDER BY n DESC, username ASC',
            $this->table->name(),
            ...[...$args, ...$hexes]
        ), ARRAY_A);

        $usernames = [];
        foreach ($tried as $row) {
            $hex = (string) $row['ip_hex'];
            if (count($usernames[$hex] ?? []) < IpActivity::MAX_USERNAMES) {
                $usernames[$hex][] = (string) $row['username'];
            }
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
        [$where, $args] = $this->attacksSince($from, $siteId);
        $wpdb = $this->wpdb;
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- built only from fixed fragments and placeholders, every value passed to prepare(); the scanner can't follow a built string or spread arguments.
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built only from fixed fragments and placeholders (see where()).
            "SELECT username, COUNT(*) AS attempts, COUNT(DISTINCT NULLIF(ip, '')) AS ips, MAX(occurred_at) AS last_seen FROM %i WHERE {$where} AND username <> '' GROUP BY username ORDER BY attempts DESC, last_seen DESC, username ASC LIMIT %d",
            $this->table->name(),
            ...[...$args, max(0, $limit)]
        ), ARRAY_A);

        return array_map(fn (array $row): UsernameActivity => new UsernameActivity(
            (string) $row['username'],
            (int) $row['attempts'],
            (int) $row['ips'],
            $this->toTime((string) $row['last_seen'])
        ), $rows);
    }

    /**
     * @return array{0: string, 1: list<string|int>}
     */
    private function attacksSince(int $from, ?int $siteId): array
    {
        $types = array_map(static fn (string $type): SecurityEventType => SecurityEventType::from($type), self::ATTACK_TYPES);

        return $this->where(new EventFilter($types, from: $from, siteId: $siteId));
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
