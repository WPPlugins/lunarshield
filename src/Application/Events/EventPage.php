<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Events;

defined('ABSPATH') || exit;

final class EventPage
{
    /**
     * @param list<SecurityEvent> $events
     */
    public function __construct(
        public readonly array $events,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage
    ) {
    }

    public function totalPages(): int
    {
        return $this->total === 0 ? 0 : (int) ceil($this->total / max(1, $this->perPage));
    }
}
