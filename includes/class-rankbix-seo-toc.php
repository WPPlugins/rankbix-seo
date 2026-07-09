<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_TOC {

    public function __construct() {
        add_shortcode( 'rankbix_seo_toc',  [ $this, 'render_shortcode' ] );
        add_filter( 'the_content',        [ $this, 'add_heading_ids' ], 15 );
        add_filter( 'the_content',        [ $this, 'maybe_auto_insert' ], 20 );
        add_action( 'wp',                 [ $this, 'maybe_enqueue_style' ] );
    }

    public function maybe_enqueue_style(): void {
        if ( ! is_singular() ) return;
        $post = get_queried_object();
        if ( ! $post instanceof WP_Post ) return;
        $auto      = get_post_meta( $post->ID, '_rankbix_seo_toc_enabled', true ) === '1';
        $shortcode = has_shortcode( $post->post_content, 'rankbix_seo_toc' );
        if ( $auto || $shortcode ) {
            add_action( 'wp_enqueue_scripts', function () {
                wp_enqueue_style( 'rankbix-seo-toc', RANKBIX_SEO_URL . 'assets/css/toc.css', [], RANKBIX_SEO_VERSION );
            } );
        }
    }

    public function add_heading_ids( ?string $content ): string {
        if ( ! $content ) return (string) $content;
        if ( ! is_singular() ) return $content;
        $used_ids = [];
        return preg_replace_callback(
            '/<(h[2-4])([^>]*)>(.*?)<\/h[2-4]>/is',
            function ( $m ) use ( &$used_ids ) {
                if ( strpos( $m[2], 'id=' ) !== false ) return $m[0];
                $id    = $this->slugify( wp_strip_all_tags( $m[3] ) );
                $base  = $id;
                $count = 1;
                while ( in_array( $id, $used_ids, true ) ) {
                    $id = $base . '-' . $count++;
                }
                $used_ids[] = $id;
                return '<' . $m[1] . $m[2] . ' id="' . esc_attr( $id ) . '">' . $m[3] . '</' . $m[1] . '>';
            },
            $content
        );
    }

    public function render_shortcode( array $atts ): string {
        global $post;
        if ( ! $post ) return '';
        $meta_title = get_post_meta( $post->ID, '_rankbix_seo_toc_title', true ) ?: 'Table of Contents';
        $atts = shortcode_atts( [ 'title' => $meta_title, 'depth' => 3, 'min' => 2 ], $atts );
        return $this->build_toc( $post->post_content, (int) $atts['depth'], (int) $atts['min'], $atts['title'] );
    }

    public function maybe_auto_insert( ?string $content ): string {
        if ( ! $content ) return (string) $content;
        if ( ! is_singular() ) return $content;
        global $post;
        if ( ! $post ) return $content;
        if ( get_post_meta( $post->ID, '_rankbix_seo_toc_enabled', true ) !== '1' ) return $content;
        if ( has_shortcode( $content, 'rankbix_seo_toc' ) ) return $content;
        $title = get_post_meta( $post->ID, '_rankbix_seo_toc_title', true ) ?: 'Table of Contents';
        $toc   = $this->build_toc( $content, 3, 2, $title );
        if ( ! $toc ) return $content;
        // Find the first <p> or <p ...> (Gutenberg adds class attributes).
        if ( preg_match( '/<p[\s>]/i', $content, $m, PREG_OFFSET_CAPTURE ) ) {
            $pos = $m[0][1];
            return substr( $content, 0, $pos ) . $toc . substr( $content, $pos );
        }
        return $toc . $content;
    }

    public function build_toc( string $content, int $depth = 3, int $min = 2, string $title = 'Table of Contents' ): string {
        $headings = $this->extract_headings( $content, $depth );
        if ( count( $headings ) < $min ) return '';

        $used_ids    = [];
        $html        = '<div class="rankbix-seo-toc" id="rankbix-seo-toc">';
        if ( $title ) $html .= '<div class="rankbix-seo-toc-title">' . esc_html( $title ) . '</div>';
        $html       .= '<ol class="rankbix-seo-toc-list">';
        $prev_level  = 2;
        $open_levels = 0;

        foreach ( $headings as $h ) {
            $level = (int) $h['level'];
            $text  = wp_strip_all_tags( $h['text'] );
            $id    = $this->slugify( $text );
            $base  = $id;
            $count = 1;
            while ( in_array( $id, $used_ids, true ) ) {
                $id = $base . '-' . $count++;
            }
            $used_ids[] = $id;

            if ( $level > $prev_level ) {
                $html .= '<ol>';
                $open_levels++;
            } elseif ( $level < $prev_level && $open_levels > 0 ) {
                $levels_to_close = min( $prev_level - $level, $open_levels );
                for ( $i = 0; $i < $levels_to_close; $i++ ) {
                    $html .= '</ol>';
                    $open_levels--;
                }
            }
            $html      .= '<li><a href="#' . esc_attr( $id ) . '">' . esc_html( $text ) . '</a></li>';
            $prev_level = $level;
        }
        while ( $open_levels-- > 0 ) {
            $html .= '</ol>';
        }
        $html .= '</ol></div>';

        return $html;
    }

    private function extract_headings( string $content, int $depth = 3 ): array {
        $headings = [];
        $max      = min( $depth + 1, 4 );
        preg_match_all( '/<(h[2-' . $max . '])[^>]*>(.*?)<\/h[2-' . $max . ']>/is', $content, $matches, PREG_SET_ORDER );
        foreach ( $matches as $m ) {
            $headings[] = [ 'level' => (int) substr( $m[1], 1 ), 'text' => $m[2] ];
        }
        return $headings;
    }

    private function slugify( string $text ): string {
        $text = mb_strtolower( remove_accents( trim( $text ) ) );
        $text = preg_replace( '/[^a-z0-9\s-]/', '', $text );
        $text = preg_replace( '/[\s-]+/', '-', $text );
        return trim( $text, '-' ) ?: 'section';
    }
}
