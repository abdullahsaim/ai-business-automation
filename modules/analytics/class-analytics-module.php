<?php
/**
 * Analytics Module – AI-powered business insights and forecasting.
 *
 * @package AIBAWP\Modules\Analytics
 */

declare(strict_types=1);

namespace AIBAWP\Modules\Analytics;

use AIBAWP\Includes\BaseModule;
use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class AnalyticsModule extends BaseModule {

    private InsightsEngine $insights;
    private Forecasting    $forecast;

    public function __construct( PluginCore $plugin ) {
        parent::__construct( $plugin );
        $this->insights  = new InsightsEngine( $plugin );
        $this->forecast  = new Forecasting( $plugin );
    }

    public function get_slug(): string {
        return 'analytics';
    }

    public function register(): void {
        // Track page views server-side.
        add_action( 'wp',                      [ $this, 'track_page_view' ] );
        add_action( 'woocommerce_thankyou',    [ $this, 'track_conversion' ] );

        // Scheduled analytics sync.
        add_action( 'aibawp_sync_analytics',   [ $this->insights, 'sync' ] );
        add_action( 'aibawp_daily_cleanup',    [ $this, 'cleanup_old_events' ] );

        // REST endpoint for front-end tracking beacon.
        add_action( 'rest_api_init', [ $this, 'register_tracking_endpoint' ] );
    }

    public function track_page_view(): void {
        if ( is_admin() || wp_is_json_request() ) {
            return;
        }

        $this->record_event( 'page_view', [
            'post_id'  => get_the_ID() ?: 0,
            'page_url' => $_SERVER['REQUEST_URI'] ?? '',
            'referrer' => $_SERVER['HTTP_REFERER'] ?? '',
        ] );
    }

    public function track_conversion( int $order_id ): void {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }

        $this->record_event( 'conversion', [
            'order_id'  => $order_id,
            'total'     => $order->get_total(),
            'currency'  => $order->get_currency(),
        ] );
    }

    public function cleanup_old_events(): void {
        global $wpdb;

        // Keep 90 days of events.
        $cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-90 days' ) );

        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}aibawp_analytics_events WHERE site_id = %d AND created_at < %s",
                get_current_blog_id(),
                $cutoff
            )
        );
    }

    public function register_tracking_endpoint(): void {
        register_rest_route( 'aibawp/v1', '/analytics/track', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'handle_track_event' ],
            'permission_callback' => '__return_true',
        ] );
    }

    public function handle_track_event( \WP_REST_Request $request ): \WP_REST_Response {
        $event    = sanitize_key( $request->get_param( 'event' ) ?? '' );
        $metadata = $request->get_json_params();

        if ( $event ) {
            $this->record_event( $event, (array) $metadata );
        }

        return new \WP_REST_Response( [ 'ok' => true ], 200 );
    }

    // ── Public API ────────────────────────────────────────────────────────────

    public function get_dashboard_data( int $days = 30 ): array {
        return $this->insights->get_dashboard( $days );
    }

    public function get_ai_insights( int $days = 30 ): array {
        return $this->insights->generate_insights( $days );
    }

    public function get_sales_forecast( int $months = 3 ): array {
        return $this->forecast->sales_forecast( $months );
    }

    public function get_content_performance( int $limit = 20 ): array {
        return $this->insights->content_performance( $limit );
    }

    public function insights(): InsightsEngine {
        return $this->insights;
    }

    public function forecasting(): Forecasting {
        return $this->forecast;
    }

    // ── Event Recording ───────────────────────────────────────────────────────

    private function record_event( string $event_type, array $metadata = [] ): void {
        // Rate limit tracking to avoid DB bloat from bots.
        $ip  = $_SERVER['REMOTE_ADDR'] ?? '';
        $key = 'track_' . md5( $ip . $event_type );
        if ( ! $this->plugin->cache()->check_rate_limit( $key, 100, HOUR_IN_SECONDS ) ) {
            return;
        }

        global $wpdb;

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_analytics_events',
            [
                'site_id'    => get_current_blog_id(),
                'event_type' => $event_type,
                'user_id'    => get_current_user_id() ?: null,
                'session_id' => $this->get_session_id(),
                'page_url'   => sanitize_text_field( substr( $metadata['page_url'] ?? '', 0, 500 ) ),
                'referrer'   => sanitize_text_field( substr( $metadata['referrer']  ?? '', 0, 500 ) ),
                'metadata'   => wp_json_encode( $metadata ),
            ],
            [ '%d', '%s', '%d', '%s', '%s', '%s', '%s' ]
        );
    }

    private function get_session_id(): string {
        if ( ! session_id() ) {
            $cookie = $_COOKIE['aibawp_sid'] ?? '';
            return $cookie ?: bin2hex( random_bytes( 8 ) );
        }
        return substr( session_id(), 0, 64 );
    }
}


