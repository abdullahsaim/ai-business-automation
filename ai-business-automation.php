<?php
/**
 * Plugin Name:       AI Business Automation for WordPress
 * Plugin URI:        https://aibawp.com
 * Description:       AI-powered automation for marketing, SEO, customer support, content creation, and e-commerce. Your intelligent business co-pilot inside WordPress.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            AIBAWP Team
 * Author URI:        https://aibawp.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ai-business-automation
 * Domain Path:       /languages
 * Network:           true
 *
 * @package AIBAWP
 */

declare(strict_types=1);

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ── Plugin Constants ────────────────────────────────────────────────────────

define( 'AIBAWP_VERSION',     '1.0.0' );
define( 'AIBAWP_DB_VERSION',  '1.0.0' );
define( 'AIBAWP_PLUGIN_FILE', __FILE__ );
define( 'AIBAWP_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'AIBAWP_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'AIBAWP_PLUGIN_BASE', plugin_basename( __FILE__ ) );
define( 'AIBAWP_MIN_PHP',     '8.1' );
define( 'AIBAWP_MIN_WP',      '6.4' );

// ── Requirement Checks ──────────────────────────────────────────────────────

if ( version_compare( PHP_VERSION, AIBAWP_MIN_PHP, '<' ) ) {
    add_action( 'admin_notices', function () {
        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html( sprintf(
                /* translators: 1: required PHP version, 2: current PHP version */
                __( 'AI Business Automation requires PHP %1$s or higher. You are running PHP %2$s.', 'ai-business-automation' ),
                AIBAWP_MIN_PHP,
                PHP_VERSION
            ) )
        );
    } );
    return;
}

// ── Autoloader ──────────────────────────────────────────────────────────────

spl_autoload_register( function ( string $class ): void {
    $prefix   = 'AIBAWP\\';
    $base_dir = AIBAWP_PLUGIN_DIR;

    if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
        return;
    }

    $relative_class = substr( $class, strlen( $prefix ) );
    $parts          = explode( '\\', $relative_class );

    // Convert namespace to file path:
    // AIBAWP\Modules\ContentAI\BlogGenerator → modules/content-ai/class-blog-generator.php
    $file = $base_dir . aibawp_namespace_to_path( $parts );

    if ( file_exists( $file ) ) {
        require $file;
    }
} );

/**
 * Convert PSR-4 namespace parts to WordPress-style file path.
 *
 * @param string[] $parts
 */
function aibawp_namespace_to_path( array $parts ): string {
    $map = [
        'Modules'      => 'modules',
        'Admin'        => 'admin',
        'Api'          => 'api',
        'Services'     => 'services',
        'Database'     => 'database',
        'Integrations' => 'integrations',
        'Includes'     => 'includes',
        'Config'       => 'config',
    ];

    $top = array_shift( $parts );
    $dir = $map[ $top ] ?? strtolower( $top );

    // Sub-namespace CamelCase → kebab-case directory
    $sub_dirs = [];
    $filename  = '';

    if ( count( $parts ) === 1 ) {
        $filename = 'class-' . aibawp_camel_to_kebab( $parts[0] ) . '.php';
    } else {
        $last      = array_pop( $parts );
        $filename  = 'class-' . aibawp_camel_to_kebab( $last ) . '.php';
        $sub_dirs  = array_map( 'aibawp_camel_to_kebab', $parts );
    }

    $path_parts = array_merge( [ $dir ], $sub_dirs, [ $filename ] );
    return implode( DIRECTORY_SEPARATOR, $path_parts );
}

/**
 * Convert CamelCase to kebab-case.
 */
function aibawp_camel_to_kebab( string $input ): string {
    return strtolower( (string) preg_replace( '/[A-Z]/', '-$0', lcfirst( $input ) ) );
}

// ── Composer Autoloader (if available) ──────────────────────────────────────

$composer_autoload = AIBAWP_PLUGIN_DIR . 'vendor/autoload.php';
if ( file_exists( $composer_autoload ) ) {
    require_once $composer_autoload;
}

// ── Bootstrap ───────────────────────────────────────────────────────────────

require_once AIBAWP_PLUGIN_DIR . 'includes/class-plugin-core.php';

/**
 * Returns the main plugin instance.
 */
function aibawp(): \AIBAWP\Includes\PluginCore {
    return \AIBAWP\Includes\PluginCore::instance();
}

// Activation / Deactivation hooks must be called before plugins_loaded.
register_activation_hook( AIBAWP_PLUGIN_FILE,   [ 'AIBAWP\\Includes\\Activator',   'activate'   ] );
register_deactivation_hook( AIBAWP_PLUGIN_FILE, [ 'AIBAWP\\Includes\\Deactivator', 'deactivate' ] );

add_action( 'plugins_loaded', 'aibawp', 10 );
