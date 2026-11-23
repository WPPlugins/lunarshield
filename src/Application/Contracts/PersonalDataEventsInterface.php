<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Contracts;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Events\DataSubject;
use MoonBaseOneIT\LunarShield\Application\Events\EventPage;

/**
 * A person's security events, for WordPress's personal data export and erasure tools.
 * Erasing blanks the personal fields (IP, username, account, user agent, and the context keys in
 * PERSONAL_CONTEXT_KEYS) but keeps each event's type, time and channel, so attack counts stay right.
 */
interface PersonalDataEventsInterface
{
    public const PERSONAL_CONTEXT_KEYS = ['by_user_id', 'app_password'];

    /** The person's events on their site, oldest first. $page starts at 1. */
    public function findForPerson(DataSubject $person, int $page, int $perPage): EventPage;

    /** Blanks the personal data of at most $limit of the person's events; returns how many. */
    public function eraseForPerson(DataSubject $person, int $limit): int;
}
