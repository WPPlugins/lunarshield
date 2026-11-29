<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;

/**
 * Reads a site's stored events in the order they were stored (by ID), for queues that forward
 * them elsewhere (remote syslog). A queue remembers the last ID it sent and asks for what came
 * after it.
 */
interface EventOutboxInterface
{
    /**
     * The ID of the site's newest event, or 0 when it has none.
     */
    public function latestId(int $siteId): int;

    /**
     * Up to $limit of the site's events with an ID above $afterId, oldest ID first. `lastId` is
     * the highest ID read (rows that can no longer be read as events are skipped but still
     * counted), so the next batch starts after it; it is $afterId when nothing was read.
     *
     * @return array{events: list<SecurityEvent>, lastId: int}
     */
    public function after(int $afterId, int $siteId, int $limit): array;

    /**
     * How many of the site's events have an ID above $afterId.
     */
    public function countAfter(int $afterId, int $siteId): int;
}
