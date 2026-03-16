<?php
/**
 * Chatbot Widget Template – renders the frontend chat button and panel.
 *
 * @package AIBAWP
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div id="aibawp-chatbot-widget"
     class="aibawp-chatbot-widget aibawp-chatbot-widget--<?php echo esc_attr( get_option( 'aibawp_settings', [] )['chatbot_widget_position'] ?? 'bottom-right' ); ?>"
     style="--chatbot-color: <?php echo esc_attr( get_option( 'aibawp_settings', [] )['chatbot_primary_color'] ?? '#1A56DB' ); ?>;"
     aria-live="polite"
     role="complementary"
     aria-label="<?php esc_attr_e( 'Customer Support Chat', 'ai-business-automation' ); ?>"
>
    <?php /* Chat window */ ?>
    <div id="aibawp-chat-window" class="aibawp-chat-window" role="dialog" aria-label="<?php esc_attr_e( 'Chat window', 'ai-business-automation' ); ?>" hidden>
        <div class="aibawp-chat-header">
            <div class="aibawp-chat-header__info">
                <div class="aibawp-chat-avatar">🤖</div>
                <div>
                    <div class="aibawp-chat-header__name"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></div>
                    <div class="aibawp-chat-header__status">
                        <span class="aibawp-status-dot"></span>
                        <?php esc_html_e( 'AI Assistant · Online', 'ai-business-automation' ); ?>
                    </div>
                </div>
            </div>
            <button id="aibawp-chat-close" class="aibawp-chat-close" aria-label="<?php esc_attr_e( 'Close chat', 'ai-business-automation' ); ?>">✕</button>
        </div>

        <div id="aibawp-chat-messages" class="aibawp-chat-messages" role="log" aria-live="polite">
            <div class="aibawp-chat-message aibawp-chat-message--bot">
                <div class="aibawp-chat-bubble">
                    <?php echo esc_html( get_option( 'aibawp_settings', [] )['chatbot_welcome_message'] ?? __( 'Hello! How can I help you today?', 'ai-business-automation' ) ); ?>
                </div>
            </div>
        </div>

        <?php /* Lead capture form (hidden by default) */ ?>
        <div id="aibawp-lead-form" class="aibawp-lead-form" hidden>
            <p class="aibawp-lead-form__title"><?php esc_html_e( 'Get personalized help – share your details:', 'ai-business-automation' ); ?></p>
            <input id="aibawp-lead-name"  class="aibawp-chat-input-field" type="text"  placeholder="<?php esc_attr_e( 'Your name', 'ai-business-automation' ); ?>" />
            <input id="aibawp-lead-email" class="aibawp-chat-input-field" type="email" placeholder="<?php esc_attr_e( 'Your email', 'ai-business-automation' ); ?>" required />
            <button id="aibawp-lead-submit" class="aibawp-btn-chat"><?php esc_html_e( 'Continue Chat', 'ai-business-automation' ); ?></button>
            <button id="aibawp-lead-skip" class="aibawp-btn-chat aibawp-btn-chat--ghost"><?php esc_html_e( 'Skip', 'ai-business-automation' ); ?></button>
        </div>

        <div class="aibawp-chat-input-area">
            <textarea
                id="aibawp-chat-input"
                class="aibawp-chat-textarea"
                placeholder="<?php esc_attr_e( 'Type a message…', 'ai-business-automation' ); ?>"
                rows="1"
                aria-label="<?php esc_attr_e( 'Chat message input', 'ai-business-automation' ); ?>"
                maxlength="500"
            ></textarea>
            <button id="aibawp-chat-send" class="aibawp-chat-send" aria-label="<?php esc_attr_e( 'Send message', 'ai-business-automation' ); ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M2 21l21-9L2 3v7l15 2-15 2v7z"/></svg>
            </button>
        </div>

        <div class="aibawp-chat-footer">
            <?php esc_html_e( 'Powered by AI Business Automation', 'ai-business-automation' ); ?>
        </div>
    </div>

    <?php /* Toggle button */ ?>
    <button
        id="aibawp-chat-toggle"
        class="aibawp-chat-toggle"
        aria-expanded="false"
        aria-controls="aibawp-chat-window"
        aria-label="<?php esc_attr_e( 'Open chat', 'ai-business-automation' ); ?>"
    >
        <span class="aibawp-chat-toggle__icon aibawp-chat-toggle__icon--chat">💬</span>
        <span class="aibawp-chat-toggle__icon aibawp-chat-toggle__icon--close" hidden>✕</span>
        <span id="aibawp-unread-badge" class="aibawp-unread-badge" hidden>1</span>
    </button>
</div>
