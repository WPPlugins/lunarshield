<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Reports page (ReportsController::renderPage). Every value is escaped here, at output.
 *
 * @var string $range
 * @var list<string> $ranges
 * @var int $days
 * @var bool $limiter_enabled
 * @var array<string, int> $counts
 * @var int $blocked_now
 * @var list<array<string, mixed>> $top_ips
 * @var list<array<string, mixed>> $top_usernames
 * @var \MoonBaseOneIT\LunarShield\Application\Events\EventPage $events
 * @var array<string, string> $filters
 * @var bool $unblocked
 * @var string $page_url
 * @var string $unblock_url
 * @var string $unblock_action
 */

$lunarshield_range = isset($range) ? (string) $range : '7d';
$lunarshield_ranges = isset($ranges) && is_array($ranges) ? $ranges : [];
$lunarshield_counts = isset($counts) && is_array($counts) ? $counts : [];
$lunarshield_filters = isset($filters) && is_array($filters) ? $filters : [];
$lunarshield_top_ips = isset($top_ips) && is_array($top_ips) ? $top_ips : [];
$lunarshield_top_usernames = isset($top_usernames) && is_array($top_usernames) ? $top_usernames : [];
$lunarshield_page_url = isset($page_url) ? (string) $page_url : '';
$lunarshield_date_format = (string) (get_option('date_format') . ' ' . get_option('time_format'));

$lunarshield_range_labels = [
    '24h' => __('Last 24 hours', 'lunarshield'),
    '7d' => __('Last 7 days', 'lunarshield'),
    '30d' => __('Last 30 days', 'lunarshield'),
];
$lunarshield_type_labels = [];
foreach (\MoonBaseOneIT\LunarShield\Application\Events\SecurityEventType::cases() as $lunarshield_case) {
    $lunarshield_type_labels[$lunarshield_case->value] = $lunarshield_case->label();
}
$lunarshield_channel_labels = [
    'wp-login' => __('Login form', 'lunarshield'),
    'xmlrpc' => __('XML-RPC', 'lunarshield'),
    'rest' => __('REST API', 'lunarshield'),
];

// The current view's query, so links keep the range and filters.
$lunarshield_view = array_filter(['range' => $lunarshield_range] + $lunarshield_filters, static fn ($lunarshield_v): bool => $lunarshield_v !== '');
unset($lunarshield_view['orderby'], $lunarshield_view['order']);
if (($lunarshield_filters['orderby'] ?? 'time') !== 'time' || ($lunarshield_filters['order'] ?? 'desc') !== 'desc') {
    $lunarshield_view['orderby'] = $lunarshield_filters['orderby'] ?? 'time';
    $lunarshield_view['order'] = $lunarshield_filters['order'] ?? 'desc';
}
// add_query_arg() doesn't encode values; a search can contain "&" or spaces.
$lunarshield_url = static fn (array $lunarshield_args): string => add_query_arg(array_map(static fn ($lunarshield_v): string => rawurlencode((string) $lunarshield_v), $lunarshield_args), $lunarshield_page_url);
// Links that change the recent-events list land back on it instead of the top of the page.
$lunarshield_events_url = static fn (array $lunarshield_args): string => $lunarshield_url($lunarshield_args) . '#recent-events';
$lunarshield_time = static fn (int $lunarshield_ts): string => $lunarshield_ts > 0 ? (string) wp_date($lunarshield_date_format, $lunarshield_ts) : '—';

