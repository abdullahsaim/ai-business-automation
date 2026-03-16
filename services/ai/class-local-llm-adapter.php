<?php
/**
 * Local LLM Adapter – OpenAI-compatible endpoint (Ollama, LM Studio, vLLM).
 *
 * @package AIBAWP\Services\Ai
 */

declare(strict_types=1);

namespace AIBAWP\Services\Ai;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class LocalLlmAdapter implements AiProviderInterface {

    private string $base_url;
    private string $model;
    private int    $timeout;
    private string $api_key; // Optional, some local setups require it.

    public function __construct(
        string $base_url = 'http://localhost:11434/v1',
        string $model    = 'llama3.2',
        int    $timeout  = 120,
        string $api_key  = 'ollama'
    ) {
        $this->base_url = rtrim( $base_url, '/' );
        $this->model    = $model;
        $this->timeout  = $timeout;
        $this->api_key  = $api_key;
    }

    public function complete( string $prompt, array $opts = [] ): string {
        return $this->chat( [ [ 'role' => 'user', 'content' => $prompt ] ], $opts );
    }

    public function chat( array $messages, array $opts = [] ): string {
        if ( ! empty( $opts['system'] ) ) {
            array_unshift( $messages, [ 'role' => 'system', 'content' => $opts['system'] ] );
        }

        $body = [
            'model'       => $opts['model'] ?? $this->model,
            'messages'    => $messages,
            'max_tokens'  => $opts['max_tokens'] ?? 2048,
            'temperature' => $opts['temperature'] ?? 0.7,
            'stream'      => false,
        ];

        $response = $this->post( '/chat/completions', $body );

        return $response['choices'][0]['message']['content'] ?? '';
    }

    public function embed( string $text ): array {
        $response = $this->post( '/embeddings', [
            'model' => $this->model,
            'input' => $text,
        ] );

        return $response['data'][0]['embedding'] ?? [];
    }

    public function generate_image( string $prompt, array $opts = [] ): string {
        // Local LLMs generally don't support image generation.
        return '';
    }

    public function count_tokens( string $text ): int {
        return (int) ceil( mb_strlen( $text ) / 4 );
    }

    public function get_available_models(): array {
        $response = wp_remote_get( $this->base_url . '/models', [
            'headers' => $this->headers(),
            'timeout' => 5,
        ] );

        if ( is_wp_error( $response ) ) {
            return [ $this->model ];
        }

        $body   = json_decode( wp_remote_retrieve_body( $response ), true );
        $models = array_column( $body['data'] ?? [], 'id' );

        return ! empty( $models ) ? $models : [ $this->model ];
    }

    public function validate_api_key( string $key ): bool {
        $response = wp_remote_get( $this->base_url . '/models', [
            'headers' => $this->headers( $key ),
            'timeout' => 5,
        ] );

        return ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200;
    }

    public function get_model(): string {
        return $this->model;
    }

    // ── HTTP Helpers ──────────────────────────────────────────────────────────

    private function post( string $endpoint, array $body ): array {
        $response = wp_remote_post( $this->base_url . $endpoint, [
            'headers' => $this->headers(),
            'body'    => wp_json_encode( $body ),
            'timeout' => $this->timeout,
        ] );

        if ( is_wp_error( $response ) ) {
            throw new \RuntimeException( 'Local LLM error: ' . $response->get_error_message() );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code >= 400 ) {
            throw new \RuntimeException( "Local LLM HTTP {$code}: " . ( $data['error']['message'] ?? 'Unknown error' ) );
        }

        return (array) $data;
    }

    private function headers( string $key = '' ): array {
        return [
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . ( $key ?: $this->api_key ),
        ];
    }
}
