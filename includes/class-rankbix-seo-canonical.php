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
        if ( ! RankBixSEO_Meta::frontend_enabled() ) {
            rel_canonical(); // WordPress's own canonical, which Rank Bix normally replaces
            return;
        }
        $url = self::current_url();
        if ( $url ) {
            echo '<link rel="canonical" href="' . esc_url( $url ) . '">' . "\n";
        }
    }

    /**
     * Page N of an archive, built from the clean archive address (never from the request, so tracking
     * parameters such as ?utm_source= are not copied into the canonical).
     */
    private static function paged_url( string $base, int $paged ): string {
        global $wp_rewrite;
        if ( $paged < 2 || '' === $base ) return $base;
        if ( $wp_rewrite instanceof WP_Rewrite && $wp_rewrite->using_permalinks() ) {
            return trailingslashit( $base ) . user_trailingslashit( $wp_rewrite->pagination_base . '/' . $paged, 'paged' );
        }
        return add_query_arg( 'paged', $paged, $base );
    }

    /** A link function's result as a URL, or '' when it failed (get_term_link() can return a WP_Error). */
    private static function link( $url ): string {
        return is_string( $url ) ? $url : '';
    }

    /** The canonical URL of the current page ('' when it has none). Open Graph uses it for og:url. */
    public static function current_url(): string {
        $paged = max( 1, (int) get_query_var( 'paged' ) );

        if ( is_singular() ) {
            global $post;
            $custom = $post instanceof WP_Post ? (string) get_post_meta( $post->ID, '_rankbix_seo_canonical', true ) : '';
            // A page with a post list on /page/2/. On a static front page WordPress keeps that number in "page"
            // (the <!--nextpage--> variable), and its own canonical would then give /2/, which is a 404.
            $split     = (int) get_query_var( 'page' );
            $list_page = $paged > 1 ? $paged : 0;
            if ( ! $list_page && $split > 1 && is_front_page() && $post instanceof WP_Post && false === strpos( $post->post_content, '<!--nextpage-->' ) ) {
                $list_page = $split;
            }
            if ( '' !== $custom ) {
                $url = $custom;
            } elseif ( $list_page && $post instanceof WP_Post ) {
                $url = self::paged_url( self::link( get_permalink( $post ) ), $list_page );
            } else {
                // WordPress's own canonical: handles posts split with <!--nextpage--> and comment pages.
                $url = $post instanceof WP_Post ? ( self::link( wp_get_canonical_url( $post ) ) ?: self::link( get_permalink( $post ) ) ) : '';
            }
        } elseif ( is_search() ) {
            // Search results are not meant to be indexed: no canonical (they carry noindex instead).
            $url = '';
        } elseif ( is_home() && ! is_front_page() ) {
            // The posts page of a site with a static front page (for example /blog/).
            $url = self::paged_url( self::link( get_permalink( (int) get_option( 'page_for_posts' ) ) ), $paged );
        } elseif ( is_front_page() ) {
            $url = self::paged_url( home_url( '/' ), $paged );
        } elseif ( is_category() || is_tag() || is_tax() ) {
            $term = get_queried_object();
            $url  = $term instanceof WP_Term ? self::paged_url( self::link( get_term_link( $term ) ), $paged ) : '';
        } elseif ( is_post_type_archive() ) {
            $obj = get_queried_object();
            $url = $obj instanceof WP_Post_Type ? self::paged_url( self::link( get_post_type_archive_link( $obj->name ) ), $paged ) : '';
        } elseif ( is_year() ) {
            $url = self::paged_url( get_year_link( (int) get_query_var( 'year' ) ), $paged );
        } elseif ( is_month() ) {
            $url = self::paged_url( get_month_link( (int) get_query_var( 'year' ), (int) get_query_var( 'monthnum' ) ), $paged );
        } elseif ( is_day() ) {
            $url = self::paged_url( get_day_link( (int) get_query_var( 'year' ), (int) get_query_var( 'monthnum' ), (int) get_query_var( 'day' ) ), $paged );
        } elseif ( is_author() ) {
            $author = get_queried_object();
            $url    = $author instanceof WP_User ? self::paged_url( get_author_posts_url( $author->ID ), $paged ) : '';
        } elseif ( is_archive() ) {
            $obj = get_queried_object();
            $url = $obj instanceof WP_Term ? self::paged_url( self::link( get_term_link( $obj ) ), $paged ) : '';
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
