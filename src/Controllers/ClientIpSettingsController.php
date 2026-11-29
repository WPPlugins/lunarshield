<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\RendererInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\ClientIp\CloudflareRangesStoreInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Settings\WpOptionsSettingsRepository;
use MoonBaseOneIT\LunarShield\Services\ClientIp\ClientIpPolicy;
use MoonBaseOneIT\LunarShield\Services\ClientIp\ClientIpSettings;
use MoonBaseOneIT\LunarShield\Services\ClientIp\CloudflareRanges;
use MoonBaseOneIT\LunarShield\Services\ClientIp\CloudflareRangeSource;
use MoonBaseOneIT\LunarShield\Services\IpResolver;

/**
 * "Client IP detection" section of the settings page, plus the one-click
 * "Use Cloudflare settings" action. Values are validated by ClientIpSettings when the
 * settings form is saved (SettingsController::sanitizeState).
 */
final class ClientIpSettingsController
{
    public const SECTION = 'lunarshield_client_ip_section';
    public const ACTION_USE_CLOUDFLARE = 'lunarshield_use_cloudflare';

    private const PAGE_SLUG = 'lunarshield';
    private const CAPABILITY = 'manage_options';
    private const TEMPLATE = 'admin/settings-page.php';

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly RendererInterface $renderer,
        private readonly IpResolver $ipResolver,
        private readonly CloudflareRangesStoreInterface $cloudflareRanges
    ) {
    }

    public function registerFields(): void
    {
        add_settings_section(self::SECTION, __('Client IP detection', 'lunarshield'), static fn () => null, SettingsTabs::page('visitor-ip'));

        $fields = [
            'client_ip_status' => [__('Detected IP', 'lunarshield'), 'renderStatusField'],
            'client_ip_source' => [__('Client IP source', 'lunarshield'), 'renderSourceField'],
            'trust_cloudflare' => [__('Trust Cloudflare', 'lunarshield'), 'renderTrustCloudflareField'],
            'cloudflare_ranges_auto_update' => [__('Update Cloudflare ranges', 'lunarshield'), 'renderCloudflareRangesUpdateField'],
            'trusted_proxies' => [__('Trusted proxies', 'lunarshield'), 'renderTrustedProxiesField'],
        ];

        foreach ($fields as $id => [$title, $method]) {
            add_settings_field($id, $title, [$this, $method], SettingsTabs::page('visitor-ip'), self::SECTION);
        }
    }

    public function renderStatusField(): void
    {
        $source = (string) $this->settings->get('client_ip_source', ClientIpPolicy::SOURCE_REMOTE_ADDR);
        $trustCloudflare = (bool) $this->settings->get('trust_cloudflare', false);
        $trustedProxies = $this->settings->get('trusted_proxies', []);

        $cloudflareConfigured = $source === ClientIpPolicy::SOURCE_CF_CONNECTING_IP && $trustCloudflare;

        $this->renderField('client_ip_status', [
            'field' => 'client_ip_status',
            'connection_ip' => $this->ipResolver->connectionAddress(),
            'client_ip' => $this->ipResolver->resolve(),
            'suggest_cloudflare' => $this->ipResolver->connectionIsFromCloudflare() && !$cloudflareConfigured,
            'header_without_trusted_proxies' => $source !== ClientIpPolicy::SOURCE_REMOTE_ADDR
                && !$trustCloudflare
                && (!is_array($trustedProxies) || $trustedProxies === []),
            'use_cloudflare_url' => wp_nonce_url(
                admin_url('admin-post.php?action=' . self::ACTION_USE_CLOUDFLARE),
                self::ACTION_USE_CLOUDFLARE
            ),
        ]);
    }

    public function renderSourceField(): void
    {
        $this->renderField('select', [
            'field' => 'client_ip_source',
            'value' => (string) $this->settings->get('client_ip_source', ClientIpPolicy::SOURCE_REMOTE_ADDR),
            'options' => [
                ClientIpPolicy::SOURCE_REMOTE_ADDR => __('Connection address (default)', 'lunarshield'),
                ClientIpPolicy::SOURCE_CF_CONNECTING_IP => __('Cloudflare (CF-Connecting-IP)', 'lunarshield'),
                ClientIpPolicy::SOURCE_X_FORWARDED_FOR => __('X-Forwarded-For', 'lunarshield'),
                ClientIpPolicy::SOURCE_X_REAL_IP => __('X-Real-IP', 'lunarshield'),
            ],
            'description' => __('Where to find the visitor\'s real IP. Keep the default unless this site is behind Cloudflare, a load balancer or a reverse proxy. A header is only used for requests that arrive from a trusted proxy below.', 'lunarshield'),
        ]);
    }

    public function renderTrustCloudflareField(): void
    {
        $this->renderField('toggle', [
            'field' => 'trust_cloudflare',
            'enabled' => (bool) $this->settings->get('trust_cloudflare', false),
            'description' => __('Treat Cloudflare\'s published IP ranges as trusted proxies. Turn on only if this site\'s traffic goes through Cloudflare\'s proxy (orange cloud).', 'lunarshield'),
        ]);
    }

    public function renderCloudflareRangesUpdateField(): void
    {
        $enabled = (bool) $this->settings->get(CloudflareRangeSource::SETTING, false);

        $this->renderField('toggle', [
            'field' => CloudflareRangeSource::SETTING,
            'enabled' => $enabled,
            'description' => __('Download Cloudflare\'s current IP ranges from api.cloudflare.com once a week, so a new Cloudflare range is trusted before the next LunarShield update. Only used when Trust Cloudflare is on. No information about this site is sent.', 'lunarshield'),
            'status' => $this->cloudflareRangesStatus($enabled),
        ]);
    }

    public function renderTrustedProxiesField(): void
    {
        $this->renderField('textarea', [
            'field' => 'trusted_proxies',
            'value' => ClientIpSettings::toText($this->settings->get('trusted_proxies', [])),
            'description' => __('IP addresses or ranges (CIDR) of your own proxies or load balancers, one per line. Example: 10.0.0.0/8', 'lunarshield'),
        ]);
    }

    public function handleUseCloudflare(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'lunarshield'));
            return;
        }

        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if (!wp_verify_nonce($nonce, self::ACTION_USE_CLOUDFLARE)) {
            wp_die(esc_html__('Security check failed.', 'lunarshield'));
            return;
        }

        $this->settings->replace(array_merge($this->settings->getAll(), [
            'client_ip_source' => ClientIpPolicy::SOURCE_CF_CONNECTING_IP,
            'trust_cloudflare' => true,
        ]));

        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE_SLUG . '&tab=visitor-ip'));
    }

    private function cloudflareRangesStatus(bool $enabled): string
    {
        $bundled = sprintf(
            /* translators: %s: date the bundled list was last checked, YYYY-MM-DD */
            __('Using the list bundled with LunarShield (checked %s).', 'lunarshield'),
            CloudflareRanges::CHECKED_ON
        );

        if (!$enabled) {
            return $bundled;
        }

        $fetchedAt = $this->cloudflareRanges->fetchedAt();
        $status = $fetchedAt > 0 && $this->cloudflareRanges->cidrs() !== []
            ? sprintf(
                /* translators: %s: date and time of the last successful download */
                __('Using the list downloaded from Cloudflare on %s.', 'lunarshield'),
                (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), $fetchedAt)
            )
            : __('Not downloaded yet.', 'lunarshield') . ' ' . $bundled;

        $error = $this->cloudflareRanges->lastError();
        if ($error !== '') {
            $status .= ' ' . sprintf(
                /* translators: %s: error message */
                __('The last update failed: %s', 'lunarshield'),
                $error
            );
        }

        return $status;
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
