<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Logging;

defined('ABSPATH') || exit;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

final class WpErrorLogLogger extends AbstractLogger
{
    /**
     * @var array<string,int>
     */
    private const LEVEL_ORDER = [
        LogLevel::DEBUG => 10,
        LogLevel::INFO => 20,
        LogLevel::NOTICE => 25,
        LogLevel::WARNING => 30,
        LogLevel::ERROR => 40,
        LogLevel::CRITICAL => 50,
        LogLevel::ALERT => 60,
        LogLevel::EMERGENCY => 70,
    ];

    public function __construct(
        private readonly ErrorLogWriterInterface $writer,
        private readonly string $minLevel = LogLevel::WARNING
    ) {
    }

    /**
     * @param mixed $level
     * @param string|\Stringable $message
     * @param array<string, mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        $level = is_string($level) ? $level : (string) $level;

        if (!$this->shouldLog($level)) {
            return;
        }

        $msg = $this->sanitizeForLog(
            $this->interpolate((string) $message, $context)
        );

        $ctx = $context === []
            ? ''
            : ' ' . $this->sanitizeForLog($this->encodeContext($context));

        // Example: [LunarShield][WARNING] Login failed. {"ip":"1.2.3.4"}
        $this->writer->write(sprintf('[LunarShield][%s] %s%s', strtoupper($level), $msg, $ctx));
    }

    private function shouldLog(string $level): bool
    {
        $min = self::LEVEL_ORDER[$this->minLevel] ?? self::LEVEL_ORDER[LogLevel::WARNING];
        $cur = self::LEVEL_ORDER[$level] ?? 999;

        return $cur >= $min;
    }

    /**
     * PSR-3 message interpolation: replace {key} with context[key]
     *
     * @param array<string, mixed> $context
     */
    private function interpolate(string $message, array $context): string
    {
        if ($context === []) {
            return $message;
        }

        $replace = [];
        foreach ($context as $key => $val) {
            if (!is_string($key)) {
                continue;
            }

            // Keep it safe and readable
            if (is_null($val) || is_scalar($val)) {
                $replace['{' . $key . '}'] = (string) $val;
                continue;
            }

            if ($val instanceof \Stringable) {
                $replace['{' . $key . '}'] = (string) $val;
                continue;
            }

            $replace['{' . $key . '}'] = '[complex]';
        }

        return strtr($message, $replace);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function encodeContext(array $context): string
    {
        $safeContext = $this->sanitizeContext($context);

        $encoded = wp_json_encode($safeContext);
        return is_string($encoded) ? $encoded : '{}';
    }

    private function sanitizeForLog(string $value): string
    {
        $sanitized = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);

        return is_string($sanitized) ? trim($sanitized) : '';
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $context): array
    {
        $safe = [];

        foreach ($context as $key => $value) {
            if (!is_string($key)) {
                continue;
            }

            $safe[$key] = $this->sanitizeContextValue($value);
        }

        return $safe;
    }

    private function sanitizeContextValue(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->sanitizeForLog($value);
        }

        if ($value instanceof \Stringable) {
            return $this->sanitizeForLog((string) $value);
        }

        if (is_array($value)) {
            $safe = [];
            foreach ($value as $k => $v) {
                $safe[$k] = $this->sanitizeContextValue($v);
            }

            return $safe;
        }

        return $value;
    }
}
