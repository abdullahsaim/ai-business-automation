<?php
/**
 * Social Scheduler – AI social media content generation and scheduling.
 *
 * @package AIBAWP\Modules\Marketing
 */

declare(strict_types=1);

namespace AIBAWP\Modules\Marketing;

use AIBAWP\Includes\PluginCore;
use AIBAWP\Includes\Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class SocialScheduler {

    private PluginCore $plugin;

    /** Platform → optimal posting hours (UTC). */
    private const OPTIMAL_HOURS = [
        'facebook'  => [ 9, 13, 15 ],
        'instagram' => [ 8, 11, 14, 17 ],
        'linkedin'  => [ 7, 10, 12 ],
        'twitter'   => [ 8, 12, 17, 19 ],
        'pinterest' => [ 14, 20, 21 ],
    ];

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Create a social post record in the DB.
     *
     * @param array{
     *   platform: string,
     *   content?: string,
     *   media_url?: string,
     *   scheduled_at?: string,
     *   post_id?: int,
     *   ai_generate?: bool
     * } $data
     */
    public function create( array $data ): int|\WP_Error {
        $platform    = sanitize_key( $data['platform'] ?? 'facebook' );
        $content     = sanitize_textarea_field( $data['content'] ?? '' );
        $post_id     = absint( $data['post_id'] ?? 0 );
        $ai_generate = (bool) ( $data['ai_generate'] ?? false );

        if ( $ai_generate || empty( $content ) ) {
            $post    = $post_id ? get_post( $post_id ) : null;
            $summary = $post ? Helper::truncate_words( Helper::strip_html( $post->post_content ), 100 ) : '';
            $url     = $post_id ? get_permalink( $post_id ) : home_url();

            $generated = $this->plugin->ai()->generate( 'social_post', [
                'platform'        => $platform,
                'content_summary' => $summary,
                'url'             => $url,
                'tone'            => $this->plugin->get_settings( 'content_default_tone', 'professional' ),
                'use_emojis'      => 'yes',
            ], [ 'max_tokens' => 300, 'temperature' => 0.8 ] );

            $clean = preg_replace( '/```json|```/', '', $generated );
            $ai    = json_decode( trim( $clean ?? '' ), true );

            $content   = sanitize_textarea_field( $ai['caption'] ?? $generated );
            $hashtags  = implode( ' ', array_map( fn( $h ) => "#{$h}", (array) ( $ai['hashtags'] ?? [] ) ) );
            $content   = trim( $content . ( $hashtags ? "\n\n{$hashtags}" : '' ) );
        }

        $scheduled_at = $data['scheduled_at'] ?? $this->get_optimal_time( $platform );

        global $wpdb;

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_social_posts',
            [
                'site_id'      => get_current_blog_id(),
                'platform'     => $platform,
                'content'      => $content,
                'media_url'    => esc_url_raw( $data['media_url'] ?? '' ) ?: null,
                'scheduled_at' => $scheduled_at,
                'post_id'      => $post_id ?: null,
                'status'       => 'pending',
                'created_by'   => get_current_user_id(),
            ],
            [ '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%d' ]
        );

        $social_id = (int) $wpdb->insert_id;

        // Queue for publishing at scheduled time.
        $delay = max( 0, strtotime( $scheduled_at ) - time() );
        $this->plugin->queue()->dispatch_social_post( $social_id, $delay );

        return $social_id;
    }

    /**
     * Schedule posts for a published post across multiple platforms.
     *
     * @param string[] $platforms
     * @return int[]  Created social post IDs.
     */
    public function schedule_from_post( int $post_id, array $platforms ): array {
        $ids = [];
        foreach ( $platforms as $platform ) {
            $id = $this->create( [
                'platform'    => $platform,
                'post_id'     => $post_id,
                'ai_generate' => true,
            ] );
            if ( ! is_wp_error( $id ) ) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    /**
     * Publish a social post via the configured platform API.
     */
    public function publish( int $social_post_id ): bool {
        global $wpdb;

        $post = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}aibawp_social_posts WHERE id = %d AND status = 'pending'",
                $social_post_id
            ),
            ARRAY_A
        );

        if ( ! $post ) {
            return false;
        }

        try {
            $platform_post_id = $this->publish_to_platform( $post['platform'], $post );

            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prefix . 'aibawp_social_posts',
                [
                    'status'           => 'posted',
                    'posted_at'        => current_time( 'mysql' ),
                    'platform_post_id' => $platform_post_id,
                ],
                [ 'id' => $social_post_id ],
                [ '%s', '%s', '%s' ],
                [ '%d' ]
            );

            return true;

        } catch ( \Throwable $e ) {
            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prefix . 'aibawp_social_posts',
                [ 'status' => 'failed', 'error_message' => $e->getMessage() ],
                [ 'id' => $social_post_id ],
                [ '%s', '%s' ],
                [ '%d' ]
            );
            return false;
        }
    }

    /**
     * Send to the appropriate platform API.
     *
     * @param array<string,mixed> $post
     */
    private function publish_to_platform( string $platform, array $post ): string {
        return match ( $platform ) {
            'facebook'  => $this->post_to_facebook( $post ),
            'instagram' => $this->post_to_instagram( $post ),
            'linkedin'  => $this->post_to_linkedin( $post ),
            'twitter'   => $this->post_to_twitter( $post ),
            default     => throw new \RuntimeException( "Platform {$platform} not configured." ),
        };
    }

    private function post_to_facebook( array $post ): string {
        $page_id    = $this->plugin->get_settings( 'facebook_page_id', '' );
        $token      = $this->plugin->get_settings( 'facebook_access_token', '' );

        if ( empty( $page_id ) || empty( $token ) ) {
            throw new \RuntimeException( 'Facebook not configured.' );
        }

        $body = [ 'message' => $post['content'], 'access_token' => $token ];
        if ( ! empty( $post['media_url'] ) ) {
            $body['link'] = $post['media_url'];
        }

        $response = wp_remote_post(
            "https://graph.facebook.com/v18.0/{$page_id}/feed",
            [ 'body' => $body, 'timeout' => 15 ]
        );

        if ( is_wp_error( $response ) ) {
            throw new \RuntimeException( $response->get_error_message() );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        return $data['id'] ?? '';
    }

    private function post_to_instagram( array $post ): string {
        // Instagram requires media, so we post as a caption with link in bio message.
        $account_id = $this->plugin->get_settings( 'instagram_account_id', '' );
        $token      = $this->plugin->get_settings( 'instagram_access_token', '' );

        if ( empty( $account_id ) || empty( $token ) || empty( $post['media_url'] ) ) {
            throw new \RuntimeException( 'Instagram requires an image and account configuration.' );
        }

        // Step 1: Create media object.
        $create = wp_remote_post(
            "https://graph.facebook.com/v18.0/{$account_id}/media",
            [
                'body'    => [
                    'image_url'    => $post['media_url'],
                    'caption'      => $post['content'],
                    'access_token' => $token,
                ],
                'timeout' => 15,
            ]
        );

        if ( is_wp_error( $create ) ) {
            throw new \RuntimeException( $create->get_error_message() );
        }

        $media_data = json_decode( wp_remote_retrieve_body( $create ), true );
        $media_id   = $media_data['id'] ?? '';

        if ( ! $media_id ) {
            throw new \RuntimeException( 'Failed to create Instagram media object.' );
        }

        // Step 2: Publish.
        $publish = wp_remote_post(
            "https://graph.facebook.com/v18.0/{$account_id}/media_publish",
            [
                'body'    => [ 'creation_id' => $media_id, 'access_token' => $token ],
                'timeout' => 15,
            ]
        );

        $pub_data = json_decode( wp_remote_retrieve_body( $publish ), true );
        return $pub_data['id'] ?? $media_id;
    }

    private function post_to_linkedin( array $post ): string {
        $person_id = $this->plugin->get_settings( 'linkedin_person_id', '' );
        $token     = $this->plugin->get_settings( 'linkedin_access_token', '' );

        if ( empty( $person_id ) || empty( $token ) ) {
            throw new \RuntimeException( 'LinkedIn not configured.' );
        }

        $response = wp_remote_post(
            'https://api.linkedin.com/v2/ugcPosts',
            [
                'headers' => [
                    'Authorization' => "Bearer {$token}",
                    'Content-Type'  => 'application/json',
                    'X-Restli-Protocol-Version' => '2.0.0',
                ],
                'body' => wp_json_encode( [
                    'author'          => "urn:li:person:{$person_id}",
                    'lifecycleState'  => 'PUBLISHED',
                    'specificContent' => [
                        'com.linkedin.ugc.ShareContent' => [
                            'shareCommentary'   => [ 'text' => $post['content'] ],
                            'shareMediaCategory' => 'NONE',
                        ],
                    ],
                    'visibility' => [ 'com.linkedin.ugc.MemberNetworkVisibility' => 'PUBLIC' ],
                ] ),
                'timeout' => 15,
            ]
        );

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        return $data['id'] ?? '';
    }

    private function post_to_twitter( array $post ): string {
        $bearer = $this->plugin->get_settings( 'twitter_bearer_token', '' );
        $oauth  = $this->plugin->get_settings( 'twitter_oauth', [] );

        if ( empty( $bearer ) ) {
            throw new \RuntimeException( 'Twitter/X not configured.' );
        }

        $response = wp_remote_post(
            'https://api.twitter.com/2/tweets',
            [
                'headers' => [
                    'Authorization' => "Bearer {$bearer}",
                    'Content-Type'  => 'application/json',
                ],
                'body'    => wp_json_encode( [ 'text' => mb_substr( $post['content'], 0, 280 ) ] ),
                'timeout' => 15,
            ]
        );

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        return $data['data']['id'] ?? '';
    }

    /**
     * Get next optimal posting time for a platform.
     */
    private function get_optimal_time( string $platform ): string {
        $hours   = self::OPTIMAL_HOURS[ $platform ] ?? [ 10, 14, 18 ];
        $now     = time();
        $offset  = (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );

        foreach ( $hours as $hour ) {
            $candidate = mktime( $hour, 0, 0 ) - $offset;
            if ( $candidate > $now + 300 ) { // At least 5 min in the future.
                return gmdate( 'Y-m-d H:i:s', $candidate );
            }
        }

        // Next day first optimal slot.
        return gmdate( 'Y-m-d H:i:s', mktime( $hours[0], 0, 0, (int) date( 'm' ), (int) date( 'd' ) + 1 ) - $offset );
    }

    /**
     * Get scheduled posts list.
     *
     * @return array<array<string,mixed>>
     */
    public function get_scheduled( int $limit = 20, string $platform = '' ): array {
        global $wpdb;

        $where = $wpdb->prepare( 'WHERE site_id = %d AND status = %s', get_current_blog_id(), 'pending' );
        if ( $platform ) {
            $where .= $wpdb->prepare( ' AND platform = %s', $platform );
        }

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id, platform, content, scheduled_at, post_id FROM {$wpdb->prefix}aibawp_social_posts {$where} ORDER BY scheduled_at ASC LIMIT %d",
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }
}


