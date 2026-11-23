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
/** @var string $page_slug */
?>
<div class="wrap lunarshield">
    <h1><?php echo esc_html__('LunarShield Settings', 'lunarshield'); ?></h1>

    <form method="post" action="options.php">
        <?php
        settings_fields($settings_group);
        do_settings_sections($page_slug);
        submit_button();
        ?>
    </form>
</div>
