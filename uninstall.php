<?php
/**
 * Plugin Uninstall – runs when plugin is deleted from WP Admin.
 *
 * Only executes when WordPress itself calls this file.
 * Removes all plugin data: tables, options, cron jobs, user meta.
 *
 * @package AIBAWP
 */

// Prevent direct access.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Load minimum needed classes.
require_once plugin_dir_path( __FILE__ ) . 'includes/class-helper.php';
require_once plugin_dir_path( __FILE__ ) . 'database/class-db-manager.php';

use AIBAWP\Database\DbManager;

/**
 * Remove data for a single site.
 */
function aibawp_uninstall_site(): void {
    // Drop all custom tables.
    DbManager::drop_tables();

    // Delete plugin options.
    $option_keys = [
        'aibawp_settings',
        'aibawp_version',
        'aibawp_db_version',
        'aibawp_activated_at',
        'aibawp_license_key',
        'aibawp_last_valid_license',
        'aibawp_api_key_openai',
        'aibawp_api_key_anthropic',
        'aibawp_api_key_local',
        'aibawp_api_key_facebook',
        'aibawp_api_key_instagram',
        'aibawp_api_key_linkedin',
        'aibawp_api_key_twitter',
    ];

    foreach ( $option_keys as $key ) {
        delete_option( $key );
    }

    // Delete transients.
    global $wpdb;
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_aibawp_%'" ); // phpcs:ignore
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_aibawp_%'" ); // phpcs:ignore

    // Clear all scheduled cron events.
    $cron_hooks = [
        'aibawp_daily_cleanup',
        'aibawp_sync_analytics',
        'aibawp_process_abandoned_carts',
        'aibawp_rebuild_embeddings',
        'aibawp_run_workflow',
        'aibawp_generate_content',
        'aibawp_analyze_seo',
        'aibawp_cart_recovery_email',
        'aibawp_publish_social_post',
        'aibawp_index_post',
        'aibawp_respond_review',
        'aibawp_generate_product_description',
    ];

    foreach ( $cron_hooks as $hook ) {
        $timestamp = wp_next_scheduled( $hook );
        while ( $timestamp ) {
            wp_unschedule_event( $timestamp, $hook );
            $timestamp = wp_next_scheduled( $hook );
        }
    }

    // Delete post meta added by the plugin.
    $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_aibawp_%'" ); // phpcs:ignore

    // Remove user meta.
    $wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'aibawp_%'" ); // phpcs:ignore

    // Flush rewrite rules.
    flush_rewrite_rules();
}

// Handle multisite uninstall.
if ( is_multisite() ) {
    $sites = get_sites( [ 'number' => 0 ] );
    foreach ( $sites as $site ) {
        switch_to_blog( (int) $site->blog_id );
        aibawp_uninstall_site();
        restore_current_blog();
    }
} else {
    aibawp_uninstall_site();
}
