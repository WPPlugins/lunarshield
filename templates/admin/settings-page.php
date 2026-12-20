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
    // Help text is tied to its control, so screen readers read it with the field (WCAG 1.3.1, 3.3.2).
    $lunarshield_desc_id = !empty($description) ? $lunarshield_id . '_description' : '';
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
            <?php if ($lunarshield_desc_id !== '') : ?>aria-describedby="<?php echo esc_attr($lunarshield_desc_id); ?>"<?php endif; ?>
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
            <?php if ($lunarshield_desc_id !== '') : ?>aria-describedby="<?php echo esc_attr($lunarshield_desc_id); ?>"<?php endif; ?>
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
            <?php if ($lunarshield_desc_id !== '') : ?>aria-describedby="<?php echo esc_attr($lunarshield_desc_id); ?>"<?php endif; ?>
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
                <div class="notice notice-<?php echo esc_attr($lunarshield_results[$lunarshield_result][0]); ?> inline" role="status" data-lunarshield-announce>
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

    <?php elseif ($lunarshield_type === 'radios') : ?>
        <?php
        $lunarshield_value = isset($value) ? (string) $value : '';
        /** @var list<array{value: string, label: string, hint: string}> $lunarshield_options */
        $lunarshield_options = isset($options) && is_array($options) ? $options : [];
        ?>
        <fieldset id="<?php echo esc_attr($lunarshield_id); ?>">
            <legend class="screen-reader-text"><?php echo esc_html(isset($legend) ? (string) $legend : ''); ?></legend>
            <?php foreach ($lunarshield_options as $lunarshield_option) : ?>
                <?php $lunarshield_option_id = $lunarshield_id . '_' . $lunarshield_option['value']; ?>
                <p>
                    <label for="<?php echo esc_attr($lunarshield_option_id); ?>">
                        <input
                            type="radio"
                            id="<?php echo esc_attr($lunarshield_option_id); ?>"
                            name="<?php echo esc_attr($option_key); ?>[<?php echo esc_attr($field); ?>]"
                            value="<?php echo esc_attr($lunarshield_option['value']); ?>"
                            aria-describedby="<?php echo esc_attr($lunarshield_option_id . '_hint'); ?>"
                            <?php checked($lunarshield_value, $lunarshield_option['value']); ?>
                        />
                        <?php echo esc_html($lunarshield_option['label']); ?>
                    </label>
                    <br />
                    <span class="description" id="<?php echo esc_attr($lunarshield_option_id . '_hint'); ?>"><?php echo esc_html($lunarshield_option['hint']); ?></span>
                </p>
            <?php endforeach; ?>
        </fieldset>
        <?php if (!empty($proxy_without_addresses)) : ?>
            <div class="notice notice-warning inline">
                <p><?php echo esc_html__('You chose another proxy but haven\'t listed its addresses, so LunarShield still sees every visitor as the proxy. Add your proxy\'s addresses under Advanced.', 'lunarshield'); ?></p>
            </div>
        <?php endif; ?>

    <?php elseif ($lunarshield_type === 'client_ip_status') : ?>
        <?php
        // What this visit shows (AutomaticClientIp::FOUND_*). On a Manual answer only the first
        // sentence: the second describes what Automatic does.
        $lunarshield_finding = isset($finding) ? (string) $finding : 'real';
        $lunarshield_automatic = !empty($automatic);
        $lunarshield_connection_ip = isset($connection_ip) ? (string) $connection_ip : '';
        /** @var list<array{source: string, address: string, url: string}> $lunarshield_candidates */
        $lunarshield_candidates = isset($candidates) && is_array($candidates) ? $candidates : [];
        $lunarshield_sources = [
            'remote_addr' => __('from the connection to your server', 'lunarshield'),
            'cf-connecting-ip' => __('from Cloudflare\'s header (CF-Connecting-IP)', 'lunarshield'),
            'x-forwarded-for' => __('from the X-Forwarded-For header', 'lunarshield'),
            'x-real-ip' => __('from the X-Real-IP header', 'lunarshield'),
        ];
        ?>
        <p id="<?php echo esc_attr($lunarshield_id); ?>">
            <?php
            if ($lunarshield_finding === 'cloudflare') {
                echo esc_html__('Your site is behind Cloudflare.', 'lunarshield');
                if ($lunarshield_automatic) {
                    echo ' ' . esc_html__('LunarShield reads each visitor\'s address from Cloudflare, and only on connections that really come from Cloudflare.', 'lunarshield');
                }
            } elseif ($lunarshield_finding === 'host_proxy') {
                printf(
                    /* translators: %s: IP address of the host's proxy */
                    esc_html__('Your site is behind a proxy on your host\'s network (%s).', 'lunarshield'),
                    '<code>' . esc_html($lunarshield_connection_ip) . '</code>'
                );
                if ($lunarshield_automatic) {
                    echo ' ' . esc_html__('LunarShield reads each visitor\'s address from it.', 'lunarshield');
                }
            } elseif ($lunarshield_finding === 'local') {
                printf(
                    /* translators: %s: IP address the visit came from */
                    esc_html__('This visit came from %s, which is normal on a local development site. On a live site, ask your host why visitors\' addresses aren\'t reaching WordPress.', 'lunarshield'),
                    '<code>' . esc_html($lunarshield_connection_ip) . '</code>'
                );
            } elseif ($lunarshield_finding === 'unclear') {
                echo esc_html__('LunarShield can\'t tell which of these addresses is yours. Choose the one that matches "what is my IP" in this browser (a VPN or iCloud Private Relay changes what it shows).', 'lunarshield');
            } else {
                echo esc_html__('Visitors\' real addresses are reaching WordPress.', 'lunarshield');
                if ($lunarshield_automatic) {
                    echo ' ' . esc_html__('Nothing to set up.', 'lunarshield');
                }
            }
            ?>
        </p>
        <?php if ($lunarshield_candidates !== []) : ?>
            <ul class="lunarshield-candidates">
                <?php foreach ($lunarshield_candidates as $lunarshield_candidate) : ?>
                    <li>
                        <code><?php echo esc_html($lunarshield_candidate['address']); ?></code>
                        <span class="description"><?php echo esc_html($lunarshield_sources[$lunarshield_candidate['source']] ?? ''); ?></span>
                        <a class="button" href="<?php echo esc_url($lunarshield_candidate['url']); ?>"><?php echo esc_html__('This is my address', 'lunarshield'); ?><span class="screen-reader-text"> <?php echo esc_html($lunarshield_candidate['address']); ?></span></a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (array_diff(array_column($lunarshield_candidates, 'source'), ['remote_addr']) !== []) : ?>
                <p class="description">
                    <?php
                    printf(
                        /* translators: %s: the address of the server this visit came through, e.g. 203.0.113.10 */
                        esc_html__('If you choose an address from a header, LunarShield will trust that header only when it comes from %s, the server your visit came through. Choose it only if that server belongs to your host or your proxy.', 'lunarshield'),
                        '<code>' . esc_html($lunarshield_connection_ip) . '</code>'
                    );
                    ?>
                </p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($mismatch)) : ?>
            <div class="notice notice-warning inline">
                <p><?php echo esc_html__('This doesn\'t match your choice under Advanced. Automatic avoids this.', 'lunarshield'); ?></p>
                <?php if (!empty($suggest_cloudflare)) : ?>
                    <p>
                        <a class="button" href="<?php echo esc_url(isset($use_cloudflare_url) ? (string) $use_cloudflare_url : ''); ?>">
                            <?php echo esc_html__('Use Cloudflare settings', 'lunarshield'); ?>
                        </a>
                    </p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    <?php elseif ($lunarshield_type === 'client_ip_seen') : ?>
        <?php $lunarshield_client_ip = isset($client_ip) ? (string) $client_ip : ''; ?>
        <p id="<?php echo esc_attr($lunarshield_id); ?>"><code><?php echo esc_html($lunarshield_client_ip !== '' ? $lunarshield_client_ip : '—'); ?></code></p>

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
                <?php if ($lunarshield_desc_id !== '') : ?>aria-describedby="<?php echo esc_attr($lunarshield_desc_id); ?>"<?php endif; ?>
            />
            <span class="lunarshield-toggle__ui" aria-hidden="true"></span>
            <?php // Both words; CSS shows the one matching the checkbox, so it's never stale. The checkbox announces its own state. ?>
            <span class="lunarshield-toggle__text" aria-hidden="true">
                <span class="lunarshield-toggle__on"><?php echo esc_html__('Enabled', 'lunarshield'); ?></span>
                <span class="lunarshield-toggle__off"><?php echo esc_html__('Disabled', 'lunarshield'); ?></span>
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
        <p class="description" id="<?php echo esc_attr($lunarshield_desc_id); ?>"><?php echo wp_kses((string) $description, $lunarshield_allowed); ?></p>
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

    <?php
    // "At a glance" (first tab only): uses $glance from this template's data.
    require __DIR__ . '/at-a-glance.php';
    ?>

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
