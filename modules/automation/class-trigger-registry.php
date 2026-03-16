<?php
/**
 * Trigger Registry – registers all available workflow triggers.
 *
 * @package AIBAWP\Modules\Automation
 */

declare(strict_types=1);

namespace AIBAWP\Modules\Automation;

use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class TriggerRegistry {

    private PluginCore $plugin;

    /** @var array<string, array{label: string, description: string, fields: array<string,string>}> */
    private array $triggers = [];

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Register all built-in triggers.
     */
    public function register_defaults(): void {
        $this->register( 'post_published', [
            'label'       => __( 'Post Published', 'ai-business-automation' ),
            'description' => __( 'Fires when a post is published.', 'ai-business-automation' ),
            'fields'      => [ 'post_id' => 'int', 'post_type' => 'string', 'post_title' => 'string', 'post_url' => 'string' ],
            'icon'        => 'edit',
        ] );

        $this->register( 'post_updated', [
            'label'       => __( 'Post Updated', 'ai-business-automation' ),
            'description' => __( 'Fires when a published post is updated.', 'ai-business-automation' ),
            'fields'      => [ 'post_id' => 'int', 'post_type' => 'string' ],
            'icon'        => 'update',
        ] );

        $this->register( 'post_status_changed', [
            'label'       => __( 'Post Status Changed', 'ai-business-automation' ),
            'description' => __( 'Fires when a post status transitions.', 'ai-business-automation' ),
            'fields'      => [ 'post_id' => 'int', 'old_status' => 'string', 'new_status' => 'string' ],
            'icon'        => 'update',
        ] );

        $this->register( 'user_registered', [
            'label'       => __( 'New User Registered', 'ai-business-automation' ),
            'description' => __( 'Fires when a new user registers.', 'ai-business-automation' ),
            'fields'      => [ 'user_id' => 'int', 'user_email' => 'string', 'user_login' => 'string' ],
            'icon'        => 'admin-users',
        ] );

        $this->register( 'form_submitted', [
            'label'       => __( 'Form Submitted', 'ai-business-automation' ),
            'description' => __( 'Fires when a CF7 or WPForms form is submitted.', 'ai-business-automation' ),
            'fields'      => [ 'form_id' => 'int', 'form_name' => 'string', 'source' => 'string' ],
            'icon'        => 'feedback',
        ] );

        $this->register( 'webhook_received', [
            'label'       => __( 'Webhook Received', 'ai-business-automation' ),
            'description' => __( 'Fires when a webhook payload is received.', 'ai-business-automation' ),
            'fields'      => [ 'token' => 'string', 'payload' => 'array' ],
            'icon'        => 'rest-api',
        ] );

        $this->register( 'schedule', [
            'label'       => __( 'Schedule (Cron)', 'ai-business-automation' ),
            'description' => __( 'Fires on a defined schedule.', 'ai-business-automation' ),
            'fields'      => [ 'schedule' => 'string' ],
            'icon'        => 'clock',
        ] );

        if ( $this->plugin->is_woocommerce_active() ) {
            $this->register( 'woo_order_created', [
                'label'       => __( 'Order Created', 'ai-business-automation' ),
                'description' => __( 'Fires when a new WooCommerce order is placed.', 'ai-business-automation' ),
                'fields'      => [ 'order_id' => 'int', 'email' => 'string', 'total' => 'float', 'currency' => 'string' ],
                'icon'        => 'cart',
            ] );

            $this->register( 'woo_order_status_changed', [
                'label'       => __( 'Order Status Changed', 'ai-business-automation' ),
                'description' => __( 'Fires when a WooCommerce order status changes.', 'ai-business-automation' ),
                'fields'      => [ 'order_id' => 'int', 'old_status' => 'string', 'new_status' => 'string', 'email' => 'string' ],
                'icon'        => 'tag',
            ] );

            $this->register( 'woo_low_stock', [
                'label'       => __( 'Low Stock Alert', 'ai-business-automation' ),
                'description' => __( 'Fires when a product goes low in stock.', 'ai-business-automation' ),
                'fields'      => [ 'product_id' => 'int', 'product_name' => 'string', 'stock_qty' => 'int' ],
                'icon'        => 'warning',
            ] );

            $this->register( 'woo_abandoned_cart', [
                'label'       => __( 'Abandoned Cart', 'ai-business-automation' ),
                'description' => __( 'Fires when a cart is abandoned.', 'ai-business-automation' ),
                'fields'      => [ 'session_id' => 'string', 'email' => 'string', 'cart_total' => 'float' ],
                'icon'        => 'cart',
            ] );
        }

        /**
         * Allow plugins to register additional triggers.
         *
         * @param TriggerRegistry $registry
         */
        do_action( 'aibawp_register_triggers', $this );
    }

    /**
     * Register a trigger.
     *
     * @param array<string,mixed> $config
     */
    public function register( string $slug, array $config ): void {
        $this->triggers[ $slug ] = $config;
    }

    public function exists( string $slug ): bool {
        return isset( $this->triggers[ $slug ] );
    }

    /**
     * Get all registered triggers.
     *
     * @return array<string, array<string,mixed>>
     */
    public function all(): array {
        return $this->triggers;
    }
}


