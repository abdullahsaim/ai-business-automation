<?php
/**
 * Analytics Controller.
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

final class AnalyticsController {

    private PluginCore     $plugin;
    private AuthMiddleware $auth;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
        $this->auth   = new AuthMiddleware();
    }

    public function register_routes( string $ns ): void {
        register_rest_route( $ns, '/analytics/dashboard', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'dashboard' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [ 'days' => [ 'type' => 'integer', 'default' => 30 ] ],
        ] );

        register_rest_route( $ns, '/analytics/insights', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'insights' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [ 'days' => [ 'type' => 'integer', 'default' => 30 ] ],
        ] );

        register_rest_route( $ns, '/analytics/forecast/sales', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'forecast' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [ 'months' => [ 'type' => 'integer', 'default' => 3 ] ],
        ] );

        register_rest_route( $ns, '/analytics/content/performance', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'content_performance' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [ 'limit' => [ 'type' => 'integer', 'default' => 20 ] ],
        ] );
    }

    public function dashboard( \WP_REST_Request $r ): \WP_REST_Response {
        $module = $this->plugin->module( 'analytics' );
        $data   = $module ? $module->get_dashboard_data( $r->get_param( 'days' ) ) : [];
        return Helper::rest_success( $data );
    }

    public function insights( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'analytics' );
        if ( ! $module ) return Helper::rest_error( 'Analytics module inactive.', 'inactive', 503 );
        if ( ! $this->plugin->license()->is_pro() ) return Helper::rest_error( 'AI Insights requires Pro.', 'upgrade_required', 402 );
        return Helper::rest_success( $module->get_ai_insights( $r->get_param( 'days' ) ) );
    }

    public function forecast( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->plugin->module( 'analytics' );
        if ( ! $module ) return Helper::rest_error( 'Analytics module inactive.', 'inactive', 503 );
        if ( ! $this->plugin->license()->is_pro() ) return Helper::rest_error( 'Forecasting requires Pro.', 'upgrade_required', 402 );
        return Helper::rest_success( $module->get_sales_forecast( $r->get_param( 'months' ) ) );
    }

    public function content_performance( \WP_REST_Request $r ): \WP_REST_Response {
        $module = $this->plugin->module( 'analytics' );
        $data   = $module ? $module->get_content_performance( $r->get_param( 'limit' ) ) : [];
        return Helper::rest_success( $data );
    }
}


/**
 * WooCommerce AI Controller.
 */
final class WooController {

