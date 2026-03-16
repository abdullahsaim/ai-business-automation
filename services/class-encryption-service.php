<?php
/**
 * Encryption Service – AES-256-GCM encryption for API keys.
 *
 * @package AIBAWP\Services
 */

declare(strict_types=1);

namespace AIBAWP\Services;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class EncryptionService {

    private string $key;
    private const CIPHER = 'aes-256-gcm';

    public function __construct() {
        // Derive key from WordPress secret keys so it's site-specific.
        $secret      = defined( 'AUTH_KEY' ) ? AUTH_KEY : 'fallback-key-change-me';
        $secret_auth = defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : 'fallback-secure-key';
        $this->key   = hash( 'sha256', $secret . $secret_auth, true );
    }

    /**
     * Encrypt a string using AES-256-GCM.
     */
    public function encrypt( string $data ): string {
        if ( empty( $data ) ) {
            return '';
        }

        $iv_length = openssl_cipher_iv_length( self::CIPHER );
        $iv        = random_bytes( $iv_length );
        $tag       = '';

        $encrypted = openssl_encrypt(
            $data,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            16
        );

        if ( false === $encrypted ) {
            throw new \RuntimeException( 'Encryption failed.' );
        }

        return base64_encode( $iv . $tag . $encrypted );
    }

    /**
     * Decrypt an AES-256-GCM encrypted string.
     */
    public function decrypt( string $data ): string {
        if ( empty( $data ) ) {
            return '';
        }

        $decoded = base64_decode( $data, true );
        if ( false === $decoded ) {
            return '';
        }

        $iv_length = openssl_cipher_iv_length( self::CIPHER );
        $iv        = substr( $decoded, 0, $iv_length );
        $tag       = substr( $decoded, $iv_length, 16 );
        $ciphertext = substr( $decoded, $iv_length + 16 );

        $decrypted = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        return false !== $decrypted ? $decrypted : '';
    }

    /**
     * Mask an API key for display (show last 4 chars only).
     */
    public function mask( string $key ): string {
        if ( strlen( $key ) <= 4 ) {
            return str_repeat( '*', strlen( $key ) );
        }
        return str_repeat( '*', strlen( $key ) - 4 ) . substr( $key, -4 );
    }
}
