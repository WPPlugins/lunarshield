<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Events;

defined('ABSPATH') || exit;

/**
 * The one flat, stable shape of a security event outside the plugin: exports now, and SIEM
 * formats or destinations later. Field names and meanings only change with SCHEMA_VERSION, so a
 * consumer can rely on them: `id` (unique per network, for de-duplication), `time` (ISO 8601 UTC),
 * `severity` (PSR-3 level), and `context` (the event's extra facts, never secrets).
 */
final class EventRecord
{
    public const SCHEMA_VERSION = 1;

    public const FIELDS = [
        'schema_version',
        'id',
        'site_id',
        'time',
        'type',
        'severity',
        'ip',
        'username',
        'user_id',
        'channel',
        'user_agent',
        'context',
    ];

    /**
     * @return array{schema_version: int, id: int|null, site_id: int, time: string, type: string, severity: string, ip: string, username: string, user_id: int|null, channel: string, user_agent: string, context: array<string, scalar|null>}
     */
    public static function fromEvent(SecurityEvent $event): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'id' => $event->id,
            'site_id' => $event->siteId,
            'time' => gmdate('Y-m-d\TH:i:s\Z', $event->occurredAt),
            'type' => $event->type->value,
            'severity' => $event->severity(),
            'ip' => $event->ip,
            'username' => $event->username,
            'user_id' => $event->userId,
            'channel' => $event->channel,
            'user_agent' => $event->userAgent,
            'context' => $event->context,
        ];
    }
}
