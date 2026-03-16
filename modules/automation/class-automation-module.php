<?php
/**
 * Automation Module – visual workflow builder engine.
 *
 * @package AIBAWP\Modules\Automation
 */

declare(strict_types=1);

namespace AIBAWP\Modules\Automation;

use AIBAWP\Includes\BaseModule;
use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class AutomationModule extends BaseModule {

    private WorkflowEngine  $engine;
    private TriggerRegistry $triggers;
    private ActionRegistry  $actions;
    private WorkflowRunner  $runner;

    public function __construct( PluginCore $plugin ) {
        parent::__construct( $plugin );
        $this->triggers = new TriggerRegistry( $plugin );
        $this->actions  = new ActionRegistry( $plugin );
        $this->engine   = new WorkflowEngine( $plugin, $this->triggers, $this->actions );
        $this->runner   = new WorkflowRunner( $plugin, $this->actions );
    }

    public function get_slug(): string {
        return 'automation';
    }

    public function register(): void {
        // Register all built-in triggers.
        $this->triggers->register_defaults();

        // Register all built-in actions.
        $this->actions->register_defaults();

        // WordPress core triggers.
        add_action( 'publish_post',            [ $this, 'trigger_post_published' ], 10, 2 );
        add_action( 'transition_post_status',  [ $this, 'trigger_post_status_changed' ], 10, 3 );
        add_action( 'user_register',           [ $this, 'trigger_user_registered' ] );
        add_action( 'save_post',               [ $this, 'trigger_post_updated' ], 20, 2 );

        // WooCommerce triggers.
        if ( $this->plugin->is_woocommerce_active() ) {
            add_action( 'woocommerce_new_order',            [ $this, 'trigger_order_created' ] );
            add_action( 'woocommerce_order_status_changed', [ $this, 'trigger_order_status_changed' ], 10, 4 );
            add_action( 'woocommerce_low_stock',            [ $this, 'trigger_low_stock' ] );
        }

        // CF7 / WPForms.
        add_action( 'wpcf7_mail_sent',  [ $this, 'trigger_cf7_submitted' ] );
        add_action( 'wpforms_process_complete', [ $this, 'trigger_wpforms_submitted' ], 10, 4 );

        // Workflow execution handler.
        add_action( 'aibawp_run_workflow', [ $this->runner, 'run' ], 10, 2 );

        // REST endpoint for webhook triggers.
        add_action( 'rest_api_init', [ $this, 'register_webhook_endpoint' ] );
    }

    // ── Trigger Dispatchers ───────────────────────────────────────────────────

    public function trigger_post_published( int $post_id, \WP_Post $post ): void {
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }
        $this->engine->fire( 'post_published', [
            'post_id'    => $post_id,
            'post_type'  => $post->post_type,
            'post_title' => $post->post_title,
            'post_url'   => get_permalink( $post_id ),
            'author_id'  => $post->post_author,
        ] );
    }

    public function trigger_post_status_changed( string $new_status, string $old_status, \WP_Post $post ): void {
        if ( $new_status === $old_status ) {
            return;
        }
        $this->engine->fire( 'post_status_changed', [
            'post_id'    => $post->ID,
            'post_type'  => $post->post_type,
            'old_status' => $old_status,
            'new_status' => $new_status,
        ] );
    }

    public function trigger_user_registered( int $user_id ): void {
        $user = get_userdata( $user_id );
        $this->engine->fire( 'user_registered', [
            'user_id'    => $user_id,
            'user_email' => $user ? $user->user_email : '',
            'user_login' => $user ? $user->user_login : '',
        ] );
    }

    public function trigger_post_updated( int $post_id, \WP_Post $post ): void {
        if ( wp_is_post_revision( $post_id ) || $post->post_status !== 'publish' ) {
            return;
        }
        $this->engine->fire( 'post_updated', [
            'post_id'   => $post_id,
            'post_type' => $post->post_type,
        ] );
    }

    public function trigger_order_created( int $order_id ): void {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }
        $this->engine->fire( 'woo_order_created', [
            'order_id'    => $order_id,
            'customer_id' => $order->get_customer_id(),
            'email'       => $order->get_billing_email(),
            'total'       => $order->get_total(),
            'currency'    => $order->get_currency(),
            'items'       => $this->format_order_items( $order ),
        ] );
    }

    public function trigger_order_status_changed( int $order_id, string $old, string $new, \WC_Order $order ): void {
        $this->engine->fire( 'woo_order_status_changed', [
            'order_id'   => $order_id,
            'old_status' => $old,
            'new_status' => $new,
            'email'      => $order->get_billing_email(),
            'total'      => $order->get_total(),
        ] );
    }

    public function trigger_low_stock( \WC_Product $product ): void {
        $this->engine->fire( 'woo_low_stock', [
            'product_id'    => $product->get_id(),
            'product_name'  => $product->get_name(),
            'stock_qty'     => $product->get_stock_quantity(),
        ] );
    }

    public function trigger_cf7_submitted( \WPCF7_ContactForm $form ): void {
        $this->engine->fire( 'form_submitted', [
            'form_id'   => $form->id(),
            'form_name' => $form->title(),
            'source'    => 'cf7',
        ] );
    }

    public function trigger_wpforms_submitted( array $fields, array $entry, array $form_data, int $entry_id ): void {
        $this->engine->fire( 'form_submitted', [
            'form_id'  => $form_data['id'] ?? 0,
            'entry_id' => $entry_id,
            'source'   => 'wpforms',
            'fields'   => $fields,
        ] );
    }

    public function register_webhook_endpoint(): void {
        register_rest_route( 'aibawp/v1', '/webhook/(?P<token>[a-f0-9]+)', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'handle_webhook' ],
            'permission_callback' => '__return_true',
        ] );
    }

    public function handle_webhook( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $token   = sanitize_key( $request->get_param( 'token' ) );
        $payload = $request->get_json_params();

        // Validate token against stored workflows.
        global $wpdb;
        $workflow = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}aibawp_automation_workflows
                WHERE trigger_type = 'webhook' AND JSON_EXTRACT(trigger_config, '$.token') = %s
                  AND status = 'active' AND site_id = %d",
                $token,
                get_current_blog_id()
            )
        );

        if ( ! $workflow ) {
            return new \WP_Error( 'invalid_webhook', 'Webhook token not found.', [ 'status' => 404 ] );
        }

        $this->engine->fire( 'webhook_received', [
            'token'   => $token,
            'payload' => $payload,
        ] );

        return new \WP_REST_Response( [ 'success' => true ], 200 );
    }

    // ── Getters ───────────────────────────────────────────────────────────────

    public function engine(): WorkflowEngine {
        return $this->engine;
    }

    public function triggers(): TriggerRegistry {
        return $this->triggers;
    }

    public function actions(): ActionRegistry {
        return $this->actions;
    }

    public function runner(): WorkflowRunner {
        return $this->runner;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function format_order_items( \WC_Order $order ): array {
        $items = [];
        foreach ( $order->get_items() as $item ) {
            $items[] = [
                'product_id' => $item->get_product_id(),
                'name'       => $item->get_name(),
                'qty'        => $item->get_quantity(),
                'total'      => $item->get_total(),
            ];
        }
        return $items;
    }
}
