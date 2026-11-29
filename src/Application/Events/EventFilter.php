<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Events;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Services\ClientIp\IpRange;

/**
 * Which events to show or export. Empty fields don't filter; a null site means every site. Dates are Unix times, inclusive.
 * The username filter is exact; the username prefix (search) ignores case, like the database's collation.
 */
final class EventFilter
{
    /** Canonical IP, null for "any IP", or '' when the requested IP was invalid (matches nothing). */
    public readonly ?string $ip;

    /**
     * @param list<SecurityEventType> $types
     */
    public function __construct(
        public readonly array $types = [],
        ?string $ip = null,
        public readonly ?string $username = null,
        public readonly ?int $from = null,
        public readonly ?int $to = null,
        public readonly ?int $siteId = null,
        public readonly ?string $channel = null,
        public readonly ?IpRange $ipRange = null,
        public readonly ?string $usernamePrefix = null
    ) {
        $this->ip = $ip === null ? null : (IpRange::normalize($ip) ?? '');
    }

    /** The same filter, ending at $to at the latest (an export's start, say). */
    public function until(int $to): self
    {
        return new self(
            $this->types,
            $this->ip,
            $this->username,
            $this->from,
            $this->to === null ? $to : min($this->to, $to),
            $this->siteId,
            $this->channel,
            $this->ipRange,
            $this->usernamePrefix
        );
    }

    public function matches(SecurityEvent $event): bool
    {
        return ($this->types === [] || in_array($event->type, $this->types, true))
            && ($this->ip === null || ($this->ip !== '' && $this->ip === $event->ip))
            && ($this->username === null || $this->username === $event->username)
            && ($this->from === null || $event->occurredAt >= $this->from)
            && ($this->to === null || $event->occurredAt <= $this->to)
            && ($this->siteId === null || $event->siteId === $this->siteId)
            && ($this->channel === null || $this->channel === $event->channel)
            && ($this->ipRange === null || ($event->ip !== '' && $this->ipRange->contains($event->ip)))
            && ($this->usernamePrefix === null || str_starts_with(mb_strtolower($event->username), mb_strtolower($this->usernamePrefix)));
    }
}