/**
 * Email Campaign – AI email generation and dispatch.
 */
final class EmailCampaign {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Create an AI-generated email campaign.
     *
     * @param array{goal: string, segment: string, product: string, offer: string, tone: string} $params
     */
    public function create( array $params ): int|\WP_Error {
        $result = $this->plugin->ai()->generate( 'email_campaign', [
            'goal'    => sanitize_text_field( $params['goal']    ?? 'engagement' ),
            'segment' => sanitize_text_field( $params['segment'] ?? 'all subscribers' ),
            'product' => sanitize_text_field( $params['product'] ?? '' ),
            'offer'   => sanitize_text_field( $params['offer']   ?? '' ),
            'tone'    => sanitize_key(        $params['tone']    ?? 'friendly' ),
        ], [ 'max_tokens' => 1200, 'temperature' => 0.7 ] );

        $clean    = preg_replace( '/```json|```/', '', $result );
        $campaign = json_decode( trim( $clean ?? '' ), true );

        if ( ! is_array( $campaign ) || empty( $campaign['subject'] ) ) {
            return new \WP_Error( 'parse_failed', 'Failed to generate campaign content.' );
        }

        global $wpdb;

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_email_campaigns',
            [
                'site_id'      => get_current_blog_id(),
                'name'         => sanitize_text_field( $params['name'] ?? 'AI Campaign ' . date( 'Y-m-d' ) ),
                'subject'      => sanitize_text_field( $campaign['subject'] ),
                'preheader'    => sanitize_text_field( $campaign['preheader'] ?? '' ),
                'html_content' => wp_kses_post( $campaign['html_body'] ?? '' ),
                'status'       => 'draft',
                'segment'      => sanitize_key( $params['segment'] ?? 'all' ),
                'provider'     => sanitize_key( $params['provider'] ?? 'native' ),
                'created_by'   => get_current_user_id(),
            ],
            [ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' ]
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * Generate ad copy for various platforms.
     *
     * @return array<string,mixed>
     */
    public function generate_ad_copy( array $params ): array {
        $result = $this->plugin->ai()->generate( 'ad_copy', [
            'platform' => sanitize_key( $params['platform'] ?? 'google' ),
            'product'  => sanitize_text_field( $params['product'] ?? '' ),
            'benefit'  => sanitize_text_field( $params['benefit'] ?? '' ),
            'audience' => sanitize_text_field( $params['audience'] ?? '' ),
            'offer'    => sanitize_text_field( $params['offer']   ?? '' ),
            'url'      => esc_url_raw( $params['url'] ?? home_url() ),
        ], [ 'max_tokens' => 400, 'temperature' => 0.6 ] );

        $clean = preg_replace( '/```json|```/', '', $result );
        $data  = json_decode( trim( $clean ?? '' ), true );

        return is_array( $data ) ? $data : [ 'raw' => $result ];
    }

    /**
     * Get campaigns list.
     *
     * @return array<array<string,mixed>>
     */
    public function get_campaigns( int $limit = 20, string $status = '' ): array {
        global $wpdb;

        $where = $wpdb->prepare( 'WHERE site_id = %d', get_current_blog_id() );
        if ( $status ) {
            $where .= $wpdb->prepare( ' AND status = %s', $status );
        }

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id, name, subject, status, segment, recipient_count, open_count, click_count, created_at
                FROM {$wpdb->prefix}aibawp_email_campaigns {$where}
                ORDER BY created_at DESC LIMIT %d",
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }
}


/**
 * Lead Scorer – assigns engagement scores to leads.
 */
final class LeadScorer {

    private PluginCore $plugin;

    /** Score weights per event. */
    private const SCORES = [
        'lead_captured'  => 10,
        'order_placed'   => 50,
        'user_login'     => 5,
        'page_view'      => 1,
        'email_open'     => 8,
        'email_click'    => 15,
        'chatbot_message' => 3,
    ];

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    public function on_lead_captured( int $lead_id, array $data ): void {
        $this->add_score( $lead_id, self::SCORES['lead_captured'], 'lead_captured' );
    }

    public function on_order_placed( int $order_id ): void {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }
        $lead_id = $this->find_lead_by_email( $order->get_billing_email() );
        if ( $lead_id ) {
            $this->add_score( $lead_id, self::SCORES['order_placed'], 'order_placed' );
            $this->update_stage( $lead_id, 'customer' );
        }
    }

    public function on_user_login( string $user_login, \WP_User $user ): void {
        $lead_id = $this->find_lead_by_email( $user->user_email );
        if ( $lead_id ) {
            $this->add_score( $lead_id, self::SCORES['user_login'], 'user_login' );
        }
    }

    /**
     * Add points to a lead's score.
     */
    public function add_score( int $lead_id, int $points, string $reason = '' ): void {
        global $wpdb;

        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "UPDATE {$wpdb->prefix}aibawp_leads SET score = score + %d WHERE id = %d AND site_id = %d",
                $points,
                $lead_id,
                get_current_blog_id()
            )
        );

