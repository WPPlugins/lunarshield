<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\ClientIp;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Infrastructure\ClientIp\CloudflareRangesStoreInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Contracts\HttpClientInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Http\HttpRequestFailed;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;

/**
 * The opt-in weekly refresh: download Cloudflare's published ranges and keep them only if they
 * pass validation. On any failure the previous list stays in use and the reason is recorded.
 */
final class CloudflareRangesUpdater
{
    public const SOURCE_URL = 'https://api.cloudflare.com/client/v4/ips';

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly CloudflareRangesParser $parser,
        private readonly CloudflareRangesStoreInterface $store,
        private readonly ClockInterface $clock
    ) {
    }

    public function refresh(): bool
    {
        try {
            $cidrs = $this->parser->parse($this->http->get(self::SOURCE_URL));
        } catch (HttpRequestFailed | InvalidCloudflareRanges $e) {
            $this->store->saveError($e->getMessage());

            return false;
        }

        $this->store->saveRanges($cidrs, $this->clock->now());

        return true;
    }
}
