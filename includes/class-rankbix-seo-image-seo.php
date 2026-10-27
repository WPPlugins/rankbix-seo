<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_ImageSEO {

    public function __construct() {
        add_filter( 'image_send_to_editor', [ $this, 'fill_missing_alt' ], 10, 8 );
        add_action( 'add_attachment',       [ $this, 'fill_alt_on_upload' ] );
        add_filter( 'the_content',          [ $this, 'fix_content_images' ] );
    }

    /**
     * Fill alt attribute when an image is inserted into the editor via the media dialog.
     */
    public function fill_missing_alt( string $html, int $id ): string {
        if ( ! self::has_alt_text( $html ) ) {
            $alt = $this->get_best_alt( $id );
            if ( $alt ) $html = self::add_alt( $html, $alt );
        }
        return $html;
    }

    /**
     * Whether an <img> tag (or its attributes) has real alt text. alt="" or alt=" " counts as missing,
     * and attributes that merely end in "alt" (data-alt) are ignored.
     */
    private static function has_alt_text( string $html ): bool {
        return (bool) preg_match( '/(?<![\w-])alt\s*=\s*(?:"[^"]*[^"\s][^"]*"|\'[^\']*[^\'\s][^\']*\')/i', $html );
    }

    /** Put alt text on the first <img> in $html, replacing an empty alt. Plain string insert: no regex back-references. */
    private static function add_alt( string $html, string $alt ): string {
        $html = self::strip_empty_alt( $html );
        $pos  = stripos( $html, '<img' );
        return false === $pos ? $html : substr_replace( $html, '<img alt="' . esc_attr( $alt ) . '"', $pos, 4 );
    }

    /** Remove an empty alt attribute, so the filled one is not added twice. */
    private static function strip_empty_alt( string $tag ): string {
        return (string) preg_replace( '/\s*(?<![\w-])alt\s*=\s*(["\'])\s*\1/i', '', $tag );
    }

    /**
     * Pre-fill the alt meta for a newly uploaded image if it is not already set.
     */
    public function fill_alt_on_upload( int $attachment_id ): void {
        if ( ! wp_attachment_is_image( $attachment_id ) ) return;
        if ( get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) return;
        $alt = $this->generate_alt( $attachment_id );
        if ( $alt ) {
            update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
        }
    }

    /**
     * Walk through <img> tags in post content and fill any missing alt or title attributes.
     */
    public function fix_content_images( string $content ): string {
        if ( ! is_singular() || ! $content ) return $content;
        return preg_replace_callback( '/<img([^>]+)>/i', [ $this, 'fix_img_tag' ], $content );
    }

    private function fix_img_tag( array $matches ): string {
        $attrs = $matches[1];
        $tag   = $matches[0];

        $src_match = [];
        preg_match( '/src=["\']([^"\']+)["\']/', $tag, $src_match );

        // Most images already have alt and title, so check first and do no lookup at all for them.
        $needs_alt   = ! self::has_alt_text( $attrs );
        $needs_title = ! preg_match( '/\btitle=/i', $attrs );
        $title_tpl   = $needs_title ? (string) get_option( 'rankbix_seo_img_title_template', '' ) : '';
        if ( ! $needs_alt && ! $needs_title ) return $tag;

        // Resolve the attachment ID only when it is needed. WordPress adds a wp-image-{ID} class to
        // inserted images, which costs nothing to read; attachment_url_to_postid() searches postmeta by
        // value (no index), so it is the fallback and its result is cached for the rest of the request.
        $attachment_id = 0;
        if ( $needs_alt || '' !== $title_tpl ) {
            if ( preg_match( '/\bwp-image-(\d+)\b/', $attrs, $id_match ) ) {
                $attachment_id = (int) $id_match[1];
            } elseif ( ! empty( $src_match[1] ) && self::is_upload_url( $src_match[1] ) ) {
                static $by_url = [];
                if ( ! isset( $by_url[ $src_match[1] ] ) ) $by_url[ $src_match[1] ] = (int) attachment_url_to_postid( $src_match[1] );
                $attachment_id = $by_url[ $src_match[1] ];
            }
        }

        // --- alt ---
        if ( $needs_alt ) {
            $alt = $this->resolve_alt( $attachment_id, $src_match[1] ?? '' );
            if ( $alt ) {
                $tag = self::add_alt( $tag, $alt );
            }
        }

        // --- title ---
        if ( $needs_title ) {
            $title_val = '';
            if ( $title_tpl && $attachment_id ) {
                $att = get_post( $attachment_id );
                $title_val = $att ? $this->apply_template( $title_tpl, $att ) : '';
            }
            if ( ! $title_val ) {
                // Fallback: copy from the alt attribute already in the tag.
                preg_match( '/(?<![\w-])alt=["\']([^"\']+)["\']/', $tag, $alt_m );
                $title_val = $alt_m[1] ?? '';
            }
            if ( $title_val ) {
                $tag = str_replace( '<img', '<img title="' . esc_attr( $title_val ) . '"', $tag );
            }
        }

        return $tag;
    }

    /** Only files in the uploads folder can be media library items, so other images skip the lookup. */
    private static function is_upload_url( string $url ): bool {
        static $base = null;
        if ( null === $base ) {
            $dir  = wp_get_upload_dir();
            $base = (string) wp_parse_url( $dir['baseurl'], PHP_URL_PATH );
        }
        $path = (string) wp_parse_url( $url, PHP_URL_PATH );
        return '' !== $base && 0 === strpos( $path, $base );
    }

    /**
     * Resolve alt text for an img tag already in content.
     * Uses stored meta → template → post title → filename fallback.
     */
    private function resolve_alt( int $attachment_id, string $src_url ): string {
        if ( $attachment_id ) {
            $alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
            if ( $alt ) return $alt;
            $alt = $this->generate_alt( $attachment_id );
            if ( $alt ) return $alt;
            // The media item is gone (or gives no text): fall back to the file name below.
        }

        // No attachment ID  -  derive from the URL filename.
        $filename_match = [];
        if ( preg_match( '/([^\/]+)\.[a-z]{2,5}(?:\?.*)?$/i', $src_url, $filename_match ) ) {
            return $this->clean_filename( $filename_match[1] );
        }

        global $post;
        return $post ? get_the_title( $post ) : '';
    }

    /**
     * Generate alt text from the configured template (or fall back to cleaned title).
     */
    private function generate_alt( int $attachment_id ): string {
        $post = get_post( $attachment_id );
        if ( ! $post ) return '';
        $template = (string) get_option( 'rankbix_seo_img_alt_template', '' );
        if ( $template ) {
            return $this->apply_template( $template, $post );
        }
        return $this->clean_filename( $post->post_title );
    }

    /**
     * Apply a variable template against an attachment post.
     * Supported variables: %post_title%, %filename%, %site_name%.
     */
    private function apply_template( string $template, \WP_Post $attachment ): string {
        $title = $this->clean_filename( $attachment->post_title );
        $file  = (string) get_attached_file( $attachment->ID );
        $filename = $file
            ? $this->clean_filename( pathinfo( $file, PATHINFO_FILENAME ) )
            : $title;
        return trim( str_replace(
            [ '%post_title%', '%filename%', '%site_name%' ],
            [ $title, $filename, get_bloginfo( 'name' ) ],
            $template
        ) );
    }

    /**
     * Get the best alt text for an attachment  -  used when inserting into the editor.
     */
    private function get_best_alt( int $attachment_id ): string {
        $alt = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
        if ( ! $alt ) {
            $alt = $this->generate_alt( $attachment_id );
        }

        /**
         * Filter the auto-generated alt text for an attachment image.
         *
         * @since 1.3.0
         * @param string $alt           The resolved alt text string.
         * @param int    $attachment_id The attachment post ID.
         */
        return (string) apply_filters( 'rankbix_seo_image_alt', $alt, $attachment_id );
    }

    private function clean_filename( string $name ): string {
        $name = preg_replace( '/[-_]+/', ' ', pathinfo( $name, PATHINFO_FILENAME ) );
        $name = preg_replace( '/\s+\d{4,}$/', '', $name );
        return ucfirst( trim( $name ) );
    }
}