        // Auto-update stage based on score.
        $new_score = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT score FROM {$wpdb->prefix}aibawp_leads WHERE id = %d",
                $lead_id
            )
        );

        $new_stage = match ( true ) {
            $new_score >= 100 => 'hot',
            $new_score >= 50  => 'warm',
            $new_score >= 20  => 'interested',
            default           => 'new',
        };

        $this->update_stage( $lead_id, $new_stage );
    }

    public function update_stage( int $lead_id, string $stage ): void {
        global $wpdb;
        $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_leads',
            [ 'stage' => sanitize_key( $stage ) ],
            [ 'id' => $lead_id ],
            [ '%s' ],
            [ '%d' ]
        );
    }

    private function find_lead_by_email( string $email ): ?int {
        global $wpdb;
        $id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}aibawp_leads WHERE email = %s AND site_id = %d LIMIT 1",
                sanitize_email( $email ),
                get_current_blog_id()
            )
        );
        return $id ? (int) $id : null;
    }

    /**
     * Segment leads by stage.
     *
     * @return array<string, int>  stage => count
     */
    public function get_segments(): array {
        global $wpdb;

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT stage, COUNT(*) AS count FROM {$wpdb->prefix}aibawp_leads WHERE site_id = %d GROUP BY stage",
                get_current_blog_id()
            ),
            ARRAY_A
        ) ?: [];

        $segments = [];
        foreach ( $rows as $row ) {
            $segments[ $row['stage'] ] = (int) $row['count'];
        }
        return $segments;
    }
}
