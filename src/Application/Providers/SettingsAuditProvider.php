<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Application\Providers;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\HookProviderInterface;
use MoonBaseOneIT\LunarShield\Application\Services\ConfigurationEventRecorder;
use MoonBaseOneIT\LunarShield\Infrastructure\Container;
use MoonBaseOneIT\LunarShield\Infrastructure\Settings\WpOptionsSettingsRepository;

/**
 * Records who changed which LunarShield setting, however it was saved (the Settings form,
 * admin-post actions, WP-CLI or other code), through update_option_{option}.
 */
final class SettingsAuditProvider implements HookProviderInterface
{
    private ConfigurationEventRecorder $recorder;

    public function register(Container $container): void
    {
        /** @var ConfigurationEventRecorder $recorder */
        $recorder = $container->get(ConfigurationEventRecorder::class);
        $this->recorder = $recorder;

        add_action('update_option_' . WpOptionsSettingsRepository::OPTION_KEY, [$this, 'recordChanges'], 10, 2);
    }

    public function recordChanges(mixed $oldValue, mixed $newValue): void
    {
        $this->recorder->settingsChanged($oldValue, $newValue);
    }
}
