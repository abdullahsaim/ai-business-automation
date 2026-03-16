<?php
/**
 * OpenAI Adapter – wraps OpenAI REST API.
 *
 * Supports: GPT-4o, GPT-4o-mini, o1, DALL-E 3, text-embedding-3-small.
 *
 * @package AIBAWP\Services\Ai
 */

declare(strict_types=1);

namespace AIBAWP\Services\Ai;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class OpenAiAdapter implements AiProviderInterface {

    private const BASE_URL       = 'https://api.openai.com/v1';
    private const EMBED_MODEL    = 'text-embedding-3-small';
    private const IMAGE_MODEL    = 'dall-e-3';

    private string $api_key;
    private string $model;
    private int    $timeout;

    public function __construct( string $api_key, string $model = 'gpt-4o-mini', int $timeout = 60 ) {
        $this->api_key = $api_key;
        $this->model   = $model;
        $this->timeout = $timeout;
    }

    // ── Interface Methods ─────────────────────────────────────────────────────

    public function complete( string $prompt, array $opts = [] ): string {
        return $this->chat( [ [ 'role' => 'user', 'content' => $prompt ] ], $opts );
    }

    public function chat( array $messages, array $opts = [] ): string {
        $body = array_merge( [
            'model'       => $opts['model'] ?? $this->model,
            'messages'    => $messages,
            'max_tokens'  => $opts['max_tokens'] ?? 2048,
            'temperature' => $opts['temperature'] ?? 0.7,
        ], $this->extract_extra_opts( $opts ) );

        if ( ! empty( $opts['system'] ) ) {
            array_unshift( $body['messages'], [
                'role'    => 'system',
                'content' => $opts['system'],
            ] );
        }

        $response = $this->post( '/chat/completions', $body );

        return $response['choices'][0]['message']['content'] ?? '';
    }

    public function embed( string $text ): array {
        $response = $this->post( '/embeddings', [
            'model' => self::EMBED_MODEL,
            'input' => $text,
        ] );

        return $response['data'][0]['embedding'] ?? [];
    }

    public function generate_image( string $prompt, array $opts = [] ): string {
        $response = $this->post( '/images/generations', [
            'model'   => self::IMAGE_MODEL,
            'prompt'  => $prompt,
            'n'       => 1,
            'size'    => $opts['size'] ?? '1024x1024',
            'quality' => $opts['quality'] ?? 'standard',
            'style'   => $opts['style'] ?? 'natural',
        ] );

        return $response['data'][0]['url'] ?? '';
    }

    public function count_tokens( string $text ): int {
        // Approximation: 1 token ≈ 4 characters for English.
        return (int) ceil( mb_strlen( $text ) / 4 );
    }

    public function get_available_models(): array {
        return [
            'gpt-4o',
            'gpt-4o-mini',
            'gpt-4-turbo',
            'gpt-3.5-turbo',
            'o1-mini',
        ];
    }

    public function validate_api_key( string $key ): bool {
        $response = wp_remote_get( self::BASE_URL . '/models', [
            'headers' => $this->headers( $key ),
            'timeout' => 10,
        ] );

        if ( is_wp_error( $response ) ) {
            return false;
        }

        return 200 === wp_remote_retrieve_response_code( $response );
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
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . ( $key ?: $this->api_key ),
        ];
    }

    /**
     * @param \WP_Error|array<mixed> $response
     * @return array<string,mixed>
     */
    private function parse_response( mixed $response, string $endpoint ): array {
        if ( is_wp_error( $response ) ) {
            throw new \RuntimeException(
                'OpenAI request failed: ' . $response->get_error_message()
            );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code >= 400 ) {
            $error = $body['error']['message'] ?? "HTTP {$code} on {$endpoint}";
            throw new \RuntimeException( 'OpenAI API error: ' . $error );
        }

        return (array) $body;
    }

    /** Extract non-standard opts to pass through. */
    private function extract_extra_opts( array $opts ): array {
        $skip = [ 'model', 'max_tokens', 'temperature', 'system' ];
        return array_diff_key( $opts, array_flip( $skip ) );
    }
}
