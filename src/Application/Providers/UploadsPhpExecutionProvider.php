<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Settings\WpOptionsSettingsRepository;
use MoonBaseOneIT\LunarShield\Services\UploadsPhpExecutionDisabler;

final class UploadsPhpExecutionProvider implements HookProviderInterface
{
    private SettingsRepositoryInterface $settings;
    private UploadsPhpExecutionDisabler $disabler;

    public function register(Container $container): void
    {
        /** @var SettingsRepositoryInterface $settings */
        $settings = $container->get(SettingsRepositoryInterface::class);

        /** @var UploadsPhpExecutionDisabler $disabler */
        $disabler = $container->get(UploadsPhpExecutionDisabler::class);

        $this->settings = $settings;
        $this->disabler = $disabler;

        add_action(
            'update_option_' . WpOptionsSettingsRepository::OPTION_KEY,
            [$this, 'syncUploadsProtectionOnSettingsUpdate'],
            10,
            3
        );
        add_action(
            'add_option_' . WpOptionsSettingsRepository::OPTION_KEY,
            [$this, 'syncUploadsProtectionOnSettingsAdd'],
            10,
            2
        );
        add_action('admin_notices', [$this, 'maybeShowNotice']);
    }

    public function syncUploadsProtectionOnSettingsUpdate(mixed $oldValue, mixed $newValue, string $option): void
    {
        $oldEnabled = $this->uploadsProtectionEnabledFromSettings($oldValue);
        $newEnabled = $this->uploadsProtectionEnabledFromSettings($newValue);

        if ($oldEnabled === $newEnabled) {
            return;
        }

        $this->syncUploadsProtectionForState($newEnabled);
    }

    public function syncUploadsProtectionOnSettingsAdd(string $option, mixed $value): void
    {
        $enabled = $this->uploadsProtectionEnabledFromSettings($value);
        if (!$enabled) {
            return;
        }

        $this->syncUploadsProtectionForState(true);
    }

    private function syncUploadsProtectionForState(bool $enabled): void
    {
        $uploads = wp_upload_dir();
        $dir = (string) ($uploads['basedir'] ?? '');

        if ($dir === '' || !is_dir($dir)) {
            return;
        }

        if ($enabled) {
            $this->disabler->apply($dir);
            return;
        }

        $this->disabler->remove($dir);
    }

    private function uploadsProtectionEnabledFromSettings(mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }

        return !empty($value['disable_uploads_php_execution']);
    }

    public function maybeShowNotice(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (!(bool) $this->settings->get('disable_uploads_php_execution', false)) {
            return;
        }

        $uploads = wp_upload_dir();
        $dir = (string) ($uploads['basedir'] ?? '');

        if ($dir === '' || !is_dir($dir)) {
            return;
        }

        if (!wp_is_writable($dir)) {
            echo '<div class="notice notice-warning"><p>'
                . esc_html__('LunarShield: Uploads PHP execution protection is enabled, but the uploads directory is not writable. Protection files may not be created. If you are on Nginx, you must add a server rule instead.', 'lunarshield')
                . '</p></div>';
        }
    }
}
