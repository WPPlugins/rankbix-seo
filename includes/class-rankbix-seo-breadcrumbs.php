<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RankBixSEO_Breadcrumbs {

    public function __construct() {
        add_shortcode( 'rankbix_seo_breadcrumbs', [ $this, 'shortcode' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
    }

    public function enqueue_assets(): void {
        wp_enqueue_style( 'rankbix-seo-frontend', RANKBIX_SEO_URL . 'assets/css/frontend.css', [], RANKBIX_SEO_VERSION );
    }

    public function shortcode(): string {
        return $this->render();
    }

    public function render(): string {
        /**
         * Filter the breadcrumb separator string.
         *
         * @since 1.3.0
         * @param string $sep The separator between breadcrumb items.
         */
        $sep_raw   = (string) apply_filters( 'rankbix_seo_breadcrumb_separator', get_option( 'rankbix_seo_breadcrumb_sep', ' &rsaquo; ' ) );
        $sep       = html_entity_decode( $sep_raw, ENT_QUOTES, 'UTF-8' );
        $parts = [];

        $parts[] = '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>';

        if ( is_singular() ) {
            global $post;
            if ( is_singular( 'post' ) ) {
                $cats = get_the_category( $post->ID );
                if ( $cats ) {
                    $cat       = $cats[0];
                    $ancestors = [];
                    while ( $cat->parent ) {
                        $parent = get_category( $cat->parent );
                        if ( ! $parent || is_wp_error( $parent ) ) {
                            break;
                        }
                        $ancestors[] = $parent;
                        $cat         = $parent;
                    }
                    foreach ( array_reverse( $ancestors ) as $anc ) {
                        $parts[] = '<a href="' . esc_url( get_category_link( $anc ) ) . '">' . esc_html( $anc->name ) . '</a>';
                    }
                    $parts[] = '<a href="' . esc_url( get_category_link( $cats[0] ) ) . '">' . esc_html( $cats[0]->name ) . '</a>';
                }
            } elseif ( $post->post_parent ) {
                $ancestors = array_reverse( get_post_ancestors( $post ) );
                foreach ( $ancestors as $ancestor_id ) {
                    $parts[] = '<a href="' . esc_url( get_permalink( $ancestor_id ) ) . '">' . esc_html( get_the_title( $ancestor_id ) ?: __( 'Untitled', 'rankbix-seo' ) ) . '</a>';
                }
            }
            $parts[] = '<span class="current">' . esc_html( get_the_title( $post ) ?: __( 'Untitled', 'rankbix-seo' ) ) . '</span>';

        } elseif ( is_category() || is_tag() || is_tax() ) {
            $parts[] = '<span class="current">' . esc_html( single_term_title( '', false ) ) . '</span>';

        } elseif ( is_search() ) {
            /* translators: %s: search query. */
            $parts[] = '<span class="current">' . esc_html( sprintf( __( 'Search: %s', 'rankbix-seo' ), get_search_query() ) ) . '</span>';

        } elseif ( is_404() ) {
            $parts[] = '<span class="current">' . esc_html__( 'Page Not Found', 'rankbix-seo' ) . '</span>';

        } elseif ( is_author() ) {
            $parts[] = '<span class="current">' . esc_html( get_the_author() ) . '</span>';
        }

        /**
         * Filter the breadcrumb items array before it is rendered to HTML.
         * Each item is an HTML string (an <a> tag or <span class="current">).
         * You can prepend, append, or remove items here.
         *
         * @since 1.3.0
         * @param string[] $parts Array of HTML breadcrumb item strings.
         * @param string   $sep   The separator string.
         */
        $parts = (array) apply_filters( 'rankbix_seo_breadcrumb_items', $parts, $sep );

        if ( count( $parts ) < 2 ) return '';

        // Render items without inline separators; add a data-sep attribute to each <li>
        $list_items = array_map( function( $item ) use ( $sep ) {
            return '<li data-sep="' . esc_attr( $sep ) . '">' . $item . '</li>';
        }, $parts );

        $html = '<nav class="rankbix-seo-breadcrumbs" aria-label="Breadcrumb" data-sep="' . esc_attr( $sep ) . '"><ol>'
            . implode( '', $list_items )
            . '</ol></nav>';

        /**
         * Filter the final breadcrumb HTML string.
         *
         * @since 1.3.0
         * @param string   $html  The rendered breadcrumb HTML.
         * @param string[] $parts The breadcrumb item strings.
         * @param string   $sep   The separator string.
         */
        return (string) apply_filters( 'rankbix_seo_breadcrumb_html', $html, $parts, $sep );
    }
}

function rankbix_seo_breadcrumbs(): void {
    $bc = new RankBixSEO_Breadcrumbs();
    echo wp_kses_post( $bc->render() );
}
