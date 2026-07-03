<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Rankbix_SEO_Elementor {

    public static function init(): void {
        add_action( 'elementor/editor/before_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
        add_action( 'elementor/editor/footer', [ __CLASS__, 'start_capture' ], 0 );
        add_action( 'elementor/editor/footer', [ __CLASS__, 'end_capture' ], 999 );
        add_action( 'wp_ajax_rankbix_elementor_save_seo', [ __CLASS__, 'ajax_save' ] );
    }

    private static function resolve_preview_image( int $post_id ): string {
        // 1. Custom OG image set in meta box
        $og_id = (int) get_post_meta( $post_id, '_rankbix_seo_og_image_id', true );
        if ( $og_id ) {
            $url = wp_get_attachment_image_url( $og_id, 'thumbnail' );
            if ( $url ) return $url;
        }
        // 2. Featured image
        $url = get_the_post_thumbnail_url( $post_id, 'thumbnail' );
        if ( $url ) return $url;
        // 3. Default OG image from settings
        $default_id = (int) get_option( 'rankbix_seo_og_default_image', 0 );
        if ( $default_id ) {
            $url = wp_get_attachment_image_url( $default_id, 'thumbnail' );
            if ( $url ) return $url;
        }
        return '';
    }

    private static function is_supported_post( int $post_id ): bool {
        if ( ! $post_id ) return false;
        $excluded = [ 'elementor_library', 'e-landing-page', 'e-floating-buttons' ];
        return ! in_array( get_post_type( $post_id ), $excluded, true );
    }

    public static function enqueue(): void {
        $post_id = (int) \Elementor\Plugin::$instance->editor->get_post_id();
        if ( ! self::is_supported_post( $post_id ) ) return;

        wp_enqueue_script(
            'rankbix-seo-elementor',
            RANKBIX_SEO_URL . 'assets/js/elementor-panel.js',
            [ 'jquery', 'backbone-marionette', 'elementor-common' ],
            RANKBIX_SEO_VERSION,
            true
        );

        $post         = get_post( $post_id );
        $post_title   = $post ? $post->post_title : '';
        $post_url     = get_permalink( $post_id ) ?: '';
        $clean_text   = $post ? trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) ) ) : '';
        $post_excerpt = $post ? wp_trim_words( $clean_text, 25, '...' ) : '';
        $post_content = $post ? wp_trim_words( $clean_text, 500, '' ) : '';

        $ai_providers = [
            'openai' => 'rankbix_seo_openai_key',
            'claude' => 'rankbix_seo_anthropic_key',
            'gemini' => 'rankbix_seo_gemini_key',
            'groq'   => 'rankbix_seo_groq_key',
            'cohere' => 'rankbix_seo_cohere_key',
        ];
        $ai_provider = '';
        $ai_model    = '';
        foreach ( $ai_providers as $slug => $opt ) {
            if ( (string) get_option( $opt, '' ) !== '' ) {
                $ai_provider = $slug;
                $ai_model    = (string) get_option( 'rankbix_seo_ai_model_' . $slug, '' );
                break;
            }
        }

        wp_localize_script( 'rankbix-seo-elementor', 'rankbixElementorData', [
            'postId'        => $post_id,
            'nonce'         => wp_create_nonce( 'rankbix_elementor_save' ),
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'post_title'    => $post_title,
            'post_url'      => $post_url,
            'post_excerpt'  => $post_excerpt,
            'post_content'  => $post_content,
            'site_name'     => get_bloginfo( 'name' ),
            'has_ai'        => $ai_provider !== '',
            'ai_nonce'       => wp_create_nonce( 'rankbix_seo_ai_meta' ),
            'ai_provider'    => $ai_provider,
            'ai_model'       => $ai_model,
            'featured_image' => self::resolve_preview_image( $post_id ),
            'seo_title'      => (string) get_post_meta( $post_id, '_rankbix_seo_title',             true ),
            'seo_desc'      => (string) get_post_meta( $post_id, '_rankbix_seo_description',       true ),
            'focus_keyword' => (string) get_post_meta( $post_id, '_rankbix_seo_focus_keyword',     true ),
            'noindex'       => (string) get_post_meta( $post_id, '_rankbix_seo_noindex',           true ),
            'nofollow'      => (string) get_post_meta( $post_id, '_rankbix_seo_nofollow',          true ),
            'noarchive'     => (string) get_post_meta( $post_id, '_rankbix_seo_noarchive',         true ),
            'nosnippet'     => (string) get_post_meta( $post_id, '_rankbix_seo_nosnippet',         true ),
            'cornerstone'   => (string) get_post_meta( $post_id, '_rankbix_seo_cornerstone',       true ),
            'canonical'     => (string) get_post_meta( $post_id, '_rankbix_seo_canonical',         true ),
        ] );

        wp_enqueue_style(
            'rankbix-seo-elementor',
            RANKBIX_SEO_URL . 'assets/css/elementor-panel.css',
            [],
            RANKBIX_SEO_VERSION
        );
    }

    public static function start_capture(): void { ob_start(); }

    public static function end_capture(): void {
        $output  = ob_get_clean();
        $post_id = (int) \Elementor\Plugin::$instance->editor->get_post_id();
        if ( ! self::is_supported_post( $post_id ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo $output;
            return;
        }
        $search  = '/(<(div|button) class="elementor-component-tab elementor-panel-navigation-tab" data-tab="global">.*<\/(div|button)>)/m';
        $replace = '$1<$2 class="elementor-component-tab elementor-panel-navigation-tab" data-tab="rankbix-seo">SEO</$2>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo preg_replace( $search, $replace, $output );
    }

    public static function ajax_save(): void {
        check_ajax_referer( 'rankbix_elementor_save', 'nonce' );

        $post_id = absint( $_POST['post_id'] ?? 0 );
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $text_fields = [
            'seo_title'     => '_rankbix_seo_title',
            'seo_desc'      => '_rankbix_seo_description',
            'focus_keyword' => '_rankbix_seo_focus_keyword',
        ];
        foreach ( $text_fields as $post_key => $meta_key ) {
            $val = sanitize_text_field( wp_unslash( $_POST[ $post_key ] ?? '' ) );
            if ( $val !== '' ) update_post_meta( $post_id, $meta_key, $val );
            else delete_post_meta( $post_id, $meta_key );
        }

        $canonical = esc_url_raw( wp_unslash( $_POST['canonical'] ?? '' ) );
        if ( $canonical !== '' ) update_post_meta( $post_id, '_rankbix_seo_canonical', $canonical );
        else delete_post_meta( $post_id, '_rankbix_seo_canonical' );

        $checkboxes = [
            'noindex'     => '_rankbix_seo_noindex',
            'nofollow'    => '_rankbix_seo_nofollow',
            'noarchive'   => '_rankbix_seo_noarchive',
            'nosnippet'   => '_rankbix_seo_nosnippet',
            'cornerstone' => '_rankbix_seo_cornerstone',
        ];
        foreach ( $checkboxes as $post_key => $meta_key ) {
            if ( ! empty( $_POST[ $post_key ] ) ) update_post_meta( $post_id, $meta_key, '1' );
            else delete_post_meta( $post_id, $meta_key );
        }

        wp_send_json_success();
    }
}

if ( did_action( 'elementor/loaded' ) ) {
    Rankbix_SEO_Elementor::init();
} else {
    add_action( 'elementor/loaded', [ 'Rankbix_SEO_Elementor', 'init' ] );
}
