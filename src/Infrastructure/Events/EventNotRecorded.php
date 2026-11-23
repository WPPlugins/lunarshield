<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Events;

defined('ABSPATH') || exit;

/**
 * The events table refused an insert. The message is deliberately generic: the SQL and the
 * database error would contain the event's username and user agent.
 */
final class EventNotRecorded extends \RuntimeException
{
}
