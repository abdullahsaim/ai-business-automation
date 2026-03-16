<?php
/**
 * Queue Service – async job dispatching via Action Scheduler.
 *
 * Falls back to wp_schedule_single_event() if Action Scheduler is not available.
 *
 * @package AIBAWP\Services
 */

declare(strict_types=1);

namespace AIBAWP\Services;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class QueueService {

    private const GROUP = 'aibawp';

    /**
     * Dispatch an async job.
     *
     * @param array<mixed> $args
     */
    public function dispatch( string $hook, array $args = [], int $delay_seconds = 0 ): int|false {
        /**
         * Fires before dispatching a background job.
         *
         * @param string $hook
         * @param array  $args
         */
        do_action( 'aibawp_before_queue_dispatch', $hook, $args );

        if ( $this->has_action_scheduler() ) {
            if ( $delay_seconds > 0 ) {
                return as_schedule_single_action(
                    time() + $delay_seconds,
                    $hook,
                    $args,
                    self::GROUP
                );
            }
            return as_enqueue_async_action( $hook, $args, self::GROUP );
        }

        // Fallback to WP Cron.
        $timestamp = time() + max( 1, $delay_seconds );
        wp_schedule_single_event( $timestamp, $hook, $args );
        return $timestamp;
    }

    /**
     * Schedule a recurring job.
     *
     * @param array<mixed> $args
     */
    public function schedule_recurring( string $hook, int $interval_seconds, array $args = [] ): void {
        if ( $this->has_action_scheduler() ) {
            // Cancel existing before re-scheduling.
            as_unschedule_all_actions( $hook, $args, self::GROUP );
            as_schedule_recurring_action(
                time() + $interval_seconds,
                $interval_seconds,
                $hook,
                $args,
                self::GROUP
            );
            return;
        }

        // Fallback.
        if ( ! wp_next_scheduled( $hook, $args ) ) {
            wp_schedule_event( time() + $interval_seconds, 'hourly', $hook, $args );
        }
    }

    /**
     * Cancel pending jobs for a hook.
     *
     * @param array<mixed> $args
     */
    public function cancel( string $hook, array $args = [] ): void {
        if ( $this->has_action_scheduler() ) {
            as_unschedule_all_actions( $hook, $args, self::GROUP );
            return;
        }

        $timestamp = wp_next_scheduled( $hook, $args );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, $hook, $args );
        }
    }

    /**
     * Check if Action Scheduler is available.
     */
    private function has_action_scheduler(): bool {
        return function_exists( 'as_enqueue_async_action' );
    }

    // ── Pre-built Dispatch Helpers ────────────────────────────────────────────

    /**
     * Queue AI content generation.
     *
     * @param array<string,mixed> $params
     */
    public function dispatch_content_generation( array $params ): int|false {
        return $this->dispatch( 'aibawp_generate_content', [ $params ] );
    }

    /**
     * Queue SEO analysis for a post.
     */
    public function dispatch_seo_analysis( int $post_id ): int|false {
        return $this->dispatch( 'aibawp_analyze_seo', [ $post_id ] );
    }

    /**
     * Queue knowledge base rebuild.
     */
    public function dispatch_rebuild_embeddings( int $site_id = 1 ): int|false {
        return $this->dispatch( 'aibawp_rebuild_embeddings', [ $site_id ] );
    }

    /**
     * Queue workflow execution.
     */
    public function dispatch_workflow( int $workflow_id, array $trigger_data = [] ): int|false {
        return $this->dispatch( 'aibawp_run_workflow', [ $workflow_id, $trigger_data ] );
    }

    /**
     * Queue abandoned cart email.
     */
    public function dispatch_cart_recovery( string $session_id, int $step = 1, int $delay = 3600 ): int|false {
        return $this->dispatch( 'aibawp_cart_recovery_email', [ $session_id, $step ], $delay );
    }

    /**
     * Queue social post publishing.
     */
    public function dispatch_social_post( int $social_post_id, int $delay = 0 ): int|false {
        return $this->dispatch( 'aibawp_publish_social_post', [ $social_post_id ], $delay );
    }
}
