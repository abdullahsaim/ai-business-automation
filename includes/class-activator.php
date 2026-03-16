<?php
/**
 * Plugin Activator – runs on plugin activation.
 *
 * @package AIBAWP\Includes
 */

declare(strict_types=1);

namespace AIBAWP\Includes;

use AIBAWP\Database\DbManager;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Activator {

    /**
     * Fires on activation hook.
     *
     * @param bool $network_wide True if network-activated on multisite.
     */
    public static function activate( bool $network_wide = false ): void {
        if ( is_multisite() && $network_wide ) {
            self::activate_network_wide();
        } else {
            self::activate_single_site();
        }
    }

    private static function activate_network_wide(): void {
        $sites = get_sites( [ 'number' => 0 ] );
        foreach ( $sites as $site ) {
            switch_to_blog( (int) $site->blog_id );
            self::activate_single_site();
            restore_current_blog();
        }
    }

    private static function activate_single_site(): void {
        self::check_requirements();
        DbManager::create_tables();
        self::set_defaults();
        self::schedule_cron_jobs();
        self::create_pages();
        flush_rewrite_rules();
        update_option( 'aibawp_version', AIBAWP_VERSION );
        update_option( 'aibawp_activated_at', current_time( 'mysql' ) );
    }

    private static function check_requirements(): void {
        global $wp_version;

        if ( version_compare( $wp_version, AIBAWP_MIN_WP, '<' ) ) {
            wp_die(
                esc_html( sprintf(
                    /* translators: %s: required WP version */
                    __( 'AI Business Automation requires WordPress %s or higher.', 'ai-business-automation' ),
                    AIBAWP_MIN_WP
                ) ),
                'Plugin Activation Error',
                [ 'back_link' => true ]
            );
        }
    }

    private static function set_defaults(): void {
        $defaults = [
            'ai_provider'                    => 'openai',
            'ai_model'                       => 'gpt-4o-mini',
            'module_content_ai_enabled'      => true,
            'module_seo_enabled'             => true,
            'module_chatbot_enabled'         => true,
            'module_woocommerce_ai_enabled'  => true,
            'module_automation_enabled'      => true,
            'module_marketing_enabled'       => false,
            'module_analytics_enabled'       => true,
            'chatbot_widget_enabled'         => true,
            'chatbot_widget_position'        => 'bottom-right',
            'chatbot_welcome_message'        => __( 'Hello! How can I help you today?', 'ai-business-automation' ),
            'seo_auto_analyze'               => true,
            'content_default_language'       => 'en',
            'content_default_tone'           => 'professional',
        ];

        $existing = get_option( 'aibawp_settings', [] );
        if ( empty( $existing ) ) {
            update_option( 'aibawp_settings', $defaults );
        }
    }

    private static function schedule_cron_jobs(): void {
        if ( ! wp_next_scheduled( 'aibawp_daily_cleanup' ) ) {
            wp_schedule_event( time(), 'daily', 'aibawp_daily_cleanup' );
        }
        if ( ! wp_next_scheduled( 'aibawp_sync_analytics' ) ) {
            wp_schedule_event( time(), 'hourly', 'aibawp_sync_analytics' );
        }
        if ( ! wp_next_scheduled( 'aibawp_process_abandoned_carts' ) ) {
            wp_schedule_event( time(), 'hourly', 'aibawp_process_abandoned_carts' );
        }
        if ( ! wp_next_scheduled( 'aibawp_rebuild_embeddings' ) ) {
            wp_schedule_event( time() + 3600, 'twicedaily', 'aibawp_rebuild_embeddings' );
        }
    }

    private static function create_pages(): void {
        // Create chatbot widget page if not exists.
        $existing = get_page_by_path( 'ai-chat' );
        if ( ! $existing ) {
            wp_insert_post( [
                'post_title'   => __( 'AI Chat', 'ai-business-automation' ),
                'post_name'    => 'ai-chat',
                'post_status'  => 'publish',
                'post_type'    => 'page',
                'post_content' => '[aibawp_chatbot]',
                'post_author'  => get_current_user_id(),
            ] );
        }
    }
}
