<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * XML sitemap index, per-type sitemaps (paginated, 1,000 URLs per file) and the HTML sitemap.
 *
 * Lists every public post type and taxonomy that search engines may index (see RankBixSEO_Indexing),
 * so WordPress's own wp-sitemap.xml is switched off to avoid two competing sitemaps.
 */
class RankBixSEO_Sitemap {

    /** URLs per sitemap file. Google allows 50,000; smaller files build fast and stay cached. */
    const PER_PAGE = 1000;

    /** Transient that remembers how many files each type has, so a cache flush can remove all of them. */
    const PAGES_KEY = 'rankbix_seo_sitemap_pages';

    public function __construct() {
        add_filter( 'wp_sitemaps_enabled', '__return_false' );
        add_action( 'init',               [ $this, 'add_rewrite_rules' ] );
        add_action( 'admin_init',         [ $this, 'maybe_restore_rewrite_rules' ] );
        add_filter( 'query_vars',         [ $this, 'add_query_vars' ] );
        add_action( 'template_redirect',  [ $this, 'serve_sitemap' ] );
        add_filter( 'redirect_canonical', [ $this, 'disable_canonical_redirect' ], 10, 2 );
        add_action( 'save_post',           [ $this, 'bust_on_save' ], 10, 2 );
        add_action( 'delete_post',         [ $this, 'bust_on_save' ], 10, 2 ); // same rule: only a published post matters
        add_action( 'edited_term',         [ $this, 'bust_sitemap_cache' ] );
        add_action( 'created_term',        [ $this, 'bust_sitemap_cache' ] );
        add_action( 'delete_term',         [ $this, 'bust_sitemap_cache' ] );
        add_action( 'transition_post_status', [ $this, 'bust_on_unpublish' ], 10, 2 );
        add_filter( 'robots_txt',          [ $this, 'add_to_robots' ], 10, 2 );
        add_shortcode( 'rankbix_seo_sitemap', [ $this, 'shortcode' ] );
        // A noindex or exclusion setting changes which URLs belong in the sitemap.
        add_action( 'updated_option', [ $this, 'bust_on_option' ], 10, 1 );
        add_action( 'added_option',   [ $this, 'bust_on_option' ], 10, 1 );
        // A page's own noindex box can change without a post save (Content Manager bulk editor, Elementor panel,
        // importer, Duplicate Page): the page must still leave (or rejoin) the sitemap at once.
        add_action( 'added_post_meta',   [ $this, 'bust_on_noindex_meta' ], 10, 3 );
        add_action( 'updated_post_meta', [ $this, 'bust_on_noindex_meta' ], 10, 3 );
        add_action( 'deleted_post_meta', [ $this, 'bust_on_noindex_meta' ], 10, 3 );
    }

    /* ---------------------------------------------------------------
     * Prevent WordPress canonical redirect from adding trailing slashes
     * ------------------------------------------------------------- */

    public function disable_canonical_redirect( $redirect_url, $requested_url ) {
        $path = strtok( wp_parse_url( $requested_url, PHP_URL_PATH ) ?? '', '?' );
        if (
            preg_match( '#/sitemap_index\.xml/?$#', $path ) ||
            preg_match( '#/sitemap\.xml/?$#', $path ) ||
            preg_match( '#/[a-z0-9_-]+-sitemap[0-9]*\.xml/?$#', $path )
        ) {
            return false;
        }
        return $redirect_url;
    }

    /* ---------------------------------------------------------------
     * Cache management
     * ------------------------------------------------------------- */

    public function bust_on_unpublish( string $new_status, string $old_status ): void {
        if ( 'publish' === $old_status && 'publish' !== $new_status ) {
            $this->bust_sitemap_cache();
        }
    }

