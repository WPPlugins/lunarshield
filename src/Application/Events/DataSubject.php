<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Events;

defined('ABSPATH') || exit;

/**
 * The person a privacy export or erasure is for, on one site: their account (if they have one)
 * and the usernames that identify them (their email, and their login name). An event is theirs
 * when it is on their account or the username tried is exactly one of these.
 */
final class DataSubject
{
    /** @var list<string> */
    public readonly array $usernames;

    /**
     * @param list<string> $usernames
     */
    public function __construct(
        public readonly ?int $userId,
        array $usernames,
        public readonly int $siteId
    ) {
        $this->usernames = array_values(array_unique(array_filter($usernames, static fn (string $u): bool => $u !== '')));
    }

    public function owns(SecurityEvent $event): bool
    {
        return $event->siteId === $this->siteId
            && (($this->userId !== null && $event->userId === $this->userId) || in_array($event->username, $this->usernames, true));
    }
}
