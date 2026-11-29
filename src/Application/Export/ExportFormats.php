<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Export;

defined('ABSPATH') || exit;

/**
 * The export formats offered, by name. A SIEM format added later is one more entry here.
 */
final class ExportFormats
{
    /**
     * @param array<string, ExportFormatInterface> $formats name => format
     */
    public function __construct(private readonly array $formats)
    {
    }

    public static function defaults(): self
    {
        return new self([
            'csv' => new CsvExportFormat(),
            'json' => new JsonExportFormat(),
        ]);
    }

    public function get(string $name): ?ExportFormatInterface
    {
        return $this->formats[$name] ?? null;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->formats);
    }
}
