<?php

declare(strict_types=1);

namespace MoonBaseOneIT\LunarShield\Infrastructure\Database;

defined('ABSPATH') || exit;

use MoonBaseOneIT\LunarShield\Infrastructure\Contracts\SchemaInterface;

/**
 * The {base_prefix}lunarshield_events table, shared by every site of a network. install() goes through dbDelta, so it creates the table
 * on a fresh site and adds missing columns or indexes on an older one. dbDelta is picky: two
 * spaces after PRIMARY KEY, lower-case types, one column per line.
 */
final class EventsTable implements SchemaInterface
{
    public const SUFFIX = 'lunarshield_events';
    /** Must all exist before SchemaMigrator records the version (keep in step with install()). */
    public const REQUIRED_COLUMNS = [
        'id', 'site_id', 'occurred_at', 'type', 'severity', 'ip', 'username', 'user_id', 'user_agent', 'channel', 'context', 'forwarded_at',
    ];
    public const REQUIRED_INDEXES = [
        'PRIMARY', 'occurred_at', 'site_occurred_at', 'ip_occurred_at', 'type_occurred_at', 'username_occurred_at', 'forwarded_at',
    ];

    public function __construct(private readonly \wpdb $wpdb)
    {
    }

    public function name(): string
    {
        // One table for the whole network (base_prefix equals prefix on a single site).
        return $this->wpdb->base_prefix . self::SUFFIX;
    }

    public function isInstalled(): bool
    {
        $table = $this->name();

        $wpdb = $this->wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checking the plugin's own table exists; no API for it.
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            return false;
        }

        // dbDelta doesn't report a failed ALTER (e.g. no ALTER permission), so check the result:
        // an old table without the new columns or indexes isn't installed yet.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- reading the plugin's own table structure; no API for it.
        $columns = (array) $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $table));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- reading the plugin's own table structure; no API for it.
        $indexes = (array) $wpdb->get_col($wpdb->prepare('SHOW INDEX FROM %i', $table), 2);

        return array_diff(self::REQUIRED_COLUMNS, $columns) === []
            && array_diff(self::REQUIRED_INDEXES, $indexes) === [];
    }

    public function install(): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = $this->name();
        $charsetCollate = $this->wpdb->get_charset_collate();

        dbDelta("CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  site_id bigint(20) unsigned NOT NULL DEFAULT 1,
  occurred_at datetime NOT NULL,
  type varchar(40) NOT NULL,
  severity varchar(10) NOT NULL,
  ip varbinary(16) NOT NULL DEFAULT '',
  username varchar(60) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned DEFAULT NULL,
  user_agent varchar(255) NOT NULL DEFAULT '',
  channel varchar(20) NOT NULL DEFAULT '',
  context text NOT NULL,
  forwarded_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY occurred_at (occurred_at),
  KEY site_occurred_at (site_id,occurred_at),
  KEY ip_occurred_at (ip,occurred_at),
  KEY type_occurred_at (type,occurred_at),
  KEY username_occurred_at (username,occurred_at),
  KEY forwarded_at (forwarded_at)
) {$charsetCollate};");
    }
}
