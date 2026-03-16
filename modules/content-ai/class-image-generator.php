<?php
/**
 * Image Generator – AI image generation and WordPress media library integration.
 *
 * @package AIBAWP\Modules\ContentAi
 */

declare(strict_types=1);

namespace AIBAWP\Modules\ContentAi;

use AIBAWP\Includes\PluginCore;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class ImageGenerator {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Generate an image and optionally add it to the media library.
     *
     * @param array{
     *   prompt?: string,
     *   post_id?: int,
     *   size?: string,
     *   quality?: string,
     *   style?: string,
     *   save_to_media?: bool
     * } $params
     *
     * @return array{url: string, attachment_id: int|null}
     */
    public function generate( array $params ): array {
        $prompt    = sanitize_textarea_field( $params['prompt'] ?? '' );
        $post_id   = absint( $params['post_id']  ?? 0 );
        $save      = (bool) ( $params['save_to_media'] ?? true );

        if ( empty( $prompt ) && $post_id ) {
            $post   = get_post( $post_id );
            $prompt = $this->build_prompt_from_post( $post );
        }

        if ( empty( $prompt ) ) {
            throw new \InvalidArgumentException( 'Image prompt is required.' );
        }

        $url = $this->plugin->ai()->generate_image( $prompt, [
            'size'    => $params['size']    ?? '1024x1024',
            'quality' => $params['quality'] ?? 'standard',
            'style'   => $params['style']   ?? 'natural',
        ] );

        if ( empty( $url ) ) {
            throw new \RuntimeException( 'Image generation returned empty URL.' );
        }

        $attachment_id = null;

        if ( $save ) {
            $attachment_id = $this->save_to_media_library( $url, $prompt, $post_id );
        }

        if ( $post_id && $attachment_id && ! has_post_thumbnail( $post_id ) ) {
            set_post_thumbnail( $post_id, $attachment_id );
        }

        return [
            'url'           => $url,
            'attachment_id' => $attachment_id,
        ];
    }

    /** Build an image prompt from a post title and excerpt. */
    private function build_prompt_from_post( ?\WP_Post $post ): string {
        if ( ! $post ) {
            return '';
        }

        $title   = $post->post_title;
        $excerpt = wp_strip_all_tags( get_the_excerpt( $post ) );

        return "Professional blog featured image for an article titled '{$title}'. {$excerpt}. " .
               "Photorealistic, high quality, suitable for a professional website. No text overlays.";
    }

    /** Download image URL and add to WordPress Media Library. */
    private function save_to_media_library( string $url, string $title, int $post_id = 0 ): ?int {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        // Download to temp file.
        $tmp = download_url( $url );
        if ( is_wp_error( $tmp ) ) {
            return null;
        }

        $file_array = [
            'name'     => sanitize_file_name( substr( $title, 0, 50 ) . '-' . uniqid() . '.png' ),
            'tmp_name' => $tmp,
        ];

        $attachment_id = media_handle_sideload( $file_array, $post_id, $title );

        if ( is_wp_error( $attachment_id ) ) {
            @unlink( $tmp ); // phpcs:ignore
            return null;
        }

        update_post_meta( $attachment_id, '_aibawp_ai_generated', true );
        update_post_meta( $attachment_id, '_aibawp_image_prompt', $title );

        return $attachment_id;
    }
}
