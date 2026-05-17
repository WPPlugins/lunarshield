<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Time;

defined('ABSPATH') || exit;

final class SystemClock implements ClockInterface
{
    public function now(): int
    {
        return time();
    }
}