<?php
/**
 * License Manager – handles license key storage and UI helpers.
 *
 * @package AIBAWP\Includes
 */

declare(strict_types=1);

namespace AIBAWP\Includes;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class LicenseManager {

    /**
     * Show admin notice when license is expired or invalid.
     */
    public static function register_notices(): void {
        add_action( 'admin_notices',   [ self::class, 'maybe_show_notice' ] );
        add_action( 'wp_ajax_aibawp_dismiss_notice', [ self::class, 'ajax_dismiss_notice' ] );
    }

    /**
     * AJAX: dismiss a notice by storing a flag in user meta.
     */
    public static function ajax_dismiss_notice(): void {
        check_ajax_referer( 'aibawp_nonce', 'nonce' );

        $key = sanitize_key( $_POST['key'] ?? '' );
        if ( $key ) {
            update_user_meta( get_current_user_id(), $key, true );
        }

        wp_send_json_success();
    }

    public static function maybe_show_notice(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Suppress on our own settings page.
        if ( ( $_GET['page'] ?? '' ) === 'aibawp-settings' ) {
            return;
        }

        $status = aibawp()->license()->get_status();

        if ( $status['valid'] ) {
            // Warn when credits are low.
            $pct = $status['credits_total'] > 0
                ? ( $status['credits_remaining'] / $status['credits_total'] ) * 100
                : 100;

            if ( $pct < 10 ) {
                self::render_notice(
                    sprintf(
                        /* translators: %d: remaining credits */
                        __( '⚡ <strong>AIBAWP:</strong> Your AI credits are running low (%d remaining). <a href="%s">Top up now</a> to keep automations running.', 'ai-business-automation' ),
                        $status['credits_remaining'],
                        esc_url( 'https://aibawp.com/pricing' )
                    ),
                    'warning'
                );
            }
            return;
        }

        // Free tier notice after 3 days.
        $activated_at = (int) strtotime( (string) get_option( 'aibawp_activated_at', 'now' ) );
        if ( time() - $activated_at < 3 * DAY_IN_SECONDS ) {
            return;
        }

        self::render_notice(
            sprintf(
                /* translators: %s: upgrade URL */
                __( '🚀 <strong>AI Business Automation</strong> — You\'re on the free plan. <a href="%s" target="_blank">Upgrade to Pro</a> to unlock chatbot training, WooCommerce AI, and unlimited content generation.', 'ai-business-automation' ),
                esc_url( 'https://aibawp.com/pricing' )
            ),
            'info',
            'aibawp_upgrade_dismissed'
        );
    }

    private static function render_notice( string $message, string $type = 'info', string $dismiss_key = '' ): void {
        if ( $dismiss_key && get_user_meta( get_current_user_id(), $dismiss_key, true ) ) {
            return;
        }

        $dismiss_btn = $dismiss_key
            ? '<button type="button" class="notice-dismiss" onclick="(function(el,key){wp.ajax.post(\'aibawp_dismiss_notice\',{key:key,nonce:\'' . wp_create_nonce( 'aibawp_nonce' ) . '\'}).then(()=>el.closest(\'.notice\').remove());})(this,\'' . esc_js( $dismiss_key ) . '\')"><span class="screen-reader-text">Dismiss</span></button>'
            : '';

        printf(
            '<div class="notice notice-%s is-dismissible">%s<p>%s</p></div>',
            esc_attr( $type ),
            $dismiss_btn,
            wp_kses_post( $message )
        );
    }
}
