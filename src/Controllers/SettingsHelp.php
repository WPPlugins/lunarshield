<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Controllers;

defined('ABSPATH') || exit;

/**
 * The Help tab (top right of the screen) on LunarShield → Settings: one panel per settings tab,
 * with the longer explanations that would crowd the page, the open tab's panel first. WordPress's
 * own Help tab works with the keyboard and screen readers, and needs no script of ours.
 */
final class SettingsHelp
{
    public function addTabs(): void
    {
        $screen = get_current_screen();
        if (!is_object($screen)) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: orders the allowlisted panels.
        $open = SettingsTabs::current(isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : null);
        $order = array_values(array_unique([$open, ...SettingsTabs::slugs()]));

        foreach ($order as $tab) {
            $screen->add_help_tab([
                'id' => 'lunarshield-help-' . $tab,
                'title' => SettingsTabs::label($tab),
                'content' => $this->content($tab),
            ]);
        }

        $screen->set_help_sidebar(
            '<p><strong>' . esc_html__('More', 'lunarshield') . '</strong></p>'
            . '<p><a href="' . esc_url(admin_url('admin.php?page=lunarshield-reports')) . '">' . esc_html__('Reports: who tried to log in, and unblocking', 'lunarshield') . '</a></p>'
        );
    }

    private function content(string $tab): string
    {
        $paragraphs = match ($tab) {
            'login' => [
                __('LunarShield counts wrong passwords per address. For example, with 5 allowed in 300 seconds: after the fifth wrong password within 5 minutes of the first, that address waits until those 5 minutes are up before it can try again.', 'lunarshield'),
                __('A correct password doesn\'t reset the count, so an attacker can\'t slip extra guesses in between real logins.', 'lunarshield'),
                __('You can\'t lock yourself out for good: wait for the period to end, or have another administrator unblock your address on the Reports page.', 'lunarshield'),
                __('If your site is behind Cloudflare or another proxy, keep the Visitor IP tab on Automatic (the default), so LunarShield sees each visitor\'s real address. Otherwise every visitor can look like the same address, and one person\'s mistakes pause everyone.', 'lunarshield'),
            ],
            'visitor-ip' => [
                __('LunarShield counts wrong passwords per visitor address. If your site is behind Cloudflare or another proxy, every request can seem to come from the proxy, so one person\'s mistakes could pause everyone. Automatic, the recommended answer, finds each visitor\'s real address for you.', 'lunarshield'),
                __('Automatic reads Cloudflare\'s header only on connections that really come from Cloudflare, and a load balancer\'s header only on connections from your host\'s private network, so visitors can\'t fake their address. Choose another answer only if your host told you to, for example for a website firewall with public addresses.', 'lunarshield'),
                __('If LunarShield can\'t tell which address is yours, the tab lists the addresses your visit could be from. Choose the one that matches a "what is my IP" search in the same browser.', 'lunarshield'),
            ],
            'hardening' => [
                __('Hiding the version removes the "generator" tag, the version in your feeds and the ?ver= number on scripts and styles. Some caching or CDN setups use ?ver= to load new files after an update: if visitors see old styles after you update, turn this off.', 'lunarshield'),
                __('To block PHP in the uploads folder, LunarShield writes rules into .htaccess (Apache and LiteSpeed) and web.config (IIS) in that folder. Nginx ignores those files, so ask your host to add this rule:', 'lunarshield'),
                'location ~* /wp-content/uploads/.*\.php$ { deny all; }',
            ],
            'reports-privacy' => [
                __('For each login and settings change, LunarShield records the time, what happened, the address, the username tried and the browser. The Reports page shows it; every day, events older than your chosen number of days are deleted.', 'lunarshield'),
                __('With shortened addresses, the Reports page shows networks instead of single visitors, and Unblock clears every blocked address in that network. Events recorded before you turn it on keep their full address until they are deleted.', 'lunarshield'),
                __('LunarShield adds a suggested paragraph to Settings → Privacy → Policy Guide, and works with WordPress\'s Export and Erase Personal Data tools.', 'lunarshield'),
            ],
            'logging' => [
                __('The server log is your host\'s PHP error log. Each line starts with [LunarShield] and the kind of event; passwords are never written.', 'lunarshield'),
                __('Remote syslog is worth turning on if you already collect logs in a SIEM or log server. Choose TLS when your server supports it: it is encrypted and checks the server is the one you entered.', 'lunarshield'),
            ],
            default => [],
        };

        return implode('', array_map(static function (string $paragraph): string {
            $text = esc_html($paragraph);

            return str_starts_with($paragraph, 'location ') ? '<p><code>' . $text . '</code></p>' : '<p>' . $text . '</p>';
        }, $paragraphs));
    }
}
