<?php
/**
 * Content AI Module – blog generation, rewriting, internal linking.
 *
 * @package AIBAWP\Modules\ContentAi
 */

declare(strict_types=1);

namespace AIBAWP\Modules\ContentAi;

use AIBAWP\Includes\BaseModule;
use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class ContentAiModule extends BaseModule {

    public BlogGenerator    $blog_generator;
    public ContentRewriter  $rewriter;
    public InternalLinker   $linker;
    public ImageGenerator   $image_gen;

    public function __construct( PluginCore $plugin ) {
        parent::__construct( $plugin );
        $this->blog_generator = new BlogGenerator( $plugin );
        $this->rewriter       = new ContentRewriter( $plugin );
        $this->linker         = new InternalLinker( $plugin );
        $this->image_gen      = new ImageGenerator( $plugin );
    }

    public function get_slug(): string {
        return 'content_ai';
    }

    public function register(): void {
        // Gutenberg sidebar panel data.
        add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_assets' ] );

        // Auto-linking on save.
        add_filter( 'the_content',    [ $this->linker, 'inject_links' ], 20 );
        add_action( 'save_post',      [ $this, 'on_post_save' ], 10, 2 );

        // Background queue handlers.
        add_action( 'aibawp_generate_content',         [ $this, 'handle_queued_generation' ] );
        add_action( 'aibawp_bulk_generate_content',    [ $this, 'handle_bulk_generation' ] );

        // Shortcodes.
        add_shortcode( 'aibawp_ai_content', [ $this, 'render_ai_content_shortcode' ] );
    }

    // ── Hooks ─────────────────────────────────────────────────────────────────

    public function enqueue_editor_assets(): void {
        $screen = get_current_screen();
        if ( ! $screen || ! in_array( $screen->base, [ 'post', 'page' ], true ) ) {
            return;
        }

        wp_enqueue_script(
            'aibawp-editor-sidebar',
            AIBAWP_PLUGIN_URL . 'assets/js/editor-sidebar.js',
            [ 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch' ],
            AIBAWP_VERSION,
            true
        );

        wp_localize_script( 'aibawp-editor-sidebar', 'aibawpEditor', [
            'nonce'      => wp_create_nonce( 'wp_rest' ),
            'apiBase'    => rest_url( 'aibawp/v1/' ),
            'postId'     => get_the_ID(),
            'isPro'      => $this->plugin->license()->is_pro(),
            'tone'       => $this->plugin->get_settings( 'content_default_tone', 'professional' ),
            'language'   => $this->plugin->get_settings( 'content_default_language', 'en' ),
        ] );
    }

    public function on_post_save( int $post_id, \WP_Post $post ): void {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return;
        }
        if ( ! in_array( $post->post_status, [ 'publish', 'future' ], true ) ) {
            return;
        }

        // Queue SEO analysis on save.
        $this->queue()->dispatch_seo_analysis( $post_id );

        // Rebuild internal link index.
        $this->queue()->dispatch( 'aibawp_rebuild_link_index', [ $post_id ] );
    }

    public function handle_queued_generation( array $params ): void {
        try {
            $content_type = $params['type'] ?? 'blog';
            $result       = match ( $content_type ) {
                'blog'        => $this->blog_generator->generate( $params ),
                'product'     => ( new ProductDescription( $this->plugin ) )->generate( $params ),
                'rewrite'     => $this->rewriter->rewrite( $params ),
                default       => throw new \InvalidArgumentException( "Unknown content type: {$content_type}" ),
            };

            // Save to generated content archive.
            $this->save_generated_content( $result, $params );

            do_action( 'aibawp_content_generated', $result, $params );

        } catch ( \Throwable $e ) {
            $this->log( 'Content generation failed: ' . $e->getMessage(), 'error' );
        }
    }

    public function handle_bulk_generation( array $items ): void {
        foreach ( $items as $params ) {
            $this->handle_queued_generation( $params );
        }
    }

    public function render_ai_content_shortcode( array $atts ): string {
        $atts = shortcode_atts( [
            'id'   => 0,
            'type' => 'blog',
        ], $atts );

        if ( empty( $atts['id'] ) ) {
            return '';
        }

        global $wpdb;
        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT content_html FROM {$wpdb->prefix}aibawp_generated_content WHERE id = %d AND site_id = %d",
                (int) $atts['id'],
                get_current_blog_id()
            )
        );

        return $row ? wp_kses_post( $row->content_html ) : '';
    }

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Generate a blog post immediately (synchronous).
     *
     * @param array<string,mixed> $params
     */
    public function generate_blog_post( array $params ): array {
        return $this->blog_generator->generate( $params );
    }

    /**
     * Rewrite content immediately.
     */
    public function rewrite_content( array $params ): array {
        return $this->rewriter->rewrite( $params );
    }

    /**
     * Queue blog post generation (async).
     */
    public function queue_blog_post( array $params ): int|false {
        $params['type'] = 'blog';
        return $this->queue()->dispatch_content_generation( $params );
    }

    // ── Persistence ───────────────────────────────────────────────────────────

    private function save_generated_content( array $result, array $params ): int {
        global $wpdb;

        $content = $result['content'] ?? '';
        $text    = wp_strip_all_tags( $content );
        $words   = str_word_count( $text );

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_generated_content',
            [
                'site_id'      => get_current_blog_id(),
                'post_id'      => $params['post_id'] ?? null,
                'content_type' => $params['type']    ?? 'blog',
                'title'        => sanitize_text_field( $result['title'] ?? '' ),
                'prompt_used'  => sanitize_textarea_field( $params['prompt'] ?? '' ),
                'content_html' => wp_kses_post( $content ),
                'content_text' => sanitize_textarea_field( $text ),
                'word_count'   => $words,
                'status'       => 'draft',
                'created_by'   => get_current_user_id(),
            ],
            [ '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d' ]
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * Get generation history.
     *
     * @return array<array<string,mixed>>
     */
    public function get_history( int $limit = 20, int $offset = 0, string $type = '' ): array {
        global $wpdb;

        $where = $wpdb->prepare( 'WHERE site_id = %d', get_current_blog_id() );
        if ( $type ) {
            $where .= $wpdb->prepare( ' AND content_type = %s', $type );
        }

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id, content_type, title, word_count, status, created_at
                FROM {$wpdb->prefix}aibawp_generated_content
                {$where}
                ORDER BY created_at DESC
                LIMIT %d OFFSET %d",
                $limit,
                $offset
            ),
            ARRAY_A
        ) ?: [];
    }
}
