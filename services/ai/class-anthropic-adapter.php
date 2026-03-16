<?php
/**
 * Anthropic Adapter – wraps Anthropic Messages API.
 *
 * Supports: Claude 3.5 Sonnet, Claude 3 Opus, Claude 3 Haiku.
 *
 * @package AIBAWP\Services\Ai
 */

declare(strict_types=1);

namespace AIBAWP\Services\Ai;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class AnthropicAdapter implements AiProviderInterface {

    private const BASE_URL      = 'https://api.anthropic.com/v1';
    private const API_VERSION   = '2023-06-01';

    private string $api_key;
    private string $model;
    private int    $timeout;

    public function __construct( string $api_key, string $model = 'claude-3-5-sonnet-20241022', int $timeout = 60 ) {
        $this->api_key = $api_key;
        $this->model   = $model;
        $this->timeout = $timeout;
    }

    // ── Interface Methods ─────────────────────────────────────────────────────

    public function complete( string $prompt, array $opts = [] ): string {
        return $this->chat( [ [ 'role' => 'user', 'content' => $prompt ] ], $opts );
    }

    public function chat( array $messages, array $opts = [] ): string {
        // Anthropic separates system prompt from messages array.
        $system   = $opts['system'] ?? '';
        $filtered = array_filter( $messages, fn( $m ) => $m['role'] !== 'system' );

        $body = [
            'model'      => $opts['model'] ?? $this->model,
            'messages'   => array_values( $filtered ),
            'max_tokens' => $opts['max_tokens'] ?? 2048,
        ];

        if ( ! empty( $system ) ) {
            $body['system'] = $system;
        }
        if ( isset( $opts['temperature'] ) ) {
            $body['temperature'] = (float) $opts['temperature'];
        }

        $response = $this->post( '/messages', $body );

        // Anthropic returns content as array of blocks.
        $content = $response['content'] ?? [];
        foreach ( $content as $block ) {
            if ( ( $block['type'] ?? '' ) === 'text' ) {
                return $block['text'] ?? '';
            }
        }

        return '';
    }

    /**
     * Anthropic does not natively expose an embeddings endpoint.
     * Fall back to a simple bag-of-words stub; configure OpenAI for embeddings.
     *
     * @return float[]
     */
    public function embed( string $text ): array {
        // When Anthropic releases an embeddings API this method will be updated.
        // For now, return empty array – AiService will fall back to OpenAI embeddings.
        return [];
    }

    /**
     * Anthropic does not provide image generation.
     * Returns empty string – callers should use OpenAI DALL-E or Stability AI.
     */
    public function generate_image( string $prompt, array $opts = [] ): string {
        return '';
    }

    public function count_tokens( string $text ): int {
        return (int) ceil( mb_strlen( $text ) / 4 );
    }

    public function get_available_models(): array {
        return [
            'claude-3-5-sonnet-20241022',
            'claude-3-5-haiku-20241022',
            'claude-3-opus-20240229',
            'claude-3-sonnet-20240229',
            'claude-3-haiku-20240307',
        ];
    }

    public function validate_api_key( string $key ): bool {
        // Send a minimal request.
        $response = wp_remote_post( self::BASE_URL . '/messages', [
            'headers' => $this->headers( $key ),
            'body'    => wp_json_encode( [
                'model'      => 'claude-3-haiku-20240307',
                'max_tokens' => 1,
                'messages'   => [ [ 'role' => 'user', 'content' => 'Hi' ] ],
            ] ),
            'timeout' => 10,
        ] );

        if ( is_wp_error( $response ) ) {
            return false;
        }

        $code = wp_remote_retrieve_response_code( $response );
        return $code === 200 || $code === 400; // 400 = bad request but key is valid.
    }

    public function get_model(): string {
        return $this->model;
    }

    // ── HTTP Helpers ──────────────────────────────────────────────────────────

    /** @param array<string,mixed> $body */
    private function post( string $endpoint, array $body ): array {
        $response = wp_remote_post( self::BASE_URL . $endpoint, [
            'headers' => $this->headers(),
            'body'    => wp_json_encode( $body ),
            'timeout' => $this->timeout,
        ] );

        return $this->parse_response( $response, $endpoint );
    }

    /** @return array<string,string> */
    private function headers( string $key = '' ): array {
        return [
            'Content-Type'      => 'application/json',
            'x-api-key'         => $key ?: $this->api_key,
            'anthropic-version' => self::API_VERSION,
        ];
    }

    /** @param \WP_Error|array<mixed> $response */
    private function parse_response( mixed $response, string $endpoint ): array {
        if ( is_wp_error( $response ) ) {
            throw new \RuntimeException(
                'Anthropic request failed: ' . $response->get_error_message()
            );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code >= 400 ) {
            $error = $body['error']['message'] ?? "HTTP {$code} on {$endpoint}";
            throw new \RuntimeException( 'Anthropic API error: ' . $error );
        }

        return (array) $body;
    }
}
