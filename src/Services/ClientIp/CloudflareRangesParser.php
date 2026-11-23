<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\ClientIp;

defined('ABSPATH') || exit;

/**
 * Validates Cloudflare's published ranges (api.cloudflare.com/client/v4/ips) before LunarShield
 * trusts them. Anything incomplete or implausibly broad is rejected, so a broken or tampered
 * response can never make the plugin trust forwarded headers from the whole internet.
 */
final class CloudflareRangesParser
{
    public const MAX_RANGES = 100;
    private const MIN_IPV4_PREFIX = 8;
    private const MIN_IPV6_PREFIX = 16;

    /**
     * @return list<string> canonical CIDRs, IPv4 first, in Cloudflare's order
     *
     * @throws InvalidCloudflareRanges
     */
    public function parse(string $body): array
    {
        $data = json_decode($body, true);
        if (!is_array($data) || ($data['success'] ?? null) !== true || !is_array($data['result'] ?? null)) {
            throw new InvalidCloudflareRanges('Cloudflare did not return a successful ranges response.');
        }

        return $this->checked($data['result']['ipv4_cidrs'] ?? null, $data['result']['ipv6_cidrs'] ?? null);
    }

    /**
     * Re-checks a stored list (IPv4 and IPv6 mixed) against the same rules before it is trusted,
     * so a corrupted option can never widen trust beyond what a download could have stored.
     *
     * @param list<mixed> $cidrs
     * @return list<string>
     *
     * @throws InvalidCloudflareRanges
     */
    public function validate(array $cidrs): array
    {
        $ipv4 = [];
        $ipv6 = [];
        foreach ($cidrs as $entry) {
            $range = is_string($entry) ? IpRange::fromString($entry) : null;
            if ($range === null) {
                throw new InvalidCloudflareRanges('Stored Cloudflare ranges contain an invalid entry.');
            }
            if ($range->isIpv4()) {
                $ipv4[] = $entry;
            } else {
                $ipv6[] = $entry;
            }
        }

        return $this->checked($ipv4, $ipv6);
    }

    /**
     * @return list<string>
     */
    private function checked(mixed $ipv4, mixed $ipv6): array
    {
        $cidrs = [...$this->family($ipv4, true), ...$this->family($ipv6, false)];

        if (count($cidrs) > self::MAX_RANGES) {
            throw new InvalidCloudflareRanges('Cloudflare returned more ranges than expected.');
        }

        return $cidrs;
    }

    /**
     * @return list<string>
     */
    private function family(mixed $list, bool $ipv4): array
    {
        if (!is_array($list) || $list === []) {
            throw new InvalidCloudflareRanges($ipv4 ? 'Cloudflare returned no IPv4 ranges.' : 'Cloudflare returned no IPv6 ranges.');
        }

        $cidrs = [];
        foreach ($list as $entry) {
            $range = is_string($entry) ? IpRange::fromString($entry) : null;
            if ($range === null || $range->isIpv4() !== $ipv4) {
                throw new InvalidCloudflareRanges($ipv4 ? 'Cloudflare returned an invalid IPv4 range.' : 'Cloudflare returned an invalid IPv6 range.');
            }
            if ($range->prefix() < ($ipv4 ? self::MIN_IPV4_PREFIX : self::MIN_IPV6_PREFIX)) {
                throw new InvalidCloudflareRanges($ipv4 ? 'Cloudflare returned an implausibly broad IPv4 range.' : 'Cloudflare returned an implausibly broad IPv6 range.');
            }
            $cidrs[] = (string) $range;
        }

        return $cidrs;
    }
}
