<?php
/**
 * Chatbot Module – RAG-powered customer support chatbot.
 *
 * @package AIBAWP\Modules\Chatbot
 */

declare(strict_types=1);

namespace AIBAWP\Modules\Chatbot;

use AIBAWP\Includes\BaseModule;
use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class ChatbotModule extends BaseModule {

    private ConversationManager $conversations;
    private TrainingManager     $trainer;
    private LeadCapture         $leads;

    public function __construct( PluginCore $plugin ) {
        parent::__construct( $plugin );
        $this->conversations = new ConversationManager( $plugin );
        $this->trainer       = new TrainingManager( $plugin );
        $this->leads         = new LeadCapture( $plugin );
    }

    public function get_slug(): string {
        return 'chatbot';
    }

    public function register(): void {
        // Frontend widget.
        add_action( 'wp_footer',          [ $this, 'render_widget' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_widget_assets' ] );

        // Training queue handler.
        add_action( 'aibawp_rebuild_embeddings', [ $this->trainer, 'rebuild_all' ] );
        add_action( 'save_post',                 [ $this->trainer, 'handle_post_saved' ], 20, 2 );

        // Shortcode.
        add_shortcode( 'aibawp_chatbot', [ $this, 'render_chatbot_shortcode' ] );

        // WooCommerce: refresh product knowledge on product save.
        if ( $this->plugin->is_woocommerce_active() ) {
            add_action( 'woocommerce_update_product', [ $this->trainer, 'index_post' ] );
        }
    }

    // ── Frontend ──────────────────────────────────────────────────────────────

    public function enqueue_widget_assets(): void {
        if ( ! (bool) $this->plugin->get_settings( 'chatbot_widget_enabled', true ) ) {
            return;
        }

        wp_enqueue_style(
            'aibawp-chatbot',
            AIBAWP_PLUGIN_URL . 'assets/css/chatbot.css',
            [],
            AIBAWP_VERSION
        );

        wp_enqueue_script(
            'aibawp-chatbot',
            AIBAWP_PLUGIN_URL . 'assets/js/chatbot.js',
            [],
            AIBAWP_VERSION,
            true
        );

        wp_localize_script( 'aibawp-chatbot', 'aibawpChatbot', [
            'apiUrl'         => rest_url( 'aibawp/v1/chatbot/message' ),
            'nonce'          => wp_create_nonce( 'aibawp_chatbot' ),
            'welcome'        => esc_js( $this->plugin->get_settings( 'chatbot_welcome_message', __( 'Hello! How can I help?', 'ai-business-automation' ) ) ),
            'businessName'   => esc_js( get_bloginfo( 'name' ) ),
            'position'       => esc_js( $this->plugin->get_settings( 'chatbot_widget_position', 'bottom-right' ) ),
            'primaryColor'   => esc_js( $this->plugin->get_settings( 'chatbot_primary_color', '#1A56DB' ) ),
            'leadFormAfter'  => (int) $this->plugin->get_settings( 'chatbot_lead_form_after', 3 ),
            'showLeadForm'   => (bool) $this->plugin->get_settings( 'chatbot_show_lead_form', true ),
        ] );
    }

    public function render_widget(): void {
        if ( ! (bool) $this->plugin->get_settings( 'chatbot_widget_enabled', true ) ) {
            return;
        }
        include AIBAWP_PLUGIN_DIR . 'templates/chatbot/widget.php';
    }

    public function render_chatbot_shortcode( array $atts ): string {
        ob_start();
        include AIBAWP_PLUGIN_DIR . 'templates/chatbot/shortcode.php';
        return ob_get_clean() ?: '';
    }

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Process an incoming chat message and return AI response.
     *
     * @param array{message: string, session_id: string, history?: array<mixed>} $params
     * @return array{response: string, session_id: string, show_lead_form?: bool}
     */
    public function process_message( array $params ): array {
        $message    = sanitize_textarea_field( $params['message']    ?? '' );
        $session_id = sanitize_key(            $params['session_id'] ?? $this->generate_session_id() );
        $history    = (array) ( $params['history'] ?? [] );

        if ( empty( $message ) ) {
            throw new \InvalidArgumentException( 'Message cannot be empty.' );
        }

        // Rate limit: 60 messages per hour per session.
        $rate_key = 'chat_' . $session_id;
        if ( ! $this->plugin->cache()->check_rate_limit( $rate_key, 60, HOUR_IN_SECONDS ) ) {
            return [
                'response'   => __( 'You\'ve sent too many messages. Please wait a moment.', 'ai-business-automation' ),
                'session_id' => $session_id,
            ];
        }

        // Retrieve context via RAG.
        $context = $this->trainer->retrieve_context( $message );

        // Format conversation history for AI.
        $formatted_history = $this->format_history( $history );

        // Get AI response.
        $response = $this->plugin->ai()->generate( 'chatbot_response', [
            'business_name' => get_bloginfo( 'name' ),
            'context'       => $context,
            'history'       => $formatted_history,
            'message'       => $message,
        ], [
            'max_tokens'  => 400,
            'temperature' => 0.5,
            'system'      => 'You are a helpful customer support assistant. Be concise and friendly.',
        ] );

        // Persist conversation.
        $this->conversations->add_message( $session_id, $message, $response );

        // Check if lead form should appear.
        $msg_count     = $this->conversations->get_message_count( $session_id );
        $lead_threshold = (int) $this->plugin->get_settings( 'chatbot_lead_form_after', 3 );
        $show_form     = $msg_count >= $lead_threshold && ! $this->leads->has_lead_for_session( $session_id );

        return [
            'response'       => $response,
            'session_id'     => $session_id,
            'show_lead_form' => $show_form,
        ];
    }

    public function conversation_manager(): ConversationManager {
        return $this->conversations;
    }

    public function training_manager(): TrainingManager {
        return $this->trainer;
    }

    public function lead_capture(): LeadCapture {
        return $this->leads;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function generate_session_id(): string {
        return bin2hex( random_bytes( 16 ) );
    }

    private function format_history( array $history ): string {
        if ( empty( $history ) ) {
            return 'No previous messages.';
        }

        $lines = [];
        foreach ( array_slice( $history, -6 ) as $msg ) { // Last 6 messages only.
            $role  = ( $msg['role'] ?? 'user' ) === 'assistant' ? 'Assistant' : 'Customer';
            $lines[] = "{$role}: " . sanitize_textarea_field( $msg['content'] ?? '' );
        }

        return implode( "\n", $lines );
    }
}
