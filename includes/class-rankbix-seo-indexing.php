<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * One place for "should search engines index this?", shared by the robots meta tag and the XML
 * sitemap so the two never disagree (a sitemap listing a noindexed URL makes Search Console report
 * "Submitted URL marked noindex").
 */
final class RankBixSEO_Indexing {

    /** Page-builder and template post types that are public in WordPress but are not pages of the site. */
    const TEMPLATE_TYPES = [
        'attachment', 'product_variation', 'elementor_library', 'e-floating-buttons', 'wp_template', 'wp_template_part',
        'wp_navigation', 'wp_block', 'bricks_template', 'ct_template', 'fl-builder-template', 'breakdance_template',
        'acf-field-group', 'acf-post-type', 'acf-taxonomy', 'acf-ui-options-page', 'jet-popup', 'jet-engine',
        'jet-theme-core', 'oceanwp_library', 'astra-advanced-hook', 'kadence_element', 'gp_elements', 'et_pb_layout',
        // More builder and theme template types (Oxygen 6, Breakdance, Divi, Elementor, Beaver Themer, Brizy, Themify, Thrive)
        'oxygen_template', 'oxy_template', 'breakdance_header', 'breakdance_footer', 'breakdance_popup', 'breakdance_block',
        'et_template', 'et_theme_builder', 'et_header_layout', 'et_body_layout', 'et_footer_layout', 'elementor_snippet',
        'elementor_font', 'elementor_icons', 'fl-theme-layout', 'brizy_template', 'brizy-global-block', 'tbuilder_layout',
        'tbuilder_layout_part', 'tcb_symbol', 'jet-woo-builder', 'jet-menu', 'spectra-popup', 'elementskit_template',
        // Checked in the plugin code (October 2026): Kirki, ElementsKit, Happy Addons, Elementor Header & Footer,
        // Essential Addons, Templately, Zion Builder, GreenShift, SureForms
        'kirki_post', 'kirki_symbol', 'kirki_global_data', 'elementskit_content', 'ha_library', 'elementor-hf',
        'ea_theme_builder', 'templately_library', 'zion_template', 'gspbstylebook', 'sureforms_form',
        // Paid builders and themes, by their documented names: Oxygen 6, Breakdance, Avada, WPBakery, Cornerstone,
        // Thrive, Convert Pro, AnyWhere Elementor, Blocksy, Kadence Pro, JetSmartFilters
        'oxygen_header', 'oxygen_footer', 'oxygen_block', 'oxygen_popup', 'breakdance_global_block', 'fusion_template',
        'fusion_element', 'fusion_tb_section', 'awb_off_canvas', 'templatera', 'vc_grid_item', 'vcv_templates',
        'cs_template', 'cs_global_block', 'tcb_lightbox', 'thrive_template', 'cp_popups', 'ae_global_templates',
        'ct_content_block', 'kadence_conversions', 'jet-smart-filters',
    ];

    /** Noindex set for a whole post type in Settings > Robots & Indexing. */
    public static function post_type_noindex( string $post_type ): bool {
        return '1' === (string) get_option( 'rankbix_seo_noindex_pt_' . $post_type );
    }

    /** Noindex set for a whole taxonomy in Settings > Robots & Indexing. */
    public static function taxonomy_noindex( string $taxonomy ): bool {
        return '1' === (string) get_option( 'rankbix_seo_noindex_tax_' . $taxonomy );
    }

