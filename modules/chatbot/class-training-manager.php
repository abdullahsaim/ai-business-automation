<?php
/**
 * Training Manager – builds the RAG knowledge base from site content.
 *
 * @package AIBAWP\Modules\Chatbot
 */

declare(strict_types=1);

namespace AIBAWP\Modules\Chatbot;

use AIBAWP\Includes\PluginCore;
use AIBAWP\Includes\Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class TrainingManager {

    private PluginCore $plugin;
    private const CHUNK_TOKENS   = 512;
    private const CHUNK_OVERLAP  = 50;
    private const BATCH_SIZE     = 20;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Rebuild the full knowledge base (all published content).
     */
    public function rebuild_all( int $site_id = 0 ): array {
        $site_id = $site_id ?: get_current_blog_id();

        // Clear existing embeddings for this site.
        global $wpdb;
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}aibawp_chatbot_knowledge WHERE site_id = %d",
                $site_id
            )
        );

        $indexed  = 0;
        $post_types = apply_filters( 'aibawp_chatbot_post_types', [ 'post', 'page', 'product', 'faq' ] );

        foreach ( $post_types as $post_type ) {
            $posts = get_posts( [
                'post_type'      => $post_type,
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
            ] );

            foreach ( $posts as $post_id ) {
                $indexed += $this->index_post( (int) $post_id );
                // Small pause to avoid rate limiting.
                if ( $indexed % self::BATCH_SIZE === 0 ) {
                    sleep( 1 );
                }
            }
        }

        update_option( "aibawp_kb_last_rebuilt_{$site_id}", current_time( 'mysql' ) );
        update_option( "aibawp_kb_chunk_count_{$site_id}", $indexed );

        return [ 'chunks_indexed' => $indexed ];
    }

    /**
     * Index a single post (called on save_post hook).
     */
    public function index_post( int $post_id ): int {
        $post = get_post( $post_id );
        if ( ! $post || $post->post_status !== 'publish' ) {
            return 0;
        }

        // Build text to index.
        $text = $this->build_index_text( $post );
        if ( empty( trim( $text ) ) ) {
            return 0;
        }

        // Remove stale chunks for this post.
        global $wpdb;
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}aibawp_chatbot_knowledge WHERE site_id = %d AND source_id = %d",
                get_current_blog_id(),
                $post_id
            )
        );

        // Chunk the text.
        $chunks  = Helper::chunk_text( $text, self::CHUNK_TOKENS, self::CHUNK_OVERLAP );
        $indexed = 0;

        foreach ( $chunks as $i => $chunk ) {
            $hash = md5( $chunk );

            // Check if this exact chunk is already indexed (avoid duplicate embedding calls).
            $exists = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}aibawp_chatbot_knowledge WHERE content_hash = %s",
                    $hash
                )
            );

            if ( $exists ) {
                continue;
            }

            try {
                $embedding = $this->plugin->ai()->embed( $chunk );
                $embedding_json = ! empty( $embedding ) ? wp_json_encode( $embedding ) : null;
            } catch ( \Throwable $e ) {
                $embedding_json = null;
            }

            $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prefix . 'aibawp_chatbot_knowledge',
                [
                    'site_id'         => get_current_blog_id(),
                    'source_type'     => $post->post_type,
                    'source_id'       => $post_id,
                    'chunk_index'     => $i,
                    'content_text'    => $chunk,
                    'embedding'       => $embedding_json,
                    'embedding_model' => 'text-embedding-3-small',
                    'content_hash'    => $hash,
                ],
                [ '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s' ]
            );

            $indexed++;
        }

        return $indexed;
    }

    /**
     * Retrieve relevant context for a query using cosine similarity.
     */
    public function retrieve_context( string $query, int $top_k = 5 ): string {
        // Get query embedding.
        try {
            $query_embedding = $this->plugin->ai()->embed( $query );
        } catch ( \Throwable $e ) {
            return $this->keyword_search_fallback( $query );
        }

        if ( empty( $query_embedding ) ) {
            return $this->keyword_search_fallback( $query );
        }

        // Get all stored chunks with embeddings.
        global $wpdb;
        $chunks = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT content_text, embedding, source_type, source_id
                FROM {$wpdb->prefix}aibawp_chatbot_knowledge
                WHERE site_id = %d AND embedding IS NOT NULL
                LIMIT 500",
                get_current_blog_id()
            ),
            ARRAY_A
        ) ?: [];

        if ( empty( $chunks ) ) {
            return $this->keyword_search_fallback( $query );
        }

        // Score each chunk.
        $scored = [];
        foreach ( $chunks as $chunk ) {
            $embedding = json_decode( $chunk['embedding'], true );
            if ( ! is_array( $embedding ) ) {
                continue;
            }
            $score    = Helper::cosine_similarity( $query_embedding, $embedding );
            $scored[] = [ 'text' => $chunk['content_text'], 'score' => $score ];
        }

        // Sort by relevance.
        usort( $scored, fn( $a, $b ) => $b['score'] <=> $a['score'] );

        // Take top K.
        $top     = array_slice( $scored, 0, $top_k );
        $context = implode( "\n\n---\n\n", array_column( $top, 'text' ) );

        return $context ?: 'No specific information found about this topic.';
    }

    /**
     * Handle post saved hook.
     */
    public function handle_post_saved( int $post_id, \WP_Post $post ): void {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return;
        }
        if ( ! in_array( $post->post_status, [ 'publish', 'trash' ], true ) ) {
            return;
        }

        if ( $post->post_status === 'trash' ) {
            $this->remove_post( $post_id );
        } else {
            // Queue for async processing.
            $this->plugin->queue()->dispatch( 'aibawp_index_post', [ $post_id ] );
        }
    }

    /**
     * Remove post from knowledge base.
     */
    public function remove_post( int $post_id ): void {
        global $wpdb;
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}aibawp_chatbot_knowledge WHERE site_id = %d AND source_id = %d",
                get_current_blog_id(),
                $post_id
            )
        );
    }

    /**
     * Build indexable text from a post (title + excerpt + content).
     */
    private function build_index_text( \WP_Post $post ): string {
        $parts = [
            $post->post_title,
            Helper::strip_html( $post->post_excerpt ),
            Helper::strip_html( $post->post_content ),
        ];

        // WooCommerce: add product attributes.
        if ( $post->post_type === 'product' && function_exists( 'wc_get_product' ) ) {
            $product = wc_get_product( $post->ID );
            if ( $product ) {
                $parts[] = 'Price: ' . wc_price( $product->get_price() );
                $parts[] = 'SKU: ' . $product->get_sku();
                $parts[] = 'Stock status: ' . ( $product->is_in_stock() ? 'In stock' : 'Out of stock' );
                foreach ( $product->get_attributes() as $attr ) {
                    $parts[] = wc_attribute_label( $attr->get_name() ) . ': ' . implode( ', ', $attr->get_options() );
                }
            }
        }

        return implode( ' ', array_filter( $parts ) );
    }

    /**
     * Keyword-based search fallback when embeddings are unavailable.
     */
    private function keyword_search_fallback( string $query ): string {
        $posts = new \WP_Query( [
            'post_type'      => [ 'post', 'page', 'product' ],
            'post_status'    => 'publish',
            's'              => $query,
            'posts_per_page' => 3,
        ] );

        if ( ! $posts->have_posts() ) {
            return 'No specific information found.';
        }

        $context = [];
        foreach ( $posts->posts as $post ) {
            $context[] = $post->post_title . ': ' . Helper::truncate_words( Helper::strip_html( $post->post_content ), 100 );
        }

        return implode( "\n\n---\n\n", $context );
    }

    /**
     * Get knowledge base stats.
     *
     * @return array{chunks: int, posts: int, last_rebuilt: string}
     */
    public function get_stats(): array {
        global $wpdb;

        $site_id = get_current_blog_id();

        $chunks = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}aibawp_chatbot_knowledge WHERE site_id = %d",
                $site_id
            )
        );

        $posts = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT source_id) FROM {$wpdb->prefix}aibawp_chatbot_knowledge WHERE site_id = %d",
                $site_id
            )
        );

        return [
            'chunks'       => $chunks,
            'posts'        => $posts,
            'last_rebuilt' => get_option( "aibawp_kb_last_rebuilt_{$site_id}", 'Never' ),
        ];
    }
}
