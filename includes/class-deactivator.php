<?php
/**
 * Plugin Deactivator.
 *
 * @package AIBAWP\Includes
 */

declare(strict_types=1);

namespace AIBAWP\Includes;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Deactivator {

    public static function deactivate(): void {
        self::clear_cron_jobs();
        flush_rewrite_rules();
    }

    private static function clear_cron_jobs(): void {
        $cron_hooks = [
            'aibawp_daily_cleanup',
            'aibawp_sync_analytics',
            'aibawp_process_abandoned_carts',
            'aibawp_rebuild_embeddings',
        ];

        foreach ( $cron_hooks as $hook ) {
            $timestamp = wp_next_scheduled( $hook );
            if ( $timestamp ) {
                wp_unschedule_event( $timestamp, $hook );
            }
        }
    }
}