/** One event's context as short text, e.g. "rate_limiter_attempts: 5 → 7". */
$lunarshield_details = static function (\MoonBaseOneIT\LunarShield\Application\Events\SecurityEvent $lunarshield_event): string {
    $lunarshield_context = $lunarshield_event->context;
    $lunarshield_text = static fn ($lunarshield_v): string => is_bool($lunarshield_v) ? ($lunarshield_v ? 'on' : 'off') : (string) $lunarshield_v;

    if (isset($lunarshield_context['setting'])) {
        if (array_key_exists('added', $lunarshield_context) || array_key_exists('removed', $lunarshield_context)) {
            return sprintf(
                /* translators: 1: setting name, 2: entries added, 3: entries removed */
                __('%1$s: added %2$s; removed %3$s', 'lunarshield'),
                $lunarshield_text($lunarshield_context['setting']),
                $lunarshield_text($lunarshield_context['added'] ?? '') !== '' ? $lunarshield_text($lunarshield_context['added']) : '—',
                $lunarshield_text($lunarshield_context['removed'] ?? '') !== '' ? $lunarshield_text($lunarshield_context['removed']) : '—'
            );
        }

        return sprintf('%s: %s → %s', $lunarshield_text($lunarshield_context['setting']), $lunarshield_text($lunarshield_context['old'] ?? ''), $lunarshield_text($lunarshield_context['new'] ?? ''));
    }
    if (isset($lunarshield_context['max_attempts'], $lunarshield_context['window_seconds'])) {
        return sprintf(
            /* translators: 1: number of failed logins allowed, 2: seconds */
            __('Limit: %1$d failures in %2$d s', 'lunarshield'),
            (int) $lunarshield_context['max_attempts'],
            (int) $lunarshield_context['window_seconds']
        );
    }
    if (isset($lunarshield_context['app_password'])) {
        /* translators: %s: the application password's name */
        return sprintf(__('Application password: %s', 'lunarshield'), $lunarshield_text($lunarshield_context['app_password']));
    }

    $lunarshield_parts = [];
    foreach ($lunarshield_context as $lunarshield_key => $lunarshield_value) {
        if ($lunarshield_key !== 'by_user_id' && $lunarshield_key !== 'source') {
            $lunarshield_parts[] = $lunarshield_key . ': ' . $lunarshield_text($lunarshield_value);
        }
    }

    return implode(', ', $lunarshield_parts);
};

/** A sortable column header in WordPress's own list-table markup. */
$lunarshield_sortable = static function (string $lunarshield_column, string $lunarshield_label) use ($lunarshield_filters, $lunarshield_view, $lunarshield_events_url): void {
    $lunarshield_current = ($lunarshield_filters['orderby'] ?? 'time') === $lunarshield_column;
    $lunarshield_order = $lunarshield_filters['order'] ?? 'desc';
    $lunarshield_next = $lunarshield_current ? ($lunarshield_order === 'asc' ? 'desc' : 'asc') : ($lunarshield_column === 'time' ? 'desc' : 'asc');
    $lunarshield_class = $lunarshield_current ? 'sorted ' . $lunarshield_order : 'sortable ' . ($lunarshield_next === 'asc' ? 'desc' : 'asc');
    $lunarshield_href = $lunarshield_events_url(['orderby' => $lunarshield_column, 'order' => $lunarshield_next] + $lunarshield_view);
    ?>
    <th scope="col" class="manage-column column-<?php echo esc_attr($lunarshield_column); ?> <?php echo esc_attr($lunarshield_class); ?>"<?php echo $lunarshield_current ? ' aria-sort="' . esc_attr($lunarshield_order === 'asc' ? 'ascending' : 'descending') . '"' : ''; ?>>
        <a href="<?php echo esc_url($lunarshield_href); ?>">
            <span><?php echo esc_html($lunarshield_label); ?></span>
            <span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span class="sorting-indicator desc" aria-hidden="true"></span></span>
        </a>
    </th>
    <?php
};
?>

