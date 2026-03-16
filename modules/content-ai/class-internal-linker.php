<?php
/**
 * Internal Linker – semantic internal link injection using embeddings.
 *
 * @package AIBAWP\Modules\ContentAi
 */

declare(strict_types=1);

namespace AIBAWP\Modules\ContentAi;

use AIBAWP\Includes\PluginCore;
use AIBAWP\Includes\Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class InternalLinker {

    private PluginCore $plugin;
    private const MAX_LINKS = 5;
    private const MIN_SCORE = 0.72;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Hook: inject internal links into post content on the_content filter.
     */
    public function inject_links( string $content ): string {
        if ( ! is_singular( 'post' ) || is_admin() ) {
            return $content;
        }

        global $post;
        if ( ! $post ) {
            return $content;
        }

        $suggestions = $this->get_suggestions( (int) $post->ID );
        if ( empty( $suggestions ) ) {
            return $content;
        }

        return $this->insert_links( $content, $suggestions );
    }

    /**
     * Get link suggestions for a post.
     *
     * @return array<array{post_id: int, title: string, url: string, anchor: string, score: float}>
     */
    public function get_suggestions( int $post_id, int $limit = self::MAX_LINKS ): array {
        $cache_key = "internal_links_{$post_id}";
        $cached    = $this->plugin->cache()->get( $cache_key );
        if ( null !== $cached ) {
            return $cached;
        }

        $post = get_post( $post_id );
        if ( ! $post ) {
            return [];
        }

        $content_text = Helper::strip_html( $post->post_content );
        if ( empty( trim( $content_text ) ) ) {
            return [];
        }

        // Get embedding for current post.
        $current_embedding = $this->plugin->ai()->embed(
            Helper::truncate_words( $content_text, 200 )
        );

        if ( empty( $current_embedding ) ) {
            // Fallback: keyword-based suggestions.
            return $this->keyword_based_suggestions( $post_id, $post->post_title, $limit );
        }

        // Get all published posts with stored embeddings.
        $candidates = $this->get_candidate_embeddings( $post_id );
        $scored     = [];

        foreach ( $candidates as $candidate ) {
            $embedding = json_decode( $candidate['embedding'], true );
            if ( ! is_array( $embedding ) || empty( $embedding ) ) {
                continue;
            }

            $score = Helper::cosine_similarity( $current_embedding, $embedding );

            if ( $score >= self::MIN_SCORE ) {
                $scored[] = [
                    'post_id' => (int) $candidate['post_id'],
                    'title'   => $candidate['title'],
                    'url'     => get_permalink( (int) $candidate['post_id'] ),
                    'anchor'  => $this->generate_anchor( $candidate['title'] ),
                    'score'   => round( $score, 4 ),
                ];
            }
        }

        usort( $scored, fn( $a, $b ) => $b['score'] <=> $a['score'] );
        $suggestions = array_slice( $scored, 0, $limit );

        $this->plugin->cache()->set( $cache_key, $suggestions, HOUR_IN_SECONDS * 6 );

        return $suggestions;
    }

    /**
     * Insert suggested links into content (one link per suggestion).
     *
     * @param array<array<string,mixed>> $suggestions
     */
    private function insert_links( string $content, array $suggestions ): string {
        foreach ( $suggestions as $suggestion ) {
            $anchor = esc_html( $suggestion['anchor'] );
            $url    = esc_url( $suggestion['url'] );
            $link   = "<a href=\"{$url}\" title=\"{$suggestion['title']}\">{$anchor}</a>";

            // Find anchor text in content and wrap it (case-insensitive, first occurrence only).
            $pattern     = '/(?<!\<a[^>]*>)(' . preg_quote( $anchor, '/' ) . ')(?![^<]*<\/a>)/i';
            $replacement = $link;
            $new_content = preg_replace( $pattern, $replacement, $content, 1 );

            if ( $new_content !== null && $new_content !== $content ) {
                $content = $new_content;
            }
        }

        return $content;
    }

    /**
     * Generate an anchor text from a post title (simplified to key phrase).
     */
    private function generate_anchor( string $title ): string {
        // Remove stop words and return 2-4 word phrase.
        $stop_words = [ 'a', 'an', 'the', 'in', 'on', 'at', 'to', 'for', 'of', 'and', 'or', 'is', 'are', 'was', 'how', 'what', 'why', 'when', 'where' ];
        $words      = array_filter(
            explode( ' ', strtolower( $title ) ),
            fn( $w ) => ! in_array( $w, $stop_words, true ) && strlen( $w ) > 2
        );

        return implode( ' ', array_slice( array_values( $words ), 0, 3 ) );
    }

    /**
     * Get candidate posts with stored embeddings from the knowledge table.
     *
     * @return array<array{post_id:int, title:string, embedding:string}>
     */
    private function get_candidate_embeddings( int $exclude_post_id ): array {
        global $wpdb;

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT k.source_id AS post_id, p.post_title AS title, k.embedding
                FROM {$wpdb->prefix}aibawp_chatbot_knowledge k
                JOIN {$wpdb->posts} p ON p.ID = k.source_id
                WHERE k.site_id = %d
                  AND k.source_type = 'post'
                  AND k.source_id != %d
                  AND k.chunk_index = 0
                  AND k.embedding IS NOT NULL
                  AND p.post_status = 'publish'
                ORDER BY k.updated_at DESC
                LIMIT 200",
                get_current_blog_id(),
                $exclude_post_id
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Keyword-based fallback when embeddings are unavailable.
     *
     * @return array<array<string,mixed>>
     */
    private function keyword_based_suggestions( int $post_id, string $title, int $limit ): array {
        $words = array_filter( explode( ' ', strtolower( $title ) ), fn( $w ) => strlen( $w ) > 4 );

        $query = new \WP_Query( [
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'post__not_in'   => [ $post_id ],
            's'              => implode( ' ', array_slice( array_values( $words ), 0, 3 ) ),
            'fields'         => 'ids',
        ] );

        $suggestions = [];
        foreach ( $query->posts as $id ) {
            $suggestions[] = [
                'post_id' => (int) $id,
                'title'   => get_the_title( (int) $id ),
                'url'     => get_permalink( (int) $id ),
                'anchor'  => $this->generate_anchor( get_the_title( (int) $id ) ),
                'score'   => 0.0,
            ];
        }

        return $suggestions;
    }
}
