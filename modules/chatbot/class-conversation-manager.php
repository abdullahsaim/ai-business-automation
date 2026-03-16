<?php
/**
 * Conversation Manager – persists and retrieves chatbot conversations.
 *
 * @package AIBAWP\Modules\Chatbot
 */

declare(strict_types=1);

namespace AIBAWP\Modules\Chatbot;

use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class ConversationManager {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Add a message pair to a conversation (create if not exists).
     */
    public function add_message( string $session_id, string $user_message, string $bot_response ): void {
        global $wpdb;
        $table = $wpdb->prefix . 'aibawp_chatbot_conversations';

        $existing = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare( "SELECT id, messages, message_count FROM {$table} WHERE session_id = %s", $session_id )
        );

        $new_messages = [
            [ 'role' => 'user',      'content' => $user_message, 'timestamp' => time() ],
            [ 'role' => 'assistant', 'content' => $bot_response, 'timestamp' => time() ],
        ];

        if ( $existing ) {
            $messages = json_decode( $existing->messages, true ) ?: [];
            $messages = array_merge( $messages, $new_messages );

            // Keep last 50 messages max.
            if ( count( $messages ) > 50 ) {
                $messages = array_slice( $messages, -50 );
            }

            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $table,
                [
                    'messages'      => wp_json_encode( $messages ),
                    'message_count' => (int) $existing->message_count + 2,
                    'status'        => 'active',
                ],
                [ 'session_id' => $session_id ],
                [ '%s', '%d', '%s' ],
                [ '%s' ]
            );
        } else {
            $visitor_ip = function_exists( 'wp_privacy_anonymize_ip' )
                ? wp_privacy_anonymize_ip( $_SERVER['REMOTE_ADDR'] ?? '' )
                : '';

            $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $table,
                [
                    'site_id'       => get_current_blog_id(),
                    'session_id'    => $session_id,
                    'user_id'       => get_current_user_id() ?: null,
                    'messages'      => wp_json_encode( $new_messages ),
                    'channel'       => 'widget',
                    'status'        => 'active',
                    'message_count' => 2,
                    'visitor_ip'    => $visitor_ip,
                    'user_agent'    => sanitize_text_field( substr( $_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500 ) ),
                ],
                [ '%d', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s' ]
            );
        }
    }

    /**
     * Get message count for a session.
     */
    public function get_message_count( string $session_id ): int {
        global $wpdb;
        $count = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT message_count FROM {$wpdb->prefix}aibawp_chatbot_conversations WHERE session_id = %s",
                $session_id
            )
        );
        return (int) ( $count ?? 0 );
    }

    /**
     * Get full conversation by session ID.
     */
    public function get_conversation( string $session_id ): ?array {
        global $wpdb;
        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}aibawp_chatbot_conversations WHERE session_id = %s",
                $session_id
            ),
            ARRAY_A
        );

        if ( ! $row ) {
            return null;
        }

        $row['messages'] = json_decode( $row['messages'], true ) ?: [];
        return $row;
    }

    /**
     * List conversations for admin inbox.
     *
     * @return array<array<string,mixed>>
     */
    public function list_conversations( int $limit = 20, int $offset = 0, string $status = '' ): array {
        global $wpdb;

        $where = $wpdb->prepare( 'WHERE site_id = %d', get_current_blog_id() );
        if ( $status ) {
            $where .= $wpdb->prepare( ' AND status = %s', $status );
        }

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id, session_id, user_id, lead_id, channel, status, message_count, created_at, updated_at
                FROM {$wpdb->prefix}aibawp_chatbot_conversations
                {$where}
                ORDER BY updated_at DESC
                LIMIT %d OFFSET %d",
                $limit,
                $offset
            ),
            ARRAY_A
        ) ?: [];

        return $rows;
    }

    /**
     * Mark conversation as escalated (for human takeover).
     */
    public function escalate( string $session_id ): void {
        global $wpdb;
        $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_chatbot_conversations',
            [ 'status' => 'escalated' ],
            [ 'session_id' => $session_id ],
            [ '%s' ],
            [ '%s' ]
        );

        do_action( 'aibawp_chatbot_escalated', $session_id );
    }

    /**
     * Delete conversation (GDPR compliance).
     */
    public function delete_conversation( string $session_id ): bool {
        global $wpdb;

        $deleted = $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_chatbot_conversations',
            [ 'session_id' => $session_id, 'site_id' => get_current_blog_id() ],
            [ '%s', '%d' ]
        );

        return (bool) $deleted;
    }
}


/**
 * Lead Capture – captures visitor contact info from chatbot conversations.
 */
final class LeadCapture {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Save lead from chatbot form submission.
     *
     * @param array{name?: string, email: string, phone?: string, session_id: string} $data
     */
    public function capture( array $data ): int|\WP_Error {
        $email      = sanitize_email(      $data['email']      ?? '' );
        $name       = sanitize_text_field( $data['name']       ?? '' );
        $phone      = sanitize_text_field( $data['phone']      ?? '' );
        $session_id = sanitize_key(        $data['session_id'] ?? '' );

        if ( ! is_email( $email ) ) {
            return new \WP_Error( 'invalid_email', __( 'Please enter a valid email address.', 'ai-business-automation' ) );
        }

        global $wpdb;
        $table = $wpdb->prefix . 'aibawp_leads';

        // Upsert: update existing lead or create new.
        $existing = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE email = %s AND site_id = %d",
                $email,
                get_current_blog_id()
            )
        );

        $lead_data = [
            'email'    => $email,
            'name'     => $name,
            'phone'    => $phone,
            'source'   => 'chatbot',
            'site_id'  => get_current_blog_id(),
            'metadata' => wp_json_encode( [ 'session_id' => $session_id ] ),
        ];

        if ( $existing ) {
            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $table,
                $lead_data,
                [ 'id' => (int) $existing ],
                [ '%s', '%s', '%s', '%s', '%d', '%s' ],
                [ '%d' ]
            );
            $lead_id = (int) $existing;
        } else {
            $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $table,
                $lead_data,
                [ '%s', '%s', '%s', '%s', '%d', '%s' ]
            );
            $lead_id = (int) $wpdb->insert_id;
        }

        // Link to conversation.
        if ( $session_id ) {
            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prefix . 'aibawp_chatbot_conversations',
                [ 'lead_id' => $lead_id ],
                [ 'session_id' => $session_id ],
                [ '%d' ],
                [ '%s' ]
            );
        }

        do_action( 'aibawp_lead_captured', $lead_id, $lead_data );

        return $lead_id;
    }

    /**
     * Check if a session already has an associated lead.
     */
    public function has_lead_for_session( string $session_id ): bool {
        global $wpdb;
        $lead_id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT lead_id FROM {$wpdb->prefix}aibawp_chatbot_conversations WHERE session_id = %s",
                $session_id
            )
        );
        return ! empty( $lead_id );
    }

    /**
     * Get leads list.
     *
     * @return array<array<string,mixed>>
     */
    public function get_leads( int $limit = 20, int $offset = 0, string $stage = '' ): array {
        global $wpdb;

        $where = $wpdb->prepare( 'WHERE site_id = %d', get_current_blog_id() );
        if ( $stage ) {
            $where .= $wpdb->prepare( ' AND stage = %s', $stage );
        }

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id, email, name, phone, source, score, stage, created_at
                FROM {$wpdb->prefix}aibawp_leads
                {$where}
                ORDER BY score DESC, created_at DESC
                LIMIT %d OFFSET %d",
                $limit,
                $offset
            ),
            ARRAY_A
        ) ?: [];
    }
}
