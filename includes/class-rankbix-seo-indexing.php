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
    const BUILDER_KEYS = [ '_elementor_data', '_fl_builder_data', '_bricks_page_elements', '_bricks_data', 'ct_builder_shortcodes' ];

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

    /** Post types that are real pages of the site: public, viewable, not a builder template. */
    public static function content_post_types(): array {
        $types = [];
        foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $name => $obj ) {
            if ( in_array( $name, self::TEMPLATE_TYPES, true ) || ! is_post_type_viewable( $obj ) ) continue;
            $types[ $name ] = $obj;
        }
        return $types;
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
