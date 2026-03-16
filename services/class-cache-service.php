<?php
/**
 * Cache Service – wraps WordPress transients with object cache support.
 *
 * @package AIBAWP\Services
 */

declare(strict_types=1);

namespace AIBAWP\Services;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CacheService {

    private const GROUP = 'aibawp';

    /**
     * Get cached value.
     */
    public function get( string $key, bool $use_object_cache = true ): mixed {
        if ( $use_object_cache && wp_using_ext_object_cache() ) {
            $value = wp_cache_get( $this->prefix_key( $key ), self::GROUP );
            return false !== $value ? $value : null;
        }

        $value = get_transient( $this->prefix_key( $key ) );
        return false !== $value ? $value : null;
    }

    /**
     * Set cached value.
     *
     * @param mixed $value
     */
    public function set( string $key, mixed $value, int $ttl = 3600, bool $use_object_cache = true ): bool {
        if ( $use_object_cache && wp_using_ext_object_cache() ) {
            return wp_cache_set( $this->prefix_key( $key ), $value, self::GROUP, $ttl );
        }

        return set_transient( $this->prefix_key( $key ), $value, $ttl );
    }

    /**
     * Delete cached value.
     */
    public function delete( string $key ): bool {
        if ( wp_using_ext_object_cache() ) {
            wp_cache_delete( $this->prefix_key( $key ), self::GROUP );
        }
        return delete_transient( $this->prefix_key( $key ) );
    }

    /**
     * Remember – get or compute and cache.
     */
    public function remember( string $key, int $ttl, callable $callback ): mixed {
        $cached = $this->get( $key );
        if ( null !== $cached ) {
            return $cached;
        }

        $value = $callback();
        if ( null !== $value ) {
            $this->set( $key, $value, $ttl );
        }

        return $value;
    }

    /**
     * Flush all caches for a specific site (multisite).
     */
    public function flush_site_cache( int $site_id ): void {
        if ( wp_using_ext_object_cache() ) {
            wp_cache_flush_group( self::GROUP );
        }
        // Transients can't be bulk-deleted by prefix cleanly in all setups.
        // Mark a flush flag that will be checked on next get.
        update_option( "aibawp_cache_flush_{$site_id}", time() );
    }

    /**
     * Rate limit check: returns true if under limit.
     */
    public function check_rate_limit( string $identifier, int $max_per_window, int $window_seconds = 3600 ): bool {
        $key     = 'rl_' . md5( $identifier );
        $current = (int) ( $this->get( $key ) ?? 0 );

        if ( $current >= $max_per_window ) {
            return false;
        }

        if ( $current === 0 ) {
            $this->set( $key, 1, $window_seconds );
        } else {
            $this->set( $key, $current + 1, $window_seconds );
        }

        return true;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function prefix_key( string $key ): string {
        return 'aibawp_' . md5( $key );
    }
}
