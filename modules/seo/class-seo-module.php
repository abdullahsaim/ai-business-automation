<?php
/**
 * SEO Module – on-page analyzer, meta generator, schema builder.
 *
 * @package AIBAWP\Modules\Seo
 */

declare(strict_types=1);

namespace AIBAWP\Modules\Seo;

use AIBAWP\Includes\BaseModule;
use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class SeoModule extends BaseModule {

    private OnpageAnalyzer $analyzer;
    private MetaGenerator  $meta_gen;
    private SchemaBuilder  $schema;
    private KeywordEngine  $keywords;

    public function __construct( PluginCore $plugin ) {
        parent::__construct( $plugin );
        $this->analyzer  = new OnpageAnalyzer( $plugin );
        $this->meta_gen  = new MetaGenerator( $plugin );
        $this->schema    = new SchemaBuilder( $plugin );
        $this->keywords  = new KeywordEngine( $plugin );
    }

    public function get_slug(): string {
        return 'seo';
    }

    public function register(): void {
        // Run analysis when post is saved.
        add_action( 'aibawp_analyze_seo', [ $this, 'handle_queued_analysis' ] );

        // Inject schema markup in head.
        add_action( 'wp_head', [ $this, 'inject_schema_markup' ], 5 );

        // Add SEO columns to post list table.
        add_filter( 'manage_post_posts_columns',       [ $this, 'add_seo_column' ] );
        add_action( 'manage_post_posts_custom_column', [ $this, 'render_seo_column' ], 10, 2 );

        // Meta tags (when Yoast/RankMath not active).
        if ( ! $this->is_seo_plugin_active() ) {
            add_action( 'wp_head', [ $this, 'inject_meta_tags' ], 2 );
        }
    }

    // ── Hooks ─────────────────────────────────────────────────────────────────

    public function handle_queued_analysis( int $post_id ): void {
        try {
            $this->analyzer->analyze( $post_id );
        } catch ( \Throwable $e ) {
            $this->log( "SEO analysis failed for post {$post_id}: " . $e->getMessage(), 'error' );
        }
    }

    public function inject_schema_markup(): void {
        if ( ! is_singular() ) {
            return;
        }

        $post_id = get_the_ID();
        if ( ! $post_id ) {
            return;
        }

        $schema = $this->schema->get_stored_schema( $post_id );
        if ( $schema ) {
            echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n"; // phpcs:ignore
        }
    }

    public function inject_meta_tags(): void {
        if ( ! is_singular() ) {
            return;
        }

        $post_id = get_the_ID();
        if ( ! $post_id ) {
            return;
        }

        global $wpdb;
        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT meta_title, meta_description FROM {$wpdb->prefix}aibawp_seo_analysis WHERE post_id = %d ORDER BY analyzed_at DESC LIMIT 1",
                $post_id
            )
        );

        if ( $row && $row->meta_title ) {
            echo '<meta name="title" content="' . esc_attr( $row->meta_title ) . '">' . "\n"; // phpcs:ignore
        }
        if ( $row && $row->meta_description ) {
            echo '<meta name="description" content="' . esc_attr( $row->meta_description ) . '">' . "\n"; // phpcs:ignore
        }
    }

    public function add_seo_column( array $columns ): array {
        $columns['aibawp_seo_score'] = __( 'SEO Score', 'ai-business-automation' );
        return $columns;
    }

    public function render_seo_column( string $column, int $post_id ): void {
        if ( 'aibawp_seo_score' !== $column ) {
            return;
        }

        $score = $this->get_post_seo_score( $post_id );

        if ( null === $score ) {
            echo '<span style="color:#999">—</span>';
            return;
        }

        $color = match ( true ) {
            $score >= 80 => '#059669',
            $score >= 60 => '#D97706',
            default      => '#DC2626',
        };

        printf(
            '<span style="color:%s;font-weight:600">%d</span>',
            esc_attr( $color ),
            $score
        );
    }

    // ── Public API ────────────────────────────────────────────────────────────

    public function analyze_post( int $post_id ): array {
        return $this->analyzer->analyze( $post_id );
    }

    public function generate_meta( int $post_id, string $keyword = '' ): array {
        return $this->meta_gen->generate( $post_id, $keyword );
    }

    public function get_keyword_suggestions( string $topic, array $context = [] ): array {
        return $this->keywords->suggest( $topic, $context );
    }

    public function generate_schema( int $post_id ): array {
        return $this->schema->generate( $post_id );
    }

    public function get_post_seo_score( int $post_id ): ?int {
        global $wpdb;

        $score = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT overall_score FROM {$wpdb->prefix}aibawp_seo_analysis WHERE post_id = %d ORDER BY analyzed_at DESC LIMIT 1",
                $post_id
            )
        );

        return null !== $score ? (int) $score : null;
    }

    /**
     * Get SEO overview for all posts.
     *
     * @return array<array<string,mixed>>
     */
    public function get_seo_overview( int $limit = 20, int $offset = 0 ): array {
        global $wpdb;

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT s.post_id, p.post_title, s.overall_score, s.keyword_score,
                        s.readability_score, s.technical_score, s.focus_keyword, s.analyzed_at
                FROM {$wpdb->prefix}aibawp_seo_analysis s
                JOIN {$wpdb->posts} p ON p.ID = s.post_id
                WHERE s.site_id = %d AND p.post_status = 'publish'
                ORDER BY s.overall_score ASC
                LIMIT %d OFFSET %d",
                get_current_blog_id(),
                $limit,
                $offset
            ),
            ARRAY_A
        ) ?: [];
    }

    private function is_seo_plugin_active(): bool {
        return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' );
    }
}
