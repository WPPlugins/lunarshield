<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\RateLimit;

defined('ABSPATH') || exit;

interface RateLimitStoreInterface
{
    /** @return array<string, mixed>|null */
    public function get(string $key): ?array;

    /** @param array<string, mixed> $value */
    public function set(string $key, array $value, int $ttlSeconds): bool;

    public function delete(string $key): bool;
}