<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;

/**
 * Where security events are kept. Insert-only apart from retention, so concurrent requests
 * never overwrite each other.
 */
interface EventStoreInterface
{
    /**
     * May throw when storage fails; callers go through the dispatcher, which contains it.
     */
    public function record(SecurityEvent $event): void;

    /**
     * Deletes at most $limit events that occurred before $cutoff (Unix time), on one site or,
     * with a null $siteId, on every site.
     *
     * @return int number of events deleted
     */
    public function purgeOlderThan(int $cutoff, int $limit, ?int $siteId = null): int;

    /**
     * Deletes at most $limit of the oldest events so that no more than $maxRows remain, counting
     * one site or, with a null $siteId, every site.
     *
     * @return int number of events deleted
     */
    public function purgeOldestBeyond(int $maxRows, int $limit, ?int $siteId = null): int;

    /** Events on one site, or on every site with a null $siteId. */
    public function count(?int $siteId = null): int;
}
