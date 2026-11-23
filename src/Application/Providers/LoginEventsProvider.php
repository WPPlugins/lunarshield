<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Services\LoginEventRecorder;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use WP_Error;
use WP_User;

/**
 * Records failed and successful logins as security events, whether or not the rate limiter is
 * on. Attempts the rate limiter refused are recorded there as `login.blocked` instead.
 *
 * Three paths reach WordPress logins:
 * - wp-login.php and wp_signon(): `wp_login_failed` and `wp_login`.
 * - XML-RPC: failures fire `wp_login_failed`, but a success fires no hook of its own, so it is
 *   read from the result of the `authenticate` filter.
 * - REST with an application password: core checks it without `authenticate` or
 *   `wp_login_failed`, and fires its own application-password hooks instead.
 * Clients of the last two log in on every request, so their successes are recorded once per
 * interval (the `lunarshield_success_event_interval` filter, in seconds, at least 60).
 */
final class LoginEventsProvider implements HookProviderInterface
{
    /**
     * Application-password errors that mean wrong credentials. Others (application passwords
     * turned off, or another plugin refusing a correct password) aren't guesses.
     */
    public const APPLICATION_PASSWORD_GUESS_CODES = ['incorrect_password', 'invalid_username', 'invalid_email'];

    private const MIN_SUCCESS_INTERVAL_SECONDS = 60;

    private LoginEventRecorder $loginEvents;
    private RequestContextInterface $request;

    public function register(Container $container): void
    {
        /** @var LoginEventRecorder $loginEvents */
        $loginEvents = $container->get(LoginEventRecorder::class);
        /** @var RequestContextInterface $request */
        $request = $container->get(RequestContextInterface::class);
        $this->loginEvents = $loginEvents;
        $this->request = $request;

        add_action('wp_login_failed', [$this, 'recordFailedLogin'], 10, 2);
        add_action('wp_login', [$this, 'recordSuccessfulLogin'], 10, 2);
        add_action('application_password_failed_authentication', [$this, 'recordFailedApplicationPassword'], 10, 1);
        add_action('application_password_did_authenticate', [$this, 'recordApplicationPasswordLogin'], 10, 2);
        // Same priority as the rate limiter's filter, which is registered first, so a refused
        // attempt is already a WP_Error here.
        add_filter('authenticate', [$this, 'recordXmlRpcLogin'], PHP_INT_MAX, 1);
    }

    /**
     * @param mixed $error the WP_Error core passes since WordPress 5.4
     */
    public function recordFailedLogin(string $username, mixed $error = null): void
    {
        if ($error instanceof WP_Error && $error->get_error_code() === RateLimiterProvider::BLOCKED_ERROR_CODE) {
            return;
        }

        $this->loginEvents->failed($username);
    }

    public function recordSuccessfulLogin(string $userLogin, mixed $user = null): void
    {
        if (!$user instanceof WP_User) {
            return;
        }

        $this->loginEvents->succeeded($userLogin, (int) $user->ID);
    }

    public function recordFailedApplicationPassword(mixed $error): void
    {
        if (!self::isApplicationPasswordGuess($error) || $this->isXmlRpc()) {
            return;
        }

        $this->loginEvents->failed($this->request->basicAuthUser(), 'rest');
    }

    /**
     * @param mixed $item the application password's record (uuid, name, hashed password, …)
     */
    public function recordApplicationPasswordLogin(mixed $user, mixed $item = null): void
    {
        if (!$user instanceof WP_User || $this->isXmlRpc()) {
            return;
        }

        $name = is_array($item) && isset($item['name']) && is_string($item['name']) ? $item['name'] : '';

        $this->loginEvents->succeededOncePer(
            $this->successInterval(),
            $user->user_login,
            (int) $user->ID,
            'rest',
            $name !== '' ? ['app_password' => $name] : []
        );
    }

    public function recordXmlRpcLogin(mixed $user): mixed
    {
        if ($user instanceof WP_User && $this->isXmlRpc()) {
            $this->loginEvents->succeededOncePer($this->successInterval(), $user->user_login, (int) $user->ID, 'xmlrpc');
        }

        return $user;
    }

    public static function isApplicationPasswordGuess(mixed $error): bool
    {
        return $error instanceof WP_Error
            && in_array($error->get_error_code(), self::APPLICATION_PASSWORD_GUESS_CODES, true);
    }

    private function isXmlRpc(): bool
    {
        return $this->request->channel() === 'xmlrpc';
    }

    private function successInterval(): int
    {
        $seconds = (int) apply_filters('lunarshield_success_event_interval', LoginEventRecorder::DEFAULT_SUCCESS_INTERVAL_SECONDS);

        return max(self::MIN_SUCCESS_INTERVAL_SECONDS, $seconds);
    }
}
