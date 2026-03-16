<?php
/**
 * Static helper utilities.
 *
 * @package AIBAWP\Includes
 */

declare(strict_types=1);

namespace AIBAWP\Includes;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Helper {

    /**
     * Return a JSON success response for WP_REST_Response.
     *
     * @param mixed $data
     */
    public static function rest_success( mixed $data, int $status = 200 ): \WP_REST_Response {
        return new \WP_REST_Response( [
            'success' => true,
            'data'    => $data,
        ], $status );
    }

    /**
     * Return a JSON error response.
     */
    public static function rest_error( string $message, string $code = 'error', int $status = 400 ): \WP_Error {
        return new \WP_Error( $code, $message, [ 'status' => $status ] );
    }

    /**
     * Truncate a string to a given word count.
     */
    public static function truncate_words( string $text, int $words = 50 ): string {
        return wp_trim_words( $text, $words );
    }

    /**
     * Estimate token count (rough: 1 token ≈ 4 chars for English).
     */
    public static function estimate_tokens( string $text ): int {
        return (int) ceil( strlen( $text ) / 4 );
    }

    /**
     * Cosine similarity between two float vectors.
     *
     * @param float[] $a
     * @param float[] $b
     */
    public static function cosine_similarity( array $a, array $b ): float {
        $dot   = 0.0;
        $norm_a = 0.0;
        $norm_b = 0.0;

        $len = min( count( $a ), count( $b ) );

        for ( $i = 0; $i < $len; $i++ ) {
            $dot    += $a[ $i ] * $b[ $i ];
            $norm_a += $a[ $i ] ** 2;
            $norm_b += $b[ $i ] ** 2;
        }

        $denom = sqrt( $norm_a ) * sqrt( $norm_b );
        if ( $denom === 0.0 ) {
            return 0.0;
        }

        return $dot / $denom;
    }

    /**
     * Chunk text into segments of ~$max_tokens tokens with overlap.
     *
     * @return string[]
     */
    public static function chunk_text( string $text, int $max_tokens = 512, int $overlap = 50 ): array {
        $words  = explode( ' ', $text );
        $chunks = [];
        $step   = max( 1, $max_tokens - $overlap );

        for ( $i = 0; $i < count( $words ); $i += $step ) {
            $chunk = implode( ' ', array_slice( $words, $i, $max_tokens ) );
            if ( trim( $chunk ) ) {
                $chunks[] = $chunk;
            }
        }

        return $chunks;
    }

    /**
     * Strip HTML and return plain text.
     */
    public static function strip_html( string $html ): string {
        return wp_strip_all_tags( $html );
    }

    /**
     * Generate a secure random token.
     */
    public static function generate_token( int $length = 32 ): string {
        return bin2hex( random_bytes( $length ) );
    }

    /**
     * Calculate Flesch-Kincaid reading ease score.
     */
    public static function flesch_kincaid( string $text ): float {
        $text      = self::strip_html( $text );
        $sentences = max( 1, preg_match_all( '/[.!?]+/', $text, $m ) );
        $words_arr = preg_split( '/\s+/', trim( $text ), -1, PREG_SPLIT_NO_EMPTY );
        $words     = max( 1, count( $words_arr ) );
        $syllables = 0;

        foreach ( $words_arr as $word ) {
            $syllables += max( 1, preg_match_all( '/[aeiouy]+/i', $word, $m ) );
        }

        return 206.835
            - 1.015  * ( $words / $sentences )
            - 84.6   * ( $syllables / $words );
    }

    /**
     * HMAC-SHA256 signature for webhook validation.
     */
    public static function sign( string $payload, string $secret ): string {
        return hash_hmac( 'sha256', $payload, $secret );
    }

    /**
     * Verify webhook signature (constant-time comparison).
     */
    public static function verify_signature( string $payload, string $signature, string $secret ): bool {
        $expected = self::sign( $payload, $secret );
        return hash_equals( $expected, $signature );
    }

    /**
     * Format credits as human-readable string.
     */
    public static function format_credits( int $credits ): string {
        if ( $credits >= 1000000 ) {
            return number_format( $credits / 1000000, 1 ) . 'M';
        }
        if ( $credits >= 1000 ) {
            return number_format( $credits / 1000, 1 ) . 'K';
        }
        return (string) $credits;
    }

    /**
     * Get the WordPress charset collation string.
     */
    public static function db_collate(): string {
        global $wpdb;
        $charset_collate = '';
        if ( ! empty( $wpdb->charset ) ) {
            $charset_collate = "DEFAULT CHARACTER SET {$wpdb->charset}";
        }
        if ( ! empty( $wpdb->collate ) ) {
            $charset_collate .= " COLLATE {$wpdb->collate}";
        }
        return $charset_collate;
    }
}
