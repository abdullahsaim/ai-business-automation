<?php
/**
 * License Service – validates license and manages feature flags.
 *
 * @package AIBAWP\Services
 */

declare(strict_types=1);

namespace AIBAWP\Services;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class LicenseService {

    private const LICENSE_API  = 'https://api.aibawp.com/v1/license';
    private const CACHE_TTL    = DAY_IN_SECONDS;
    private const GRACE_PERIOD = 3 * DAY_IN_SECONDS;

    private CacheService $cache;

    public function __construct( CacheService $cache ) {
        $this->cache = $cache;
    }

    /**
     * Get current license status.
     *
     * @return array{
     *   valid: bool,
     *   tier: string,
     *   credits_remaining: int,
     *   credits_total: int,
     *   features: string[],
     *   expires_at: string|null,
     *   site_limit: int
     * }
     */
    public function get_status(): array {
        $key    = 'license_status_' . get_current_blog_id();
        $cached = $this->cache->get( $key );

        if ( null !== $cached ) {
            return $cached;
        }

        $status = $this->fetch_remote_status();
        $this->cache->set( $key, $status, self::CACHE_TTL );

        return $status;
    }

    /**
     * Check if a specific feature is available on current license.
     */
    public function can( string $feature ): bool {
        $status = $this->get_status();

        if ( ! $status['valid'] ) {
            // Free tier features always available.
            return in_array( $feature, $this->get_free_features(), true );
        }

        return in_array( $feature, $status['features'], true );
    }

    /**
     * Get credit balance.
     */
    public function get_credit_balance(): int {
        return $this->get_status()['credits_remaining'] ?? 0;
    }

    /**
     * Deduct credits (records in local ledger).
     */
    public function deduct_credits( int $amount, string $reason = '', int $reference_id = 0 ): bool {
        global $wpdb;

        $balance = $this->get_credit_balance();

        if ( $balance < $amount ) {
            /**
             * Fires when site credit balance is depleted.
             */
            do_action( 'aibawp_credits_depleted', get_current_blog_id() );
            return false;
        }

        $new_balance = $balance - $amount;

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_credits_ledger',
            [
                'site_id'      => get_current_blog_id(),
                'type'         => 'debit',
                'amount'       => $amount,
                'balance_after' => $new_balance,
                'reason'       => sanitize_text_field( $reason ),
                'reference_id' => $reference_id ?: null,
                'created_by'   => get_current_user_id(),
            ],
            [ '%d', '%s', '%d', '%d', '%s', '%d', '%d' ]
        );

        // Update cached balance.
        $status                       = $this->get_status();
        $status['credits_remaining']  = $new_balance;
        $this->cache->set( 'license_status_' . get_current_blog_id(), $status, self::CACHE_TTL );

        return true;
    }

    /**
     * Get license tier.
     */
    public function get_tier(): string {
        return $this->get_status()['tier'] ?? 'free';
    }

    /**
     * Is Pro or higher.
     */
    public function is_pro(): bool {
        return in_array( $this->get_tier(), [ 'starter', 'pro', 'agency', 'enterprise' ], true );
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    private function fetch_remote_status(): array {
        $license_key = get_option( 'aibawp_license_key', '' );

        if ( empty( $license_key ) ) {
            return $this->free_status();
        }

        $response = wp_remote_post( self::LICENSE_API . '/validate', [
            'timeout' => 10,
            'headers' => [ 'Content-Type' => 'application/json' ],
            'body'    => wp_json_encode( [
                'license_key' => $license_key,
                'site_url'    => home_url(),
                'wp_version'  => get_bloginfo( 'version' ),
                'plugin_version' => AIBAWP_VERSION,
            ] ),
        ] );

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            // Grace period: return last known status or free.
            $last = get_option( 'aibawp_last_valid_license', null );
            if ( $last ) {
                $stored_at = (int) ( $last['checked_at'] ?? 0 );
                if ( time() - $stored_at < self::GRACE_PERIOD ) {
                    return $last;
                }
            }
            return $this->free_status();
        }

        $body   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = [
            'valid'             => (bool) ( $body['valid'] ?? false ),
            'tier'              => sanitize_key( $body['tier'] ?? 'free' ),
            'credits_remaining' => absint( $body['credits_remaining'] ?? 0 ),
            'credits_total'     => absint( $body['credits_total'] ?? 0 ),
            'features'          => array_map( 'sanitize_key', (array) ( $body['features'] ?? [] ) ),
            'expires_at'        => sanitize_text_field( $body['expires_at'] ?? '' ) ?: null,
            'site_limit'        => absint( $body['site_limit'] ?? 1 ),
            'checked_at'        => time(),
        ];

        update_option( 'aibawp_last_valid_license', $status );

        return $status;
    }

    private function free_status(): array {
        return [
            'valid'             => false,
            'tier'              => 'free',
            'credits_remaining' => 500,
            'credits_total'     => 500,
            'features'          => $this->get_free_features(),
            'expires_at'        => null,
            'site_limit'        => 1,
            'checked_at'        => time(),
        ];
    }

    /** @return string[] */
    private function get_free_features(): array {
        return [
            'content_ai_basic',
            'seo_basic',
            'chatbot_basic',
            'analytics_basic',
            'automation_basic',
        ];
    }
}
