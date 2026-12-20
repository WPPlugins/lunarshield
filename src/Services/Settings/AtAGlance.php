<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Services\Settings;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Services\EventRetention;
use MoonBaseOneIT\LunarShield\Services\ClientIp\AutomaticClientIp;
use MoonBaseOneIT\LunarShield\Services\ClientIp\RouteMismatch;
use MoonBaseOneIT\LunarShield\Services\ClientIp\VisitorRoute;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogSettings;

/**
 * The "At a glance" summary on the first Settings tab (Settings v2 S4): one row per tab with its
 * status, and a hint only where a setting differs from what we recommend or needs a check.
 * Display only: returns keys and numbers; the template turns them into translated text.
 */
final class AtAGlance
{
    public const HINT_TURN_ON = 'turn_on';
    public const HINT_TURN_BOTH_ON = 'turn_both_on';
    public const HINT_ROUTE_MISMATCH = 'route_mismatch';
    public const HINT_NO_PROXIES = 'no_proxies';
    public const HINT_NGINX_RULE = 'nginx_rule';
    public const HINT_UNCLEAR = 'unclear';
    public const HINT_NOT_REACHING = 'not_reaching';

    /** Statuses; the Visitor IP row uses VisitorRoute::* instead. */
    public const STATUS_ON = 'on';
    public const STATUS_OFF = 'off';
    public const STATUS_COUNT = 'count';
    public const STATUS_FULL = 'full';
    public const STATUS_SHORTENED = 'shortened';
    public const STATUS_SERVER = 'server';
    public const STATUS_SYSLOG = 'syslog';
    public const STATUS_BOTH = 'both';

    private const HARDENING = ['hide_wp_version', 'disable_uploads_php_execution'];

    /**
     * @param array<string, mixed> $settings      stored settings
     * @param string               $detectedRoute how this visit arrived (VisitorRoute::*)
     * @param bool                 $isNginx       whether the web server is Nginx
     * @param string               $finding       what this visit shows (AutomaticClientIp::FOUND_*)
     * @param bool                 $isLive        false on a local or development site
     * @return list<array{tab: string, status: string, hints: list<string>, number: int, total: int}>
     */
    public static function rows(
        array $settings,
        string $detectedRoute,
        bool $isNginx,
        string $finding = AutomaticClientIp::FOUND_REAL,
        bool $isLive = true
    ): array {
        return [
            self::login($settings),
            self::visitorIp($settings, $detectedRoute, $finding, $isLive),
            self::hardening($settings, $isNginx),
            self::reports($settings),
            self::logging($settings),
        ];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{tab: string, status: string, hints: list<string>, number: int, total: int}
     */
    private static function login(array $settings): array
    {
        $on = !empty($settings['rate_limiter_enabled']);

        return self::row('login', $on ? self::STATUS_ON : self::STATUS_OFF, $on ? [] : [self::HINT_TURN_ON]);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{tab: string, status: string, hints: list<string>, number: int, total: int}
     */
    private static function visitorIp(array $settings, string $detectedRoute, string $finding, bool $isLive): array
    {
        $answer = VisitorRoute::fromSettings($settings);
        $hints = [];

        if ($answer === VisitorRoute::AUTOMATIC) {
            // Same rule as the notice (IpNoticeController): only what Automatic can't sort out.
            if ($finding === AutomaticClientIp::FOUND_UNCLEAR) {
                $hints[] = self::HINT_UNCLEAR;
            } elseif ($finding === AutomaticClientIp::FOUND_LOCAL && $isLive) {
                $hints[] = self::HINT_NOT_REACHING;
            }
        } elseif (RouteMismatch::between($detectedRoute, $answer) !== null) {
            $hints[] = self::HINT_ROUTE_MISMATCH;
        } elseif (VisitorRoute::proxyWithoutAddresses($settings)) {
            $hints[] = self::HINT_NO_PROXIES;
        }

        return self::row('visitor-ip', $answer, $hints);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{tab: string, status: string, hints: list<string>, number: int, total: int}
     */
    private static function hardening(array $settings, bool $isNginx): array
    {
        $on = count(array_filter(self::HARDENING, static fn (string $key): bool => !empty($settings[$key])));
        $total = count(self::HARDENING);
        $hints = [];

        if ($on < $total) {
            $hints[] = self::HINT_TURN_BOTH_ON;
        }
        // On Nginx the .htaccess file does nothing; the host has to add a server rule.
        if ($isNginx && !empty($settings['disable_uploads_php_execution'])) {
            $hints[] = self::HINT_NGINX_RULE;
        }

        return self::row('hardening', $on === 0 ? self::STATUS_OFF : self::STATUS_COUNT, $hints, $on, $total);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{tab: string, status: string, hints: list<string>, number: int, total: int}
     */
    private static function reports(array $settings): array
    {
        return self::row(
            'reports-privacy',
            empty($settings['anonymize_ips']) ? self::STATUS_FULL : self::STATUS_SHORTENED,
            [],
            EventRetention::clampDays($settings[EventRetention::SETTING] ?? null)
        );
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{tab: string, status: string, hints: list<string>, number: int, total: int}
     */
    private static function logging(array $settings): array
    {
        $server = !empty($settings['logging_enabled']);
        $syslog = SyslogSettings::config($settings) !== null;
        $status = match (true) {
            $server && $syslog => self::STATUS_BOTH,
            $server => self::STATUS_SERVER,
            $syslog => self::STATUS_SYSLOG,
            default => self::STATUS_OFF,
        };

        return self::row('logging', $status, []);
    }

    /**
     * @param list<string> $hints
     * @return array{tab: string, status: string, hints: list<string>, number: int, total: int}
     */
    private static function row(string $tab, string $status, array $hints, int $number = 0, int $total = 0): array
    {
        return ['tab' => $tab, 'status' => $status, 'hints' => $hints, 'number' => $number, 'total' => $total];
    }
}
