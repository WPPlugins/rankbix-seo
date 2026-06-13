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
        $post = get_post( $attachment_id );
        $alt  = $post ? $this->clean_filename( $post->post_title ) : '';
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

        if ( ! preg_match( '/alt=["\'].+["\']/', $attrs ) ) {
            $alt = $this->extract_alt( $tag );
            if ( $alt ) {
                $tag = preg_replace( '/alt=["\']["\']/', '', $tag );
                $tag = str_replace( '<img', '<img alt="' . esc_attr( $alt ) . '"', $tag );
            }
        }

        if ( ! preg_match( '/\btitle=/i', $attrs ) ) {
            $alt_match = [];
            preg_match( '/alt=["\']([^"\']+)["\']/', $tag, $alt_match );
            if ( ! empty( $alt_match[1] ) ) {
                $tag = str_replace( '<img', '<img title="' . esc_attr( $alt_match[1] ) . '"', $tag );
            }
        }

        return $tag;
    }

    private function extract_alt( string $img_tag ): string {
        $src_match = [];
        if ( ! preg_match( '/src=["\']([^"\']+)["\']/', $img_tag, $src_match ) ) return '';

        $attachment_id = attachment_url_to_postid( $src_match[1] );
        if ( $attachment_id ) {
            $alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
            if ( $alt ) return $alt;
            $post = get_post( $attachment_id );
            if ( $post && $post->post_title ) return $post->post_title;
        }

        $filename_match = [];
        if ( preg_match( '/([^\/]+)\.[a-z]{2,5}(?:\?.*)?$/i', $src_match[1], $filename_match ) ) {
            return $this->clean_filename( $filename_match[1] );
        }

        global $post;
        return $post ? get_the_title( $post ) : '';
    }

    private function get_best_alt( int $attachment_id ): string {
        $alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
        if ( ! $alt ) {
            $post = get_post( $attachment_id );
            $alt  = $post ? $this->clean_filename( $post->post_title ) : '';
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
