<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\Syslog;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventOutboxInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SyslogDeliveryStoreInterface;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;

/**
 * Forwards this site's stored events to the remote syslog server, oldest first, remembering the
 * ID of the last one sent. It runs after the response (and from a WP-Cron retry job), never inside
 * the request that recorded the event, so the server can't slow a login down.
 *
 * Delivery is at least once: a lock keeps two requests from sending the same events, but a crash
 * mid-batch can resend a few. After a failure it waits 1, 2, 4 … minutes (up to an hour) before
 * trying again, so a dead server can't add a connection timeout to every request.
 */
final class SyslogOutbox
{
    public const BATCH_SIZE = 50;

    private const FIRST_WAIT = 60;
    private const LONGEST_WAIT = 3600;

    private bool $pending = false;

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly EventOutboxInterface $events,
        private readonly SyslogDeliveryStoreInterface $store,
        private readonly SyslogSender $sender,
        private readonly ClockInterface $clock,
        private readonly RequestContextInterface $site
    ) {
    }

    /**
     * Starts forwarding from now: events already stored are never sent, so turning forwarding on
     * doesn't flood the server with history.
     */
    public function start(): void
    {
        $this->store->save(new SyslogDeliveryState(lastId: $this->events->latestId($this->site->siteId()), startedAt: $this->clock->now()));
    }

    /**
     * Sends up to $limit waiting events, in batches.
     */
    public function flush(int $limit): void
    {
        $config = SyslogSettings::config($this->settings->getAll());
        $now = $this->clock->now();
        if ($config === null || $this->store->load()->retryAfter > $now || !$this->store->lock($now)) {
            return;
        }

        try {
            if ($this->store->load()->startedAt === 0) {
                // Forwarding was turned on before this queue existed: start from now, not from history.
                $this->start();

                return;
            }
            $this->sendBatches($config, $limit, $now);
        } finally {
            $this->store->unlock();
        }
    }

    /**
     * This request stored an event worth sending; the end-of-request flush checks this, so a
     * page view that recorded nothing never touches the queue.
     */
    public function notePending(): void
    {
        $this->pending = true;
    }

    public function hasPending(): bool
    {
        return $this->pending;
    }

    public function state(): SyslogDeliveryState
    {
        return $this->store->load();
    }

    /**
     * How many of this site's events haven't been sent yet.
     */
    public function waiting(): int
    {
        return $this->events->countAfter($this->store->load()->lastId, $this->site->siteId());
    }

    private function sendBatches(SyslogConfig $config, int $limit, int $now): void
    {
        $state = $this->store->load();
        $read = 0;

        while ($read < $limit) {
            $batch = $this->events->after($state->lastId, $this->site->siteId(), min(self::BATCH_SIZE, $limit - $read));
            if ($batch['lastId'] === $state->lastId) {
                return;
            }
            $read += max(1, count($batch['events']));

            $events = array_values(array_filter($batch['events'], static fn (SecurityEvent $e): bool => $config->accepts($e->severity())));
            try {
                if ($events !== []) {
                    $this->sender->sendEvents($events, $config);
                }
            } catch (SyslogDeliveryFailed $e) {
                $this->store->save($this->failed($state, $e->reason, $now));

                return;
            }

            $state = new SyslogDeliveryState(
                lastId: $batch['lastId'],
                lastDeliveredAt: $events !== [] ? $now : $state->lastDeliveredAt,
                lastError: $state->lastError,
                lastErrorAt: $state->lastErrorAt,
                startedAt: $state->startedAt
            );
            $this->store->save($state);
        }
    }

    private function failed(SyslogDeliveryState $state, string $reason, int $now): SyslogDeliveryState
    {
        $failures = $state->failures + 1;
        $wait = min(self::LONGEST_WAIT, self::FIRST_WAIT * 2 ** min($failures - 1, 6));

        return new SyslogDeliveryState($state->lastId, $state->lastDeliveredAt, $reason, $now, $failures, $now + $wait, $state->startedAt);
    }
}
