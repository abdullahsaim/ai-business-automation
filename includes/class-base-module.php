<?php
/**
 * Base Module – all feature modules extend this.
 *
 * @package AIBAWP\Includes
 */

declare(strict_types=1);

namespace AIBAWP\Includes;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

abstract class BaseModule {

    protected PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Register all WordPress hooks for this module.
     */
    abstract public function register(): void;

    /**
     * Module slug used in settings and capability checks.
     */
    abstract public function get_slug(): string;

    /**
     * Check if user has permission for this module.
     */
    protected function current_user_can( string $cap = 'edit_posts' ): bool {
        return current_user_can( $cap );
    }

    /**
     * Shortcut to plugin AI service.
     */
    protected function ai(): \AIBAWP\Services\Ai\AiService {
        return $this->plugin->ai();
    }

    /**
     * Shortcut to cache service.
     */
    protected function cache(): \AIBAWP\Services\CacheService {
        return $this->plugin->cache();
    }

    /**
     * Shortcut to queue service.
     */
    protected function queue(): \AIBAWP\Services\QueueService {
        return $this->plugin->queue();
    }

    /**
     * Log a message for this module.
     */
    protected function log( string $message, string $level = 'info', array $context = [] ): void {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( sprintf( '[AIBAWP][%s][%s] %s %s',
                strtoupper( $level ),
                $this->get_slug(),
                $message,
                ! empty( $context ) ? wp_json_encode( $context ) : ''
            ) );
        }
    }

    /**
     * Sanitize and validate request data.
     *
     * @param array<string,mixed> $data
     * @param array<string,string> $rules  key => type (string|int|bool|email|url|array)
     * @return array<string,mixed>
     */
    protected function validate_input( array $data, array $rules ): array {
        $clean = [];
        foreach ( $rules as $key => $type ) {
            if ( ! array_key_exists( $key, $data ) ) {
                continue;
            }
            $clean[ $key ] = match ( $type ) {
                'int'    => absint( $data[ $key ] ),
                'bool'   => (bool) $data[ $key ],
                'email'  => sanitize_email( $data[ $key ] ),
                'url'    => esc_url_raw( $data[ $key ] ),
                'array'  => is_array( $data[ $key ] ) ? array_map( 'sanitize_text_field', $data[ $key ] ) : [],
                'html'   => wp_kses_post( $data[ $key ] ),
                'key'    => sanitize_key( $data[ $key ] ),
                default  => sanitize_text_field( $data[ $key ] ),
            };
        }
        return $clean;
    }
}
