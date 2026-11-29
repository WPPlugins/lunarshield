<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\Syslog;

defined('ABSPATH') || exit;

/**
 * Validates the "Remote syslog" settings submitted from the settings page, and builds the
 * SyslogConfig from stored settings (validated again there, since other code can save them too).
 */
final class SyslogSettings
{
    public const MAX_APP_NAME_LENGTH = 48;
    public const MAX_HOST_LENGTH = 253;

    /** UDP only for now; TCP and TLS arrive with the delivery outbox (R6b). */
    public const TRANSPORTS = ['udp', 'tcp', 'tls'];

    /** Off until the site owner enters a server: nothing leaves the site without opting in. */
    public const DEFAULTS = [
        'syslog_enabled' => false,
        'syslog_host' => '',
        'syslog_port' => 514,
        'syslog_transport' => 'udp',
        'syslog_facility' => 'local0',
        'syslog_app_name' => 'lunarshield',
        'syslog_min_severity' => 'info',
    ];

    public const KEYS = [
        'syslog_enabled',
        'syslog_host',
        'syslog_port',
        'syslog_transport',
        'syslog_facility',
        'syslog_app_name',
        'syslog_min_severity',
    ];

    /**
     * @param array<string, mixed> $input   raw form values
     * @param array<string, mixed> $current stored settings
     * @return array{syslog_enabled: bool, syslog_host: string, syslog_port: int, syslog_transport: string, syslog_facility: string, syslog_app_name: string, syslog_min_severity: string}
     */
    public static function sanitize(array $input, array $current): array
    {
        $value = static fn (string $key): mixed => array_key_exists($key, $input) ? $input[$key] : ($current[$key] ?? self::DEFAULTS[$key]);

        return [
            // A checkbox: not submitted means unchecked.
            'syslog_enabled' => !empty($input['syslog_enabled']),
            'syslog_host' => self::host($value('syslog_host')),
            'syslog_port' => self::port($value('syslog_port')),
            'syslog_transport' => self::choice($value('syslog_transport'), self::TRANSPORTS, 'syslog_transport'),
            'syslog_facility' => self::choice($value('syslog_facility'), array_keys(SyslogConfig::FACILITIES), 'syslog_facility'),
            'syslog_app_name' => self::appName($value('syslog_app_name')),
            'syslog_min_severity' => self::choice($value('syslog_min_severity'), array_keys(SyslogConfig::SEVERITIES), 'syslog_min_severity'),
        ];
    }

    /**
     * The validated configuration, or null when forwarding is off or no usable server is set.
     *
     * @param array<string, mixed> $state stored settings
     */
    public static function config(array $state): ?SyslogConfig
    {
        $clean = self::sanitize(array_intersect_key($state, self::DEFAULTS), self::DEFAULTS);
        if (empty($state['syslog_enabled']) || $clean['syslog_host'] === '') {
            return null;
        }

        return new SyslogConfig(
            $clean['syslog_host'],
            $clean['syslog_port'],
            $clean['syslog_transport'],
            $clean['syslog_facility'],
            $clean['syslog_app_name'],
            $clean['syslog_min_severity']
        );
    }

    /**
     * A hostname or an IP address (IPv6 with or without brackets); anything else is rejected.
     */
    private static function host(mixed $value): string
    {
        $host = is_string($value) ? trim($value) : '';
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return (string) inet_ntop((string) inet_pton($host));
        }

        return strlen($host) <= self::MAX_HOST_LENGTH && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            ? $host
            : '';
    }

    private static function port(mixed $value): int
    {
        $port = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);

        return is_int($port) ? $port : self::DEFAULTS['syslog_port'];
    }

    /**
     * @param list<string> $allowed
     */
    private static function choice(mixed $value, array $allowed, string $key): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : self::DEFAULTS[$key];
    }

    private static function appName(mixed $value): string
    {
        // RFC 5424 APP-NAME: printable US-ASCII, no spaces, at most 48 characters.
        return is_string($value) && preg_match('/^[\x21-\x7E]{1,' . self::MAX_APP_NAME_LENGTH . '}$/', $value) === 1
            ? $value
            : self::DEFAULTS['syslog_app_name'];
    }
}
