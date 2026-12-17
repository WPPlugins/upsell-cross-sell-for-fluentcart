<?php

namespace UpfluentUps;

defined('ABSPATH') || exit;

/**
 * Removes everything the plugin stored. Run by register_uninstall_hook() when
 * the plugin is deleted from the Plugins screen. FluentCart may not be loaded
 * here, and neither is the offer post type.
 *
 * Removes:
 *   1. The analytics table
 *   2. All offers and their postmeta
 *   3. Any leftover transients
 *   4. The plugin's options
 *
 * Data still stored under the names used before 2.1.0 is moved to the current
 * names first (Offer::rename_legacy_data()), so it is removed as well.
 *
 * FluentCart order bumps created by the former Checkout placement are left
 * in FluentCart.
 */
class Uninstaller
{
    public static function run(): void
    {
        // Left by 2.3.1 and older (offers are bundled since 2.3.2): cached feed and closed offers.
        delete_transient('upfluent_ups_promotions');
        delete_metadata('user', 0, 'upfluent_ups_promos_dismissed', '', true);

        global $wpdb;

        // The 1.x plugin (folder fluentcart-upsell) uses the same offers and
        // analytics table. While that copy is installed, deleting this one
        // removes nothing (its own uninstall has the mirror guard).
        if (defined('WP_PLUGIN_DIR') && file_exists(WP_PLUGIN_DIR . '/fluentcart-upsell/fluentcart-upsell.php')) {
            return;
        }

        Offer::rename_legacy_data();

        // 1. Drop the analytics table (the plugin's own; uninstall is where it goes).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall removes the plugin's own table.
        $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', Analytics::table()));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the same table under its name before 2.1.0, if it could not be moved.
        $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'fcu_analytics'));

        // 2. Delete every offer, whatever its status, with its meta. The post
        //    type is not registered here, so it is read by type.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall, runs once.
        $post_ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", Offer::POST_TYPE));
        foreach ($post_ids as $post_id) {
            wp_delete_post((int) $post_id, true);
        }

        // 3. Clean up transients (the offers cache and the impression
        //    rate-limit keys). The offers cache is deleted through the API, so
        //    a persistent object cache drops it too; the others by name (where
        //    an object cache holds them they expire within the hour).
        delete_transient(Offer::CACHE_KEY);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall; transients with a prefix have no API.
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            '_transient_' . $wpdb->esc_like('upfluent_ups_') . '%',
            '_transient_timeout_' . $wpdb->esc_like('upfluent_ups_') . '%'
        ));

        // 4. Delete the stored data version.
        delete_option(Offer::DB_OPTION);
        delete_transient('upfluent_ups_upgrade_retry');
    }
}