    private PluginCore     $plugin;
    private AuthMiddleware $auth;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
        $this->auth   = new AuthMiddleware();
    }

    public function register_routes( string $ns ): void {
        register_rest_route( $ns, '/woo/products/describe', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'describe_products' ],
            'permission_callback' => [ $this->auth, 'require_shop_manager' ],
            'args'                => [
                'product_ids' => [ 'type' => 'array',   'required' => true ],
                'tone'        => [ 'type' => 'string',  'default'  => 'persuasive' ],
                'save'        => [ 'type' => 'boolean', 'default'  => true ],
            ],
        ] );

        register_rest_route( $ns, '/woo/reviews/(?P<id>\d+)/respond', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'respond_review' ],
            'permission_callback' => [ $this->auth, 'require_shop_manager' ],
            'args'                => [ 'post_reply' => [ 'type' => 'boolean', 'default' => false ] ],
        ] );

        register_rest_route( $ns, '/woo/upsells/(?P<product_id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'upsell_recommendations' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
            'args'                => [ 'limit' => [ 'type' => 'integer', 'default' => 3 ] ],
        ] );

        register_rest_route( $ns, '/woo/pricing/suggest/(?P<product_id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'suggest_pricing' ],
            'permission_callback' => [ $this->auth, 'require_shop_manager' ],
        ] );

        register_rest_route( $ns, '/woo/cart-recovery/stats', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'recovery_stats' ],
            'permission_callback' => [ $this->auth, 'require_shop_manager' ],
        ] );

        register_rest_route( $ns, '/woo/reviews/pending', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'pending_responses' ],
            'permission_callback' => [ $this->auth, 'require_shop_manager' ],
        ] );
    }

    private function woo_module(): ?\AIBAWP\Modules\WoocommerceAi\WoocommerceAiModule {
        return $this->plugin->module( 'woocommerce_ai' );
    }

    public function describe_products( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->woo_module();
        if ( ! $module ) return Helper::rest_error( 'WooCommerce AI module inactive.', 'inactive', 503 );
        $ids    = array_map( 'absint', (array) $r->get_param( 'product_ids' ) );
        $credits = count( $ids ) * 3;
        if ( ! $this->plugin->license()->deduct_credits( $credits, 'product_descriptions' ) ) {
            return Helper::rest_error( 'Insufficient credits.', 'credits_depleted', 402 );
        }
        $results = $module->enhancer()->bulk_enhance( $ids, [ 'tone' => $r->get_param( 'tone' ), 'save' => $r->get_param( 'save' ) ] );
        return Helper::rest_success( $results );
    }

    public function respond_review( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->woo_module();
        if ( ! $module ) return Helper::rest_error( 'WooCommerce AI module inactive.', 'inactive', 503 );
        if ( ! $this->plugin->license()->deduct_credits( 2, 'review_response' ) ) {
            return Helper::rest_error( 'Insufficient credits.', 'credits_depleted', 402 );
        }
        try {
            $result = $module->reviewer()->generate_response( (int) $r->get_param( 'id' ), (bool) $r->get_param( 'post_reply' ) );
            return Helper::rest_success( $result );
        } catch ( \Throwable $e ) {
            return Helper::rest_error( $e->getMessage(), 'review_failed', 500 );
        }
    }

    public function upsell_recommendations( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->woo_module();
        if ( ! $module ) return Helper::rest_error( 'WooCommerce AI module inactive.', 'inactive', 503 );
        $recs = $module->upsell()->get_recommendations( (int) $r->get_param( 'product_id' ), $r->get_param( 'limit' ) );
        // Remove WC_Product objects (not JSON-serializable).
        $recs = array_map( function ( $r ) { unset( $r['product'] ); return $r; }, $recs );
        return Helper::rest_success( $recs );
    }

    public function suggest_pricing( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->woo_module();
        if ( ! $module ) return Helper::rest_error( 'WooCommerce AI module inactive.', 'inactive', 503 );
        if ( ! $this->plugin->license()->deduct_credits( 3, 'pricing_suggestion' ) ) {
            return Helper::rest_error( 'Insufficient credits.', 'credits_depleted', 402 );
        }
        try {
            return Helper::rest_success( $module->enhancer()->suggest_pricing( (int) $r->get_param( 'product_id' ) ) );
        } catch ( \Throwable $e ) {
            return Helper::rest_error( $e->getMessage(), 'pricing_failed', 500 );
        }
    }

    public function recovery_stats( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->woo_module();
        if ( ! $module ) return Helper::rest_error( 'WooCommerce AI module inactive.', 'inactive', 503 );
        return Helper::rest_success( $module->cart_recovery()->get_stats() );
    }

    public function pending_responses( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->woo_module();
        if ( ! $module ) return Helper::rest_error( 'WooCommerce AI module inactive.', 'inactive', 503 );
        return Helper::rest_success( $module->reviewer()->get_pending_responses() );
    }
}


/**
 * Marketing Controller.
 */
final class MarketingController {

