<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Infrastructure\Contracts\FileSystemInterface;

final class UploadsPhpExecutionDisabler
{
    private const HT_START = "# BEGIN LunarShield";
    private const HT_END   = "# END LunarShield";

    public function __construct(private readonly FileSystemInterface $fs)
    {
    }

    public function apply(string $uploadsDir): bool
    {
        $ok = true;

        $ok = $this->ensureIndexPhp($uploadsDir) && $ok;
        $ok = $this->ensureHtaccess($uploadsDir) && $ok;
        $ok = $this->ensureWebConfig($uploadsDir) && $ok;

        return $ok;
    }

    public function remove(string $uploadsDir): bool
    {
        $ok = true;

        $ok = $this->removeHtaccessBlock($uploadsDir) && $ok;
        $ok = $this->removeWebConfigBlock($uploadsDir) && $ok;

        // Do not delete index.php automatically (harmless and may be used by others)
        return $ok;
    }

    private function ensureIndexPhp(string $uploadsDir): bool
    {
        $path = rtrim($uploadsDir, '/') . '/index.php';

        if ($this->fs->fileExists($path)) {
            return true;
        }

        if (!$this->fs->isWritable($path)) {
            return false;
        }

        return $this->fs->writeFile($path, "<?php\n// Silence is golden.\n");
    }

    private function ensureHtaccess(string $uploadsDir): bool
    {
        $path = rtrim($uploadsDir, '/') . '/.htaccess';

        if (!$this->fs->isWritable($path)) {
            return false;
        }

        $existing = $this->fs->fileExists($path) ? $this->fs->readFile($path) : '';

        if (str_contains($existing, self::HT_START) && str_contains($existing, self::HT_END)) {
            return true;
        }

        $block = $this->htaccessBlock();
        $contents = $existing;

        if ($contents !== '' && !str_ends_with($contents, "\n")) {
            $contents .= "\n";
        }

        $contents .= $block;

        return $this->fs->writeFile($path, $contents);
    }

    private function removeHtaccessBlock(string $uploadsDir): bool
    {
        $path = rtrim($uploadsDir, '/') . '/.htaccess';

        if (!$this->fs->fileExists($path)) {
            return true;
        }

        $existing = $this->fs->readFile($path);
        if (!$this->fs->isWritable($path)) {
            // Fine only if none of our rules are left in it.
            return !str_contains($existing, self::HT_START);
        }

        $pattern = '/' . preg_quote(self::HT_START, '/') . '.*?' . preg_quote(self::HT_END, '/') . '\s*/s';

        $updated = preg_replace($pattern, '', $existing);
        if (!is_string($updated) || $updated === $existing) {
            return true;
        }

        return $this->fs->writeFile($path, rtrim($updated) . "\n");
    }

    private function ensureWebConfig(string $uploadsDir): bool
    {
        $path = rtrim($uploadsDir, '/') . '/web.config';

        if (!$this->fs->isWritable($path)) {
            return false;
        }

        $existing = $this->fs->fileExists($path) ? $this->fs->readFile($path) : '';

        if (str_contains($existing, '<!-- BEGIN LunarShield -->') && str_contains($existing, '<!-- END LunarShield -->')) {
            return true;
        }

        $block = $this->webConfigBlock();

        if ($existing === '') {
            $existing = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n  </system.webServer>\n</configuration>\n";
        }

        if (str_contains($existing, '</system.webServer>')) {
            $updated = str_replace('</system.webServer>', $block . "\n  </system.webServer>", $existing);
            return $this->fs->writeFile($path, $updated);
        }

        return $this->fs->writeFile($path, rtrim($existing) . "\n" . $block . "\n");
    }

    private function removeWebConfigBlock(string $uploadsDir): bool
    {
        $path = rtrim($uploadsDir, '/') . '/web.config';

        if (!$this->fs->fileExists($path)) {
            return true;
        }

        $existing = $this->fs->readFile($path);
        if (!$this->fs->isWritable($path)) {
            return !str_contains($existing, '<!-- BEGIN LunarShield -->');
        }

        $updated = preg_replace('/\s*<!-- BEGIN LunarShield -->.*?<!-- END LunarShield -->\s*/s', "\n", $existing);

        if (!is_string($updated) || $updated === $existing) {
            return true;
        }

        return $this->fs->writeFile($path, rtrim($updated) . "\n");
    }

    private function htaccessBlock(): string
    {
        return self::HT_START . "\n"
            . "<FilesMatch \"\\.(php|phtml|phar)$\">\n"
            . "  Require all denied\n"
            . "</FilesMatch>\n"
            . "<IfModule mod_php.c>\n"
            . "  php_flag engine off\n"
            . "</IfModule>\n"
            . self::HT_END . "\n";
    }

    private function webConfigBlock(): string
    {
        return "  <!-- BEGIN LunarShield -->\n"
            . "  <security>\n"
            . "    <requestFiltering>\n"
            . "      <fileExtensions>\n"
            . "        <add fileExtension=\".php\" allowed=\"false\" />\n"
            . "        <add fileExtension=\".phtml\" allowed=\"false\" />\n"
            . "        <add fileExtension=\".phar\" allowed=\"false\" />\n"
            . "      </fileExtensions>\n"
            . "    </requestFiltering>\n"
            . "  </security>\n"
            . "  <!-- END LunarShield -->";
    }
}
