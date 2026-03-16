<?php
/**
 * Review Responder – AI-generated WooCommerce review responses.
 *
 * @package AIBAWP\Modules\WoocommerceAi
 */

declare(strict_types=1);

namespace AIBAWP\Modules\WoocommerceAi;

use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class ReviewResponder {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Generate a response for a WooCommerce review.
     *
     * @return array{response: string, comment_id: int}
     */
    public function generate_response( int $comment_id, bool $post_as_reply = false ): array {
        $comment = get_comment( $comment_id );
        if ( ! $comment ) {
            throw new \InvalidArgumentException( "Comment {$comment_id} not found." );
        }

        $product     = wc_get_product( $comment->comment_post_ID );
        $rating      = (int) get_comment_meta( $comment_id, 'rating', true );
        $review_text = sanitize_textarea_field( $comment->comment_content );
        $reviewer    = sanitize_text_field( $comment->comment_author );

        $response = $this->plugin->ai()->generate( 'review_response', [
            'business_name' => get_bloginfo( 'name' ),
            'rating'        => $rating ?: 3,
            'review_text'   => $review_text,
            'product_name'  => $product ? $product->get_name() : get_the_title( $comment->comment_post_ID ),
        ], [ 'max_tokens' => 250, 'temperature' => 0.6 ] );

        if ( $post_as_reply ) {
            $this->post_reply( $comment_id, $response );
        } else {
            // Save as draft reply in post meta for admin review.
            update_comment_meta( $comment_id, '_aibawp_draft_reply', $response );
        }

        return [
            'response'   => $response,
            'comment_id' => $comment_id,
        ];
    }

    /**
     * Actually post the reply comment.
     */
    public function post_reply( int $parent_id, string $response ): int|\WP_Error {
        $parent = get_comment( $parent_id );
        if ( ! $parent ) {
            return new \WP_Error( 'not_found', 'Parent comment not found.' );
        }

        $comment_data = [
            'comment_post_ID'      => $parent->comment_post_ID,
            'comment_content'      => wp_kses_post( $response ),
            'comment_parent'       => $parent_id,
            'comment_author'       => get_bloginfo( 'name' ),
            'comment_author_email' => get_option( 'admin_email' ),
            'comment_approved'     => 1,
            'user_id'              => 0,
        ];

        return wp_insert_comment( $comment_data );
    }

    /**
     * Get pending (draft) responses awaiting admin approval.
     *
     * @return array<array<string,mixed>>
     */
    public function get_pending_responses(): array {
        global $wpdb;

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT c.comment_ID, c.comment_content, c.comment_author,
                    c.comment_post_ID, p.post_title,
                    cm.meta_value AS draft_reply,
                    CAST(rm.meta_value AS UNSIGNED) AS rating
             FROM {$wpdb->comments} c
             JOIN {$wpdb->commentmeta} cm ON cm.comment_id = c.comment_ID AND cm.meta_key = '_aibawp_draft_reply'
             JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
             LEFT JOIN {$wpdb->commentmeta} rm ON rm.comment_id = c.comment_ID AND rm.meta_key = 'rating'
             WHERE c.comment_approved = '1'
             ORDER BY c.comment_date DESC
             LIMIT 50",
            ARRAY_A
        ) ?: [];
    }
}


/**
 * Upsell Engine – AI-powered product recommendations.
 */
