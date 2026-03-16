<?php
/**
 * Marketing Module – social scheduling, email campaigns, lead scoring.
 *
 * @package AIBAWP\Modules\Marketing
 */

declare(strict_types=1);

namespace AIBAWP\Modules\Marketing;

use AIBAWP\Includes\BaseModule;
use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class MarketingModule extends BaseModule {

    private SocialScheduler $social;
    private EmailCampaign   $email;
    private LeadScorer      $scorer;

    public function __construct( PluginCore $plugin ) {
        parent::__construct( $plugin );
        $this->social  = new SocialScheduler( $plugin );
        $this->email   = new EmailCampaign( $plugin );
        $this->scorer  = new LeadScorer( $plugin );
    }

    public function get_slug(): string {
        return 'marketing';
    }

    public function register(): void {
        // Queue handlers.
        add_action( 'aibawp_publish_social_post', [ $this->social, 'publish' ] );

        // Score leads on key events.
        add_action( 'aibawp_lead_captured',    [ $this->scorer, 'on_lead_captured' ], 10, 2 );
        add_action( 'woocommerce_new_order',   [ $this->scorer, 'on_order_placed' ] );
        add_action( 'wp_login',                [ $this->scorer, 'on_user_login' ], 10, 2 );

        // Auto-post on publish (if enabled).
        add_action( 'publish_post', [ $this, 'on_post_published' ], 10, 2 );
    }

    public function on_post_published( int $post_id, \WP_Post $post ): void {
        $auto_social = (bool) $this->plugin->get_settings( 'marketing_auto_social_on_publish', false );
        if ( ! $auto_social ) {
            return;
        }

        $platforms = (array) $this->plugin->get_settings( 'marketing_auto_social_platforms', [] );
        if ( empty( $platforms ) ) {
            return;
        }

        $this->social->schedule_from_post( $post_id, $platforms );
    }

    public function social(): SocialScheduler {
        return $this->social;
    }

    public function email(): EmailCampaign {
        return $this->email;
    }

    public function scorer(): LeadScorer {
        return $this->scorer;
    }
}
