<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Services\ClientIp\AutomaticClientIp;
use MoonBaseOneIT\LunarShield\Services\ClientIp\ClientIpPolicy;
use MoonBaseOneIT\LunarShield\Services\ClientIp\CloudflareRangeSource;
use MoonBaseOneIT\LunarShield\Services\ClientIp\IpRange;
use MoonBaseOneIT\LunarShield\Services\ClientIp\VisitorRoute;

/**
 * The one place that reads the client's address from the request.
 *
 * By default only the connection address (REMOTE_ADDR) is used. A forwarded header is honored
 * only when configured, and only for connections from a trusted proxy (see ClientIpPolicy).
 */
final class IpResolver
{
    private const HEADER_SERVER_KEYS = [
        ClientIpPolicy::SOURCE_CF_CONNECTING_IP => 'HTTP_CF_CONNECTING_IP',
        ClientIpPolicy::SOURCE_X_FORWARDED_FOR => 'HTTP_X_FORWARDED_FOR',
        ClientIpPolicy::SOURCE_X_REAL_IP => 'HTTP_X_REAL_IP',
    ];

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly CloudflareRangeSource $cloudflare
    ) {
    }

    public function resolve(): string
    {
        if ($this->settings->get('client_ip_source') === ClientIpPolicy::SOURCE_AUTOMATIC) {
            return $this->automatic()->resolve($this->serverValue('REMOTE_ADDR'), $this->forwardedHeaders());
        }

        return $this->policy()->resolve($this->serverValue('REMOTE_ADDR'), $this->forwardedHeaders());
    }

    /**
     * What this visit shows about how addresses reach WordPress (AutomaticClientIp::FOUND_*), for
     * the Visitor IP tab, its notice and "At a glance".
     */
    public function finding(): string
    {
        return $this->automatic()->finding($this->serverValue('REMOTE_ADDR'), $this->forwardedHeaders());
    }

    /**
     * The addresses this visit could be from, for the owner to pick when the finding is unclear.
     *
     * @return list<array{source: string, address: string}>
     */
    public function candidates(): array
    {
        return $this->automatic()->candidates($this->serverValue('REMOTE_ADDR'), $this->forwardedHeaders());
    }

    private function automatic(): AutomaticClientIp
    {
        return new AutomaticClientIp($this->cloudflare->ranges());
    }

    /**
     * The address of whatever connected to the web server (a proxy or the client itself).
     */
    public function connectionAddress(): string
    {
        return IpRange::normalize($this->serverValue('REMOTE_ADDR')) ?? '';
    }

    public function connectionIsFromCloudflare(): bool
    {
        return (new ClientIpPolicy(ClientIpPolicy::SOURCE_REMOTE_ADDR, $this->cloudflare->ranges()))
            ->isTrustedProxy($this->connectionAddress());
    }

    /**
     * How this request seems to have arrived, for the Visitor IP tab's mismatch line. Display
     * only: it is a hint for the admin, never used to resolve an address. Only the connection
     * address can't be faked, so a header alone never counts as Cloudflare.
     *
     * @return VisitorRoute::DIRECT|VisitorRoute::CLOUDFLARE|VisitorRoute::PROXY
     */
    public function connectionRoute(): string
    {
        if ($this->connectionIsFromCloudflare()) {
            return VisitorRoute::CLOUDFLARE;
        }

        $connection = $this->connectionAddress();
        $isInternal = $connection !== ''
            && filter_var($connection, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        $hasForwardedHeader = $this->serverValue('HTTP_X_FORWARDED_FOR') !== '' || $this->serverValue('HTTP_X_REAL_IP') !== '';

        return $isInternal && $hasForwardedHeader ? VisitorRoute::PROXY : VisitorRoute::DIRECT;
    }

    private function policy(): ClientIpPolicy
    {
        $trusted = [];

        $custom = $this->settings->get('trusted_proxies', []);
        foreach (is_array($custom) ? $custom : [] as $cidr) {
            $range = is_string($cidr) ? IpRange::fromString($cidr) : null;
            if ($range !== null) {
                $trusted[] = $range;
            }
        }

        if ((bool) $this->settings->get('trust_cloudflare', false)) {
            $trusted = [...$trusted, ...$this->cloudflare->ranges()];
        }

        return new ClientIpPolicy((string) $this->settings->get('client_ip_source', ClientIpPolicy::SOURCE_REMOTE_ADDR), $trusted);
    }

    /**
     * @return array<string, string>
     */
    private function forwardedHeaders(): array
    {
        $headers = [];
        foreach (self::HEADER_SERVER_KEYS as $header => $serverKey) {
            $headers[$header] = $this->serverValue($serverKey);
        }

        return $headers;
    }

    private function serverValue(string $key): string
    {
        if (!isset($_SERVER[$key]) || !is_string($_SERVER[$key])) {
            return '';
        }

        // Sanitized here; ClientIpPolicy then accepts only valid IP addresses.
        return trim(sanitize_text_field(wp_unslash($_SERVER[$key])));
    }
}
