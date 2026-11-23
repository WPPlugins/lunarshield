<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

interface UserDirectoryInterface
{
    /** The ID of the account a login name or email belongs to, or null when none does. */
    public function idFor(string $loginOrEmail): ?int;

    /**
     * The account with this email (privacy requests name an email), or null.
     *
     * @return array{id: int, login: string}|null
     */
    public function accountByEmail(string $email): ?array;
}
