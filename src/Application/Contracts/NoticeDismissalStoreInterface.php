<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

/**
 * Remembers, per user and per site, the situation in which a user dismissed a notice, so the
 * notice comes back when the situation changes.
 */
interface NoticeDismissalStoreInterface
{
    /**
     * The situation the notice was dismissed in, or '' if it never was.
     */
    public function dismissed(int $userId, int $siteId): string;

    public function dismiss(int $userId, int $siteId, string $situation): void;
}
