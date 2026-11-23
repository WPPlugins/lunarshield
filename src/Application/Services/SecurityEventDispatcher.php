<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Services;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventRecorderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventSinkInterface;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;
use Psr\Log\LoggerInterface;

/**
 * Sends every security event to every sink. A failing sink (database down, log unwritable) is
 * skipped and reported once per request, so it can never break a login or flood the log during
 * an attack.
 */
final class SecurityEventDispatcher implements EventRecorderInterface
{
    /** @var array<int, true> indexes of sinks whose failure was already logged */
    private array $reported = [];

    /**
     * @param list<EventSinkInterface> $sinks
     */
    public function __construct(private readonly array $sinks, private readonly LoggerInterface $logger)
    {
    }

    public function record(SecurityEvent $event): void
    {
        foreach ($this->sinks as $index => $sink) {
            try {
                $sink->accept($event);
            } catch (\Throwable $e) {
                $this->reportOnce($index, $sink, $e);
            }
        }
    }

    private function reportOnce(int $index, EventSinkInterface $sink, \Throwable $e): void
    {
        if (isset($this->reported[$index])) {
            return;
        }
        $this->reported[$index] = true;

        try {
            $this->logger->error('LunarShield could not record a security event', [
                'sink' => $sink::class,
                'error' => $e->getMessage(),
            ]);
        } catch (\Throwable) {
            // Nowhere left to report it; the request carries on.
        }
    }
}
