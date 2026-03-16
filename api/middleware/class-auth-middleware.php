<?php
/**
 * Auth Middleware – permission callbacks for REST endpoints.
 *
 * @package AIBAWP\Api\Middleware
 */

declare(strict_types=1);

namespace AIBAWP\Api\Middleware;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class AuthMiddleware {

    public function require_admin( \WP_REST_Request $request ): bool|\WP_Error {
        if ( ! is_user_logged_in() ) {
            return new \WP_Error( 'rest_not_logged_in', __( 'You must be logged in.', 'ai-business-automation' ), [ 'status' => 401 ] );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return new \WP_Error( 'rest_forbidden', __( 'Insufficient permissions.', 'ai-business-automation' ), [ 'status' => 403 ] );
        }
        return true;
    }

    public function require_editor( \WP_REST_Request $request ): bool|\WP_Error {
        if ( ! is_user_logged_in() ) {
            return new \WP_Error( 'rest_not_logged_in', __( 'You must be logged in.', 'ai-business-automation' ), [ 'status' => 401 ] );
        }
        if ( ! current_user_can( 'edit_posts' ) ) {
            return new \WP_Error( 'rest_forbidden', __( 'Insufficient permissions.', 'ai-business-automation' ), [ 'status' => 403 ] );
        }
        return true;
    }

    public function require_shop_manager( \WP_REST_Request $request ): bool|\WP_Error {
        if ( ! is_user_logged_in() ) {
            return new \WP_Error( 'rest_not_logged_in', __( 'You must be logged in.', 'ai-business-automation' ), [ 'status' => 401 ] );
        }
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            return new \WP_Error( 'rest_forbidden', __( 'Insufficient permissions.', 'ai-business-automation' ), [ 'status' => 403 ] );
        }
        return true;
    }
}
