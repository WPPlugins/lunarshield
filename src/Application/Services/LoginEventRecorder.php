<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Services;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventRecorderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\UserDirectoryInterface;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEventType;
use MoonBaseOneIT\LunarShield\Infrastructure\RateLimit\RateLimitStoreInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;

/**
 * Turns the login flow's outcomes into security events, stamped with the request's client IP,
 * user agent and channel. Takes the username tried, never the password.
 *
 * A channel passed by the caller wins over the request's own: application passwords can be
 * checked before WordPress has marked the request as a REST request.
 */
final class LoginEventRecorder
{
    public const DEFAULT_SUCCESS_INTERVAL_SECONDS = 3600;

    /** Same prefix as the rate limiter's keys, so the store indexes them and uninstall removes them. */
    private const RECENT_LOGIN_KEY_PREFIX = 'lunarshield_rl_seen_';

    public function __construct(
        private readonly EventRecorderInterface $events,
        private readonly RequestContextInterface $request,
        private readonly UserDirectoryInterface $users,
        private readonly ClockInterface $clock,
        private readonly RateLimitStoreInterface $recentLogins
    ) {
    }

    public function failed(string $username, ?string $channel = null): void
    {
        $this->record(SecurityEventType::LoginFailed, $username, $this->users->idFor($username), [], $channel);
    }

    public function blocked(string $username, int $maxAttempts, int $windowSeconds, ?string $channel = null): void
    {
        $this->record(SecurityEventType::LoginBlocked, $username, $this->users->idFor($username), [
            'max_attempts' => $maxAttempts,
            'window_seconds' => $windowSeconds,
        ], $channel);
    }

    public function succeeded(string $username, int $userId): void
    {
        $this->record(SecurityEventType::LoginSucceeded, $username, $userId);
    }

    /**
     * For clients that log in on every request (REST application passwords, XML-RPC): records
     * the login at most once per interval for the same user, IP, channel and site.
     *
     * @param array<string, scalar> $context
     */
    public function succeededOncePer(int $intervalSeconds, string $username, int $userId, string $channel, array $context = []): void
    {
        $now = $this->clock->now();
        $key = self::RECENT_LOGIN_KEY_PREFIX . substr(sha1(implode('|', [
            $this->request->siteId(),
            $userId,
            $this->request->clientIp(),
            $channel,
        ])), 0, 20);

        $last = $this->recentLogins->get($key);
        if ($last !== null && ($now - (int) ($last['at'] ?? 0)) < $intervalSeconds) {
            return;
        }

        $this->recentLogins->set($key, ['at' => $now], $intervalSeconds);
        $this->record(SecurityEventType::LoginSucceeded, $username, $userId, $context, $channel);
    }

    /**
     * @param array<string, scalar> $context
     */
    private function record(SecurityEventType $type, string $username, ?int $userId, array $context = [], ?string $channel = null): void
    {
        $this->events->record(new SecurityEvent(
            $type,
            $this->clock->now(),
            $this->request->clientIp(),
            $username,
            $userId,
            $this->request->userAgent(),
            $channel ?? $this->request->channel(),
            $context,
            null,
            $this->request->siteId()
        ));
    }
}
