<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\MetricsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RendererInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;

final class ReportsController
{
    private const PARENT_SLUG = 'lunarshield';
    private const PAGE_SLUG = 'lunarshield-reports';
    private const CAPABILITY = 'manage_options';
    private const RESET_NOTICE_TRANSIENT_PREFIX = 'lunarshield_reports_reset_notice_user_';
    public const ACTION_RESET = 'lunarshield_reports_reset_metrics';
    public const NONCE_RESET = 'lunarshield_reports_reset_metrics_nonce';

    public function __construct(
        private readonly RendererInterface $renderer,
        private readonly SettingsRepositoryInterface $settings,
        private readonly MetricsRepositoryInterface $metrics
    ) {
    }

    public function registerMenu(): void
    {
        add_submenu_page(
            self::PARENT_SLUG,
            __('Reports', 'lunarshield'),
            __('Reports', 'lunarshield'),
            self::CAPABILITY,
            self::PAGE_SLUG,
            [$this, 'renderPage']
        );
    }

    public function renderPage(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to access this page.', 'lunarshield'));
        }

        $cacheKey = 'lunarshield_report_overview_v1';

        $payload = get_transient($cacheKey);

        if (!is_array($payload)) {
            $payload = [
                'state' => $this->settings->getAll(),
                'metrics' => $this->metrics->getAll(),
            ];

            set_transient($cacheKey, $payload, 60);
        }

        $userId = (int) get_current_user_id();
        $showResetNotice = false;
        if ($userId > 0) {
            $noticeKey = $this->resetNoticeTransientKey($userId);
            $showResetNotice = (bool) get_transient($noticeKey);
            if ($showResetNotice) {
                delete_transient($noticeKey);
            }
        }

        $payload['show_reset_notice'] = $showResetNotice;
        $this->renderer->render('admin/reports-page.php', $payload);
    }

    public function enqueueAssets(string $hook): void
    {
        // Submenu hook suffix becomes: <parent>_page_<slug>
        if ($hook !== 'lunarshield_page_' . self::PAGE_SLUG) {
            return;
        }

        wp_enqueue_style(
            'lunarshield-admin',
            plugins_url('../../assets/css/admin.css', __FILE__),
            [],
            LUNARSHIELD_VERSION
        );
    }

    public function handlePost(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'lunarshield'));
        }

        $nonce = '';
        if (isset($_POST['_wpnonce'])) {
            $nonce = sanitize_text_field(wp_unslash((string) $_POST['_wpnonce']));
        }

        if (!wp_verify_nonce($nonce, self::NONCE_RESET)) {
            wp_die(esc_html__('Security check failed.', 'lunarshield'));
        }

        $this->metrics->reset();
        delete_transient('lunarshield_report_overview_v1');
        $userId = (int) get_current_user_id();
        if ($userId > 0) {
            set_transient($this->resetNoticeTransientKey($userId), 1, 60);
        }

        wp_safe_redirect(admin_url('admin.php?page=lunarshield-reports'));
        return;
    }

    private function resetNoticeTransientKey(int $userId): string
    {
        return self::RESET_NOTICE_TRANSIENT_PREFIX . $userId;
    }

}
