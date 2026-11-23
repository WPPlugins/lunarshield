<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Http;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Infrastructure\Contracts\HttpClientInterface;

/**
 * GET through the WordPress HTTP API, with a bounded timeout and response size and a generic
 * user agent (core's default one includes the site URL).
 */
final class WpHttpClient implements HttpClientInterface
{
    public const TIMEOUT_SECONDS = 10;
    public const MAX_RESPONSE_BYTES = 65536;

    public function __construct(private readonly string $userAgent)
    {
    }

    public function get(string $url): string
    {
        $response = wp_safe_remote_get($url, [
            'timeout' => self::TIMEOUT_SECONDS,
            'user-agent' => $this->userAgent,
            'limit_response_size' => self::MAX_RESPONSE_BYTES,
        ]);

        if (is_wp_error($response)) {
            throw new HttpRequestFailed(esc_html($response->get_error_message()));
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        if ($status !== 200) {
            throw new HttpRequestFailed(esc_html('Unexpected HTTP status ' . $status . '.'));
        }

        return (string) wp_remote_retrieve_body($response);
    }
}