final class UpsellEngine {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Get AI upsell recommendations for a product.
     *
     * @return array<array{product_id: int, reason: string, type: string, product?: \WC_Product}>
     */
    public function get_recommendations( int $product_id, int $limit = 3 ): array {
        $cache_key = "upsell_{$product_id}_{$limit}";
        $cached    = $this->plugin->cache()->get( $cache_key );
        if ( null !== $cached ) {
            return $cached;
        }

        $product = wc_get_product( $product_id );
        if ( ! $product ) {
            return [];
        }

        // Get available products in same/related categories.
        $cat_ids  = $product->get_category_ids();
        $products = wc_get_products( [
            'category'   => array_map( fn( $id ) => get_term( $id )->slug ?? '', $cat_ids ),
            'status'     => 'publish',
            'limit'      => 20,
            'exclude'    => [ $product_id ],
            'return'     => 'ids',
        ] );

        if ( empty( $products ) ) {
            return $this->get_bestseller_fallback( $product_id, $limit );
        }

        // Get order history for collaborative filtering.
        $order_history = $this->get_frequently_bought_together( $product_id );

        $product_list = implode( "\n", array_map( function ( $pid ) {
            $p = wc_get_product( $pid );
            return $p ? "ID:{$pid} - {$p->get_name()} - " . wc_price( $p->get_price() ) : '';
        }, array_slice( $products, 0, 10 ) ) );

        try {
            $result = $this->plugin->ai()->generate( 'upsell_recommendations', [
                'purchased_product' => $product->get_name(),
                'order_history'     => $order_history ?: 'No order history available',
                'available_products' => $product_list,
            ], [ 'max_tokens' => 300, 'temperature' => 0.3 ] );

            $clean = preg_replace( '/```json|```/', '', $result );
            $recs  = json_decode( trim( $clean ?? '' ), true );

            if ( is_array( $recs ) ) {
                $recs = array_filter( $recs, fn( $r ) => wc_get_product( $r['product_id'] ?? 0 ) );
                $recs = array_slice( array_values( $recs ), 0, $limit );

                // Hydrate with product objects.
                foreach ( $recs as &$rec ) {
                    $rec['product'] = wc_get_product( $rec['product_id'] );
                }
                unset( $rec );

                $this->plugin->cache()->set( $cache_key, $recs, HOUR_IN_SECONDS * 6 );
                return $recs;
            }
        } catch ( \Throwable $e ) {
            // Fall through to bestseller fallback.
        }

        return $this->get_bestseller_fallback( $product_id, $limit );
    }

    /**
     * Render recommendations on product page.
     */
    public function render_recommendations(): void {
        global $product;

        if ( ! $product ) {
            return;
        }

        $recs = $this->get_recommendations( $product->get_id() );
        if ( empty( $recs ) ) {
            return;
        }

        echo '<section class="aibawp-upsells"><h2>' . esc_html__( 'You might also like', 'ai-business-automation' ) . '</h2><ul class="products">'; // phpcs:ignore
        foreach ( $recs as $rec ) {
            $p = $rec['product'] ?? null;
            if ( ! $p ) {
                continue;
            }
            echo '<li class="product">';
            echo '<a href="' . esc_url( get_permalink( $p->get_id() ) ) . '">';
            echo $p->get_image( 'woocommerce_thumbnail' ); // phpcs:ignore
            echo '<h3>' . esc_html( $p->get_name() ) . '</h3>';
            echo '<span class="price">' . $p->get_price_html() . '</span>'; // phpcs:ignore
            echo '</a>';
            echo '<small class="aibawp-reason">' . esc_html( $rec['reason'] ?? '' ) . '</small>';
            echo '</li>';
        }
        echo '</ul></section>';
    }

    private function get_frequently_bought_together( int $product_id ): string {
        global $wpdb;

        $orders = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT DISTINCT oi.order_id
                 FROM {$wpdb->prefix}woocommerce_order_items oi
                 JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oim.order_item_id = oi.order_item_id
                 WHERE oim.meta_key = '_product_id' AND oim.meta_value = %d
                 LIMIT 50",
                $product_id
            )
        );

        if ( empty( $orders ) ) {
            return '';
        }

        $placeholders = implode( ',', array_fill( 0, count( $orders ), '%d' ) );
        $co_products  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT oim.meta_value AS product_id, COUNT(*) AS frequency
                 FROM {$wpdb->prefix}woocommerce_order_items oi
                 JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oim.order_item_id = oi.order_item_id
                 WHERE oi.order_id IN ({$placeholders})
                   AND oim.meta_key = '_product_id'
                   AND oim.meta_value != %d
                 GROUP BY oim.meta_value
                 ORDER BY frequency DESC
                 LIMIT 5",
                ...[...$orders, $product_id]
            ),
            ARRAY_A
        ) ?: [];

        if ( empty( $co_products ) ) {
            return '';
        }

        return implode( ', ', array_map( function ( $row ) {
            $p = wc_get_product( (int) $row['product_id'] );
            return $p ? $p->get_name() . " ({$row['frequency']} orders)" : '';
        }, $co_products ) );
    }

    /** @return array<array<string,mixed>> */
    private function get_bestseller_fallback( int $exclude_id, int $limit ): array {
        $products = wc_get_products( [
            'status'     => 'publish',
            'limit'      => $limit,
            'exclude'    => [ $exclude_id ],
            'orderby'    => 'popularity',
            'order'      => 'DESC',
            'return'     => 'ids',
        ] );

        return array_map( fn( $id ) => [
            'product_id' => $id,
            'reason'     => __( 'Popular product', 'ai-business-automation' ),
            'type'       => 'cross-sell',
            'product'    => wc_get_product( $id ),
        ], $products );
    }
}


