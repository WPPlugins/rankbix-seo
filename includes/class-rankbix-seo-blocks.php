<?php
/**
 * Gutenberg block registration: FAQ Schema, HowTo Schema, Breadcrumbs and Table of Contents.
 *
 * Both blocks use save: () => null (dynamic) so the render is always
 * controlled by PHP.  Schema data is injected automatically by
 * RankBixSEO_Schema, which detects these blocks via has_block().
 *
 * @package RankBixSEO
 */

defined( 'ABSPATH' ) || exit;

class RankBixSEO_Blocks {

    public function __construct() {
        add_action( 'init', [ $this, 'register' ] );
    }

    public function register(): void {
        if ( ! function_exists( 'register_block_type' ) ) {
            return;
        }

        $url = plugins_url( 'blocks/', __FILE__ );
        $ver = RANKBIX_SEO_VERSION;

        wp_register_script(
            'rankbix-seo-faq-block',
            $url . 'faq-block.js',
            [ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ],
            $ver,
            false
        );

        wp_register_script(
            'rankbix-seo-howto-block',
            $url . 'howto-block.js',
            [ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ],
            $ver,
            false
        );

        wp_register_style(
            'rankbix-seo-blocks-editor',
            $url . 'rankbix-blocks.css',
            [],
            $ver
        );

        wp_register_style(
            'rankbix-seo-blocks',
            $url . 'rankbix-blocks.css',
            [],
            $ver
        );

        // Breadcrumbs and Table of Contents blocks reuse the shortcodes, so they exist only while that module is on.
        $site_blocks = array_filter( [
            'breadcrumbs' => rankbix_seo_module( 'breadcrumbs' ),
            'toc'         => rankbix_seo_module( 'toc' ),
        ] );
        if ( $site_blocks ) {
            wp_register_script(
                'rankbix-seo-site-blocks',
                $url . 'site-blocks.js',
                [ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ],
                $ver,
                false
            );
            wp_add_inline_script( 'rankbix-seo-site-blocks', 'window.rankbixSeoBlocks = ' . wp_json_encode( array_keys( $site_blocks ) ) . ';', 'before' );
        }
        if ( isset( $site_blocks['breadcrumbs'] ) ) {
            register_block_type( 'rankbix-seo/breadcrumbs', [
                'editor_script'   => 'rankbix-seo-site-blocks',
                'editor_style'    => 'rankbix-seo-blocks-editor',
                'render_callback' => [ $this, 'render_breadcrumbs' ],
                'supports'        => [ 'html' => false, 'multiple' => false ],
            ] );
        }
        if ( isset( $site_blocks['toc'] ) ) {
            register_block_type( 'rankbix-seo/toc', [
                'editor_script'   => 'rankbix-seo-site-blocks',
                'editor_style'    => 'rankbix-seo-blocks-editor',
                'render_callback' => [ $this, 'render_toc' ],
                'supports'        => [ 'html' => false, 'multiple' => false ],
            ] );
        }

        register_block_type( 'rankbix-seo/faq', [
            'editor_script'   => 'rankbix-seo-faq-block',
            'editor_style'    => 'rankbix-seo-blocks-editor',
            'style'           => 'rankbix-seo-blocks',
            'render_callback' => [ $this, 'render_faq' ],
            'attributes'      => [
                'items' => [
                    'type'    => 'array',
                    'default' => [ [ 'question' => '', 'answer' => '' ] ],
                    'items'   => [
                        'type'       => 'object',
                        'properties' => [
                            'question' => [ 'type' => 'string' ],
                            'answer'   => [ 'type' => 'string' ],
                        ],
                    ],
                ],
            ],
        ] );

        register_block_type( 'rankbix-seo/howto', [
            'editor_script'   => 'rankbix-seo-howto-block',
            'editor_style'    => 'rankbix-seo-blocks-editor',
            'style'           => 'rankbix-seo-blocks',
            'render_callback' => [ $this, 'render_howto' ],
            'attributes'      => [
                'title'     => [ 'type' => 'string', 'default' => '' ],
                'totaltime' => [ 'type' => 'string', 'default' => '' ],
                'steps'     => [
                    'type'    => 'array',
                    'default' => [ [ 'name' => '', 'description' => '' ] ],
                    'items'   => [
                        'type'       => 'object',
                        'properties' => [
                            'name'        => [ 'type' => 'string' ],
                            'description' => [ 'type' => 'string' ],
                        ],
                    ],
                ],
            ],
        ] );
    }

    /* ------------------------------------------------------------------
     * Render callbacks  -  output clean semantic HTML on the frontend
     * ------------------------------------------------------------------ */

    /** Same output as [rankbix_seo_breadcrumbs]. Works in block theme templates too. */
    public function render_breadcrumbs(): string {
        if ( ! shortcode_exists( 'rankbix_seo_breadcrumbs' ) ) return '';
        $html = do_shortcode( '[rankbix_seo_breadcrumbs]' );
        return '' === trim( $html ) ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
    }

    /** Same output as [rankbix_seo_toc], using the post's Table of Contents settings. */
    public function render_toc(): string {
        if ( ! is_singular() || ! shortcode_exists( 'rankbix_seo_toc' ) ) return '';
        $html = do_shortcode( '[rankbix_seo_toc]' );
        return '' === trim( $html ) ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
    }

    /** @param array<string,mixed> $attrs */
    public function render_faq( array $attrs ): string {
        $items = $attrs['items'] ?? [];
        if ( empty( $items ) ) {
            return '';
        }

        $html = '<div class="rankbix-seo-faq-block wp-block-rankbix-seo-faq">'
              . '<dl class="rankbix-seo-faq-list">';

        foreach ( $items as $item ) {
            $q = trim( wp_strip_all_tags( $item['question'] ?? '' ) );
            $a = trim( $item['answer'] ?? '' );
            if ( ! $q || ! $a ) {
                continue;
            }
            $html .= '<dt class="rankbix-seo-faq-q">' . esc_html( $q ) . '</dt>'
                   . '<dd class="rankbix-seo-faq-a">' . wp_kses_post( $a ) . '</dd>';
        }

        $html .= '</dl></div>';
        return $html;
    }

    /** @param array<string,mixed> $attrs */
    public function render_howto( array $attrs ): string {
        $steps = $attrs['steps'] ?? [];
        if ( empty( $steps ) ) {
            return '';
        }

        $title = trim( $attrs['title'] ?? '' );
        $html  = '<div class="rankbix-seo-howto-block wp-block-rankbix-seo-howto">';

        if ( $title ) {
            $html .= '<h3 class="rankbix-seo-howto-title">' . esc_html( $title ) . '</h3>';
        }

        $html .= '<ol class="rankbix-seo-howto-steps">';

        foreach ( $steps as $i => $step ) {
            $name = trim( $step['name'] ?? '' );
            $desc = trim( $step['description'] ?? '' );
            if ( ! $name && ! $desc ) {
                continue;
            }
            $html .= '<li class="rankbix-seo-howto-step"><div class="rankbix-seo-howto-step-body">';
            if ( $name ) {
                $html .= '<strong class="rankbix-seo-howto-step-name">' . esc_html( $name ) . '</strong>';
            }
            if ( $desc ) {
                $html .= '<div class="rankbix-seo-howto-step-desc">' . wp_kses_post( $desc ) . '</div>';
            }
            $html .= '</div></li>';
        }

        $html .= '</ol></div>';
        return $html;
    }
}
