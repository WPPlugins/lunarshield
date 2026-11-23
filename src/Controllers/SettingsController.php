<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\RendererInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Settings\WpOptionsSettingsRepository;
use MoonBaseOneIT\LunarShield\Controllers\ReportsController;
use MoonBaseOneIT\LunarShield\Application\Services\EventRetention;
use MoonBaseOneIT\LunarShield\Services\ClientIp\ClientIpSettings;


final class SettingsController
{
    private const PAGE_SLUG = 'lunarshield';
    private const CAPABILITY = 'manage_options';
    private const SETTINGS_GROUP = 'lunarshield_settings_group';

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly RendererInterface $renderer,
        private readonly ReportsController $reportsController
    ) {
    }

    public function registerMenu(): void
    {
        add_menu_page(
            'LunarShield',
            'LunarShield',
            self::CAPABILITY,
            self::PAGE_SLUG,
            [$this, 'renderPage'],
            'dashicons-shield',
            81
        );

        // “Settings” submenu (points to the same page)
        add_submenu_page(
            self::PAGE_SLUG,
            __('Settings', 'lunarshield'),
            __('Settings', 'lunarshield'),
            self::CAPABILITY,
            self::PAGE_SLUG,
            [$this, 'renderPage']
        );

        // Reports submenu
        $this->reportsController->registerMenu();
    }

    public function registerSettings(): void
    {
        register_setting(self::SETTINGS_GROUP, WpOptionsSettingsRepository::OPTION_KEY, [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitizeState'],
            'default' => $this->settings->getAll(),
        ]);

        add_settings_section(
            'lunarshield_security_section',
            'Security Hardening',
            static fn () => null,
            self::PAGE_SLUG
        );

        add_settings_field(
            'hide_wp_version',
            'Hide WordPress Version',
            [$this, 'renderHideVersionField'],
            self::PAGE_SLUG,
            'lunarshield_security_section'
        );

        add_settings_field(
            'disable_uploads_php_execution',
            'Disable PHP execution in uploads',
            [$this, 'renderDisableUploadsPhpExecutionField'],
            self::PAGE_SLUG,
            'lunarshield_security_section'
        );

        // Rate Limiter
        add_settings_section(
            'lunarshield_rate_limiter_section',
            'Rate Limiter',
            static fn () => null,
            self::PAGE_SLUG
        );

        add_settings_field(
            'rate_limiter_enabled',
            'Enable Rate Limiter',
            [$this, 'renderRateLimiterEnabledField'],
            self::PAGE_SLUG,
            'lunarshield_rate_limiter_section'
        );

        add_settings_field(
            'rate_limiter_attempts',
            'Max attempts',
            [$this, 'renderRateLimiterAttemptsField'],
            self::PAGE_SLUG,
            'lunarshield_rate_limiter_section'
        );

        add_settings_field(
            'rate_limiter_window_seconds',
            'Window (seconds)',
            [$this, 'renderRateLimiterWindowField'],
            self::PAGE_SLUG,
            'lunarshield_rate_limiter_section'
        );

        // Logging
        add_settings_section(
            'lunarshield_logging_section',
            'Logging',
            static fn () => null,
            self::PAGE_SLUG
        );

        add_settings_field(
            'logging_enabled',
            'Enable Logging',
            [$this, 'renderLoggingEnabledField'],
            self::PAGE_SLUG,
            'lunarshield_logging_section'
        );

        add_settings_field(
            'logging_level',
            'Minimum level',
            [$this, 'renderLoggingLevelField'],
            self::PAGE_SLUG,
            'lunarshield_logging_section'
        );

        // Reports
        add_settings_section(
            'lunarshield_reports_section',
            __('Reports', 'lunarshield'),
            static fn () => null,
            self::PAGE_SLUG
        );

        add_settings_field(
            EventRetention::SETTING,
            __('Keep security events (days)', 'lunarshield'),
            [$this, 'renderEventRetentionField'],
            self::PAGE_SLUG,
            'lunarshield_reports_section'
        );

        add_settings_field(
            'anonymize_ips',
            __('Anonymize IP addresses', 'lunarshield'),
            [$this, 'renderAnonymizeIpsField'],
            self::PAGE_SLUG,
            'lunarshield_reports_section'
        );

    }

    /**
     * @param mixed $input
     * @return array<string, mixed>
     */
    public function sanitizeState(mixed $input): array
    {
        $current = $this->settings->getAll();

        if (!current_user_can(self::CAPABILITY)) {
            return $current;
        }

        $inputArr = is_array($input) ? $input : [];

        $current['hide_wp_version'] =
            isset($inputArr['hide_wp_version']) && (bool) $inputArr['hide_wp_version'];

        $current['disable_uploads_php_execution'] =
            isset($inputArr['disable_uploads_php_execution']) && (bool) $inputArr['disable_uploads_php_execution'];

        $current['rate_limiter_enabled'] =
            isset($inputArr['rate_limiter_enabled']) && (bool) $inputArr['rate_limiter_enabled'];

        $current['rate_limiter_attempts'] =
            isset($inputArr['rate_limiter_attempts'])
            ? max(1, min(50, (int) $inputArr['rate_limiter_attempts']))
            : (int) ($current['rate_limiter_attempts'] ?? 5);

        $current['rate_limiter_window_seconds'] =
            isset($inputArr['rate_limiter_window_seconds'])
            ? max(30, min(86400, (int) $inputArr['rate_limiter_window_seconds']))
            : (int) ($current['rate_limiter_window_seconds'] ?? 300);

        $current['logging_enabled'] =
            isset($inputArr['logging_enabled']) && (bool) $inputArr['logging_enabled'];

        $allowedLevels = [
            'debug',
            'info',
            'notice',
            'warning',
            'error',
            'critical',
            'alert',
            'emergency',
        ];

        $level = isset($inputArr['logging_level']) ? (string) $inputArr['logging_level'] : (string) ($current['logging_level'] ?? 'warning');
        $current['logging_level'] = in_array($level, $allowedLevels, true) ? $level : 'warning';

        if (array_key_exists(EventRetention::SETTING, $inputArr)) {
            $current[EventRetention::SETTING] = EventRetention::clampDays($inputArr[EventRetention::SETTING]);
        }

        $current['anonymize_ips'] = isset($inputArr['anonymize_ips']) && (bool) $inputArr['anonymize_ips'];

        $current = array_merge($current, ClientIpSettings::sanitize($inputArr, $current));

        return $current;
    }

    public function renderHideVersionField(): void
    {
        $state = $this->settings->getAll();
        $this->renderer->render('admin/settings-page.php', [
            'field' => 'hide_wp_version',
            'enabled' => (bool) ($state['hide_wp_version'] ?? true),
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'mode' => 'field_only',
            'description' => 'Hides WordPress version output (generator meta / feeds) and removes the <code>?ver=</code> query string from enqueued scripts and styles. Note: some caching/CDN setups use <code>?ver=</code> for cache-busting.',
        ]);
    }

    public function renderPage(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to access this page.', 'lunarshield'));
        }

        $this->renderer->render('admin/settings-page.php', [
            'mode' => 'page',
            'page_slug' => self::PAGE_SLUG,
            'settings_group' => self::SETTINGS_GROUP,
            'state' => $this->settings->getAll(),
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
        ]);
    }

    public function enqueueAssets(string $hook): void
    {
        if (!str_starts_with($hook, 'toplevel_page_' . self::PAGE_SLUG)
            && !str_starts_with($hook, self::PAGE_SLUG . '_page_')) {
            return;
        }

        wp_enqueue_style(
            'lunarshield-admin',
            plugins_url('../../assets/css/admin.css', __FILE__),
            [],
            LUNARSHIELD_VERSION
        );
    }

    public function renderDisableUploadsPhpExecutionField(): void
    {
        $state = $this->settings->getAll();

        $this->renderer->render('admin/settings-page.php', [
            'field' => 'disable_uploads_php_execution',
            'enabled' => (bool) ($state['disable_uploads_php_execution'] ?? false),
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'mode' => 'field_only',
            'description' => 'Attempts to block PHP execution in /wp-content/uploads by writing .htaccess (Apache/LiteSpeed) and web.config (IIS). Nginx requires a server rule.',
        ]);
    }

    public function renderRateLimiterEnabledField(): void
    {
        $state = $this->settings->getAll();

        $this->renderer->render('admin/settings-page.php', [
            'mode' => 'field_only',
            'type' => 'toggle',
            'field' => 'rate_limiter_enabled',
            'enabled' => (bool) ($state['rate_limiter_enabled'] ?? false),
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'description' => 'Blocks login attempts after repeated failures from the same IP. More secure mode: counters do not reset on successful login.',
        ]);
    }

    public function renderRateLimiterAttemptsField(): void
    {
        $state = $this->settings->getAll();

        $this->renderer->render('admin/settings-page.php', [
            'mode' => 'field_only',
            'type' => 'number',
            'field' => 'rate_limiter_attempts',
            'value' => (int) ($state['rate_limiter_attempts'] ?? 5),
            'min' => 1,
            'max' => 50,
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'description' => 'Number of failed attempts allowed within the window.',
        ]);
    }

    public function renderEventRetentionField(): void
    {
        $state = $this->settings->getAll();

        $this->renderer->render('admin/settings-page.php', [
            'mode' => 'field_only',
            'type' => 'number',
            'field' => EventRetention::SETTING,
            'value' => EventRetention::clampDays($state[EventRetention::SETTING] ?? EventRetention::DEFAULT_DAYS),
            'min' => EventRetention::MIN_DAYS,
            'max' => EventRetention::MAX_DAYS,
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'description' => __('How long to keep security events (failed, blocked and successful logins). Older events are deleted daily.', 'lunarshield'),
        ]);
    }

    public function renderAnonymizeIpsField(): void
    {
        $state = $this->settings->getAll();

        $this->renderer->render('admin/settings-page.php', [
            'mode' => 'field_only',
            'type' => 'toggle',
            'field' => 'anonymize_ips',
            'enabled' => (bool) ($state['anonymize_ips'] ?? false),
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'description' => __('Store and log shortened IP addresses: the last part of an IPv4 address and most of an IPv6 address are removed (203.0.113.77 becomes 203.0.113.0). Reports then show networks instead of single visitors, and Unblock clears every blocked address in that network. Blocking still uses the full address. Events recorded before you turn this on keep their full IP until retention removes them.', 'lunarshield'),
        ]);
    }

    public function renderRateLimiterWindowField(): void
    {
        $state = $this->settings->getAll();

        $this->renderer->render('admin/settings-page.php', [
            'mode' => 'field_only',
            'type' => 'number',
            'field' => 'rate_limiter_window_seconds',
            'value' => (int) ($state['rate_limiter_window_seconds'] ?? 300),
            'min' => 30,
            'max' => 86400,
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'description' => 'Time window for counting failed attempts (in seconds).',
        ]);
    }

    public function renderLoggingEnabledField(): void
    {
        $state = $this->settings->getAll();

        $this->renderer->render('admin/settings-page.php', [
            'mode' => 'field_only',
            'type' => 'toggle',
            'field' => 'logging_enabled',
            'enabled' => (bool) ($state['logging_enabled'] ?? false),
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'description' => 'When enabled, LunarShield will write security events to the system log (PSR-3).',
        ]);
    }

    public function renderLoggingLevelField(): void
    {
        $state = $this->settings->getAll();

        $this->renderer->render('admin/settings-page.php', [
            'mode' => 'field_only',
            'type' => 'select',
            'field' => 'logging_level',
            'value' => (string) ($state['logging_level'] ?? 'warning'),
            'options' => [
                'debug' => 'Debug',
                'info' => 'Info',
                'notice' => 'Notice',
                'warning' => 'Warning',
                'error' => 'Error',
                'critical' => 'Critical',
                'alert' => 'Alert',
                'emergency' => 'Emergency',
            ],
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'description' => 'Minimum level to write to the system log.',
        ]);
    }



}
