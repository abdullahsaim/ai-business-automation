<?php
/**
 * Admin Settings – handles settings page rendering (React SPA manages the actual UI).
 *
 * @package AIBAWP\Admin
 */

declare(strict_types=1);

namespace AIBAWP\Admin;

use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class AdminSettings {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    public function register(): void {
        add_action( 'admin_init', [ $this, 'register_settings' ] );
    }

    public function register_settings(): void {
        register_setting( 'aibawp_settings_group', 'aibawp_settings', [
            'type'              => 'object',
            'sanitize_callback' => [ $this, 'sanitize_settings' ],
        ] );
    }

    /**
     * Sanitize plugin settings on save.
     *
     * @param mixed $input
     * @return array<string,mixed>
     */
    public function sanitize_settings( mixed $input ): array {
        if ( ! is_array( $input ) ) {
            return [];
        }

        $clean = [];

        $string_fields = [
            'ai_provider', 'ai_model', 'local_llm_url', 'local_llm_model',
            'content_default_tone', 'content_default_language',
            'chatbot_welcome_message', 'chatbot_widget_position', 'chatbot_primary_color',
        ];

        $bool_fields = [
            'module_content_ai_enabled', 'module_seo_enabled', 'module_chatbot_enabled',
            'module_woocommerce_ai_enabled', 'module_automation_enabled',
            'module_marketing_enabled', 'module_analytics_enabled',
            'chatbot_widget_enabled', 'chatbot_show_lead_form',
            'seo_auto_analyze', 'woo_auto_generate_description', 'woo_auto_respond_reviews',
            'marketing_auto_social_on_publish',
        ];

        $int_fields = [ 'chatbot_lead_form_after' ];

        foreach ( $string_fields as $field ) {
            if ( isset( $input[ $field ] ) ) {
                $clean[ $field ] = sanitize_text_field( $input[ $field ] );
            }
        }

        foreach ( $bool_fields as $field ) {
            if ( isset( $input[ $field ] ) ) {
                $clean[ $field ] = (bool) $input[ $field ];
            }
        }

        foreach ( $int_fields as $field ) {
            if ( isset( $input[ $field ] ) ) {
                $clean[ $field ] = absint( $input[ $field ] );
            }
        }

        if ( isset( $input['marketing_auto_social_platforms'] ) ) {
            $clean['marketing_auto_social_platforms'] = array_map(
                'sanitize_key',
                (array) $input['marketing_auto_social_platforms']
            );
        }

        return $clean;
    }
}
