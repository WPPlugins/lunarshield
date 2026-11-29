<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Export;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventStreamInterface;
use MoonBaseOneIT\LunarShield\Application\Events\EventFilter;
use MoonBaseOneIT\LunarShield\Application\Events\EventRecord;

/**
 * Writes every event matching a filter, newest first, to a stream in a format, one batch at a
 * time, and returns how many it wrote.
 */
final class EventExporter
{
    public const BATCH_SIZE = 1000;

    public function __construct(private readonly EventStreamInterface $events)
    {
    }

    /**
     * @param resource $stream
     */
    public function export(EventFilter $filter, ExportFormatInterface $format, $stream): int
    {
        $rows = 0;
        $format->begin($stream);
        foreach ($this->events->each($filter, self::BATCH_SIZE) as $event) {
            $format->write($stream, EventRecord::fromEvent($event), $rows === 0);
            $rows++;
        }
        $format->end($stream);

        return $rows;
    }
}
