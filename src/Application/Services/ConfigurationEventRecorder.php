<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Services;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventRecorderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent;
use MoonBaseOneIT\LunarShield\Application\Events\SecurityEventType;
use MoonBaseOneIT\LunarShield\Infrastructure\Settings\WpOptionsSettingsRepository;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;

/**
 * Records changes to LunarShield's own configuration: one `settings.changed` event per audited
 * setting that changed, `uploads_protection.changed` with what happened on disk, and
 * `ip.unblocked` when an administrator clears an IP's login block, and `events.exported` when one
 * downloads the events.
 *
 * Only AUDITED_SETTINGS are recorded. Every setting must be in AUDITED_SETTINGS or
 * UNAUDITED_SETTINGS (a test enforces it), so a future secret is never recorded by accident.
 */
final class ConfigurationEventRecorder
{
    public const AUDITED_SETTINGS = [
        'hide_wp_version',
        'disable_uploads_php_execution',
        'rate_limiter_enabled',
        'rate_limiter_attempts',
        'rate_limiter_window_seconds',
        'logging_enabled',
        'logging_level',
        'client_ip_source',
        'trust_cloudflare',
        'cloudflare_ranges_auto_update',
        'trusted_proxies',
        'event_retention_days',
        'anonymize_ips',
        // Where security events are sent is itself security-relevant; none of these is a secret.
        'syslog_enabled',
        'syslog_host',
        'syslog_port',
        'syslog_transport',
        'syslog_facility',
        'syslog_app_name',
        'syslog_min_severity',
    ];

    /** Settings deliberately never recorded (for example secrets). */
    public const UNAUDITED_SETTINGS = [];

    public function __construct(
        private readonly EventRecorderInterface $events,
        private readonly RequestContextInterface $request,
        private readonly ClockInterface $clock
    ) {
    }

    public function settingsChanged(mixed $old, mixed $new): void
    {
        if (!is_array($old) || !is_array($new)) {
            return;
        }

        foreach (self::AUDITED_SETTINGS as $setting) {
            if (!array_key_exists($setting, $new)) {
                continue;
            }
            // Never stored yet (defaults are only written on activation, not on an update): it was
            // the default. An update filling in the default then records nothing, but the first
            // real change does.
            if (!array_key_exists($setting, $old)) {
                $old[$setting] = WpOptionsSettingsRepository::DEFAULTS[$setting] ?? null;
            }

            if (is_array(WpOptionsSettingsRepository::DEFAULTS[$setting] ?? null)) {
                $this->recordListChange($setting, $old[$setting], $new[$setting]);
                continue;
            }

            $before = self::normalize($setting, $old[$setting]);
            $after = self::normalize($setting, $new[$setting]);
            if ($before === $after) {
                continue;
            }

            $this->record(SecurityEventType::SettingsChanged, [
                'setting' => $setting,
                'old' => $before,
                'new' => $after,
            ]);
        }
    }

    public function uploadsProtectionChanged(bool $enabled, bool $succeeded): void
    {
        $this->record(SecurityEventType::UploadsProtectionChanged, [
            'enabled' => $enabled,
            'reason' => $succeeded ? 'applied' : 'failed',
        ]);
    }

    /**
     * An administrator cleared an IP's login block. The event carries the unblocked IP, so it
     * shows up in that IP's history, and the administrator as the user.
     */
    public function ipUnblocked(string $ip): void
    {
        $this->record(SecurityEventType::IpUnblocked, [], $ip);
    }

    /** An administrator downloaded the security events (who, in which format, how many). */
    public function eventsExported(string $format, int $rows): void
    {
        $this->record(SecurityEventType::EventsExported, ['format' => $format, 'rows' => $rows]);
    }

    /**
     * A list setting (trusted proxies) is recorded as what was added and removed: two full lists
     * would both be cut at the context length and could look identical. Order doesn't matter.
     */
    private function recordListChange(string $setting, mixed $old, mixed $new): void
    {
        $before = self::entries($old);
        $after = self::entries($new);
        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));
        if ($added === [] && $removed === []) {
            return;
        }

        $this->record(SecurityEventType::SettingsChanged, [
            'setting' => $setting,
            'added' => self::summarize($added),
            'removed' => self::summarize($removed),
        ]);
    }

    /**
     * @return list<string>
     */
    private static function entries(mixed $value): array
    {
        $entries = array_map('strval', array_filter((array) $value, 'is_scalar'));

        return array_values(array_unique($entries));
    }

    /**
     * "a, b, c", or "a, b (+3 more)" when the full text wouldn't fit in a context value.
     *
     * @param list<string> $entries
     */
    private static function summarize(array $entries): string
    {
        $text = implode(', ', $entries);
        if (mb_strlen($text) <= SecurityEvent::MAX_CONTEXT_VALUE_LENGTH) {
            return $text;
        }

        $kept = [];
        foreach ($entries as $i => $entry) {
            $more = ' (+' . (count($entries) - $i) . ' more)';
            $candidate = implode(', ', [...$kept, $entry]);
            if (mb_strlen($candidate . ' (+' . (count($entries) - $i - 1) . ' more)') > SecurityEvent::MAX_CONTEXT_VALUE_LENGTH) {
                return implode(', ', $kept) . $more;
            }
            $kept[] = $entry;
        }

        return $text;
    }

    /**
     * The stored value in the type of its default, so '1' and true (or '5' and 5) compare equal.
     */
    private static function normalize(string $setting, mixed $value): bool|int|string
    {
        $default = WpOptionsSettingsRepository::DEFAULTS[$setting] ?? '';

        return match (true) {
            is_bool($default) => (bool) $value,
            is_int($default) => is_numeric($value) ? (int) $value : 0,
            default => is_scalar($value) ? (string) $value : '',
        };
    }

    /**
     * @param array<string, scalar> $context
     */
    private function record(SecurityEventType $type, array $context, ?string $ip = null): void
    {
        $actorId = $this->request->actorId();

        $this->events->record(new SecurityEvent(
            $type,
            $this->clock->now(),
            $ip ?? $this->request->clientIp(),
            $this->request->actorLogin(),
            $actorId,
            $this->request->userAgent(),
            '', // channels describe sign-ins (wp-login, xmlrpc, rest), not configuration
            $context + ['by_user_id' => $actorId, 'source' => $this->request->source()],
            null,
            $this->request->siteId()
        ));
    }
}
