<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\ClientIp;

defined('ABSPATH') || exit;

/**
 * Whether the admin's own visit shows that the "How do visitors reach your site?" answer is
 * wrong, and which notice to show. Only clear cases count: a direct visit never warns, because
 * admins often reach the server past Cloudflare or a proxy on purpose.
 */
final class RouteMismatch
{
    public const CLOUDFLARE = 'cloudflare';
    public const PROXY = 'proxy';

    /**
     * @param string $detected how this visit arrived (VisitorRoute::*)
     * @param string $answer   the stored answer (VisitorRoute::*)
     * @return self::CLOUDFLARE|self::PROXY|null
     */
    public static function between(string $detected, string $answer): ?string
    {
        // Automatic follows what each visit shows, so it can't disagree with one.
        if ($answer === VisitorRoute::AUTOMATIC) {
            return null;
        }

        if ($detected === VisitorRoute::CLOUDFLARE && $answer !== VisitorRoute::CLOUDFLARE) {
            return self::CLOUDFLARE;
        }

        if ($detected === VisitorRoute::PROXY && $answer === VisitorRoute::DIRECT) {
            return self::PROXY;
        }

        return null;
    }
}
