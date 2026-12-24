<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_Keywords {

    public function __construct() {
        // Intentionally empty  -  keyword analysis logic lives in RankBixSEO_Meta (AJAX handler).
        // This class exists as an extension point for future standalone analysis features.
    }

    /**
     * Run basic on-page checks for a keyword against a post.
     * Returns an array of result arrays with 'pass' and 'text' keys.
     *
     * @param  WP_Post $post
     * @param  string  $keyword
     * @return array
     */
    public static function analyse( WP_Post $post, string $keyword ): array {
        $kw      = mb_strtolower( trim( $keyword ) );
        $content = RankBixSEO_ContentExtract::get( $post->ID, $post );
        $title   = get_post_meta( $post->ID, '_rankbix_seo_title', true ) ?: get_the_title( $post );
        $desc    = get_post_meta( $post->ID, '_rankbix_seo_description', true );
        $results = [];

        $results[] = [
            'pass' => strpos( mb_strtolower( $title ), $kw ) !== false,
            'text' => 'Keyword in SEO title',
        ];
        $results[] = [
            'pass' => strpos( mb_strtolower( $desc ), $kw ) !== false,
            'text' => 'Keyword in meta description',
        ];
        $results[] = [
            'pass' => RankBixSEO_Meta::slug_has_keyword( $post->post_name, $kw ), // same rule as the SEO score
            'text' => 'Keyword in URL slug',
        ];

        $word_count = RankBixSEO_ContentExtract::word_count( $content );
        $results[]  = [
            'pass' => $word_count >= 300,
            'text' => "Content length ($word_count words, aim for 300+)",
        ];

        return $results;
    }
}
