<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Http;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Services\IpResolver;

final class WpRequestContext implements RequestContextInterface
{
    private readonly \Closure $isFlagSet;

    /**
     * @param \Closure(string): bool|null $isFlagSet whether a request constant (XMLRPC_REQUEST,
     *                                               REST_REQUEST, WP_CLI) is defined and true
     */
    public function __construct(private readonly IpResolver $ipResolver, ?\Closure $isFlagSet = null)
    {
        $this->isFlagSet = $isFlagSet ?? static fn (string $name): bool => defined($name) && (bool) constant($name);
    }

    public function clientIp(): string
    {
        return $this->ipResolver->resolve();
    }

    public function userAgent(): string
    {
        if (!isset($_SERVER['HTTP_USER_AGENT']) || !is_string($_SERVER['HTTP_USER_AGENT'])) {
            return '';
        }

        return sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']));
    }

    public function basicAuthUser(): string
    {
        if (!isset($_SERVER['PHP_AUTH_USER']) || !is_string($_SERVER['PHP_AUTH_USER'])) {
            return '';
        }

        return sanitize_text_field(wp_unslash($_SERVER['PHP_AUTH_USER']));
    }

    public function channel(): string
    {
        if (($this->isFlagSet)('XMLRPC_REQUEST')) {
            return 'xmlrpc';
        }
        if (($this->isFlagSet)('REST_REQUEST')) {
            return 'rest';
        }

        return 'wp-login';
    }

    public function actorId(): int
    {
        return max(0, (int) wp_get_current_user()->ID);
    }

    public function actorLogin(): string
    {
        return $this->actorId() > 0 ? (string) wp_get_current_user()->user_login : '';
    }

    public function source(): string
    {
        if (($this->isFlagSet)('WP_CLI')) {
            return self::SOURCE_CLI;
        }

        return is_admin() ? self::SOURCE_ADMIN : self::SOURCE_OTHER;
    }

    public function siteId(): int
    {
        return max(1, (int) get_current_blog_id());
    }
}
