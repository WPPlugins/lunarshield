<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\NoticeDismissalStoreInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RendererInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Services\ClientIp\AutomaticClientIp;
use MoonBaseOneIT\LunarShield\Services\ClientIp\RouteMismatch;
use MoonBaseOneIT\LunarShield\Services\ClientIp\VisitorRoute;
use MoonBaseOneIT\LunarShield\Services\IpResolver;

/**
 * The admin notice shown when the admin's own visit shows that the Visitor IP answer is wrong
 * (Settings v2 S3), its dismiss link, and the confirmation after "Use Cloudflare settings".
 * Reads only the current request: no outside calls, no scheduled checks.
 */
final class IpNoticeController
{
    public const ACTION_DISMISS = 'lunarshield_dismiss_ip_notice';
    /** Added to the Visitor IP tab's URL by "Use Cloudflare settings". */
    public const APPLIED_ARG = 'lunarshield_cloudflare';
    public const KIND_UNCLEAR = 'unclear';
    public const KIND_NOT_REACHING = 'not_reaching';

    private const CAPABILITY = 'manage_options';
    private const TEMPLATE = 'admin/ip-notice.php';
    private const SETTINGS_SCREEN = 'toplevel_page_lunarshield';

    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly IpResolver $ipResolver,
        private readonly NoticeDismissalStoreInterface $dismissals,
        private readonly RendererInterface $renderer
    ) {
    }

    public function maybeShow(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            return;
        }

        $screen = get_current_screen();
        $screenId = is_object($screen) && isset($screen->id) ? (string) $screen->id : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: which tab is open.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        $onVisitorIpTab = $screenId === self::SETTINGS_SCREEN && $tab === 'visitor-ip';

        if ($onVisitorIpTab) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: a fixed confirmation after the nonce-checked action.
            if (isset($_GET[self::APPLIED_ARG]) && VisitorRoute::fromSettings($this->settings->getAll()) === VisitorRoute::CLOUDFLARE) {
                $this->renderer->render(self::TEMPLATE, ['kind' => 'cloudflare_applied']);
            }

            // "What LunarShield found" on the tab already explains any mismatch.
            return;
        }

        if (!$this->isShownOn($screenId)) {
            return;
        }

        $situation = $this->situation();
        if ($situation === null || $this->dismissals->dismissed(get_current_user_id(), get_current_blog_id()) === $situation['key']) {
            return;
        }

        $this->renderer->render(self::TEMPLATE, [
            'kind' => $situation['mismatch'],
            'proxy_ip' => $this->ipResolver->connectionAddress(),
            'settings_url' => admin_url('admin.php?page=lunarshield&tab=visitor-ip'),
            'use_cloudflare_url' => wp_nonce_url(
                admin_url('admin-post.php?action=' . ClientIpSettingsController::ACTION_USE_CLOUDFLARE),
                ClientIpSettingsController::ACTION_USE_CLOUDFLARE
            ),
            'dismiss_url' => wp_nonce_url(admin_url('admin-post.php?action=' . self::ACTION_DISMISS), self::ACTION_DISMISS),
        ]);
    }

    public function handleDismiss(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'lunarshield'));
            return;
        }

        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if (!wp_verify_nonce($nonce, self::ACTION_DISMISS)) {
            wp_die(esc_html__('Security check failed.', 'lunarshield'));
            return;
        }

        // The situation is worked out again from this request, not taken from the link.
        $situation = $this->situation();
        if ($situation !== null) {
            $this->dismissals->dismiss(get_current_user_id(), get_current_blog_id(), $situation['key']);
        }

        $back = wp_get_referer();
        wp_safe_redirect(is_string($back) && $back !== '' ? $back : admin_url());
    }

    /**
     * @return array{mismatch: string, key: string}|null
     */
    private function situation(): ?array
    {
        $answer = VisitorRoute::fromSettings($this->settings->getAll());
        if ($answer === VisitorRoute::AUTOMATIC) {
            // Same rule as "At a glance": only what Automatic can't sort out by itself.
            $finding = $this->ipResolver->finding();
            $kind = match (true) {
                $finding === AutomaticClientIp::FOUND_UNCLEAR => self::KIND_UNCLEAR,
                $finding === AutomaticClientIp::FOUND_LOCAL && SiteEnvironment::isLive() => self::KIND_NOT_REACHING,
                default => null,
            };

            return $kind === null ? null : ['mismatch' => $kind, 'key' => $finding . ':' . $answer];
        }

        $detected = $this->ipResolver->connectionRoute();
        $mismatch = RouteMismatch::between($detected, $answer);

        return $mismatch === null ? null : ['mismatch' => $mismatch, 'key' => $detected . ':' . $answer];
    }

    private function isShownOn(string $screenId): bool
    {
        return $screenId === 'dashboard'
            || $screenId === self::SETTINGS_SCREEN
            || str_contains($screenId, '_page_lunarshield');
    }
}
