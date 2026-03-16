<?php
/**
 * Rate Limit Middleware.
 *
 * @package AIBAWP\Api\Middleware
 */

declare(strict_types=1);

namespace AIBAWP\Api\Middleware;

use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class RateLimitMiddleware {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    public function check( \WP_REST_Request $request ): bool|\WP_Error {
        $ip  = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $key = 'api_' . md5( $ip . $request->get_route() );

        if ( ! $this->plugin->cache()->check_rate_limit( $key, 60, MINUTE_IN_SECONDS ) ) {
            return new \WP_Error(
                'rate_limited',
                __( 'Too many requests. Please slow down.', 'ai-business-automation' ),
                [ 'status' => 429 ]
            );
        }

        return true;
    }
}
