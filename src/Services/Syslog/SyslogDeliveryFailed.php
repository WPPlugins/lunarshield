<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\Syslog;

defined('ABSPATH') || exit;

/**
 * A syslog message couldn't be sent. The reason is one of a fixed set, so the settings page can
 * explain it in plain words without echoing system error text; the message only reaches the log.
 */
final class SyslogDeliveryFailed extends \RuntimeException
{
    public const RESOLVE = 'resolve';
    public const CONNECT = 'connect';
    public const SEND = 'send';
    public const TLS = 'tls';

    public const REASONS = [self::RESOLVE, self::CONNECT, self::TLS, self::SEND];

    public function __construct(public readonly string $reason)
    {
        parent::__construct('Syslog delivery failed (' . $reason . ')');
    }

    public static function resolve(): self
    {
        return new self(self::RESOLVE);
    }

    public static function connect(): self
    {
        return new self(self::CONNECT);
    }

    public static function tls(): self
    {
        return new self(self::TLS);
    }

    public static function send(): self
    {
        return new self(self::SEND);
    }
}
