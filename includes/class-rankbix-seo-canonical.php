<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_Canonical {

    public function __construct() {
        remove_action( 'wp_head', 'rel_canonical' );
        add_action( 'wp_head', [ $this, 'output_canonical' ], 2 );
        add_action( 'template_redirect', [ $this, 'maybe_redirect_attachment' ], 1 );
        add_filter( 'the_content_feed', [ $this, 'add_feed_source_link' ] );
        add_filter( 'the_excerpt_rss',  [ $this, 'add_feed_source_link' ] );
    }

    /**
     * Sites that copy posts from the RSS feed copy this line too, so the copy links back to the original.
     * Only runs inside feeds, and only when the setting is on.
     */
    public function add_feed_source_link( $content ) {
        if ( ! is_feed() || ! get_option( 'rankbix_seo_rss_source_link', 0 ) ) return $content;
        $post = get_post();
        if ( ! $post instanceof WP_Post ) return $content;
        $line = sprintf(
            /* translators: 1: link to the post, 2: link to the site */
            __( 'The post %1$s appeared first on %2$s.', 'rankbix-seo' ),
            '<a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>',
            '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>'
        );
        /**
         * Filter the "appeared first on" line added to RSS items. Return an empty string to add nothing.
         *
         * @param string  $line HTML line.
         * @param WP_Post $post The post in the feed.
         */
        $line = (string) apply_filters( 'rankbix_seo_rss_source_link', $line, $post );
        return '' === $line ? $content : $content . '<p>' . $line . '</p>';
    }

    /**
     * Attachment pages are thin pages with one image. When the setting is on, send visitors and
     * search engines to the post the file belongs to, or to the file itself when it has no published parent.
     */
    public function maybe_redirect_attachment(): void {
        if ( ! is_attachment() || ! get_option( 'rankbix_seo_attachment_redirect', 0 ) ) return;
        $attachment = get_queried_object();
        if ( ! $attachment instanceof WP_Post ) return;

        $parent = $attachment->post_parent ? get_post( $attachment->post_parent ) : null;
        if ( $parent instanceof WP_Post && 'publish' === $parent->post_status && ! post_password_required( $parent ) ) {
            $url = get_permalink( $parent );
        } else {
            $url = wp_get_attachment_url( $attachment->ID );
        }
        /**
         * Filter where an attachment page redirects to. Return an empty string to keep the page.
         *
         * @param string|false $url        Target URL.
         * @param WP_Post      $attachment The attachment.
         */
        $url = apply_filters( 'rankbix_seo_attachment_redirect_url', $url, $attachment );
        if ( $url ) {
            // Not wp_safe_redirect(): media is often served from a CDN or offload host, which it would refuse.
            wp_redirect( $url, 301, 'Rank Bix SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- URL comes from WordPress (permalink or attachment URL)
            exit;
        }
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
            $obj = get_queried_object();
            $url = $obj ? get_term_link( $obj ) : '';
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
