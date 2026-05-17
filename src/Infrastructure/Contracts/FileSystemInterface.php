<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Contracts;

defined('ABSPATH') || exit;

interface FileSystemInterface
{
    public function fileExists(string $path): bool;

    public function isWritable(string $path): bool;

    public function readFile(string $path): string;

    public function writeFile(string $path, string $contents): bool;

    public function deleteFile(string $path): bool;
}