/**
 * Insights Engine – aggregates data and generates AI business insights.
 */
final class InsightsEngine {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Get main dashboard KPIs.
     *
     * @return array<string,mixed>
     */
    public function get_dashboard( int $days = 30 ): array {
        $cache_key = "analytics_dashboard_{$days}_" . get_current_blog_id();
        $cached    = $this->plugin->cache()->get( $cache_key );
        if ( null !== $cached ) {
            return $cached;
        }

        $data = [
            'page_views'   => $this->count_events( 'page_view', $days ),
            'conversions'  => $this->count_events( 'conversion', $days ),
            'leads'        => $this->count_leads( $days ),
            'revenue'      => $this->sum_revenue( $days ),
            'top_pages'    => $this->top_pages( $days ),
            'traffic_by_day' => $this->traffic_by_day( $days ),
            'ai_usage'     => $this->plugin->ai()->get_usage_stats( $days ),
        ];

        if ( $this->plugin->is_woocommerce_active() ) {
            $data['woo_stats'] = $this->get_woo_stats( $days );
        }

        $this->plugin->cache()->set( $cache_key, $data, MINUTE_IN_SECONDS * 15 );

        return $data;
    }

    /**
     * Generate AI-written business insights narrative.
     *
     * @return array{summary: string, insights: string[], recommendations: string[]}
     */
    public function generate_insights( int $days = 30 ): array {
        $cache_key = "ai_insights_{$days}_" . get_current_blog_id();
        $cached    = $this->plugin->cache()->get( $cache_key );
        if ( null !== $cached ) {
            return $cached;
        }

        $dashboard = $this->get_dashboard( $days );

        $data_summary = sprintf(
            "Website: %s\nPeriod: last %d days\nPage views: %s\nConversions: %s\nLeads: %s\nRevenue: %s",
            get_bloginfo( 'name' ),
            $days,
            number_format( $dashboard['page_views'] ),
            number_format( $dashboard['conversions'] ),
            number_format( $dashboard['leads'] ),
            wc_price( $dashboard['revenue'] )
        );

        try {
            $result = $this->plugin->ai()->chat( [
                [
                    'role'    => 'user',
                    'content' => "You are a business analyst. Analyze this website performance data and provide actionable insights.\n\n{$data_summary}\n\nReturn JSON:\n{\"summary\": \"2-3 sentence overview\", \"insights\": [\"insight 1\", ...], \"recommendations\": [\"action 1\", ...]}\n\nKeep insights specific and data-driven. Max 5 insights, 5 recommendations.",
                ],
            ], [ 'max_tokens' => 600 ] );

            $clean = preg_replace( '/```json|```/', '', $result );
            $data  = json_decode( trim( $clean ?? '' ), true );

            if ( ! is_array( $data ) ) {
                throw new \RuntimeException( 'Failed to parse AI response.' );
            }
        } catch ( \Throwable $e ) {
            $data = [
                'summary'         => "Your site had {$dashboard['page_views']} page views and {$dashboard['conversions']} conversions in the last {$days} days.",
                'insights'        => [ 'Monitor your conversion rate for trends.', 'Review top-performing pages for content patterns.' ],
                'recommendations' => [ 'Add more internal links to improve navigation.', 'Use AI content generation to increase publishing frequency.' ],
            ];
        }

        $this->plugin->cache()->set( $cache_key, $data, HOUR_IN_SECONDS * 6 );

        return $data;
    }

