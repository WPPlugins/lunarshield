<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\RendererInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Settings\WpOptionsSettingsRepository;
use MoonBaseOneIT\LunarShield\Services\ClientIp\ClientIpPolicy;
use MoonBaseOneIT\LunarShield\Services\ClientIp\ClientIpSettings;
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
        private readonly IpResolver $ipResolver
    ) {
    }

    public function registerFields(): void
    {
        add_settings_section(self::SECTION, __('Client IP detection', 'lunarshield'), static fn () => null, self::PAGE_SLUG);

        $fields = [
            'client_ip_status' => [__('Detected IP', 'lunarshield'), 'renderStatusField'],
            'client_ip_source' => [__('Client IP source', 'lunarshield'), 'renderSourceField'],
            'trust_cloudflare' => [__('Trust Cloudflare', 'lunarshield'), 'renderTrustCloudflareField'],
            'trusted_proxies' => [__('Trusted proxies', 'lunarshield'), 'renderTrustedProxiesField'],
        ];

        foreach ($fields as $id => [$title, $method]) {
            add_settings_field($id, $title, [$this, $method], self::PAGE_SLUG, self::SECTION);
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

        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE_SLUG));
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
