<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * Modes:
 * - page: full settings page
 * - field_only: render just a single field row control (reused by Settings API callback)
 */

$lunarshield_mode = isset($mode) ? (string) $mode : 'page';
$lunarshield_type = isset($type) ? (string) $type : 'toggle';

if ($lunarshield_mode === 'field_only') :
    /** @var string $field */
    /** @var string $option_key */
    $lunarshield_id = 'lunarshield_' . $field;
    ?>

    <?php if ($lunarshield_type === 'number') : ?>
        <?php
        $lunarshield_value = isset($value) ? (int) $value : 0;
        $lunarshield_min = isset($min) ? (int) $min : 0;
        $lunarshield_max = isset($max) ? (int) $max : 0;
        ?>
        <input
            type="number"
            id="<?php echo esc_attr($lunarshield_id); ?>"
            name="<?php echo esc_attr($option_key); ?>[<?php echo esc_attr($field); ?>]"
            value="<?php echo esc_attr((string) $lunarshield_value); ?>"
            min="<?php echo esc_attr((string) $lunarshield_min); ?>"
            <?php if ($lunarshield_max > 0) : ?>
                max="<?php echo esc_attr((string) $lunarshield_max); ?>"
            <?php endif; ?>
            class="small-text"
        />

    <?php elseif ($lunarshield_type === 'select') : ?>
        <?php
        $lunarshield_value = isset($value) ? (string) $value : '';
        /** @var array<string, string> $lunarshield_options */
        $lunarshield_options = isset($options) && is_array($options) ? $options : [];
        ?>
        <select
            id="<?php echo esc_attr($lunarshield_id); ?>"
            name="<?php echo esc_attr($option_key); ?>[<?php echo esc_attr($field); ?>]"
        >
            <?php foreach ($lunarshield_options as $lunarshield_opt_value => $lunarshield_label) : ?>
                <option value="<?php echo esc_attr((string) $lunarshield_opt_value); ?>" <?php selected($lunarshield_value, (string) $lunarshield_opt_value); ?>>
                    <?php echo esc_html((string) $lunarshield_label); ?>
                </option>
            <?php endforeach; ?>
        </select>

    <?php elseif ($lunarshield_type === 'text') : ?>
        <input
            type="text"
            id="<?php echo esc_attr($lunarshield_id); ?>"
            name="<?php echo esc_attr($option_key); ?>[<?php echo esc_attr($field); ?>]"
            value="<?php echo esc_attr(isset($value) ? (string) $value : ''); ?>"
            class="regular-text"
            spellcheck="false"
        />

    <?php elseif ($lunarshield_type === 'syslog_status') : ?>
        <?php
        // Fixed messages only: the error is a SyslogDeliveryFailed reason word (see the controller).
        $lunarshield_errors = [
            'resolve' => __('the server name couldn\'t be found', 'lunarshield'),
            'connect' => __('couldn\'t connect to the server', 'lunarshield'),
            'tls' => __('the server\'s certificate couldn\'t be verified', 'lunarshield'),
            'send' => __('the message couldn\'t be sent', 'lunarshield'),
        ];
        $lunarshield_error = isset($error) ? (string) $error : '';
        ?>
        <?php if (empty($on)) : ?>
            <p class="description"><?php echo esc_html__('Forwarding is off.', 'lunarshield'); ?></p>
        <?php else : ?>
            <p>
                <?php
                $lunarshield_delivered = isset($delivered) ? (string) $delivered : '';
                echo esc_html(
                    $lunarshield_delivered === ''
                        ? __('Nothing delivered yet.', 'lunarshield')
                        /* translators: %s: how long ago, for example "5 mins" */
                        : sprintf(__('Last delivered %s ago.', 'lunarshield'), $lunarshield_delivered)
                );
                echo ' ';
                $lunarshield_waiting = isset($waiting) ? (int) $waiting : 0;
                echo esc_html(
                    sprintf(
                        /* translators: %s: number of events */
                        _n('%s event waiting to be sent.', '%s events waiting to be sent.', $lunarshield_waiting, 'lunarshield'),
                        number_format_i18n($lunarshield_waiting)
                    )
                );
                ?>
            </p>
            <?php if (isset($lunarshield_errors[$lunarshield_error])) : ?>
                <p class="description">
                    <?php
                    echo esc_html(
                        sprintf(
                            /* translators: 1: what went wrong, for example "couldn't connect to the server", 2: how long ago, for example "2 hours" */
                            __('Last problem: %1$s, %2$s ago.', 'lunarshield'),
                            $lunarshield_errors[$lunarshield_error],
                            isset($error_ago) ? (string) $error_ago : ''
                        )
                    );
                    if ($lunarshield_waiting > 0) {
                        echo ' ' . esc_html__('Waiting events are retried every 15 minutes.', 'lunarshield');
                    }
                    ?>
                </p>
            <?php endif; ?>
        <?php endif; ?>

    <?php elseif ($lunarshield_type === 'syslog_test') : ?>
        <?php
        $lunarshield_result = isset($result) ? (string) $result : '';
        // Fixed messages for the allowlisted results (SyslogSettingsController::submittedResult).
        $lunarshield_results = [
            'sent' => ['success', __('Test message sent. Check that it arrived on your server (over UDP, the server never confirms it).', 'lunarshield')],
            'not_configured' => ['warning', __('Turn on "Send events to a syslog server", enter a server and save your changes first.', 'lunarshield')],
            'resolve' => ['error', __('The server name couldn\'t be found. Check the spelling, or enter the server\'s IP address.', 'lunarshield')],
            'connect' => ['error', __('Couldn\'t open a connection to the server. Check the server address, port and protocol.', 'lunarshield')],
            'tls' => ['error', __('The server\'s certificate couldn\'t be verified, so nothing was sent. Check that the server name matches its certificate and that the certificate comes from a trusted authority.', 'lunarshield')],
            'send' => ['error', __('The message couldn\'t be sent. Check the server address and port, and any firewall between this site and the server.', 'lunarshield')],
        ];
        ?>
        <div id="lunarshield-syslog">
            <a class="button" href="<?php echo esc_url(isset($test_url) ? (string) $test_url : ''); ?>">
                <?php echo esc_html__('Send test event', 'lunarshield'); ?>
            </a>
            <p class="description"><?php echo esc_html__('Sends a test message, with no personal data, to the saved server. Save your changes first.', 'lunarshield'); ?></p>
            <?php if (isset($lunarshield_results[$lunarshield_result])) : ?>
                <div class="notice notice-<?php echo esc_attr($lunarshield_results[$lunarshield_result][0]); ?> inline" role="status">
                    <p><?php echo esc_html($lunarshield_results[$lunarshield_result][1]); ?></p>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif ($lunarshield_type === 'textarea') : ?>
        <textarea
            id="<?php echo esc_attr($lunarshield_id); ?>"
            name="<?php echo esc_attr($option_key); ?>[<?php echo esc_attr($field); ?>]"
            rows="5"
            cols="40"
            class="code"
        ><?php echo esc_textarea(isset($value) ? (string) $value : ''); ?></textarea>

    <?php elseif ($lunarshield_type === 'client_ip_status') : ?>
        <?php
        $lunarshield_connection_ip = isset($connection_ip) ? (string) $connection_ip : '';
        $lunarshield_client_ip = isset($client_ip) ? (string) $client_ip : '';
        ?>
        <p id="<?php echo esc_attr($lunarshield_id); ?>">
            <?php
            printf(
                /* translators: 1: IP address of the connection, 2: IP address LunarShield uses for the visitor */
                esc_html__('Your connection comes from %1$s. LunarShield identifies you as %2$s.', 'lunarshield'),
                '<code>' . esc_html($lunarshield_connection_ip !== '' ? $lunarshield_connection_ip : '—') . '</code>',
                '<code>' . esc_html($lunarshield_client_ip !== '' ? $lunarshield_client_ip : '—') . '</code>'
            );
            ?>
        </p>
        <?php if (!empty($suggest_cloudflare)) : ?>
            <div class="notice notice-warning inline">
                <p>
                    <?php echo esc_html__('This request came through Cloudflare\'s network. If this site uses Cloudflare\'s proxy, use the Cloudflare settings so LunarShield sees each visitor\'s real IP. Otherwise, leave this as it is.', 'lunarshield'); ?>
                </p>
                <p>
                    <a class="button" href="<?php echo esc_url(isset($use_cloudflare_url) ? (string) $use_cloudflare_url : ''); ?>">
                        <?php echo esc_html__('Use Cloudflare settings', 'lunarshield'); ?>
                    </a>
                </p>
            </div>
        <?php endif; ?>
        <?php if (!empty($header_without_trusted_proxies)) : ?>
            <div class="notice notice-warning inline">
                <p>
                    <?php echo esc_html__('A forwarded header is selected, but no proxies are trusted, so LunarShield still uses the connection address. Turn on "Trust Cloudflare" or add your proxies below.', 'lunarshield'); ?>
                </p>
            </div>
        <?php endif; ?>

    <?php else : ?>
        <?php
        /** @var bool $lunarshield_enabled */
        $lunarshield_enabled = isset($enabled) ? (bool) $enabled : false;
        ?>
        <label class="lunarshield-toggle" for="<?php echo esc_attr($lunarshield_id); ?>">
            <input
                type="checkbox"
                id="<?php echo esc_attr($lunarshield_id); ?>"
                name="<?php echo esc_attr($option_key); ?>[<?php echo esc_attr($field); ?>]"
                value="1"
                <?php checked($lunarshield_enabled); ?>
            />
            <span class="lunarshield-toggle__ui" aria-hidden="true"></span>
            <span class="lunarshield-toggle__text">
                <?php echo esc_html($lunarshield_enabled ? 'Enabled' : 'Disabled'); ?>
            </span>
        </label>
        <?php if (!empty($status)) : ?>
            <p class="lunarshield-field-status"><?php echo esc_html((string) $status); ?></p>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (!empty($description)) : ?>
        <?php
        // Allow minimal HTML like <code> in descriptions safely.
        $lunarshield_allowed = [
            'code' => [],
            'br' => [],
            'strong' => [],
            'em' => [],
            'a' => [
                'href' => true,
                'target' => true,
                'rel' => true,
            ],
        ];
        ?>
        <p class="description"><?php echo wp_kses((string) $description, $lunarshield_allowed); ?></p>
    <?php endif; ?>

    <?php return; ?>
