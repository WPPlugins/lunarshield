<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Logging;

defined('ABSPATH') || exit;

interface ErrorLogWriterInterface
{
    public function write(string $message): void;
}