/**
 * Cart Recovery – abandoned cart detection and recovery email sequences.
 */
final class CartRecovery {

    private PluginCore $plugin;
    private const ABANDON_THRESHOLD = 3600; // 1 hour.

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Track cart updates.
     */
    public function track_cart(): void {
        if ( ! WC()->cart || WC()->cart->is_empty() ) {
            return;
        }

        $session_id = WC()->session ? WC()->session->get_customer_id() : '';
        if ( empty( $session_id ) ) {
            return;
        }

        $user_id  = get_current_user_id();
        $email    = $user_id ? get_userdata( $user_id )->user_email : (string) WC()->session->get( 'billing_email', '' );
        $cart     = WC()->cart->get_cart();
        $total    = WC()->cart->get_cart_total();

        if ( empty( $cart ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'aibawp_abandoned_carts';

        $existing = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare( "SELECT id FROM {$table} WHERE session_id = %s", $session_id )
        );

        $cart_data = [
            'site_id'       => get_current_blog_id(),
            'session_id'    => $session_id,
            'user_id'       => $user_id ?: null,
            'email'         => $email ?: null,
            'cart_contents' => wp_json_encode( $cart ),
            'cart_total'    => WC()->cart->get_subtotal(),
            'currency'      => get_woocommerce_currency(),
            'status'        => 'abandoned',
            'abandoned_at'  => current_time( 'mysql' ),
        ];

        if ( $existing ) {
            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $table,
                $cart_data,
                [ 'id' => (int) $existing ],
                array_fill( 0, count( $cart_data ), '%s' ),
                [ '%d' ]
            );
        } else {
            $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $table,
                $cart_data,
                array_fill( 0, count( $cart_data ), '%s' )
            );
        }
    }

    /**
     * When an order is created, mark cart as recovered.
     */
    public function on_order_created( int $order_id ): void {
        $order      = wc_get_order( $order_id );
        $session_id = WC()->session ? WC()->session->get_customer_id() : '';

        if ( ! $session_id ) {
            return;
        }

        global $wpdb;
        $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_abandoned_carts',
            [
                'status'             => 'recovered',
                'recovered_at'       => current_time( 'mysql' ),
                'recovery_order_id'  => $order_id,
            ],
            [ 'session_id' => $session_id ],
            [ '%s', '%s', '%d' ],
            [ '%s' ]
        );
    }

    /**
     * Cron: find abandoned carts and queue recovery emails.
     */
    public function process_abandoned_carts(): void {
        global $wpdb;

        $threshold = gmdate( 'Y-m-d H:i:s', time() - self::ABANDON_THRESHOLD );

        // Email 1: carts abandoned > 1 hour with valid email, no email sent.
        $carts = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id, session_id, email, cart_contents, cart_total
                FROM {$wpdb->prefix}aibawp_abandoned_carts
                WHERE site_id = %d
                  AND status = 'abandoned'
                  AND email IS NOT NULL
                  AND email != ''
                  AND abandoned_at <= %s
                LIMIT 50",
                get_current_blog_id(),
                $threshold
            ),
            ARRAY_A
        ) ?: [];

        foreach ( $carts as $cart ) {
            $this->plugin->queue()->dispatch_cart_recovery( $cart['session_id'], 1, 0 );

            global $wpdb;
            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prefix . 'aibawp_abandoned_carts',
                [ 'status' => 'email_1_sent' ],
                [ 'session_id' => $cart['session_id'] ],
                [ '%s' ],
                [ '%s' ]
            );
        }

        // Email 2: 24hrs after email 1.
        $delay_24h = gmdate( 'Y-m-d H:i:s', time() - ( 24 * HOUR_IN_SECONDS ) );
        $carts_2   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id, session_id, email FROM {$wpdb->prefix}aibawp_abandoned_carts
                WHERE site_id = %d AND status = 'email_1_sent' AND abandoned_at <= %s LIMIT 50",
                get_current_blog_id(),
                $delay_24h
            ),
            ARRAY_A
        ) ?: [];

        foreach ( $carts_2 as $cart ) {
            $this->plugin->queue()->dispatch_cart_recovery( $cart['session_id'], 2, 0 );
            $wpdb->update( $wpdb->prefix . 'aibawp_abandoned_carts', [ 'status' => 'email_2_sent' ], [ 'session_id' => $cart['session_id'] ] ); // phpcs:ignore
        }
    }

    /**
     * Send a recovery email for a specific cart session.
     */
    public function send_recovery_email( string $session_id, int $step = 1 ): bool {
        global $wpdb;

        $cart = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}aibawp_abandoned_carts WHERE session_id = %s",
                $session_id
            ),
            ARRAY_A
        );

        if ( ! $cart || empty( $cart['email'] ) ) {
            return false;
        }

        $cart_items    = $this->format_cart_items( json_decode( $cart['cart_contents'], true ) ?: [] );
        $customer_name = $this->get_customer_name( $cart );

        // Generate email content via AI.
        $result = $this->plugin->ai()->generate( 'abandoned_cart_email', [
            'customer_name'  => $customer_name ?: __( 'there', 'ai-business-automation' ),
            'cart_items'     => $cart_items,
            'cart_total'     => wc_price( $cart['cart_total'] ),
            'business_name'  => get_bloginfo( 'name' ),
            'email_number'   => $step,
        ], [ 'max_tokens' => 600 ] );

        $clean     = preg_replace( '/```json|```/', '', $result );
        $email_data = json_decode( trim( $clean ?? '' ), true );

        if ( ! is_array( $email_data ) || empty( $email_data['subject'] ) ) {
            // Fallback subject.
            $email_data = [
                'subject'   => sprintf( __( 'You left something behind, %s!', 'ai-business-automation' ), $customer_name ),
                'html_body' => "<p>Hi {$customer_name}, you left items in your cart.</p>",
            ];
        }

        // Send via wp_mail.
        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_bloginfo( 'name' ) . ' <' . get_option( 'admin_email' ) . '>',
        ];

        $sent = wp_mail(
            $cart['email'],
            sanitize_text_field( $email_data['subject'] ),
            wp_kses_post( $email_data['html_body'] ?? '' ),
            $headers
        );

        do_action( 'aibawp_cart_recovery_email_sent', $session_id, $step, $sent );

        return $sent;
    }

    private function format_cart_items( array $cart ): string {
        $lines = [];
        foreach ( $cart as $item ) {
            $name     = $item['data'] instanceof \WC_Product ? $item['data']->get_name() : ( $item['name'] ?? 'Product' );
            $qty      = $item['quantity'] ?? 1;
            $price    = isset( $item['line_total'] ) ? wc_price( $item['line_total'] ) : '';
            $lines[]  = "- {$name} (x{$qty}) {$price}";
        }
        return implode( "\n", $lines );
    }

    private function get_customer_name( array $cart ): string {
        if ( ! empty( $cart['user_id'] ) ) {
            $user = get_userdata( (int) $cart['user_id'] );
            return $user ? $user->display_name : '';
        }
        return '';
    }

    /**
     * Get cart recovery stats.
     *
     * @return array{total_abandoned: int, recovered: int, recovery_rate: float, revenue_recovered: float}
     */
    public function get_stats( int $days = 30 ): array {
        global $wpdb;

        $since = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN status = 'recovered' THEN 1 ELSE 0 END) AS recovered,
                    SUM(CASE WHEN status = 'recovered' THEN cart_total ELSE 0 END) AS recovered_revenue
                FROM {$wpdb->prefix}aibawp_abandoned_carts
                WHERE site_id = %d AND abandoned_at >= %s",
                get_current_blog_id(),
                $since
            ),
            ARRAY_A
        );

        $total     = (int) ( $row['total']    ?? 0 );
        $recovered = (int) ( $row['recovered'] ?? 0 );

        return [
            'total_abandoned'   => $total,
            'recovered'         => $recovered,
            'recovery_rate'     => $total > 0 ? round( ( $recovered / $total ) * 100, 1 ) : 0.0,
            'revenue_recovered' => (float) ( $row['recovered_revenue'] ?? 0 ),
        ];
    }
}
