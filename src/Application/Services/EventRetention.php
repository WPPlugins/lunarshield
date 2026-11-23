<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Services;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventStoreInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;

/**
 * The daily clean-up: deletes events older than the retention setting, then the oldest events
 * beyond a hard row cap (a safety net during a large attack). Works in batches and stops after
 * MAX_BATCHES_PER_RUN, so a backlog is cleared over several runs instead of one long request.
 */
final class EventRetention
{
    public const SETTING = 'event_retention_days';
    public const DEFAULT_DAYS = 30;
    public const MIN_DAYS = 1;
    public const MAX_DAYS = 365;
    public const DEFAULT_MAX_ROWS = 500_000;
    public const BATCH_SIZE = 5000;
    public const MAX_BATCHES_PER_RUN = 10;

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly EventStoreInterface $events,
        private readonly ClockInterface $clock,
        private readonly RequestContextInterface $site,
        private readonly int $maxRows = self::DEFAULT_MAX_ROWS,
        private readonly int $batchSize = self::BATCH_SIZE
    ) {
    }

    public static function clampDays(mixed $days): int
    {
        if (!is_numeric($days)) {
            return self::DEFAULT_DAYS;
        }

        return max(self::MIN_DAYS, min(self::MAX_DAYS, (int) $days));
    }

    /**
     * @return int number of events deleted
     */
    public function purge(): int
    {
        $cutoff = $this->clock->now() - self::clampDays($this->settings->get(self::SETTING, self::DEFAULT_DAYS)) * 86400;
        // One table serves the whole network; each site's job only touches its own rows.
        $siteId = $this->site->siteId();
        $deleted = 0;
        $batches = 0;

        while ($batches < self::MAX_BATCHES_PER_RUN) {
            $batches++;
            $count = $this->events->purgeOlderThan($cutoff, $this->batchSize, $siteId);
            $deleted += $count;
            if ($count < $this->batchSize) {
                break;
            }
        }

        while ($batches < self::MAX_BATCHES_PER_RUN) {
            $batches++;
            $count = $this->events->purgeOldestBeyond($this->maxRows, $this->batchSize, $siteId);
            $deleted += $count;
            if ($count < $this->batchSize) {
                break;
            }
        }

        return $deleted;
    }
}
