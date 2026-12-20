<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Services\ClientIp\VisitorRoute;
use MoonBaseOneIT\LunarShield\Services\Settings\AtAGlance;

/**
 * "At a glance" on the first Settings tab (Settings v2 S4). Status is always written out, never
 * shown by color alone. Rows come from AtAGlance::rows() plus each tab's label and link.
 *
 * @var list<array{tab: string, label: string, url: ?string, status: string, hints: list<string>, number: int, total: int}> $glance
 */

$lunarshield_rows = isset($glance) && is_array($glance) ? $glance : [];
if ($lunarshield_rows === []) {
    return;
}

$lunarshield_hints = [
    AtAGlance::HINT_TURN_ON => __('Recommended: turn it on.', 'lunarshield'),
    AtAGlance::HINT_TURN_BOTH_ON => __('Recommended: turn both on.', 'lunarshield'),
    AtAGlance::HINT_ROUTE_MISMATCH => __('Check this: your visit doesn\'t match your answer.', 'lunarshield'),
    AtAGlance::HINT_NO_PROXIES => __('Check this: no proxy addresses are listed.', 'lunarshield'),
    AtAGlance::HINT_NGINX_RULE => __('Check this: on Nginx your host has to add a rule.', 'lunarshield'),
    AtAGlance::HINT_UNCLEAR => __('Check this: LunarShield can\'t tell which address is yours.', 'lunarshield'),
    AtAGlance::HINT_NOT_REACHING => __('Check this: visitors\' addresses aren\'t reaching WordPress.', 'lunarshield'),
];
?>
<section class="lunarshield-glance" aria-labelledby="lunarshield-glance-title">
    <h2 id="lunarshield-glance-title"><?php esc_html_e('At a glance', 'lunarshield'); ?></h2>
    <p><?php esc_html_e('A quick look at how LunarShield is set up. Change anything from its tab.', 'lunarshield'); ?></p>
    <table class="widefat striped lunarshield-glance-table">
        <thead class="screen-reader-text">
            <tr>
                <th scope="col"><?php esc_html_e('Area', 'lunarshield'); ?></th>
                <th scope="col"><?php esc_html_e('Status', 'lunarshield'); ?></th>
                <th scope="col"><?php esc_html_e('Settings', 'lunarshield'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($lunarshield_rows as $lunarshield_row) : ?>
                <?php
                $lunarshield_number = (int) $lunarshield_row['number'];
                $lunarshield_total = (int) $lunarshield_row['total'];
                $lunarshield_status = match ($lunarshield_row['tab'] . ':' . $lunarshield_row['status']) {
                    'login:' . AtAGlance::STATUS_ON => __('On', 'lunarshield'),
                    'login:' . AtAGlance::STATUS_OFF, 'hardening:' . AtAGlance::STATUS_OFF => __('Off', 'lunarshield'),
                    'visitor-ip:' . VisitorRoute::AUTOMATIC => __('Automatic', 'lunarshield'),
                    'visitor-ip:' . VisitorRoute::DIRECT => __('Visitors reach your site directly', 'lunarshield'),
                    'visitor-ip:' . VisitorRoute::CLOUDFLARE => __('Through Cloudflare', 'lunarshield'),
                    'visitor-ip:' . VisitorRoute::PROXY => __('Through another proxy or load balancer', 'lunarshield'),
                    'hardening:' . AtAGlance::STATUS_COUNT => sprintf(
                        /* translators: 1: how many hardening settings are on, 2: how many there are. */
                        _n('%1$d of %2$d on', '%1$d of %2$d on', $lunarshield_number, 'lunarshield'),
                        $lunarshield_number,
                        $lunarshield_total
                    ),
                    'reports-privacy:' . AtAGlance::STATUS_FULL => sprintf(
                        /* translators: %d: number of days security events are kept. */
                        _n('Keeps events for %d day, full IP addresses', 'Keeps events for %d days, full IP addresses', $lunarshield_number, 'lunarshield'),
                        $lunarshield_number
                    ),
                    'reports-privacy:' . AtAGlance::STATUS_SHORTENED => sprintf(
                        /* translators: %d: number of days security events are kept. */
                        _n('Keeps events for %d day, IP addresses shortened', 'Keeps events for %d days, IP addresses shortened', $lunarshield_number, 'lunarshield'),
                        $lunarshield_number
                    ),
                    'logging:' . AtAGlance::STATUS_OFF => __('Off (optional)', 'lunarshield'),
                    'logging:' . AtAGlance::STATUS_SERVER => __('On: server log', 'lunarshield'),
                    'logging:' . AtAGlance::STATUS_SYSLOG => __('On: your syslog server', 'lunarshield'),
                    'logging:' . AtAGlance::STATUS_BOTH => __('On: server log and your syslog server', 'lunarshield'),
                    default => '',
                };
                ?>
                <tr>
                    <th scope="row"><?php echo esc_html($lunarshield_row['label']); ?></th>
                    <td>
                        <?php echo esc_html($lunarshield_status); ?>
                        <?php foreach ($lunarshield_row['hints'] as $lunarshield_hint) : ?>
                            <?php if (isset($lunarshield_hints[$lunarshield_hint])) : ?>
                                <span class="lunarshield-glance-hint"><?php echo esc_html($lunarshield_hints[$lunarshield_hint]); ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </td>
                    <td class="lunarshield-glance-link">
                        <?php if (!empty($lunarshield_row['url'])) : ?>
                            <a href="<?php echo esc_url($lunarshield_row['url']); ?>"><?php
                                echo esc_html(sprintf(
                                    /* translators: %s: the name of a settings tab, for example "Hardening". */
                                    __('Open %s settings', 'lunarshield'),
                                    $lunarshield_row['label']
                                ));
                            ?></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>
