<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Events\EventFilter;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;

/**
 * Every event matching a filter, newest first, read in batches so any number fits in memory
 * (exports now; a SIEM backfill or scheduled export later). Batches continue after the last row
 * read (by time, then ID), not by offset, so they stay fast deep into the table and never repeat
 * or skip a row. Set the filter's `to` to the moment the read starts, so events that arrive while
 * it runs are left out.
 */
interface EventStreamInterface
{
    /**
     * @return iterable<SecurityEvent>
     */
    public function each(EventFilter $filter, int $batchSize = 1000): iterable;
}
