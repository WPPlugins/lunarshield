<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\FileSystem;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Infrastructure\Contracts\FileSystemInterface;

final class LocalFileSystem implements FileSystemInterface
{
    private ?\WP_Filesystem_Direct $filesystem = null;

    private function filesystem(): ?\WP_Filesystem_Direct
    {
        if ($this->filesystem instanceof \WP_Filesystem_Direct) {
            return $this->filesystem;
        }

        $basePath = ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        $directPath = ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

        if (!class_exists(\WP_Filesystem_Base::class) && file_exists($basePath)) {
            require_once $basePath;
        }

        if (!class_exists(\WP_Filesystem_Direct::class) && file_exists($directPath)) {
            require_once $directPath;
        }

        if (!class_exists(\WP_Filesystem_Direct::class)) {
            return null;
        }

        $this->filesystem = new \WP_Filesystem_Direct(false);
        return $this->filesystem;
    }

    public function fileExists(string $path): bool
    {
        $filesystem = $this->filesystem();
        if (!$filesystem instanceof \WP_Filesystem_Direct) {
            return false;
        }

        return $filesystem->exists($path);
    }

    public function isWritable(string $path): bool
    {
        $filesystem = $this->filesystem();
        if (!$filesystem instanceof \WP_Filesystem_Direct) {
            return false;
        }

        $target = $filesystem->exists($path) ? $path : dirname($path);
        return $filesystem->is_writable($target);
    }

    public function readFile(string $path): string
    {
        $filesystem = $this->filesystem();
        if (!$filesystem instanceof \WP_Filesystem_Direct) {
            return '';
        }

        $contents = $filesystem->get_contents($path);
        return is_string($contents) ? $contents : '';
    }

    public function writeFile(string $path, string $contents): bool
    {
        $filesystem = $this->filesystem();
        if (!$filesystem instanceof \WP_Filesystem_Direct) {
            return false;
        }

        return (bool) $filesystem->put_contents($path, $contents, $this->fileMode());
    }

    /**
     * FS_CHMOD_FILE is only defined once WP_Filesystem() has run. Passing a falsy
     * mode makes WP_Filesystem_Direct::chmod() read the constant anyway and fatal,
     * so mirror core's default (wp-admin/includes/file.php) when it is missing.
     */
    private function fileMode(): int
    {
        if (defined('FS_CHMOD_FILE')) {
            return (int) FS_CHMOD_FILE;
        }

        $indexPerms = @fileperms(ABSPATH . 'index.php');

        return ($indexPerms !== false ? ($indexPerms & 0777) : 0644) | 0644;
    }

    public function deleteFile(string $path): bool
    {
        $filesystem = $this->filesystem();
        if (!$filesystem instanceof \WP_Filesystem_Direct) {
            return false;
        }

        if (!$filesystem->exists($path)) {
            return true;
        }

        return (bool) $filesystem->delete($path, false, 'f');
    }
}
