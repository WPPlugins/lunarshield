<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\Syslog;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Events\EventRecord;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;

/**
 * Formats security events as RFC 5424 syslog messages:
 *
 *   <PRI>1 TIMESTAMP HOSTNAME APP-NAME - MSGID [lunarshield@32473 type="…" ip="…" user="…" site="…"] {EventRecord JSON}
 *
 * The body is the same EventRecord the CSV/JSON export writes, so a SIEM gets the same fields
 * either way. 32473 is the example private enterprise number from RFC 5612.
 */
final class Rfc5424Formatter
{
    public const SD_ID = 'lunarshield@32473';

    private const NIL = '-';
    private const MAX_HOSTNAME_LENGTH = 255;
    private const MAX_MSGID_LENGTH = 32;


    public function format(SecurityEvent $event, SyslogConfig $config, string $hostname): string
    {
        $record = EventRecord::fromEvent($event);
        // An object even when empty, like the JSON export.
        $record['context'] = (object) $record['context'];

        return $this->header($config, $event->severity(), $record['time'], $hostname, $event->type->value)
            . ' ' . $this->structuredData([
                'type' => $event->type->value,
                'ip' => $event->ip,
                'user' => $event->username,
                'site' => (string) $event->siteId,
            ])
            // JSON escapes control characters, so a value can never start a new line (a forged message).
            . ' ' . (string) wp_json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The "Send test event" message: no personal data, recognizable on the receiving side.
     */
    public function formatTest(SyslogConfig $config, string $hostname, int $time): string
    {
        return $this->header($config, 'notice', gmdate('Y-m-d\TH:i:s\Z', $time), $hostname, 'test')
            . ' ' . $this->structuredData(['type' => 'test'])
            . ' LunarShield test message';
    }

    private function header(SyslogConfig $config, string $severity, string $timestamp, string $hostname, string $msgId): string
    {
        $priority = (SyslogConfig::FACILITIES[$config->facility] ?? SyslogConfig::FACILITIES['local0']) * 8
            + (SyslogConfig::SEVERITIES[$severity] ?? SyslogConfig::SEVERITIES['notice']);

        return sprintf(
            '<%d>1 %s %s %s %s %s',
            $priority,
            $timestamp,
            $this->headerField($hostname, self::MAX_HOSTNAME_LENGTH),
            $this->headerField($config->appName, SyslogSettings::MAX_APP_NAME_LENGTH),
            self::NIL,
            $this->headerField($msgId, self::MAX_MSGID_LENGTH)
        );
    }

    /**
     * Header fields are printable US-ASCII without spaces; anything else is sent as the NILVALUE.
     */
    private function headerField(string $value, int $maxLength): string
    {
        return $value !== '' && strlen($value) <= $maxLength && preg_match('/^[\x21-\x7E]+$/', $value) === 1
            ? $value
            : self::NIL;
    }

    /**
     * @param array<string, string> $params
     */
    private function structuredData(array $params): string
    {
        $pairs = '';
        foreach ($params as $name => $value) {
            // RFC 5424 section 6.3.3: escape '"', '\' and ']' in PARAM-VALUE.
            $pairs .= ' ' . $name . '="' . strtr($value, ['\\' => '\\\\', '"' => '\\"', ']' => '\\]']) . '"';
        }

        return '[' . self::SD_ID . $pairs . ']';
    }
}
