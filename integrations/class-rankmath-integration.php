<?php
/**
 * RankMath SEO Integration.
 *
 * @package AIBAWP\Integrations
 */

declare(strict_types=1);

namespace AIBAWP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class RankmathIntegration {

    public function register(): void {
        if ( ! defined( 'RANK_MATH_VERSION' ) ) {
            return;
        }

        // Sync RankMath focus keyword → AIBAWP.
        add_action( 'save_post', [ $this, 'sync_focus_keyword' ], 20 );

        // Pre-fill RankMath meta from AIBAWP analysis when empty.
        add_filter( 'rank_math/frontend/title',       [ $this, 'maybe_fill_title' ] );
        add_filter( 'rank_math/frontend/description', [ $this, 'maybe_fill_description' ] );

        // Add AIBAWP score to RankMath column.
        add_filter( 'rank_math/manage_column/title', [ $this, 'add_score_to_column' ], 10, 3 );
    }

    public function sync_focus_keyword( int $post_id ): void {
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }

        $rm_keyword = get_post_meta( $post_id, 'rank_math_focus_keyword', true );
        if ( ! empty( $rm_keyword ) ) {
            // RankMath allows multiple keywords separated by comma; take first.
            $first = explode( ',', $rm_keyword )[0];
            update_post_meta( $post_id, '_aibawp_focus_keyword', sanitize_text_field( trim( $first ) ) );
        }
    }

    public function maybe_fill_title( string $title ): string {
        if ( ! empty( $title ) || ! is_singular() ) {
            return $title;
        }

        global $wpdb;
        $post_id  = get_the_ID();
        $ai_title = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT meta_title FROM {$wpdb->prefix}aibawp_seo_analysis WHERE post_id = %d ORDER BY analyzed_at DESC LIMIT 1",
                $post_id
            )
        );

        return $ai_title ?: $title;
    }

    public function maybe_fill_description( string $description ): string {
        if ( ! empty( $description ) || ! is_singular() ) {
            return $description;
        }

        global $wpdb;
        $post_id = get_the_ID();
        $ai_desc = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT meta_description FROM {$wpdb->prefix}aibawp_seo_analysis WHERE post_id = %d ORDER BY analyzed_at DESC LIMIT 1",
                $post_id
            )
        );

        return $ai_desc ?: $description;
    }

    public function add_score_to_column( string $title, int $post_id, string $type ): string {
        $module = aibawp()->module( 'seo' );
        if ( ! $module ) {
            return $title;
        }

        $score = $module->get_post_seo_score( $post_id );
        if ( null === $score ) {
            return $title;
        }

        $color = $score >= 80 ? '#059669' : ( $score >= 60 ? '#D97706' : '#DC2626' );
        return $title . sprintf(
            '<span style="font-size:11px;font-weight:600;color:%s;margin-left:6px">AI:%d</span>',
            esc_attr( $color ),
            (int) $score
        );
    }
}


/**
 * Elementor Integration – AIBAWP widgets for the Elementor editor.
 */
final class ElementorIntegration {

    public function register(): void {
        if ( ! did_action( 'elementor/loaded' ) ) {
            return;
        }

        add_action( 'elementor/widgets/register',     [ $this, 'register_widgets' ] );
        add_action( 'elementor/elements/categories_registered', [ $this, 'register_category' ] );

        // Enqueue assets in Elementor editor.
        add_action( 'elementor/editor/after_enqueue_scripts', [ $this, 'enqueue_editor_assets' ] );
    }

    public function register_category( \Elementor\Elements_Manager $manager ): void {
        $manager->add_category( 'aibawp', [
            'title' => __( 'AI Business Automation', 'ai-business-automation' ),
            'icon'  => 'eicon-ai',
        ] );
    }

    public function register_widgets( \Elementor\Widgets_Manager $manager ): void {
        // Register chatbot embed widget.
        if ( class_exists( '\Elementor\Widget_Base' ) ) {
            $manager->register( new ElementorChatbotWidget() );
        }
    }

    public function enqueue_editor_assets(): void {
        wp_enqueue_script(
            'aibawp-elementor',
            AIBAWP_PLUGIN_URL . 'assets/js/elementor-integration.js',
            [ 'elementor-editor' ],
            AIBAWP_VERSION,
            true
        );
    }
}


/**
 * Elementor Chatbot Widget.
 */
class ElementorChatbotWidget extends \Elementor\Widget_Base {

    public function get_name(): string {
        return 'aibawp_chatbot';
    }

    public function get_title(): string {
        return __( 'AI Chatbot', 'ai-business-automation' );
    }

    public function get_icon(): string {
        return 'eicon-comments';
    }

    public function get_categories(): array {
        return [ 'aibawp' ];
    }

    protected function register_controls(): void {
        $this->start_controls_section( 'content_section', [
            'label' => __( 'Chatbot Settings', 'ai-business-automation' ),
            'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
        ] );

        $this->add_control( 'welcome_message', [
            'label'   => __( 'Welcome Message', 'ai-business-automation' ),
            'type'    => \Elementor\Controls_Manager::TEXTAREA,
            'default' => __( 'Hello! How can I help you today?', 'ai-business-automation' ),
        ] );

        $this->add_control( 'primary_color', [
            'label'   => __( 'Primary Color', 'ai-business-automation' ),
            'type'    => \Elementor\Controls_Manager::COLOR,
            'default' => '#1A56DB',
        ] );

        $this->end_controls_section();
    }

    protected function render(): void {
        $settings = $this->get_settings_for_display();
        echo '<div class="aibawp-chatbot-inline" style="--chatbot-color:' . esc_attr( $settings['primary_color'] ) . '">';
        echo '<p>' . esc_html( $settings['welcome_message'] ) . '</p>';
        echo do_shortcode( '[aibawp_chatbot]' );
        echo '</div>';
    }
}


/**
 * Contact Form 7 Integration – triggers automation workflows on CF7 submissions.
 */
final class ContactForm7Integration {

    public function register(): void {
        if ( ! defined( 'WPCF7_VERSION' ) ) {
            return;
        }

        add_action( 'wpcf7_mail_sent',   [ $this, 'on_form_sent' ] );
        add_action( 'wpcf7_mail_failed', [ $this, 'on_form_failed' ] );
    }

    public function on_form_sent( \WPCF7_ContactForm $form ): void {
        $submission = \WPCF7_Submission::get_instance();
        if ( ! $submission ) {
            return;
        }

        $posted_data = $submission->get_posted_data();
        $email       = sanitize_email( $posted_data['your-email'] ?? $posted_data['email'] ?? '' );
        $name        = sanitize_text_field( $posted_data['your-name'] ?? $posted_data['name'] ?? '' );

        // Capture as lead if email present.
        if ( $email ) {
            $chatbot = aibawp()->module( 'chatbot' );
            if ( $chatbot ) {
                $chatbot->lead_capture()->capture( [
                    'email'      => $email,
                    'name'       => $name,
                    'session_id' => 'cf7_' . $form->id(),
                ] );
            }
        }

        // Fire workflow trigger.
        $automation = aibawp()->module( 'automation' );
        if ( $automation ) {
            $automation->engine()->fire( 'form_submitted', [
                'form_id'    => $form->id(),
                'form_name'  => $form->title(),
                'source'     => 'cf7',
                'email'      => $email,
                'name'       => $name,
                'form_data'  => $posted_data,
            ] );
        }
    }

    public function on_form_failed( \WPCF7_ContactForm $form ): void {
        // Log failed submissions for analytics.
        do_action( 'aibawp_cf7_form_failed', $form->id() );
    }
}
