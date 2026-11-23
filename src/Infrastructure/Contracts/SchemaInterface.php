<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Contracts;

defined('ABSPATH') || exit;

/**
 * A database schema the plugin owns. install() must be safe to run again (dbDelta).
 */
interface SchemaInterface
{
    public function install(): void;

    /**
     * Whether the schema is present, so a failed install isn't recorded as done.
     */
    public function isInstalled(): bool;
}
