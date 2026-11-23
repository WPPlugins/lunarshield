<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\ClientIp;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\ClientIp\CloudflareRangesStoreInterface;

/**
 * The Cloudflare ranges "Trust Cloudflare" uses: the list bundled with this release, or, when the
 * site owner opted in to the weekly refresh, the last list downloaded from Cloudflare.
 */
final class CloudflareRangeSource
{
    public const SETTING = 'cloudflare_ranges_auto_update';

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly CloudflareRangesStoreInterface $store,
        private readonly CloudflareRangesParser $parser
    ) {
    }

    /**
     * @return list<IpRange>
     */
    public function ranges(): array
    {
        if ((bool) $this->settings->get(self::SETTING, false) && $this->store->cidrs() !== []) {
            try {
                return array_values(array_filter(array_map(IpRange::fromString(...), $this->parser->validate($this->store->cidrs()))));
            } catch (InvalidCloudflareRanges) {
                // Corrupted or tampered option: keep using the list bundled with this release.
            }
        }

        return CloudflareRanges::ranges();
    }
}
