<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Events\EventFilter;
use MoonBaseOneIT\LunarShield\Application\Events\EventPage;
use MoonBaseOneIT\LunarShield\Application\Events\EventSort;

interface EventQueryInterface
{
    public const MAX_PER_PAGE = 500;

    /**
     * Matching events, newest first unless $sort says otherwise. $page starts at 1; $perPage is
     * clamped to 1..MAX_PER_PAGE.
     */
    public function find(EventFilter $filter, int $page = 1, int $perPage = 50, ?EventSort $sort = null): EventPage;
}
