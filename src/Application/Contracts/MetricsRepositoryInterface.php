<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

interface MetricsRepositoryInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getAll(): array;

    public function increment(string $path, int $by = 1): void;

    public function setLastEventAt(int $timestamp): void;

    public function reset(): void;
}