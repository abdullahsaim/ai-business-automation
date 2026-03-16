<?php
/**
 * SEO Controller.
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

final class SeoController {

    private PluginCore     $plugin;
    private AuthMiddleware $auth;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
        $this->auth   = new AuthMiddleware();
    }

    public function register_routes( string $ns ): void {
        register_rest_route( $ns, '/seo/analyze', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'analyze' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'post_id' => [ 'type' => 'integer', 'required' => true ],
                'keyword' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
            ],
        ] );

        register_rest_route( $ns, '/seo/meta/generate', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'generate_meta' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'post_id' => [ 'type' => 'integer', 'required' => true ],
                'keyword' => [ 'type' => 'string' ],
            ],
        ] );

        register_rest_route( $ns, '/seo/keywords/suggest', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'suggest_keywords' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'topic'         => [ 'type' => 'string', 'required' => true ],
                'business_type' => [ 'type' => 'string' ],
                'location'      => [ 'type' => 'string' ],
            ],
        ] );

        register_rest_route( $ns, '/seo/schema/generate', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'generate_schema' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [ 'post_id' => [ 'type' => 'integer', 'required' => true ] ],
        ] );

        register_rest_route( $ns, '/seo/analysis/(?P<post_id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_analysis' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
        ] );

        register_rest_route( $ns, '/seo/overview', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_overview' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'limit'  => [ 'type' => 'integer', 'default' => 20 ],
                'offset' => [ 'type' => 'integer', 'default' => 0 ],
            ],
        ] );
    }

    public function analyze( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'seo' );
        if ( ! $module ) return Helper::rest_error( 'SEO module inactive.', 'inactive', 503 );

        if ( ! $this->plugin->license()->deduct_credits( 8, 'seo_analysis' ) ) {
            return Helper::rest_error( 'Insufficient credits.', 'credits_depleted', 402 );
        }

        try {
            $result = $module->analyze_post( (int) $r->get_param( 'post_id' ), (string) ( $r->get_param( 'keyword' ) ?? '' ) );
            return Helper::rest_success( $result );
        } catch ( \Throwable $e ) {
            return Helper::rest_error( $e->getMessage(), 'analysis_failed', 500 );
        }
    }

    public function generate_meta( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'seo' );
        if ( ! $module ) return Helper::rest_error( 'SEO module inactive.', 'inactive', 503 );
        if ( ! $this->plugin->license()->deduct_credits( 2, 'meta_generation' ) ) {
            return Helper::rest_error( 'Insufficient credits.', 'credits_depleted', 402 );
        }
        try {
            return Helper::rest_success( $module->generate_meta( (int) $r->get_param( 'post_id' ), (string) ( $r->get_param( 'keyword' ) ?? '' ) ) );
        } catch ( \Throwable $e ) {
            return Helper::rest_error( $e->getMessage(), 'meta_failed', 500 );
        }
    }

    public function suggest_keywords( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'seo' );
        if ( ! $module ) return Helper::rest_error( 'SEO module inactive.', 'inactive', 503 );
        if ( ! $this->plugin->license()->deduct_credits( 5, 'keyword_suggestions' ) ) {
            return Helper::rest_error( 'Insufficient credits.', 'credits_depleted', 402 );
        }
        try {
            $keywords = $module->get_keyword_suggestions( (string) $r->get_param( 'topic' ), [
                'business_type' => $r->get_param( 'business_type' ) ?? '',
                'location'      => $r->get_param( 'location' )      ?? '',
            ] );
            return Helper::rest_success( $keywords );
        } catch ( \Throwable $e ) {
            return Helper::rest_error( $e->getMessage(), 'keyword_failed', 500 );
        }
    }

    public function generate_schema( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'seo' );
        if ( ! $module ) return Helper::rest_error( 'SEO module inactive.', 'inactive', 503 );
        if ( ! $this->plugin->license()->deduct_credits( 3, 'schema_generation' ) ) {
            return Helper::rest_error( 'Insufficient credits.', 'credits_depleted', 402 );
        }
        try {
            return Helper::rest_success( $module->generate_schema( (int) $r->get_param( 'post_id' ) ) );
        } catch ( \Throwable $e ) {
            return Helper::rest_error( $e->getMessage(), 'schema_failed', 500 );
        }
    }

    public function get_analysis( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        global $wpdb;
        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}aibawp_seo_analysis WHERE post_id = %d ORDER BY analyzed_at DESC LIMIT 1",
                (int) $r->get_param( 'post_id' )
            ),
            ARRAY_A
        );
        if ( ! $row ) return Helper::rest_error( 'No analysis found.', 'not_found', 404 );
        $row['issues']      = json_decode( $row['issues_json']      ?? '[]', true ) ?: [];
        $row['suggestions'] = json_decode( $row['suggestions_json'] ?? '[]', true ) ?: [];
        return Helper::rest_success( $row );
    }

    public function get_overview( \WP_REST_Request $r ): \WP_REST_Response {
        $module = $this->plugin->module( 'seo' );
        $data   = $module ? $module->get_seo_overview( $r->get_param( 'limit' ), $r->get_param( 'offset' ) ) : [];
        return Helper::rest_success( $data );
    }
}


/**
 * Chatbot Controller.
 */
