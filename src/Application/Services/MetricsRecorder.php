<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Services;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\MetricsRepositoryInterface;

final class MetricsRecorder
{
    public const TRANSIENT_OVERVIEW = 'lunarshield_report_overview_v1';

    public function __construct(private readonly MetricsRepositoryInterface $metrics)
    {
    }

    public function record(string $metricKey, int $by = 1): void
    {
        if ($metricKey === '' || $by === 0) {
            return;
        }

        $this->metrics->increment($metricKey, $by);
        $this->metrics->setLastEventAt(time());

        // Keep Reports UI fresh
        delete_transient(self::TRANSIENT_OVERVIEW);
    }
}