<?php
/**
 * Unit tests for the Helper class.
 * These tests do NOT require a WordPress bootstrap.
 *
 * @package AIBAWP\Tests\Unit
 */

declare(strict_types=1);

namespace AIBAWP\Tests\Unit;

use AIBAWP\Includes\Helper;
use PHPUnit\Framework\TestCase;

class HelperTest extends TestCase {

    public function test_estimate_tokens_short_string(): void {
        $tokens = Helper::estimate_tokens( 'Hello world' );
        $this->assertGreaterThan( 0, $tokens );
        $this->assertLessThanOrEqual( 5, $tokens );
    }

    public function test_estimate_tokens_empty(): void {
        $this->assertSame( 0, Helper::estimate_tokens( '' ) );
    }

    public function test_cosine_similarity_identical_vectors(): void {
        $v = [ 1.0, 0.5, 0.25 ];
        $this->assertEqualsWithDelta( 1.0, Helper::cosine_similarity( $v, $v ), 0.0001 );
    }

    public function test_cosine_similarity_orthogonal_vectors(): void {
        $a = [ 1.0, 0.0 ];
        $b = [ 0.0, 1.0 ];
        $this->assertEqualsWithDelta( 0.0, Helper::cosine_similarity( $a, $b ), 0.0001 );
    }

    public function test_cosine_similarity_zero_vector(): void {
        $a = [ 0.0, 0.0 ];
        $b = [ 1.0, 0.5 ];
        $this->assertSame( 0.0, Helper::cosine_similarity( $a, $b ) );
    }

    public function test_chunk_text_splits_correctly(): void {
        $text   = implode( ' ', range( 1, 1000 ) ); // 1000 words
        $chunks = Helper::chunk_text( $text, 100, 10 );

        $this->assertGreaterThan( 1, count( $chunks ) );

        foreach ( $chunks as $chunk ) {
            $word_count = count( explode( ' ', trim( $chunk ) ) );
            $this->assertLessThanOrEqual( 100, $word_count );
        }
    }

    public function test_chunk_text_single_chunk_for_short_text(): void {
        $text   = 'Short text with only a few words.';
        $chunks = Helper::chunk_text( $text, 100, 10 );

        $this->assertCount( 1, $chunks );
        $this->assertStringContainsString( 'Short text', $chunks[0] );
    }

    public function test_generate_token_length(): void {
        $token = Helper::generate_token( 16 );
        $this->assertSame( 32, strlen( $token ) ); // hex = 2 chars per byte
    }

    public function test_generate_token_uniqueness(): void {
        $t1 = Helper::generate_token();
        $t2 = Helper::generate_token();
        $this->assertNotSame( $t1, $t2 );
    }

    public function test_sign_and_verify(): void {
        $payload = 'test-payload-12345';
        $secret  = 'my-secret-key';

        $signature = Helper::sign( $payload, $secret );
        $this->assertTrue( Helper::verify_signature( $payload, $signature, $secret ) );
    }

    public function test_verify_signature_wrong_secret(): void {
        $payload = 'test-payload';
        $sig     = Helper::sign( $payload, 'correct-secret' );

        $this->assertFalse( Helper::verify_signature( $payload, $sig, 'wrong-secret' ) );
    }

    public function test_verify_signature_tampered_payload(): void {
        $payload = 'original-payload';
        $sig     = Helper::sign( $payload, 'secret' );

        $this->assertFalse( Helper::verify_signature( 'tampered-payload', $sig, 'secret' ) );
    }

    public function test_flesch_kincaid_returns_reasonable_score(): void {
        $text  = 'The cat sat on the mat. It was a fat cat. The cat ate a rat.';
        $score = Helper::flesch_kincaid( $text );

        // Simple text should score well (> 60).
        $this->assertGreaterThan( 60.0, $score );
    }

    public function test_format_credits_under_1000(): void {
        $this->assertSame( '500', Helper::format_credits( 500 ) );
    }

    public function test_format_credits_thousands(): void {
        $result = Helper::format_credits( 1500 );
        $this->assertStringContainsString( 'K', $result );
    }

    public function test_format_credits_millions(): void {
        $result = Helper::format_credits( 1500000 );
        $this->assertStringContainsString( 'M', $result );
    }

    public function test_strip_html_removes_tags(): void {
        $html   = '<h1>Hello</h1><p>World <strong>!</strong></p>';
        $result = Helper::strip_html( $html );

        $this->assertStringNotContainsString( '<', $result );
        $this->assertStringContainsString( 'Hello', $result );
        $this->assertStringContainsString( 'World', $result );
    }
}
