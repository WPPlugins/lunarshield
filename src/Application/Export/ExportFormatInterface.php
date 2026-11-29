<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Export;

defined('ABSPATH') || exit;

/**
 * One export file format, written as a stream so any number of events fits in memory. Each
 * record is an EventRecord. A new format (NDJSON for log shippers, CEF/LEEF for a SIEM) is a new
 * class registered in ExportFormats; the exporter and the controller don't change.
 */
interface ExportFormatInterface
{
    /** File extension without the dot, e.g. "csv". */
    public function extension(): string;

    /** The Content-Type header value. */
    public function mediaType(): string;

    /** @param resource $stream */
    public function begin($stream): void;

    /**
     * @param resource $stream
     * @param array<string, mixed> $record
     */
    public function write($stream, array $record, bool $first): void;

    /** @param resource $stream */
    public function end($stream): void;
}
