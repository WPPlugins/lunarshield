<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\RateLimit;

defined('ABSPATH') || exit;

final class TransientRateLimitStore implements RateLimitStoreInterface
{
    private const DEFAULT_MAX_INDEXED_KEYS = 2000;
    private const INDEX_OPTION = 'lunarshield_rl_keys';
    private const KEY_PREFIX = 'lunarshield_rl_';

    public function __construct(
        private readonly int $maxIndexedKeys = self::DEFAULT_MAX_INDEXED_KEYS
    ) {
    }

    public function get(string $key): ?array
    {
        $val = get_transient($key);

        return is_array($val) ? $val : null;
    }

    public function set(string $key, array $value, int $ttlSeconds): bool
    {
        $stored = set_transient($key, $value, $ttlSeconds);
        if ($stored) {
            $this->addIndexedKey($key);
        }

        return $stored;
    }

    public function delete(string $key): bool
    {
        $deleted = delete_transient($key);
        $this->removeIndexedKey($key);

        return $deleted;
    }

    private function addIndexedKey(string $key): void
    {
        if (!$this->isManagedKey($key)) {
            return;
        }

        $index = $this->getIndexedKeyIndex();
        if (isset($index[$key])) {
            return;
        }

        $index[$key] = time();

        if ($this->maxIndexedKeys > 0 && count($index) > $this->maxIndexedKeys) {
            $index = $this->evictOldestIndexedKeys($index);
        }

        update_option(self::INDEX_OPTION, $index, false);
    }

    private function removeIndexedKey(string $key): void
    {
        if (!$this->isManagedKey($key)) {
            return;
        }

        $index = $this->getIndexedKeyIndex();
        if ($index === [] || !isset($index[$key])) {
            return;
        }

        unset($index[$key]);
        if ($index === []) {
            delete_option(self::INDEX_OPTION);
            return;
        }

        update_option(self::INDEX_OPTION, $index, false);
    }

    /**
     * @return array<string, int>
     */
    private function getIndexedKeyIndex(): array
    {
        $raw = get_option(self::INDEX_OPTION, []);
        if (!is_array($raw)) {
            return [];
        }

        $index = [];

        foreach ($raw as $indexKey => $indexValue) {
            if (!is_string($indexKey) || !$this->isManagedKey($indexKey)) {
                continue;
            }

            $timestamp = is_int($indexValue) ? $indexValue : (is_numeric($indexValue) ? (int) $indexValue : 0);
            $index[$indexKey] = $timestamp;
        }

        return $index;
    }

    /**
     * @param array<string, int> $index
     * @return array<string, int>
     */
    private function evictOldestIndexedKeys(array $index): array
    {
        asort($index, SORT_NUMERIC);

        while (count($index) > $this->maxIndexedKeys) {
            $evictedKey = array_key_first($index);
            if (!is_string($evictedKey)) {
                break;
            }

            unset($index[$evictedKey]);
            delete_transient($evictedKey);
        }

        return $index;
    }

    private function isManagedKey(string $key): bool
    {
        return str_starts_with($key, self::KEY_PREFIX);
    }
}
