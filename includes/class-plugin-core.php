<?php
/**
 * Plugin Core – bootstraps all modules and services.
 *
 * @package AIBAWP\Includes
 */

declare(strict_types=1);

namespace AIBAWP\Includes;

use AIBAWP\Admin\AdminMenu;
use AIBAWP\Api\ApiRouter;
use AIBAWP\Modules\ContentAI\ContentAIModule;
use AIBAWP\Modules\Seo\SeoModule;
use AIBAWP\Modules\Chatbot\ChatbotModule;
use AIBAWP\Modules\WoocommerceAi\WoocommerceAiModule;
use AIBAWP\Modules\Automation\AutomationModule;
use AIBAWP\Modules\Marketing\MarketingModule;
use AIBAWP\Modules\Analytics\AnalyticsModule;
use AIBAWP\Services\CacheService;
use AIBAWP\Services\QueueService;
use AIBAWP\Services\EncryptionService;
use AIBAWP\Services\LicenseService;
use AIBAWP\Services\Ai\AiService;
use AIBAWP\Integrations\WoocommerceIntegration;
use AIBAWP\Integrations\YoastIntegration;
use AIBAWP\Integrations\RankmathIntegration;
use AIBAWP\Integrations\ElementorIntegration;
use AIBAWP\Integrations\ContactForm7Integration;
use AIBAWP\Includes\LicenseManager;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class PluginCore {

    private static ?PluginCore $instance = null;

    /** @var array<string, object> */
    private array $services = [];

    /** @var array<string, object> */
    private array $modules = [];

    private function __construct() {
        $this->load_dependencies();
        $this->define_hooks();
        $this->init_modules();
    }

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    // ── Boot ─────────────────────────────────────────────────────────────────

    private function load_dependencies(): void {
        require_once AIBAWP_PLUGIN_DIR . 'config/class-config.php';
        require_once AIBAWP_PLUGIN_DIR . 'includes/class-activator.php';
        require_once AIBAWP_PLUGIN_DIR . 'includes/class-deactivator.php';
        require_once AIBAWP_PLUGIN_DIR . 'includes/class-loader.php';
        require_once AIBAWP_PLUGIN_DIR . 'includes/class-license-manager.php';
        require_once AIBAWP_PLUGIN_DIR . 'includes/class-helper.php';
        require_once AIBAWP_PLUGIN_DIR . 'services/class-encryption-service.php';
        require_once AIBAWP_PLUGIN_DIR . 'services/class-cache-service.php';
        require_once AIBAWP_PLUGIN_DIR . 'services/class-queue-service.php';
        require_once AIBAWP_PLUGIN_DIR . 'services/class-license-service.php';
        require_once AIBAWP_PLUGIN_DIR . 'services/ai/interface-ai-provider.php';
        require_once AIBAWP_PLUGIN_DIR . 'services/ai/class-openai-adapter.php';
        require_once AIBAWP_PLUGIN_DIR . 'services/ai/class-anthropic-adapter.php';
        require_once AIBAWP_PLUGIN_DIR . 'services/ai/class-local-llm-adapter.php';
        require_once AIBAWP_PLUGIN_DIR . 'services/ai/class-ai-service.php';
        require_once AIBAWP_PLUGIN_DIR . 'database/class-db-manager.php';
        require_once AIBAWP_PLUGIN_DIR . 'admin/class-admin-menu.php';
        require_once AIBAWP_PLUGIN_DIR . 'admin/class-admin-settings.php';
        require_once AIBAWP_PLUGIN_DIR . 'admin/class-admin-dashboard.php';
        require_once AIBAWP_PLUGIN_DIR . 'admin/class-admin-ajax.php';
        require_once AIBAWP_PLUGIN_DIR . 'api/class-api-router.php';
        require_once AIBAWP_PLUGIN_DIR . 'api/middleware/class-auth-middleware.php';
        require_once AIBAWP_PLUGIN_DIR . 'api/middleware/class-rate-limit-middleware.php';

        // Module base.
        require_once AIBAWP_PLUGIN_DIR . 'includes/class-base-module.php';

        // Controllers.
        foreach ( glob( AIBAWP_PLUGIN_DIR . 'api/controllers/*.php' ) ?: [] as $file ) {
            require_once $file;
        }

        // Modules.
        foreach ( [
            'modules/content-ai/class-content-ai-module.php',
            'modules/content-ai/class-blog-generator.php',
            'modules/content-ai/class-product-description.php',
            'modules/content-ai/class-content-rewriter.php',
            'modules/content-ai/class-image-generator.php',
            'modules/content-ai/class-internal-linker.php',
            'modules/seo/class-seo-module.php',
            'modules/seo/class-onpage-analyzer.php',
            'modules/seo/class-keyword-engine.php',
            'modules/seo/class-meta-generator.php',
            'modules/seo/class-schema-builder.php',
            'modules/chatbot/class-chatbot-module.php',
            'modules/chatbot/class-conversation-manager.php',
            'modules/chatbot/class-training-manager.php',
            'modules/chatbot/class-lead-capture.php',
            'modules/woocommerce-ai/class-woocommerce-ai-module.php',
            'modules/woocommerce-ai/class-product-enhancer.php',
            'modules/woocommerce-ai/class-review-responder.php',
            'modules/woocommerce-ai/class-upsell-engine.php',
            'modules/woocommerce-ai/class-cart-recovery.php',
            'modules/automation/class-automation-module.php',
            'modules/automation/class-workflow-engine.php',
            'modules/automation/class-trigger-registry.php',
            'modules/automation/class-action-registry.php',
            'modules/automation/class-workflow-runner.php',
            'modules/marketing/class-marketing-module.php',
            'modules/marketing/class-social-scheduler.php',
            'modules/marketing/class-email-campaign.php',
            'modules/marketing/class-lead-scorer.php',
            'modules/analytics/class-analytics-module.php',
            'modules/analytics/class-insights-engine.php',
            'modules/analytics/class-forecasting.php',
            'integrations/class-woocommerce-integration.php',
            'integrations/class-yoast-integration.php',
            'integrations/class-rankmath-integration.php',
            'integrations/class-elementor-integration.php',
            'integrations/class-contact-form-7-integration.php',
        ] as $file ) {
            $path = AIBAWP_PLUGIN_DIR . $file;
            if ( file_exists( $path ) ) {
                require_once $path;
            }
        }
    }

    private function define_hooks(): void {
        add_action( 'init',          [ $this, 'init' ] );
        add_action( 'admin_init',    [ $this, 'admin_init' ] );
        add_action( 'wp_loaded',     [ $this, 'wp_loaded' ] );
        add_action( 'switch_blog',   [ $this, 'switch_blog' ] );

        // i18n.
        add_action( 'plugins_loaded', [ $this, 'load_textdomain' ], 1 );

        // Admin UI.
        ( new AdminMenu( $this ) )->register();
        ( new \AIBAWP\Admin\AdminAjax( $this ) )->register();

        // REST API.
        add_action( 'rest_api_init', [ new ApiRouter( $this ), 'register_routes' ] );

        // Third-party integrations.
        ( new WoocommerceIntegration() )->register();
        ( new YoastIntegration() )->register();
        ( new RankmathIntegration() )->register();
        ( new ElementorIntegration() )->register();
        ( new ContactForm7Integration() )->register();

        // Admin notices for license status.
        LicenseManager::register_notices();

        // Wire background queue action hooks.
        $this->register_queue_hooks();
    }

    /**
     * Register all Action Scheduler / WP Cron action hooks.
     */
    private function register_queue_hooks(): void {
        // Content module.
        add_action( 'aibawp_index_post', function ( int $post_id ) {
            $module = $this->module( 'chatbot' );
            if ( $module ) {
                $module->training_manager()->index_post( $post_id );
            }
        } );

        add_action( 'aibawp_respond_review', function ( int $comment_id ) {
            $module = $this->module( 'woocommerce_ai' );
            if ( $module ) {
                $module->reviewer()->generate_response( $comment_id, false );
            }
        } );

        add_action( 'aibawp_rebuild_link_index', function ( int $post_id ) {
            // Trigger SEO analysis which will also rebuild link suggestions cache.
            $module = $this->module( 'seo' );
            if ( $module ) {
                try {
                    $module->analyze_post( $post_id );
                } catch ( \Throwable $e ) {
                    // Silently handle — post may not be published yet.
                }
            }
        } );

        // Daily cleanup.
        add_action( 'aibawp_daily_cleanup', function () {
            $analytics = $this->module( 'analytics' );
            if ( $analytics ) {
                $analytics->cleanup_old_events();
            }
        } );

        // Hourly analytics sync.
        add_action( 'aibawp_sync_analytics', function () {
            $analytics = $this->module( 'analytics' );
            if ( $analytics ) {
                $analytics->insights()->sync();
            }
        } );
    }

    private function init_modules(): void {
        $this->services['encryption'] = new EncryptionService();
        $this->services['cache']      = new CacheService();
        $this->services['queue']      = new QueueService();
        $this->services['license']    = new LicenseService( $this->services['cache'] );
        $this->services['ai']         = new AiService(
            $this->services['encryption'],
            $this->services['cache']
        );

        $settings = $this->get_settings();

        // Core modules – always loaded.
        $this->modules['content_ai'] = new ContentAIModule( $this );
        $this->modules['seo']        = new SeoModule( $this );
        $this->modules['chatbot']    = new ChatbotModule( $this );
        $this->modules['automation'] = new AutomationModule( $this );
        $this->modules['analytics']  = new AnalyticsModule( $this );

        // Optional modules.
        if ( $this->is_module_enabled( 'woocommerce_ai' ) && $this->is_woocommerce_active() ) {
            $this->modules['woocommerce_ai'] = new WoocommerceAiModule( $this );
        }

        if ( $this->is_module_enabled( 'marketing' ) ) {
            $this->modules['marketing'] = new MarketingModule( $this );
        }

        // Register all module hooks.
        foreach ( $this->modules as $module ) {
            $module->register();
        }
    }

    // ── WordPress Hooks ──────────────────────────────────────────────────────

    public function init(): void {
        // Register custom REST routes are handled by ApiRouter via rest_api_init.
        do_action( 'aibawp_init', $this );
    }

    public function admin_init(): void {
        do_action( 'aibawp_admin_init', $this );
    }

    public function wp_loaded(): void {
        // Late integration setup after all plugins have loaded.
        do_action( 'aibawp_loaded', $this );
    }

    public function switch_blog( int $new_blog_id ): void {
        // Flush site-specific caches when blog switches (multisite).
        $this->services['cache']->flush_site_cache( $new_blog_id );
    }

    public function load_textdomain(): void {
        load_plugin_textdomain(
            'ai-business-automation',
            false,
            dirname( AIBAWP_PLUGIN_BASE ) . '/languages'
        );
    }

    // ── Service & Module Accessors ────────────────────────────────────────────

    public function service( string $name ): ?object {
        return $this->services[ $name ] ?? null;
    }

    public function module( string $name ): ?object {
        return $this->modules[ $name ] ?? null;
    }

    public function ai(): AiService {
        return $this->services['ai'];
    }

    public function cache(): CacheService {
        return $this->services['cache'];
    }

    public function queue(): QueueService {
        return $this->services['queue'];
    }

    public function license(): LicenseService {
        return $this->services['license'];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    public function get_settings( string $key = '', mixed $default = null ): mixed {
        $settings = get_option( 'aibawp_settings', [] );
        if ( $key ) {
            return $settings[ $key ] ?? $default;
        }
        return $settings;
    }

    public function update_settings( array $data ): bool {
        $current = $this->get_settings();
        return update_option( 'aibawp_settings', array_merge( $current, $data ) );
    }

    public function is_module_enabled( string $module ): bool {
        return (bool) $this->get_settings( "module_{$module}_enabled", true );
    }

    public function is_woocommerce_active(): bool {
        return class_exists( 'WooCommerce' );
    }

    public function get_site_id(): int {
        return is_multisite() ? get_current_blog_id() : 1;
    }
}
