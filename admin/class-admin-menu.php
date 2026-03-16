<?php
/**
 * Admin Menu – registers all WordPress admin pages.
 *
 * @package AIBAWP\Admin
 */

declare(strict_types=1);

namespace AIBAWP\Admin;

use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class AdminMenu {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    public function register(): void {
        add_action( 'admin_menu',             [ $this, 'add_menus' ] );
        add_action( 'admin_enqueue_scripts',  [ $this, 'enqueue_assets' ] );
        add_action( 'admin_bar_menu',         [ $this, 'add_admin_bar_item' ], 100 );
        add_filter( 'plugin_action_links_' . AIBAWP_PLUGIN_BASE, [ $this, 'plugin_action_links' ] );
    }

    public function add_menus(): void {
        // Top-level menu.
        add_menu_page(
            __( 'AI Business Automation', 'ai-business-automation' ),
            __( 'AI Automation', 'ai-business-automation' ),
            'edit_posts',
            'aibawp',
            [ $this, 'render_dashboard' ],
            $this->get_menu_icon(),
            25
        );

        // Sub-menus (all render the React SPA – page param controls which tab loads).
        $submenus = [
            [ 'aibawp',              __( 'Dashboard',       'ai-business-automation' ), __( 'Dashboard',       'ai-business-automation' ), 'edit_posts' ],
            [ 'aibawp-content',      __( 'Content AI',      'ai-business-automation' ), __( 'Content AI',      'ai-business-automation' ), 'edit_posts' ],
            [ 'aibawp-seo',          __( 'SEO Tools',       'ai-business-automation' ), __( 'SEO Tools',       'ai-business-automation' ), 'edit_posts' ],
            [ 'aibawp-chatbot',      __( 'AI Chatbot',      'ai-business-automation' ), __( 'AI Chatbot',      'ai-business-automation' ), 'edit_posts' ],
            [ 'aibawp-woocommerce',  __( 'WooCommerce AI',  'ai-business-automation' ), __( 'WooCommerce AI',  'ai-business-automation' ), 'manage_woocommerce' ],
            [ 'aibawp-automation',   __( 'Automations',     'ai-business-automation' ), __( 'Automations',     'ai-business-automation' ), 'manage_options' ],
            [ 'aibawp-marketing',    __( 'Marketing',       'ai-business-automation' ), __( 'Marketing',       'ai-business-automation' ), 'edit_posts' ],
            [ 'aibawp-analytics',    __( 'Analytics',       'ai-business-automation' ), __( 'Analytics',       'ai-business-automation' ), 'edit_posts' ],
            [ 'aibawp-settings',     __( 'Settings',        'ai-business-automation' ), __( 'Settings',        'ai-business-automation' ), 'manage_options' ],
        ];

        foreach ( $submenus as $sm ) {
            add_submenu_page( 'aibawp', $sm[1], $sm[2], $sm[3], $sm[0], [ $this, 'render_spa_page' ] );
        }
    }

    public function render_dashboard(): void {
        $this->render_spa_page();
    }

    /**
     * All admin pages render the React SPA container.
     * The SPA reads window.location.hash or a query param to show the right view.
     */
    public function render_spa_page(): void {
        $page   = sanitize_key( $_GET['page'] ?? 'aibawp' );
        $tab    = str_replace( 'aibawp-', '', $page );
        $tab    = $tab === 'aibawp' ? 'dashboard' : $tab;
        ?>
        <div id="aibawp-root"
             data-page="<?php echo esc_attr( $tab ); ?>"
             data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
             data-api-base="<?php echo esc_url( rest_url( 'aibawp/v1/' ) ); ?>"
             data-admin-url="<?php echo esc_url( admin_url() ); ?>"
             data-site-url="<?php echo esc_url( home_url() ); ?>"
             data-plugin-url="<?php echo esc_url( AIBAWP_PLUGIN_URL ); ?>"
             data-version="<?php echo esc_attr( AIBAWP_VERSION ); ?>"
             style="margin-top:-20px;">
            <div class="aibawp-loading-screen">
                <div class="aibawp-spinner"></div>
                <p><?php esc_html_e( 'Loading AI Business Automation...', 'ai-business-automation' ); ?></p>
            </div>
        </div>
        <?php
    }

    public function enqueue_assets( string $hook ): void {
        // Only load on our admin pages.
        if ( strpos( $hook, 'aibawp' ) === false ) {
            return;
        }

        // Main React app bundle.
        wp_enqueue_style(
            'aibawp-admin',
            AIBAWP_PLUGIN_URL . 'assets/css/admin.css',
            [],
            AIBAWP_VERSION
        );

        wp_enqueue_script(
            'aibawp-admin',
            AIBAWP_PLUGIN_URL . 'assets/js/admin.js',
            [ 'wp-element', 'wp-api-fetch', 'wp-i18n' ],
            AIBAWP_VERSION,
            true
        );

        // License and plan info for gating UI.
        $license_status = $this->plugin->license()->get_status();

        wp_localize_script( 'aibawp-admin', 'aibawpConfig', [
            'nonce'      => wp_create_nonce( 'wp_rest' ),
            'ajaxNonce'  => wp_create_nonce( 'aibawp_nonce' ),
            'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
            'apiBase'    => rest_url( 'aibawp/v1/' ),
            'adminUrl'   => admin_url(),
            'siteUrl'    => home_url(),
            'pluginUrl'  => AIBAWP_PLUGIN_URL,
            'version'    => AIBAWP_VERSION,
            'license'    => [
                'tier'             => $license_status['tier'],
                'valid'            => $license_status['valid'],
                'credits'          => $license_status['credits_remaining'],
                'creditsTotal'     => $license_status['credits_total'],
            ],
            'modules'    => [
                'contentAi'    => $this->plugin->is_module_enabled( 'content_ai' ),
                'seo'          => $this->plugin->is_module_enabled( 'seo' ),
                'chatbot'      => $this->plugin->is_module_enabled( 'chatbot' ),
                'woocommerceAi' => $this->plugin->is_module_enabled( 'woocommerce_ai' ) && $this->plugin->is_woocommerce_active(),
                'automation'   => $this->plugin->is_module_enabled( 'automation' ),
                'marketing'    => $this->plugin->is_module_enabled( 'marketing' ),
                'analytics'    => $this->plugin->is_module_enabled( 'analytics' ),
            ],
            'i18n'       => [
                'loading'       => __( 'Loading...', 'ai-business-automation' ),
                'error'         => __( 'An error occurred.', 'ai-business-automation' ),
                'saved'         => __( 'Settings saved.', 'ai-business-automation' ),
                'generating'    => __( 'Generating with AI...', 'ai-business-automation' ),
                'upgradeNeeded' => __( 'Upgrade to Pro to unlock this feature.', 'ai-business-automation' ),
            ],
        ] );

        // Translations for JS.
        wp_set_script_translations( 'aibawp-admin', 'ai-business-automation', AIBAWP_PLUGIN_DIR . 'languages' );
    }

    public function add_admin_bar_item( \WP_Admin_Bar $bar ): void {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return;
        }

        $credits = $this->plugin->license()->get_credit_balance();

        $bar->add_node( [
            'id'    => 'aibawp',
            'title' => '⚡ AI Auto | ' . number_format( $credits ) . ' credits',
            'href'  => admin_url( 'admin.php?page=aibawp' ),
            'meta'  => [ 'title' => __( 'AI Business Automation', 'ai-business-automation' ) ],
        ] );

        $bar->add_node( [
            'parent' => 'aibawp',
            'id'     => 'aibawp-content',
            'title'  => __( 'Generate Content', 'ai-business-automation' ),
            'href'   => admin_url( 'admin.php?page=aibawp-content' ),
        ] );

        $bar->add_node( [
            'parent' => 'aibawp',
            'id'     => 'aibawp-seo-current',
            'title'  => __( 'Analyze This Page', 'ai-business-automation' ),
            'href'   => '#aibawp-analyze',
            'meta'   => [ 'onclick' => 'return false;', 'id' => 'aibawp-analyze-bar-btn' ],
        ] );
    }

    public function plugin_action_links( array $links ): array {
        $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=aibawp-settings' ) ) . '">' . __( 'Settings', 'ai-business-automation' ) . '</a>';
        $upgrade_link  = '<a href="https://aibawp.com/pricing" target="_blank" style="color:#1A56DB;font-weight:600">' . __( 'Upgrade', 'ai-business-automation' ) . '</a>';

        array_unshift( $links, $settings_link );

        if ( ! $this->plugin->license()->is_pro() ) {
            array_unshift( $links, $upgrade_link );
        }

        return $links;
    }

    private function get_menu_icon(): string {
        // Inline SVG as base64 data URI.
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none"><path d="M10 2L3 7v6l7 5 7-5V7l-7-5z" stroke="#a7aaad" stroke-width="1.5" fill="none"/><circle cx="10" cy="10" r="2.5" fill="#a7aaad"/><path d="M10 4v3M10 13v3M4 10h3M13 10h3" stroke="#a7aaad" stroke-width="1.5"/></svg>';
        return 'data:image/svg+xml;base64,' . base64_encode( $svg );
    }
}
