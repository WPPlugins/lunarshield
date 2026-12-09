<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Notices;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\NoticeDismissalStoreInterface;

/**
 * Keeps the Visitor IP notice dismissals in one user meta value, keyed by site ID: user meta is
 * shared by a multisite network, but each site has its own Visitor IP answer.
 */
final class WpUserMetaNoticeDismissalStore implements NoticeDismissalStoreInterface
{
    public const META_KEY = 'lunarshield_ip_notice_dismissed';

    public function dismissed(int $userId, int $siteId): string
    {
        $situation = $this->all($userId)[$siteId] ?? '';

        return is_string($situation) ? $situation : '';
    }

    public function dismiss(int $userId, int $siteId, string $situation): void
    {
        $all = $this->all($userId);
        $all[$siteId] = $situation;

        update_user_meta($userId, self::META_KEY, $all);
    }

    /**
     * @return array<int, mixed>
     */
    private function all(int $userId): array
    {
        $value = get_user_meta($userId, self::META_KEY, true);

        return is_array($value) ? $value : [];
    }
}
