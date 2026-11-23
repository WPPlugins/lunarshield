<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Events;

defined('ABSPATH') || exit;

/**
 * The order of a list of events: one of COLUMNS, ascending or descending. Events with equal
 * values are always newest first. An unknown column falls back to the default (newest first),
 * so a value from a URL can never reach a query unchecked.
 */
final class EventSort
{
    public const COLUMNS = ['time', 'type', 'ip', 'username', 'channel'];

    public readonly string $column;
    public readonly bool $ascending;

    public function __construct(string $column = 'time', bool $ascending = false)
    {
        $known = in_array($column, self::COLUMNS, true);
        $this->column = $known ? $column : 'time';
        $this->ascending = $known && $ascending;
    }

    public function isDefault(): bool
    {
        return $this->column === 'time' && !$this->ascending;
    }
}
