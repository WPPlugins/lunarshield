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
use MoonBaseOneIT\LunarShield\Services\ClientIp\VisitorRoute;
use MoonBaseOneIT\LunarShield\Services\IpResolver;

/**
 * The Visitor IP tab: "How do visitors reach your site?", what LunarShield detected from the
 * admin's own request, and the proxy details in an Advanced section, plus the one-click
 * "Use Cloudflare settings" action. The answer is mapped onto the stored settings by
 * VisitorRoute when the settings form is saved (SettingsController::sanitizeState).
 */
final class ClientIpSettingsController
{
    public const SECTION = 'lunarshield_client_ip_section';
    public const ADVANCED_SECTION = 'lunarshield_client_ip_advanced';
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
        $page = SettingsTabs::page('visitor-ip');

        add_settings_section(self::SECTION, __('How visitors reach your site', 'lunarshield'), static fn () => null, $page);
        $this->addFields(self::SECTION, [
            VisitorRoute::FIELD => [__('How do visitors reach your site?', 'lunarshield'), 'renderRouteField'],
            'client_ip_status' => [__('What we see', 'lunarshield'), 'renderStatusField'],
            'client_ip_seen' => [__('Your IP as LunarShield sees it', 'lunarshield'), 'renderSeenField'],
        ]);

