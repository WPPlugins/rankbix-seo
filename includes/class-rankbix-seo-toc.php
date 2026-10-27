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
        $shortcode = has_shortcode( $post->post_content, 'rankbix_seo_toc' ) || has_block( 'rankbix-seo/toc', $post );
        if ( $auto || $shortcode ) {
            $collapsible = get_post_meta( $post->ID, '_rankbix_seo_toc_collapsible', true ) === '1';
            add_action( 'wp_enqueue_scripts', function () use ( $collapsible ) {
                wp_enqueue_style( 'rankbix-seo-toc', RANKBIX_SEO_URL . 'assets/css/toc.css', [], RANKBIX_SEO_VERSION );
                if ( $collapsible ) {
                    wp_enqueue_script( 'rankbix-seo-toc', RANKBIX_SEO_URL . 'assets/js/toc.js', [], RANKBIX_SEO_VERSION, true );
                }
            } );
        }
    }

    public function add_heading_ids( ?string $content ): string {
        if ( ! $content ) return (string) $content;
        if ( ! is_singular() ) return $content;
        global $post;
        $post_id  = $post ? (int) $post->ID : 0;
        $headings = $this->heading_ids( $content, $post_id );
        if ( ! $headings ) return $content;
        $i = 0;
        return preg_replace_callback(
            $this->heading_pattern( self::id_levels( $post_id ) ),
            function ( $m ) use ( $headings, &$i ) {
                $h = $headings[ $i++ ] ?? null;
                if ( ! $h || $h['has_id'] ) return $m[0];
                return '<' . $m[1] . $m[2] . ' id="' . esc_attr( $h['id'] ) . '">' . $m[3] . '</' . $m[1] . '>';
            },
            $content
        );
    }

    /** Heading levels that get an id (rankbix_seo_toc_heading_levels, default h2 to h6). */
    private static function id_levels( int $post_id ): array {
        $levels = (array) apply_filters( 'rankbix_seo_toc_heading_levels', range( 2, 6 ), $post_id );
        $levels = array_values( array_unique( array_filter( array_map( 'intval', $levels ), static fn( $l ) => $l >= 1 && $l <= 6 ) ) );
        sort( $levels );
        return $levels;
    }

    private function heading_pattern( array $levels ): string {
        $tags = implode( '|', array_map( static fn( $l ) => 'h' . $l, $levels ?: [ 2 ] ) );
        return '/<(' . $tags . ')([^>]*)>(.*?)<\/(?:' . $tags . ')>/is';
    }

    /**
     * Every heading in the content with the id it has or will get. The headings and the table of contents
     * both use this list, so a link always lands on its heading: an id the heading already has (such as a
     * block editor anchor) is kept and linked to, and repeated titles are numbered the same way in both.
     *
     * @return array<int, array{level: int, text: string, id: string, has_id: bool}>
     */
    private function heading_ids( string $content, int $post_id ): array {
        $levels = self::id_levels( $post_id );
        if ( ! $levels ) return [];
        preg_match_all( $this->heading_pattern( $levels ), $content, $matches, PREG_SET_ORDER );
        $list = [];
        $used = [];
        foreach ( $matches as $m ) {
            $own = preg_match( '/\sid\s*=\s*(["\'])([^"\']+)\1/i', $m[2], $idm ) ? $idm[2] : '';
            if ( '' !== $own ) $used[ $own ] = true; // existing ids are taken first, so a new one never repeats them
            $list[] = [ 'level' => (int) substr( $m[1], 1 ), 'text' => $m[3], 'id' => $own, 'has_id' => '' !== $own ];
        }
        foreach ( $list as &$h ) {
            if ( $h['has_id'] ) continue;
            $base = $this->slugify( wp_strip_all_tags( $h['text'] ) );
            $id   = $base;
            $n    = 1;
            while ( isset( $used[ $id ] ) ) $id = $base . '-' . $n++;
            $used[ $id ] = true;
            $h['id']     = $id;
        }
        unset( $h );
        return $list;
    }

    public function render_shortcode( array $atts ): string {
        global $post;
        if ( ! $post ) return '';
        $meta_title = get_post_meta( $post->ID, '_rankbix_seo_toc_title', true ) ?: 'Table of Contents';
        $meta_cols  = (int) ( get_post_meta( $post->ID, '_rankbix_seo_toc_columns', true ) ?: 1 );
        $meta_coll  = get_post_meta( $post->ID, '_rankbix_seo_toc_collapsible', true ) === '1';
        $atts = shortcode_atts( [ 'title' => $meta_title, 'depth' => 3, 'min' => 2, 'columns' => $meta_cols ], $atts );
        return $this->build_toc( $post->post_content, (int) $atts['depth'], (int) $atts['min'], $atts['title'], max( 1, min( 3, (int) $atts['columns'] ) ), $meta_coll, $post->ID );
    }

    public function maybe_auto_insert( ?string $content ): string {
        if ( ! $content ) return (string) $content;
        if ( ! is_singular() ) return $content;
        global $post;
        if ( ! $post ) return $content;
        if ( get_post_meta( $post->ID, '_rankbix_seo_toc_enabled', true ) !== '1' ) return $content;
        if ( has_shortcode( $content, 'rankbix_seo_toc' ) || has_block( 'rankbix-seo/toc', $post ) ) return $content;
        $title = get_post_meta( $post->ID, '_rankbix_seo_toc_title', true ) ?: 'Table of Contents';
        $cols  = (int) ( get_post_meta( $post->ID, '_rankbix_seo_toc_columns', true ) ?: 1 );
        $coll  = get_post_meta( $post->ID, '_rankbix_seo_toc_collapsible', true ) === '1';
        $toc   = $this->build_toc( $content, 3, 2, $title, $cols, $coll, $post->ID );
        if ( ! $toc ) return $content;
        // Find the first <p> or <p ...> (Gutenberg adds class attributes).
        if ( preg_match( '/<p[\s>]/i', $content, $m, PREG_OFFSET_CAPTURE ) ) {
            $pos = $m[0][1];
            return substr( $content, 0, $pos ) . $toc . substr( $content, $pos );
        }
        return $toc . $content;
    }

    public function build_toc( string $content, int $depth = 3, int $min = 2, string $title = 'Table of Contents', int $cols = 1, bool $collapsible = false, int $post_id = 0 ): string {
        $default_levels = range( 2, min( 1 + $depth, 6 ) );
        $levels         = array_map( 'intval', (array) apply_filters( 'rankbix_seo_toc_heading_levels', $default_levels, $post_id ) );
        // Ids come from the whole page (as the headings get them), then the list keeps the TOC's levels.
        $headings       = array_values( array_filter( $this->heading_ids( $content, $post_id ), static fn( $h ) => in_array( $h['level'], $levels, true ) ) );

        $exclude = (array) apply_filters( 'rankbix_seo_toc_exclude_patterns', [], $post_id );
        if ( ! empty( $exclude ) ) {
            $headings = array_values( array_filter( $headings, function ( $h ) use ( $exclude ) {
                $text = wp_strip_all_tags( $h['text'] );
                foreach ( $exclude as $pat ) {
                    if ( $pat !== '' && stripos( $text, $pat ) !== false ) return false;
                }
                return true;
            } ) );
        }

        if ( count( $headings ) < $min ) return '';

        $inline_style = (string) apply_filters( 'rankbix_seo_toc_inline_style', '', $post_id );
        $style_attr   = '' !== $inline_style ? ' style="' . esc_attr( $inline_style ) . '"' : '';

        $col_class  = $cols >= 2 ? ' cols-' . $cols : '';
        $coll_class = $collapsible ? ' collapsible' : '';
        $html       = '<div class="rankbix-seo-toc' . $col_class . $coll_class . '" id="rankbix-seo-toc"' . $style_attr . '>';

        if ( $title ) {
            $chevron = '<svg class="rbs-toc-chevron" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';
            if ( $collapsible ) {
                $html .= '<button class="rankbix-seo-toc-title" aria-expanded="true" aria-controls="rankbix-seo-toc-body" onclick="rbsTocToggle(this)">'
                    . esc_html( $title ) . $chevron . '</button>';
            } else {
                $html .= '<div class="rankbix-seo-toc-title">' . esc_html( $title ) . '</div>';
            }
        }

        if ( $collapsible ) $html .= '<div class="rankbix-seo-toc-body" id="rankbix-seo-toc-body">';
        $html .= '<ol class="rankbix-seo-toc-list">';
        $prev_level  = 2;
        $open_levels = 0;

        foreach ( $headings as $h ) {
            $level = (int) $h['level'];
            $text  = wp_strip_all_tags( $h['text'] );
            $id    = $h['id'];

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
        $html .= '</ol>';
        if ( $collapsible ) $html .= '</div>';
        $html .= '</div>';

        return $html;
    }

    private function slugify( string $text ): string {
        $text = mb_strtolower( remove_accents( trim( $text ) ) );
        $text = preg_replace( '/[^a-z0-9\s-]/', '', $text );
        $text = preg_replace( '/[\s-]+/', '-', $text );
        return trim( $text, '-' ) ?: 'section';
    }
}
