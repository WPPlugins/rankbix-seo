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
        $needs_title = ! preg_match( '/(?<![\w-])title\s*=/i', $attrs ); // data-title is not a title.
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
                $title_val = $att ? self::fill_template( $title_tpl, $att ) : '';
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
            $alt = self::clean_name( $filename_match[1] );
            if ( '' !== $alt ) return $alt;
            // A camera name (IMG_4567) says nothing: use the post title below.
        }

        global $post;
        return $post ? get_the_title( $post ) : '';
    }

    /** Alt text from the configured template (or the cleaned media title). */
    private function generate_alt( int $attachment_id ): string {
        return self::default_alt( $attachment_id );
    }

    /**
     * Alt text for a media item from the alt template, or its cleaned title when there is no template.
     * Shared by the content filter, the upload hook, the Image SEO audit and Pro bulk processing.
     * Returns '' when the title says nothing (IMG_4567), so the image stays on the audit's Missing list.
     */
    public static function default_alt( int $attachment_id ): string {
        $post = get_post( $attachment_id );
        if ( ! $post ) return '';
        $template = (string) get_option( 'rankbix_seo_img_alt_template', '' );
        return '' !== $template ? self::fill_template( $template, $post ) : self::clean_name( $post->post_title );
    }

    /**
     * Apply a variable template to a media item. Variables: %post_title%, %filename%, %site_name%.
     * Separators left at either end by an empty variable are trimmed ("%post_title% - %site_name%").
     */
    public static function fill_template( string $template, \WP_Post $attachment ): string {
        $title = self::clean_name( $attachment->post_title );
        $file  = (string) get_attached_file( $attachment->ID );
        if ( '' === $file ) {
            // Inside add_attachment some uploads have no file meta yet; the guid carries the file name.
            $file = (string) wp_parse_url( (string) $attachment->guid, PHP_URL_PATH );
        }
        $filename = '' !== $file ? self::clean_name( (string) preg_replace( '#^.*/#', '', $file ) ) : '';
        // The image's own words are empty (IMG_4567): "%post_title% - %site_name%" would give every such image
        // the site name as alt text, which describes nothing. Give '' so it stays on the audit's Missing list.
        if ( '' === $title && '' === $filename && preg_match( '/%(?:post_title|filename)%/', $template ) ) {
            return '';
        }
        $out = str_replace(
            [ '%post_title%', '%filename%', '%site_name%' ],
            [ $title, '' !== $filename ? $filename : $title, get_bloginfo( 'name' ) ],
            $template
        );
        return trim( (string) preg_replace( '/\s{2,}/', ' ', $out ), " \t-|:,\u{2013}\u{2014}\u{00B7}" );
    }

    /**
     * Readable words from a file name or media title: "blue-office_chair-1024x683.jpg" -> "Blue office chair".
     * Only an image extension is removed, so titles such as "Version 2.5 launch" or "Before/after" stay whole.
     * Camera and placeholder names (IMG_4567, DSC0001, image1, Screenshot ...) give '' because they
     * describe nothing.
     */
    public static function clean_name( string $name ): string {
        $name = (string) preg_replace( '/[.-](?:jpe?g|png|gif|webp|avif|svg|bmp|tiff?|heic|ico)$/i', '', trim( $name ) );
        $name = (string) preg_replace( '/(?:-(?:\d+x\d+|scaled|rotated|e\d{10,}))+$/i', '', $name ); // WordPress size/edit suffixes.
        $name = (string) preg_replace( '/[-_]+/', ' ', $name );
        $name = (string) preg_replace( '/\s+\d{4,}$/', '', $name );
        $name = trim( (string) preg_replace( '/\s+/', ' ', $name ) );
        if ( ! preg_match( '/\p{L}/u', $name )
            || preg_match( '/^(?:img|image|dsc[fn]?|dcim|pxl|mvimg|photo|pic|picture|untitled|unnamed|download)[\s\d._]*$/i', $name )
            || preg_match( '/^(?:screenshot|screen shot|whatsapp image)\b/i', $name ) ) {
            return '';
        }
        return ucfirst( $name );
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

}
