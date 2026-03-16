<?php
/**
 * Product Description – AI e-commerce copy generator.
 *
 * @package AIBAWP\Modules\ContentAi
 */

declare(strict_types=1);

namespace AIBAWP\Modules\ContentAi;

use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class ProductDescription {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Generate product description.
     *
     * @param array{
     *   product_id?: int,
     *   product_name?: string,
     *   category?: string,
     *   features?: string,
     *   target_customer?: string,
     *   tone?: string
     * } $params
     */
    public function generate( array $params ): array {
        // If product_id given, pull data from WooCommerce.
        if ( ! empty( $params['product_id'] ) && function_exists( 'wc_get_product' ) ) {
            $product = wc_get_product( (int) $params['product_id'] );
            if ( $product ) {
                $params['product_name']    = $params['product_name']    ?? $product->get_name();
                $params['category']        = $params['category']        ?? implode( ', ', wp_get_post_terms( $product->get_id(), 'product_cat', [ 'fields' => 'names' ] ) );
                $params['features']        = $params['features']        ?? $this->extract_features_from_attributes( $product );
            }
        }

        $description = $this->plugin->ai()->generate( 'product_description', [
            'product_name'    => sanitize_text_field( $params['product_name']    ?? '' ),
            'category'        => sanitize_text_field( $params['category']        ?? '' ),
            'features'        => sanitize_textarea_field( $params['features']    ?? '' ),
            'target_customer' => sanitize_text_field( $params['target_customer'] ?? 'general shoppers' ),
            'tone'            => sanitize_key( $params['tone'] ?? 'persuasive' ),
        ], [ 'max_tokens' => 800, 'temperature' => 0.7 ] );

        // Short description (first paragraph only).
        $short = $this->extract_short_description( $description );

        return [
            'description'       => $description,
            'short_description' => $short,
        ];
    }

    /**
     * Bulk generate for multiple product IDs.
     *
     * @param int[] $product_ids
     * @return array<int, array<string,string>>
     */
    public function bulk_generate( array $product_ids ): array {
        $results = [];
        foreach ( $product_ids as $id ) {
            try {
                $results[ $id ] = $this->generate( [ 'product_id' => $id ] );
            } catch ( \Throwable $e ) {
                $results[ $id ] = [ 'error' => $e->getMessage() ];
            }
        }
        return $results;
    }

    /** Extract WooCommerce product attributes as a features string. */
    private function extract_features_from_attributes( \WC_Product $product ): string {
        $attributes = $product->get_attributes();
        $lines      = [];

        foreach ( $attributes as $attribute ) {
            $name   = wc_attribute_label( $attribute->get_name() );
            $values = $attribute->get_terms() ?: [];
            $val    = is_array( $values )
                ? implode( ', ', array_map( fn( $t ) => $t->name, $values ) )
                : implode( ', ', $attribute->get_options() );

            $lines[] = "{$name}: {$val}";
        }

        return implode( "\n", $lines );
    }

    /** Extract first paragraph as short description. */
    private function extract_short_description( string $html ): string {
        preg_match( '/<p>(.*?)<\/p>/s', $html, $matches );
        return $matches[0] ?? wp_trim_words( wp_strip_all_tags( $html ), 30 );
    }
}
