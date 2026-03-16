<?php
/**
 * AI Provider Interface – all adapters must implement this.
 *
 * @package AIBAWP\Services\Ai
 */

declare(strict_types=1);

namespace AIBAWP\Services\Ai;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface AiProviderInterface {

    /**
     * Single-turn text completion.
     *
     * @param array<string,mixed> $opts  e.g. max_tokens, temperature, system
     */
    public function complete( string $prompt, array $opts = [] ): string;

    /**
     * Multi-turn chat completion.
     *
     * @param array<array{role:string,content:string}> $messages
     * @param array<string,mixed>                      $opts
     */
    public function chat( array $messages, array $opts = [] ): string;

    /**
     * Generate a vector embedding for the given text.
     *
     * @return float[]
     */
    public function embed( string $text ): array;

    /**
     * Generate an image and return a URL or base64 data URI.
     *
     * @param array<string,mixed> $opts  e.g. size, quality, style
     */
    public function generate_image( string $prompt, array $opts = [] ): string;

    /**
     * Estimate token count for a string (model-dependent).
     */
    public function count_tokens( string $text ): int;

    /**
     * Return available model IDs for this provider.
     *
     * @return string[]
     */
    public function get_available_models(): array;

    /**
     * Validate the API key with a lightweight probe request.
     */
    public function validate_api_key( string $key ): bool;

    /**
     * Get the currently configured model string.
     */
    public function get_model(): string;
}
