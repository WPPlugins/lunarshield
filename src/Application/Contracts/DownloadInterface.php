<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

/**
 * Starts a file download in the current response and returns the stream to write its body to.
 */
interface DownloadInterface
{
    /**
     * @return resource
     */
    public function start(string $filename, string $mediaType);
}
