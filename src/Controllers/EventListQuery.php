<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Events\EventFilter;
use MoonBaseOneIT\LunarShield\Application\Events\EventSort;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEventType;
use MoonBaseOneIT\LunarShield\Services\ClientIp\IpRange;

/**
 * The Reports page's view of the events, read from request values the controller has already
 * sanitized: the range, the search box (an IP, a CIDR range, or else usernames starting with the
 * text), type, channel, dates (YYYY-MM-DD in the site's time zone, the last day included), sort and
 * page. Unknown values are ignored. The page and the export both use it, so an export always
 * matches the list.
 */
final class EventListQuery
{
    /** Range key => seconds. Ranges longer than the retention period aren't offered. */
    public const RANGES = ['24h' => 86400, '7d' => 604800, '30d' => 2592000];
    public const DEFAULT_RANGE = '7d';
    public const KEYS = ['range', 'type', 'channel', 's', 'date_from', 'date_to', 'orderby', 'order', 'paged'];

    /**
     * @param list<string> $ranges the ranges offered
     * @param array<string, string> $filters the values to show back in the form
     */
    private function __construct(
        public readonly string $range,
        public readonly array $ranges,
        public readonly int $rangeFrom,
        public readonly EventFilter $filter,
        public readonly EventSort $sort,
        public readonly int $page,
        public readonly array $filters
    ) {
    }

    /**
     * @param array<string, string> $input sanitized request values, by KEYS
     */
    public static function fromInput(array $input, int $now, \DateTimeZone $timezone, int $retentionDays, int $siteId): self
    {
        $value = static fn (string $key): string => (string) ($input[$key] ?? '');

        $ranges = self::availableRanges($retentionDays);
        $range = in_array($value('range'), $ranges, true) ? $value('range') : (in_array(self::DEFAULT_RANGE, $ranges, true) ? self::DEFAULT_RANGE : $ranges[0]);
        $rangeFrom = $now - self::RANGES[$range];

        $type = SecurityEventType::tryFrom($value('type'));
        $channel = in_array($value('channel'), SecurityEvent::CHANNELS, true) ? $value('channel') : null;

        $search = trim($value('s'));
        $ip = null;
        $ipRange = null;
        $usernamePrefix = null;
        if ($search !== '') {
            if (IpRange::normalize($search) !== null) {
                $ip = $search;
            } elseif (str_contains($search, '/') && ($parsed = IpRange::fromString($search)) !== null) {
                $ipRange = $parsed;
            } else {
                $usernamePrefix = mb_substr($search, 0, SecurityEvent::MAX_USERNAME_LENGTH);
            }
        }

        $dateFrom = self::date($value('date_from'), $timezone);
        $dateTo = self::date($value('date_to'), $timezone);
        $sort = new EventSort($value('orderby'), $value('order') === 'asc');

        $filter = new EventFilter(
            $type !== null ? [$type] : [],
            $ip,
            null,
            $dateFrom?->getTimestamp() ?? $rangeFrom,
            $dateTo !== null ? $dateTo->modify('+1 day')->getTimestamp() - 1 : null,
            $siteId,
            $channel,
            $ipRange,
            $usernamePrefix
        );

        return new self($range, $ranges, $rangeFrom, $filter, $sort, max(1, (int) $value('paged')), [
            'type' => $type?->value ?? '',
            'channel' => $channel ?? '',
            's' => $search,
            'date_from' => $dateFrom?->format('Y-m-d') ?? '',
            'date_to' => $dateTo?->format('Y-m-d') ?? '',
            'orderby' => $sort->column,
            'order' => $sort->ascending ? 'asc' : 'desc',
        ]);
    }

    /**
     * @return list<string>
     */
    public static function availableRanges(int $retentionDays): array
    {
        $kept = $retentionDays * 86400;

        return array_values(array_filter(
            array_keys(self::RANGES),
            static fn (string $key): bool => $key === '24h' || self::RANGES[$key] <= $kept
        ));
    }

    /** Midnight at the start of a YYYY-MM-DD day in the site's time zone, or null if it isn't a real day. */
    private static function date(string $value, \DateTimeZone $timezone): ?\DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
