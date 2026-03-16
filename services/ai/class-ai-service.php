<?php
/**
 * AI Service – provider-agnostic orchestrator for all AI operations.
 *
 * @package AIBAWP\Services\Ai
 */

declare(strict_types=1);

namespace AIBAWP\Services\Ai;

use AIBAWP\Services\CacheService;
use AIBAWP\Services\EncryptionService;
use AIBAWP\Database\DbManager;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class AiService {

    private EncryptionService $encryption;
    private CacheService      $cache;
    private ?AiProviderInterface $provider      = null;
    private ?AiProviderInterface $embed_provider = null; // May differ from chat provider.

    public function __construct( EncryptionService $encryption, CacheService $cache ) {
        $this->encryption = $encryption;
        $this->cache      = $cache;
    }

    // ── Provider Resolution ───────────────────────────────────────────────────

    /**
     * Get the configured provider (lazy-initialised).
     */
    public function provider(): AiProviderInterface {
        if ( null === $this->provider ) {
            $this->provider = $this->build_provider();
        }
        return $this->provider;
    }

    /**
     * Get embedding provider (defaults to OpenAI for best quality).
     */
    public function embed_provider(): AiProviderInterface {
        if ( null === $this->embed_provider ) {
            $key = $this->get_api_key( 'openai' );
            if ( ! empty( $key ) ) {
                $this->embed_provider = new OpenAiAdapter( $key, 'gpt-4o-mini' );
            } else {
                $this->embed_provider = $this->provider();
            }
        }
        return $this->embed_provider;
    }

    private function build_provider(): AiProviderInterface {
        $settings = get_option( 'aibawp_settings', [] );
        $provider = $settings['ai_provider'] ?? 'openai';
        $model    = $settings['ai_model']    ?? 'gpt-4o-mini';

        return match ( $provider ) {
            'anthropic' => new AnthropicAdapter(
                $this->get_api_key( 'anthropic' ),
                $model
            ),
            'local' => new LocalLlmAdapter(
                $settings['local_llm_url']    ?? 'http://localhost:11434/v1',
                $settings['local_llm_model']  ?? 'llama3.2',
                120,
                $settings['local_llm_key']    ?? 'ollama'
            ),
            default => new OpenAiAdapter(
                $this->get_api_key( 'openai' ),
                $model
            ),
        };
    }

    // ── Core AI Methods ───────────────────────────────────────────────────────

    /**
     * Generate text using a named prompt template.
     *
     * @param array<string,string> $vars  Template variables.
     * @param array<string,mixed>  $opts  Provider options.
     */
    public function generate( string $template, array $vars = [], array $opts = [] ): string {
        $prompt = $this->render_template( $template, $vars );

        /**
         * Filter the AI prompt before it is sent.
         *
         * @param string $prompt   Final prompt string.
         * @param string $template Template name.
         * @param array  $vars     Template variables.
         */
        $prompt = (string) apply_filters( 'aibawp_ai_prompt_template', $prompt, $template, $vars );

        return $this->chat_with_logging( $template, [
            [ 'role' => 'user', 'content' => $prompt ],
        ], $opts );
    }

    /**
     * Run a chat conversation.
     *
     * @param array<array{role:string,content:string}> $messages
     * @param array<string,mixed>                      $opts
     */
    public function chat( array $messages, array $opts = [] ): string {
        return $this->chat_with_logging( 'chat', $messages, $opts );
    }

    /**
     * Get embedding vector for a text string.
     *
     * @return float[]
     */
    public function embed( string $text ): array {
        $cache_key = 'embed_' . md5( $text );
        $cached    = $this->cache->get( $cache_key );
        if ( null !== $cached ) {
            return $cached;
        }

        $vector = $this->embed_provider()->embed( $text );

        if ( ! empty( $vector ) ) {
            $this->cache->set( $cache_key, $vector, 7 * DAY_IN_SECONDS );
        }

        return $vector;
    }

    /**
     * Generate an image.
     *
     * @param array<string,mixed> $opts
     */
    public function generate_image( string $prompt, array $opts = [] ): string {
        /**
         * @param string $provider  Override image provider.
         */
        $image_provider_name = apply_filters( 'aibawp_image_provider', 'openai' );

        $key    = $this->get_api_key( $image_provider_name );
        $adapter = ! empty( $key ) ? new OpenAiAdapter( $key, 'gpt-4o-mini' ) : $this->provider();

        $url = $adapter->generate_image( $prompt, $opts );

        $this->log_request( 'image_generation', 0, 0, 20 );

        return $url;
    }

    // ── Prompt Templates ─────────────────────────────────────────────────────

    /**
     * Render a prompt template with variables.
     */
    private function render_template( string $template_name, array $vars ): string {
        $templates = $this->get_templates();

        $template = $templates[ $template_name ] ?? $template_name;

        foreach ( $vars as $key => $value ) {
            $template = str_replace( "{{$key}}", (string) $value, $template );
        }

        return $template;
    }

    /**
     * Return all built-in prompt templates.
     *
     * @return array<string,string>
     */
    private function get_templates(): array {
        return [

            'blog_post' =>
                "You are an expert content writer. Write a comprehensive, SEO-optimized blog post.\n\n" .
                "Title: {title}\n" .
                "Target keyword: {keyword}\n" .
                "Tone: {tone}\n" .
                "Target audience: {audience}\n" .
                "Word count: approximately {word_count} words\n\n" .
                "Requirements:\n" .
                "- Use the target keyword naturally 3-5 times\n" .
                "- Include an engaging introduction\n" .
                "- Use H2 and H3 subheadings\n" .
                "- Include a conclusion with a call to action\n" .
                "- Write in HTML format with proper heading tags\n" .
                "- Do not include the main title in the output (it will be set separately)\n\n" .
                "Additional context: {context}",

            'product_description' =>
                "You are an e-commerce copywriter. Write a compelling product description.\n\n" .
                "Product name: {product_name}\n" .
                "Category: {category}\n" .
                "Key features: {features}\n" .
                "Target customer: {target_customer}\n" .
                "Tone: {tone}\n\n" .
                "Write:\n" .
                "1. A short punchy opening sentence (1-2 lines)\n" .
                "2. 3-5 key benefit bullet points\n" .
                "3. A paragraph with technical details\n" .
                "4. A closing call to action\n\n" .
                "Format as HTML. Be persuasive but honest.",

            'meta_generator' =>
                "Generate an SEO-optimized meta title and meta description for a web page.\n\n" .
                "Page title: {title}\n" .
                "Page content summary: {content_summary}\n" .
                "Focus keyword: {keyword}\n" .
                "Business name: {business_name}\n\n" .
                "Return ONLY valid JSON in this exact format:\n" .
                '{"meta_title": "max 60 chars", "meta_description": "max 160 chars"}',

            'seo_suggestions' =>
                "Analyze this content for SEO and provide actionable improvement suggestions.\n\n" .
                "Content: {content}\n" .
                "Focus keyword: {keyword}\n" .
                "Current score: {score}/100\n\n" .
                "Return JSON array of suggestions:\n" .
                '[{"type": "warning|error|tip", "message": "...", "priority": 1-5}]',

            'schema_article' =>
                "Generate JSON-LD schema markup for an Article.\n\n" .
                "Title: {title}\n" .
                "Author: {author}\n" .
                "Published: {published_date}\n" .
                "Modified: {modified_date}\n" .
                "Description: {description}\n" .
                "URL: {url}\n" .
                "Image URL: {image_url}\n\n" .
                "Return only the raw JSON-LD object, no explanation.",

            'schema_product' =>
                "Generate JSON-LD schema markup for a Product.\n\n" .
                "Product: {name}\n" .
                "Description: {description}\n" .
                "Price: {price} {currency}\n" .
                "SKU: {sku}\n" .
                "Brand: {brand}\n" .
                "Rating: {rating} ({review_count} reviews)\n" .
                "Availability: {availability}\n\n" .
                "Return only the raw JSON-LD object.",

            'chatbot_response' =>
                "You are a helpful customer support assistant for {business_name}.\n\n" .
                "Use the following knowledge base context to answer the customer's question.\n" .
                "If the answer is not in the context, say so politely and offer to connect them with support.\n" .
                "Keep responses concise, friendly, and helpful.\n\n" .
                "Knowledge base context:\n{context}\n\n" .
                "Conversation history:\n{history}\n\n" .
                "Customer message: {message}",

            'review_response' =>
                "You are a professional business owner responding to a customer review.\n\n" .
                "Business name: {business_name}\n" .
                "Review rating: {rating}/5\n" .
                "Review text: {review_text}\n" .
                "Product/Service: {product_name}\n\n" .
                "Write a professional, genuine response that:\n" .
                "- Thanks the customer by name if available\n" .
                "- Addresses specific points in their review\n" .
                "- For negative reviews: apologises and explains remediation\n" .
                "- For positive reviews: expresses genuine gratitude\n" .
                "- Ends with an appropriate closing\n" .
                "Keep it under 150 words.",

            'social_post' =>
                "Create a {platform} post for this content.\n\n" .
                "Content summary: {content_summary}\n" .
                "Blog/page URL: {url}\n" .
                "Tone: {tone}\n" .
                "Include emojis: {use_emojis}\n\n" .
                "Platform-specific requirements:\n" .
                "- Twitter/X: max 280 chars, punchy\n" .
                "- LinkedIn: professional, 150-300 chars\n" .
                "- Facebook: conversational, 100-250 chars\n" .
                "- Instagram: engaging caption + 5-10 hashtags\n\n" .
                "Return JSON: {\"caption\": \"...\", \"hashtags\": [\"...\"]}\n\n" .
                "Platform: {platform}",

            'email_campaign' =>
                "Write a marketing email campaign.\n\n" .
                "Campaign goal: {goal}\n" .
                "Audience segment: {segment}\n" .
                "Product/Service: {product}\n" .
                "Key offer: {offer}\n" .
                "Tone: {tone}\n\n" .
                "Return JSON:\n" .
                '{"subject": "...", "preheader": "...", "html_body": "...full HTML..."}',

            'keyword_suggestions' =>
                "You are an SEO expert. Suggest target keywords for this content.\n\n" .
                "Topic/URL: {topic}\n" .
                "Business type: {business_type}\n" .
                "Target location: {location}\n" .
                "Current content: {content_snippet}\n\n" .
                "Return JSON array of 10 keywords with metadata:\n" .
                '[{"keyword": "...", "intent": "informational|commercial|transactional|navigational", "difficulty": "low|medium|high", "monthly_searches": "estimated range"}]',

            'content_rewrite' =>
                "Rewrite the following content to improve it.\n\n" .
                "Original content:\n{original}\n\n" .
                "Rewrite goals: {goals}\n" .
                "Target tone: {tone}\n" .
                "Preserve key facts: yes\n\n" .
                "Return only the rewritten content in HTML format. Do not include any preamble.",

            'upsell_recommendations' =>
                "You are an e-commerce recommendation engine.\n\n" .
                "Customer purchased: {purchased_product}\n" .
                "Customer order history: {order_history}\n" .
                "Available products: {available_products}\n\n" .
                "Suggest 3 upsell/cross-sell products with reasoning.\n" .
                "Return JSON:\n" .
                '[{"product_id": 123, "reason": "...", "type": "upsell|cross-sell"}]',

            'abandoned_cart_email' =>
                "Write a personalized abandoned cart recovery email.\n\n" .
                "Customer name: {customer_name}\n" .
                "Cart items: {cart_items}\n" .
                "Cart total: {cart_total}\n" .
                "Business name: {business_name}\n" .
                "Email number in sequence: {email_number} of 3\n\n" .
                "Email 1 (1hr after): gentle reminder\n" .
                "Email 2 (24hr after): add value/urgency\n" .
                "Email 3 (72hr after): last chance with discount offer\n\n" .
                "Return JSON:\n" .
                '{"subject": "...", "preheader": "...", "html_body": "..."}',

            'ad_copy' =>
                "Write {platform} ad copy for:\n\n" .
                "Product/Service: {product}\n" .
                "Key benefit: {benefit}\n" .
                "Target audience: {audience}\n" .
                "Offer: {offer}\n" .
                "Landing page URL: {url}\n\n" .
                "Return JSON with all required fields for {platform} ads:\n" .
                "Google: {\"headlines\": [\"30 chars each x5\"], \"descriptions\": [\"90 chars each x2\"]}\n" .
                "Meta: {\"primary_text\": \"...\", \"headline\": \"40 chars\", \"description\": \"30 chars\"}\n" .
                "LinkedIn: {\"intro_text\": \"...\", \"headline\": \"70 chars\", \"description\": \"100 chars\"}",

            'sales_forecast' =>
                "You are a business analyst. Analyze this sales data and provide a forecast.\n\n" .
                "Historical data (last 12 months):\n{historical_data}\n\n" .
                "Current month: {current_month}\n" .
                "Business context: {context}\n\n" .
                "Provide:\n" .
                "1. Next 3-month forecast with confidence range\n" .
                "2. Key trends identified\n" .
                "3. Seasonal factors\n" .
                "4. Actionable recommendations\n\n" .
                "Return JSON:\n" .
                '{"forecast": [...], "trends": [...], "recommendations": [...]}',
        ];
    }

    // ── Logging & Credit Tracking ─────────────────────────────────────────────

    private function chat_with_logging( string $action_type, array $messages, array $opts ): string {
        /**
         * Fires before any AI API call.
         *
         * @param string $action_type
         * @param array  $messages
         */
        do_action( 'aibawp_before_ai_request', $action_type, $messages );

        $start = microtime( true );

        try {
            $result = $this->provider()->chat( $messages, $opts );
        } catch ( \Throwable $e ) {
            $this->log_request( $action_type, 0, 0, 0, 'error', $e->getMessage() );
            throw $e;
        }

        $latency_ms     = (int) round( ( microtime( true ) - $start ) * 1000 );
        $prompt_tokens  = array_sum( array_map(
            fn( $m ) => $this->provider()->count_tokens( $m['content'] ?? '' ),
            $messages
        ) );
        $response_tokens = $this->provider()->count_tokens( $result );
        $credits         = $this->estimate_credits( $prompt_tokens, $response_tokens );

        $request_id = $this->log_request(
            $action_type,
            $prompt_tokens,
            $response_tokens,
            $credits,
            'success',
            '',
            $latency_ms
        );

        /**
         * Fires after a successful AI API call.
         *
         * @param string $result      The AI response.
         * @param string $action_type
         * @param int    $request_id  DB row ID.
         */
        do_action( 'aibawp_after_ai_request', $result, $action_type, $request_id );

        return $result;
    }

    private function log_request(
        string $action_type,
        int $prompt_tokens,
        int $completion_tokens,
        int $credits,
        string $status = 'success',
        string $error  = '',
        int $latency_ms = 0
    ): int {
        global $wpdb;

        $settings = get_option( 'aibawp_settings', [] );

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prefix . 'aibawp_ai_requests',
            [
                'site_id'            => get_current_blog_id(),
                'user_id'            => get_current_user_id(),
                'provider'           => $settings['ai_provider'] ?? 'openai',
                'model'              => $settings['ai_model']    ?? 'gpt-4o-mini',
                'module'             => $action_type,
                'action_type'        => $action_type,
                'prompt_tokens'      => $prompt_tokens,
                'completion_tokens'  => $completion_tokens,
                'total_tokens'       => $prompt_tokens + $completion_tokens,
                'credits_used'       => $credits,
                'latency_ms'         => $latency_ms,
                'status'             => $status,
                'error_message'      => $error ?: null,
            ],
            [ '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s' ]
        );

        return (int) $wpdb->insert_id;
    }

    private function estimate_credits( int $prompt_tokens, int $completion_tokens ): int {
        // 1 credit ≈ 100 tokens.
        return (int) ceil( ( $prompt_tokens + $completion_tokens ) / 100 );
    }

    // ── Key Management ────────────────────────────────────────────────────────

    private function get_api_key( string $provider ): string {
        $encrypted = get_option( "aibawp_api_key_{$provider}", '' );
        if ( empty( $encrypted ) ) {
            return '';
        }
        return $this->encryption->decrypt( $encrypted );
    }

    /**
     * Store an API key encrypted.
     */
    public function save_api_key( string $provider, string $key ): void {
        update_option(
            "aibawp_api_key_{$provider}",
            $this->encryption->encrypt( $key )
        );
        // Reset provider so it re-initialises with new key.
        $this->provider      = null;
        $this->embed_provider = null;
    }

    /**
     * Test an API key without saving it.
     */
    public function test_api_key( string $provider, string $key ): bool {
        return match ( $provider ) {
            'anthropic' => ( new AnthropicAdapter( $key ) )->validate_api_key( $key ),
            'local'     => ( new LocalLlmAdapter( get_option( 'aibawp_local_llm_url', 'http://localhost:11434/v1' ) ) )->validate_api_key( $key ),
            default     => ( new OpenAiAdapter( $key ) )->validate_api_key( $key ),
        };
    }

    /**
     * Get usage statistics for dashboard.
     *
     * @return array<string,mixed>
     */
    public function get_usage_stats( int $days = 30 ): array {
        global $wpdb;

        $table = $wpdb->prefix . 'aibawp_ai_requests';
        $since = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

        $stats = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT
                    COUNT(*) AS total_requests,
                    SUM(total_tokens) AS total_tokens,
                    SUM(credits_used) AS total_credits,
                    SUM(cost_usd) AS total_cost,
                    AVG(latency_ms) AS avg_latency,
                    SUM(CASE WHEN status = 'error' THEN 1 ELSE 0 END) AS error_count
                FROM {$table}
                WHERE site_id = %d AND created_at >= %s",
                get_current_blog_id(),
                $since
            ),
            ARRAY_A
        );

        $by_module = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT module, COUNT(*) AS requests, SUM(credits_used) AS credits
                FROM {$table}
                WHERE site_id = %d AND created_at >= %s
                GROUP BY module
                ORDER BY credits DESC",
                get_current_blog_id(),
                $since
            ),
            ARRAY_A
        );

        return [
            'totals'    => $stats   ?? [],
            'by_module' => $by_module ?? [],
        ];
    }
}
