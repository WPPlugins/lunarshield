<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Http;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\DownloadInterface;

/**
 * Sends download headers (never cached, never sniffed as another type) and streams the body
 * straight to the response, the way core's own export does.
 */
final class WpDownload implements DownloadInterface
{
    public function start(string $filename, string $mediaType)
    {
        if (!headers_sent()) {
            nocache_headers();
            header('Content-Type: ' . $mediaType);
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('X-Content-Type-Options: nosniff');
        }

        $stream = fopen('php://output', 'w'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the HTTP response body, not a file.
        if ($stream === false) {
            throw new \RuntimeException('Could not open the response for writing.');
        }

        return $stream;
    }
}
