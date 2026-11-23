<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\ClientIp;

defined('ABSPATH') || exit;

/**
 * Cloudflare ranges downloaded by the opt-in weekly refresh, plus the outcome of the last attempt.
 */
interface CloudflareRangesStoreInterface
{
    /**
     * @return list<string> the last ranges that passed validation, or [] if none
     */
    public function cidrs(): array;

    /**
     * Unix time the stored ranges were downloaded, or 0 if never.
     */
    public function fetchedAt(): int;

    /**
     * Why the last refresh failed, or '' if it succeeded (or never ran).
     */
    public function lastError(): string;

    /**
     * @param list<string> $cidrs already validated
     */
    public function saveRanges(array $cidrs, int $fetchedAt): void;

    /**
     * Records a failed refresh without touching the stored ranges.
     */
    public function saveError(string $error): void;
}
