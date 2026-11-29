<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Export;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Events\EventRecord;

/**
 * CSV for spreadsheets: a UTF-8 byte order mark (so Excel reads non-ASCII usernames), a header
 * row of EventRecord::FIELDS, one row per event, and `context` as JSON.
 *
 * Formula guard: usernames and user agents are chosen by whoever tried to log in. A cell that
 * starts with a character a spreadsheet treats as a formula gets a leading apostrophe, so
 * `=HYPERLINK(...)` shows as text instead of running.
 */
final class CsvExportFormat implements ExportFormatInterface
{
    private const BOM = "\xEF\xBB\xBF";
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    public function extension(): string
    {
        return 'csv';
    }

    public function mediaType(): string
    {
        return 'text/csv; charset=utf-8';
    }

    public function begin($stream): void
    {
        fwrite($stream, self::BOM); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- writes to the HTTP response stream, not a file.
        $this->row($stream, EventRecord::FIELDS);
    }

    public function write($stream, array $record, bool $first): void
    {
        $cells = [];
        foreach (EventRecord::FIELDS as $field) {
            $value = $record[$field] ?? '';
            $cells[] = is_array($value) ? (string) wp_json_encode((object) $value) : self::guard((string) $value);
        }
        $this->row($stream, $cells);
    }

    public function end($stream): void
    {
    }

    public static function guard(string $cell): string
    {
        return $cell !== '' && in_array($cell[0], self::FORMULA_STARTS, true) ? "'" . $cell : $cell;
    }

    /**
     * @param resource $stream
     * @param list<string> $cells
     */
    private function row($stream, array $cells): void
    {
        fputcsv($stream, $cells, ',', '"', '');
    }
}
