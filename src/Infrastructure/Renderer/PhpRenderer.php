<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Renderer;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\RendererInterface;
use RuntimeException;

final class PhpRenderer implements RendererInterface
{
    public function __construct(private readonly string $basePath)
    {
    }

    public function render(string $template, array $data = []): void
    {
        $path = rtrim($this->basePath, '/') . '/' . ltrim($template, '/');

        if (!is_file($path)) {
            throw new RuntimeException('Template not found.');
        }

        // Avoid polluting scope; make template vars available as $data + extracted vars.
        $vars = $data;
        unset($data);
        extract($vars, EXTR_SKIP);

        require $path;
    }
}
