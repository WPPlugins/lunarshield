<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Users;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\UserDirectoryInterface;

final class WpUserDirectory implements UserDirectoryInterface
{
    public function idFor(string $loginOrEmail): ?int
    {
        // Core cleans the value before its cache lookup; one that cleans to nothing (an attacker's
        // "<script>" username) would hit an empty cache key and log a notice.
        if ($loginOrEmail === '' || sanitize_user($loginOrEmail) === '') {
            return null;
        }

        // Same order as core's login: the login name first (it may look like an email), then the email.
        $user = get_user_by('login', $loginOrEmail);
        if (!is_object($user) && is_email($loginOrEmail)) {
            $user = get_user_by('email', $loginOrEmail);
        }

        return is_object($user) && isset($user->ID) && (int) $user->ID > 0 ? (int) $user->ID : null;
    }

    public function accountByEmail(string $email): ?array
    {
        if (!is_email($email)) {
            return null;
        }

        $user = get_user_by('email', $email);
        if (!is_object($user) || !isset($user->ID) || (int) $user->ID <= 0) {
            return null;
        }

        return ['id' => (int) $user->ID, 'login' => (string) ($user->user_login ?? '')];
    }
}