    /**
     * Only a saved published post changes the sitemap. Opening "Add New" creates an auto-draft and
     * autosaves fire save_post too; rebuilding every sitemap for those was wasted work.
     * Unpublishing is handled by bust_on_unpublish().
     */
    public function bust_on_save( $post_id, $post = null ): void {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) return;
        if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) return;
        $this->bust_sitemap_cache();
    }

    /** The noindex box of a published post changed: clear the cached sitemap files (drafts were never listed). */
    public function bust_on_noindex_meta( $meta_id, $object_id, $meta_key ): void {
        if ( '_rankbix_seo_noindex' !== $meta_key ) return;
        if ( 'publish' !== get_post_status( (int) $object_id ) ) return;
        self::flush_cache();
    }

    public function bust_on_option( $option ): void {
        $option = (string) $option;
        if ( 0 === strpos( $option, 'rankbix_seo_noindex_' ) || in_array( $option, [ 'rankbix_seo_sitemap_exclude_types', 'rankbix_seo_sitemap_exclude_taxonomies', 'rankbix_seo_thin_content_words' ], true ) ) {
            self::flush_cache();
        }
    }

    public function bust_sitemap_cache(): void {
        self::flush_cache();
    }

    /** Remove every cached sitemap file. Files rebuild one at a time, when a search engine asks for them. */
    public static function flush_cache(): void {
        static $done = false;
        if ( $done ) return; // saving one post can fire several hooks: flush once per request
        $done = true;
        delete_transient( 'rankbix_seo_sitemap_xml' );
        delete_transient( 'rankbix_seo_sitemap_index_xml' );
        $pages = get_transient( self::PAGES_KEY );
        $types = array_merge( RankBixSEO_Indexing::sitemap_post_types(), RankBixSEO_Indexing::sitemap_taxonomies() );
        foreach ( array_unique( array_merge( $types, is_array( $pages ) ? array_keys( $pages ) : [] ) ) as $type ) {
            $count = is_array( $pages ) && isset( $pages[ $type ] ) ? max( 1, (int) $pages[ $type ] ) : 1;
            for ( $i = 1; $i <= $count; $i++ ) {
                delete_transient( self::cache_key( $type, $i ) );
            }
            delete_transient( 'rankbix_seo_sitemap_sub_' . $type ); // pre-1.2.7 single-file cache
        }
        delete_transient( self::PAGES_KEY );
        if ( wp_using_ext_object_cache() ) wp_cache_set( 'sitemap_gen', (string) microtime( true ), 'rankbix_seo' );
        foreach ( (array) get_transient( 'rankbix_seo_html_sm_keys' ) as $html_key ) {
            delete_transient( (string) $html_key );
        }
        delete_transient( 'rankbix_seo_html_sm_keys' );
    }

    /** URLs per sitemap file (rankbix_seo_sitemap_per_page filter, 1 to 50,000). */
    private static function per_page(): int {
        return max( 1, min( 50000, (int) apply_filters( 'rankbix_seo_sitemap_per_page', self::PER_PAGE ) ) );
    }

    private static function cache_key( string $type, int $page ): string {
        // On object-cache sites a version number is part of the key, so a flush also reaches files 2 and later when
        // the cache has dropped the list of how many files each type has.
        $gen = wp_using_ext_object_cache() ? (string) wp_cache_get( 'sitemap_gen', 'rankbix_seo' ) : '';
        return 'rankbix_seo_sitemap_sub_' . $type . '_' . $page . ( '' !== $gen ? '_' . substr( md5( $gen ), 0, 8 ) : '' );
    }

    /* ---------------------------------------------------------------
     * Rewrite rules
     * ------------------------------------------------------------- */

    /** "news-sitemap.xml" is left to the News Sitemap's own rule, which is registered later. */
    const SUB_RULE = '^(?!news-sitemap)([a-z0-9_-]+?)-sitemap([0-9]*)\\.xml/?$';

    public function add_rewrite_rules(): void {
        add_rewrite_rule( '^sitemap_index\\.xml/?$', 'index.php?rankbix_seo_sitemap=index', 'top' );
        add_rewrite_rule( '^sitemap\\.xml/?$',       'index.php?rankbix_seo_sitemap=xml',   'top' );
        add_rewrite_rule( self::SUB_RULE,            'index.php?rankbix_seo_sitemap=sub&rankbix_seo_sitemap_type=$matches[1]&rankbix_seo_sitemap_page=$matches[2]', 'top' );
        add_rewrite_rule( '^html-sitemap/?$',        'index.php?rankbix_seo_sitemap=html',  'top' );
    }

    /**
     * If something flushed the rewrite rules while Rank Bix was not loaded (another plugin, a module
     * toggle, a CLI command), or an update added a rule, the sitemap stops working until the rules are
     * rebuilt. Notice that and flush once. The check reads the already-loaded rules option.
     */
    public function maybe_restore_rewrite_rules(): void {
        $rules = get_option( 'rewrite_rules' );
        if ( ! is_array( $rules ) || ( isset( $rules['^sitemap_index\\.xml/?$'] ) && isset( $rules[ self::SUB_RULE ] ) ) ) return;
        if ( get_transient( 'rankbix_seo_rules_restored' ) ) return;
        set_transient( 'rankbix_seo_rules_restored', 1, HOUR_IN_SECONDS );
        flush_rewrite_rules( false );
    }

    public function add_query_vars( array $vars ): array {
        $vars[] = 'rankbix_seo_sitemap';
        $vars[] = 'rankbix_seo_sitemap_type';
        $vars[] = 'rankbix_seo_sitemap_page';
        return $vars;
    }

    /** Public address of one sitemap file: post-sitemap.xml, post-sitemap2.xml, ... */
    public static function file_url( string $type, int $page = 1 ): string {
        return home_url( '/' . $type . '-sitemap' . ( $page > 1 ? $page : '' ) . '.xml' );
    }

    /* ---------------------------------------------------------------
     * Serve sitemap on request
     * ------------------------------------------------------------- */

    public function serve_sitemap(): void {
        $type = get_query_var( 'rankbix_seo_sitemap' );
        if ( ! $type ) return;
        if ( ! rankbix_seo_module( 'sitemap' ) ) return;

        $format = get_option( 'rankbix_seo_sitemap_format', 'xml' );

        // Legacy sitemap.xml → redirect to index
        if ( $type === 'xml' ) {
            // Redirects that depend on the sitemap format are temporary (302): browsers and CDNs keep a 301, and after the
            // format is switched back they would loop between the two addresses.
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
            wp_redirect( home_url( $format === 'html' ? '/html-sitemap/' : '/sitemap_index.xml' ), $format === 'html' ? 302 : 301 );
            exit;
        }

        // Sitemap index
        if ( $type === 'index' ) {
            if ( $format === 'html' ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/html-sitemap/' ), 302 );
                exit;
            }
            $request_path = strtok( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), '?' );
            if ( substr( $request_path, -1 ) === '/' ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/sitemap_index.xml' ), 301 );
                exit;
            }
            rankbix_seo_clean_output();
            header( 'Content-Type: application/xml; charset=UTF-8' );
            header( 'X-Robots-Tag: noindex' );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo rankbix_seo_public_urls( $this->inject_stylesheet_pi( $this->build_index_xml() ) );
            exit;
        }

        // One file of a post type or taxonomy sitemap
        if ( $type === 'sub' ) {
            if ( $format === 'html' ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/html-sitemap/' ), 302 );
                exit;
            }
            $sub_type = sanitize_key( get_query_var( 'rankbix_seo_sitemap_type' ) );
            $page_var = (string) get_query_var( 'rankbix_seo_sitemap_page' );
            $page     = '' === $page_var ? 1 : (int) $page_var;
            if ( ! $sub_type ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/sitemap_index.xml' ), 301 );
                exit;
            }
            $request_path = strtok( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), '?' );
            // One address per file: post-sitemap1.xml and a trailing slash both point at the real name.
            if ( substr( $request_path, -4 ) === 'xml/' || '1' === $page_var ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( self::file_url( $sub_type, max( 1, $page ) ), 301 );
                exit;
            }
            $xml = $page >= 1 ? $this->build_sub_xml( $sub_type, $page ) : null;
            if ( null === $xml ) {
                // Unknown type, or a file number past the end: a real 404, not an empty sitemap.
                global $wp_query;
                $wp_query->set_404();
                status_header( 404 );
                nocache_headers();
                return;
            }
            rankbix_seo_clean_output();
            header( 'Content-Type: application/xml; charset=UTF-8' );
            header( 'X-Robots-Tag: noindex' );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo rankbix_seo_public_urls( $this->inject_stylesheet_pi( $xml ) );
            exit;
        }

        if ( $type === 'html' ) {
            if ( $format === 'xml' ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/sitemap_index.xml' ), 302 );
                exit;
            }
            add_filter( 'pre_get_document_title', [ $this, 'html_sitemap_title' ], 100 );
            add_filter( 'the_content', [ $this, 'html_sitemap_content' ], 100 );
            $this->prepare_html_sitemap_query();
        }
    }

    /* ---------------------------------------------------------------
     * Stylesheet PIs  -  browsers show the sitemap as a table; bots ignore them.
     * The XSL table (with links) is used while the browser supports XSLT. Chrome and Edge remove XSLT
     * from version 158 (November 2026); they then fall back to the CSS table instead of raw XML.
     * The PIs are added at serve time so cached XML stays clean.
     * ------------------------------------------------------------- */

    /** The processing instructions that style a sitemap in a browser. Also used by the news and video sitemaps. */
    public static function stylesheet_pi(): string {
        $xsl = esc_url( add_query_arg( 'ver', RANKBIX_SEO_VERSION, RANKBIX_SEO_URL . 'assets/sitemap.xsl' ) );
        $css = esc_url( add_query_arg( 'ver', RANKBIX_SEO_VERSION, RANKBIX_SEO_URL . 'assets/sitemap.css' ) );
        return '<?xml-stylesheet type="text/xsl" href="' . $xsl . '"?><?xml-stylesheet type="text/css" href="' . $css . '"?>';
    }

    private function inject_stylesheet_pi( string $xml ): string {
        return str_replace( '<?xml version="1.0" encoding="UTF-8"?>', '<?xml version="1.0" encoding="UTF-8"?>' . self::stylesheet_pi(), $xml );
    }

    /* ---------------------------------------------------------------
     * Which URLs belong in the sitemap
     * ------------------------------------------------------------- */

    /**
     * Term IDs of a taxonomy left out of the XML and HTML sitemaps by code.
     *
     * @return int[]
     */
    private static function excluded_term_ids( string $taxonomy ): array {
        /**
         * Filter the categories, tags or other terms left out of the sitemaps.
         *
         * @since 1.2.15
         * @param int[]  $term_ids Term IDs to leave out. Empty by default.
         * @param string $taxonomy The taxonomy, e.g. "category" or "product_cat".
         */
        return array_values( array_filter( array_map( 'intval', (array) apply_filters( 'rankbix_seo_sitemap_exclude_term_ids', [], $taxonomy ) ) ) );
    }

    /** IDs left out of every sitemap by code (rankbix_seo_sitemap_exclude_ids filter). */
    private static function excluded_ids(): array {
        return array_values( array_filter( array_map( 'intval', (array) apply_filters( 'rankbix_seo_sitemap_exclude_ids', [] ) ) ) );
    }

    /**
     * When the homepage lists the latest posts it is not a page of its own, so it is added to the first
     * file of the page sitemap (or of the first post type when pages are left out). A static front page
     * is already listed as a page.
     */
    private static function home_type(): string {
        if ( 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ) return '';
        $types = RankBixSEO_Indexing::sitemap_post_types();
        if ( in_array( 'page', $types, true ) ) return 'page';
        return (string) ( $types[0] ?? '' );
    }

    /** Homepage entry for the sitemap, dated by the newest published post. */
    private static function home_url_entry(): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one query, cached with the sitemap
        $newest = (string) $wpdb->get_var( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish'" );
        $entry  = [ 'loc' => home_url( '/' ) ];
        if ( '' !== self::w3c( $newest ) ) $entry['lastmod'] = self::w3c( $newest );
        return $entry;
    }

    /**
     * Published, password-free, not-noindexed posts of one type, oldest ID first (a stable order, so a
     * post stays in the same file). Returns one column: the GMT modified date (for the index) or the ID
     * (for one file, with $limit and $offset).
     */
    private static function query_posts( string $type, bool $ids, int $limit = 0, int $offset = 0 ): array {
        global $wpdb;
        $excluded = self::excluded_ids() ?: [ 0 ]; // ID 0 never exists: keeps the query valid with nothing excluded
        $in       = implode( ',', array_fill( 0, count( $excluded ), '%d' ) );
        $args     = array_merge( [ $type ], $excluded );
        if ( $ids ) {
            $args[] = $limit;
            $args[] = $offset;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in has one %d per excluded ID, matching $args; the file is cached
            return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} ni ON ni.post_id = p.ID AND ni.meta_key = '_rankbix_seo_noindex' WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = '' AND ( ni.meta_value IS NULL OR ni.meta_value <> '1' ) AND p.ID NOT IN ($in) ORDER BY p.ID ASC LIMIT %d OFFSET %d", $args ) ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in has one %d per excluded ID, matching $args; the index is cached
        return (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.post_modified_gmt FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} ni ON ni.post_id = p.ID AND ni.meta_key = '_rankbix_seo_noindex' WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = '' AND ( ni.meta_value IS NULL OR ni.meta_value <> '1' ) AND p.ID NOT IN ($in) ORDER BY p.ID ASC", $args ) );
    }

    /**
     * Every sitemap file with its last change, for the index. Post type files take lastmod from their
     * newest post; taxonomy files from the newest post in any of their terms. A file that would be empty
     * is not listed.
     */
    private function build_index_data(): array {
        $sitemaps = [];
        $pages    = [];

        foreach ( RankBixSEO_Indexing::sitemap_post_types() as $pt ) {
            // One small column per post, in file order: the count gives the number of files,
            // and each slice's newest date is that file's lastmod.
            $dates = self::query_posts( $pt, false );
            if ( ! $dates && self::home_type() === $pt ) {
                $home         = self::home_url_entry();
                $pages[ $pt ] = 1;
                $sitemaps[]   = [ 'loc' => self::file_url( $pt ), 'lastmod' => $home['lastmod'] ?? '' ];
                continue;
            }
            if ( ! $dates ) continue;
            $chunks       = array_chunk( $dates, self::per_page() );
            $pages[ $pt ] = count( $chunks );
            foreach ( $chunks as $i => $chunk ) {
                $sitemaps[] = [ 'loc' => self::file_url( $pt, $i + 1 ), 'lastmod' => self::w3c( max( $chunk ) ) ];
            }
        }

        foreach ( RankBixSEO_Indexing::sitemap_taxonomies() as $tax ) {
            $dates = self::term_dates( $tax );
            if ( ! $dates ) continue;
            $chunks        = array_chunk( $dates, self::per_page(), true );
            $pages[ $tax ] = count( $chunks );
            foreach ( $chunks as $i => $chunk ) {
                $newest     = array_filter( $chunk );
                $sitemaps[] = [ 'loc' => self::file_url( $tax, $i + 1 ), 'lastmod' => $newest ? self::w3c( max( $newest ) ) : '' ];
            }
        }

        set_transient( self::PAGES_KEY, $pages, DAY_IN_SECONDS );
        return (array) apply_filters( 'rankbix_seo_sitemap_index', $sitemaps );
    }

    /**
     * Non-empty terms of a taxonomy in file order (term ID), each with the GMT date of its newest
     * published post. One grouped query for the whole taxonomy.
     *
     * @return array<int, string> term_id => post_modified_gmt ('' when unknown)
     */
    private static function term_dates( string $taxonomy ): array {
        global $wpdb;
        $terms = get_terms( [ 'taxonomy' => $taxonomy, 'hide_empty' => true, 'fields' => 'ids', 'orderby' => 'term_id', 'order' => 'ASC' ] );
        if ( is_wp_error( $terms ) || ! $terms ) return [];
        $terms = array_diff( array_map( 'intval', $terms ), RankBixSEO_Archive_SEO::noindexed_term_ids( $taxonomy ), self::excluded_term_ids( $taxonomy ) ); // noindexed on their own, or left out by code
        if ( ! $terms ) return [];
        $out = array_fill_keys( array_map( 'intval', $terms ), '' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one grouped query per taxonomy, result cached with the sitemap
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT tt.term_id, MAX(p.post_modified_gmt) AS modified
             FROM {$wpdb->term_taxonomy} tt
             JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
             JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_status = 'publish'
             WHERE tt.taxonomy = %s
             GROUP BY tt.term_id",
            $taxonomy
        ) );
        foreach ( (array) $rows as $row ) {
            if ( isset( $out[ (int) $row->term_id ] ) ) $out[ (int) $row->term_id ] = (string) $row->modified;
        }
        return $out;
    }

    /** Terms with posts, by name, without those noindexed on their own or left out by code (for the HTML sitemap). */
    private static function indexed_terms( string $taxonomy ) {
        $terms = get_terms( [ 'taxonomy' => $taxonomy, 'hide_empty' => true, 'orderby' => 'name', 'order' => 'ASC' ] );
        if ( is_wp_error( $terms ) ) return $terms;
        $hidden = array_merge( RankBixSEO_Archive_SEO::noindexed_term_ids( $taxonomy ), self::excluded_term_ids( $taxonomy ) );
        return $hidden ? array_values( array_filter( $terms, static fn( $t ) => ! in_array( (int) $t->term_id, $hidden, true ) ) ) : $terms;
    }

    /** MySQL GMT datetime to a W3C datetime, or '' for an empty date. */
    private static function w3c( string $gmt ): string {
        if ( '' === $gmt || 0 === strpos( $gmt, '0000-00-00' ) ) return '';
        return gmdate( 'c', (int) strtotime( $gmt . ' UTC' ) );
    }

    /**
     * URLs of one sitemap file. Returns null when the type is not in the sitemap or the file number is
     * past the last file.
     *
     * @return array|null
     */
    private function build_sub_data( string $type, int $page = 1 ): ?array {
        $urls = [];

        if ( in_array( $type, RankBixSEO_Indexing::sitemap_post_types(), true ) ) {
            $ids = self::query_posts( $type, true, self::per_page(), ( $page - 1 ) * self::per_page() );
            if ( 1 === $page && self::home_type() === $type ) {
                $urls[] = self::home_url_entry();
            }
            if ( ! $ids ) return 1 === $page ? (array) apply_filters( 'rankbix_seo_sitemap_sub_urls', $urls, $type, $page ) : null;

            // Load the posts, their fields and their featured images in a few queries, not one per post.
            _prime_post_caches( $ids, false, true );
            $thumbs = array_filter( array_map( static fn( $id ) => (int) get_post_meta( $id, '_thumbnail_id', true ), $ids ) );
            if ( $thumbs ) _prime_post_caches( array_values( array_unique( $thumbs ) ), false, true );

            // Multilingual plugins can give several posts the same address; the homepage, when added above, is listed once.
            $seen = $urls ? [ home_url( '/' ) => true ] : [];
            foreach ( $ids as $id ) {
                $post = get_post( $id );
                if ( ! $post instanceof WP_Post || RankBixSEO_Indexing::post_is_thin( $post ) ) continue;
                /**
                 * Filter whether a post is listed in the XML sitemap. Return false to leave it out, for example
                 * by a custom field. Its own noindex setting still applies first.
                 *
                 * @since 1.2.15
                 * @param bool    $include True by default.
                 * @param WP_Post $post    The post.
                 */
                if ( ! apply_filters( 'rankbix_seo_sitemap_include_post', true, $post ) ) continue;
                $permalink = (string) get_permalink( $post );
                if ( '' === $permalink || isset( $seen[ $permalink ] ) ) continue;
                $seen[ $permalink ] = true;
                $url    = [
                    'loc'     => $permalink,
                    'lastmod' => (string) get_post_modified_time( 'c', true, $post ),
                    'images'  => $this->get_post_images( $post ),
                ];
                $urls[] = (array) apply_filters( 'rankbix_seo_sitemap_url', $url, $post );
            }

        } elseif ( in_array( $type, RankBixSEO_Indexing::sitemap_taxonomies(), true ) ) {
            $dates = self::term_dates( $type );
            $slice = array_slice( $dates, ( $page - 1 ) * self::per_page(), self::per_page(), true );
            if ( ! $slice ) return 1 === $page ? [] : null;
            foreach ( $slice as $term_id => $modified ) {
                $link = get_term_link( (int) $term_id, $type );
                if ( is_wp_error( $link ) ) continue;
                $url = [ 'loc' => $link ];
                if ( '' !== self::w3c( $modified ) ) $url['lastmod'] = self::w3c( $modified );
                $urls[] = $url;
            }

        } else {
            // A post type or taxonomy that is left out (excluded or noindexed) has no sitemap file.
            if ( post_type_exists( $type ) || taxonomy_exists( $type ) ) return null;
            // Any other name is a file only when code adds URLs to it (rankbix_seo_sitemap_sub_urls).
            $extra = (array) apply_filters( 'rankbix_seo_sitemap_sub_urls', [], $type, $page );
            return $extra ? $extra : null;
        }

        /**
         * Filter the URLs of one sitemap file.
         *
         * @param array  $urls Each: loc, lastmod (W3C), images, xhtml_links.
         * @param string $type Post type or taxonomy.
         * @param int    $page File number, starting at 1. Add extra URLs only when $page is 1.
         */
        return (array) apply_filters( 'rankbix_seo_sitemap_sub_urls', $urls, $type, $page );
    }

    /* ---------------------------------------------------------------
     * XML builders (for search engine crawlers)
     * ------------------------------------------------------------- */

    private function build_index_xml(): string {
        $cached = get_transient( 'rankbix_seo_sitemap_index_xml' );
        if ( false !== $cached ) return $cached;

        $sitemaps = $this->build_index_data();
        $xml      = $this->render_index_xml( $sitemaps );
        set_transient( 'rankbix_seo_sitemap_index_xml', $xml, DAY_IN_SECONDS );
        return $xml;
    }

    private function render_index_xml( array $sitemaps ): string {
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ( $sitemaps as $sitemap ) {
            if ( empty( $sitemap['loc'] ) ) continue;
            $xml .= '  <sitemap>' . "\n";
            $xml .= '    <loc>' . esc_url( $sitemap['loc'] ) . '</loc>' . "\n";
            if ( ! empty( $sitemap['lastmod'] ) ) {
                $xml .= '    <lastmod>' . esc_html( $sitemap['lastmod'] ) . '</lastmod>' . "\n";
            }
            $xml .= '  </sitemap>' . "\n";
        }
        $xml .= '</sitemapindex>';
        return $xml;
    }

    /** XML of one sitemap file, cached until something it lists changes. Null when the file does not exist. */
    private function build_sub_xml( string $type, int $page = 1 ): ?string {
        $cache_key = self::cache_key( $type, $page );
        $cached    = get_transient( $cache_key );
        if ( false !== $cached ) return $cached;

        $urls = $this->build_sub_data( $type, $page );
        if ( null === $urls ) return null;
        $xml = $this->render_xml( $urls );
        set_transient( $cache_key, $xml, DAY_IN_SECONDS );
        return $xml;
    }

    private function get_post_images( WP_Post $post ): array {
        $images = [];
        if ( has_post_thumbnail( $post ) ) {
            $img = wp_get_attachment_image_src( get_post_thumbnail_id( $post ), 'full' );
            if ( $img ) $images[] = [ 'loc' => $img[0], 'title' => get_the_title( $post ) ];
        }
        preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $post->post_content, $matches );
        foreach ( $matches[1] as $src ) {
            if ( count( $images ) >= 5 ) break;
            if ( strpos( $src, 'data:' ) === 0 ) continue;
            $images[] = [ 'loc' => esc_url( $src ) ];
        }
        return $images;
    }

    /** Google ignores changefreq and priority, so only loc, lastmod, hreflang links and images are written. */
    private function render_xml( array $urls ): string {
        $has_hreflang = (bool) array_filter( $urls, static fn( $u ) => ! empty( $u['xhtml_links'] ) );

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
        $xml .= ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';
        if ( $has_hreflang ) {
            $xml .= ' xmlns:xhtml="http://www.w3.org/1999/xhtml"';
        }
        $xml .= '>' . "\n";
        foreach ( $urls as $url ) {
            if ( empty( $url['loc'] ) || is_wp_error( $url['loc'] ) ) continue;
            $xml .= '  <url>' . "\n";
            $xml .= '    <loc>' . esc_url( $url['loc'] ) . '</loc>' . "\n";
            if ( ! empty( $url['lastmod'] ) ) $xml .= '    <lastmod>' . esc_html( $url['lastmod'] ) . '</lastmod>' . "\n";
            if ( ! empty( $url['xhtml_links'] ) ) {
                foreach ( $url['xhtml_links'] as $alt ) {
                    $xml .= '    <xhtml:link rel="alternate" hreflang="' . esc_attr( $alt['hreflang'] ) . '" href="' . esc_url( $alt['href'] ) . '"/>' . "\n";
                }
            }
            if ( ! empty( $url['images'] ) ) {
                foreach ( $url['images'] as $img ) {
                    $xml .= '    <image:image>' . "\n";
                    $xml .= '      <image:loc>' . esc_url( $img['loc'] ) . '</image:loc>' . "\n";
                    if ( ! empty( $img['title'] ) ) {
                        $xml .= '      <image:title>' . esc_xml( RankBixSEO_Meta::readable( $img['title'] ) ) . '</image:title>' . "\n"; // HTML entities such as &nbsp; are invalid XML
                    }
                    $xml .= '    </image:image>' . "\n";
                }
            }
            $xml .= '  </url>' . "\n";
        }
        $xml .= '</urlset>';
        return $xml;
    }

    /* ---------------------------------------------------------------
     * HTML sitemap (shortcode + /html-sitemap/)
     * ------------------------------------------------------------- */

    public function html_sitemap_title( string $title ): string {
        return esc_html__( 'HTML Sitemap', 'rankbix-seo' );
    }

    public function html_sitemap_content( string $content ): string {
        global $post;
        if ( ! $post || get_query_var( 'rankbix_seo_sitemap' ) !== 'html' ) {
            return $content;
        }
        return $this->build_html();
    }

    private function prepare_html_sitemap_query(): void {
        if ( get_query_var( 'rankbix_seo_sitemap' ) !== 'html' ) return;

        global $wp_query;
        if ( ! isset( $wp_query ) ) return;

        $post_data = (object) [
            'ID'             => 0,
            'post_author'    => 0,
            'post_date'      => current_time( 'mysql' ),
            'post_date_gmt'  => get_gmt_from_date( current_time( 'mysql' ) ),
            'post_content'   => '',
            'post_title'     => esc_html__( 'HTML Sitemap', 'rankbix-seo' ),
            'post_excerpt'   => '',
            'post_status'    => 'publish',
            'comment_status' => 'closed',
            'ping_status'    => 'closed',
            'post_name'      => 'html-sitemap',
            'post_type'      => 'page',
            'guid'           => home_url( '/html-sitemap/' ),
            'filter'         => 'raw',
        ];

        $post = new WP_Post( $post_data );

        $wp_query->posts             = [ $post ];
        $wp_query->post              = $post;
        $wp_query->queried_object    = $post;
        $wp_query->queried_object_id = 0;
        $wp_query->post_count        = 1;
        $wp_query->found_posts       = 1;
        $wp_query->max_num_pages     = 1;
        $wp_query->is_404            = false;
        $wp_query->is_page           = true;
        $wp_query->is_singular       = true;
        $wp_query->is_home           = false;
        $wp_query->is_front_page     = false;
        $wp_query->is_archive        = false;
        $wp_query->is_search         = false;

        status_header( 200 );
        nocache_headers();
    }

    /* ---------------------------------------------------------------
     * Shortcode  [rankbix_seo_sitemap]
     * ------------------------------------------------------------- */

    public function shortcode( $atts ): string {
        $atts = shortcode_atts( [
            'show_pages'      => '1',
            'show_posts'      => '1',
            'show_categories' => '1',
            'show_tags'       => '1',
            'columns'         => '2',
            'orderby'         => 'title',
        ], $atts, 'rankbix_seo_sitemap' );
        return $this->build_html( $atts );
    }

    /**
     * The HTML sitemap, cached for a day per set of options and language. The cache is cleared with the XML
     * sitemaps: when a post is published, updated or unpublished, or a sitemap or noindex setting changes.
     */
    private function build_html( array $atts = [] ): string {
        $columns = isset( $atts['columns'] ) ? max( 1, min( 4, (int) $atts['columns'] ) ) : 2;
        if ( function_exists( 'wp_enqueue_style' ) ) {
            wp_enqueue_style( 'rankbix-seo-frontend', RANKBIX_SEO_URL . 'assets/css/frontend.css', [], RANKBIX_SEO_VERSION );
            $inline  = '.rankbix-seo-html-sitemap .rankbix-seo-sm-grid{grid-template-columns:repeat(' . esc_attr( (string) $columns ) . ',1fr);}';
            $inline .= '@media(max-width:600px){.rankbix-seo-html-sitemap .rankbix-seo-sm-grid{grid-template-columns:1fr;}}';
            wp_add_inline_style( 'rankbix-seo-frontend', $inline );
        }

        $lang = function_exists( 'pll_current_language' ) ? (string) pll_current_language() : (string) apply_filters( 'wpml_current_language', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook
        $key  = 'rankbix_seo_html_sm_' . md5( wp_json_encode( [ $atts, (array) apply_filters( 'rankbix_seo_sitemap_exclude_ids', [] ), $lang, get_locale() ] ) );
        $html = get_transient( $key );
        if ( is_string( $html ) ) return $html;

        $html = $this->build_html_uncached( $atts );
        set_transient( $key, $html, DAY_IN_SECONDS );
        $keys = (array) get_transient( 'rankbix_seo_html_sm_keys' );
        if ( ! in_array( $key, $keys, true ) ) {
            $keys[] = $key;
            set_transient( 'rankbix_seo_html_sm_keys', array_slice( $keys, -50 ), DAY_IN_SECONDS );
        }
        return $html;
    }

    private function build_html_uncached( array $atts ): string {
        $show_pages      = isset( $atts['show_pages'] )      ? '0' !== $atts['show_pages']      : true;
        $show_posts      = isset( $atts['show_posts'] )      ? '0' !== $atts['show_posts']      : true;
        $show_categories = isset( $atts['show_categories'] ) ? '0' !== $atts['show_categories'] : true;
        $show_tags       = isset( $atts['show_tags'] )       ? '0' !== $atts['show_tags']       : true;
        $orderby         = ( isset( $atts['orderby'] ) && $atts['orderby'] === 'date' ) ? 'date' : 'title';
        $excluded_ids    = (array) apply_filters( 'rankbix_seo_sitemap_exclude_ids', [] );
        $order           = 'date' === $orderby ? 'DESC' : 'ASC'; // "Newest first" for dates, A to Z for titles

        ob_start();
        echo '<div class="rankbix-seo-html-sitemap">';

        if ( $show_pages ) {
            $all = [];
            $_o  = 0;
            do {
                $_b  = get_posts( [ 'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 500, 'offset' => $_o, 'orderby' => $orderby, 'order' => $order, 'update_post_term_cache' => false ] );
                $all = array_merge( $all, $_b );
                $_o += 500;
            } while ( count( $_b ) === 500 );
            $pages = array_filter( $all, fn( $p ) => ! in_array( $p->ID, $excluded_ids, true ) && ! RankBixSEO_Indexing::post_noindex( $p ) && apply_filters( 'rankbix_seo_sitemap_include_post', true, $p ) );
            if ( ! empty( $pages ) ) {
                echo '<div class="rankbix-seo-sm-section"><h3>' . esc_html__( 'Pages', 'rankbix-seo' ) . '</h3><div class="rankbix-seo-sm-grid">';
                foreach ( $pages as $p ) {
                    echo '<a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_post_field( 'post_title', $p->ID ) );
                    if ( $orderby === 'date' ) echo '<span class="rankbix-seo-sm-date">' . esc_html( get_the_modified_date( 'M j, Y', $p ) ) . '</span>';
                    echo '</a>';
                }
                echo '</div></div>';
            }
        }

        if ( $show_posts ) {
            $all = [];
            $_o  = 0;
            do {
                $_b  = get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 500, 'offset' => $_o, 'orderby' => $orderby, 'order' => $order, 'update_post_term_cache' => false ] );
                $all = array_merge( $all, $_b );
                $_o += 500;
            } while ( count( $_b ) === 500 );
            $posts = array_filter( $all, fn( $p ) => ! in_array( $p->ID, $excluded_ids, true ) && ! RankBixSEO_Indexing::post_noindex( $p ) && apply_filters( 'rankbix_seo_sitemap_include_post', true, $p ) );
            if ( ! empty( $posts ) ) {
                echo '<div class="rankbix-seo-sm-section"><h3>' . esc_html__( 'Posts', 'rankbix-seo' ) . '</h3><div class="rankbix-seo-sm-grid">';
                foreach ( $posts as $p ) {
                    echo '<a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_post_field( 'post_title', $p->ID ) );
                    if ( $orderby === 'date' ) echo '<span class="rankbix-seo-sm-date">' . esc_html( get_the_modified_date( 'M j, Y', $p ) ) . '</span>';
                    echo '</a>';
                }
                echo '</div></div>';
            }
        }

        if ( $show_categories ) {
            $cats = RankBixSEO_Indexing::taxonomy_noindex( 'category' ) ? [] : self::indexed_terms( 'category' );
            if ( ! is_wp_error( $cats ) && ! empty( $cats ) ) {
                echo '<div class="rankbix-seo-sm-section"><h3>' . esc_html__( 'Categories', 'rankbix-seo' ) . '</h3><ul class="rankbix-seo-sm-cat-list">';
                foreach ( $cats as $cat ) {
                    echo '<li><a href="' . esc_url( get_term_link( $cat ) ) . '">' . esc_html( $cat->name ) . '<span class="count">(' . esc_html( (string) $cat->count ) . ')</span></a></li>';
                }
                echo '</ul></div>';
            }
        }

        if ( $show_tags ) {
            $tags = RankBixSEO_Indexing::taxonomy_noindex( 'post_tag' ) ? [] : self::indexed_terms( 'post_tag' );
            if ( ! is_wp_error( $tags ) && ! empty( $tags ) ) {
                echo '<div class="rankbix-seo-sm-section"><h3>' . esc_html__( 'Tags', 'rankbix-seo' ) . '</h3><div class="rankbix-seo-sm-grid">';
                foreach ( $tags as $tag ) {
                    echo '<a href="' . esc_url( get_term_link( $tag ) ) . '">' . esc_html( $tag->name ) . '<span class="rankbix-seo-sm-date">(' . esc_html( (string) $tag->count ) . ' ' . esc_html__( 'posts', 'rankbix-seo' ) . ')</span></a>';
                }
                echo '</div></div>';
            }
        }

        echo '</div>';
        return (string) ob_get_clean();
    }

    /* ---------------------------------------------------------------
     * robots.txt
     * ------------------------------------------------------------- */

    public function add_to_robots( string $output, bool $public ): string {
        if ( ! $public ) return $output;
        $format = get_option( 'rankbix_seo_sitemap_format', 'xml' );
        if ( $format !== 'html' ) $output .= "\nSitemap: " . home_url( '/sitemap_index.xml' ) . "\n";
        if ( $format !== 'xml' )  $output .= "\nSitemap: " . home_url( '/html-sitemap/' ) . "\n";
        return $output;
    }
}
