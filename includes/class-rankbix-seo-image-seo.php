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
        if ( ! preg_match( '/alt=["\'].+["\']/', $html ) ) {
            $alt  = $this->get_best_alt( $id );
            $html = preg_replace( '/alt=["\']["\']/', 'alt="' . esc_attr( $alt ) . '"', $html );
        }
        return $html;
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

        // Resolve attachment ID once so we don't call attachment_url_to_postid() twice.
        $attachment_id = 0;
        $src_match     = [];
        if ( preg_match( '/src=["\']([^"\']+)["\']/', $tag, $src_match ) ) {
            $attachment_id = (int) attachment_url_to_postid( $src_match[1] );
        }

        // --- alt ---
        if ( ! preg_match( '/alt=["\'].+["\']/', $attrs ) ) {
            $alt = $this->resolve_alt( $attachment_id, $src_match[1] ?? '' );
            if ( $alt ) {
                $tag = preg_replace( '/alt=["\']["\']/', '', $tag );
                $tag = str_replace( '<img', '<img alt="' . esc_attr( $alt ) . '"', $tag );
            }
        }

        // --- title ---
        if ( ! preg_match( '/\btitle=/i', $attrs ) ) {
            $title_val = '';
            $title_tpl = (string) get_option( 'rankbix_seo_img_title_template', '' );
            if ( $title_tpl && $attachment_id ) {
                $att = get_post( $attachment_id );
                $title_val = $att ? $this->apply_template( $title_tpl, $att ) : '';
            }
            if ( ! $title_val ) {
                // Fallback: copy from the alt attribute already in the tag.
                preg_match( '/alt=["\']([^"\']+)["\']/', $tag, $alt_m );
                $title_val = $alt_m[1] ?? '';
            }
            if ( $title_val ) {
                $tag = str_replace( '<img', '<img title="' . esc_attr( $title_val ) . '"', $tag );
            }
        }

        return $tag;
    }

    /**
     * Resolve alt text for an img tag already in content.
     * Uses stored meta → template → post title → filename fallback.
     */
    private function resolve_alt( int $attachment_id, string $src_url ): string {
        if ( $attachment_id ) {
            $alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
            if ( $alt ) return $alt;
            return $this->generate_alt( $attachment_id );
        }

        // No attachment ID — derive from the URL filename.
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
        if ( $file ) {
            // Normal path: file meta is available (bulk processor, or post-upload context).
            $filename = $this->clean_filename( pathinfo( $file, PATHINFO_FILENAME ) );
        } elseif ( ! empty( $attachment->guid ) ) {
            // During add_attachment hook, _wp_attached_file meta isn't written yet,
            // so get_attached_file() returns empty. Fall back to the guid URL which
            // IS set at insert time and carries the original filename.
            $filename = $this->clean_filename( pathinfo( (string) $attachment->guid, PATHINFO_FILENAME ) );
        } else {
            $filename = $title;
        }
        return trim( str_replace(
            [ '%post_title%', '%filename%', '%site_name%' ],
            [ $title, $filename, get_bloginfo( 'name' ) ],
            $template
        ) );
    }

    /**
     * Get the best alt text for an attachment — used when inserting into the editor.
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
