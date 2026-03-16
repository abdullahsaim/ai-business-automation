<?php
/**
 * Database Manager – creates and upgrades custom tables.
 *
 * @package AIBAWP\Database
 */

declare(strict_types=1);

namespace AIBAWP\Database;

use AIBAWP\Includes\Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class DbManager {

    /** Table names (without wpdb prefix). */
    public const TABLES = [
        'ai_requests'             => 'aibawp_ai_requests',
        'automation_workflows'    => 'aibawp_automation_workflows',
        'workflow_logs'           => 'aibawp_workflow_logs',
        'chatbot_conversations'   => 'aibawp_chatbot_conversations',
        'chatbot_knowledge'       => 'aibawp_chatbot_knowledge',
        'seo_analysis'            => 'aibawp_seo_analysis',
        'credits_ledger'          => 'aibawp_credits_ledger',
        'generated_content'       => 'aibawp_generated_content',
        'automation_schedules'    => 'aibawp_automation_schedules',
        'leads'                   => 'aibawp_leads',
        'social_posts'            => 'aibawp_social_posts',
        'email_campaigns'         => 'aibawp_email_campaigns',
        'analytics_events'        => 'aibawp_analytics_events',
        'abandoned_carts'         => 'aibawp_abandoned_carts',
        'api_usage_log'           => 'aibawp_api_usage_log',
    ];

    /**
     * Create or upgrade all plugin tables.
     */
    public static function create_tables(): void {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $cc = Helper::db_collate();

        $schemas = self::get_schemas( $wpdb->prefix, $cc );

        foreach ( $schemas as $sql ) {
            dbDelta( $sql );
        }

        update_option( 'aibawp_db_version', AIBAWP_DB_VERSION );
    }

    /**
     * Drop all plugin tables (used on uninstall).
     */
    public static function drop_tables(): void {
        global $wpdb;

        foreach ( self::TABLES as $table ) {
            $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table )
            );
        }
    }

    /**
     * Return full table name with prefix.
     */
    public static function table( string $key ): string {
        global $wpdb;
        $name = self::TABLES[ $key ] ?? $key;
        return $wpdb->prefix . $name;
    }

    // ── Table Schema Definitions ─────────────────────────────────────────────

    private static function get_schemas( string $prefix, string $cc ): array {
        return [

            // AI Requests / usage log
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_ai_requests (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                provider VARCHAR(50) NOT NULL DEFAULT 'openai',
                model VARCHAR(100) NOT NULL DEFAULT '',
                module VARCHAR(50) NOT NULL DEFAULT '',
                action_type VARCHAR(100) NOT NULL DEFAULT '',
                prompt_tokens INT UNSIGNED NOT NULL DEFAULT 0,
                completion_tokens INT UNSIGNED NOT NULL DEFAULT 0,
                total_tokens INT UNSIGNED NOT NULL DEFAULT 0,
                cost_usd DECIMAL(10,6) NOT NULL DEFAULT 0.000000,
                credits_used INT UNSIGNED NOT NULL DEFAULT 0,
                latency_ms INT UNSIGNED NOT NULL DEFAULT 0,
                status ENUM('success','error','timeout','rate_limited') NOT NULL DEFAULT 'success',
                error_message TEXT DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_site_user (site_id, user_id),
                KEY idx_created (created_at),
                KEY idx_module (module)
            ) $cc;",

            // Automation Workflows
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_automation_workflows (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                name VARCHAR(200) NOT NULL DEFAULT '',
                description TEXT DEFAULT NULL,
                status ENUM('active','paused','draft') NOT NULL DEFAULT 'draft',
                trigger_type VARCHAR(100) NOT NULL DEFAULT '',
                trigger_config LONGTEXT DEFAULT NULL,
                workflow_json LONGTEXT NOT NULL,
                execution_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
                success_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
                fail_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
                last_run_at DATETIME DEFAULT NULL,
                created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_site_status (site_id, status),
                KEY idx_trigger (trigger_type)
            ) $cc;",

            // Workflow Execution Logs
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_workflow_logs (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                workflow_id BIGINT UNSIGNED NOT NULL,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                trigger_data LONGTEXT DEFAULT NULL,
                status ENUM('running','completed','failed','partial') NOT NULL DEFAULT 'running',
                steps_log LONGTEXT DEFAULT NULL,
                started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                completed_at DATETIME DEFAULT NULL,
                error_message TEXT DEFAULT NULL,
                PRIMARY KEY (id),
                KEY idx_workflow (workflow_id),
                KEY idx_status (status),
                KEY idx_started (started_at)
            ) $cc;",

            // Chatbot Conversations
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_chatbot_conversations (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                session_id VARCHAR(64) NOT NULL DEFAULT '',
                user_id BIGINT UNSIGNED DEFAULT NULL,
                lead_id BIGINT UNSIGNED DEFAULT NULL,
                messages LONGTEXT NOT NULL,
                channel ENUM('widget','whatsapp','email','api') NOT NULL DEFAULT 'widget',
                status ENUM('active','closed','escalated') NOT NULL DEFAULT 'active',
                message_count INT UNSIGNED NOT NULL DEFAULT 0,
                visitor_ip VARCHAR(45) DEFAULT NULL,
                user_agent TEXT DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY idx_session (session_id),
                KEY idx_site_status (site_id, status),
                KEY idx_lead (lead_id)
            ) $cc;",

            // Chatbot Knowledge Base (Vector Store)
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_chatbot_knowledge (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                source_type VARCHAR(50) NOT NULL DEFAULT 'post',
                source_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                chunk_index SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                content_text TEXT NOT NULL,
                embedding LONGTEXT DEFAULT NULL,
                embedding_model VARCHAR(100) NOT NULL DEFAULT '',
                content_hash VARCHAR(64) NOT NULL DEFAULT '',
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_site_source (site_id, source_type, source_id),
                KEY idx_hash (content_hash)
            ) $cc;",

            // SEO Analysis
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_seo_analysis (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                post_id BIGINT UNSIGNED NOT NULL,
                focus_keyword VARCHAR(200) DEFAULT NULL,
                overall_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
                keyword_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
                readability_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
                technical_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
                link_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
                issues_json LONGTEXT DEFAULT NULL,
                suggestions_json LONGTEXT DEFAULT NULL,
                meta_title VARCHAR(200) DEFAULT NULL,
                meta_description TEXT DEFAULT NULL,
                schema_json LONGTEXT DEFAULT NULL,
                analyzed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_post (post_id),
                KEY idx_site (site_id),
                KEY idx_analyzed (analyzed_at)
            ) $cc;",

            // Credits Ledger
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_credits_ledger (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                type ENUM('credit','debit') NOT NULL,
                amount INT UNSIGNED NOT NULL DEFAULT 0,
                balance_after INT UNSIGNED NOT NULL DEFAULT 0,
                reason VARCHAR(200) NOT NULL DEFAULT '',
                reference_id BIGINT UNSIGNED DEFAULT NULL,
                reference_type VARCHAR(50) DEFAULT NULL,
                created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_site (site_id),
                KEY idx_type (type),
                KEY idx_created (created_at)
            ) $cc;",

            // Generated Content Archive
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_generated_content (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                post_id BIGINT UNSIGNED DEFAULT NULL,
                content_type VARCHAR(50) NOT NULL DEFAULT 'blog',
                title VARCHAR(500) DEFAULT NULL,
                prompt_used TEXT DEFAULT NULL,
                content_html LONGTEXT NOT NULL,
                content_text LONGTEXT DEFAULT NULL,
                word_count MEDIUMINT UNSIGNED NOT NULL DEFAULT 0,
                ai_request_id BIGINT UNSIGNED DEFAULT NULL,
                status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
                metadata LONGTEXT DEFAULT NULL,
                created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_site_type (site_id, content_type),
                KEY idx_post (post_id),
                KEY idx_status (status)
            ) $cc;",

            // Leads (from chatbot + forms)
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_leads (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                email VARCHAR(200) NOT NULL DEFAULT '',
                name VARCHAR(200) DEFAULT NULL,
                phone VARCHAR(50) DEFAULT NULL,
                source VARCHAR(100) NOT NULL DEFAULT 'chatbot',
                score INT NOT NULL DEFAULT 0,
                stage VARCHAR(50) NOT NULL DEFAULT 'new',
                metadata LONGTEXT DEFAULT NULL,
                user_id BIGINT UNSIGNED DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY idx_email_site (email, site_id),
                KEY idx_site_stage (site_id, stage),
                KEY idx_score (score)
            ) $cc;",

            // Social Media Scheduled Posts
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_social_posts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                platform VARCHAR(50) NOT NULL DEFAULT 'facebook',
                content TEXT NOT NULL,
                media_url VARCHAR(500) DEFAULT NULL,
                hashtags TEXT DEFAULT NULL,
                scheduled_at DATETIME NOT NULL,
                posted_at DATETIME DEFAULT NULL,
                platform_post_id VARCHAR(200) DEFAULT NULL,
                status ENUM('pending','posted','failed','cancelled') NOT NULL DEFAULT 'pending',
                post_id BIGINT UNSIGNED DEFAULT NULL,
                error_message TEXT DEFAULT NULL,
                created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_site_platform (site_id, platform),
                KEY idx_scheduled (scheduled_at),
                KEY idx_status (status)
            ) $cc;",

            // Email Campaigns
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_email_campaigns (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                name VARCHAR(200) NOT NULL DEFAULT '',
                subject VARCHAR(500) NOT NULL DEFAULT '',
                preheader VARCHAR(300) DEFAULT NULL,
                html_content LONGTEXT NOT NULL,
                text_content LONGTEXT DEFAULT NULL,
                status ENUM('draft','scheduled','sending','sent','paused','cancelled') NOT NULL DEFAULT 'draft',
                segment VARCHAR(100) NOT NULL DEFAULT 'all',
                scheduled_at DATETIME DEFAULT NULL,
                sent_at DATETIME DEFAULT NULL,
                recipient_count INT UNSIGNED NOT NULL DEFAULT 0,
                open_count INT UNSIGNED NOT NULL DEFAULT 0,
                click_count INT UNSIGNED NOT NULL DEFAULT 0,
                provider VARCHAR(50) NOT NULL DEFAULT 'native',
                provider_campaign_id VARCHAR(200) DEFAULT NULL,
                created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_site_status (site_id, status),
                KEY idx_scheduled (scheduled_at)
            ) $cc;",

            // Analytics Events
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_analytics_events (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                event_type VARCHAR(100) NOT NULL DEFAULT '',
                user_id BIGINT UNSIGNED DEFAULT NULL,
                session_id VARCHAR(64) DEFAULT NULL,
                page_url VARCHAR(500) DEFAULT NULL,
                referrer VARCHAR(500) DEFAULT NULL,
                metadata LONGTEXT DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_site_event (site_id, event_type),
                KEY idx_created (created_at),
                KEY idx_session (session_id)
            ) $cc;",

            // Abandoned Carts (WooCommerce)
            "CREATE TABLE IF NOT EXISTS {$prefix}aibawp_abandoned_carts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                site_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
                user_id BIGINT UNSIGNED DEFAULT NULL,
                session_id VARCHAR(64) NOT NULL DEFAULT '',
                email VARCHAR(200) DEFAULT NULL,
                cart_contents LONGTEXT NOT NULL,
                cart_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                currency VARCHAR(10) NOT NULL DEFAULT 'USD',
                status ENUM('abandoned','recovered','email_1_sent','email_2_sent','email_3_sent') NOT NULL DEFAULT 'abandoned',
                abandoned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                recovered_at DATETIME DEFAULT NULL,
                recovery_order_id BIGINT UNSIGNED DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY idx_session (session_id),
                KEY idx_site_status (site_id, status),
                KEY idx_email (email),
                KEY idx_abandoned (abandoned_at)
            ) $cc;",
        ];
    }
}
