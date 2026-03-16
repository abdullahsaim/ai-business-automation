<?php
/**
 * Meta Generator – AI meta title and description generation.
 *
 * @package AIBAWP\Modules\Seo
 */

declare(strict_types=1);

namespace AIBAWP\Modules\Seo;

use AIBAWP\Includes\PluginCore;
use AIBAWP\Includes\Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class MetaGenerator {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Generate meta title and description for a post.
     *
     * @return array{meta_title: string, meta_description: string}
     */
    public function generate( int $post_id, string $keyword = '' ): array {
        $post = get_post( $post_id );
        if ( ! $post ) {
            throw new \InvalidArgumentException( "Post {$post_id} not found." );
        }

        $content   = Helper::truncate_words( Helper::strip_html( $post->post_content ), 100 );
        $site_name = get_bloginfo( 'name' );

        $result = $this->plugin->ai()->generate( 'meta_generator', [
            'title'           => $post->post_title,
            'content_summary' => $content,
            'keyword'         => $keyword,
            'business_name'   => $site_name,
        ], [ 'max_tokens' => 200, 'temperature' => 0.4 ] );

        $clean = preg_replace( '/```json|```/', '', $result );
        $data  = json_decode( trim( $clean ?? '' ), true );

        $meta_title = sanitize_text_field( $data['meta_title'] ?? $post->post_title );
        $meta_desc  = sanitize_textarea_field( $data['meta_description'] ?? '' );

        // Enforce character limits.
        if ( strlen( $meta_title ) > 60 ) {
            $meta_title = substr( $meta_title, 0, 57 ) . '...';
        }
        if ( strlen( $meta_desc ) > 160 ) {
            $meta_desc = substr( $meta_desc, 0, 157 ) . '...';
        }

        // Store in post meta (compatible with Yoast and RankMath).
        update_post_meta( $post_id, '_yoast_wpseo_title',   $meta_title );
        update_post_meta( $post_id, '_yoast_wpseo_metadesc', $meta_desc );
        update_post_meta( $post_id, 'rank_math_title',       $meta_title );
        update_post_meta( $post_id, 'rank_math_description', $meta_desc );

        // Also store in our analysis table.
        global $wpdb;
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "UPDATE {$wpdb->prefix}aibawp_seo_analysis SET meta_title = %s, meta_description = %s WHERE post_id = %d",
                $meta_title,
                $meta_desc,
                $post_id
            )
        );

        return [
            'meta_title'       => $meta_title,
            'meta_description' => $meta_desc,
        ];
    }
}


/**
 * Keyword Engine – suggests target keywords.
 */
final class KeywordEngine {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Suggest keywords for a topic.
     *
     * @param array<string,string> $context  e.g. ['business_type' => 'ecommerce', 'location' => 'US']
     * @return array<array{keyword: string, intent: string, difficulty: string, monthly_searches: string}>
     */
    public function suggest( string $topic, array $context = [] ): array {
        $result = $this->plugin->ai()->generate( 'keyword_suggestions', [
            'topic'         => sanitize_text_field( $topic ),
            'business_type' => sanitize_text_field( $context['business_type'] ?? 'general' ),
            'location'      => sanitize_text_field( $context['location'] ?? 'global' ),
            'content_snippet' => sanitize_textarea_field( $context['content'] ?? '' ),
        ], [ 'max_tokens' => 600, 'temperature' => 0.5 ] );

        $clean    = preg_replace( '/```json|```/', '', $result );
        $keywords = json_decode( trim( $clean ?? '' ), true );

        if ( ! is_array( $keywords ) ) {
            return [];
        }

        return array_map( fn( $kw ) => [
            'keyword'         => sanitize_text_field( $kw['keyword'] ?? '' ),
            'intent'          => sanitize_key( $kw['intent'] ?? 'informational' ),
            'difficulty'      => sanitize_key( $kw['difficulty'] ?? 'medium' ),
            'monthly_searches' => sanitize_text_field( $kw['monthly_searches'] ?? 'unknown' ),
        ], $keywords );
    }
}


/**
 * Schema Builder – generates JSON-LD schema markup.
 */
