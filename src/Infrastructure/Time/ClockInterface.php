<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Time;

defined('ABSPATH') || exit;

interface ClockInterface
{
    public function now(): int;
}