    /**
     * Get content performance scores.
     *
     * @return array<array<string,mixed>>
     */
    public function content_performance( int $limit = 20 ): array {
        global $wpdb;

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT p.ID, p.post_title, p.post_date,
                        COUNT(e.id) AS view_count,
                        s.overall_score AS seo_score
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->prefix}aibawp_analytics_events e ON e.metadata LIKE CONCAT('%\"post_id\":', p.ID, '%')
                    AND e.event_type = 'page_view'
                LEFT JOIN {$wpdb->prefix}aibawp_seo_analysis s ON s.post_id = p.ID
                WHERE p.post_type = 'post' AND p.post_status = 'publish'
                GROUP BY p.ID
                ORDER BY view_count DESC
                LIMIT %d",
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }

    public function sync(): void {
        // Sync GA4 data if configured.
        $ga4_property = $this->plugin->get_settings( 'ga4_property_id', '' );
        if ( ! empty( $ga4_property ) ) {
            $this->sync_ga4( $ga4_property );
        }

        // Invalidate dashboard cache.
        $this->plugin->cache()->delete( 'analytics_dashboard_30_' . get_current_blog_id() );
    }

    private function sync_ga4( string $property_id ): void {
        // GA4 Data API integration placeholder.
        // Full implementation requires google/apiclient or direct REST calls with service account.
        do_action( 'aibawp_sync_ga4', $property_id );
    }

    // ── Query Helpers ─────────────────────────────────────────────────────────

    private function count_events( string $event_type, int $days ): int {
        global $wpdb;
        $since = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

        return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}aibawp_analytics_events
                WHERE site_id = %d AND event_type = %s AND created_at >= %s",
                get_current_blog_id(),
                $event_type,
                $since
            )
        );
    }

    private function count_leads( int $days ): int {
        global $wpdb;
        $since = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

        return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}aibawp_leads WHERE site_id = %d AND created_at >= %s",
                get_current_blog_id(),
                $since
            )
        );
    }

    private function sum_revenue( int $days ): float {
        if ( ! $this->plugin->is_woocommerce_active() ) {
            return 0.0;
        }

        global $wpdb;
        $since = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

        $result = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT SUM(meta_value) FROM {$wpdb->postmeta} pm
                JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key = '_order_total'
                  AND p.post_type = 'shop_order'
                  AND p.post_status IN ('wc-completed', 'wc-processing')
                  AND p.post_date >= %s",
                $since
            )
        );

        return (float) ( $result ?? 0 );
    }

    /**
     * @return array<array{url: string, views: int}>
     */
    private function top_pages( int $days, int $limit = 10 ): array {
        global $wpdb;
        $since = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT page_url AS url, COUNT(*) AS views
                FROM {$wpdb->prefix}aibawp_analytics_events
                WHERE site_id = %d AND event_type = 'page_view' AND created_at >= %s
                GROUP BY page_url
                ORDER BY views DESC
                LIMIT %d",
                get_current_blog_id(),
                $since,
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * @return array<array{date: string, views: int}>
     */
    private function traffic_by_day( int $days ): array {
        global $wpdb;
        $since = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT DATE(created_at) AS date, COUNT(*) AS views
                FROM {$wpdb->prefix}aibawp_analytics_events
                WHERE site_id = %d AND event_type = 'page_view' AND created_at >= %s
                GROUP BY DATE(created_at)
                ORDER BY date ASC",
                get_current_blog_id(),
                $since
            ),
            ARRAY_A
        ) ?: [];
    }

    private function get_woo_stats( int $days ): array {
        global $wpdb;
        $since = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

        $result = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT COUNT(*) AS order_count, AVG(CAST(meta_value AS DECIMAL(10,2))) AS avg_order_value
                FROM {$wpdb->postmeta} pm
                JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key = '_order_total'
                  AND p.post_type = 'shop_order'
                  AND p.post_status IN ('wc-completed', 'wc-processing')
                  AND p.post_date >= %s",
                $since
            ),
            ARRAY_A
        );

        return $result ?: [ 'order_count' => 0, 'avg_order_value' => 0 ];
    }
}


