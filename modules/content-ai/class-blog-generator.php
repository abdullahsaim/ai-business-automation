<?php
/**
 * Blog Generator – generates full blog posts via AI.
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

final class BlogGenerator {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Generate a full blog post.
     *
     * @param array{
     *   title?: string,
     *   keyword?: string,
     *   tone?: string,
     *   audience?: string,
     *   word_count?: int,
     *   context?: string,
     *   outline?: bool,
     *   post_id?: int
     * } $params
     *
     * @return array{title: string, content: string, excerpt: string, suggested_tags: string[], seo_keywords: string[]}
     */
    public function generate( array $params ): array {
        $title      = sanitize_text_field( $params['title']      ?? '' );
        $keyword    = sanitize_text_field( $params['keyword']    ?? '' );
        $tone       = sanitize_key(        $params['tone']       ?? 'professional' );
        $audience   = sanitize_text_field( $params['audience']   ?? 'general readers' );
        $word_count = absint(              $params['word_count'] ?? 800 );
        $context    = sanitize_textarea_field( $params['context'] ?? '' );

        if ( empty( $title ) && empty( $keyword ) ) {
            throw new \InvalidArgumentException( 'Either title or keyword is required.' );
        }

        if ( empty( $title ) ) {
            $title = $this->generate_title( $keyword, $tone );
        }

        // Step 1: Generate outline.
        $outline = $this->generate_outline( $title, $keyword, $word_count );

        // Step 2: Generate full post.
        $content = $this->plugin->ai()->generate( 'blog_post', [
            'title'      => $title,
            'keyword'    => $keyword,
            'tone'       => $tone,
            'audience'   => $audience,
            'word_count' => $word_count,
            'context'    => $context ?: $outline,
        ], [
            'max_tokens'  => min( 4096, $word_count * 2 ),
            'temperature' => 0.7,
        ] );

        // Step 3: Generate excerpt.
        $excerpt = $this->generate_excerpt( $content );

        // Step 4: Suggest tags and keywords.
        $metadata = $this->extract_metadata( $content, $keyword );

        return [
            'title'          => $title,
            'content'        => $content,
            'excerpt'        => $excerpt,
            'outline'        => $outline,
            'suggested_tags' => $metadata['tags'] ?? [],
            'seo_keywords'   => $metadata['keywords'] ?? [],
            'word_count'     => str_word_count( Helper::strip_html( $content ) ),
        ];
    }

    /**
     * Generate a blog title from a keyword.
     */
    public function generate_title( string $keyword, string $tone = 'professional' ): string {
        $result = $this->plugin->ai()->generate( 'blog_post', [
            'title'      => "Generate 5 compelling blog post titles for the keyword: {$keyword}",
            'keyword'    => $keyword,
            'tone'       => $tone,
            'audience'   => 'general',
            'word_count' => '50',
            'context'    => "Return only a JSON array of 5 title strings, nothing else.",
        ], [ 'max_tokens' => 200 ] );

        $titles = json_decode( $result, true );
        if ( is_array( $titles ) && ! empty( $titles ) ) {
            return sanitize_text_field( $titles[0] );
        }

        // Fallback: first line of response.
        return sanitize_text_field( explode( "\n", trim( $result ) )[0] ?? $keyword );
    }

    /**
     * Generate a structured outline.
     */
    private function generate_outline( string $title, string $keyword, int $word_count ): string {
        $sections = max( 3, (int) floor( $word_count / 200 ) );

        $prompt = "Create a blog post outline with {$sections} main sections.\n" .
                  "Title: {$title}\n" .
                  "Keyword: {$keyword}\n" .
                  "Return only the outline as a numbered list of section headings with 2-3 sub-points each.";

        return $this->plugin->ai()->generate( 'blog_post', [
            'title'      => $prompt,
            'keyword'    => $keyword,
            'tone'       => 'professional',
            'audience'   => 'general',
            'word_count' => 50,
            'context'    => '',
        ], [ 'max_tokens' => 400 ] );
    }

    /**
     * Generate a short excerpt.
     */
    private function generate_excerpt( string $content ): string {
        $text = Helper::strip_html( $content );
        $text = Helper::truncate_words( $text, 40 );

        $result = $this->plugin->ai()->chat( [
            [
                'role'    => 'user',
                'content' => "Write a compelling 2-sentence excerpt/summary for a blog post with this content: \n\n{$text}\n\nReturn only the excerpt, no quotes.",
            ],
        ], [ 'max_tokens' => 100 ] );

        return sanitize_textarea_field( trim( $result ) );
    }

    /**
     * Extract tags and keywords from generated content.
     *
     * @return array{tags: string[], keywords: string[]}
     */
    private function extract_metadata( string $content, string $primary_keyword ): array {
        $snippet = Helper::truncate_words( Helper::strip_html( $content ), 200 );

        $result = $this->plugin->ai()->chat( [
            [
                'role'    => 'user',
                'content' => "From this blog content, extract:\n1. 5-8 relevant WordPress tags\n2. 5 LSI/related keywords\n\nContent: {$snippet}\nPrimary keyword: {$primary_keyword}\n\nReturn JSON: {\"tags\": [], \"keywords\": []}",
            ],
        ], [ 'max_tokens' => 200 ] );

        $clean = preg_replace( '/```json|```/', '', $result );
        $data  = json_decode( trim( $clean ?? '' ), true );

        return is_array( $data ) ? $data : [ 'tags' => [], 'keywords' => [] ];
    }

    /**
     * Publish generated content as a WordPress post.
     *
     * @param array<string,mixed> $content_data
     */
    public function publish_as_post( array $content_data, string $status = 'draft' ): int|\WP_Error {
        $post_data = [
            'post_title'   => $content_data['title']   ?? '',
            'post_content' => $content_data['content'] ?? '',
            'post_excerpt' => $content_data['excerpt'] ?? '',
            'post_status'  => in_array( $status, [ 'draft', 'publish', 'pending' ], true ) ? $status : 'draft',
            'post_type'    => 'post',
            'post_author'  => get_current_user_id(),
            'tags_input'   => $content_data['suggested_tags'] ?? [],
        ];

        $post_id = wp_insert_post( $post_data, true );

        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        // Store SEO keywords as post meta.
        if ( ! empty( $content_data['seo_keywords'] ) ) {
            update_post_meta( $post_id, '_aibawp_seo_keywords', $content_data['seo_keywords'] );
        }
        update_post_meta( $post_id, '_aibawp_ai_generated', true );

        return $post_id;
    }
}