    private PluginCore     $plugin;
    private AuthMiddleware $auth;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
        $this->auth   = new AuthMiddleware();
    }

    public function register_routes( string $ns ): void {
        register_rest_route( $ns, '/marketing/social', [
            [ 'methods' => 'GET',  'callback' => [ $this, 'list_social' ],   'permission_callback' => [ $this->auth, 'require_editor' ] ],
            [ 'methods' => 'POST', 'callback' => [ $this, 'create_social' ], 'permission_callback' => [ $this->auth, 'require_editor' ] ],
        ] );

        register_rest_route( $ns, '/marketing/campaigns', [
            [ 'methods' => 'GET',  'callback' => [ $this, 'list_campaigns' ],   'permission_callback' => [ $this->auth, 'require_editor' ] ],
            [ 'methods' => 'POST', 'callback' => [ $this, 'create_campaign' ],  'permission_callback' => [ $this->auth, 'require_editor' ] ],
        ] );

        register_rest_route( $ns, '/marketing/ad-copy', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'generate_ad_copy' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
        ] );

        register_rest_route( $ns, '/marketing/leads/segments', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'lead_segments' ],
            'permission_callback' => [ $this->auth, 'require_editor' ],
        ] );
    }

    private function marketing_module(): ?\AIBAWP\Modules\Marketing\MarketingModule {
        return $this->plugin->module( 'marketing' );
    }

    public function list_social( \WP_REST_Request $r ): \WP_REST_Response {
        $module = $this->marketing_module();
        $data   = $module ? $module->social()->get_scheduled( $r->get_param( 'limit' ) ?? 20, (string) ( $r->get_param( 'platform' ) ?? '' ) ) : [];
        return Helper::rest_success( $data );
    }

    public function create_social( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->marketing_module();
        if ( ! $module ) return Helper::rest_error( 'Marketing module inactive.', 'inactive', 503 );
        if ( ! $this->plugin->license()->deduct_credits( 4, 'social_post' ) ) {
            return Helper::rest_error( 'Insufficient credits.', 'credits_depleted', 402 );
        }
        $result = $module->social()->create( $r->get_json_params() ?: [] );
        if ( is_wp_error( $result ) ) return $result;
        return Helper::rest_success( [ 'id' => $result ], 201 );
    }

    public function list_campaigns( \WP_REST_Request $r ): \WP_REST_Response {
        $module = $this->marketing_module();
        $data   = $module ? $module->email()->get_campaigns( $r->get_param( 'limit' ) ?? 20, (string) ( $r->get_param( 'status' ) ?? '' ) ) : [];
        return Helper::rest_success( $data );
    }

    public function create_campaign( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->marketing_module();
        if ( ! $module ) return Helper::rest_error( 'Marketing module inactive.', 'inactive', 503 );
        if ( ! $this->plugin->license()->deduct_credits( 15, 'email_campaign' ) ) {
            return Helper::rest_error( 'Insufficient credits.', 'credits_depleted', 402 );
        }
        $result = $module->email()->create( $r->get_json_params() ?: [] );
        if ( is_wp_error( $result ) ) return $result;
        return Helper::rest_success( [ 'id' => $result ], 201 );
    }

    public function generate_ad_copy( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
        $module = $this->marketing_module();
        if ( ! $module ) return Helper::rest_error( 'Marketing module inactive.', 'inactive', 503 );
        if ( ! $this->plugin->license()->deduct_credits( 5, 'ad_copy' ) ) {
            return Helper::rest_error( 'Insufficient credits.', 'credits_depleted', 402 );
        }
        try {
            return Helper::rest_success( $module->email()->generate_ad_copy( $r->get_json_params() ?: [] ) );
        } catch ( \Throwable $e ) {
            return Helper::rest_error( $e->getMessage(), 'ad_copy_failed', 500 );
        }
    }

    public function lead_segments( \WP_REST_Request $r ): \WP_REST_Response {
        $module = $this->marketing_module();
        $data   = $module ? $module->scorer()->get_segments() : [];
        return Helper::rest_success( $data );
    }
}


/**
 * Settings Controller.
 */
final class SettingsController {

