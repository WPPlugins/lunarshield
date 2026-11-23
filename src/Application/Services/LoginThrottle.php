<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Services;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\RateLimit\RateLimitStoreInterface;
use MoonBaseOneIT\LunarShield\Services\ClientIp\IpAnonymizer;
use MoonBaseOneIT\LunarShield\Services\RateLimiter;

/**
 * The login rate limit per client IP, with the limits from the settings. The one place that maps
 * an IP to its rate-limit key, so blocking, the Reports page's "blocked now" and Unblock agree.
 * While the limiter is off nothing is counted and no IP is blocked.
 *
 * Blocking always uses the full address. With IP anonymization on, the Reports page shows
 * networks (IpAnonymizer), so each failure also notes its address's key under its network
 * (`lunarshield_rl_net_*`, kept as long as the window and holding only hashed keys): a reported
 * network is blocked while any of its addresses is, and Unblock clears them all.
 */
final class LoginThrottle
{
    /** Same prefix as the rate limiter's keys, so the store indexes them and uninstall removes them. */
    private const KEY_PREFIX = 'lunarshield_rl_';
    private const NETWORK_KEY_PREFIX = 'lunarshield_rl_net_';

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly RateLimiter $rateLimiter,
        private readonly RateLimitStoreInterface $store
    ) {
    }

    public function enabled(): bool
    {
        return (bool) $this->settings->get('rate_limiter_enabled', false);
    }

    public function maxAttempts(): int
    {
        return max(1, min(50, (int) $this->settings->get('rate_limiter_attempts', 5)));
    }

    public function windowSeconds(): int
    {
        return max(30, min(86400, (int) $this->settings->get('rate_limiter_window_seconds', 300)));
    }

    public function isBlocked(string $ip): bool
    {
        return $ip !== '' && $this->enabled()
            && $this->rateLimiter->isBlocked($this->keyFor($ip), $this->maxAttempts(), $this->windowSeconds());
    }

    public function recordFailure(string $ip): void
    {
        if ($ip === '' || !$this->enabled()) {
            return;
        }

        $this->rateLimiter->recordFailure($this->keyFor($ip), $this->windowSeconds());
        $this->rememberInNetwork($ip);
    }

    /**
     * Whether an IP as the Reports page shows it is blocked: the address itself, or with
     * anonymization on, any address in that network.
     */
    public function isReportedIpBlocked(string $ip): bool
    {
        if (!$this->anonymizing()) {
            return $this->isBlocked($ip);
        }
        if (!$this->enabled()) {
            return false;
        }

        foreach ($this->networkMembers($ip) as $key) {
            if ($this->rateLimiter->isBlocked($key, $this->maxAttempts(), $this->windowSeconds())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clears the block on an IP as the Reports page shows it: the address itself, or with
     * anonymization on, every address in that network.
     */
    public function unblock(string $ip): void
    {
        if ($ip === '') {
            return;
        }
        if (!$this->anonymizing()) {
            $this->rateLimiter->reset($this->keyFor($ip));
            return;
        }

        foreach ($this->networkMembers($ip) as $key) {
            $this->rateLimiter->reset($key);
        }
        $this->store->delete($this->networkKeyFor($ip));
    }

    private function anonymizing(): bool
    {
        return (bool) $this->settings->get(AnonymizingEventRecorder::SETTING, false);
    }

    /** Notes the address's key under its network, whatever the setting, so turning it on mid-window still works. */
    private function rememberInNetwork(string $ip): void
    {
        $networkKey = $this->networkKeyFor($ip);
        $members = $this->networkMembers($ip);
        $members[] = $this->keyFor($ip);

        $this->store->set($networkKey, ['keys' => array_values(array_unique($members))], $this->windowSeconds());
    }

    /**
     * @return list<string>
     */
    private function networkMembers(string $ip): array
    {
        $entry = $this->store->get($this->networkKeyFor($ip));
        $keys = is_array($entry['keys'] ?? null) ? $entry['keys'] : [];

        return array_values(array_filter($keys, static fn ($key): bool => is_string($key) && str_starts_with($key, self::KEY_PREFIX)));
    }

    private function networkKeyFor(string $ip): string
    {
        return self::NETWORK_KEY_PREFIX . substr(sha1(IpAnonymizer::anonymize($ip)), 0, 20);
    }

    private function keyFor(string $ip): string
    {
        return self::KEY_PREFIX . substr(sha1($ip), 0, 20);
    }
}
