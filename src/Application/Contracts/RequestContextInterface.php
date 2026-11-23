<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

/**
 * Facts about the current request that security events record, read once at the boundary so
 * services never touch superglobals.
 */
interface RequestContextInterface
{
    public const SOURCE_ADMIN = 'admin';
    public const SOURCE_CLI = 'cli';
    public const SOURCE_OTHER = 'other';

    /** The resolved client IP (trusted-proxy aware), or '' when unknown. */
    public function clientIp(): string;

    /** The raw User-Agent header, sanitized, or ''. */
    public function userAgent(): string;

    /**
     * The username sent with HTTP Basic auth (how REST clients send an application password),
     * sanitized, or ''. Never the password.
     */
    public function basicAuthUser(): string;

    /** One of SecurityEvent::CHANNELS. */
    public function channel(): string;

    /** The logged-in user making this request, or 0 (WP-CLI without --user, cron, visitors). */
    public function actorId(): int;

    /** That user's login name, or ''. */
    public function actorLogin(): string;

    /** Where the request runs: self::SOURCE_ADMIN, self::SOURCE_CLI or self::SOURCE_OTHER. */
    public function source(): string;

    /** The site (blog ID) handling this request; 1 on a single site. */
    public function siteId(): int;
}
