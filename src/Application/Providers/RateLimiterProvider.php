<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Services\MetricsRecorder;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Services\IpResolver;
use MoonBaseOneIT\LunarShield\Services\RateLimiter;
use Psr\Log\LoggerInterface;
use WP_Error;

final class RateLimiterProvider implements HookProviderInterface
{
    private SettingsRepositoryInterface $settings;
    private RateLimiter $rateLimiter;
    private IpResolver $ipResolver;
    private LoggerInterface $logger;
    private MetricsRecorder $metricsRecorder;

    public function register(Container $container): void
    {
        /** @var SettingsRepositoryInterface $settings */
        $settings = $container->get(SettingsRepositoryInterface::class);

        /** @var RateLimiter $rateLimiter */
        $rateLimiter = $container->get(RateLimiter::class);

        /** @var IpResolver $ipResolver */
        $ipResolver = $container->get(IpResolver::class);

        /** @var LoggerInterface $logger */
        $logger = $container->get(LoggerInterface::class);

        /** @var MetricsRecorder $metricsRecorder */
        $metricsRecorder = $container->get(MetricsRecorder::class);

        $this->settings = $settings;
        $this->rateLimiter = $rateLimiter;
        $this->ipResolver = $ipResolver;
        $this->logger = $logger;
        $this->metricsRecorder = $metricsRecorder;

        add_filter('authenticate', [$this, 'maybeBlockAuthenticate'], PHP_INT_MAX, 3);
        add_action('wp_login_failed', [$this, 'recordFailedLogin'], 10, 1);
        add_action('wp_login', [$this, 'recordSuccessfulLogin'], 10, 2);
    }

    public function maybeBlockAuthenticate(mixed $user, string $username, string $password): mixed
    {
        if (!$this->enabled()) {
            return $user;
        }

        if ($username !== '' || $password !== '') {
            $this->metricsRecorder->record('auth.login_attempted');
        }

        $ip = $this->ipResolver->resolve();
        if ($ip === '') {
            return $user;
        }

        $key = $this->keyForIp($ip);

        if ($this->rateLimiter->isBlocked($key, $this->maxAttempts(), $this->windowSeconds())) {
            $this->logger->warning('Rate limiter blocked login attempt', [
                'ip' => $ip,
                'key' => $key,
            ]);

            $this->metricsRecorder->record('auth.rate_limited');
            $this->metricsRecorder->record('auth.login_blocked');

            return new WP_Error(
                'lunarshield_auth_failed',
                __('Login failed. Please try again.', 'lunarshield')
            );
        }

        return $user;
    }

    public function recordFailedLogin(string $username): void
    {
        if (!$this->enabled()) {
            return;
        }

        $ip = $this->ipResolver->resolve();
        if ($ip === '') {
            return;
        }

        $this->rateLimiter->recordFailure($this->keyForIp($ip), $this->windowSeconds());
        $this->logger->info('Rate limiter recorded failed login', [
            'ip' => $ip,
        ]);

        $this->metricsRecorder->record('auth.login_failed');
    }

    public function recordSuccessfulLogin(string $userLogin, \WP_User $user): void
    {
        $this->metricsRecorder->record('auth.login_success');
    }

    private function enabled(): bool
    {
        return (bool) $this->settings->get('rate_limiter_enabled', false);
    }

    private function maxAttempts(): int
    {
        $val = (int) $this->settings->get('rate_limiter_attempts', 5);
        return max(1, min(50, $val));
    }

    private function windowSeconds(): int
    {
        $val = (int) $this->settings->get('rate_limiter_window_seconds', 300);
        return max(30, min(86400, $val));
    }

    private function keyForIp(string $ip): string
    {
        return 'lunarshield_rl_' . substr(sha1($ip), 0, 20);
    }
}