final class ChatbotController {

    private PluginCore     $plugin;
    private AuthMiddleware $auth;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
        $this->auth   = new AuthMiddleware();
    }

    public function register_routes( string $ns ): void {
        // Public: chatbot message (rate limited separately in chatbot module).
        register_rest_route( $ns, '/chatbot/message', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'handle_message' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'message'    => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_textarea_field' ],
                'session_id' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ],
                'history'    => [ 'type' => 'array' ],
            ],
        ] );

        register_rest_route( $ns, '/chatbot/train', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'train' ],
            'permission_callback' => [ $this->auth, 'require_admin' ],
        ] );

        register_rest_route( $ns, '/chatbot/knowledge/stats', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'knowledge_stats' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
        ] );

        register_rest_route( $ns, '/chatbot/conversations', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'list_conversations' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'status' => [ 'type' => 'string' ],
                'limit'  => [ 'type' => 'integer', 'default' => 20 ],
                'offset' => [ 'type' => 'integer', 'default' => 0 ],
            ],
        ] );

        register_rest_route( $ns, '/chatbot/conversations/(?P<id>[a-f0-9]+)', [
            [ 'methods' => 'GET',    'callback' => [ $this, 'get_conversation' ], 'permission_callback' => [ $this->auth, 'require_editor' ] ],
            [ 'methods' => 'DELETE', 'callback' => [ $this, 'delete_conversation' ], 'permission_callback' => [ $this->auth, 'require_editor' ] ],
        ] );

        register_rest_route( $ns, '/chatbot/lead/capture', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'capture_lead' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'email'      => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_email' ],
                'name'       => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
                'phone'      => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
                'session_id' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key' ],
            ],
        ] );

        register_rest_route( $ns, '/chatbot/leads', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'list_leads' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [
                'stage'  => [ 'type' => 'string' ],
                'limit'  => [ 'type' => 'integer', 'default' => 20 ],
                'offset' => [ 'type' => 'integer', 'default' => 0 ],
            ],
        ] );
    }

    public function handle_message( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'chatbot' );
        if ( ! $module ) return Helper::rest_error( 'Chatbot not active.', 'inactive', 503 );
        if ( ! $this->plugin->license()->deduct_credits( 4, 'chatbot_message' ) ) {
            return new \WP_REST_Response( [ 'response' => __( 'The chatbot is temporarily unavailable.', 'ai-business-automation' ), 'session_id' => $r->get_param( 'session_id' ) ], 200 );
        }
        try {
            $result = $module->process_message( [
                'message'    => $r->get_param( 'message' ),
                'session_id' => $r->get_param( 'session_id' ) ?? '',
                'history'    => $r->get_param( 'history' ) ?? [],
            ] );
            return Helper::rest_success( $result );
        } catch ( \Throwable $e ) {
            return new \WP_REST_Response( [ 'response' => __( 'Sorry, I encountered an error. Please try again.', 'ai-business-automation' ), 'session_id' => '' ], 200 );
        }
    }

    public function train( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'chatbot' );
        if ( ! $module ) return Helper::rest_error( 'Chatbot not active.', 'inactive', 503 );
        $job_id = $this->plugin->queue()->dispatch( 'aibawp_rebuild_embeddings', [ get_current_blog_id() ] );
        return Helper::rest_success( [ 'queued' => true, 'message' => __( 'Knowledge base rebuild queued.', 'ai-business-automation' ) ] );
    }

    public function knowledge_stats( \WP_REST_Request $r ): \WP_REST_Response {
        $module = $this->plugin->module( 'chatbot' );
        $stats  = $module ? $module->training_manager()->get_stats() : [];
        return Helper::rest_success( $stats );
    }

    public function list_conversations( \WP_REST_Request $r ): \WP_REST_Response {
        $module = $this->plugin->module( 'chatbot' );
        $items  = $module ? $module->conversation_manager()->list_conversations( $r->get_param( 'limit' ), $r->get_param( 'offset' ), (string) ( $r->get_param( 'status' ) ?? '' ) ) : [];
        return Helper::rest_success( $items );
    }

    public function get_conversation( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'chatbot' );
        if ( ! $module ) return Helper::rest_error( 'Chatbot not active.', 'inactive', 503 );
        $conv = $module->conversation_manager()->get_conversation( $r->get_param( 'id' ) );
        return $conv ? Helper::rest_success( $conv ) : Helper::rest_error( 'Not found.', 'not_found', 404 );
    }

    public function delete_conversation( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'chatbot' );
        if ( ! $module ) return Helper::rest_error( 'Chatbot not active.', 'inactive', 503 );
        $deleted = $module->conversation_manager()->delete_conversation( $r->get_param( 'id' ) );
        return $deleted ? Helper::rest_success( [ 'deleted' => true ] ) : Helper::rest_error( 'Not found.', 'not_found', 404 );
    }

    public function capture_lead( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'chatbot' );
        if ( ! $module ) return Helper::rest_error( 'Chatbot not active.', 'inactive', 503 );
        $result = $module->lead_capture()->capture( [
            'email'      => $r->get_param( 'email' ),
            'name'       => $r->get_param( 'name' ) ?? '',
            'phone'      => $r->get_param( 'phone' ) ?? '',
            'session_id' => $r->get_param( 'session_id' ),
        ] );
        if ( is_wp_error( $result ) ) return $result;
        return Helper::rest_success( [ 'lead_id' => $result ] );
    }

    public function list_leads( \WP_REST_Request $r ): \WP_REST_Response {
        $module = $this->plugin->module( 'chatbot' );
        $items  = $module ? $module->lead_capture()->get_leads( $r->get_param( 'limit' ), $r->get_param( 'offset' ), (string) ( $r->get_param( 'stage' ) ?? '' ) ) : [];
        return Helper::rest_success( $items );
    }
}


