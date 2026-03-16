<?php
/**
 * Workflow Engine – matches triggers to workflows and dispatches execution.
 *
 * @package AIBAWP\Modules\Automation
 */

declare(strict_types=1);

namespace AIBAWP\Modules\Automation;

use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class WorkflowEngine {

    private PluginCore       $plugin;
    private TriggerRegistry  $triggers;
    private ActionRegistry   $actions;

    public function __construct( PluginCore $plugin, TriggerRegistry $triggers, ActionRegistry $actions ) {
        $this->plugin   = $plugin;
        $this->triggers = $triggers;
        $this->actions  = $actions;
    }

    /**
     * Fire a trigger event – find matching active workflows and queue them.
     *
     * @param array<string,mixed> $data  Trigger payload.
     */
    public function fire( string $trigger_type, array $data = [] ): void {
        $workflows = $this->get_active_workflows_for_trigger( $trigger_type );

        if ( empty( $workflows ) ) {
            return;
        }

        foreach ( $workflows as $workflow ) {
            // Check trigger conditions.
            $config = json_decode( $workflow['trigger_config'] ?? '{}', true ) ?: [];
            if ( ! $this->evaluate_conditions( $config['conditions'] ?? [], $data ) ) {
                continue;
            }

            // Queue execution asynchronously.
            $this->plugin->queue()->dispatch_workflow( (int) $workflow['id'], $data );
        }
    }

    /**
     * Create a new workflow.
     *
     * @param array<string,mixed> $data
     */
    public function create_workflow( array $data ): int|\WP_Error {
        // Validate workflow JSON.
        $workflow_json = $data['workflow_json'] ?? '';
        if ( ! is_string( $workflow_json ) ) {
            $workflow_json = wp_json_encode( $data['workflow_json'] ?? [] );
        }

        $decoded = json_decode( $workflow_json, true );
        if ( ! is_array( $decoded ) ) {
            return new \WP_Error( 'invalid_workflow', 'Invalid workflow JSON.' );
        }

        // Validate trigger type.
        $trigger_type = sanitize_key( $data['trigger_type'] ?? '' );
        if ( ! $this->triggers->exists( $trigger_type ) ) {
            return new \WP_Error( 'invalid_trigger', "Unknown trigger: {$trigger_type}" );
        }

        global $wpdb;

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_automation_workflows',
            [
                'site_id'        => get_current_blog_id(),
                'name'           => sanitize_text_field( $data['name'] ?? 'Untitled Workflow' ),
                'description'    => sanitize_textarea_field( $data['description'] ?? '' ),
                'status'         => 'draft',
                'trigger_type'   => $trigger_type,
                'trigger_config' => wp_json_encode( $data['trigger_config'] ?? [] ),
                'workflow_json'  => $workflow_json,
                'created_by'     => get_current_user_id(),
            ],
            [ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d' ]
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * Update an existing workflow.
     *
     * @param array<string,mixed> $data
     */
    public function update_workflow( int $id, array $data ): bool|\WP_Error {
        global $wpdb;

        $existing = $this->get_workflow( $id );
        if ( ! $existing ) {
            return new \WP_Error( 'not_found', "Workflow {$id} not found." );
        }

        $update = [];
        $format = [];

        if ( isset( $data['name'] ) ) {
            $update['name'] = sanitize_text_field( $data['name'] );
            $format[]       = '%s';
        }
        if ( isset( $data['status'] ) && in_array( $data['status'], [ 'active', 'paused', 'draft' ], true ) ) {
            $update['status'] = $data['status'];
            $format[]         = '%s';
        }
        if ( isset( $data['workflow_json'] ) ) {
            $json = is_string( $data['workflow_json'] ) ? $data['workflow_json'] : wp_json_encode( $data['workflow_json'] );
            if ( json_decode( $json ) !== null ) {
                $update['workflow_json'] = $json;
                $format[]               = '%s';
            }
        }
        if ( isset( $data['trigger_config'] ) ) {
            $update['trigger_config'] = wp_json_encode( $data['trigger_config'] );
            $format[]                 = '%s';
        }

        if ( empty( $update ) ) {
            return true;
        }

        return (bool) $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_automation_workflows',
            $update,
            [ 'id' => $id, 'site_id' => get_current_blog_id() ],
            $format,
            [ '%d', '%d' ]
        );
    }

    /**
     * Delete a workflow.
     */
    public function delete_workflow( int $id ): bool {
        global $wpdb;

        return (bool) $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_automation_workflows',
            [ 'id' => $id, 'site_id' => get_current_blog_id() ],
            [ '%d', '%d' ]
        );
    }

    /**
     * Get a single workflow.
     *
     * @return array<string,mixed>|null
     */
    public function get_workflow( int $id ): ?array {
        global $wpdb;

        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}aibawp_automation_workflows WHERE id = %d AND site_id = %d",
                $id,
                get_current_blog_id()
            ),
            ARRAY_A
        );

        return $row ?: null;
    }

    /**
     * List all workflows for a site.
     *
     * @return array<array<string,mixed>>
     */
    public function list_workflows( int $limit = 50, int $offset = 0, string $status = '' ): array {
        global $wpdb;

        $where = $wpdb->prepare( 'WHERE site_id = %d', get_current_blog_id() );
        if ( $status ) {
            $where .= $wpdb->prepare( ' AND status = %s', $status );
        }

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id, name, status, trigger_type, execution_count, success_count, fail_count, last_run_at, created_at
                FROM {$wpdb->prefix}aibawp_automation_workflows
                {$where}
                ORDER BY created_at DESC
                LIMIT %d OFFSET %d",
                $limit,
                $offset
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Get execution logs for a workflow.
     *
     * @return array<array<string,mixed>>
     */
    public function get_logs( int $workflow_id, int $limit = 20 ): array {
        global $wpdb;

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id, status, started_at, completed_at, error_message
                FROM {$wpdb->prefix}aibawp_workflow_logs
                WHERE workflow_id = %d
                ORDER BY started_at DESC
                LIMIT %d",
                $workflow_id,
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }

    // ── Condition Evaluator ───────────────────────────────────────────────────

    /**
     * Evaluate trigger conditions against trigger data.
     *
     * @param array<array{field: string, operator: string, value: mixed}> $conditions
     * @param array<string,mixed>                                          $data
     */
    private function evaluate_conditions( array $conditions, array $data ): bool {
        if ( empty( $conditions ) ) {
            return true;
        }

        foreach ( $conditions as $condition ) {
            $field    = $condition['field']    ?? '';
            $operator = $condition['operator'] ?? 'equals';
            $value    = $condition['value']    ?? '';
            $actual   = $data[ $field ] ?? null;

            $pass = match ( $operator ) {
                'equals'          => (string) $actual === (string) $value,
                'not_equals'      => (string) $actual !== (string) $value,
                'contains'        => str_contains( (string) $actual, (string) $value ),
                'not_contains'    => ! str_contains( (string) $actual, (string) $value ),
                'greater_than'    => (float) $actual > (float) $value,
                'less_than'       => (float) $actual < (float) $value,
                'in'              => in_array( $actual, (array) $value, true ),
                'not_in'          => ! in_array( $actual, (array) $value, true ),
                'is_empty'        => empty( $actual ),
                'is_not_empty'    => ! empty( $actual ),
                default           => true,
            };

            // Default: ALL conditions must pass (AND logic).
            if ( ! $pass ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Find all active workflows that match a given trigger type.
     *
     * @return array<array<string,mixed>>
     */
    private function get_active_workflows_for_trigger( string $trigger_type ): array {
        $cache_key = "workflows_trigger_{$trigger_type}_" . get_current_blog_id();
        $cached    = $this->plugin->cache()->get( $cache_key );
        if ( null !== $cached ) {
            return $cached;
        }

        global $wpdb;

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT id, workflow_json, trigger_config
                FROM {$wpdb->prefix}aibawp_automation_workflows
                WHERE site_id = %d AND status = 'active' AND trigger_type = %s",
                get_current_blog_id(),
                $trigger_type
            ),
            ARRAY_A
        ) ?: [];

        $this->plugin->cache()->set( $cache_key, $rows, MINUTE_IN_SECONDS * 5 );

        return $rows;
    }
}
