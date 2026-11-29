<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Events;

defined('ABSPATH') || exit;

enum SecurityEventType: string
{
    case LoginFailed = 'login.failed';
    case LoginBlocked = 'login.blocked';
    case LoginSucceeded = 'login.succeeded';
    case IpUnblocked = 'ip.unblocked';
    case SettingsChanged = 'settings.changed';
    case UploadsProtectionChanged = 'uploads_protection.changed';
    case EventsExported = 'events.exported';

    /** A short human name, for the Reports page and the privacy export. */
    public function label(): string
    {
        return match ($this) {
            self::LoginFailed => __('Failed login', 'lunarshield'),
            self::LoginBlocked => __('Blocked login', 'lunarshield'),
            self::LoginSucceeded => __('Successful login', 'lunarshield'),
            self::IpUnblocked => __('IP unblocked', 'lunarshield'),
            self::SettingsChanged => __('Setting changed', 'lunarshield'),
            self::UploadsProtectionChanged => __('Uploads protection changed', 'lunarshield'),
            self::EventsExported => __('Events exported', 'lunarshield'),
        };
    }

    /**
     * PSR-3 level, used by log and syslog destinations.
     */
    public function severity(): string
    {
        return match ($this) {
            self::LoginBlocked => 'warning',
            self::LoginSucceeded => 'info',
            self::LoginFailed, self::IpUnblocked, self::SettingsChanged, self::UploadsProtectionChanged, self::EventsExported => 'notice',
        };
    }
}
