<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\ClientIp;

defined('ABSPATH') || exit;

/**
 * A Cloudflare ranges response that must not be trusted (malformed, incomplete or implausible).
 */
final class InvalidCloudflareRanges extends \RuntimeException
{
}