final class SchemaBuilder {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Generate and store schema for a post.
     *
     * @return array<string,mixed>
     */
    public function generate( int $post_id ): array {
        $post = get_post( $post_id );
        if ( ! $post ) {
            throw new \InvalidArgumentException( "Post {$post_id} not found." );
        }

        $type   = $post->post_type === 'product' ? 'product' : 'article';
        $schema = match ( $type ) {
            'product' => $this->generate_product_schema( $post_id ),
            default   => $this->generate_article_schema( $post_id, $post ),
        };

        // Store in our SEO table.
        global $wpdb;
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "UPDATE {$wpdb->prefix}aibawp_seo_analysis SET schema_json = %s WHERE post_id = %d",
                wp_json_encode( $schema ),
                $post_id
            )
        );

        return $schema;
    }

    /**
     * Get stored schema for a post.
     *
     * @return array<string,mixed>|null
     */
    public function get_stored_schema( int $post_id ): ?array {
        global $wpdb;

        $json = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT schema_json FROM {$wpdb->prefix}aibawp_seo_analysis WHERE post_id = %d ORDER BY analyzed_at DESC LIMIT 1",
                $post_id
            )
        );

        if ( ! $json ) {
            return null;
        }

        $schema = json_decode( $json, true );
        return is_array( $schema ) ? $schema : null;
    }

    private function generate_article_schema( int $post_id, \WP_Post $post ): array {
        $author      = get_the_author_meta( 'display_name', $post->post_author );
        $image_url   = get_the_post_thumbnail_url( $post_id, 'large' ) ?: '';
        $description = Helper::truncate_words( Helper::strip_html( $post->post_content ), 30 );

        try {
            $ai_result = $this->plugin->ai()->generate( 'schema_article', [
                'title'          => $post->post_title,
                'author'         => $author,
                'published_date' => get_the_date( 'c', $post ),
                'modified_date'  => get_the_modified_date( 'c', $post ),
                'description'    => $description,
                'url'            => get_permalink( $post_id ),
                'image_url'      => $image_url,
            ], [ 'max_tokens' => 400 ] );

            $clean  = preg_replace( '/```json|```/', '', $ai_result );
            $schema = json_decode( trim( $clean ?? '' ), true );

            if ( is_array( $schema ) ) {
                return $schema;
            }
        } catch ( \Throwable $e ) {
            // Fall through to hand-crafted schema.
        }

        // Fallback: build schema manually.
        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'Article',
            'headline'        => $post->post_title,
            'author'          => [ '@type' => 'Person', 'name' => $author ],
            'datePublished'   => get_the_date( 'c', $post ),
            'dateModified'    => get_the_modified_date( 'c', $post ),
            'description'     => $description,
            'url'             => get_permalink( $post_id ),
            'image'           => $image_url ?: null,
            'publisher'       => [
                '@type' => 'Organization',
                'name'  => get_bloginfo( 'name' ),
                'logo'  => [ '@type' => 'ImageObject', 'url' => '' ],
            ],
        ];
    }

    private function generate_product_schema( int $post_id ): array {
        if ( ! function_exists( 'wc_get_product' ) ) {
            return $this->generate_article_schema( $post_id, get_post( $post_id ) );
        }

        $product = wc_get_product( $post_id );
        if ( ! $product ) {
            return [];
        }

        $rating_count = $product->get_rating_count();
        $avg_rating   = $product->get_average_rating();

        $schema = [
            '@context'    => 'https://schema.org',
            '@type'       => 'Product',
            'name'        => $product->get_name(),
            'description' => Helper::strip_html( $product->get_description() ),
            'sku'         => $product->get_sku(),
            'image'       => get_the_post_thumbnail_url( $post_id, 'large' ) ?: '',
            'offers'      => [
                '@type'         => 'Offer',
                'price'         => $product->get_price(),
                'priceCurrency' => get_woocommerce_currency(),
                'availability'  => $product->is_in_stock()
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'url'           => get_permalink( $post_id ),
            ],
        ];

        if ( $rating_count > 0 ) {
            $schema['aggregateRating'] = [
                '@type'       => 'AggregateRating',
                'ratingValue' => $avg_rating,
                'reviewCount' => $rating_count,
            ];
        }

        return $schema;
    }
}
