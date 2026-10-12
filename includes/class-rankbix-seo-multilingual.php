<?php
/**
 * Multilingual compatibility layer for Polylang and WPML.
 *
 * Handles two things:
 *  1. Registers SEO meta keys with the active translation plugin so translated
 *     posts start with pre-filled fields the translator can then localise.
 *  2. Injects xhtml:link hreflang alternates into the XML sitemap for every URL
 *     that has a translated counterpart, including adding the translated post URLs
 *     themselves as <url> entries (language plugins filter get_posts() to the
 *     default language only, so translated posts must be injected after the fact).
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
        add_filter( 'rankbix_seo_sitemap_sub_urls', [ $this, 'inject_translated_urls' ], 10, 1 );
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
            // post_id is stored so inject_translated_urls can get accurate lastmod.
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
        add_filter( 'rankbix_seo_sitemap_sub_urls', [ $this, 'inject_translated_urls' ], 10, 1 );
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

    /**
     * Polylang and WPML both hook pre_get_posts to constrain queries to the
     * current (default) language. This means build_sub_data()'s get_posts() call
     * only returns default-language posts  -  translated posts never appear as
     * <url> entries in the sitemap at all.
     *
     * This filter runs after build_sub_data() and injects a <url> entry for every
     * translated post referenced in xhtml_links that is not already a <loc>. Each
     * injected entry carries its own full xhtml_links set (same alternates as the
     * source) so Google sees reciprocal hreflang on every language version.
     */
    public function inject_translated_urls( array $urls ): array {
        if ( empty( $urls ) ) {
            return $urls;
        }

        // Index existing locs to skip duplicates.
        $existing_locs = [];
        foreach ( $urls as $url ) {
            if ( ! empty( $url['loc'] ) ) {
                $existing_locs[ $url['loc'] ] = true;
            }
        }

        $extra = [];
        foreach ( $urls as $url ) {
            if ( empty( $url['xhtml_links'] ) ) {
                continue;
            }
            foreach ( $url['xhtml_links'] as $alt ) {
                // x-default is an alias, not a standalone URL entry.
                if ( $alt['hreflang'] === 'x-default' ) {
                    continue;
                }
                $href = $alt['href'];
                if ( isset( $existing_locs[ $href ] ) ) {
                    continue;
                }
                $existing_locs[ $href ] = true;

                // Get accurate lastmod from the translated post if we have its ID.
                $post_id = ! empty( $alt['post_id'] ) ? (int) $alt['post_id'] : 0;
                if ( $post_id && get_post_meta( $post_id, '_rankbix_seo_noindex', true ) === '1' ) {
                    continue;
                }
                if ( $post_id && get_post( $post_id ) && ! empty( get_post( $post_id )->post_password ) ) {
                    continue;
                }
                $lastmod = $post_id
                    ? (string) get_the_modified_date( 'Y-m-d', $post_id )
                    : ( $url['lastmod'] ?? '' );

                $extra[] = [
                    'loc'         => $href,
                    'lastmod'     => $lastmod,
                    'priority'    => $url['priority'] ?? '0.6',
                    'changefreq'  => $url['changefreq'] ?? 'weekly',
                    'xhtml_links' => $url['xhtml_links'],
                ];
            }
        }

        return array_merge( $urls, $extra );
    }

    /**
     * Clear all sitemap transients when a translation is created or updated.
     * Mirrors the logic in RankBixSEO_Sitemap::bust_sitemap_cache() so that
     * translation events (pll_save_post, wpml_translation_job_saved) which are
     * not covered by the existing save_post hook also invalidate the cache.
     */
    public function bust_sitemap_caches(): void {
        delete_transient( 'rankbix_seo_sitemap_xml' );
        delete_transient( 'rankbix_seo_sitemap_index_xml' );

        $types = array_merge(
            (array) apply_filters( 'rankbix_seo_sitemap_post_types', [ 'post', 'page' ] ),
            (array) apply_filters( 'rankbix_seo_sitemap_taxonomies', [ 'category', 'post_tag' ] )
        );
        foreach ( $types as $type ) {
            delete_transient( 'rankbix_seo_sitemap_sub_' . $type );
        }
    }
}