/**
 * Workflow Controller.
 */
final class WorkflowController {

    private PluginCore     $plugin;
    private AuthMiddleware $auth;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
        $this->auth   = new AuthMiddleware();
    }

    public function register_routes( string $ns ): void {
        register_rest_route( $ns, '/workflows', [
            [ 'methods' => 'GET',  'callback' => [ $this, 'list_workflows' ], 'permission_callback' => [ $this->auth, 'require_editor' ] ],
            [ 'methods' => 'POST', 'callback' => [ $this, 'create_workflow' ], 'permission_callback' => [ $this->auth, 'require_admin' ] ],
        ] );

        register_rest_route( $ns, '/workflows/(?P<id>\d+)', [
            [ 'methods' => 'GET',    'callback' => [ $this, 'get_workflow' ], 'permission_callback' => [ $this->auth, 'require_editor' ] ],
            [ 'methods' => 'PUT',    'callback' => [ $this, 'update_workflow' ], 'permission_callback' => [ $this->auth, 'require_admin' ] ],
            [ 'methods' => 'DELETE', 'callback' => [ $this, 'delete_workflow' ], 'permission_callback' => [ $this->auth, 'require_admin' ] ],
        ] );

        register_rest_route( $ns, '/workflows/(?P<id>\d+)/activate', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'activate_workflow' ],
            'permission_callback' => [ $this->auth, 'require_admin' ],
        ] );

        register_rest_route( $ns, '/workflows/(?P<id>\d+)/test', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'test_workflow' ],
            'permission_callback' => [ $this->auth, 'require_admin' ],
        ] );

        register_rest_route( $ns, '/workflows/(?P<id>\d+)/logs', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_logs' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [ 'limit' => [ 'type' => 'integer', 'default' => 20 ] ],
        ] );

        register_rest_route( $ns, '/workflows/triggers', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_triggers' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
        ] );

        register_rest_route( $ns, '/workflows/actions', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_actions' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
        ] );
    }

    private function engine(): ?\AIBAWP\Modules\Automation\WorkflowEngine {
        $module = $this->plugin->module( 'automation' );
        return $module ? $module->engine() : null;
    }

    public function list_workflows( \WP_REST_Request $r ): \WP_REST_Response {
        $engine = $this->engine();
        $data   = $engine ? $engine->list_workflows( $r->get_param( 'limit' ) ?? 50, $r->get_param( 'offset' ) ?? 0, (string) ( $r->get_param( 'status' ) ?? '' ) ) : [];
        return Helper::rest_success( $data );
    }

    public function create_workflow( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $engine = $this->engine();
        if ( ! $engine ) return Helper::rest_error( 'Automation module inactive.', 'inactive', 503 );
        $result = $engine->create_workflow( $r->get_json_params() ?: [] );
        if ( is_wp_error( $result ) ) return $result;
        return Helper::rest_success( [ 'id' => $result ], 201 );
    }

    public function get_workflow( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $engine   = $this->engine();
        $workflow = $engine ? $engine->get_workflow( (int) $r->get_param( 'id' ) ) : null;
        return $workflow ? Helper::rest_success( $workflow ) : Helper::rest_error( 'Not found.', 'not_found', 404 );
    }

    public function update_workflow( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $engine = $this->engine();
        if ( ! $engine ) return Helper::rest_error( 'Automation module inactive.', 'inactive', 503 );
        $result = $engine->update_workflow( (int) $r->get_param( 'id' ), $r->get_json_params() ?: [] );
        if ( is_wp_error( $result ) ) return $result;
        return Helper::rest_success( [ 'updated' => true ] );
    }

    public function delete_workflow( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $engine = $this->engine();
        if ( ! $engine ) return Helper::rest_error( 'Automation module inactive.', 'inactive', 503 );
        $deleted = $engine->delete_workflow( (int) $r->get_param( 'id' ) );
        return $deleted ? Helper::rest_success( [ 'deleted' => true ] ) : Helper::rest_error( 'Not found.', 'not_found', 404 );
    }

    public function activate_workflow( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $engine = $this->engine();
        if ( ! $engine ) return Helper::rest_error( 'Automation module inactive.', 'inactive', 503 );
        $result = $engine->update_workflow( (int) $r->get_param( 'id' ), [ 'status' => 'active' ] );
        if ( is_wp_error( $result ) ) return $result;
        return Helper::rest_success( [ 'activated' => true ] );
    }

    public function test_workflow( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'automation' );
        if ( ! $module ) return Helper::rest_error( 'Automation module inactive.', 'inactive', 503 );
        $sample_data = $r->get_json_params() ?: [];
        $this->plugin->queue()->dispatch_workflow( (int) $r->get_param( 'id' ), array_merge( $sample_data, [ '_test_run' => true ] ) );
        return Helper::rest_success( [ 'queued' => true ] );
    }

    public function get_logs( \WP_REST_Request $r ): \WP_REST_Response {
        $engine = $this->engine();
        $logs   = $engine ? $engine->get_logs( (int) $r->get_param( 'id' ), $r->get_param( 'limit' ) ?? 20 ) : [];
        return Helper::rest_success( $logs );
    }

    public function get_triggers( \WP_REST_Request $r ): \WP_REST_Response {
        $module = $this->plugin->module( 'automation' );
        $data   = $module ? $module->triggers()->all() : [];
        return Helper::rest_success( $data );
    }

    public function get_actions( \WP_REST_Request $r ): \WP_REST_Response {
        $module = $this->plugin->module( 'automation' );
        $data   = $module ? $module->actions()->all() : [];
        return Helper::rest_success( $data );
    }
}
