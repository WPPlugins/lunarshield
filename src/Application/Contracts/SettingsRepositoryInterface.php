<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

interface SettingsRepositoryInterface
{
    /** @return array<string, mixed> */
    public function getAll(): array;

    /** @return mixed */
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    /** @param array<string, mixed> $settings */
    public function replace(array $settings): void;

    public function ensureDefaults(): void;
}
