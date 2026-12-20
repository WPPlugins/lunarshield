<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Visitor IP notices (IpNoticeController): the Cloudflare or proxy mismatch warning, what Automatic
 * can't sort out (unclear, or addresses not reaching WordPress), and the confirmation after "Use
 * Cloudflare settings". Fixed texts only; URLs and the proxy address are
 * escaped here.
 */

$lunarshield_kind = isset($kind) ? (string) $kind : '';
$lunarshield_settings_url = isset($settings_url) ? (string) $settings_url : '';
$lunarshield_dismiss_url = isset($dismiss_url) ? (string) $dismiss_url : '';
?>
<?php if ($lunarshield_kind === 'cloudflare_applied') : ?>
    <div class="notice notice-success">
        <p><?php echo esc_html__('LunarShield now reads each visitor\'s real address from Cloudflare.', 'lunarshield'); ?></p>
    </div>

<?php elseif ($lunarshield_kind === 'cloudflare') : ?>
    <div class="notice notice-warning">
        <p><strong><?php echo esc_html__('LunarShield: your site seems to be behind Cloudflare', 'lunarshield'); ?></strong></p>
        <p><?php echo esc_html__('Your visit just now came through Cloudflare, but LunarShield isn\'t set up for it. Until it is, LunarShield sees every visitor as Cloudflare, so one person\'s wrong passwords could pause logins for many others.', 'lunarshield'); ?></p>
        <p>
            <a class="button button-primary" href="<?php echo esc_url(isset($use_cloudflare_url) ? (string) $use_cloudflare_url : ''); ?>"><?php echo esc_html__('Use Cloudflare settings', 'lunarshield'); ?></a>
            <a class="button" href="<?php echo esc_url($lunarshield_settings_url); ?>"><?php echo esc_html__('Review Visitor IP settings', 'lunarshield'); ?></a>
            <a class="lunarshield-dismiss" style="margin-left: 0.75em;" href="<?php echo esc_url($lunarshield_dismiss_url); ?>" aria-label="<?php echo esc_attr__('Dismiss this notice', 'lunarshield'); ?>"><?php echo esc_html__('Dismiss', 'lunarshield'); ?></a>
        </p>
    </div>

<?php elseif ($lunarshield_kind === 'proxy') : ?>
    <div class="notice notice-info">
        <p><strong><?php echo esc_html__('LunarShield: your site may be behind a proxy', 'lunarshield'); ?></strong></p>
        <p>
            <?php
            printf(
                /* translators: %s: IP address of the proxy */
                esc_html__('Your visit just now came through a proxy at %s, but LunarShield is set to "Directly", so it may see every visitor as that proxy. If your host runs a proxy or load balancer in front of WordPress, tell LunarShield on the Visitor IP tab. On a local development site (such as Local or MAMP) this is normal, and you can dismiss this notice.', 'lunarshield'),
                '<code>' . esc_html(isset($proxy_ip) ? (string) $proxy_ip : '') . '</code>'
            );
            ?>
        </p>
        <p>
            <a class="button" href="<?php echo esc_url($lunarshield_settings_url); ?>"><?php echo esc_html__('Open Visitor IP settings', 'lunarshield'); ?></a>
            <a class="lunarshield-dismiss" style="margin-left: 0.75em;" href="<?php echo esc_url($lunarshield_dismiss_url); ?>" aria-label="<?php echo esc_attr__('Dismiss this notice', 'lunarshield'); ?>"><?php echo esc_html__('Dismiss', 'lunarshield'); ?></a>
        </p>
    </div>

<?php elseif ($lunarshield_kind === 'unclear') : ?>
    <div class="notice notice-warning">
        <p><strong><?php echo esc_html__('LunarShield: check how visitors\' addresses reach your site', 'lunarshield'); ?></strong></p>
        <p><?php echo esc_html__('LunarShield can\'t tell from your visit which address is really yours, so it may not see visitors\' real addresses. Open the Visitor IP tab and choose yours from the list.', 'lunarshield'); ?></p>
        <p>
            <a class="button" href="<?php echo esc_url($lunarshield_settings_url); ?>"><?php echo esc_html__('Open Visitor IP settings', 'lunarshield'); ?></a>
            <a class="lunarshield-dismiss" style="margin-left: 0.75em;" href="<?php echo esc_url($lunarshield_dismiss_url); ?>" aria-label="<?php echo esc_attr__('Dismiss this notice', 'lunarshield'); ?>"><?php echo esc_html__('Dismiss', 'lunarshield'); ?></a>
        </p>
    </div>

<?php elseif ($lunarshield_kind === 'not_reaching') : ?>
    <div class="notice notice-warning">
        <p><strong><?php echo esc_html__('LunarShield: visitors\' addresses aren\'t reaching WordPress', 'lunarshield'); ?></strong></p>
        <p>
            <?php
            printf(
                /* translators: %s: IP address the visit came from */
                esc_html__('This visit came from %s, which is normal on a local development site. On a live site, ask your host why visitors\' addresses aren\'t reaching WordPress.', 'lunarshield'),
                '<code>' . esc_html(isset($proxy_ip) ? (string) $proxy_ip : '') . '</code>'
            );
            ?>
        </p>
        <p>
            <a class="button" href="<?php echo esc_url($lunarshield_settings_url); ?>"><?php echo esc_html__('Open Visitor IP settings', 'lunarshield'); ?></a>
            <a class="lunarshield-dismiss" style="margin-left: 0.75em;" href="<?php echo esc_url($lunarshield_dismiss_url); ?>" aria-label="<?php echo esc_attr__('Dismiss this notice', 'lunarshield'); ?>"><?php echo esc_html__('Dismiss', 'lunarshield'); ?></a>
        </p>
    </div>
<?php endif; ?>
