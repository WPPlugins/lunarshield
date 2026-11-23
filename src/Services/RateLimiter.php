<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Infrastructure\RateLimit\RateLimitStoreInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;

final class RateLimiter
{
    public function __construct(
        private readonly RateLimitStoreInterface $store,
        private readonly ClockInterface $clock
    ) {
    }

    public function isBlocked(string $key, int $maxAttempts, int $windowSeconds): bool
    {
        $state = $this->store->get($key);
        if ($state === null) {
            return false;
        }

        $now = $this->clock->now();
        $start = (int) ($state['start'] ?? 0);
        $count = (int) ($state['count'] ?? 0);

        // Expired window => not blocked
        if ($start <= 0 || ($now - $start) >= $windowSeconds) {
            return false;
        }

        return $count >= $maxAttempts;
    }

    /**
     * Record a failed attempt.
     *
     * Secure path: DO NOT reset on successful login (we never call a reset).
     */
    public function recordFailure(string $key, int $windowSeconds): void
    {
        $now = $this->clock->now();
        $state = $this->store->get($key);

        if ($state === null) {
            $this->store->set($key, ['start' => $now, 'count' => 1], $windowSeconds);
            return;
        }

        $start = (int) ($state['start'] ?? 0);
        $count = (int) ($state['count'] ?? 0);

        // If expired, restart window
        if ($start <= 0 || ($now - $start) >= $windowSeconds) {
            $this->store->set($key, ['start' => $now, 'count' => 1], $windowSeconds);
            return;
        }

        $count++;

        // Refresh TTL to remaining window (keeps transient alive exactly through the window)
        $remaining = max(1, $windowSeconds - ($now - $start));
        $this->store->set($key, ['start' => $start, 'count' => $count], $remaining);
    }

    /**
     * Forget a key's failures (an administrator unblocking an IP).
     */
    public function reset(string $key): void
    {
        $this->store->delete($key);
    }
}
