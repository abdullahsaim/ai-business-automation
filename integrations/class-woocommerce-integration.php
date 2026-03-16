<?php
/**
 * WooCommerce Integration – hooks into WC lifecycle events.
 *
 * @package AIBAWP\Integrations
 */

declare(strict_types=1);

namespace AIBAWP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class WoocommerceIntegration {

    public function register(): void {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        // Enqueue plugin config on product pages too (needed by meta box JS).
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_product_assets' ] );

        // Add AI meta box on product edit screen.
        add_action( 'add_meta_boxes', [ $this, 'add_product_meta_box' ] );

        // Add AI column to products list.
        add_filter( 'manage_product_posts_columns',       [ $this, 'add_ai_column' ] );
        add_action( 'manage_product_posts_custom_column', [ $this, 'render_ai_column' ], 10, 2 );

        // Bulk action: generate descriptions.
        add_filter( 'bulk_actions-edit-product',          [ $this, 'add_bulk_action' ] );
        add_filter( 'handle_bulk_actions-edit-product',   [ $this, 'handle_bulk_action' ], 10, 3 );
    }

    public function enqueue_product_assets( string $hook ): void {
        if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || $screen->post_type !== 'product' ) {
            return;
        }

        // Provide the same config the main admin SPA uses.
        if ( ! wp_script_is( 'aibawp-admin', 'enqueued' ) ) {
            wp_localize_script( 'jquery', 'aibawpConfig', [
                'nonce'   => wp_create_nonce( 'wp_rest' ),
                'apiBase' => rest_url( 'aibawp/v1/' ),
            ] );
        }
    }

    public function add_product_meta_box(): void {
        add_meta_box(
            'aibawp-product-ai',
            __( '✨ AI Product Tools', 'ai-business-automation' ),
            [ $this, 'render_product_meta_box' ],
            'product',
            'side',
            'high'
        );
    }

    public function render_product_meta_box( \WP_Post $post ): void {
        wp_nonce_field( 'aibawp_product_nonce', 'aibawp_product_nonce' );
        $generated = (bool) get_post_meta( $post->ID, '_aibawp_ai_description', true );
        ?>
        <div id="aibawp-product-meta-box" data-product-id="<?php echo esc_attr( $post->ID ); ?>">
            <?php if ( $generated ) : ?>
                <p class="aibawp-notice aibawp-notice--success">✅ <?php esc_html_e( 'AI description active', 'ai-business-automation' ); ?></p>
            <?php endif; ?>

            <button type="button" class="button button-secondary aibawp-generate-desc" data-id="<?php echo esc_attr( $post->ID ); ?>">
                ✨ <?php esc_html_e( 'Generate AI Description', 'ai-business-automation' ); ?>
            </button>

            <button type="button" class="button button-secondary aibawp-get-pricing" data-id="<?php echo esc_attr( $post->ID ); ?>" style="margin-top:6px">
                💰 <?php esc_html_e( 'Suggest AI Pricing', 'ai-business-automation' ); ?>
            </button>

            <div id="aibawp-product-result-<?php echo esc_attr( $post->ID ); ?>" style="margin-top:8px;font-size:12px;color:#555;"></div>
        </div>

        <script>
        document.querySelectorAll('.aibawp-generate-desc').forEach(btn => {
            btn.addEventListener('click', async function() {
                const id = this.dataset.id;
                const result = document.getElementById('aibawp-product-result-' + id);
                result.textContent = '✨ Generating...';
                try {
                    const res = await fetch(aibawpConfig?.apiBase + 'woo/products/describe', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': aibawpConfig?.nonce },
                        body: JSON.stringify({ product_ids: [parseInt(id)], save: true })
                    });
                    const data = await res.json();
                    result.textContent = data.data?.[id]?.error ? '❌ ' + data.data[id].error : '✅ Description saved!';
                    if (!data.data?.[id]?.error) location.reload();
                } catch(e) {
                    result.textContent = '❌ Error: ' + e.message;
                }
            });
        });
        document.querySelectorAll('.aibawp-get-pricing').forEach(btn => {
            btn.addEventListener('click', async function() {
                const id = this.dataset.id;
                const result = document.getElementById('aibawp-product-result-' + id);
                result.textContent = '💰 Analyzing pricing...';
                try {
                    const res = await fetch(aibawpConfig?.apiBase + 'woo/pricing/suggest/' + id, {
                        headers: { 'X-WP-Nonce': aibawpConfig?.nonce }
                    });
                    const data = await res.json();
                    result.innerHTML = '<strong>Suggested: $' + data.data?.suggested_price + '</strong><br>' + data.data?.reasoning;
                } catch(e) {
                    result.textContent = '❌ Error: ' + e.message;
                }
            });
        });
        </script>
        <?php
    }

    public function add_ai_column( array $columns ): array {
        $columns['aibawp_ai'] = __( 'AI', 'ai-business-automation' );
        return $columns;
    }

    public function render_ai_column( string $column, int $post_id ): void {
        if ( 'aibawp_ai' !== $column ) {
            return;
        }
        $has_ai = get_post_meta( $post_id, '_aibawp_ai_description', true );
        echo $has_ai
            ? '<span title="AI description active" style="color:#059669">✨</span>'
            : '<span title="No AI description" style="color:#CBD5E1">—</span>';
    }

    public function add_bulk_action( array $actions ): array {
        $actions['aibawp_generate_descriptions'] = __( '✨ Generate AI Descriptions', 'ai-business-automation' );
        return $actions;
    }

    public function handle_bulk_action( string $redirect_to, string $action, array $post_ids ): string {
        if ( 'aibawp_generate_descriptions' !== $action ) {
            return $redirect_to;
        }

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return $redirect_to;
        }

        // Queue all selected products.
        foreach ( $post_ids as $post_id ) {
            aibawp()->queue()->dispatch( 'aibawp_generate_product_description', [ (int) $post_id ] );
        }

        return add_query_arg(
            [ 'aibawp_bulk_queued' => count( $post_ids ) ],
            $redirect_to
        );
    }
}
