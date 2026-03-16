<?php
/**
 * Unit tests for EncryptionService.
 *
 * @package AIBAWP\Tests\Unit
 */

declare(strict_types=1);

namespace AIBAWP\Tests\Unit;

use AIBAWP\Services\EncryptionService;
use PHPUnit\Framework\TestCase;

class EncryptionServiceTest extends TestCase {

    private EncryptionService $service;

    protected function setUp(): void {
        // Define WordPress constants needed for key derivation.
        if ( ! defined( 'AUTH_KEY' ) ) {
            define( 'AUTH_KEY', 'test-auth-key-for-phpunit' );
        }
        if ( ! defined( 'SECURE_AUTH_KEY' ) ) {
            define( 'SECURE_AUTH_KEY', 'test-secure-auth-key-for-phpunit' );
        }

        $this->service = new EncryptionService();
    }

    public function test_encrypt_returns_non_empty_string(): void {
        $encrypted = $this->service->encrypt( 'sk-test-api-key-1234' );
        $this->assertNotEmpty( $encrypted );
        $this->assertNotSame( 'sk-test-api-key-1234', $encrypted );
    }

    public function test_decrypt_reverses_encryption(): void {
        $original  = 'sk-test12345abcdef';
        $encrypted = $this->service->encrypt( $original );
        $decrypted = $this->service->decrypt( $encrypted );

        $this->assertSame( $original, $decrypted );
    }

    public function test_encrypt_empty_string_returns_empty(): void {
        $this->assertSame( '', $this->service->encrypt( '' ) );
    }

    public function test_decrypt_empty_string_returns_empty(): void {
        $this->assertSame( '', $this->service->decrypt( '' ) );
    }

    public function test_decrypt_invalid_data_returns_empty(): void {
        $result = $this->service->decrypt( 'not-valid-base64-or-ciphertext' );
        $this->assertSame( '', $result );
    }

    public function test_two_encryptions_of_same_value_differ(): void {
        // Each encryption should use a different random IV.
        $val = 'api-key-test';
        $e1  = $this->service->encrypt( $val );
        $e2  = $this->service->encrypt( $val );

        $this->assertNotSame( $e1, $e2 );
        $this->assertSame( $val, $this->service->decrypt( $e1 ) );
        $this->assertSame( $val, $this->service->decrypt( $e2 ) );
    }

    public function test_mask_hides_most_of_key(): void {
        $key    = 'sk-abcdefghijklmnopqrstuvwxyz1234';
        $masked = $this->service->mask( $key );

        $this->assertStringEndsWith( '1234', $masked );
        $this->assertStringContainsString( '***', $masked );
        $this->assertSame( strlen( $key ), strlen( $masked ) );
    }

    public function test_mask_short_key(): void {
        $masked = $this->service->mask( 'abcd' );
        $this->assertSame( '****', $masked );
    }

    public function test_encrypt_long_key(): void {
        $long_key = str_repeat( 'sk-test', 50 );
        $enc      = $this->service->encrypt( $long_key );
        $dec      = $this->service->decrypt( $enc );

        $this->assertSame( $long_key, $dec );
    }
}
