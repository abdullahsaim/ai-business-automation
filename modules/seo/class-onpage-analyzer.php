<?php
/**
 * On-Page SEO Analyzer – scores a post across multiple SEO factors.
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

final class OnpageAnalyzer {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Run full SEO analysis on a post and persist results.
     *
     * @return array<string,mixed>
     */
    public function analyze( int $post_id, string $keyword = '' ): array {
        $post = get_post( $post_id );
        if ( ! $post || $post->post_status !== 'publish' ) {
            throw new \InvalidArgumentException( "Post {$post_id} not found or not published." );
        }

        $content   = Helper::strip_html( $post->post_content );
        $title     = $post->post_title;
        $url       = get_permalink( $post_id );
        $keyword   = $keyword ?: (string) ( get_post_meta( $post_id, '_aibawp_focus_keyword', true ) ?: '' );

        // ── Score each factor ──
        $keyword_score     = $this->score_keyword( $content, $title, $keyword );
        $readability_score = $this->score_readability( $content );
        $technical_score   = $this->score_technical( $post_id, $post );
        $link_score        = $this->score_links( $post_id, $post->post_content );

        $overall = (int) round(
            $keyword_score     * 0.35 +
            $readability_score * 0.25 +
            $technical_score   * 0.25 +
            $link_score        * 0.15
        );

        $issues      = $this->detect_issues( $content, $title, $keyword, $post_id, $post );
        $suggestions = $this->generate_suggestions( $content, $keyword, $overall );

        // Persist to DB.
        global $wpdb;

        $existing = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}aibawp_seo_analysis WHERE post_id = %d",
                $post_id
            )
        );

        $data = [
            'site_id'           => get_current_blog_id(),
            'post_id'           => $post_id,
            'focus_keyword'     => sanitize_text_field( $keyword ),
            'overall_score'     => $overall,
            'keyword_score'     => $keyword_score,
            'readability_score' => $readability_score,
            'technical_score'   => $technical_score,
            'link_score'        => $link_score,
            'issues_json'       => wp_json_encode( $issues ),
            'suggestions_json'  => wp_json_encode( $suggestions ),
            'analyzed_at'       => current_time( 'mysql' ),
        ];

        if ( $existing ) {
            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prefix . 'aibawp_seo_analysis',
                $data,
                [ 'post_id' => $post_id ],
                array_fill( 0, count( $data ), '%s' ),
                [ '%d' ]
            );
        } else {
            $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prefix . 'aibawp_seo_analysis',
                $data,
                array_fill( 0, count( $data ), '%s' )
            );
        }

        $result = array_merge( $data, [
            'issues'      => $issues,
            'suggestions' => $suggestions,
            'url'         => $url,
        ] );

        /**
         * Fires after SEO analysis completes.
         *
         * @param int   $post_id
         * @param array $result
         */
        do_action( 'aibawp_seo_analysis_complete', $post_id, $result );

        return $result;
    }

    // ── Scoring Methods ───────────────────────────────────────────────────────

    private function score_keyword( string $content, string $title, string $keyword ): int {
        if ( empty( $keyword ) ) {
            return 50; // Neutral score when no keyword set.
        }

        $score   = 0;
        $kw_lower = strtolower( $keyword );
        $content_lower = strtolower( $content );
        $title_lower   = strtolower( $title );

        // Keyword in title (25 pts).
        if ( str_contains( $title_lower, $kw_lower ) ) {
            $score += 25;
        }

        // Keyword density 0.5-2.5% (30 pts).
        $word_count = max( 1, str_word_count( $content ) );
        $kw_count   = substr_count( $content_lower, $kw_lower );
        $density    = ( $kw_count / $word_count ) * 100;

        if ( $density >= 0.5 && $density <= 2.5 ) {
            $score += 30;
        } elseif ( $density > 0 ) {
            $score += 15;
        }

        // Keyword in first 100 words (20 pts).
        $first_100 = implode( ' ', array_slice( explode( ' ', $content_lower ), 0, 100 ) );
        if ( str_contains( $first_100, $kw_lower ) ) {
            $score += 20;
        }

        // Keyword in headings (15 pts).
        preg_match_all( '/<h[2-4][^>]*>(.*?)<\/h[2-4]>/si', $content, $heading_matches );
        foreach ( $heading_matches[1] ?? [] as $heading ) {
            if ( str_contains( strtolower( $heading ), $kw_lower ) ) {
                $score += 15;
                break;
            }
        }

        // At least one image with keyword in alt (10 pts).
        preg_match_all( '/alt=["\']([^"\']*)["\']/', $content, $alt_matches );
        foreach ( $alt_matches[1] ?? [] as $alt ) {
            if ( str_contains( strtolower( $alt ), $kw_lower ) ) {
                $score += 10;
                break;
            }
        }

        return min( 100, $score );
    }

    private function score_readability( string $content ): int {
        if ( empty( trim( $content ) ) ) {
            return 0;
        }

        $score = 0;

        // Flesch-Kincaid score (40 pts).
        $fk = Helper::flesch_kincaid( $content );
        if ( $fk >= 60 ) {
            $score += 40;
        } elseif ( $fk >= 40 ) {
            $score += 25;
        } elseif ( $fk >= 20 ) {
            $score += 10;
        }

        // Paragraph count (20 pts) – ideally 5+.
        $paragraphs = substr_count( $content, "\n\n" ) + 1;
        if ( $paragraphs >= 5 ) {
            $score += 20;
        } elseif ( $paragraphs >= 3 ) {
            $score += 10;
        }

        // Average sentence length < 20 words (20 pts).
        $sentences   = max( 1, preg_match_all( '/[.!?]+/', $content, $m ) );
        $word_count  = max( 1, str_word_count( $content ) );
        $avg_sent_len = $word_count / $sentences;
        if ( $avg_sent_len <= 20 ) {
            $score += 20;
        } elseif ( $avg_sent_len <= 30 ) {
            $score += 10;
        }

        // Has subheadings (20 pts).
        if ( preg_match( '/<h[2-4]/i', $content ) ) {
            $score += 20;
        }

        return min( 100, $score );
    }

    private function score_technical( int $post_id, \WP_Post $post ): int {
        $score = 0;

        // Has featured image (25 pts).
        if ( has_post_thumbnail( $post_id ) ) {
            $score += 25;
        }

        // URL is short and clean (20 pts) – slug < 75 chars.
        $slug = $post->post_name;
        if ( strlen( $slug ) <= 75 && ! preg_match( '/[0-9]{4,}/', $slug ) ) {
            $score += 20;
        }

        // Post has categories (15 pts).
        $cats = wp_get_post_categories( $post_id );
        if ( ! empty( $cats ) ) {
            $score += 15;
        }

        // Post has tags (10 pts).
        $tags = wp_get_post_tags( $post_id );
        if ( ! empty( $tags ) ) {
            $score += 10;
        }

        // Content has external links (15 pts).
        if ( preg_match( '/href=["\']https?:\/\//i', $post->post_content ) ) {
            $score += 15;
        }

        // Content has images with alt text (15 pts).
        if ( preg_match( '/<img[^>]+alt=["\'][^"\']+["\']/', $post->post_content ) ) {
            $score += 15;
        }

        return min( 100, $score );
    }

    private function score_links( int $post_id, string $content ): int {
        $score = 0;

        // Internal links count (50 pts).
        $home    = home_url();
        $pattern = '/href=["\']' . preg_quote( $home, '/' ) . '/i';
        preg_match_all( $pattern, $content, $internal_matches );
        $internal_count = count( $internal_matches[0] );

        if ( $internal_count >= 3 ) {
            $score += 50;
        } elseif ( $internal_count >= 1 ) {
            $score += 25;
        }

        // External links count (30 pts).
        preg_match_all( '/href=["\']https?:\/\/(?!' . preg_quote( parse_url( $home, PHP_URL_HOST ) ?? '', '/' ) . ')/i', $content, $external_matches );
        if ( count( $external_matches[0] ) >= 1 ) {
            $score += 30;
        }

        // No broken links check (20 pts – we just give benefit of the doubt).
        $score += 20;

        return min( 100, $score );
    }

    // ── Issue Detection ───────────────────────────────────────────────────────

    /**
     * @return array<array{type: string, message: string, priority: int}>
     */
    private function detect_issues( string $content, string $title, string $keyword, int $post_id, \WP_Post $post ): array {
        $issues = [];

        if ( empty( trim( $content ) ) ) {
            $issues[] = [ 'type' => 'error', 'message' => 'Post has no content.', 'priority' => 5 ];
            return $issues;
        }

        $word_count = str_word_count( $content );

        if ( $word_count < 300 ) {
            $issues[] = [ 'type' => 'error', 'message' => "Content is too short ({$word_count} words). Aim for at least 600 words.", 'priority' => 4 ];
        } elseif ( $word_count < 600 ) {
            $issues[] = [ 'type' => 'warning', 'message' => "Content could be longer ({$word_count} words). Aim for 800+ words.", 'priority' => 3 ];
        }

        if ( ! has_post_thumbnail( $post_id ) ) {
            $issues[] = [ 'type' => 'warning', 'message' => 'No featured image set.', 'priority' => 3 ];
        }

        if ( strlen( $title ) > 60 ) {
            $issues[] = [ 'type' => 'warning', 'message' => 'Title is too long for SEO (' . strlen( $title ) . ' chars). Aim for under 60.', 'priority' => 3 ];
        }

        if ( ! preg_match( '/<h2/i', $post->post_content ) ) {
            $issues[] = [ 'type' => 'warning', 'message' => 'No H2 subheadings found. Add section headings to improve structure.', 'priority' => 3 ];
        }

        if ( ! preg_match( '/<img[^>]+alt=["\'][^"\']+["\']/i', $post->post_content ) ) {
            $issues[] = [ 'type' => 'warning', 'message' => 'Images are missing alt text.', 'priority' => 3 ];
        }

        if ( ! empty( $keyword ) && ! str_contains( strtolower( $title ), strtolower( $keyword ) ) ) {
            $issues[] = [ 'type' => 'warning', 'message' => "Focus keyword '{$keyword}' is not in the post title.", 'priority' => 4 ];
        }

        $meta_desc = get_post_meta( $post_id, '_yoast_wpseo_metadesc', true )
            ?: get_post_meta( $post_id, 'rank_math_description', true )
            ?: '';

        if ( empty( $meta_desc ) ) {
            $issues[] = [ 'type' => 'tip', 'message' => 'No meta description set. Use AI to generate one.', 'priority' => 2 ];
        } elseif ( strlen( $meta_desc ) > 160 ) {
            $issues[] = [ 'type' => 'warning', 'message' => 'Meta description is too long (' . strlen( $meta_desc ) . ' chars). Keep it under 160.', 'priority' => 2 ];
        }

        return $issues;
    }

    /**
     * Get AI-generated suggestions for improving SEO.
     *
     * @return array<array{type: string, message: string, priority: int}>
     */
    private function generate_suggestions( string $content, string $keyword, int $score ): array {
        if ( $score >= 85 ) {
            return [
                [ 'type' => 'tip', 'message' => 'Great SEO score! Consider adding more internal links to boost further.', 'priority' => 1 ],
            ];
        }

        $snippet = Helper::truncate_words( $content, 150 );

        try {
            $result = $this->plugin->ai()->generate( 'seo_suggestions', [
                'content' => $snippet,
                'keyword' => $keyword,
                'score'   => $score,
            ], [ 'max_tokens' => 400 ] );

            $clean       = preg_replace( '/```json|```/', '', $result );
            $suggestions = json_decode( trim( $clean ?? '' ), true );

            if ( is_array( $suggestions ) ) {
                return array_slice( $suggestions, 0, 5 );
            }
        } catch ( \Throwable $e ) {
            // Fall through to defaults.
        }

        return [
            [ 'type' => 'tip', 'message' => 'Add more keyword variations in your content.', 'priority' => 2 ],
            [ 'type' => 'tip', 'message' => 'Include a call-to-action in your conclusion.', 'priority' => 2 ],
        ];
    }
}