        // A <details> element around the section (WordPress 6.1+ before/after_section), so the
        // proxy details stay out of the way without any script.
        $open = $this->route() === VisitorRoute::PROXY ? ' open' : '';
        add_settings_section(self::ADVANCED_SECTION, '', static fn () => null, $page, [
            'before_section' => '<details class="lunarshield-advanced"' . $open . '><summary>' . esc_html__('Advanced', 'lunarshield') . '</summary>',
            'after_section' => '</details>',
        ]);
        $this->addFields(self::ADVANCED_SECTION, [
            'client_ip_source' => [__('Header with the visitor\'s address', 'lunarshield'), 'renderSourceField'],
            'trusted_proxies' => [__('Your proxies\' addresses', 'lunarshield'), 'renderTrustedProxiesField'],
            'trust_cloudflare' => [__('Also trust Cloudflare', 'lunarshield'), 'renderTrustCloudflareField'],
            CloudflareRangeSource::SETTING => [__('Keep Cloudflare\'s address list up to date', 'lunarshield'), 'renderCloudflareRangesUpdateField'],
        ]);
    }

    public function renderRouteField(): void
    {
        $route = $this->route();
        $detected = $this->ipResolver->connectionRoute();
        $choices = [
            VisitorRoute::DIRECT => [
                __('Directly (most sites)', 'lunarshield'),
                __('Visitors connect straight to your web server. Choose this unless your site uses one of the services below.', 'lunarshield'),
            ],
            VisitorRoute::CLOUDFLARE => [
                __('Through Cloudflare', 'lunarshield'),
                __('Your domain uses Cloudflare\'s proxy (the orange cloud in Cloudflare\'s DNS settings).', 'lunarshield'),
            ],
            VisitorRoute::PROXY => [
                __('Through another proxy or load balancer', 'lunarshield'),
                __('For example a load balancer, a website firewall, or a reverse proxy your host runs in front of WordPress. Fill in the details under Advanced.', 'lunarshield'),
            ],
        ];

        $options = [];
        foreach ($choices as $value => [$label, $hint]) {
            if ($value === $detected) {
                /* translators: %s: one of the answers to "How do visitors reach your site?" */
                $label = sprintf(__('%s (recommended)', 'lunarshield'), $label);
            }
            $options[] = ['value' => $value, 'label' => $label, 'hint' => $hint];
        }

        $this->renderField('radios', [
            'field' => VisitorRoute::FIELD,
            'legend' => __('How do visitors reach your site?', 'lunarshield'),
            'value' => $route,
            'options' => $options,
            'proxy_without_addresses' => VisitorRoute::proxyWithoutAddresses($this->settings->getAll()),
        ]);
    }

    public function renderStatusField(): void
    {
        $route = $this->route();
        $detected = $this->ipResolver->connectionRoute();

        $this->renderField('client_ip_status', [
            'field' => 'client_ip_status',
            'detected' => $detected,
            'connection_ip' => $this->ipResolver->connectionAddress(),
            'mismatch' => $detected !== $route,
            'suggest_cloudflare' => $detected === VisitorRoute::CLOUDFLARE && $route !== VisitorRoute::CLOUDFLARE,
            'use_cloudflare_url' => wp_nonce_url(
                admin_url('admin-post.php?action=' . self::ACTION_USE_CLOUDFLARE),
                self::ACTION_USE_CLOUDFLARE
            ),
        ]);
    }

    public function renderSeenField(): void
    {
        $this->renderField('client_ip_seen', [
            'field' => 'client_ip_seen',
            'client_ip' => $this->ipResolver->resolve(),
            'description' => __('In another browser tab, search for "what is my IP": it should show the same address. If it doesn\'t, LunarShield is seeing your proxy instead of you, and your answer above needs changing.', 'lunarshield'),
        ]);
    }

    public function renderSourceField(): void
    {
        $stored = (string) $this->settings->get('client_ip_source', ClientIpPolicy::SOURCE_REMOTE_ADDR);

        $this->renderField('select', [
            'field' => 'client_ip_source',
            'value' => $this->route() === VisitorRoute::PROXY && in_array($stored, VisitorRoute::PROXY_HEADERS, true)
                ? $stored
                : VisitorRoute::PROXY_HEADERS[0],
            'options' => [
                ClientIpPolicy::SOURCE_X_FORWARDED_FOR => __('X-Forwarded-For (most proxies)', 'lunarshield'),
                ClientIpPolicy::SOURCE_X_REAL_IP => __('X-Real-IP', 'lunarshield'),
                ClientIpPolicy::SOURCE_CF_CONNECTING_IP => __('CF-Connecting-IP (Cloudflare in front of your own proxy)', 'lunarshield'),
            ],
            'description' => __('The header your proxy adds with the visitor\'s real address. If you aren\'t sure, ask your host; X-Forwarded-For is the most common. Only used with "another proxy".', 'lunarshield'),
        ]);
    }

    public function renderTrustCloudflareField(): void
    {
        // Implied by "Through Cloudflare"; shown ticked only for "another proxy", so switching
        // away from Cloudflare doesn't quietly keep trusting it.
        $this->renderField('toggle', [
            'field' => 'trust_cloudflare',
            'enabled' => $this->route() === VisitorRoute::PROXY && (bool) $this->settings->get('trust_cloudflare', false),
            'description' => __('Turn on if Cloudflare sits in front of your own proxy.', 'lunarshield'),
        ]);
    }

    public function renderCloudflareRangesUpdateField(): void
    {
        $enabled = (bool) $this->settings->get(CloudflareRangeSource::SETTING, false);

        $this->renderField('toggle', [
            'field' => CloudflareRangeSource::SETTING,
            'enabled' => $enabled,
            'description' => __('Downloads Cloudflare\'s current list of addresses from api.cloudflare.com once a week, so new Cloudflare servers are recognized before the next LunarShield update. Nothing about your site is sent. Only used with Cloudflare.', 'lunarshield'),
            'status' => $this->cloudflareRangesStatus($enabled),
        ]);
    }

    public function renderTrustedProxiesField(): void
    {
        $this->renderField('textarea', [
            'field' => 'trusted_proxies',
            'value' => ClientIpSettings::toText($this->settings->get('trusted_proxies', [])),
            'description' => __('IP addresses or ranges of your proxies or load balancers, one per line (for example 10.0.0.0/8). LunarShield only reads the header when a request really comes from one of these, so visitors can\'t fake their address.', 'lunarshield'),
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

        // The flag shows a confirmation on the tab (IpNoticeController).
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE_SLUG . '&tab=visitor-ip&' . IpNoticeController::APPLIED_ARG . '=1'));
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

    private function route(): string
    {
        return VisitorRoute::fromSettings($this->settings->getAll());
    }

    /**
     * @param array<string, array{0: string, 1: string}> $fields id => [title, render method]
     */
    private function addFields(string $section, array $fields): void
    {
        // Every single-input field gets label_for, so WordPress prints its title as a real <label>
        // (WCAG 1.3.1, 4.1.2). The route is a radio group with its own legend; status and "seen"
        // are text, not inputs.
        $notSingleInputs = [VisitorRoute::FIELD, 'client_ip_status', 'client_ip_seen'];
        foreach ($fields as $id => [$title, $method]) {
            $args = in_array($id, $notSingleInputs, true) ? [] : ['label_for' => 'lunarshield_' . $id];
            add_settings_field($id, $title, [$this, $method], SettingsTabs::page('visitor-ip'), $section, $args);
        }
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
