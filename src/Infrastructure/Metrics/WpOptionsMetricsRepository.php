<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Metrics;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\MetricsRepositoryInterface;

final class WpOptionsMetricsRepository implements MetricsRepositoryInterface
{
    public const OPTION_KEY = 'lunarshield_metrics';

    public function getAll(): array
    {
        $value = get_option(self::OPTION_KEY, []);

        return is_array($value) ? $value : [];
    }

    public function increment(string $key, int $by = 1): void
    {
        if ($by === 0 || $key === '') {
            return;
        }

        $metrics = $this->getAll();

        $segments = array_values(array_filter(explode('.', $key), static fn ($s): bool => $s !== ''));
        if ($segments === []) {
            return;
        }

        $ref = &$metrics;

        // Walk to the parent container
        for ($i = 0; $i < count($segments) - 1; $i++) {
            $segment = $segments[$i];

            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }

            $ref = &$ref[$segment];
        }

        $leaf = $segments[count($segments) - 1];

        if (!isset($ref[$leaf]) || !is_int($ref[$leaf])) {
            $ref[$leaf] = 0;
        }

        $ref[$leaf] += $by;

        update_option(self::OPTION_KEY, $metrics, false);
    }

    public function setLastEventAt(int $timestamp): void
    {
        $metrics = $this->getAll();
        $metrics['last_event_at'] = $timestamp;

        update_option(self::OPTION_KEY, $metrics, false);
    }

    public function reset(): void
    {
        update_option(self::OPTION_KEY, [], false);
    }
}