    /**
     * True when the auto-noindex thin content rule applies to this post.
     * Only for editor-driven post types (default: post), never the front page, and skipped when the
     * text cannot be counted (non-Latin scripts give a word count of 0 for real text).
     */
    public static function post_is_thin( WP_Post $post ): bool {
        $threshold = absint( get_option( 'rankbix_seo_thin_content_words', 0 ) );
        if ( $threshold < 1 || 'publish' !== $post->post_status ) return false;
        if ( ! in_array( $post->post_type, (array) apply_filters( 'rankbix_seo_thin_content_post_types', [ 'post' ] ), true ) ) return false;
        if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID ) return false;
        [ $words, $empty ] = self::thin_word_count( $post );
        return $words < $threshold && ( $words > 0 || $empty );
    }

    /**
     * Word count used by the thin content rule, and whether the text is empty. Counting means extracting
     * the text (page builders included), so the result is saved with the post and counted again only after
     * the post changes: page views and sitemaps then read one value instead of parsing every post.
     *
     * @return array{0: int, 1: bool}
     */
    /** Page builders keep their content in these fields, which may change without a new modified date. */
    const BUILDER_KEYS = [ '_elementor_data', '_fl_builder_data', '_bricks_page_content_2', '_bricks_page_elements', '_bricks_data', 'ct_builder_shortcodes' ];

    /** Forget a saved word count when a page builder saves new content. */
    public static function init(): void {
        $forget = static function ( $meta_id, $post_id, $key ): void {
            if ( in_array( $key, self::BUILDER_KEYS, true ) ) delete_post_meta( (int) $post_id, '_rankbix_seo_words' );
        };
        add_action( 'added_post_meta', $forget, 10, 3 );
        add_action( 'updated_post_meta', $forget, 10, 3 );
    }

    private static function thin_word_count( WP_Post $post ): array {
        $stamp = (string) $post->post_modified_gmt;
        $saved = explode( '|', (string) get_post_meta( $post->ID, '_rankbix_seo_words', true ) );
        if ( 3 === count( $saved ) && $saved[2] === $stamp ) {
            return [ (int) $saved[0], '1' === $saved[1] ];
        }
        $text  = RankBixSEO_ContentExtract::get( $post->ID, $post );
        $words = str_word_count( $text );
        $empty = '' === trim( $text );
        update_post_meta( $post->ID, '_rankbix_seo_words', $words . '|' . ( $empty ? '1' : '0' ) . '|' . $stamp );
        return [ $words, $empty ];
    }

    /** True when this post must not be indexed: its own noindex box, its post type, or the thin content rule. */
    public static function post_noindex( WP_Post $post ): bool {
        if ( '1' === (string) get_post_meta( $post->ID, '_rankbix_seo_noindex', true ) ) return true;
        if ( self::post_type_noindex( $post->post_type ) ) return true;
        return self::post_is_thin( $post );
    }

    /**
     * Post types that are real pages of the site: public, viewable, not a builder template. A public type that is
     * hidden from both site search and menus is treated as a template too: that is how builders register their
     * template libraries, so ones not listed in TEMPLATE_TYPES are still left out.
     */
    public static function content_post_types(): array {
        $types = [];
        foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $name => $obj ) {
            if ( in_array( $name, self::TEMPLATE_TYPES, true ) || ! is_post_type_viewable( $obj ) ) continue;
            if ( ! empty( $obj->exclude_from_search ) && empty( $obj->show_in_nav_menus ) ) continue;
            $types[ $name ] = $obj;
        }
        return $types;
    }

    /**
     * Post types that get the SEO box, the SEO columns in the posts list and the Content Manager: real pages of the
     * site (content_post_types) that are ticked in Settings. Builder templates such as Elementor's Saved Templates
     * never get them, even when an older saved list still includes them: they have no page of their own to rank.
     *
     * @return string[]
     */
    public static function seo_box_post_types(): array {
        $types = array_keys( self::content_post_types() );
        $saved = get_option( 'rankbix_seo_enabled_post_types' );
        if ( is_array( $saved ) ) {
            $types = array_intersect( $types, array_merge( $saved, [ 'post', 'page' ] ) );
        }
        /**
         * Filter the post types that get the SEO box and the SEO columns.
         *
         * @param string[] $types Post type names.
         */
        return array_values( array_unique( (array) apply_filters( 'rankbix_seo_box_post_types', array_values( $types ) ) ) );
    }

    /**
     * Post types counted in SEO scores, the dashboard, the site audit and client reports, so every screen counts the
     * same posts: real pages of the site (content_post_types) that the SEO box is turned on for.
     *
     * @return string[]
     */
    public static function scored_post_types(): array {
        $types   = array_keys( self::content_post_types() );
        $enabled = get_option( 'rankbix_seo_enabled_post_types' );
        if ( is_array( $enabled ) ) {
            $types = array_intersect( $types, $enabled );
        }
        $types = array_diff( $types, (array) apply_filters( 'rankbix_seo_excluded_post_types', [ 'attachment', 'rankbix_schema_tpl' ] ) );
        /**
         * Filter the post types counted in SEO scores and reports.
         *
         * @param string[] $types Post type names.
         */
        return array_values( array_unique( (array) apply_filters( 'rankbix_seo_scored_post_types', array_values( $types ) ) ) );
    }

    /**
     * SQL condition for "counted in scores and reports": published, not password protected, and a scored post type.
     * Drafts, private posts and templates never count.
     *
     * @param string $alias Table alias of wp_posts in the query, or '' for no alias.
     */
    public static function scored_where( string $alias = 'p' ): string {
        $col   = '' === $alias ? '' : preg_replace( '/[^a-z0-9_]/i', '', $alias ) . '.';
        $types = self::scored_post_types();
        if ( ! $types ) return '1 = 0';
        $in = "'" . implode( "','", array_map( 'esc_sql', $types ) ) . "'";
        return "{$col}post_status = 'publish' AND {$col}post_password = '' AND {$col}post_type IN ($in)";
    }

    /**
     * SQL condition for "has an SEO score": the post has a focus keyword. Without one every keyword check fails, so
     * the number says nothing about the page; such posts show as "No score yet" and are left out of averages.
     *
     * @param string $alias Table alias of wp_posts in the query.
     */
    public static function has_keyword_where( string $alias = 'p' ): string {
        global $wpdb;
        $col = preg_replace( '/[^a-z0-9_]/i', '', $alias );
        return "EXISTS (SELECT 1 FROM {$wpdb->postmeta} rbkw WHERE rbkw.post_id = {$col}.ID AND rbkw.meta_key = '_rankbix_seo_focus_keyword' AND rbkw.meta_value != '')";
    }

    /** Taxonomies with archive pages: public and viewable, except post formats. */
    public static function content_taxonomies(): array {
        $taxes = [];
        foreach ( get_taxonomies( [ 'public' => true ], 'objects' ) as $name => $obj ) {
            if ( 'post_format' === $name || ! is_taxonomy_viewable( $obj ) ) continue;
            $taxes[ $name ] = $obj;
        }
        return $taxes;
    }

    /**
     * Post types listed in the XML sitemap: every public, viewable type (posts, pages, products, custom
     * post types), minus builder templates, types excluded in Settings > Sitemap and noindexed types.
     */
    public static function sitemap_post_types(): array {
        $types = [];
        foreach ( array_keys( self::content_post_types() ) as $name ) {
            if ( self::post_type_noindex( $name ) ) continue;
            $types[] = $name;
        }
        $excluded = (array) get_option( 'rankbix_seo_sitemap_exclude_types', [] );
        $types    = array_values( array_diff( $types, $excluded ) );
        /**
         * Filter the post types listed in the XML sitemap.
         *
         * @param string[] $types Post type names.
         */
        return array_values( array_unique( (array) apply_filters( 'rankbix_seo_sitemap_post_types', $types ) ) );
    }

    /**
     * Taxonomies listed in the XML sitemap: every public, viewable taxonomy (categories, tags, product
     * categories, custom taxonomies) except post formats, excluded and noindexed taxonomies.
     */
    public static function sitemap_taxonomies(): array {
        $taxes = [];
        foreach ( array_keys( self::content_taxonomies() ) as $name ) {
            if ( self::taxonomy_noindex( $name ) ) continue;
            $taxes[] = $name;
        }
        $excluded = (array) get_option( 'rankbix_seo_sitemap_exclude_taxonomies', [] );
        $taxes    = array_values( array_diff( $taxes, $excluded ) );
        /**
         * Filter the taxonomies listed in the XML sitemap.
         *
         * @param string[] $taxonomies Taxonomy names.
         */
        return array_values( array_unique( (array) apply_filters( 'rankbix_seo_sitemap_taxonomies', $taxes ) ) );
    }
}
