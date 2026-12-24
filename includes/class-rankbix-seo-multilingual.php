<?php
/**
 * Multilingual compatibility layer for Polylang and WPML.
 *
 * Handles two things:
 *  1. Registers SEO meta keys with the active translation plugin so translated
 *     posts start with pre-filled fields the translator can then localise.
 *  2. Adds xhtml:link hreflang alternates to every XML sitemap URL that has a
 *     translated counterpart. Translated posts are already sitemap URLs of their own,
 *     because the sitemap reads posts straight from the database in every language.
 */

defined( 'ABSPATH' ) || exit;

class RankBixSEO_Multilingual {

    /**
     * Meta keys whose values differ per language.
     * Registered with Polylang's Translation Editor (Pro) and copied on duplication.
     */
    private const TRANSLATABLE_KEYS = [
        '_rankbix_seo_title',
        '_rankbix_seo_description',
        '_rankbix_seo_og_title',
        '_rankbix_seo_og_description',
        '_rankbix_seo_focus_keyword',
        '_rankbix_seo_focus_keywords_extra',
    ];

    /**
     * Meta keys that are structural / not language-specific.
     * Copied from the source post when a translation is created.
     */
    private const COPY_KEYS = [
        '_rankbix_seo_noindex',
        '_rankbix_seo_nofollow',
        '_rankbix_seo_noarchive',
        '_rankbix_seo_nosnippet',
        '_rankbix_seo_maxsnippet',
        '_rankbix_seo_og_image_id',
        '_rankbix_seo_schema_type',
        '_rankbix_seo_cornerstone',
    ];

    public function __construct() {
        // Priority 20 so both Polylang and WPML are fully initialised first.
        add_action( 'init', [ $this, 'register' ], 20 );
    }

