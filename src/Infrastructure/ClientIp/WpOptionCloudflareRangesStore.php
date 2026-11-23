<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\ClientIp;

defined('ABSPATH') || exit;

/**
 * Keeps the downloaded ranges in one option. It is autoloaded because, with "Trust Cloudflare"
 * and the weekly refresh on, every login reads it.
 */
final class WpOptionCloudflareRangesStore implements CloudflareRangesStoreInterface
{
    public const OPTION = 'lunarshield_cf_ranges';

    public function cidrs(): array
    {
        $cidrs = $this->read()['cidrs'] ?? [];

        return is_array($cidrs) ? array_values(array_filter($cidrs, 'is_string')) : [];
    }

    public function fetchedAt(): int
    {
        $fetchedAt = $this->read()['fetched_at'] ?? 0;

        return is_numeric($fetchedAt) ? (int) $fetchedAt : 0;
    }

    public function lastError(): string
    {
        $error = $this->read()['last_error'] ?? '';

        return is_string($error) ? $error : '';
    }

    public function saveRanges(array $cidrs, int $fetchedAt): void
    {
        $this->write(['cidrs' => array_values($cidrs), 'fetched_at' => $fetchedAt, 'last_error' => '']);
    }

    public function saveError(string $error): void
    {
        $this->write(['cidrs' => $this->cidrs(), 'fetched_at' => $this->fetchedAt(), 'last_error' => $error]);
    }

    /**
     * @return array<mixed>
     */
    private function read(): array
    {
        $value = get_option(self::OPTION, []);

        return is_array($value) ? $value : [];
    }

    /**
     * @param array{cidrs: list<string>, fetched_at: int, last_error: string} $value
     */
    private function write(array $value): void
    {
        update_option(self::OPTION, $value, true);
    }
}
