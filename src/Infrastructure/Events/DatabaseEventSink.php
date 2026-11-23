<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Events;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventSinkInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\EventStoreInterface;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;

final class DatabaseEventSink implements EventSinkInterface
{
    public function __construct(private readonly EventStoreInterface $store)
    {
    }

    public function accept(SecurityEvent $event): void
    {
        $this->store->record($event);
    }
}
