<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_OpenGraph {

    public function __construct() {
        add_action( 'wp_head', [ $this, 'output_tags' ], 2 );
    }

    public function output_tags(): void {
        foreach ( $this->get_og_data() as $property => $content ) {
            if ( empty( $content ) ) continue;
            $attr = strpos( $property, 'twitter:' ) === 0 ? 'name' : 'property';
            echo '<meta ' . esc_attr( $attr ) . '="' . esc_attr( $property ) . '" content="' . esc_attr( $content ) . '">' . "\n";
        }

        /**
         * Fires after RankBix SEO outputs all Open Graph / Twitter meta tags.
         *
         * @since 1.3.0
         */
        do_action( 'rankbix_seo_og_after' );
    }

    private function get_og_data(): array {
        $meta         = new RankBixSEO_Meta();
        $title        = $meta->get_title();
        $desc         = $meta->get_description();
        $sitename     = get_bloginfo( 'name' );
        $twitter_card = get_option( 'rankbix_seo_twitter_card', 'summary_large_image' );

        /**
         * Filter the og:type value.
         *
         * @since 1.3.0
         * @param string $og_type 'article' for single posts, 'website' otherwise.
         */
        $og_type = (string) apply_filters( 'rankbix_seo_og_type', is_singular( 'post' ) ? 'article' : 'website' );

        /**
         * Filter the Open Graph image data array.
         *
         * @since 1.3.0
         * @param array|null $image Associative array with keys 'url', 'width', 'height', or null.
         */
        $image = apply_filters( 'rankbix_seo_og_image', $this->get_og_image() );

        $tags = [
            'og:type'             => $og_type,
            'og:title'            => $title,
            'og:description'      => $desc,
            'og:url'              => $this->get_current_url(),
            'og:site_name'        => $sitename,
            'og:locale'           => get_locale(),
            'twitter:card'        => $twitter_card,
            'twitter:title'       => $title,
            'twitter:description' => $desc,
        ];

        if ( $image ) {
            $tags['og:image']        = $image['url'];
            $tags['og:image:width']  = $image['width'];
            $tags['og:image:height'] = $image['height'];
            $tags['twitter:image']   = $image['url'];
        }

        if ( $og_type === 'article' && is_singular() ) {
            global $post;
            $tags['article:published_time'] = get_the_date( 'c', $post );
            $tags['article:modified_time']  = get_the_modified_date( 'c', $post );
            $cats = get_the_category( $post->ID );
            if ( $cats ) {
                $tags['article:section'] = $cats[0]->name;
            }
        }

        $twitter_site = get_option( 'rankbix_seo_twitter_site', '' );
        if ( $twitter_site ) {
            $tags['twitter:site'] = $twitter_site;
        }

        $fb_app_id = get_option( 'rankbix_seo_fb_app_id', '' );
        if ( $fb_app_id ) {
            $tags['fb:app_id'] = $fb_app_id;
        }

        /**
         * Filter the complete Open Graph / Twitter Cards tags array before output.
         * Keys are property names (e.g. 'og:title'), values are content strings.
         * Add, remove, or modify any tag here.
         *
         * @since 1.3.0
         * @param array        $tags  The full associative array of OG/Twitter tags.
         * @param WP_Post|null $post  Current post, or null on non-singular pages.
         */
        return (array) apply_filters( 'rankbix_seo_og_tags', $tags, $post ?? null );
    }

    public function get_og_image(): ?array {
        if ( is_singular() ) {
            global $post;

            $custom_id = get_post_meta( $post->ID, '_rankbix_seo_og_image_id', true );
            if ( $custom_id ) return $this->image_data( (int) $custom_id );

            if ( has_post_thumbnail( $post ) ) {
                return $this->image_data( get_post_thumbnail_id( $post ) );
            }

            $first = $this->get_first_content_image( $post->post_content );
            if ( $first ) return $first;
        }

        $default_id = get_option( 'rankbix_seo_og_default_image', '' );
        if ( $default_id ) {
            if ( is_numeric( $default_id ) ) {
                // The site-wide default image is the same on every page: cache its URL and size.
                $cached = get_transient( 'rankbix_seo_og_default_img' );
                if ( is_array( $cached ) && (int) ( $cached['id'] ?? 0 ) === (int) $default_id ) {
                    $data = $cached['data'];
                } else {
                    $data = $this->image_data( (int) $default_id );
                    set_transient( 'rankbix_seo_og_default_img', [ 'id' => (int) $default_id, 'data' => $data ] );
                }
            } else {
                $data = [ 'url' => esc_url( $default_id ), 'width' => 1200, 'height' => 630 ];
            }
            if ( $data ) return $data;
        }

        return null;
    }

    private function get_first_content_image( string $content ): ?array {
        if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $content, $matches ) ) {
            // The wp-image-{ID} class WordPress adds avoids attachment_url_to_postid(), a slow unindexed search.
            $id = preg_match( '/\bwp-image-(\d+)\b/', $matches[0], $id_match ) ? (int) $id_match[1] : attachment_url_to_postid( $matches[1] );
            if ( $id ) return $this->image_data( $id );
            return [ 'url' => esc_url( $matches[1] ), 'width' => 1200, 'height' => 630 ];
        }
        return null;
    }

    private function image_data( int $id ): ?array {
        $img = wp_get_attachment_image_src( $id, 'large' );
        if ( ! $img ) return null;
        return [ 'url' => $img[0], 'width' => $img[1], 'height' => $img[2] ];
    }

    private function get_current_url(): string {
        global $wp;
        return home_url( add_query_arg( [], $wp->request ) );
    }
}
