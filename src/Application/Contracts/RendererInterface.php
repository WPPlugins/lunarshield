<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

interface RendererInterface
{
    /**
     * Render and immediately output.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): void;
}
