<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Contracts;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Infrastructure\Http\HttpRequestFailed;

interface HttpClientInterface
{
    /**
     * Body of a 200 response.
     *
     * @throws HttpRequestFailed on a transport error or any other status
     */
    public function get(string $url): string;
}
