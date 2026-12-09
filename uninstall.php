<?php

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

/**
 * Remove plugin data stored in the current site's options table.
 */
function lunarshield_cleanup_current_blog_data(): void
{
    delete_option('lunarshield_state');
    delete_option('lunarshield_metrics');
    delete_option('lunarshield_cf_ranges');
    delete_option('lunarshield_site_version');
    delete_option('lunarshield_syslog_delivery');
    delete_option('lunarshield_syslog_lock');

    wp_clear_scheduled_hook('lunarshield_refresh_cloudflare_ranges');
    wp_clear_scheduled_hook('lunarshield_purge_events');
    wp_clear_scheduled_hook('lunarshield_syslog_flush');

    delete_transient('lunarshield_syslog_address');
    delete_transient('lunarshield_report_overview_v1');
    delete_transient('lunarshield_report_overview_v2');
    foreach (['24h', '7d', '30d'] as $lunarshield_range) {
        delete_transient('lunarshield_report_overview_v3_' . $lunarshield_range);
    }

    $lunarshield_rl_keys = get_option('lunarshield_rl_keys', []);
    if (!is_array($lunarshield_rl_keys)) {
        delete_option('lunarshield_rl_keys');
        return;
    }

    foreach ($lunarshield_rl_keys as $lunarshield_rl_key => $lunarshield_rl_timestamp) {
        if (!is_string($lunarshield_rl_key) || !str_starts_with($lunarshield_rl_key, 'lunarshield_rl_')) {
            continue;
        }

        delete_transient($lunarshield_rl_key);
    }

    delete_option('lunarshield_rl_keys');
}

/**
 * Remove data shared by the whole network (one copy on a single site too).
 */
function lunarshield_cleanup_network_data(): void
{
    global $wpdb;
    // One events table for the whole network (base_prefix equals prefix on a single site).
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->base_prefix . 'lunarshield_events')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL -- uninstall removes the plugin's own table; there is no API for it.
    delete_site_option('lunarshield_db_version');
    delete_site_option('lunarshield_migration_lock');
    // Users are shared by the network: the Visitor IP notice dismissals, every user at once.
    delete_metadata('user', 0, 'lunarshield_ip_notice_dismissed', '', true);
}

// Uninstall runs once for the whole network, so every site's own data is removed here, loading
// site IDs a page at a time so memory stays flat on large networks.
if (is_multisite()) {
    $lunarshield_offset = 0;
    do {
        $lunarshield_site_ids = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $lunarshield_offset, 'orderby' => 'id']);
        foreach ($lunarshield_site_ids as $lunarshield_site_id) {
            switch_to_blog((int) $lunarshield_site_id);
            lunarshield_cleanup_current_blog_data();
            restore_current_blog();
        }
        $lunarshield_offset += 100;
    } while (count($lunarshield_site_ids) === 100);
} else {
    lunarshield_cleanup_current_blog_data();
}
lunarshield_cleanup_network_data();
