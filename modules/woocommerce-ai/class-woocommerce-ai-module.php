<?php
/**
 * WooCommerce AI Module – product enhancer, review responder, upsell engine, cart recovery.
 *
 * @package AIBAWP\Modules\WoocommerceAi
 */

declare(strict_types=1);

namespace AIBAWP\Modules\WoocommerceAi;

use AIBAWP\Includes\BaseModule;
use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class WoocommerceAiModule extends BaseModule {

    private ProductEnhancer  $enhancer;
    private ReviewResponder  $reviewer;
    private UpsellEngine     $upsell;
    private CartRecovery     $cart_recovery;

    public function __construct( PluginCore $plugin ) {
        parent::__construct( $plugin );
        $this->enhancer      = new ProductEnhancer( $plugin );
        $this->reviewer      = new ReviewResponder( $plugin );
        $this->upsell        = new UpsellEngine( $plugin );
        $this->cart_recovery = new CartRecovery( $plugin );
    }

    public function get_slug(): string {
        return 'woocommerce_ai';
    }

    public function register(): void {
        if ( ! $this->plugin->is_woocommerce_active() ) {
            return;
        }

        // Product page: inject upsell widget.
        add_action( 'woocommerce_after_single_product_summary', [ $this->upsell, 'render_recommendations' ], 15 );

        // Generate descriptions when product is saved (async).
        add_action( 'woocommerce_save_product_post', [ $this, 'on_product_save' ], 10, 1 );

        // Review automation.
        add_action( 'wp_insert_comment',             [ $this, 'on_new_review' ],   10, 2 );
        add_action( 'comment_approved_product',      [ $this, 'on_review_approved' ] );

        // Order hooks.
        add_action( 'woocommerce_new_order',          [ $this->cart_recovery, 'on_order_created' ] );
        add_action( 'woocommerce_cart_updated',       [ $this->cart_recovery, 'track_cart' ] );
        add_action( 'woocommerce_order_status_changed', [ $this, 'on_order_status_changed' ], 10, 4 );

        // Abandoned cart cron.
        add_action( 'aibawp_process_abandoned_carts',  [ $this->cart_recovery, 'process_abandoned_carts' ] );
        add_action( 'aibawp_cart_recovery_email',      [ $this->cart_recovery, 'send_recovery_email' ], 10, 2 );

        // Queue handlers.
        add_action( 'aibawp_generate_product_description', [ $this->enhancer, 'handle_queued' ] );

        // Low stock alert.
        add_action( 'woocommerce_low_stock', [ $this, 'on_low_stock' ] );
    }

    // ── Hooks ─────────────────────────────────────────────────────────────────

    public function on_product_save( int $post_id ): void {
        $auto_generate = (bool) $this->plugin->get_settings( 'woo_auto_generate_description', false );
        if ( ! $auto_generate ) {
            return;
        }

        $product = wc_get_product( $post_id );
        if ( ! $product ) {
            return;
        }

        // Only generate if description is empty.
        if ( empty( trim( $product->get_description() ) ) ) {
            $this->queue()->dispatch( 'aibawp_generate_product_description', [ $post_id ] );
        }
    }

    public function on_new_review( int $comment_id, \WP_Comment $comment ): void {
        if ( 'product' !== get_post_type( $comment->comment_post_ID ) ) {
            return;
        }

        $auto_respond = (bool) $this->plugin->get_settings( 'woo_auto_respond_reviews', false );
        if ( $auto_respond && $comment->comment_approved ) {
            $this->queue()->dispatch( 'aibawp_respond_review', [ $comment_id ] );
        }
    }

    public function on_review_approved( int $comment_id ): void {
        $this->queue()->dispatch( 'aibawp_respond_review', [ $comment_id ] );
    }

    public function on_order_status_changed( int $order_id, string $old_status, string $new_status, \WC_Order $order ): void {
        /**
         * Fires when a WooCommerce order changes status.
         */
        do_action( 'aibawp_woo_order_status_changed', $order_id, $old_status, $new_status, $order );
    }

    public function on_low_stock( \WC_Product $product ): void {
        /**
         * Fires when a product goes low stock.
         */
        do_action( 'aibawp_woo_low_stock', $product->get_id(), $product->get_stock_quantity() );
    }

    // ── Public API ────────────────────────────────────────────────────────────

    public function enhancer(): ProductEnhancer {
        return $this->enhancer;
    }

    public function reviewer(): ReviewResponder {
        return $this->reviewer;
    }

    public function upsell(): UpsellEngine {
        return $this->upsell;
    }

    public function cart_recovery(): CartRecovery {
        return $this->cart_recovery;
    }
}
