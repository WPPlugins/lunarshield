<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Export;

defined('ABSPATH') || exit;

/**
 * A JSON array of EventRecords, written one record at a time. Values are kept exactly as stored.
 */
final class JsonExportFormat implements ExportFormatInterface
{
    public function extension(): string
    {
        return 'json';
    }

    public function mediaType(): string
    {
        return 'application/json; charset=utf-8';
    }

    public function begin($stream): void
    {
        fwrite($stream, '['); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- writes to the HTTP response stream, not a file.
    }

    public function write($stream, array $record, bool $first): void
    {
        // An object even when empty, so consumers always get the same type.
        $record['context'] = (object) ($record['context'] ?? []);
        fwrite($stream, ($first ? "\n" : ",\n") . wp_json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- writes to the HTTP response stream, not a file.
    }

    public function end($stream): void
    {
        fwrite($stream, "\n]\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- writes to the HTTP response stream, not a file.
    }
}