<div class="wrap lunarshield-reports">
    <h1><?php echo esc_html__('LunarShield Reports', 'lunarshield'); ?></h1>

    <?php if (!empty($unblocked)) : ?>
        <div class="notice notice-success is-dismissible"><p><?php echo esc_html__('The IP was unblocked. Its failed logins start counting from zero again.', 'lunarshield'); ?></p></div>
    <?php endif; ?>

    <?php if (empty($limiter_enabled)) : ?>
        <div class="notice notice-warning inline"><p><?php echo esc_html__('The login rate limiter is off, so no IP is blocked. Turn it on under LunarShield → Settings.', 'lunarshield'); ?></p></div>
    <?php endif; ?>

    <ul class="subsubsub lunarshield-ranges">
        <?php foreach ($lunarshield_ranges as $lunarshield_i => $lunarshield_key) : ?>
            <li>
                <a href="<?php echo esc_url($lunarshield_url(['range' => $lunarshield_key])); ?>"<?php echo $lunarshield_key === $lunarshield_range ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html($lunarshield_range_labels[$lunarshield_key] ?? $lunarshield_key); ?></a><?php echo $lunarshield_i < count($lunarshield_ranges) - 1 ? ' |' : ''; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <div class="clear"></div>

    <div class="lunarshield-cards">
        <?php
        $lunarshield_cards = [
            [__('Attempts', 'lunarshield'), (int) ($lunarshield_counts['attempts'] ?? 0), __('Failed and blocked logins', 'lunarshield')],
            [__('Failed', 'lunarshield'), (int) ($lunarshield_counts['failed'] ?? 0), __('Wrong username or password', 'lunarshield')],
            [__('Blocked', 'lunarshield'), (int) ($lunarshield_counts['blocked'] ?? 0), __('Refused by the rate limiter', 'lunarshield')],
            [__('Successful', 'lunarshield'), (int) ($lunarshield_counts['succeeded'] ?? 0), __('Logins that worked', 'lunarshield')],
            [__('Blocked now', 'lunarshield'), isset($blocked_now) ? (int) $blocked_now : 0, __('IPs refused right now', 'lunarshield')],
        ];
        foreach ($lunarshield_cards as [$lunarshield_label, $lunarshield_number, $lunarshield_hint]) :
            ?>
            <div class="lunarshield-card">
                <span class="lunarshield-card__number"><?php echo esc_html(number_format_i18n($lunarshield_number)); ?></span>
                <span class="lunarshield-card__label"><?php echo esc_html($lunarshield_label); ?></span>
                <span class="lunarshield-card__hint"><?php echo esc_html($lunarshield_hint); ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="lunarshield-columns">
        <div class="lunarshield-column">
            <h2><?php echo esc_html__('Top attacking IPs', 'lunarshield'); ?></h2>
            <table class="widefat striped lunarshield-top-ips lunarshield-stack">
                <thead>
                <tr>
                    <th scope="col"><?php echo esc_html__('IP', 'lunarshield'); ?></th>
                    <th scope="col" class="num"><?php echo esc_html__('Attempts', 'lunarshield'); ?></th>
                    <th scope="col"><?php echo esc_html__('Usernames tried', 'lunarshield'); ?></th>
                    <th scope="col"><?php echo esc_html__('Last seen', 'lunarshield'); ?></th>
                    <th scope="col"><?php echo esc_html__('Status', 'lunarshield'); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php if ($lunarshield_top_ips === []) : ?>
                    <tr><td colspan="5"><?php echo esc_html__('No failed or blocked logins in this period.', 'lunarshield'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($lunarshield_top_ips as $lunarshield_row) : ?>
                    <?php
                    $lunarshield_ip = (string) ($lunarshield_row['ip'] ?? '');
                    $lunarshield_names = array_map('strval', (array) ($lunarshield_row['usernames'] ?? []));
                    $lunarshield_more = max(0, (int) ($lunarshield_row['username_count'] ?? 0) - count($lunarshield_names));
                    ?>
                    <tr>
                        <td data-colname="<?php echo esc_attr__('IP', 'lunarshield'); ?>"><a href="<?php echo esc_url($lunarshield_events_url(['range' => $lunarshield_range, 's' => $lunarshield_ip])); ?>"><code><?php echo esc_html($lunarshield_ip); ?></code></a></td>
                        <td class="num" data-colname="<?php echo esc_attr__('Attempts', 'lunarshield'); ?>"><?php echo esc_html(number_format_i18n((int) ($lunarshield_row['attempts'] ?? 0))); ?></td>
                        <td data-colname="<?php echo esc_attr__('Usernames tried', 'lunarshield'); ?>">
                            <?php echo esc_html(implode(', ', $lunarshield_names)); ?>
                            <?php if ($lunarshield_more > 0) : ?>
                                <span class="description">
                                    <?php
                                    /* translators: %d: number of other usernames */
                                    echo esc_html(sprintf(_n('(+%d more)', '(+%d more)', $lunarshield_more, 'lunarshield'), $lunarshield_more));
                                    ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td data-colname="<?php echo esc_attr__('Last seen', 'lunarshield'); ?>" title="<?php echo esc_attr(sprintf(/* translators: %s: date and time */ __('First seen %s', 'lunarshield'), $lunarshield_time((int) ($lunarshield_row['first_seen'] ?? 0)))); ?>">
                            <?php echo esc_html($lunarshield_time((int) ($lunarshield_row['last_seen'] ?? 0))); ?>
                        </td>
                        <td data-colname="<?php echo esc_attr__('Status', 'lunarshield'); ?>">
                            <?php if (!empty($lunarshield_row['blocked'])) : ?>
                                <form method="post" action="<?php echo esc_url(isset($unblock_url) ? (string) $unblock_url : ''); ?>" class="lunarshield-unblock">
                                    <input type="hidden" name="action" value="<?php echo esc_attr(isset($unblock_action) ? (string) $unblock_action : ''); ?>" />
                                    <input type="hidden" name="ip" value="<?php echo esc_attr($lunarshield_ip); ?>" />
                                    <input type="hidden" name="range" value="<?php echo esc_attr($lunarshield_range); ?>" />
                                    <input type="hidden" name="_wpnonce" value="<?php echo esc_attr((string) ($lunarshield_row['unblock_nonce'] ?? '')); ?>" />
                                    <span class="lunarshield-badge lunarshield-badge--blocked"><?php echo esc_html__('Blocked', 'lunarshield'); ?></span>
                                    <button type="submit" class="button button-small">
                                        <?php echo esc_html__('Unblock', 'lunarshield'); ?>
                                        <span class="screen-reader-text"><?php echo esc_html($lunarshield_ip); ?></span>
                                    </button>
                                </form>
                            <?php else : ?>
                                <span class="description">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="lunarshield-column">
            <h2><?php echo esc_html__('Most-targeted usernames', 'lunarshield'); ?></h2>
            <table class="widefat striped lunarshield-top-usernames lunarshield-stack">
                <thead>
                <tr>
                    <th scope="col"><?php echo esc_html__('Username', 'lunarshield'); ?></th>
                    <th scope="col" class="num"><?php echo esc_html__('Attempts', 'lunarshield'); ?></th>
                    <th scope="col" class="num"><?php echo esc_html__('IPs', 'lunarshield'); ?></th>
                    <th scope="col"><?php echo esc_html__('Last seen', 'lunarshield'); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php if ($lunarshield_top_usernames === []) : ?>
                    <tr><td colspan="4"><?php echo esc_html__('No failed or blocked logins in this period.', 'lunarshield'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($lunarshield_top_usernames as $lunarshield_row) : ?>
                    <?php $lunarshield_name = (string) ($lunarshield_row['username'] ?? ''); ?>
                    <tr>
                        <td data-colname="<?php echo esc_attr__('Username', 'lunarshield'); ?>">
                            <a href="<?php echo esc_url($lunarshield_events_url(['range' => $lunarshield_range, 's' => $lunarshield_name])); ?>"><?php echo esc_html($lunarshield_name); ?></a>
                            <?php if (!empty($lunarshield_row['is_account'])) : ?>
                                <span class="lunarshield-badge lunarshield-badge--account" title="<?php echo esc_attr__('Attackers are trying a username that exists on this site. Make sure that account has a strong password.', 'lunarshield'); ?>">
                                    <?php echo esc_html__('Real account', 'lunarshield'); ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="num" data-colname="<?php echo esc_attr__('Attempts', 'lunarshield'); ?>"><?php echo esc_html(number_format_i18n((int) ($lunarshield_row['attempts'] ?? 0))); ?></td>
                        <td class="num" data-colname="<?php echo esc_attr__('IPs', 'lunarshield'); ?>"><?php echo esc_html(number_format_i18n((int) ($lunarshield_row['ip_count'] ?? 0))); ?></td>
                        <td data-colname="<?php echo esc_attr__('Last seen', 'lunarshield'); ?>"><?php echo esc_html($lunarshield_time((int) ($lunarshield_row['last_seen'] ?? 0))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <p id="lunarshield-recent-status" class="screen-reader-text" aria-live="polite"></p>
    <div id="lunarshield-recent" class="lunarshield-recent">
    <h2 id="recent-events" tabindex="-1"><?php echo esc_html__('Recent events', 'lunarshield'); ?></h2>

    <form method="get" action="<?php echo esc_url(admin_url('admin.php') . '#recent-events'); ?>" class="lunarshield-filters">
        <input type="hidden" name="page" value="lunarshield-reports" />
        <input type="hidden" name="range" value="<?php echo esc_attr($lunarshield_range); ?>" />
        <p class="search-box">
            <label class="screen-reader-text" for="lunarshield-search"><?php echo esc_html__('Search events', 'lunarshield'); ?></label>
            <input type="search" id="lunarshield-search" name="s" value="<?php echo esc_attr($lunarshield_filters['s'] ?? ''); ?>" placeholder="<?php echo esc_attr__('IP, range (CIDR) or username', 'lunarshield'); ?>" />
            <input type="submit" id="lunarshield-search-submit" class="button" value="<?php echo esc_attr__('Search', 'lunarshield'); ?>" />
        </p>
        <div class="tablenav top">
            <div class="alignleft actions">
                <label class="screen-reader-text" for="lunarshield-type"><?php echo esc_html__('Event type', 'lunarshield'); ?></label>
                <select id="lunarshield-type" name="type">
                    <option value=""><?php echo esc_html__('All types', 'lunarshield'); ?></option>
                    <?php foreach ($lunarshield_type_labels as $lunarshield_value => $lunarshield_label) : ?>
                        <option value="<?php echo esc_attr($lunarshield_value); ?>" <?php selected($lunarshield_filters['type'] ?? '', $lunarshield_value); ?>><?php echo esc_html($lunarshield_label); ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="screen-reader-text" for="lunarshield-channel"><?php echo esc_html__('Channel', 'lunarshield'); ?></label>
                <select id="lunarshield-channel" name="channel">
                    <option value=""><?php echo esc_html__('All channels', 'lunarshield'); ?></option>
                    <?php foreach ($lunarshield_channel_labels as $lunarshield_value => $lunarshield_label) : ?>
                        <option value="<?php echo esc_attr($lunarshield_value); ?>" <?php selected($lunarshield_filters['channel'] ?? '', $lunarshield_value); ?>><?php echo esc_html($lunarshield_label); ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="lunarshield-date">
                    <label for="lunarshield-date-from"><?php echo esc_html__('From', 'lunarshield'); ?></label>
                    <input type="date" id="lunarshield-date-from" name="date_from" value="<?php echo esc_attr($lunarshield_filters['date_from'] ?? ''); ?>" />
                </span>
                <span class="lunarshield-date">
                    <label for="lunarshield-date-to"><?php echo esc_html__('To', 'lunarshield'); ?></label>
                    <input type="date" id="lunarshield-date-to" name="date_to" value="<?php echo esc_attr($lunarshield_filters['date_to'] ?? ''); ?>" />
                </span>
                <input type="submit" id="lunarshield-filter-submit" class="button" value="<?php echo esc_attr__('Filter', 'lunarshield'); ?>" />
                <a class="button-link" href="<?php echo esc_url($lunarshield_events_url(['range' => $lunarshield_range])); ?>"><?php echo esc_html__('Clear', 'lunarshield'); ?></a>
            </div>
            <?php if (isset($events) && $events->totalPages() > 0) : ?>
                <div class="tablenav-pages">
                    <span class="displaying-num">
                        <?php
                        /* translators: %s: number of events */
                        echo esc_html(sprintf(_n('%s event', '%s events', $events->total, 'lunarshield'), number_format_i18n($events->total)));
                        ?>
                    </span>
                    <?php
                    echo wp_kses_post((string) paginate_links([
                        'base' => add_query_arg('paged', '%#%', $lunarshield_url($lunarshield_view)),
                        'format' => '',
                        'current' => $events->page,
                        'total' => $events->totalPages(),
                        'add_fragment' => '#recent-events',
                    ]));
                    ?>
                </div>
            <?php endif; ?>
            <br class="clear" />
        </div>
    </form>

    <form method="post" action="<?php echo esc_url(isset($export_url) ? (string) $export_url : ''); ?>" class="lunarshield-export">
        <input type="hidden" name="action" value="<?php echo esc_attr(isset($export_action) ? (string) $export_action : ''); ?>" />
        <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(isset($export_nonce) ? (string) $export_nonce : ''); ?>" />
        <input type="hidden" name="range" value="<?php echo esc_attr($lunarshield_range); ?>" />
        <?php foreach (['type', 's', 'channel', 'date_from', 'date_to'] as $lunarshield_key) : ?>
            <input type="hidden" name="<?php echo esc_attr($lunarshield_key); ?>" value="<?php echo esc_attr($lunarshield_filters[$lunarshield_key] ?? ''); ?>" />
        <?php endforeach; ?>
        <span class="description"><?php echo esc_html__('Download every event this list matches (all pages), newest first:', 'lunarshield'); ?></span>
        <button type="submit" name="format" value="csv" class="button"><?php echo esc_html__('Export CSV', 'lunarshield'); ?></button>
        <button type="submit" name="format" value="json" class="button"><?php echo esc_html__('Export JSON', 'lunarshield'); ?></button>
    </form>

    <table class="widefat fixed striped lunarshield-events lunarshield-stack">
        <thead>
        <tr>
            <?php
            $lunarshield_sortable('time', __('Time', 'lunarshield'));
            $lunarshield_sortable('type', __('Type', 'lunarshield'));
            $lunarshield_sortable('ip', __('IP', 'lunarshield'));
            $lunarshield_sortable('username', __('Username', 'lunarshield'));
            $lunarshield_sortable('channel', __('Channel', 'lunarshield'));
            ?>
            <th scope="col" class="manage-column column-details"><?php echo esc_html__('Details', 'lunarshield'); ?></th>
        </tr>
        </thead>
        <tbody>
        <?php if (!isset($events) || $events->events === []) : ?>
            <tr><td colspan="6"><?php echo esc_html__('No events match.', 'lunarshield'); ?></td></tr>
        <?php else : ?>
            <?php foreach ($events->events as $lunarshield_event) : ?>
                <tr>
                    <td data-colname="<?php echo esc_attr__('Time', 'lunarshield'); ?>"><?php echo esc_html($lunarshield_time($lunarshield_event->occurredAt)); ?></td>
                    <td data-colname="<?php echo esc_attr__('Type', 'lunarshield'); ?>">
                        <span class="lunarshield-type lunarshield-type--<?php echo esc_attr(str_replace('.', '-', $lunarshield_event->type->value)); ?>">
                            <?php echo esc_html($lunarshield_type_labels[$lunarshield_event->type->value] ?? $lunarshield_event->type->value); ?>
                        </span>
                    </td>
                    <td data-colname="<?php echo esc_attr__('IP', 'lunarshield'); ?>">
                        <?php if ($lunarshield_event->ip !== '') : ?>
                            <a href="<?php echo esc_url($lunarshield_events_url(['s' => $lunarshield_event->ip] + $lunarshield_view)); ?>"><code><?php echo esc_html($lunarshield_event->ip); ?></code></a>
                        <?php else : ?>
                            —
                        <?php endif; ?>
                    </td>
                    <td data-colname="<?php echo esc_attr__('Username', 'lunarshield'); ?>"><?php echo $lunarshield_event->username !== '' ? esc_html($lunarshield_event->username) : '—'; ?></td>
                    <td data-colname="<?php echo esc_attr__('Channel', 'lunarshield'); ?>"><?php echo esc_html($lunarshield_channel_labels[$lunarshield_event->channel] ?? '—'); ?></td>
                    <td class="column-details" data-colname="<?php echo esc_attr__('Details', 'lunarshield'); ?>">
                        <?php $lunarshield_detail = $lunarshield_details($lunarshield_event); ?>
                        <?php if ($lunarshield_detail !== '') : ?>
                            <span class="lunarshield-detail"><?php echo esc_html($lunarshield_detail); ?></span>
                        <?php endif; ?>
                        <?php if ($lunarshield_event->userAgent !== '') : ?>
                            <span class="description lunarshield-user-agent" title="<?php echo esc_attr($lunarshield_event->userAgent); ?>"><?php echo esc_html($lunarshield_event->userAgent); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
    </div>

    <p class="description">
        <?php
        echo esc_html(sprintf(
            /* translators: %d: number of days security events are kept */
            _n('Events are kept for %d day (Settings → Reports & privacy), then removed automatically.', 'Events are kept for %d days (Settings → Reports & privacy), then removed automatically.', isset($days) ? (int) $days : 0, 'lunarshield'),
            isset($days) ? (int) $days : 0
        ));
        ?>
    </p>
</div>
