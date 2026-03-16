<?php
/**
 * Admin Ajax – handles non-REST AJAX calls from the admin UI.
 *
 * @package AIBAWP\Admin
 */

declare(strict_types=1);

namespace AIBAWP\Admin;

use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class AdminAjax {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    public function register(): void {
        // Nonce refresh endpoint (heartbeat).
        add_action( 'wp_ajax_aibawp_refresh_nonce', [ $this, 'refresh_nonce' ] );

        // Quick SEO score refresh from post list.
        add_action( 'wp_ajax_aibawp_quick_seo', [ $this, 'quick_seo' ] );

        // Dismiss admin notices.
        add_action( 'wp_ajax_aibawp_dismiss_notice', [ $this, 'dismiss_notice' ] );
    }

    public function refresh_nonce(): void {
        check_ajax_referer( 'aibawp_nonce', 'nonce' );
        wp_send_json_success( [ 'nonce' => wp_create_nonce( 'wp_rest' ) ] );
    }

    public function quick_seo(): void {
        check_ajax_referer( 'aibawp_nonce', 'nonce' );

        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Insufficient permissions.', 403 );
        }

        $post_id = absint( $_POST['post_id'] ?? 0 );
        if ( ! $post_id ) {
            wp_send_json_error( 'Invalid post ID.' );
        }

        $module = $this->plugin->module( 'seo' );
        if ( ! $module ) {
            wp_send_json_error( 'SEO module not active.' );
        }

        $score = $module->get_post_seo_score( $post_id );
        wp_send_json_success( [ 'score' => $score ] );
    }

    public function dismiss_notice(): void {
        check_ajax_referer( 'aibawp_nonce', 'nonce' );
        $key = sanitize_key( $_POST['key'] ?? '' );
        if ( $key ) {
            update_user_meta( get_current_user_id(), $key, true );
        }
        wp_send_json_success();
    }
}
