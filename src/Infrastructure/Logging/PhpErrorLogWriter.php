<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Logging;

defined('ABSPATH') || exit;

final class PhpErrorLogWriter implements ErrorLogWriterInterface
{
    private const SYSLOG_IDENT = 'LunarShield';

    public function write(string $message): void
    {
        if ($message === '') {
            return;
        }

        if (!function_exists('openlog') || !function_exists('syslog') || !function_exists('closelog')) {
            return;
        }

        $facility = defined('LOG_USER') ? LOG_USER : 0;
        $priority = defined('LOG_INFO') ? LOG_INFO : 0;
        $options = defined('LOG_PID') ? LOG_PID : 0;

        openlog(self::SYSLOG_IDENT, $options, $facility);
        syslog($priority, $message);
        closelog();
    }
}
