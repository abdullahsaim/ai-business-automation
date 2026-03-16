<?php
/**
 * API Router – registers all REST API endpoints.
 *
 * @package AIBAWP\Api
 */

declare(strict_types=1);

namespace AIBAWP\Api;

use AIBAWP\Includes\PluginCore;
use AIBAWP\Api\Controllers\ContentController;
use AIBAWP\Api\Controllers\SeoController;
use AIBAWP\Api\Controllers\ChatbotController;
use AIBAWP\Api\Controllers\WorkflowController;
use AIBAWP\Api\Controllers\AnalyticsController;
use AIBAWP\Api\Controllers\WooController;
use AIBAWP\Api\Controllers\MarketingController;
use AIBAWP\Api\Controllers\SettingsController;
use AIBAWP\Api\Middleware\AuthMiddleware;
use AIBAWP\Api\Middleware\RateLimitMiddleware;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class ApiRouter {

    private const NAMESPACE = 'aibawp/v1';

    private PluginCore       $plugin;
    private AuthMiddleware   $auth;
    private RateLimitMiddleware $rate_limit;

    public function __construct( PluginCore $plugin ) {
        $this->plugin     = $plugin;
        $this->auth       = new AuthMiddleware();
        $this->rate_limit = new RateLimitMiddleware( $plugin );
    }

    public function register_routes(): void {
        $controllers = [
            new ContentController( $this->plugin ),
            new SeoController( $this->plugin ),
            new ChatbotController( $this->plugin ),
            new WorkflowController( $this->plugin ),
            new AnalyticsController( $this->plugin ),
            new WooController( $this->plugin ),
            new MarketingController( $this->plugin ),
            new SettingsController( $this->plugin ),
        ];

        foreach ( $controllers as $controller ) {
            $controller->register_routes( self::NAMESPACE );
        }
    }

    /** @return callable[] */
    public function admin_permission(): array {
        return [ [ $this->auth, 'require_admin' ] ];
    }

    /** @return callable[] */
    public function editor_permission(): array {
        return [ [ $this->auth, 'require_editor' ] ];
    }

    /** @return callable[] */
    public function public_permission(): array {
        return [ [ $this->rate_limit, 'check' ], '__return_true' ];
    }
}
