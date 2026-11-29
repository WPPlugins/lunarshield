<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\Syslog;

defined('ABSPATH') || exit;

/**
 * Where and how to send security events to a remote syslog server: validated values only
 * (SyslogSettings builds it from the stored settings).
 */
final class SyslogConfig
{
    /** RFC 5424 facility codes for the local-use facilities a site owner can pick. */
    public const FACILITIES = [
        'local0' => 16,
        'local1' => 17,
        'local2' => 18,
        'local3' => 19,
        'local4' => 20,
        'local5' => 21,
        'local6' => 22,
        'local7' => 23,
    ];

    /** PSR-3 level => RFC 5424 severity code (lower is more severe). */
    public const SEVERITIES = [
        'emergency' => 0,
        'alert' => 1,
        'critical' => 2,
        'error' => 3,
        'warning' => 4,
        'notice' => 5,
        'info' => 6,
        'debug' => 7,
    ];

    public function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $transport,
        public readonly string $facility,
        public readonly string $appName,
        public readonly string $minSeverity
    ) {
    }

    /**
     * Whether an event of this PSR-3 level is at or above the minimum severity.
     */
    public function accepts(string $severity): bool
    {
        return (self::SEVERITIES[$severity] ?? self::SEVERITIES['debug'])
            <= (self::SEVERITIES[$this->minSeverity] ?? self::SEVERITIES['info']);
    }
}
