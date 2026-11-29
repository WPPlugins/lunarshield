<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\DownloadInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Export\EventExporter;
use MoonBaseOneIT\LunarShield\Application\Export\ExportFormats;
use MoonBaseOneIT\LunarShield\Application\Services\ConfigurationEventRecorder;
use MoonBaseOneIT\LunarShield\Application\Services\EventRetention;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;

/**
 * admin-post.php?action=lunarshield_export_events: downloads the events the Reports list shows
 * (same range, search and filters, this site only), newest first, as CSV or JSON. Requires
 * `manage_options` and a nonce. Events recorded after the export starts are left out, and the
 * export itself is recorded as `events.exported`.
 */
final class ExportController
{
    public const ACTION = 'lunarshield_export_events';

    private const CAPABILITY = 'manage_options';

    public function __construct(
        private readonly EventExporter $exporter,
        private readonly ExportFormats $formats,
        private readonly ConfigurationEventRecorder $configurationEvents,
        private readonly SettingsRepositoryInterface $settings,
        private readonly ClockInterface $clock,
        private readonly RequestContextInterface $request,
        private readonly DownloadInterface $download
    ) {
    }

    public function handleExport(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'lunarshield'));
            return;
        }

        if (!wp_verify_nonce($this->post('_wpnonce'), self::ACTION)) {
            wp_die(esc_html__('Security check failed.', 'lunarshield'));
            return;
        }

        $formatName = $this->post('format');
        $format = $this->formats->get($formatName);
        if ($format === null) {
            wp_die(esc_html__('Unknown export format.', 'lunarshield'));
            return;
        }

        $input = [];
        foreach (EventListQuery::KEYS as $key) {
            $input[$key] = $this->post($key);
        }
        $now = $this->clock->now();
        $timezone = wp_timezone();
        $days = EventRetention::clampDays($this->settings->get(EventRetention::SETTING, EventRetention::DEFAULT_DAYS));
        $filter = EventListQuery::fromInput($input, $now, $timezone, $days, $this->request->siteId())->filter->until($now);

        $stream = $this->download->start($this->filename($filter->from ?? $now, $filter->to ?? $now, $timezone, $format->extension()), $format->mediaType());
        $rows = $this->exporter->export($filter, $format, $stream);

        $this->configurationEvents->eventsExported($formatName, $rows);
    }

    /** lunarshield-events-<site host>-<first day>-to-<last day>.<extension> */
    private function filename(int $from, int $to, \DateTimeZone $timezone, string $extension): string
    {
        $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        $host = preg_replace('/[^a-z0-9.-]/', '', strtolower($host)) ?: 'site';
        $day = static fn (int $time): string => (new \DateTimeImmutable('@' . $time))->setTimezone($timezone)->format('Y-m-d');

        return sprintf('lunarshield-events-%s-%s-to-%s.%s', $host, $day($from), $day($to), $extension);
    }

    /** A sanitized string from the export form, or ''. Read only after the nonce check, except the nonce. */
    private function post(string $key): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified in handleExport() before any other field is used.
        return isset($_POST[$key]) && is_string($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
    }
}