    public function register(): void {
        if ( function_exists( 'pll_languages_list' ) ) {
            $this->register_polylang();
        } elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
            $this->register_wpml();
        }
    }

    /* ------------------------------------------------------------------
     * Polylang
     * ------------------------------------------------------------------ */

    private function register_polylang(): void {
        // Register text keys with Polylang Pro's Translation Editor.
        add_filter( 'pll_translatable_post_meta_keys', [ $this, 'polylang_translatable_keys' ] );
        // Copy all SEO meta when a translation is first created ($sync = false).
        // Polylang 3.x passes 4 arguments; declare accepted_args accordingly.
        add_filter( 'pll_copy_post_metas', [ $this, 'polylang_copy_keys' ], 10, 4 );
        // Add hreflang data to each sitemap URL entry.
        add_filter( 'rankbix_seo_sitemap_url', [ $this, 'sitemap_hreflang_polylang' ], 10, 2 );
        // Inject translated post URLs that were excluded by Polylang's language filter.
        // Bust the sitemap cache whenever a translation is saved.
        add_action( 'pll_save_post', [ $this, 'bust_sitemap_caches' ] );
    }

    /** Tell Polylang Pro's Translation Editor which meta keys have translatable text. */
    public function polylang_translatable_keys( array $keys ): array {
        return array_unique( array_merge( $keys, self::TRANSLATABLE_KEYS ) );
    }

    /**
     * Copy all SEO meta when a new translation is created.
     *
     * $sync = false → first-time duplication (copy everything).
     * $sync = true  → ongoing sync after saves (skip  -  let each language be independent).
     *
     * @param array  $metas List of meta keys to copy.
     * @param bool   $sync  Whether this is a sync (true) or initial duplication (false).
     * @param int    $from  Source post ID (unused).
     * @param int    $to    Destination post ID (unused).
     */
    public function polylang_copy_keys( array $metas, bool $sync, int $from = 0, int $to = 0 ): array {
        if ( ! $sync ) {
            $all   = array_merge( self::TRANSLATABLE_KEYS, self::COPY_KEYS );
            $metas = array_unique( array_merge( $metas, $all ) );
        }
        return $metas;
    }

    /** Add hreflang alternates to each sitemap URL. Stores post_id for accurate lastmod later. */
    public function sitemap_hreflang_polylang( array $url, WP_Post $post ): array {
        if ( ! function_exists( 'pll_get_post' ) || ! function_exists( 'pll_languages_list' ) ) {
            return $url;
        }

        // Pass false so Polylang returns full language objects, not just slugs.
        $languages = pll_languages_list( [ 'fields' => false ] );
        if ( empty( $languages ) ) {
            return $url;
        }

        $default_slug = function_exists( 'pll_default_language' ) ? pll_default_language() : '';
        $xhtml        = [];
        $default_href = '';

        foreach ( $languages as $lang ) {
            $translated_id = pll_get_post( $post->ID, $lang->slug );
            if ( ! $translated_id ) {
                continue;
            }
            $href = get_permalink( $translated_id );
            if ( ! $href ) {
                continue;
            }
            $hreflang = str_replace( '_', '-', $lang->locale );
            $xhtml[] = [ 'hreflang' => $hreflang, 'href' => $href, 'post_id' => $translated_id ];
            if ( $lang->slug === $default_slug ) {
                $default_href = $href;
            }
        }

        if ( count( $xhtml ) > 1 ) {
            if ( $default_href ) {
                $xhtml[] = [ 'hreflang' => 'x-default', 'href' => $default_href, 'post_id' => 0 ];
            }
            $url['xhtml_links'] = $xhtml;
        }

        return $url;
    }

    /* ------------------------------------------------------------------
     * WPML
     * ------------------------------------------------------------------ */

    private function register_wpml(): void {
        // WPML registers custom field translation via its admin UI (WPML > Settings >
        // Custom Fields Translation)  -  there is no programmatic filter equivalent.
        add_filter( 'rankbix_seo_sitemap_url',      [ $this, 'sitemap_hreflang_wpml' ], 10, 2 );
        add_action( 'wpml_translation_job_saved',   [ $this, 'bust_sitemap_caches' ] );
    }

    /** Add hreflang alternates to each sitemap URL for all active WPML languages. */
    public function sitemap_hreflang_wpml( array $url, WP_Post $post ): array {
        $languages = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 1 ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook
        if ( empty( $languages ) || ! is_array( $languages ) ) {
            return $url;
        }

        $post_type    = get_post_type( $post );
        $default_lang = (string) apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook
        $xhtml        = [];
        $default_href = '';

        foreach ( $languages as $code => $lang ) {
            // Returns false (not the source ID) when no translation exists for $code.
            $translated_id = apply_filters( 'wpml_object_id', $post->ID, $post_type, false, $code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook
            if ( ! $translated_id ) {
                continue;
            }
            $href = get_permalink( $translated_id );
            if ( ! $href ) {
                continue;
            }
            $locale  = str_replace( '_', '-', $lang['default_locale'] ?? $code );
            $xhtml[] = [ 'hreflang' => $locale, 'href' => $href, 'post_id' => $translated_id ];
            if ( $code === $default_lang ) {
                $default_href = $href;
            }
        }

        if ( count( $xhtml ) > 1 ) {
            if ( $default_href ) {
                $xhtml[] = [ 'hreflang' => 'x-default', 'href' => $default_href, 'post_id' => 0 ];
            }
            $url['xhtml_links'] = $xhtml;
        }

        return $url;
    }

    /* ------------------------------------------------------------------
     * Shared: inject missing translated URLs and cache busting
     * ------------------------------------------------------------------ */

    /*
     * Translated posts need no extra entries: the sitemap reads every published post of each type straight
     * from the database (no language filter), so each translation is already listed once, with its own
     * hreflang alternates from the filters above. (Adding them again here listed them twice.)
     */

    /**
     * Clear all sitemap transients when a translation is created or updated.
     * Uses RankBixSEO_Sitemap::flush_cache() so that
     * translation events (pll_save_post, wpml_translation_job_saved) which are
     * not covered by the existing save_post hook also invalidate the cache.
     */
    public function bust_sitemap_caches(): void {
        RankBixSEO_Sitemap::flush_cache();
    }
}
