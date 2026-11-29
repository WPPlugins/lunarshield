<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\EventQueryInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RendererInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\RequestContextInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Application\Services\ConfigurationEventRecorder;
use MoonBaseOneIT\LunarShield\Application\Services\EventRetention;
use MoonBaseOneIT\LunarShield\Application\Services\LoginThrottle;
use MoonBaseOneIT\LunarShield\Application\Services\ReportsOverview;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;
use MoonBaseOneIT\LunarShield\Services\ClientIp\IpRange;

/**
 * The Reports page: a summary and top lists for a time range, which IPs are blocked right now
 * (with Unblock), and the recent events with search, filters, sorting and paging. Only this
 * site's events are shown; one table serves the whole network (docs/plans/multisite.md).
 *
 * The page only reads: its filters come from the URL (sanitized here, no nonce needed for a
 * read-only view). Unblock is a POST to admin-post.php with a capability check and a nonce tied
 * to the IP.
 */
final class ReportsController
{
    public const OVERVIEW_TRANSIENT_PREFIX = 'lunarshield_report_overview_v3_';
    public const ACTION_UNBLOCK = 'lunarshield_unblock_ip';
    public const PER_PAGE = 50;

    /** Range key => seconds (see EventListQuery). */
    public const RANGES = EventListQuery::RANGES;

    private const OVERVIEW_TTL = 60;
    private const PARENT_SLUG = 'lunarshield';
    private const PAGE_SLUG = 'lunarshield-reports';
    private const CAPABILITY = 'manage_options';

    public function __construct(
        private readonly RendererInterface $renderer,
        private readonly SettingsRepositoryInterface $settings,
        private readonly EventQueryInterface $events,
        private readonly ReportsOverview $overview,
        private readonly LoginThrottle $throttle,
        private readonly ConfigurationEventRecorder $configurationEvents,
        private readonly ClockInterface $clock,
        private readonly RequestContextInterface $request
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

        $input = [];
        foreach (EventListQuery::KEYS as $key) {
            $input[$key] = $this->query($key);
        }
        $siteId = $this->request->siteId();
        $view = EventListQuery::fromInput($input, $this->clock->now(), wp_timezone(), $this->retentionDays(), $siteId);
        $range = $view->range;
        $from = $view->rangeFrom;

        $overview = get_transient(self::OVERVIEW_TRANSIENT_PREFIX . $range);
        if (!is_array($overview)) {
            $overview = $this->overview->build($from, $siteId);
            set_transient(self::OVERVIEW_TRANSIENT_PREFIX . $range, $overview, self::OVERVIEW_TTL);
        }

        // Blocks change by the second, so they are checked on every view, not cached.
        $topIps = array_map(function (array $row): array {
            $blocked = $this->throttle->isReportedIpBlocked((string) $row['ip']);

            return $row + [
                'blocked' => $blocked,
                'unblock_nonce' => $blocked ? wp_create_nonce(self::ACTION_UNBLOCK . '|' . $row['ip']) : '',
            ];
        }, (array) ($overview['top_ips'] ?? []));


        $this->renderer->render('admin/reports-page.php', [
            'range' => $range,
            'ranges' => $view->ranges,
            'days' => $this->retentionDays(),
            'limiter_enabled' => $this->throttle->enabled(),
            'counts' => $overview['counts'] ?? [],
            'blocked_now' => $this->blockedNow($siteId),
            'top_ips' => $topIps,
            'top_usernames' => $overview['top_usernames'] ?? [],
            'events' => $this->events->find($view->filter, $view->page, self::PER_PAGE, $view->sort),
            'filters' => $view->filters,
            'unblocked' => $this->query('unblocked') === '1',
            'page_url' => admin_url('admin.php?page=' . self::PAGE_SLUG),
            'unblock_url' => admin_url('admin-post.php'),
            'unblock_action' => self::ACTION_UNBLOCK,
            'export_url' => admin_url('admin-post.php'),
            'export_action' => ExportController::ACTION,
            'export_nonce' => wp_create_nonce(ExportController::ACTION),
        ]);
    }

    /**
     * admin-post.php?action=lunarshield_unblock_ip: clears an IP's login block.
     */
    public function handleUnblock(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'lunarshield'));
            return;
        }

        $nonce = isset($_POST['_wpnonce']) && is_string($_POST['_wpnonce']) ? sanitize_text_field(wp_unslash($_POST['_wpnonce'])) : '';
        $ip = IpRange::normalize(isset($_POST['ip']) && is_string($_POST['ip']) ? sanitize_text_field(wp_unslash($_POST['ip'])) : '') ?? '';
        if ($ip === '' || !wp_verify_nonce($nonce, self::ACTION_UNBLOCK . '|' . $ip)) {
            wp_die(esc_html__('Security check failed.', 'lunarshield'));
            return;
        }
        $range = isset($_POST['range']) && is_string($_POST['range']) ? sanitize_text_field(wp_unslash($_POST['range'])) : '';

        $this->throttle->unblock($ip);
        $this->configurationEvents->ipUnblocked($ip);
        foreach (array_keys(self::RANGES) as $key) {
            delete_transient(self::OVERVIEW_TRANSIENT_PREFIX . $key);
        }

        $args = ['page' => self::PAGE_SLUG];
        if (isset(self::RANGES[$range])) {
            $args['range'] = $range;
        }
        $args['unblocked'] = '1';

        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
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

        // Updates the recent events in place; without it, links and the form still work.
        wp_enqueue_script(
            'lunarshield-reports',
            plugins_url('../../assets/js/reports.js', __FILE__),
            [],
            LUNARSHIELD_VERSION,
            ['in_footer' => true, 'strategy' => 'defer']
        );
    }



    private function retentionDays(): int
    {
        return EventRetention::clampDays($this->settings->get(EventRetention::SETTING, EventRetention::DEFAULT_DAYS));
    }

    /**
     * IPs (with anonymization on: networks) blocked right now. Only one with attempts within the
     * current window can be blocked, so only those (at most ReportsOverview::MAX_ACTIVE_IPS) are
     * checked.
     */
    private function blockedNow(int $siteId): int
    {
        if (!$this->throttle->enabled()) {
            return 0;
        }

        $candidates = $this->overview->ipsWithAttemptsSince($this->clock->now() - $this->throttle->windowSeconds(), $siteId);

        return count(array_filter($candidates, $this->throttle->isReportedIpBlocked(...)));
    }

    /** A sanitized string from the page URL, or ''. */
    private function query(string $key): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filters for a list view; nothing is changed.
        return isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : '';
    }
}