/**
 * Action Registry – registers all available workflow actions.
 */
final class ActionRegistry {

    private PluginCore $plugin;

    /** @var array<string, array<string,mixed>> */
    private array $actions = [];

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    public function register_defaults(): void {
        $this->register( 'generate_ai_content', [
            'label'       => __( 'Generate AI Content', 'ai-business-automation' ),
            'description' => __( 'Generate a blog post, email, or social copy.', 'ai-business-automation' ),
            'fields'      => [ 'content_type' => 'string', 'save_as_draft' => 'bool', 'prompt_context' => 'string' ],
            'icon'        => 'admin-post',
        ] );

        $this->register( 'send_email', [
            'label'       => __( 'Send Email', 'ai-business-automation' ),
            'description' => __( 'Send an email to a specified address.', 'ai-business-automation' ),
            'fields'      => [ 'to' => 'string', 'subject' => 'string', 'body' => 'string', 'ai_generate' => 'bool' ],
            'icon'        => 'email',
        ] );

        $this->register( 'post_social', [
            'label'       => __( 'Post to Social Media', 'ai-business-automation' ),
            'description' => __( 'Schedule a social media post.', 'ai-business-automation' ),
            'fields'      => [ 'platforms' => 'array', 'message' => 'string', 'ai_generate' => 'bool' ],
            'icon'        => 'share',
        ] );

        $this->register( 'create_draft_post', [
            'label'       => __( 'Create Draft Post', 'ai-business-automation' ),
            'description' => __( 'Create a WordPress post draft with AI content.', 'ai-business-automation' ),
            'fields'      => [ 'title' => 'string', 'keyword' => 'string', 'post_type' => 'string' ],
            'icon'        => 'edit',
        ] );

        $this->register( 'add_delay', [
            'label'       => __( 'Wait / Delay', 'ai-business-automation' ),
            'description' => __( 'Wait before executing the next action.', 'ai-business-automation' ),
            'fields'      => [ 'delay_value' => 'int', 'delay_unit' => 'string' ],
            'icon'        => 'clock',
        ] );

        $this->register( 'send_webhook', [
            'label'       => __( 'Send Webhook', 'ai-business-automation' ),
            'description' => __( 'POST data to an external URL.', 'ai-business-automation' ),
            'fields'      => [ 'url' => 'string', 'method' => 'string', 'headers' => 'array', 'body' => 'string' ],
            'icon'        => 'rest-api',
        ] );

        $this->register( 'add_user_role', [
            'label'       => __( 'Add User Role', 'ai-business-automation' ),
            'description' => __( 'Assign a WordPress role to a user.', 'ai-business-automation' ),
            'fields'      => [ 'user_id_field' => 'string', 'role' => 'string' ],
            'icon'        => 'admin-users',
        ] );

        $this->register( 'run_seo_analysis', [
            'label'       => __( 'Run SEO Analysis', 'ai-business-automation' ),
            'description' => __( 'Trigger SEO analysis on a post.', 'ai-business-automation' ),
            'fields'      => [ 'post_id_field' => 'string' ],
            'icon'        => 'search',
        ] );

        if ( $this->plugin->is_woocommerce_active() ) {
            $this->register( 'send_whatsapp', [
                'label'       => __( 'Send WhatsApp Message', 'ai-business-automation' ),
                'description' => __( 'Send a WhatsApp message via configured API.', 'ai-business-automation' ),
                'fields'      => [ 'to' => 'string', 'message' => 'string', 'ai_generate' => 'bool' ],
                'icon'        => 'smartphone',
            ] );

            $this->register( 'update_product', [
                'label'       => __( 'Update WooCommerce Product', 'ai-business-automation' ),
                'description' => __( 'Update product fields.', 'ai-business-automation' ),
                'fields'      => [ 'product_id_field' => 'string', 'field' => 'string', 'value' => 'string' ],
                'icon'        => 'products',
            ] );
        }

        do_action( 'aibawp_register_actions', $this );
    }

