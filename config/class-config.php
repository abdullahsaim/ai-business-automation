<?php
/**
 * Plugin Configuration – centralised constants and feature flags.
 *
 * @package AIBAWP\Config
 */

declare(strict_types=1);

namespace AIBAWP\Config;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Config {

    // ── Credit costs ──────────────────────────────────────────────────────
    public const CREDIT_COSTS = [
        'blog_post'               => 12,
        'product_description'     => 3,
        'content_rewrite'         => 8,
        'meta_generation'         => 2,
        'schema_generation'       => 3,
        'seo_analysis'            => 8,
        'keyword_suggestions'     => 5,
        'chatbot_message'         => 4,
        'review_response'         => 2,
        'pricing_suggestion'      => 3,
        'upsell_recommendations'  => 2,
        'social_post'             => 4,
        'email_campaign'          => 15,
        'ad_copy'                 => 5,
        'image_generation'        => 20,
        'ai_insights'             => 10,
        'sales_forecast'          => 10,
    ];

    // ── Free tier limits ──────────────────────────────────────────────────
    public const FREE_LIMITS = [
        'blog_posts_per_month'       => 5,
        'seo_analyses_per_day'       => 5,
        'chatbot_messages_per_hour'  => 30,
        'active_workflows'           => 3,
        'images_per_month'           => 0,
        'starting_credits'           => 500,
    ];

    // ── AI provider defaults ──────────────────────────────────────────────
    public const AI_DEFAULTS = [
        'provider'        => 'openai',
        'model'           => 'gpt-4o-mini',
        'temperature'     => 0.7,
        'max_tokens'      => 2048,
        'timeout_seconds' => 60,
    ];

    // ── Supported AI models ───────────────────────────────────────────────
    public const SUPPORTED_MODELS = [
        'openai' => [
            'gpt-4o'        => 'GPT-4o (Most capable)',
            'gpt-4o-mini'   => 'GPT-4o Mini (Fastest, cheapest)',
            'gpt-4-turbo'   => 'GPT-4 Turbo',
            'gpt-3.5-turbo' => 'GPT-3.5 Turbo (Legacy)',
            'o1-mini'       => 'o1 Mini (Reasoning)',
        ],
        'anthropic' => [
            'claude-3-5-sonnet-20241022' => 'Claude 3.5 Sonnet (Best)',
            'claude-3-5-haiku-20241022'  => 'Claude 3.5 Haiku (Fast)',
            'claude-3-opus-20240229'     => 'Claude 3 Opus (Powerful)',
            'claude-3-haiku-20240307'    => 'Claude 3 Haiku (Economy)',
        ],
        'local' => [
            'llama3.2'       => 'Llama 3.2 (Recommended)',
            'llama3.1'       => 'Llama 3.1',
            'mistral'        => 'Mistral 7B',
            'codellama'      => 'CodeLlama',
            'phi3'           => 'Phi-3',
            'gemma2'         => 'Gemma 2',
        ],
    ];

    // ── Social platforms ──────────────────────────────────────────────────
    public const SOCIAL_PLATFORMS = [
        'facebook'  => [ 'label' => 'Facebook',   'max_chars' => 63206,  'icon' => 'facebook' ],
        'instagram' => [ 'label' => 'Instagram',  'max_chars' => 2200,   'icon' => 'instagram' ],
        'linkedin'  => [ 'label' => 'LinkedIn',   'max_chars' => 3000,   'icon' => 'linkedin' ],
        'twitter'   => [ 'label' => 'Twitter / X', 'max_chars' => 280,   'icon' => 'twitter' ],
        'pinterest' => [ 'label' => 'Pinterest',  'max_chars' => 500,    'icon' => 'pinterest' ],
    ];

    // ── Workflow triggers ─────────────────────────────────────────────────
    public const MAX_WORKFLOW_NODES = 50;
    public const MAX_WORKFLOW_STEPS = 20;

    // ── Cache TTLs (seconds) ──────────────────────────────────────────────
    public const CACHE_TTL = [
        'dashboard'          => 900,    // 15 min
        'seo_analysis'       => 43200,  // 12 hr
        'link_suggestions'   => 21600,  // 6 hr
        'upsell_recs'        => 21600,  // 6 hr
        'ai_insights'        => 21600,  // 6 hr
        'license_status'     => 86400,  // 24 hr
        'kb_stats'           => 3600,   // 1 hr
        'workflow_triggers'  => 300,    // 5 min
        'embeddings'         => 604800, // 7 days
    ];

    // ── Database table version ────────────────────────────────────────────
    public const DB_VERSION = '1.0.0';

    // ── Pagination defaults ───────────────────────────────────────────────
    public const PER_PAGE_DEFAULT = 20;
    public const PER_PAGE_MAX     = 100;

    /**
     * Get credit cost for an action.
     */
    public static function credit_cost( string $action ): int {
        return self::CREDIT_COSTS[ $action ] ?? 1;
    }

    /**
     * Get all supported models for a provider.
     *
     * @return array<string,string>
     */
    public static function models_for( string $provider ): array {
        return self::SUPPORTED_MODELS[ $provider ] ?? [];
    }

    /**
     * Check if a model is valid for a provider.
     */
    public static function is_valid_model( string $provider, string $model ): bool {
        return isset( self::SUPPORTED_MODELS[ $provider ][ $model ] );
    }
}