/**
 * Forecasting – AI-driven sales and traffic predictions.
 */
final class Forecasting {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Generate a sales forecast.
     *
     * @return array{forecast: array<array<string,mixed>>, trends: string[], recommendations: string[]}
     */
    public function sales_forecast( int $months_ahead = 3 ): array {
        $cache_key = "sales_forecast_{$months_ahead}_" . get_current_blog_id();
        $cached    = $this->plugin->cache()->get( $cache_key );
        if ( null !== $cached ) {
            return $cached;
        }

        $historical = $this->get_monthly_revenue( 12 );

        if ( empty( $historical ) ) {
            return [
                'forecast'        => [],
                'trends'          => [ 'Insufficient data for forecasting.' ],
                'recommendations' => [ 'Continue building sales data for AI forecasting.' ],
            ];
        }

        $formatted = implode( "\n", array_map(
            fn( $row ) => "{$row['month']}: {$row['revenue']} " . get_woocommerce_currency(),
            $historical
        ) );

        try {
            $result = $this->plugin->ai()->generate( 'sales_forecast', [
                'historical_data' => $formatted,
                'current_month'   => date( 'F Y' ),
                'context'         => sprintf( 'E-commerce store: %s', get_bloginfo( 'name' ) ),
            ], [ 'max_tokens' => 700 ] );

            $clean = preg_replace( '/```json|```/', '', $result );
            $data  = json_decode( trim( $clean ?? '' ), true );

            if ( is_array( $data ) ) {
                $this->plugin->cache()->set( $cache_key, $data, HOUR_IN_SECONDS * 12 );
                return $data;
            }
        } catch ( \Throwable $e ) {
            // Fall through to simple projection.
        }

        // Simple moving average fallback.
        return $this->simple_projection( $historical, $months_ahead );
    }

    /**
     * @return array<array{month: string, revenue: float}>
     */
    private function get_monthly_revenue( int $months ): array {
        if ( ! $this->plugin->is_woocommerce_active() ) {
            return [];
        }

        global $wpdb;

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT DATE_FORMAT(p.post_date, '%%Y-%%m') AS month,
                        SUM(CAST(pm.meta_value AS DECIMAL(10,2))) AS revenue
                FROM {$wpdb->postmeta} pm
                JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key = '_order_total'
                  AND p.post_type = 'shop_order'
                  AND p.post_status IN ('wc-completed', 'wc-processing')
                  AND p.post_date >= DATE_SUB(NOW(), INTERVAL %d MONTH)
                GROUP BY DATE_FORMAT(p.post_date, '%%Y-%%m')
                ORDER BY month ASC",
                $months
            ),
            ARRAY_A
        ) ?: [];
    }

    /** @param array<array{month: string, revenue: float}> $historical */
    private function simple_projection( array $historical, int $months_ahead ): array {
        if ( empty( $historical ) ) {
            return [ 'forecast' => [], 'trends' => [], 'recommendations' => [] ];
        }

        $revenues  = array_column( $historical, 'revenue' );
        $avg       = array_sum( $revenues ) / count( $revenues );
        $last      = end( $revenues );
        $growth    = count( $revenues ) > 1 ? ( $last - $revenues[0] ) / max( 1, $revenues[0] ) : 0;

        $forecast = [];
        for ( $i = 1; $i <= $months_ahead; $i++ ) {
            $projected  = $avg * ( 1 + ( $growth / 12 ) * $i );
            $forecast[] = [
                'month'   => date( 'Y-m', strtotime( "+{$i} months" ) ),
                'low'     => round( $projected * 0.85, 2 ),
                'mid'     => round( $projected, 2 ),
                'high'    => round( $projected * 1.15, 2 ),
            ];
        }

        $trend = $growth > 0.05 ? 'Growing' : ( $growth < -0.05 ? 'Declining' : 'Stable' );

        return [
            'forecast'        => $forecast,
            'trends'          => [ "{$trend} revenue trend over the last " . count( $revenues ) . " months." ],
            'recommendations' => [
                'Increase marketing spend during historically high months.',
                'Use abandoned cart recovery to improve conversion.',
            ],
        ];
    }
}
