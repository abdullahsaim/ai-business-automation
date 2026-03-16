<?php
/**
 * Product Enhancer – AI product description and image generation.
 *
 * @package AIBAWP\Modules\WoocommerceAi
 */

declare(strict_types=1);

namespace AIBAWP\Modules\WoocommerceAi;

use AIBAWP\Includes\PluginCore;
use AIBAWP\Includes\Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class ProductEnhancer {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Generate and save AI description for a single product.
     */
    public function enhance_product( int $product_id, array $opts = [] ): array {
        $product = wc_get_product( $product_id );
        if ( ! $product ) {
            throw new \InvalidArgumentException( "Product {$product_id} not found." );
        }

        // Build feature list from attributes.
        $features = $this->extract_features( $product );

        // Generate description.
        $result = $this->plugin->ai()->generate( 'product_description', [
            'product_name'    => $product->get_name(),
            'category'        => $this->get_categories( $product ),
            'features'        => $features,
            'target_customer' => sanitize_text_field( $opts['target_customer'] ?? 'shoppers' ),
            'tone'            => sanitize_key( $opts['tone'] ?? 'persuasive' ),
        ], [ 'max_tokens' => 800, 'temperature' => 0.7 ] );

        // Short description from first paragraph.
        $short = $this->extract_short( $result );

        // Save to WooCommerce product.
        if ( $opts['save'] ?? true ) {
            $product->set_description( wp_kses_post( $result ) );
            $product->set_short_description( wp_kses_post( $short ) );
            $product->save();

            update_post_meta( $product_id, '_aibawp_ai_description', true );
        }

        return [
            'product_id'        => $product_id,
            'description'       => $result,
            'short_description' => $short,
        ];
    }

    /**
     * Bulk enhance multiple products.
     *
     * @param int[] $product_ids
     * @return array<int, array<string,mixed>>
     */
    public function bulk_enhance( array $product_ids, array $opts = [] ): array {
        $results = [];

        foreach ( $product_ids as $id ) {
            try {
                $results[ $id ] = $this->enhance_product( $id, $opts );
            } catch ( \Throwable $e ) {
                $results[ $id ] = [ 'error' => $e->getMessage() ];
            }

            // Throttle: avoid hitting rate limits.
            usleep( 200000 ); // 200ms
        }

        return $results;
    }

    /**
     * Handle queued description generation.
     */
    public function handle_queued( int $product_id ): void {
        try {
            $this->enhance_product( $product_id );
        } catch ( \Throwable $e ) {
            $this->plugin->ai(); // Log via AI service is already done.
            error_log( "[AIBAWP] Product enhancer failed for {$product_id}: " . $e->getMessage() );
        }
    }

    /**
     * Suggest pricing based on product data and category averages.
     */
    public function suggest_pricing( int $product_id ): array {
        $product = wc_get_product( $product_id );
        if ( ! $product ) {
            throw new \InvalidArgumentException( "Product {$product_id} not found." );
        }

        $category     = $this->get_categories( $product );
        $current_price = $product->get_price();

        // Get category price range.
        $cat_ids  = $product->get_category_ids();
        $min_price = $max_price = 0;

        if ( ! empty( $cat_ids ) ) {
            global $wpdb;
            $prices = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prepare(
                    "SELECT MIN(CAST(meta_value AS DECIMAL(10,2))) as min_price,
                            MAX(CAST(meta_value AS DECIMAL(10,2))) as max_price
                     FROM {$wpdb->postmeta} pm
                     JOIN {$wpdb->term_relationships} tr ON tr.object_id = pm.post_id
                     WHERE pm.meta_key = '_price'
                       AND tr.term_taxonomy_id IN (" . implode( ',', array_map( 'intval', $cat_ids ) ) . ")
                       AND CAST(meta_value AS DECIMAL(10,2)) > 0",
                ),
                ARRAY_A
            );
            $min_price = (float) ( $prices['min_price'] ?? 0 );
            $max_price = (float) ( $prices['max_price'] ?? 0 );
        }

        $prompt = "Suggest optimal pricing for an e-commerce product.\n" .
                  "Product: {$product->get_name()}\n" .
                  "Category: {$category}\n" .
                  "Current price: {$current_price} " . get_woocommerce_currency() . "\n" .
                  "Category price range: {$min_price} – {$max_price} " . get_woocommerce_currency() . "\n" .
                  "Product description: " . Helper::truncate_words( Helper::strip_html( $product->get_description() ), 50 ) . "\n\n" .
                  "Return JSON: {\"suggested_price\": 0.00, \"reasoning\": \"...\", \"confidence\": \"low|medium|high\"}";

        $result = $this->plugin->ai()->chat(
            [ [ 'role' => 'user', 'content' => $prompt ] ],
            [ 'max_tokens' => 200, 'temperature' => 0.3 ]
        );

        $clean = preg_replace( '/```json|```/', '', $result );
        $data  = json_decode( trim( $clean ?? '' ), true );

        return is_array( $data ) ? $data : [
            'suggested_price' => $current_price,
            'reasoning'       => 'Unable to analyze pricing at this time.',
            'confidence'      => 'low',
        ];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function extract_features( \WC_Product $product ): string {
        $lines = [];

        foreach ( $product->get_attributes() as $attr ) {
            $label   = wc_attribute_label( $attr->get_name() );
            $options = $attr->get_options();
            if ( ! empty( $options ) ) {
                $lines[] = "{$label}: " . implode( ', ', (array) $options );
            }
        }

        if ( $product->get_weight() ) {
            $lines[] = 'Weight: ' . $product->get_weight() . ' ' . get_option( 'woocommerce_weight_unit' );
        }
        if ( $product->get_length() ) {
            $dims    = "{$product->get_length()} x {$product->get_width()} x {$product->get_height()}";
            $lines[] = 'Dimensions: ' . $dims . ' ' . get_option( 'woocommerce_dimension_unit' );
        }

        return implode( "\n", $lines );
    }

    private function get_categories( \WC_Product $product ): string {
        $cats = wp_get_post_terms( $product->get_id(), 'product_cat', [ 'fields' => 'names' ] );
        return is_array( $cats ) ? implode( ', ', $cats ) : '';
    }

    private function extract_short( string $html ): string {
        preg_match( '/<p>(.*?)<\/p>/s', $html, $m );
        return $m[0] ?? wp_trim_words( wp_strip_all_tags( $html ), 30 );
    }
}
