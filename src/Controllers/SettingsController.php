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
use MoonBaseOneIT\LunarShield\Services\IpResolver;
use MoonBaseOneIT\LunarShield\Services\Settings\AtAGlance;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogSettings;


final class SettingsController
{
    private const PAGE_SLUG = 'lunarshield';
    private const CAPABILITY = 'manage_options';
    private const SETTINGS_GROUP = 'lunarshield_settings_group';

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly RendererInterface $renderer,
        private readonly ReportsController $reportsController,
        private readonly IpResolver $ipResolver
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
            __('Hardening', 'lunarshield'),
            static fn () => null,
            SettingsTabs::page('hardening')
        );

        add_settings_field(
            'hide_wp_version',
            __('Hide your WordPress version', 'lunarshield'),
            [$this, 'renderHideVersionField'],
            SettingsTabs::page('hardening'),
            'lunarshield_security_section',
            ['label_for' => 'lunarshield_hide_wp_version']
        );

        add_settings_field(
            'disable_uploads_php_execution',
            __('Block PHP in the uploads folder', 'lunarshield'),
            [$this, 'renderDisableUploadsPhpExecutionField'],
            SettingsTabs::page('hardening'),
            'lunarshield_security_section',
            ['label_for' => 'lunarshield_disable_uploads_php_execution']
        );

        // Rate Limiter
        add_settings_section(
            'lunarshield_rate_limiter_section',
            __('Limit login attempts', 'lunarshield'),
            static fn () => null,
            SettingsTabs::page('login')
        );

        add_settings_field(
            'rate_limiter_enabled',
            __('Limit login attempts', 'lunarshield'),
            [$this, 'renderRateLimiterEnabledField'],
            SettingsTabs::page('login'),
            'lunarshield_rate_limiter_section',
            ['label_for' => 'lunarshield_rate_limiter_enabled']
        );

        add_settings_field(
            'rate_limiter_attempts',
            __('Wrong passwords allowed', 'lunarshield'),
            [$this, 'renderRateLimiterAttemptsField'],
            SettingsTabs::page('login'),
            'lunarshield_rate_limiter_section',
            ['label_for' => 'lunarshield_rate_limiter_attempts']
        );

        add_settings_field(
            'rate_limiter_window_seconds',
            __('Counting period (seconds)', 'lunarshield'),
            [$this, 'renderRateLimiterWindowField'],
            SettingsTabs::page('login'),
            'lunarshield_rate_limiter_section',
            ['label_for' => 'lunarshield_rate_limiter_window_seconds']
        );

        // Logging
        add_settings_section(
            'lunarshield_logging_section',
            __('Server log', 'lunarshield'),
            static fn () => null,
            SettingsTabs::page('logging')
        );

        add_settings_field(
            'logging_enabled',
            __('Write events to the server log', 'lunarshield'),
            [$this, 'renderLoggingEnabledField'],
            SettingsTabs::page('logging'),
            'lunarshield_logging_section',
            ['label_for' => 'lunarshield_logging_enabled']
        );

        add_settings_field(
            'logging_level',
            __('Which events', 'lunarshield'),
            [$this, 'renderLoggingLevelField'],
            SettingsTabs::page('logging'),
            'lunarshield_logging_section',
            ['label_for' => 'lunarshield_logging_level']
        );

        // Reports
        add_settings_section(
            'lunarshield_reports_section',
            __('Security event history', 'lunarshield'),
            static fn () => null,
            SettingsTabs::page('reports-privacy')
        );

        add_settings_field(
            EventRetention::SETTING,
            __('Keep events for (days)', 'lunarshield'),
            [$this, 'renderEventRetentionField'],
            SettingsTabs::page('reports-privacy'),
            'lunarshield_reports_section',
            ['label_for' => 'lunarshield_' . EventRetention::SETTING]
        );

        add_settings_field(
            'anonymize_ips',
            __('Shorten IP addresses', 'lunarshield'),
            [$this, 'renderAnonymizeIpsField'],
            SettingsTabs::page('reports-privacy'),
            'lunarshield_reports_section',
            ['label_for' => 'lunarshield_anonymize_ips']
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

        // A tab's form sends only that tab's fields (an unticked checkbox sends nothing), so a
        // save from a tab may change only the settings that tab owns. Without the marker (code or
        // WP-CLI calling update_option() with the whole state), every setting is validated.
        $tab = null;
        if (array_key_exists(SettingsTabs::FIELD, $inputArr)) {
            $tab = SettingsTabs::known($inputArr[SettingsTabs::FIELD]);
            unset($inputArr[SettingsTabs::FIELD]);
            if ($tab === null) {
                return $current;
            }
        }
        $stored = $current;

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
        $current = array_merge($current, SyslogSettings::sanitize($inputArr, $current));
        unset($current[SettingsTabs::FIELD]);

        if ($tab === null) {
            return $current;
        }

        $owned = array_flip(SettingsTabs::keys($tab));

        return array_merge($stored, array_intersect_key($current, $owned));
    }

    public function renderHideVersionField(): void
    {
        $state = $this->settings->getAll();
        $this->renderer->render('admin/settings-page.php', [
            'field' => 'hide_wp_version',
            'enabled' => (bool) ($state['hide_wp_version'] ?? true),
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'mode' => 'field_only',
            'description' => __('Removes the WordPress version number from your pages, so attackers can\'t easily tell which version you run. Recommended: on.', 'lunarshield'),
        ]);
    }

    public function renderPage(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to access this page.', 'lunarshield'));
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: picks which allowlisted tab to show.
        $tab = SettingsTabs::current(isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : null);

        $this->renderer->render('admin/settings-page.php', [
            'mode' => 'page',
            'page_slug' => self::PAGE_SLUG,
            'settings_group' => self::SETTINGS_GROUP,
            'state' => $this->settings->getAll(),
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'tab' => $tab,
            'tab_page' => SettingsTabs::page($tab),
            'tab_field' => SettingsTabs::FIELD,
            'intro' => SettingsTabs::intro($tab),
            'tabs' => array_map(fn (string $slug): array => [
                'slug' => $slug,
                'label' => SettingsTabs::label($slug),
                'url' => $this->tabUrl($slug),
                'current' => $slug === $tab,
            ], SettingsTabs::slugs()),
            'glance' => $tab === SettingsTabs::DEFAULT ? $this->glance() : [],
        ]);
    }

    /**
     * The "At a glance" rows (Settings v2 S4), shown on the first tab only.
     *
     * @return list<array{tab: string, label: string, url: ?string, status: string, hints: list<string>, number: int, total: int}>
     */
    private function glance(): array
    {
        // Set by WordPress from SERVER_SOFTWARE (wp-includes/vars.php).
        $isNginx = !empty($GLOBALS['is_nginx']);
        $rows = AtAGlance::rows(
            $this->settings->getAll(),
            $this->ipResolver->connectionRoute(),
            $isNginx,
            $this->ipResolver->finding(),
            SiteEnvironment::isLive()
        );

        return array_map(fn (array $row): array => $row + [
            'label' => SettingsTabs::label($row['tab']),
            'url' => $row['tab'] === SettingsTabs::DEFAULT ? null : $this->tabUrl($row['tab']),
        ], $rows);
    }

    private function tabUrl(string $slug): string
    {
        return add_query_arg(['tab' => $slug], admin_url('admin.php?page=' . self::PAGE_SLUG));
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

        // Screen readers don't read out a notice that arrives with the page ("Settings saved.",
        // a syslog test result); this script announces it with wp.a11y.speak().
        if ($hook === 'toplevel_page_' . self::PAGE_SLUG) {
            wp_enqueue_script(
                'lunarshield-settings-notices',
                plugins_url('../../assets/js/settings-notices.js', __FILE__),
                ['wp-a11y'],
                LUNARSHIELD_VERSION,
                ['in_footer' => true, 'strategy' => 'defer']
            );
        }
    }

    public function renderDisableUploadsPhpExecutionField(): void
    {
        $state = $this->settings->getAll();

        $this->renderer->render('admin/settings-page.php', [
            'field' => 'disable_uploads_php_execution',
            'enabled' => (bool) ($state['disable_uploads_php_execution'] ?? false),
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'mode' => 'field_only',
            'description' => __('Stops PHP files in your uploads folder from running. Attackers who manage to upload a file often try to run it from there. Recommended: on. Works on Apache, LiteSpeed and IIS servers; on Nginx, your host has to add a rule (see Help).', 'lunarshield'),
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
            'description' => __('Pauses logins from an address that gets the password wrong too many times, which stops password-guessing bots. Recommended: on. The pause ends by itself, and you can lift it early from the Reports page.', 'lunarshield'),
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
            'description' => __('How many failed logins an address gets before it is paused. Recommended: 5. Lower is stricter; raise it if your users often mistype.', 'lunarshield'),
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
            'description' => __('How long LunarShield keeps its record of logins and setting changes for the Reports page. Older events are deleted daily. Recommended: 30.', 'lunarshield'),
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
            'description' => __('Saves addresses without their last part (203.0.113.77 becomes 203.0.113.0), so stored events no longer point to one person. Turn on if your privacy policy or local law asks for it. Blocking still uses the full address.', 'lunarshield'),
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
            'description' => __('How long failed logins are counted, starting from the first one. An address that reaches the limit stays paused until this period ends. Recommended: 300 (5 minutes).', 'lunarshield'),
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
            'description' => __('Adds security events to your server\'s PHP error log, where your host or monitoring tools can pick them up. Optional: most sites can leave this off.', 'lunarshield'),
        ]);
    }

    public function renderLoggingLevelField(): void
    {
        $state = $this->settings->getAll();

        $this->renderer->render('admin/settings-page.php', [
            'mode' => 'field_only',
            'type' => 'select',
            'field' => 'logging_level',
            'value' => self::loggingChoice((string) ($state['logging_level'] ?? 'warning')),
            // Events only use info, notice and warning; any PSR-3 level stays valid when stored.
            'options' => [
                'info' => __('Everything, including successful logins', 'lunarshield'),
                'notice' => __('Failed logins, blocks and setting changes', 'lunarshield'),
                'warning' => __('Blocked logins only (recommended)', 'lunarshield'),
            ],
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
            'description' => __('Problems LunarShield runs into are always included.', 'lunarshield'),
        ]);
    }

    /**
     * The "Which events" choice closest to a stored PSR-3 level: below info shows as everything,
     * above warning (or unknown) as blocked logins only.
     */
    private static function loggingChoice(string $level): string
    {
        return match ($level) {
            'debug', 'info' => 'info',
            'notice' => 'notice',
            default => 'warning',
        };
    }
}
