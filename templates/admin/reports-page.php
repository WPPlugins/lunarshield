<?php

declare(strict_types=1);

use MoonBaseOneIT\LunarShield\Controllers\ReportsController;

defined('ABSPATH') || exit;

/**
 * @var array<string, mixed> $state
 * @var array<string, mixed> $metrics
 * @var bool $show_reset_notice
 */

$lunarshield_metric = static function (array $lunarshield_metrics, string $lunarshield_path, int $lunarshield_default = 0): int {
    $lunarshield_segments = array_values(array_filter(explode('.', $lunarshield_path), static fn ($lunarshield_segment): bool => $lunarshield_segment !== ''));
    if ($lunarshield_segments === []) {
        return $lunarshield_default;
    }

    $lunarshield_current = $lunarshield_metrics;

    foreach ($lunarshield_segments as $lunarshield_segment) {
        if (!is_array($lunarshield_current) || !array_key_exists($lunarshield_segment, $lunarshield_current)) {
            return $lunarshield_default;
        }

        /** @var mixed $lunarshield_current */
        $lunarshield_current = $lunarshield_current[$lunarshield_segment];
    }

    return is_int($lunarshield_current) ? $lunarshield_current : $lunarshield_default;
};

$lunarshield_last_event_at = isset($metrics['last_event_at']) ? (int) $metrics['last_event_at'] : 0;

$lunarshield_login_attempted = $lunarshield_metric($metrics, 'auth.login_attempted');
$lunarshield_login_success = $lunarshield_metric($metrics, 'auth.login_success');
$lunarshield_login_failed = $lunarshield_metric($metrics, 'auth.login_failed');
$lunarshield_login_blocked = $lunarshield_metric($metrics, 'auth.login_blocked');

$lunarshield_format = (string) (get_option('date_format') . ' ' . get_option('time_format'));
$lunarshield_show_reset_notice = !empty($show_reset_notice);
?>

<div class="wrap">
    <h1><?php echo esc_html__('LunarShield Reports', 'lunarshield'); ?></h1>

    <?php if ($lunarshield_show_reset_notice) : ?>
        <div class="notice notice-success is-dismissible">
            <p><?php echo esc_html__('Metrics have been reset.', 'lunarshield'); ?></p>
        </div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin: 16px 0;">
        <input type="hidden" name="action" value="<?php echo esc_attr(ReportsController::ACTION_RESET); ?>">
        <?php wp_nonce_field(ReportsController::NONCE_RESET); ?>
        <?php submit_button(__('Reset metrics', 'lunarshield'), 'secondary', 'submit', false); ?>
    </form>


    <p>
        <?php echo esc_html__('A high-level overview of LunarShield activity for this site.', 'lunarshield'); ?>
    </p>

    <h2><?php echo esc_html__('Security Overview', 'lunarshield'); ?></h2>

    <table class="widefat striped">
        <tbody>
        <tr>
            <th scope="row"><?php echo esc_html__('Login attempts observed', 'lunarshield'); ?></th>
            <td><?php echo esc_html((string) $lunarshield_login_attempted); ?></td>
        </tr>
        <tr>
            <th scope="row"><?php echo esc_html__('Successful logins', 'lunarshield'); ?></th>
            <td><?php echo esc_html((string) $lunarshield_login_success); ?></td>
        </tr>
        <tr>
            <th scope="row"><?php echo esc_html__('Failed logins recorded', 'lunarshield'); ?></th>
            <td><?php echo esc_html((string) $lunarshield_login_failed); ?></td>
        </tr>
        <tr>
            <th scope="row"><?php echo esc_html__('Blocked logins', 'lunarshield'); ?></th>
            <td><?php echo esc_html((string) $lunarshield_login_blocked); ?></td>
        </tr>
        <tr>
            <th scope="row"><?php echo esc_html__('Last recorded event', 'lunarshield'); ?></th>
            <td>
                <?php
                echo $lunarshield_last_event_at > 0
                        ? esc_html(wp_date($lunarshield_format, $lunarshield_last_event_at))
                        : esc_html__('No events recorded yet.', 'lunarshield');
                ?>
            </td>
        </tr>
        </tbody>
    </table>

    <p class="description">
        <?php echo esc_html__('“Login attempts observed” counts login form submissions on wp-login.php. Failed and blocked logins are subsets of attempts. Successful logins counts completed authentications.', 'lunarshield'); ?>
    </p>


    <h2><?php echo esc_html__('Feature Status', 'lunarshield'); ?></h2>

    <table class="widefat striped">
        <tbody>
        <tr>
            <th scope="row"><?php echo esc_html__('Rate Limiter', 'lunarshield'); ?></th>
            <td>
                <?php echo !empty($state['rate_limiter_enabled']) ? esc_html__('Enabled', 'lunarshield') : esc_html__('Disabled', 'lunarshield'); ?>
            </td>
        </tr>
        <tr>
            <th scope="row"><?php echo esc_html__('Uploads PHP execution protection', 'lunarshield'); ?></th>
            <td>
                <?php echo !empty($state['disable_uploads_php_execution']) ? esc_html__('Enabled', 'lunarshield') : esc_html__('Disabled', 'lunarshield'); ?>
            </td>
        </tr>
        <tr>
            <th scope="row"><?php echo esc_html__('Logging', 'lunarshield'); ?></th>
            <td>
                <?php echo !empty($state['logging_enabled']) ? esc_html__('Enabled', 'lunarshield') : esc_html__('Disabled', 'lunarshield'); ?>
            </td>
        </tr>
        <tr>
            <th scope="row"><?php echo esc_html__('Hide WordPress version', 'lunarshield'); ?></th>
            <td>
                <?php echo !empty($state['hide_wp_version']) ? esc_html__('Enabled', 'lunarshield') : esc_html__('Disabled', 'lunarshield'); ?>
            </td>
        </tr>
        </tbody>
    </table>
</div>
