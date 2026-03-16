<?php
/**
 * Chatbot Shortcode Template – inline embedded chatbot.
 * Used by [aibawp_chatbot] shortcode.
 *
 * @package AIBAWP
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$settings     = get_option( 'aibawp_settings', [] );
$primary_color = sanitize_hex_color( $settings['chatbot_primary_color'] ?? '#1A56DB' );
$welcome_msg   = esc_html( $settings['chatbot_welcome_message'] ?? __( 'Hello! How can I help you today?', 'ai-business-automation' ) );
$business_name = esc_html( get_bloginfo( 'name' ) );
$widget_id     = 'aibawp-chatbot-inline-' . uniqid();
?>
<div id="<?php echo esc_attr( $widget_id ); ?>"
     class="aibawp-chatbot-inline-widget"
     style="--chatbot-color: <?php echo esc_attr( $primary_color ); ?>;"
     aria-label="<?php esc_attr_e( 'Customer Support Chat', 'ai-business-automation' ); ?>"
     role="complementary">

    <div class="aibawp-chatbot-inline-widget__header">
        <div class="aibawp-chat-avatar">🤖</div>
        <div>
            <div class="aibawp-chat-header__name"><?php echo $business_name; // phpcs:ignore ?></div>
            <div class="aibawp-chat-header__status">
                <span class="aibawp-status-dot"></span>
                <?php esc_html_e( 'AI Assistant · Online', 'ai-business-automation' ); ?>
            </div>
        </div>
    </div>

    <div id="<?php echo esc_attr( $widget_id ); ?>-messages"
         class="aibawp-chat-messages aibawp-chat-messages--inline"
         role="log"
         aria-live="polite">
        <div class="aibawp-chat-message aibawp-chat-message--bot">
            <div class="aibawp-chat-bubble"><?php echo $welcome_msg; // phpcs:ignore ?></div>
        </div>
    </div>

    <div id="<?php echo esc_attr( $widget_id ); ?>-lead-form"
         class="aibawp-lead-form"
         hidden>
        <p class="aibawp-lead-form__title">
            <?php esc_html_e( 'Share your details for personalized help:', 'ai-business-automation' ); ?>
        </p>
        <input id="<?php echo esc_attr( $widget_id ); ?>-lead-name"
               class="aibawp-chat-input-field"
               type="text"
               placeholder="<?php esc_attr_e( 'Your name', 'ai-business-automation' ); ?>" />
        <input id="<?php echo esc_attr( $widget_id ); ?>-lead-email"
               class="aibawp-chat-input-field"
               type="email"
               placeholder="<?php esc_attr_e( 'Your email', 'ai-business-automation' ); ?>"
               required />
        <button class="aibawp-btn-chat aibawp-shortcode-lead-submit"
                data-widget="<?php echo esc_attr( $widget_id ); ?>">
            <?php esc_html_e( 'Continue', 'ai-business-automation' ); ?>
        </button>
        <button class="aibawp-btn-chat aibawp-btn-chat--ghost aibawp-shortcode-lead-skip"
                data-widget="<?php echo esc_attr( $widget_id ); ?>">
            <?php esc_html_e( 'Skip', 'ai-business-automation' ); ?>
        </button>
    </div>

    <div class="aibawp-chat-input-area">
        <textarea id="<?php echo esc_attr( $widget_id ); ?>-input"
                  class="aibawp-chat-textarea"
                  placeholder="<?php esc_attr_e( 'Type a message…', 'ai-business-automation' ); ?>"
                  rows="1"
                  maxlength="500"
                  aria-label="<?php esc_attr_e( 'Chat message', 'ai-business-automation' ); ?>"></textarea>
        <button class="aibawp-chat-send aibawp-shortcode-send"
                data-widget="<?php echo esc_attr( $widget_id ); ?>"
                aria-label="<?php esc_attr_e( 'Send', 'ai-business-automation' ); ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
                <path d="M2 21l21-9L2 3v7l15 2-15 2v7z"/>
            </svg>
        </button>
    </div>

    <div class="aibawp-chat-footer">
        <?php esc_html_e( 'Powered by AI Business Automation', 'ai-business-automation' ); ?>
    </div>
</div>

<style>
.aibawp-chatbot-inline-widget {
    border: 1px solid #E2E8F0;
    border-radius: 16px;
    overflow: hidden;
    max-width: 520px;
    margin: 0 auto;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    box-shadow: 0 4px 24px rgba(0,0,0,.08);
}
.aibawp-chatbot-inline-widget__header {
    background: var(--chatbot-color);
    color: #fff;
    padding: 14px 16px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.aibawp-chat-messages--inline {
    height: 320px;
    overflow-y: auto;
}
</style>
