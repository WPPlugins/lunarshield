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

    delete_transient('lunarshield_report_overview_v1');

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

lunarshield_cleanup_current_blog_data();
