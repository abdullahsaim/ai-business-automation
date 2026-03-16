<?php
/**
 * Yoast SEO Integration – extends Yoast with AI-generated metadata.
 *
 * @package AIBAWP\Integrations
 */

declare(strict_types=1);

namespace AIBAWP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class YoastIntegration {

    public function register(): void {
        if ( ! defined( 'WPSEO_VERSION' ) ) {
            return;
        }

        // Append AIBAWP analysis results to Yoast score.
        add_filter( 'wpseo_analysis_additional_fields', [ $this, 'add_analysis_fields' ] );

        // Pre-fill Yoast meta from AIBAWP when empty.
        add_filter( 'wpseo_title',           [ $this, 'maybe_fill_title' ], 10, 2 );
        add_filter( 'wpseo_metadesc',        [ $this, 'maybe_fill_metadesc' ], 10, 2 );

        // Show AIBAWP score in Yoast sidebar.
        add_action( 'wpseo_sidebar_before_publish_button', [ $this, 'inject_score_widget' ] );

        // Sync focus keyword from Yoast to AIBAWP.
        add_action( 'save_post', [ $this, 'sync_focus_keyword' ], 20 );
    }

    public function add_analysis_fields( array $fields ): array {
        $fields[] = [
            'name'  => 'aibawp_seo_score',
            'label' => __( 'AIBAWP AI Score', 'ai-business-automation' ),
        ];
        return $fields;
    }

    public function maybe_fill_title( string $title, \WP_Post $post ): string {
        if ( ! empty( $title ) ) {
            return $title;
        }

        global $wpdb;
        $ai_title = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT meta_title FROM {$wpdb->prefix}aibawp_seo_analysis WHERE post_id = %d ORDER BY analyzed_at DESC LIMIT 1",
                $post->ID
            )
        );

        return $ai_title ?: $title;
    }

    public function maybe_fill_metadesc( string $metadesc, \WP_Post $post ): string {
        if ( ! empty( $metadesc ) ) {
            return $metadesc;
        }

        global $wpdb;
        $ai_desc = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT meta_description FROM {$wpdb->prefix}aibawp_seo_analysis WHERE post_id = %d ORDER BY analyzed_at DESC LIMIT 1",
                $post->ID
            )
        );

        return $ai_desc ?: $metadesc;
    }

    public function inject_score_widget(): void {
        $post_id = get_the_ID();
        if ( ! $post_id ) {
            return;
        }

        $module = aibawp()->module( 'seo' );
        if ( ! $module ) {
            return;
        }

        $score = $module->get_post_seo_score( $post_id );
        if ( null === $score ) {
            return;
        }

        $color = $score >= 80 ? '#059669' : ( $score >= 60 ? '#D97706' : '#DC2626' );
        printf(
            '<div style="margin:8px 0;padding:8px;background:#F8FAFC;border-radius:4px;border:1px solid #E2E8F0;">
                <span style="font-size:12px;font-weight:600;color:#334155">✨ AIBAWP Score: </span>
                <span style="font-weight:700;color:%s">%d/100</span>
                <a href="%s" style="font-size:11px;color:#1A56DB;margin-left:8px">Improve →</a>
            </div>',
            esc_attr( $color ),
            (int) $score,
            esc_url( admin_url( 'admin.php?page=aibawp-seo' ) )
        );
    }

    public function sync_focus_keyword( int $post_id ): void {
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }

        $yoast_keyword = get_post_meta( $post_id, '_yoast_wpseo_focuskw', true );
        if ( ! empty( $yoast_keyword ) ) {
            update_post_meta( $post_id, '_aibawp_focus_keyword', sanitize_text_field( $yoast_keyword ) );
        }
    }
}
