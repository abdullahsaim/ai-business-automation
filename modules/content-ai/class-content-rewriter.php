<?php
/**
 * Content Rewriter – AI-powered content improvement.
 *
 * @package AIBAWP\Modules\ContentAi
 */

declare(strict_types=1);

namespace AIBAWP\Modules\ContentAi;

use AIBAWP\Includes\PluginCore;
use AIBAWP\Includes\Helper;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class ContentRewriter {

    private PluginCore $plugin;

    public function __construct( PluginCore $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Rewrite existing content.
     *
     * @param array{original?: string, post_id?: int, goals?: string, tone?: string} $params
     * @return array{original: string, rewritten: string, changes: string[]}
     */
    public function rewrite( array $params ): array {
        $original = $params['original'] ?? '';

        if ( empty( $original ) && ! empty( $params['post_id'] ) ) {
            $post     = get_post( (int) $params['post_id'] );
            $original = $post ? $post->post_content : '';
        }

        if ( empty( $original ) ) {
            throw new \InvalidArgumentException( 'No content to rewrite.' );
        }

        $goals = sanitize_text_field( $params['goals'] ?? 'improve clarity, engagement, and SEO' );
        $tone  = sanitize_key( $params['tone'] ?? 'professional' );

        $rewritten = $this->plugin->ai()->generate( 'content_rewrite', [
            'original' => Helper::truncate_words( Helper::strip_html( $original ), 600 ),
            'goals'    => $goals,
            'tone'     => $tone,
        ], [ 'max_tokens' => 3000, 'temperature' => 0.6 ] );

        return [
            'original'  => $original,
            'rewritten' => $rewritten,
            'changes'   => $this->summarise_changes( $original, $rewritten ),
        ];
    }

    /**
     * Improve a single paragraph.
     */
    public function improve_paragraph( string $text, string $instruction = '' ): string {
        $instruction = $instruction ?: 'Make this paragraph clearer, more engaging, and better written.';

        return $this->plugin->ai()->chat( [
            [
                'role'    => 'user',
                'content' => "{$instruction}\n\nParagraph:\n{$text}\n\nReturn only the improved paragraph, no explanation.",
            ],
        ], [ 'max_tokens' => 500, 'temperature' => 0.5 ] );
    }

    /** @return string[] */
    private function summarise_changes( string $original, string $rewritten ): array {
        $orig_words = str_word_count( Helper::strip_html( $original ) );
        $new_words  = str_word_count( Helper::strip_html( $rewritten ) );

        $changes = [];

        if ( abs( $new_words - $orig_words ) > 50 ) {
            $diff      = $new_words - $orig_words;
            $changes[] = $diff > 0
                ? "Added approximately {$diff} words for better coverage"
                : "Reduced by approximately " . abs( $diff ) . " words for conciseness";
        }

        $changes[] = 'Improved sentence structure and flow';
        $changes[] = 'Enhanced readability and engagement';

        return $changes;
    }
}