<?php endif; ?>

<?php
/** @var string $settings_group */
/** @var string $option_key */
/** @var string $tab */
/** @var string $tab_page */
/** @var string $tab_field */
/** @var string $intro */
/** @var list<array{slug: string, label: string, url: string, current: bool}> $tabs */
?>
<div class="wrap lunarshield">
    <h1><?php esc_html_e('LunarShield Settings', 'lunarshield'); ?></h1>
    <?php
    // A top-level menu page doesn't get core's "Settings saved." notice on its own.
    settings_errors();
    ?>

    <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Settings sections', 'lunarshield'); ?>">
        <?php foreach ($tabs as $lunarshield_tab) : ?>
            <a
                href="<?php echo esc_url($lunarshield_tab['url']); ?>"
                class="nav-tab<?php echo $lunarshield_tab['current'] ? ' nav-tab-active' : ''; ?>"
                <?php echo $lunarshield_tab['current'] ? 'aria-current="page"' : ''; ?>
            ><?php echo esc_html($lunarshield_tab['label']); ?></a>
        <?php endforeach; ?>
    </nav>

    <p class="lunarshield-tab-intro"><?php echo esc_html($intro); ?></p>

    <form method="post" action="options.php">
        <?php settings_fields($settings_group); ?>
        <input type="hidden" name="<?php echo esc_attr($option_key . '[' . $tab_field . ']'); ?>" value="<?php echo esc_attr($tab); ?>" />
        <?php
        do_settings_sections($tab_page);
        submit_button();
        ?>
    </form>
</div>