    public function register( string $slug, array $config ): void {
        $this->actions[ $slug ] = $config;
    }

    public function exists( string $slug ): bool {
        return isset( $this->actions[ $slug ] );
    }

    public function all(): array {
        return $this->actions;
    }
}


/**
 * Workflow Runner – executes a workflow node graph.
 */
final class WorkflowRunner {

    private PluginCore     $plugin;
    private ActionRegistry $actions;

    public function __construct( PluginCore $plugin, ActionRegistry $actions ) {
        $this->plugin  = $plugin;
        $this->actions = $actions;
    }

    /**
     * Execute a workflow with trigger data.
     *
     * @param array<string,mixed> $trigger_data
     */
    public function run( int $workflow_id, array $trigger_data = [] ): void {
        global $wpdb;

        $workflow = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}aibawp_automation_workflows WHERE id = %d AND status = 'active'",
                $workflow_id
            ),
            ARRAY_A
        );

        if ( ! $workflow ) {
            return;
        }

        // Create execution log.
        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_workflow_logs',
            [
                'workflow_id'  => $workflow_id,
                'site_id'      => get_current_blog_id(),
                'trigger_data' => wp_json_encode( $trigger_data ),
                'status'       => 'running',
                'started_at'   => current_time( 'mysql' ),
            ],
            [ '%d', '%d', '%s', '%s', '%s' ]
        );
        $log_id = (int) $wpdb->insert_id;

        $nodes     = json_decode( $workflow['workflow_json'], true ) ?: [];
        $steps_log = [];
        $status    = 'completed';

        try {
            $context = $trigger_data;
            $nodes   = $this->sort_nodes( $nodes );

            foreach ( $nodes as $node ) {
                $node_type = $node['type'] ?? '';

                // Skip trigger nodes – they're already fired.
                if ( str_starts_with( $node_type, 'trigger_' ) || $node_type === 'trigger' ) {
                    continue;
                }

                $step_result = $this->execute_node( $node, $context );
                $steps_log[] = [
                    'node_id' => $node['id'] ?? '',
                    'type'    => $node_type,
                    'status'  => $step_result['status'],
                    'output'  => $step_result['output'] ?? null,
                ];

                if ( $step_result['status'] === 'failed' ) {
                    $status = 'partial';
                }

                // Merge node output into context for downstream nodes.
                if ( ! empty( $step_result['context'] ) ) {
                    $context = array_merge( $context, $step_result['context'] );
                }
            }

        } catch ( \Throwable $e ) {
            $status    = 'failed';
            $error_msg = $e->getMessage();

            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prefix . 'aibawp_workflow_logs',
                [
                    'status'        => $status,
                    'steps_log'     => wp_json_encode( $steps_log ),
                    'completed_at'  => current_time( 'mysql' ),
                    'error_message' => $error_msg,
                ],
                [ 'id' => $log_id ],
                [ '%s', '%s', '%s', '%s' ],
                [ '%d' ]
            );

            // Increment fail counter.
            $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prepare(
                    "UPDATE {$wpdb->prefix}aibawp_automation_workflows SET fail_count = fail_count + 1 WHERE id = %d",
                    $workflow_id
                )
            );

            return;
        }

        // Update log.
        $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_workflow_logs',
            [
                'status'       => $status,
                'steps_log'    => wp_json_encode( $steps_log ),
                'completed_at' => current_time( 'mysql' ),
            ],
            [ 'id' => $log_id ],
            [ '%s', '%s', '%s' ],
            [ '%d' ]
        );

        // Update workflow counters.
        $success_col = $status === 'completed' ? 'success_count = success_count + 1,' : '';
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "UPDATE {$wpdb->prefix}aibawp_automation_workflows
                SET execution_count = execution_count + 1, {$success_col} last_run_at = %s
                WHERE id = %d",
                current_time( 'mysql' ),
                $workflow_id
            )
        );

        do_action( 'aibawp_workflow_completed', $workflow_id, $status, $steps_log );
    }

    /**
     * Execute a single workflow node.
     *
     * @param array<string,mixed> $node
     * @param array<string,mixed> $context
     * @return array{status: string, output: mixed, context: array<string,mixed>}
     */
    private function execute_node( array $node, array $context ): array {
        $type   = sanitize_key( $node['type']   ?? '' );
        $config = (array) ( $node['config'] ?? [] );

        // Interpolate context variables in config values: {{post_title}} → actual value.
        $config = $this->interpolate( $config, $context );

        try {
            $output = match ( $type ) {
                'send_email'         => $this->action_send_email( $config ),
                'generate_ai_content' => $this->action_generate_content( $config ),
                'post_social'        => $this->action_post_social( $config ),
                'create_draft_post'  => $this->action_create_draft( $config ),
                'add_delay'          => $this->action_delay( $config ),
                'send_webhook'       => $this->action_send_webhook( $config ),
                'run_seo_analysis'   => $this->action_seo_analysis( $config, $context ),
                'send_whatsapp'      => $this->action_send_whatsapp( $config ),
                default              => $this->handle_custom_action( $type, $config, $context ),
            };

            return [ 'status' => 'success', 'output' => $output, 'context' => [] ];

        } catch ( \Throwable $e ) {
            return [ 'status' => 'failed', 'output' => $e->getMessage(), 'context' => [] ];
        }
    }

    // ── Action Handlers ───────────────────────────────────────────────────────

    private function action_send_email( array $config ): bool {
        $to      = sanitize_email( $config['to'] ?? get_option( 'admin_email' ) );
        $subject = sanitize_text_field( $config['subject'] ?? 'Notification from ' . get_bloginfo( 'name' ) );
        $body    = wp_kses_post( $config['body'] ?? '' );

        if ( ! empty( $config['ai_generate'] ) ) {
            $body = $this->plugin->ai()->chat( [
                [ 'role' => 'user', 'content' => "Write a professional email body for: {$subject}" ],
            ], [ 'max_tokens' => 300 ] );
        }

        return wp_mail( $to, $subject, $body, [ 'Content-Type: text/html; charset=UTF-8' ] );
    }

    private function action_generate_content( array $config ): string {
        $type    = sanitize_key( $config['content_type'] ?? 'blog' );
        $context = sanitize_textarea_field( $config['prompt_context'] ?? '' );

        $content = $this->plugin->ai()->chat( [
            [ 'role' => 'user', 'content' => "Generate {$type} content. Context: {$context}" ],
        ], [ 'max_tokens' => 1000 ] );

        if ( ! empty( $config['save_as_draft'] ) ) {
            wp_insert_post( [
                'post_title'   => sanitize_text_field( $config['draft_title'] ?? 'AI Generated Content' ),
                'post_content' => wp_kses_post( $content ),
                'post_status'  => 'draft',
                'post_type'    => 'post',
            ] );
        }

        return $content;
    }

    private function action_post_social( array $config ): array {
        $platforms = (array) ( $config['platforms'] ?? [] );
        $message   = sanitize_textarea_field( $config['message'] ?? '' );
        $results   = [];

        foreach ( $platforms as $platform ) {
            $this->plugin->queue()->dispatch_social_post( 0, 0 );
            $results[ $platform ] = 'queued';
        }

        return $results;
    }

    private function action_create_draft( array $config ): int {
        $post_id = wp_insert_post( [
            'post_title'  => sanitize_text_field( $config['title'] ?? 'AI Draft' ),
            'post_status' => 'draft',
            'post_type'   => sanitize_key( $config['post_type'] ?? 'post' ),
        ] );

        if ( ! is_wp_error( $post_id ) && ! empty( $config['keyword'] ) ) {
            $this->plugin->queue()->dispatch_content_generation( [
                'type'    => 'blog',
                'title'   => $config['title'] ?? '',
                'keyword' => $config['keyword'],
                'post_id' => $post_id,
            ] );
        }

        return is_wp_error( $post_id ) ? 0 : $post_id;
    }

    private function action_delay( array $config ): bool {
        $value = absint( $config['delay_value'] ?? 1 );
        $unit  = sanitize_key( $config['delay_unit'] ?? 'minutes' );

        $seconds = match ( $unit ) {
            'hours'  => $value * HOUR_IN_SECONDS,
            'days'   => $value * DAY_IN_SECONDS,
            default  => $value * MINUTE_IN_SECONDS,
        };

        // Actual delay is handled by the queue dispatcher's delay_seconds.
        sleep( min( $seconds, 5 ) ); // Cap at 5s for sync execution.
        return true;
    }

    private function action_send_webhook( array $config ): array {
        $url     = esc_url_raw( $config['url'] ?? '' );
        $method  = in_array( strtoupper( $config['method'] ?? 'POST' ), [ 'GET', 'POST', 'PUT', 'PATCH' ], true )
            ? strtoupper( $config['method'] )
            : 'POST';
        $headers = (array) ( $config['headers'] ?? [] );
        $body    = is_array( $config['body'] ?? null ) ? wp_json_encode( $config['body'] ) : ( $config['body'] ?? '' );

        $response = wp_remote_request( $url, [
            'method'  => $method,
            'headers' => array_merge( [ 'Content-Type' => 'application/json' ], $headers ),
            'body'    => $body,
            'timeout' => 15,
        ] );

        return [
            'status_code' => is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response ),
            'error'       => is_wp_error( $response ) ? $response->get_error_message() : '',
        ];
    }

    private function action_seo_analysis( array $config, array $context ): array {
        $field   = sanitize_key( $config['post_id_field'] ?? 'post_id' );
        $post_id = absint( $context[ $field ] ?? 0 );

        if ( $post_id ) {
            $this->plugin->queue()->dispatch_seo_analysis( $post_id );
        }

        return [ 'post_id' => $post_id, 'queued' => true ];
    }

    private function action_send_whatsapp( array $config ): bool {
        // Requires WhatsApp Business API token in settings.
        $token = $this->plugin->get_settings( 'whatsapp_api_token', '' );
        $phone_id = $this->plugin->get_settings( 'whatsapp_phone_id', '' );

        if ( empty( $token ) || empty( $phone_id ) ) {
            throw new \RuntimeException( 'WhatsApp API not configured.' );
        }

        $to      = sanitize_text_field( $config['to'] ?? '' );
        $message = sanitize_textarea_field( $config['message'] ?? '' );

        $response = wp_remote_post(
            "https://graph.facebook.com/v18.0/{$phone_id}/messages",
            [
                'headers' => [
                    'Authorization' => "Bearer {$token}",
                    'Content-Type'  => 'application/json',
                ],
                'body' => wp_json_encode( [
                    'messaging_product' => 'whatsapp',
                    'to'                => $to,
                    'type'              => 'text',
                    'text'              => [ 'body' => $message ],
                ] ),
                'timeout' => 15,
            ]
        );

        return ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200;
    }

    private function handle_custom_action( string $type, array $config, array $context ): mixed {
        /**
         * Allow custom action handlers.
         *
         * @param string $type
         * @param array  $config
         * @param array  $context
         */
        return apply_filters( "aibawp_workflow_action_{$type}", null, $config, $context );
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Sort nodes by their topological order in the graph (using edges).
     *
     * @param array<array<string,mixed>> $nodes_data  May have 'nodes' and 'edges' keys (React Flow format).
     * @return array<array<string,mixed>>
     */
    private function sort_nodes( array $nodes_data ): array {
        // Support React Flow format: {nodes: [], edges: []}
        $nodes = $nodes_data['nodes'] ?? $nodes_data;
        if ( empty( $nodes ) ) {
            return [];
        }

        // Simple: return nodes as-is (assume already ordered or use BFS).
        return array_values( $nodes );
    }

    /**
     * Replace {{variable}} placeholders in config values with context values.
     *
     * @param array<string,mixed> $config
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    private function interpolate( array $config, array $context ): array {
        array_walk_recursive( $config, function ( &$value ) use ( $context ): void {
            if ( ! is_string( $value ) ) {
                return;
            }
            $value = preg_replace_callback(
                '/\{\{([a-zA-Z0-9_]+)\}\}/',
                function ( $matches ) use ( $context ) {
                    $key = $matches[1];
                    return isset( $context[ $key ] ) ? (string) $context[ $key ] : $matches[0];
                },
                $value
            ) ?? $value;
        } );

        return $config;
    }
}
