<?php
/**
 * Gutenberg block registration: FAQ Schema, HowTo Schema, Breadcrumbs, Table of Contents, Local Business,
 * HTML Sitemap and Cookie settings.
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

        $this->register_site_info_blocks( $url, $ver );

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

    /**
     * Local Business, HTML Sitemap and Cookie settings blocks. All render on the server and show a live
     * preview in the editor. Their styles load only on pages that use them.
     */
    private function register_site_info_blocks( string $url, string $ver ): void {
        $blocks = [ 'local-business' ];
        if ( rankbix_seo_module( 'sitemap' ) ) $blocks[] = 'html-sitemap';
        if ( rankbix_seo_module( 'cookiebar', false ) ) $blocks[] = 'cookie-settings';

        wp_register_script(
            'rankbix-seo-info-blocks',
            $url . 'info-blocks.js',
            [ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ],
            $ver,
            false
        );
        wp_add_inline_script( 'rankbix-seo-info-blocks', 'window.rankbixSeoInfoBlocks = ' . wp_json_encode( [
            'blocks'      => $blocks,
            'localUrl'    => admin_url( 'admin.php?page=rankbix-seo-settings#local' ),
            'cookieLabel' => class_exists( 'RankBixSEO_CookieBar' ) ? RankBixSEO_CookieBar::get_settings()['float_label'] : '',
        ] ) . ';', 'before' );
        wp_register_style( 'rankbix-seo-frontend', RANKBIX_SEO_URL . 'assets/css/frontend.css', [], $ver );

        register_block_type( 'rankbix-seo/local-business', [
            'editor_script'   => 'rankbix-seo-info-blocks',
            'editor_style'    => 'rankbix-seo-blocks-editor',
            'render_callback' => [ $this, 'render_local_business' ],
            'attributes'      => [
                'showName'    => [ 'type' => 'boolean', 'default' => true ],
                'showAddress' => [ 'type' => 'boolean', 'default' => true ],
                'showPhone'   => [ 'type' => 'boolean', 'default' => true ],
                'showHours'   => [ 'type' => 'boolean', 'default' => true ],
                'showMap'     => [ 'type' => 'boolean', 'default' => true ],
            ],
            'supports'        => [ 'html' => false ],
        ] );

        if ( in_array( 'html-sitemap', $blocks, true ) ) {
            register_block_type( 'rankbix-seo/html-sitemap', [
                'editor_script'   => 'rankbix-seo-info-blocks',
                'editor_style'    => 'rankbix-seo-frontend',
                'render_callback' => [ $this, 'render_html_sitemap' ],
                'attributes'      => [
                    'showPages'      => [ 'type' => 'boolean', 'default' => true ],
                    'showPosts'      => [ 'type' => 'boolean', 'default' => true ],
                    'showCategories' => [ 'type' => 'boolean', 'default' => true ],
                    'showTags'       => [ 'type' => 'boolean', 'default' => true ],
                    'columns'        => [ 'type' => 'number', 'default' => 2 ],
                    'orderby'        => [ 'type' => 'string', 'default' => 'title' ],
                ],
                'supports'        => [ 'html' => false, 'multiple' => false ],
            ] );
        }

        if ( in_array( 'cookie-settings', $blocks, true ) ) {
            register_block_type( 'rankbix-seo/cookie-settings', [
                'editor_script'   => 'rankbix-seo-info-blocks',
                'editor_style'    => 'rankbix-seo-blocks-editor',
                'render_callback' => [ $this, 'render_cookie_settings' ],
                'attributes'      => [
                    'label' => [ 'type' => 'string', 'default' => '' ],
                    'style' => [ 'type' => 'string', 'default' => 'link' ],
                ],
                'supports'        => [ 'html' => false, 'align' => [ 'left', 'center', 'right' ] ],
            ] );
        }
    }

    /** Local Business details: the same data as the LocalBusiness schema. */
    public function render_local_business( array $attrs ): string {
        $d = self::local_business_data();
        if ( '' === $d['name'] ) return '';
        wp_enqueue_style( 'rankbix-seo-blocks' );
        $on   = static fn( $k ) => ! isset( $attrs[ $k ] ) || ! empty( $attrs[ $k ] );
        $html = '';
        if ( $on( 'showName' ) ) {
            $html .= '<p class="rbx-local__name">' . esc_html( $d['name'] ) . '</p>';
        }
        $place = trim( $d['city'] . ' ' . $d['postcode'] ); // "Leamington Spa CV31 2AU"
        $lines = array_filter( [ $d['address'], trim( $place . ( $place && $d['country'] ? ', ' : '' ) . $d['country'] ) ] );
        if ( $on( 'showAddress' ) && $lines ) {
            $html .= '<address class="rbx-local__address">' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</address>';
        }
        if ( $on( 'showPhone' ) && '' !== $d['phone'] ) {
            $tel   = preg_replace( '/[^0-9+]/', '', $d['phone'] );
            $html .= '<p class="rbx-local__phone"><a href="' . esc_url( 'tel:' . $tel ) . '">' . esc_html( $d['phone'] ) . '</a></p>';
        }
        if ( $on( 'showHours' ) && $d['hours'] ) {
            $html .= '<ul class="rbx-local__hours">';
            foreach ( $d['hours'] as $line ) {
                [ $days, $times ] = self::readable_hours( $line );
                $html .= '' === $times
                    ? '<li class="rbx-local__note">' . esc_html( $days ) . '</li>' // free text such as "Closed on bank holidays"
                    : '<li><span class="rbx-local__days">' . esc_html( $days ) . '</span> <span class="rbx-local__times">' . esc_html( $times ) . '</span></li>';
            }
            $html .= '</ul>';
        }
        if ( $on( 'showMap' ) ) {
            $query = '' !== $d['lat'] && '' !== $d['lng'] ? $d['lat'] . ',' . $d['lng'] : implode( ', ', array_filter( [ $d['name'], $d['address'], $d['city'], $d['postcode'], $d['country'] ] ) );
            $html .= '<p class="rbx-local__map"><a href="' . esc_url( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $query ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get directions', 'rankbix-seo' ) . '</a></p>';
        }
        if ( '' === $html ) return '';
        return '<div ' . get_block_wrapper_attributes( [ 'class' => 'rbx-local' ] ) . '>' . $html . '</div>';
    }

    /** The Local Business settings (Settings > Local Business). */
    public static function local_business_data(): array {
        $hours = array_values( array_filter( array_map( 'trim', explode( "\n", (string) get_option( 'rankbix_seo_local_hours', '' ) ) ) ) );
        return [
            'name'    => trim( (string) get_option( 'rankbix_seo_local_name', '' ) ),
            'phone'   => trim( (string) get_option( 'rankbix_seo_local_phone', '' ) ),
            'address' => trim( (string) get_option( 'rankbix_seo_local_address', '' ) ),
            'city'    => trim( (string) get_option( 'rankbix_seo_local_city', '' ) ),
            'postcode' => trim( (string) get_option( 'rankbix_seo_local_postcode', '' ) ),
            'country' => trim( (string) get_option( 'rankbix_seo_local_country', '' ) ),
            'lat'     => trim( (string) get_option( 'rankbix_seo_local_lat', '' ) ),
            'lng'     => trim( (string) get_option( 'rankbix_seo_local_lng', '' ) ),
            'hours'   => $hours,
        ];
    }

    /**
     * Opening hours in schema.org form ("Mo-Fr 09:00-17:00", "Sa,Su 10:00-14:00") as words for visitors:
     * [ "Monday - Friday", "09:00 - 17:00" ]. Anything else is shown as it was typed.
     */
    private static function readable_hours( string $line ): array {
        global $wp_locale;
        $map = [ 'Mo' => 1, 'Tu' => 2, 'We' => 3, 'Th' => 4, 'Fr' => 5, 'Sa' => 6, 'Su' => 0 ];
        if ( ! preg_match( '/^((?:Mo|Tu|We|Th|Fr|Sa|Su)(?:\s*[-,]\s*(?:Mo|Tu|We|Th|Fr|Sa|Su))*)\s*(.*)$/', trim( $line ), $m ) ) {
            return [ $line, '' ];
        }
        $day   = static fn( $code ) => $wp_locale ? $wp_locale->get_weekday( $map[ $code ] ) : $code;
        $days  = preg_replace_callback( '/Mo|Tu|We|Th|Fr|Sa|Su/', static fn( $d ) => $day( $d[0] ), $m[1] );
        $days  = preg_replace( [ '/\s*-\s*/', '/\s*,\s*/' ], [ ' - ', ', ' ], $days );
        $times = preg_replace( '/\s*-\s*/', ' - ', trim( $m[2] ) );
        return [ $days, $times ];
    }

    /** Same output as [rankbix_seo_sitemap], with the block's options. */
    public function render_html_sitemap( array $attrs ): string {
        if ( ! shortcode_exists( 'rankbix_seo_sitemap' ) ) return '';
        $flag = static fn( $k ) => ( ! isset( $attrs[ $k ] ) || ! empty( $attrs[ $k ] ) ) ? '1' : '0';
        $sc   = sprintf(
            '[rankbix_seo_sitemap show_pages="%s" show_posts="%s" show_categories="%s" show_tags="%s" columns="%d" orderby="%s"]',
            $flag( 'showPages' ), $flag( 'showPosts' ), $flag( 'showCategories' ), $flag( 'showTags' ),
            max( 1, min( 4, (int) ( $attrs['columns'] ?? 2 ) ) ),
            'date' === ( $attrs['orderby'] ?? '' ) ? 'date' : 'title'
        );
        return '<div ' . get_block_wrapper_attributes() . '>' . do_shortcode( $sc ) . '</div>';
    }

    /** A link or button that reopens the cookie banner, like [rankbix_cookie_settings]. */
    public function render_cookie_settings( array $attrs ): string {
        if ( ! class_exists( 'RankBixSEO_CookieBar' ) ) return '';
        $label = trim( (string) ( $attrs['label'] ?? '' ) ) ?: RankBixSEO_CookieBar::get_settings()['float_label'];
        $class = 'rbx-cookie-settings-link' . ( 'button' === ( $attrs['style'] ?? '' ) ? ' wp-element-button' : '' );
        return '<p ' . get_block_wrapper_attributes() . '><a href="#rbx-cookie-settings" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</a></p>';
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
