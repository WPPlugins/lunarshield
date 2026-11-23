<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Services\LoginEventRecorder;
use MoonBaseOneIT\LunarShield\Application\Services\LoginThrottle;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use WP_Error;

/**
 * Login rate limiting: counts failed logins per client IP and refuses further attempts once the
 * limit is reached. A refused attempt is recorded as `login.blocked`; LoginEventsProvider records
 * every other outcome and recognises the block by BLOCKED_ERROR_CODE, so it isn't counted twice.
 *
 * REST application passwords are checked by core without `authenticate` or `wp_login_failed`,
 * so their wrong guesses are counted from `application_password_failed_authentication`, and a
 * blocked IP's request is not treated as an API request, so core skips the password check. Over
 * XML-RPC application passwords go through `authenticate`, which already covers them.
 */
final class RateLimiterProvider implements HookProviderInterface
{
    public const BLOCKED_ERROR_CODE = 'lunarshield_auth_failed';

    private LoginThrottle $throttle;
    private RequestContextInterface $request;
    private LoginEventRecorder $loginEvents;

    public function register(Container $container): void
    {
        /** @var LoginThrottle $throttle */
        $throttle = $container->get(LoginThrottle::class);
        /** @var RequestContextInterface $request */
        $request = $container->get(RequestContextInterface::class);
        /** @var LoginEventRecorder $loginEvents */
        $loginEvents = $container->get(LoginEventRecorder::class);

        $this->throttle = $throttle;
        $this->request = $request;
        $this->loginEvents = $loginEvents;

        add_filter('authenticate', [$this, 'maybeBlockAuthenticate'], PHP_INT_MAX, 3);
        add_action('wp_login_failed', [$this, 'recordFailedLogin'], 10, 1);
        add_filter('application_password_is_api_request', [$this, 'maybeBlockApplicationPassword'], PHP_INT_MAX, 1);
        add_action('application_password_failed_authentication', [$this, 'recordFailedApplicationPassword'], 10, 1);
    }

    public function maybeBlockAuthenticate(mixed $user, string $username, string $password): mixed
    {
        if (!$this->throttle->isBlocked($this->request->clientIp())) {
            return $user;
        }

        // An empty form post is still refused, but isn't a login attempt worth reporting.
        if ($username !== '' || $password !== '') {
            $this->loginEvents->blocked($username, $this->throttle->maxAttempts(), $this->throttle->windowSeconds());
        }

        return new WP_Error(
            self::BLOCKED_ERROR_CODE,
            __('Login failed. Please try again.', 'lunarshield')
        );
    }

    /**
     * Counts every failure, including refused attempts, so an IP that keeps trying stays blocked
     * until its window ends.
     */
    public function recordFailedLogin(string $username): void
    {
        $this->countFailure();
    }

    /**
     * Refuses application passwords from a blocked IP. Core then skips the check altogether, so
     * a right and a wrong password get the same answer and the block can't confirm a guess.
     */
    public function maybeBlockApplicationPassword(mixed $isApiRequest): mixed
    {
        if (!$isApiRequest || $this->isXmlRpc() || !$this->throttle->isBlocked($this->request->clientIp())) {
            return $isApiRequest;
        }

        $this->loginEvents->blocked($this->request->basicAuthUser(), $this->throttle->maxAttempts(), $this->throttle->windowSeconds(), 'rest');

        return false;
    }

    public function recordFailedApplicationPassword(mixed $error): void
    {
        if (!LoginEventsProvider::isApplicationPasswordGuess($error) || $this->isXmlRpc()) {
            return;
        }

        $this->countFailure();
    }

    private function countFailure(): void
    {
        $this->throttle->recordFailure($this->request->clientIp());
    }

    private function isXmlRpc(): bool
    {
        return $this->request->channel() === 'xmlrpc';
    }
}