    private PluginCore     $plugin;
    private AuthMiddleware $auth;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
        $this->auth   = new AuthMiddleware();
    }

    public function register_routes( string $ns ): void {
        register_rest_route( $ns, '/settings', [
            [ 'methods' => 'GET', 'callback' => [ $this, 'get_settings' ], 'permission_callback' => [ $this->auth, 'require_admin' ] ],
            [ 'methods' => 'PUT', 'callback' => [ $this, 'update_settings' ], 'permission_callback' => [ $this->auth, 'require_admin' ] ],
        ] );

        register_rest_route( $ns, '/settings/api-keys/test', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'test_api_key' ],
            'permission_callback' => [ $this->auth, 'require_admin' ],
            'args'                => [
                'provider' => [ 'type' => 'string', 'required' => true, 'enum' => [ 'openai', 'anthropic', 'local' ] ],
                'api_key'  => [ 'type' => 'string', 'required' => true ],
            ],
        ] );

        register_rest_route( $ns, '/settings/api-keys', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'save_api_key' ],
            'permission_callback' => [ $this->auth, 'require_admin' ],
            'args'                => [
                'provider' => [ 'type' => 'string', 'required' => true ],
                'api_key'  => [ 'type' => 'string', 'required' => true ],
            ],
        ] );

        register_rest_route( $ns, '/license', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_license' ],
            'permission_callback' => [ $this->auth, 'require_admin' ],
        ] );

        register_rest_route( $ns, '/license/activate', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'activate_license' ],
            'permission_callback' => [ $this->auth, 'require_admin' ],
            'args'                => [ 'license_key' => [ 'type' => 'string', 'required' => true ] ],
        ] );

        register_rest_route( $ns, '/usage/stats', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'usage_stats' ],
            'permission_callback' => [ $this->auth, 'require_admin' ],
            'args'                => [ 'days' => [ 'type' => 'integer', 'default' => 30 ] ],
        ] );
    }

    public function get_settings( \WP_REST_Request $r ): \WP_REST_Response {
        $settings = $this->plugin->get_settings();

        // Never expose raw API keys.
        foreach ( [ 'openai', 'anthropic', 'local', 'facebook', 'instagram', 'linkedin', 'twitter' ] as $provider ) {
            $key = get_option( "aibawp_api_key_{$provider}", '' );
            $settings[ "api_key_{$provider}_set" ]    = ! empty( $key );
            $settings[ "api_key_{$provider}_masked" ] = ! empty( $key )
                ? $this->plugin->service( 'encryption' )->mask( $this->plugin->service( 'encryption' )->decrypt( $key ) )
                : '';
        }

        return Helper::rest_success( $settings );
    }

    public function update_settings( \WP_REST_Request $r ): \WP_REST_Response {
        $data = $r->get_json_params() ?: [];

        // Whitelist of allowed settings keys.
        $allowed = [
            'ai_provider', 'ai_model', 'local_llm_url', 'local_llm_model',
            'module_content_ai_enabled', 'module_seo_enabled', 'module_chatbot_enabled',
            'module_woocommerce_ai_enabled', 'module_automation_enabled',
            'module_marketing_enabled', 'module_analytics_enabled',
            'chatbot_widget_enabled', 'chatbot_widget_position', 'chatbot_welcome_message',
            'chatbot_primary_color', 'chatbot_lead_form_after', 'chatbot_show_lead_form',
            'content_default_tone', 'content_default_language',
            'seo_auto_analyze',
            'woo_auto_generate_description', 'woo_auto_respond_reviews',
            'marketing_auto_social_on_publish', 'marketing_auto_social_platforms',
            'facebook_page_id', 'instagram_account_id', 'linkedin_person_id',
            'whatsapp_phone_id', 'ga4_property_id',
        ];

        $clean = array_intersect_key( $data, array_flip( $allowed ) );
        $this->plugin->update_settings( $clean );

        return Helper::rest_success( [ 'saved' => true ] );
    }

    public function test_api_key( \WP_REST_Request $r ): \WP_REST_Response {
        $valid = $this->plugin->ai()->test_api_key(
            $r->get_param( 'provider' ),
            $r->get_param( 'api_key' )
        );
        return Helper::rest_success( [ 'valid' => $valid ] );
    }

    public function save_api_key( \WP_REST_Request $r ): \WP_REST_Response {
        $this->plugin->ai()->save_api_key(
            sanitize_key( $r->get_param( 'provider' ) ),
            sanitize_text_field( $r->get_param( 'api_key' ) )
        );
        return Helper::rest_success( [ 'saved' => true ] );
    }

    public function get_license( \WP_REST_Request $r ): \WP_REST_Response {
        $status = $this->plugin->license()->get_status();
        // Don't expose the raw license key.
        $status['license_key_set'] = ! empty( get_option( 'aibawp_license_key', '' ) );
        return Helper::rest_success( $status );
    }

    public function activate_license( \WP_REST_Request $r ): \WP_REST_Response {
        $key = sanitize_text_field( $r->get_param( 'license_key' ) );
        update_option( 'aibawp_license_key', $key );
        // Flush cached status so next check re-validates.
        $this->plugin->cache()->delete( 'license_status_' . get_current_blog_id() );
        $status = $this->plugin->license()->get_status();
        return Helper::rest_success( $status );
    }

    public function usage_stats( \WP_REST_Request $r ): \WP_REST_Response {
        return Helper::rest_success( $this->plugin->ai()->get_usage_stats( $r->get_param( 'days' ) ) );
    }
}
