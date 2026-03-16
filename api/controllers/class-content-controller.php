<?php
/**
 * Content Controller – REST endpoints for AI content generation.
 *
 * @package AIBAWP\Api\Controllers
 */

declare(strict_types=1);

namespace AIBAWP\Api\Controllers;

use AIBAWP\Includes\PluginCore;
use AIBAWP\Includes\Helper;
use AIBAWP\Api\Middleware\AuthMiddleware;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class ContentController {

    private PluginCore    $plugin;
    private AuthMiddleware $auth;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
        $this->auth   = new AuthMiddleware();
    }

    public function register_routes( string $ns ): void {
        // Generate content.
        register_rest_route( $ns, '/content/generate', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'generate' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'type'       => [ 'type' => 'string', 'enum' => [ 'blog', 'product', 'landing', 'email' ], 'default' => 'blog' ],
                'title'      => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
                'keyword'    => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
                'tone'       => [ 'type' => 'string', 'default' => 'professional' ],
                'audience'   => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
                'word_count' => [ 'type' => 'integer', 'default' => 800, 'minimum' => 100, 'maximum' => 3000 ],
                'async'      => [ 'type' => 'boolean', 'default' => false ],
            ],
        ] );

        // Rewrite content.
        register_rest_route( $ns, '/content/rewrite', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'rewrite' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'content' => [ 'type' => 'string', 'required' => true ],
                'post_id' => [ 'type' => 'integer' ],
                'goals'   => [ 'type' => 'string', 'default' => 'improve clarity and engagement' ],
                'tone'    => [ 'type' => 'string', 'default' => 'professional' ],
            ],
        ] );

        // Improve a paragraph.
        register_rest_route( $ns, '/content/improve', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'improve' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'text'        => [ 'type' => 'string', 'required' => true ],
                'instruction' => [ 'type' => 'string' ],
            ],
        ] );

        // Generate image.
        register_rest_route( $ns, '/content/image/generate', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'generate_image' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'prompt'         => [ 'type' => 'string' ],
                'post_id'        => [ 'type' => 'integer' ],
                'size'           => [ 'type' => 'string', 'default' => '1024x1024' ],
                'save_to_media'  => [ 'type' => 'boolean', 'default' => true ],
            ],
        ] );

        // Content history.
        register_rest_route( $ns, '/content/history', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_history' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'type'   => [ 'type' => 'string' ],
                'limit'  => [ 'type' => 'integer', 'default' => 20, 'maximum' => 100 ],
                'offset' => [ 'type' => 'integer', 'default' => 0 ],
            ],
        ] );

        // Single generated content item.
        register_rest_route( $ns, '/content/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_item' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
        ] );

        // Publish generated content.
        register_rest_route( $ns, '/content/(?P<id>\d+)/publish', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'publish_item' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'status' => [ 'type' => 'string', 'enum' => [ 'draft', 'publish', 'pending' ], 'default' => 'draft' ],
            ],
        ] );

        // Internal link suggestions.
        register_rest_route( $ns, '/content/links/(?P<post_id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_link_suggestions' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
        ] );
    }

    // ── Handlers ──────────────────────────────────────────────────────────────

    public function generate( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'content_ai' );
        if ( ! $module ) {
            return Helper::rest_error( 'Content AI module not active.', 'module_inactive', 503 );
        }

        $params = [
            'type'       => $request->get_param( 'type' ),
            'title'      => $request->get_param( 'title' ),
            'keyword'    => $request->get_param( 'keyword' ),
            'tone'       => $request->get_param( 'tone' ),
            'audience'   => $request->get_param( 'audience' ),
            'word_count' => $request->get_param( 'word_count' ),
        ];

        // Check credits.
        if ( ! $this->plugin->license()->deduct_credits( 12, 'content_generation' ) ) {
            return Helper::rest_error( 'Insufficient AI credits.', 'credits_depleted', 402 );
        }

        if ( $request->get_param( 'async' ) ) {
            $job_id = $module->queue_blog_post( $params );
            return Helper::rest_success( [ 'queued' => true, 'job_id' => $job_id ] );
        }

        try {
            $result = $module->generate_blog_post( $params );
            return Helper::rest_success( $result );
        } catch ( \Throwable $e ) {
            return Helper::rest_error( $e->getMessage(), 'generation_failed', 500 );
        }
    }

    public function rewrite( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'content_ai' );
        if ( ! $module ) {
            return Helper::rest_error( 'Content AI module not active.', 'module_inactive', 503 );
        }

        if ( ! $this->plugin->license()->deduct_credits( 8, 'content_rewrite' ) ) {
            return Helper::rest_error( 'Insufficient AI credits.', 'credits_depleted', 402 );
        }

        try {
            $result = $module->rewrite_content( [
                'original' => $request->get_param( 'content' ),
                'post_id'  => $request->get_param( 'post_id' ),
                'goals'    => $request->get_param( 'goals' ),
                'tone'     => $request->get_param( 'tone' ),
            ] );
            return Helper::rest_success( $result );
        } catch ( \Throwable $e ) {
            return Helper::rest_error( $e->getMessage(), 'rewrite_failed', 500 );
        }
    }

    public function improve( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        if ( ! $this->plugin->license()->deduct_credits( 3, 'content_improve' ) ) {
            return Helper::rest_error( 'Insufficient AI credits.', 'credits_depleted', 402 );
        }

        try {
            $text        = sanitize_textarea_field( $request->get_param( 'text' ) );
            $instruction = sanitize_text_field( $request->get_param( 'instruction' ) ?? '' );

            $improved = $this->plugin->ai()->chat( [
                [ 'role' => 'user', 'content' => ( $instruction ?: 'Improve this text for clarity and engagement:' ) . "\n\n{$text}\n\nReturn only the improved text." ],
            ], [ 'max_tokens' => 500, 'temperature' => 0.5 ] );

            return Helper::rest_success( [ 'improved' => $improved ] );
        } catch ( \Throwable $e ) {
            return Helper::rest_error( $e->getMessage(), 'improve_failed', 500 );
        }
    }

    public function generate_image( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        if ( ! $this->plugin->license()->is_pro() ) {
            return Helper::rest_error( 'Image generation requires a Pro plan.', 'upgrade_required', 402 );
        }

        if ( ! $this->plugin->license()->deduct_credits( 20, 'image_generation' ) ) {
            return Helper::rest_error( 'Insufficient AI credits.', 'credits_depleted', 402 );
        }

        $module = $this->plugin->module( 'content_ai' );

        try {
            $result = $module->image_gen->generate( [
                'prompt'        => $request->get_param( 'prompt' ),
                'post_id'       => $request->get_param( 'post_id' ),
                'size'          => $request->get_param( 'size' ),
                'save_to_media' => $request->get_param( 'save_to_media' ),
            ] );
            return Helper::rest_success( $result );
        } catch ( \Throwable $e ) {
            return Helper::rest_error( $e->getMessage(), 'image_failed', 500 );
        }
    }

    public function get_history( \WP_REST_Request $request ): \WP_REST_Response {
        $module = $this->plugin->module( 'content_ai' );
        $items  = $module ? $module->get_history(
            $request->get_param( 'limit' ),
            $request->get_param( 'offset' ),
            $request->get_param( 'type' ) ?? ''
        ) : [];

        return Helper::rest_success( $items );
    }

    public function get_item( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        global $wpdb;

        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}aibawp_generated_content WHERE id = %d AND site_id = %d",
                (int) $request->get_param( 'id' ),
                get_current_blog_id()
            ),
            ARRAY_A
        );

        if ( ! $row ) {
            return Helper::rest_error( 'Item not found.', 'not_found', 404 );
        }

        return Helper::rest_success( $row );
    }

    public function publish_item( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        global $wpdb;

        $id  = (int) $request->get_param( 'id' );
        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}aibawp_generated_content WHERE id = %d AND site_id = %d",
                $id,
                get_current_blog_id()
            ),
            ARRAY_A
        );

        if ( ! $row ) {
            return Helper::rest_error( 'Item not found.', 'not_found', 404 );
        }

        $status  = $request->get_param( 'status' );
        $post_id = wp_insert_post( [
            'post_title'   => sanitize_text_field( $row['title'] ?? '' ),
            'post_content' => wp_kses_post( $row['content_html'] ),
            'post_status'  => $status,
            'post_type'    => 'post',
            'post_author'  => get_current_user_id(),
        ] );

        if ( is_wp_error( $post_id ) ) {
            return Helper::rest_error( $post_id->get_error_message(), 'publish_failed', 500 );
        }

        $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_generated_content',
            [ 'status' => 'published', 'post_id' => $post_id ],
            [ 'id' => $id ],
            [ '%s', '%d' ],
            [ '%d' ]
        );

        return Helper::rest_success( [ 'post_id' => $post_id, 'edit_url' => get_edit_post_link( $post_id, 'raw' ) ] );
    }

    public function get_link_suggestions( \WP_REST_Request $request ): \WP_REST_Response {
        $post_id = (int) $request->get_param( 'post_id' );
        $module  = $this->plugin->module( 'content_ai' );

        if ( ! $module ) {
            return Helper::rest_success( [] );
        }

        $suggestions = $module->linker->get_suggestions( $post_id );
        return Helper::rest_success( $suggestions );
    }
}
