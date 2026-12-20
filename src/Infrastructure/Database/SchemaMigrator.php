<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Database;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Application\Contracts\SettingsRepositoryInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Contracts\SchemaInterface;
use MoonBaseOneIT\LunarShield\Infrastructure\Time\ClockInterface;
use MoonBaseOneIT\LunarShield\Services\ClientIp\VisitorRoute;

/**
 * Brings the plugin's storage up to date. Runs on activation and on every load, because
 * activation hooks don't run when a plugin is updated. Two steps, so multisite works:
 *
 * - Network: the events table is shared by every site, so its schema version (OPTION) is a
 *   network option. On a single site, core keeps network options in wp_options too.
 * - Site: each site upgrades its own data once (SITE_OPTION), only once the table exists.
 *   Site version 1 retires the login counters the events table replaced (`lunarshield_metrics`,
 *   the old Reports cache). Site version 2 (1.4.0) moves a Visitor IP of "Directly" to
 *   Automatic (docs/plans/visitor-ip.md).
 */
final class SchemaMigrator
{
    public const VERSION = 3;
    public const OPTION = 'lunarshield_db_version';
    public const SITE_VERSION = 2;
    public const SITE_OPTION = 'lunarshield_site_version';
    public const LOCK_OPTION = 'lunarshield_migration_lock';
    public const LOCK_SECONDS = 300;
    private const RETIRED_OPTIONS = ['lunarshield_metrics'];
    private const RETIRED_TRANSIENTS = ['lunarshield_report_overview_v1'];

    public function __construct(
        private readonly SchemaInterface $schema,
        private readonly ClockInterface $clock,
        private readonly SettingsRepositoryInterface $settings
    ) {
    }

    /**
     * @return bool whether the network schema was installed or upgraded on this call
     */
    public function migrate(): bool
    {
        $installed = false;
        if (self::version(get_site_option(self::OPTION, 0)) < self::VERSION) {
            if (!$this->lock()) {
                // Another request (often another site of the network) is upgrading; next load.
                return false;
            }
            try {
                // It may have finished between our check and taking the lock.
                if (self::version(get_site_option(self::OPTION, 0)) < self::VERSION) {
                    $this->schema->install();
                    if (!$this->schema->isInstalled()) {
                        // Leave the versions alone so the next load tries again.
                        return false;
                    }
                    update_site_option(self::OPTION, self::VERSION);
                    $installed = true;
                }
            } finally {
                delete_site_option(self::LOCK_OPTION);
            }
        }

        $siteVersion = self::version(get_option(self::SITE_OPTION, 0));
        if ($siteVersion < self::SITE_VERSION) {
            if ($siteVersion < 1) {
                foreach (self::RETIRED_OPTIONS as $option) {
                    delete_option($option);
                }
                foreach (self::RETIRED_TRANSIENTS as $transient) {
                    delete_transient($transient);
                }
            }
            if ($siteVersion < 2) {
                $upgraded = VisitorRoute::upgradedToAutomatic($this->settings->getAll());
                if ($upgraded !== null) {
                    $this->settings->replace($upgraded);
                }
            }
            update_option(self::SITE_OPTION, self::SITE_VERSION, true);
        }

        return $installed;
    }

    /**
     * add_site_option() fails when the option exists, so only one request gets the lock. A lock
     * older than LOCK_SECONDS was left by a request that died, and is taken over.
     */
    private function lock(): bool
    {
        $now = $this->clock->now();
        if (add_site_option(self::LOCK_OPTION, $now)) {
            return true;
        }
        if ($now - self::version(get_site_option(self::LOCK_OPTION, 0)) > self::LOCK_SECONDS) {
            update_site_option(self::LOCK_OPTION, $now);

            return true;
        }

        return false;
    }

    private static function version(mixed $stored): int
    {
        return is_numeric($stored) ? (int) $stored : 0;
    }
}
