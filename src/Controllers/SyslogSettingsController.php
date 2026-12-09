<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\RendererInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Settings\WpOptionsSettingsRepository;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogConfig;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogDeliveryFailed;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogOutbox;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogSender;
use MoonBaseOneIT\LunarShield\Services\Syslog\SyslogSettings;

/**
 * "Remote syslog" section of the settings page, plus the "Send test event" action. Values are
 * validated by SyslogSettings when the settings form is saved (SettingsController::sanitizeState).
 */
final class SyslogSettingsController
{
    public const SECTION = 'lunarshield_syslog_section';
    public const ACTION_TEST = 'lunarshield_syslog_test';
    public const RESULT_ARG = 'lunarshield_syslog_test';

    public const RESULT_SENT = 'sent';
    public const RESULT_NOT_CONFIGURED = 'not_configured';

    private const PAGE_SLUG = 'lunarshield';
    private const CAPABILITY = 'manage_options';
    private const TEMPLATE = 'admin/settings-page.php';

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly RendererInterface $renderer,
        private readonly SyslogSender $sender,
        private readonly ClockInterface $clock,
        private readonly SyslogOutbox $outbox
    ) {
    }

    public function registerFields(): void
    {
        add_settings_section(self::SECTION, __('Remote syslog', 'lunarshield'), static fn () => null, SettingsTabs::page('logging'));

        $fields = [
            'syslog_enabled' => [__('Send events to a syslog server', 'lunarshield'), 'renderEnabledField'],
            'syslog_host' => [__('Server', 'lunarshield'), 'renderHostField'],
            'syslog_port' => [__('Port', 'lunarshield'), 'renderPortField'],
            'syslog_transport' => [__('Protocol', 'lunarshield'), 'renderTransportField'],
            'syslog_facility' => [__('Facility', 'lunarshield'), 'renderFacilityField'],
            'syslog_app_name' => [__('App name', 'lunarshield'), 'renderAppNameField'],
            'syslog_min_severity' => [__('Send', 'lunarshield'), 'renderMinSeverityField'],
            'syslog_status' => [__('Delivery status', 'lunarshield'), 'renderStatusField'],
            'syslog_test' => [__('Test', 'lunarshield'), 'renderTestField'],
        ];

        // Every single-input field gets label_for, so WordPress prints its title as a real <label>
        // (WCAG 1.3.1, 4.1.2); for a toggle that names the switch, not just "on/off".
        // Delivery status and the test button aren't inputs.
        $notInputs = ['syslog_status', 'syslog_test'];
        foreach ($fields as $id => [$title, $method]) {
            $args = in_array($id, $notInputs, true) ? [] : ['label_for' => 'lunarshield_' . $id];
            add_settings_field($id, $title, [$this, $method], SettingsTabs::page('logging'), self::SECTION, $args);
        }
    }

    public function renderEnabledField(): void
    {
        $this->renderField('toggle', [
            'field' => 'syslog_enabled',
            'enabled' => (bool) $this->value('syslog_enabled'),
            'description' => __('Send every security event to your own syslog server or SIEM within moments of it happening, in the standard RFC 5424 format. Events include IP addresses and usernames; that server keeps them under its own retention.', 'lunarshield'),
        ]);
    }

    public function renderHostField(): void
    {
        $this->renderField('text', [
            'field' => 'syslog_host',
            'value' => (string) $this->value('syslog_host'),
            'description' => __('Hostname or IP address of the syslog server, for example logs.example.com or 192.0.2.10. An IPv6 server must be entered by address.', 'lunarshield'),
        ]);
    }

    public function renderPortField(): void
    {
        $this->renderField('number', [
            'field' => 'syslog_port',
            'value' => (int) $this->value('syslog_port'),
            'min' => 1,
            'max' => 65535,
            'description' => __('Usually 514 for UDP and TCP, and 6514 for TLS.', 'lunarshield'),
        ]);
    }

    public function renderTransportField(): void
    {
        $this->renderField('select', [
            'field' => 'syslog_transport',
            'value' => (string) $this->value('syslog_transport'),
            'options' => [
                'tls' => __('TLS (encrypted, recommended)', 'lunarshield'),
                'tcp' => __('TCP', 'lunarshield'),
                'udp' => __('UDP', 'lunarshield'),
            ],
            'description' => __('TLS encrypts messages and checks the server\'s certificate, so use it whenever your server supports it. TCP and UDP aren\'t encrypted: use them only when the server is on a private network or VPN. UDP also can\'t tell whether a message arrived. Messages are sent after each page has loaded, and retried if the server is down, so none of these slow your site down.', 'lunarshield'),
        ]);
    }

    public function renderFacilityField(): void
    {
        $facilities = array_keys(SyslogConfig::FACILITIES);

        $this->renderField('select', [
            'field' => 'syslog_facility',
            'value' => (string) $this->value('syslog_facility'),
            'options' => array_combine($facilities, $facilities),
            'description' => __('Lets the server sort LunarShield\'s messages. Keep local0 unless your server expects another.', 'lunarshield'),
        ]);
    }

    public function renderAppNameField(): void
    {
        $this->renderField('text', [
            'field' => 'syslog_app_name',
            'value' => (string) $this->value('syslog_app_name'),
            'description' => __('Names this site\'s messages on the server. Letters, digits and punctuation, no spaces, up to 48 characters.', 'lunarshield'),
        ]);
    }

    public function renderMinSeverityField(): void
    {
        $this->renderField('select', [
            'field' => 'syslog_min_severity',
            'value' => (string) $this->value('syslog_min_severity'),
            'options' => [
                'info' => __('Everything, including successful logins', 'lunarshield'),
                'notice' => __('Failed logins, blocks and setting changes', 'lunarshield'),
                'warning' => __('Blocked logins only', 'lunarshield'),
            ],
            'description' => __('Only events sent from now on are forwarded; past events stay on the Reports page.', 'lunarshield'),
        ]);
    }

    /**
     * The last delivery, what is waiting and the last error, as fixed values (the error is one of
     * SyslogDeliveryFailed's reason words), so no server error text reaches the page.
     */
    public function renderStatusField(): void
    {
        if (SyslogSettings::config($this->settings->getAll()) === null) {
            $this->renderField('syslog_status', ['field' => 'syslog_status', 'on' => false]);

            return;
        }

        $state = $this->outbox->state();
        $ago = fn (int $time): string => $time > 0 ? human_time_diff($time, $this->clock->now()) : '';

        $this->renderField('syslog_status', [
            'field' => 'syslog_status',
            'on' => true,
            'delivered' => $ago($state->lastDeliveredAt),
            'waiting' => $this->outbox->waiting(),
            'error' => $state->lastError,
            'error_ago' => $ago($state->lastErrorAt),
        ]);
    }

    public function renderTestField(): void
    {
        $this->renderField('syslog_test', [
            'field' => 'syslog_test',
            'test_url' => wp_nonce_url(admin_url('admin-post.php?action=' . self::ACTION_TEST), self::ACTION_TEST),
            'result' => $this->submittedResult(),
        ]);
    }

    public function handleTest(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'lunarshield'));
            return;
        }

        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if (!wp_verify_nonce($nonce, self::ACTION_TEST)) {
            wp_die(esc_html__('Security check failed.', 'lunarshield'));
            return;
        }

        $config = SyslogSettings::config($this->settings->getAll());
        if ($config === null) {
            $result = self::RESULT_NOT_CONFIGURED;
        } else {
            try {
                $this->sender->sendTest($config, $this->clock->now());
                $result = self::RESULT_SENT;
            } catch (SyslogDeliveryFailed $e) {
                $result = $e->reason;
            }
        }

        wp_safe_redirect(add_query_arg(self::RESULT_ARG, $result, admin_url('admin.php?page=' . self::PAGE_SLUG . '&tab=logging')) . '#lunarshield-syslog');
    }

    /**
     * The result of the last test, from the redirect: one of a fixed set, or '' for none.
     */
    private function submittedResult(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only; an allowlisted word picks a message.
        $result = isset($_GET[self::RESULT_ARG]) ? sanitize_key(wp_unslash($_GET[self::RESULT_ARG])) : '';

        return in_array($result, [self::RESULT_SENT, self::RESULT_NOT_CONFIGURED, ...SyslogDeliveryFailed::REASONS], true) ? $result : '';
    }

    private function value(string $key): mixed
    {
        return $this->settings->get($key, SyslogSettings::DEFAULTS[$key]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderField(string $type, array $data): void
    {
        $this->renderer->render(self::TEMPLATE, array_merge($data, [
            'mode' => 'field_only',
            'type' => $type,
            'option_key' => WpOptionsSettingsRepository::OPTION_KEY,
        ]));
    }
}
