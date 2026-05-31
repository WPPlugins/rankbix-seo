<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_Canonical {

    public function __construct() {
        remove_action( 'wp_head', 'rel_canonical' );
        add_action( 'wp_head', [ $this, 'output_canonical' ], 2 );
    }

    public function output_canonical(): void {
        $url = $this->get_canonical_url();
        if ( $url ) {
            echo '<link rel="canonical" href="' . esc_url( $url ) . '">' . "\n";
        }
    }

    private function get_canonical_url(): string {
        if ( is_singular() ) {
            global $post;
            $custom = get_post_meta( $post->ID, '_rankbix_seo_canonical', true );
            if ( $custom ) $url = $custom;
            else {
                $paged = get_query_var( 'paged' );
                $url   = $paged > 1 ? get_pagenum_link( $paged ) : get_permalink( $post );
            }
        } elseif ( is_home() || is_front_page() ) {
            $url = home_url( '/' );
        } elseif ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            $url  = $term ? get_term_link( $term ) : '';
        } elseif ( is_search() ) {
            $url = get_search_link();
        } elseif ( is_post_type_archive() ) {
            $url = get_post_type_archive_link( get_queried_object()->name ) ?: '';
        } elseif ( is_year() ) {
            $url = get_year_link( (int) get_query_var( 'year' ) );
        } elseif ( is_month() ) {
            $url = get_month_link( (int) get_query_var( 'year' ), (int) get_query_var( 'monthnum' ) );
        } elseif ( is_day() ) {
            $url = get_day_link( (int) get_query_var( 'year' ), (int) get_query_var( 'monthnum' ), (int) get_query_var( 'day' ) );
        } elseif ( is_author() ) {
            $author = get_queried_object();
            $url    = $author ? get_author_posts_url( $author->ID ) : '';
        } elseif ( is_archive() ) {
            // Generic fallback for any other archive type.
            $url = (string) get_queried_object_id() ? '' : '';
        } else {
            $url = '';
        }

        /**
         * Filter the canonical URL output by RankBix SEO.
         * Return an empty string to suppress the canonical tag entirely.
         *
         * @since 1.3.0
         * @param string       $url  The resolved canonical URL.
         * @param WP_Post|null $post Current post object, or null on archives/home.
         */
        return (string) apply_filters( 'rankbix_seo_canonical_url', $url, $post ?? null );
    }
}
