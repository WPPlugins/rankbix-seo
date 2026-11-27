<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RankBixSEO_Importer {

    public function __construct() {
        add_action( 'admin_menu',                 [ $this, 'add_menu' ] );
        add_action( 'admin_enqueue_scripts',      [ $this, 'enqueue' ] );
        add_action( 'wp_ajax_rankbix_seo_import_preview', [ $this, 'ajax_preview' ] );
        add_action( 'wp_ajax_rankbix_seo_import_run',     [ $this, 'ajax_run' ] );
    }

    public function add_menu(): void {
        add_submenu_page(
            null,
            __( 'Import SEO Data', 'rankbix-seo' ),
            __( 'Import SEO Data', 'rankbix-seo' ),
            'manage_options',
            'rankbix-seo-import',
            [ $this, 'render_page' ]
        );
    }

    public function enqueue( string $hook ): void {
        if ( 'rank-bix-seo_page_rankbix-seo-import' !== $hook && 'rank-bix-seo_page_rankbix-seo-content' !== $hook ) {
            return;
        }
        wp_enqueue_style( 'rankbix-seo-admin', RANKBIX_SEO_URL . 'assets/css/admin.css', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/css/admin.css' ) );
        wp_enqueue_script( 'rankbix-seo-importer', RANKBIX_SEO_URL . 'assets/js/importer.js', [], (string) filemtime( RANKBIX_SEO_DIR . 'assets/js/importer.js' ), true ); // file date: an old cached copy would import only the first batch
        wp_localize_script( 'rankbix-seo-importer', 'rankbixSeoImportData', [
            'nonce' => wp_create_nonce( 'rankbix_seo_import' ),
        ] );
    }

    private function detect(): array {
        global $wpdb;
        $available = [];
		
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$yoast_count = $this->count_posts_with( self::SOURCE_KEYS['yoast'] );
        if ( $yoast_count > 0 || $this->archive_rows( 'yoast' ) ) {
            $available['yoast'] = [
                'label'  => __( 'Yoast SEO', 'rankbix-seo' ),
                'count'  => $yoast_count,
                'fields' => [ 'title', 'description', 'focus keyword', 'canonical', 'noindex', 'nofollow', 'social title, description and image', 'category, tag and author SEO' ],
            ];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rm_count = $this->count_posts_with( self::SOURCE_KEYS['rankmath'] );
        if ( $rm_count > 0 || $this->archive_rows( 'rankmath' ) ) {
            $available['rankmath'] = [
                'label'  => __( 'Rank Math', 'rankbix-seo' ),
                'count'  => $rm_count,
                'fields' => [ 'title', 'description', 'focus keyword', 'canonical', 'noindex', 'nofollow', 'social title, description and image', 'category, tag and author SEO' ],
            ];
        }

        $aioseo_table = esc_sql( $wpdb->prefix . 'aioseo_posts' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $aioseo_exists = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s',
                $aioseo_table
            )
        );
        if ( $aioseo_exists > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $aioseo_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$aioseo_table}`" );
            $available['aioseo'] = [
                'label'  => __( 'All in One SEO', 'rankbix-seo' ),
                'count'  => $aioseo_count,
                'fields' => [ 'title', 'description', 'focus keyword', 'canonical', 'noindex', 'nofollow', 'social title and description' ],
            ];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $sp_count = $this->count_posts_with( self::SOURCE_KEYS['seopress'] );
        if ( $sp_count > 0 || $this->archive_rows( 'seopress' ) ) {
            $available['seopress'] = [
                'label'  => __( 'SEOPress', 'rankbix-seo' ),
                'count'  => $sp_count,
                'fields' => [ 'title', 'description', 'focus keyword', 'canonical', 'noindex', 'nofollow', 'social title and description', 'category and tag SEO' ],
            ];
        }

        return $available;
    }

    /** Every post-meta key each plugin uses for the data we import: a post with any of them is imported. */
    const SOURCE_KEYS = [
        'yoast'    => [ '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw', '_yoast_wpseo_canonical', '_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_opengraph-image-id', '_yoast_wpseo_opengraph-title', '_yoast_wpseo_opengraph-description' ],
        'rankmath' => [ 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_canonical_url', 'rank_math_robots', 'rank_math_facebook_image_id', 'rank_math_facebook_title', 'rank_math_facebook_description' ],
        'seopress' => [ '_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw', '_seopress_robots_canonical', '_seopress_robots_index', '_seopress_robots_follow', '_seopress_social_fb_title', '_seopress_social_fb_desc' ],
    ];

    /** Copies a custom social (Open Graph) title and description, with the source plugin's variables resolved. */
    private function import_social( int $post_id, string $title, string $desc, bool $overwrite ): void {
        $title = $this->resolve_tokens( $title, $post_id );
        $desc  = $this->resolve_tokens( $desc, $post_id );
        if ( '' !== $title && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_og_title', true ) ) ) {
            update_post_meta( $post_id, '_rankbix_seo_og_title', RankBixSEO_Meta::clean_text( $title ) );
        }
        if ( '' !== $desc && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_og_description', true ) ) ) {
            update_post_meta( $post_id, '_rankbix_seo_og_description', RankBixSEO_Meta::clean_text( $desc, true ) );
        }
    }

    /** IDs of posts that have at least one of the meta keys (not only a title). */
    private function post_ids_with( array $keys ): array {
        global $wpdb;
        $in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        // Existing posts only (not revisions or menu items), in a stable order so batches never overlap.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is a list of %s placeholders
        return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key IN ($in) AND pm.meta_value <> '' AND p.post_type NOT IN ('revision','nav_menu_item') ORDER BY pm.post_id", $keys ) ) );
    }

    private function count_posts_with( array $keys ): int {
        global $wpdb;
        $in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is a list of %s placeholders
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> ''", $keys ) );
    }

    public function ajax_preview(): void {
        check_ajax_referer( 'rankbix_seo_import', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Unauthorized', 'rankbix-seo' ) ); }
        $source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
        wp_send_json_success( [ 'sample' => $this->get_sample( $source, 5 ) ] );
    }

    public function ajax_run(): void {
        check_ajax_referer( 'rankbix_seo_import', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Unauthorized', 'rankbix-seo' ) ); }
        $source    = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
        $overwrite = isset( $_POST['overwrite'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['overwrite'] ) );
        $batch     = isset( $_POST['batch'] ) ? absint( wp_unslash( $_POST['batch'] ) ) : 0;
        wp_send_json_success( $this->run_import( $source, $overwrite, $batch ) );
    }

    /** Posts per request: a site with thousands of posts is imported in several requests, not one long one. */
    const BATCH = 300;

    private function get_sample( string $source, int $limit = 5 ): array {
        global $wpdb;

        if ( $source === 'yoast' ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT pm.post_id,
                    MAX(CASE WHEN pm.meta_key='_yoast_wpseo_title' THEN pm.meta_value END) as title,
                    MAX(CASE WHEN pm.meta_key='_yoast_wpseo_metadesc' THEN pm.meta_value END) as description,
                    MAX(CASE WHEN pm.meta_key='_yoast_wpseo_focuskw' THEN pm.meta_value END) as focuskw,
                    p.post_title
                FROM {$wpdb->postmeta} pm
                JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key IN ('_yoast_wpseo_title','_yoast_wpseo_metadesc','_yoast_wpseo_focuskw')
                AND p.post_status = 'publish'
                GROUP BY pm.post_id
                LIMIT %d",
                $limit
            ) );
        } elseif ( $source === 'rankmath' ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT pm.post_id,
                    MAX(CASE WHEN pm.meta_key='rank_math_title' THEN pm.meta_value END) as title,
                    MAX(CASE WHEN pm.meta_key='rank_math_description' THEN pm.meta_value END) as description,
                    MAX(CASE WHEN pm.meta_key='rank_math_focus_keyword' THEN pm.meta_value END) as focuskw,
                    p.post_title
                FROM {$wpdb->postmeta} pm
                JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key IN ('rank_math_title','rank_math_description','rank_math_focus_keyword')
                AND p.post_status = 'publish'
                GROUP BY pm.post_id
                LIMIT %d",
                $limit
            ) );
        } elseif ( $source === 'aioseo' ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT a.post_id, a.title, a.description, a.keyphrases, p.post_title
                FROM {$wpdb->prefix}aioseo_posts a
                JOIN {$wpdb->posts} p ON p.ID = a.post_id
                WHERE p.post_status = 'publish'
                LIMIT %d",
                $limit
            ) );
            foreach ( $results as &$r ) {
                if ( ! empty( $r->keyphrases ) ) {
                    $kp = json_decode( $r->keyphrases, true );
                    $r->focuskw = $kp['focus']['keyphrase'] ?? '';
                }
            }
            unset( $r );
        } elseif ( $source === 'seopress' ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT pm.post_id,
                    MAX(CASE WHEN pm.meta_key='_seopress_titles_title' THEN pm.meta_value END) as title,
                    MAX(CASE WHEN pm.meta_key='_seopress_titles_desc' THEN pm.meta_value END) as description,
                    MAX(CASE WHEN pm.meta_key='_seopress_analysis_target_kw' THEN pm.meta_value END) as focuskw,
                    p.post_title
                FROM {$wpdb->postmeta} pm
                JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key IN ('_seopress_titles_title','_seopress_titles_desc','_seopress_analysis_target_kw')
                AND p.post_status = 'publish'
                GROUP BY pm.post_id
                LIMIT %d",
                $limit
            ) );
        } else {
            return [];
        }

        $rows = [];
        foreach ( $results ?? [] as $r ) {
            $rows[] = [
                'post_id'    => (int) $r->post_id,
                'post_title' => $r->post_title,
                // What Rank Bix will show: the converted template with its variables filled in.
                'title'      => self::preview_text( $this->to_rankbix_vars( (string) ( $r->title ?? '' ), (int) $r->post_id ), (int) $r->post_id ),
                'desc'       => self::preview_text( $this->to_rankbix_vars( (string) ( $r->description ?? '' ), (int) $r->post_id ), (int) $r->post_id ),
                'focuskw'    => $r->focuskw ?? '',
            ];
        }
        return $rows;
    }

    private static function preview_text( string $tpl, int $post_id ): string {
        $post = get_post( $post_id );
        return $post && '' !== $tpl ? RankBixSEO_Meta::score_text( $post, $tpl ) : $tpl;
    }

    /**
     * One batch of an import. Categories, tags and authors are done with the first batch. 'done' tells the
     * screen when to stop asking for the next batch.
     */
    private function run_import( string $source, bool $overwrite, int $batch = 0 ): array {
        if ( ! in_array( $source, [ 'aioseo', 'seopress', 'yoast', 'rankmath' ], true ) ) {
            return [ 'imported' => 0, 'skipped' => 0, 'error' => 'Unknown source', 'done' => true ];
        }
        $archives = 0 === $batch && 'aioseo' !== $source ? $this->import_archives( $source, $overwrite ) : [ 'terms' => 0, 'authors' => 0 ];
        if ( 'aioseo' === $source ) {
            $res = $this->import_aioseo( $overwrite, $batch );
        } else {
            $ids   = $this->post_ids_with( self::SOURCE_KEYS[ $source ] );
            $slice = array_slice( $ids, $batch * self::BATCH, self::BATCH );
            $res   = 'seopress' === $source ? $this->import_seopress( $overwrite, $slice ) : $this->import_posts( $source, $overwrite, $slice );
            $res['total'] = count( $ids );
            $res['done']  = ( $batch + 1 ) * self::BATCH >= count( $ids );
        }
        return $archives + $res;
    }

    /* ---------------------------------------------------------------
     * Categories, tags, custom taxonomy terms and author archives
     * ------------------------------------------------------------- */

    /** Rows of term or author SEO data the source plugin left (a quick existence check for detection). */
    private function archive_rows( string $source ): bool {
        global $wpdb;
        if ( 'yoast' === $source ) {
            $tax = get_option( 'wpseo_taxonomy_meta' );
            if ( is_array( $tax ) && array_filter( $tax ) ) return true;
            $keys = [ 'wpseo_title', 'wpseo_metadesc', 'wpseo_noindex_author' ];
        } elseif ( 'rankmath' === $source ) {
            $keys = [ 'rank_math_title', 'rank_math_description', 'rank_math_robots' ];
        } else {
            $keys = [ '_seopress_titles_title', '_seopress_titles_desc', '_seopress_robots_index' ];
        }
        $in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is a list of %s placeholders
        $found = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->termmeta} WHERE meta_key IN ($in) AND meta_value <> '' LIMIT 1", $keys ) );
        if ( ! $found && 'seopress' !== $source ) {
            $found = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->usermeta} WHERE meta_key IN ($in) AND meta_value <> '' LIMIT 1", $keys ) );
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        return $found;
    }

    /**
     * Copies the SEO title, description and noindex of terms and authors. Their variables become Rank Bix
     * variables (term or author name, separator, site name, year), so the titles keep working as templates.
     *
     * @return array{terms: int, authors: int}
     */
    private function import_archives( string $source, bool $overwrite ): array {
        global $wpdb;
        $terms     = 0;
        $authors   = 0;
        $term_keys = [];

        if ( 'yoast' === $source ) {
            foreach ( (array) get_option( 'wpseo_taxonomy_meta', [] ) as $taxonomy => $by_term ) {
                if ( ! taxonomy_exists( (string) $taxonomy ) || ! is_array( $by_term ) ) continue;
                foreach ( $by_term as $term_id => $m ) {
                    if ( ! is_array( $m ) || ! get_term( (int) $term_id, (string) $taxonomy ) instanceof WP_Term ) continue;
                    $terms += (int) $this->save_archive( 'term', (int) $term_id, (string) ( $m['wpseo_title'] ?? '' ), (string) ( $m['wpseo_desc'] ?? '' ), 'noindex' === ( $m['wpseo_noindex'] ?? '' ), $overwrite );
                }
            }
            $user_keys = [ 'wpseo_title', 'wpseo_metadesc', 'wpseo_noindex_author' ];
        } elseif ( 'rankmath' === $source ) {
            $term_keys = $user_keys = [ 'rank_math_title', 'rank_math_description', 'rank_math_robots' ];
        } else {
            $term_keys = [ '_seopress_titles_title', '_seopress_titles_desc', '_seopress_robots_index' ];
            $user_keys = []; // SEOPress has no author archive settings
        }

        if ( ! empty( $term_keys ) ) {
            $in = implode( ',', array_fill( 0, count( $term_keys ), '%s' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is a list of %s placeholders
            $ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN ($in) AND meta_value <> ''", $term_keys ) ) );
            foreach ( $ids as $term_id ) {
                [ $tk, $dk, $nk ] = $term_keys;
                $terms += (int) $this->save_archive( 'term', $term_id, (string) get_term_meta( $term_id, $tk, true ), (string) get_term_meta( $term_id, $dk, true ), self::source_noindex( $source, get_term_meta( $term_id, $nk, true ) ), $overwrite );
            }
        }
        if ( $user_keys ) {
            $in = implode( ',', array_fill( 0, count( $user_keys ), '%s' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is a list of %s placeholders
            $ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ($in) AND meta_value <> ''", $user_keys ) ) );
            foreach ( $ids as $user_id ) {
                [ $tk, $dk, $nk ] = $user_keys;
                $authors += (int) $this->save_archive( 'user', $user_id, (string) get_user_meta( $user_id, $tk, true ), (string) get_user_meta( $user_id, $dk, true ), self::source_noindex( $source, get_user_meta( $user_id, $nk, true ) ), $overwrite );
            }
        }
        return [ 'terms' => $terms, 'authors' => $authors ];
    }

    /** The source plugin's noindex value: Yoast "on" (authors), Rank Math a robots list, SEOPress "yes". */
    private static function source_noindex( string $source, $value ): bool {
        if ( 'rankmath' === $source ) {
            return is_array( $value ) ? in_array( 'noindex', $value, true ) : false !== strpos( (string) $value, 'noindex' );
        }
        return in_array( (string) $value, [ 'on', 'yes', 'noindex', '1' ], true );
    }

    /** Saves one term's or author's values; existing Rank Bix values stay unless $overwrite. True when anything was saved. */
    private function save_archive( string $kind, int $id, string $title, string $desc, bool $noindex, bool $overwrite ): bool {
        $get  = 'term' === $kind ? 'get_term_meta' : 'get_user_meta';
        $set  = 'term' === $kind ? 'update_term_meta' : 'update_user_meta';
        $vals = [
            RankBixSEO_Archive_SEO::TITLE   => RankBixSEO_Meta::clean_text( self::archive_vars( $title, $kind ) ),
            RankBixSEO_Archive_SEO::DESC    => RankBixSEO_Meta::clean_text( self::archive_vars( $desc, $kind ), true ),
            RankBixSEO_Archive_SEO::NOINDEX => $noindex ? '1' : '',
        ];
        $saved = false;
        foreach ( $vals as $key => $value ) {
            if ( '' === $value || ( ! $overwrite && '' !== (string) $get( $id, $key, true ) ) ) continue;
            $set( $id, $key, $value );
            $saved = true;
        }
        if ( $saved ) RankBixSEO_Archive_SEO::mark_used( 'term' === $kind ? 'terms' : 'users' );
        return $saved;
    }

    /** Yoast (%%x%%), SEOPress (%%x%%) and Rank Math (%x%) variables as Rank Bix variables for an archive. */
    private static function archive_vars( string $text, string $kind ): string {
        $text = trim( $text );
        if ( '' === $text ) return '';
        $name = 'term' === $kind ? '%term_title%' : '%author%';
        $map  = [
            'title' => $name, 'term_title' => $name, 'term' => $name, 'term_name' => $name, 'category' => $name, 'tag' => $name, 'archive_title' => $name,
            'name' => $name, 'author' => $name, 'author_name' => $name, 'user_name' => $name, 'author_first_name' => $name,
            'sep' => '%sep%', 'separator' => '%sep%', 'separator_sa' => '%sep%',
            'sitename' => '%site_name%', 'site_title' => '%site_name%', 'sitetitle' => '%site_name%',
            'currentyear' => '%year%', 'current_year' => '%year%', 'year' => '%year%',
            'page' => '%page%', 'pagenumber' => '%page%', 'page_number' => '%page%',
            'sitedesc' => get_bloginfo( 'description' ), 'tagline' => get_bloginfo( 'description' ),
        ];
        $swap = static fn( $m ) => $map[ strtolower( $m[1] ) ] ?? ''; // anything else has no equivalent and is left out
        $text = (string) preg_replace_callback( '/%%([a-z0-9_]+)%%/i', $swap, $text );
        $text = (string) preg_replace_callback( '/%([a-z_]+)(?:\([^)]*\))?%/i', static fn( $m ) => in_array( '%' . strtolower( $m[1] ) . '%', [ '%term_title%', '%author%', '%sep%', '%site_name%', '%year%', '%page%' ], true ) ? $m[0] : $swap( $m ), $text );
        // Tidy what removed variables leave behind: doubled separators and a separator at either end.
        $text = (string) preg_replace( '/(?:\s*%sep%\s*){2,}/', ' %sep% ', $text );
        $text = (string) preg_replace( '/^(?:\s*%sep%)+|(?:%sep%\s*)+$/', '', $text );
        return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
    }

    private function import_posts( string $source, bool $overwrite, array $post_ids ): array {
        global $wpdb;

        $map = [
            'yoast' => [
                'title'     => '_yoast_wpseo_title',
                'desc'      => '_yoast_wpseo_metadesc',
                'focuskw'   => '_yoast_wpseo_focuskw',
                'canonical' => '_yoast_wpseo_canonical',
                'noindex'   => '_yoast_wpseo_meta-robots-noindex',
                'og_image'  => '_yoast_wpseo_opengraph-image-id',
                'og_title'  => '_yoast_wpseo_opengraph-title',
                'og_desc'   => '_yoast_wpseo_opengraph-description',
                'nofollow'  => '_yoast_wpseo_meta-robots-nofollow',
            ],
            'rankmath' => [
                'title'     => 'rank_math_title',
                'desc'      => 'rank_math_description',
                'focuskw'   => 'rank_math_focus_keyword',
                'canonical' => 'rank_math_canonical_url',
                'noindex'   => 'rank_math_robots',
                'og_image'  => 'rank_math_facebook_image_id',
                'og_title'  => 'rank_math_facebook_title',
                'og_desc'   => 'rank_math_facebook_description',
            ],
        ];

        if ( ! isset( $map[ $source ] ) ) return [ 'imported' => 0, 'skipped' => 0, 'error' => 'Unknown source' ];
        $keys     = $map[ $source ];

        $imported = 0;
        $skipped  = 0;
        $errors   = 0;

        foreach ( $post_ids as $post_id ) {
            $post_id = (int) $post_id;
            try {
                $src_title = get_post_meta( $post_id, $keys['title'], true );
                if ( $src_title ) {
                    $src_title = $this->to_rankbix_vars( (string) $src_title, $post_id );
                    if ( '' !== $src_title && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_title', true ) ) ) {
                        update_post_meta( $post_id, '_rankbix_seo_title', RankBixSEO_Meta::clean_text( $src_title ) );
                    }
                }

                $src_desc = $this->to_rankbix_vars( (string) get_post_meta( $post_id, $keys['desc'], true ), $post_id );
                if ( $src_desc && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_description', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_description', RankBixSEO_Meta::clean_text( $src_desc, true ) );
                }

                // Social image: an attachment ID in both plugins; only a real image in the media library is used.
                $og_id = absint( get_post_meta( $post_id, $keys['og_image'], true ) );
                if ( $og_id && wp_attachment_is_image( $og_id ) && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_og_image_id', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_og_image_id', $og_id );
                }

                $this->import_social( $post_id, (string) get_post_meta( $post_id, $keys['og_title'], true ), (string) get_post_meta( $post_id, $keys['og_desc'], true ), $overwrite );

                $src_kw = get_post_meta( $post_id, $keys['focuskw'], true );
                if ( $src_kw && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_focus_keyword', true ) ) ) {
                    if ( $source === 'rankmath' ) $src_kw = explode( ',', $src_kw )[0];
                    update_post_meta( $post_id, '_rankbix_seo_focus_keyword', RankBixSEO_Meta::clean_text( $src_kw ) );
                }

                $src_can = get_post_meta( $post_id, $keys['canonical'], true );
                if ( $src_can && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_canonical', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_canonical', esc_url_raw( $src_can ) );
                }

                $src_noindex = get_post_meta( $post_id, $keys['noindex'], true );
                $is_noindex  = false;
                $is_nofollow = false;
                if ( $source === 'yoast' ) {
                    $is_noindex  = $src_noindex === '1';
                    $is_nofollow = '1' === (string) get_post_meta( $post_id, $keys['nofollow'], true );
                }
                if ( $source === 'rankmath' ) {
                    // One robots list holds both: ["noindex", "nofollow"].
                    $robots      = is_array( $src_noindex ) ? $src_noindex : (array) maybe_unserialize( (string) $src_noindex );
                    $is_noindex  = in_array( 'noindex', $robots, true );
                    $is_nofollow = in_array( 'nofollow', $robots, true );
                }
                if ( $is_noindex && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_noindex', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_noindex', '1' );
                }
                // Nofollow was only imported from SEOPress; Yoast and Rank Math settings were dropped.
                if ( $is_nofollow && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_nofollow', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_nofollow', '1' );
                }

                RankBixSEO_Meta::store_score( $post_id ); // imported keywords and titles change the score
                $imported++;
            } catch ( \Throwable $e ) {
                $errors++;
            }
        }

        return [ 'imported' => $imported, 'skipped' => $skipped, 'errors' => $errors, 'total' => count( $post_ids ) ];
    }

    private function import_aioseo( bool $overwrite, int $batch = 0 ): array {
        global $wpdb;
        $table    = esc_sql( $wpdb->prefix . 'aioseo_posts' );
        $imported = 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM `{$table}` ORDER BY id LIMIT %d OFFSET %d", self::BATCH, $batch * self::BATCH ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        );
        foreach ( $results as $row ) {
            $post_id = (int) $row->post_id;
            // AIOSEO keeps rows for deleted posts: never write data for a post that is not there.
            $row_post = get_post( $post_id );
            if ( ! $row_post || 'revision' === $row_post->post_type ) continue;
            $title   = $this->to_rankbix_vars( (string) ( $row->title ?? '' ), $post_id );
            $desc    = $this->to_rankbix_vars( (string) ( $row->description ?? '' ), $post_id );
            if ( $title && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_title', true ) ) ) {
                update_post_meta( $post_id, '_rankbix_seo_title', RankBixSEO_Meta::clean_text( $title ) );
            }
            if ( $desc && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_description', true ) ) ) {
                update_post_meta( $post_id, '_rankbix_seo_description', RankBixSEO_Meta::clean_text( $desc, true ) );
            }
            if ( ! empty( $row->canonical_url ) && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_canonical', true ) ) ) {
                update_post_meta( $post_id, '_rankbix_seo_canonical', esc_url_raw( $row->canonical_url ) );
            }
            // With "use default settings" on, AIOSEO ignores the post's own robots values (they may be left
            // over from before), so they are only copied when the post has its own robots settings.
            $own_robots = isset( $row->robots_default ) && empty( $row->robots_default );
            if ( $own_robots && ! empty( $row->robots_noindex ) && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_noindex', true ) ) ) {
                update_post_meta( $post_id, '_rankbix_seo_noindex', '1' );
            }
            if ( $own_robots && ! empty( $row->robots_nofollow ) && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_nofollow', true ) ) ) {
                update_post_meta( $post_id, '_rankbix_seo_nofollow', '1' );
            }
            $this->import_social( $post_id, (string) ( $row->og_title ?? '' ), (string) ( $row->og_description ?? '' ), $overwrite );
            if ( ! empty( $row->keyphrases ) ) {
                $kp = json_decode( $row->keyphrases, true );
                $kw = $kp['focus']['keyphrase'] ?? '';
                if ( $kw && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_focus_keyword', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_focus_keyword', RankBixSEO_Meta::clean_text( $kw ) );
                }
            }
            RankBixSEO_Meta::store_score( $post_id ); // imported keywords and titles change the score
            $imported++;
        }

        return [ 'imported' => $imported, 'skipped' => 0, 'errors' => 0, 'total' => $total, 'done' => ( $batch + 1 ) * self::BATCH >= $total ];
    }

    private function import_seopress( bool $overwrite, array $post_ids ): array {
        global $wpdb;

        $imported = 0;
        $errors   = 0;

        foreach ( $post_ids as $post_id ) {
            $post_id = (int) $post_id;
            try {
                $src_title = get_post_meta( $post_id, '_seopress_titles_title', true );
                if ( $src_title ) {
                    $src_title = $this->to_rankbix_vars( (string) $src_title, $post_id );
                    if ( '' !== $src_title && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_title', true ) ) ) {
                        update_post_meta( $post_id, '_rankbix_seo_title', RankBixSEO_Meta::clean_text( $src_title ) );
                    }
                }

                $src_desc = $this->to_rankbix_vars( (string) get_post_meta( $post_id, '_seopress_titles_desc', true ), $post_id );
                if ( $src_desc && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_description', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_description', RankBixSEO_Meta::clean_text( $src_desc, true ) );
                }

                $this->import_social( $post_id, (string) get_post_meta( $post_id, '_seopress_social_fb_title', true ), (string) get_post_meta( $post_id, '_seopress_social_fb_desc', true ), $overwrite );

                $src_kw = get_post_meta( $post_id, '_seopress_analysis_target_kw', true );
                if ( $src_kw && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_focus_keyword', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_focus_keyword', RankBixSEO_Meta::clean_text( $src_kw ) );
                }

                $src_can = get_post_meta( $post_id, '_seopress_robots_canonical', true );
                if ( $src_can && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_canonical', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_canonical', esc_url_raw( $src_can ) );
                }

                // SEOPress: 'yes' means noindex (opposite of most plugins)
                if ( get_post_meta( $post_id, '_seopress_robots_index', true ) === 'yes' ) {
                    if ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_noindex', true ) ) {
                        update_post_meta( $post_id, '_rankbix_seo_noindex', '1' );
                    }
                }

                // SEOPress: 'yes' means nofollow
                if ( get_post_meta( $post_id, '_seopress_robots_follow', true ) === 'yes' ) {
                    if ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_nofollow', true ) ) {
                        update_post_meta( $post_id, '_rankbix_seo_nofollow', '1' );
                    }
                }

                RankBixSEO_Meta::store_score( $post_id ); // imported keywords and titles change the score
                $imported++;
            } catch ( \Throwable $e ) {
                $errors++;
            }
        }

        return [ 'imported' => $imported, 'skipped' => 0, 'errors' => $errors, 'total' => count( $post_ids ) ];
    }

    /**
     * The source plugin's title or description as a Rank Bix template: its variables become Rank Bix variables,
     * so the title stays live (renaming the post updates it, the separator follows Rank Bix settings). Before,
     * they were turned into fixed text. Custom fields become %cf_name%. A variable with no Rank Bix equivalent
     * (the post date, the tagline) gets its value now; unknown ones are left out.
     */
    private function to_rankbix_vars( string $text, int $post_id ): string {
        if ( '' === trim( $text ) ) return '';
        $vars = [
            'title' => '%post_title%', 'post_title' => '%post_title%',
            'sep' => '%sep%', 'separator' => '%sep%', 'separator_sa' => '%sep%',
            'sitename' => '%site_name%', 'site_title' => '%site_name%', 'sitetitle' => '%site_name%', 'site_name' => '%site_name%',
            'excerpt' => '%excerpt%', 'excerpt_only' => '%excerpt%', 'post_excerpt' => '%excerpt%',
            'category' => '%category%', 'primary_category' => '%category%', 'post_category' => '%category%', 'categories' => '%category%',
            'tag' => '%tag%', 'tags' => '%tag%', 'post_tag' => '%tag%',
            'name' => '%author%', 'author' => '%author%', 'author_name' => '%author%', 'post_author' => '%author%',
            'currentyear' => '%year%', 'current_year' => '%year%', 'year' => '%year%',
            'currentmonth' => '%month%', 'current_month' => '%month%', 'month' => '%month%',
            'page' => '%page%', 'pagenumber' => '%page%', 'page_number' => '%page%',
        ];
        $cf   = static fn( string $name ): string => preg_match( '/^[A-Za-z0-9_-]+$/', $name ) ? '%cf_' . $name . '%' : '';
        // Custom fields: Yoast %%cf_name%%, SEOPress %%_cf_name%%, Rank Math %customfield(name)%, AIOSEO #custom_field-name.
        $text = (string) preg_replace_callback( '/%%_?cf_([^%\s]+)%%/i', static fn( $m ) => $cf( $m[1] ), $text );
        $text = (string) preg_replace_callback( '/%customfield\(([^)]+)\)%/i', static fn( $m ) => $cf( trim( $m[1] ) ), $text );
        $text = (string) preg_replace_callback( '/#custom_field-([A-Za-z0-9_-]+)/', static fn( $m ) => $cf( $m[1] ), $text );
        // Placeholders keep converted variables safe from the passes below.
        $keep = [];
        $hold = static function ( string $token ) use ( &$keep ): string {
            $keep[] = $token;
            return "\u{E001}" . ( count( $keep ) - 1 ) . "\u{E002}";
        };
        $text  = (string) preg_replace_callback( '/%cf_[A-Za-z0-9_-]+%/', static fn( $m ) => $hold( $m[0] ), $text );
        $value = function ( string $name ) use ( $vars, $post_id, $hold ): string {
            $n = strtolower( $name );
            if ( isset( $vars[ $n ] ) ) return $hold( $vars[ $n ] );
            return $this->resolve_tokens( '%%' . $n . '%%', $post_id ); // a fixed value, or '' when unknown
        };
        $text = (string) preg_replace_callback( '/%%([a-z0-9_]+)%%/i', static fn( $m ) => $value( $m[1] ), $text );            // Yoast, SEOPress
        $text = (string) preg_replace_callback( '/%([a-z_]+)(?:\([^)]*\))?%/i', static fn( $m ) => $value( $m[1] ), $text );    // Rank Math
        $text = (string) preg_replace_callback( '/#([a-z_]+)\b/i', static fn( $m ) => isset( $vars[ strtolower( $m[1] ) ] ) || in_array( strtolower( $m[1] ), [ 'post_date', 'date', 'tagline', 'sitedesc', 'modified', 'post_content' ], true ) ? $value( $m[1] ) : $m[0], $text ); // AIOSEO: known tags only
        $text = (string) preg_replace_callback( "/\u{E001}(\d+)\u{E002}/u", static fn( $m ) => $keep[ (int) $m[1] ] ?? '', $text );
        // Tidy what removed variables leave behind: doubled separators and a separator at either end.
        $text = (string) preg_replace( '/(?:\s*%sep%\s*){2,}/', ' %sep% ', $text );
        $text = (string) preg_replace( '/^(?:\s*%sep%)+|(?:%sep%\s*)+$/', '', $text );
        return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
    }

    /**
     * Replace the title and description variables of Yoast (%%title%%), Rank Math (%title%), SEOPress
     * (%%post_title%%) and All in One SEO (#post_title) with their values for this post. Variables we do not
     * know are removed, so no code is saved as text. Plain text, such as "50% off" or "#1 choice", is kept.
     */
    private function resolve_tokens( string $text, int $post_id ): string {
        if ( '' === trim( $text ) ) return '';
        $post = get_post( $post_id );
        if ( ! $post ) return $text;

        $sep  = (string) get_option( 'rankbix_seo_separator', '&ndash;' );
        $cats = get_the_category( $post_id );
        $excerpt = has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 30, '' );
        $values = [
            'title' => $post->post_title, 'post_title' => $post->post_title,
            'sitename' => get_bloginfo( 'name' ), 'site_title' => get_bloginfo( 'name' ), 'sitetitle' => get_bloginfo( 'name' ),
            'sep' => $sep, 'separator' => $sep, 'separator_sa' => $sep,
            'sitedesc' => get_bloginfo( 'description' ), 'tagline' => get_bloginfo( 'description' ),
            'excerpt' => $excerpt, 'excerpt_only' => $excerpt, 'post_excerpt' => $excerpt, 'post_content' => $excerpt,
            'category' => $cats ? $cats[0]->name : '', 'primary_category' => $cats ? $cats[0]->name : '', 'post_category' => $cats ? $cats[0]->name : '', 'categories' => $cats ? $cats[0]->name : '',
            'name' => get_the_author_meta( 'display_name', (int) $post->post_author ), 'author' => get_the_author_meta( 'display_name', (int) $post->post_author ), 'author_name' => get_the_author_meta( 'display_name', (int) $post->post_author ), 'post_author' => get_the_author_meta( 'display_name', (int) $post->post_author ),
            'currentyear' => gmdate( 'Y' ), 'current_year' => gmdate( 'Y' ), 'year' => gmdate( 'Y' ),
            'currentmonth' => date_i18n( 'F' ), 'current_month' => date_i18n( 'F' ),
            'date' => get_the_date( '', $post ), 'post_date' => get_the_date( '', $post ), 'modified' => get_the_modified_date( '', $post ),
            'page' => '', 'pagenumber' => '', 'pagetotal' => '',
        ];
        $value = static fn( $name ) => $values[ strtolower( $name ) ] ?? '';

        $text = preg_replace_callback( '/%%([a-z0-9_]+)%%/i', static fn( $m ) => $value( $m[1] ), $text );             // Yoast, SEOPress
        $text = preg_replace_callback( '/%([a-z_]+)(?:\([^)]*\))?%/i', static fn( $m ) => $value( $m[1] ), $text );     // Rank Math
        $text = preg_replace_callback( '/#([a-z_]+)\b/i', static fn( $m ) => array_key_exists( strtolower( $m[1] ), $values ) ? $value( $m[1] ) : $m[0], $text ); // AIOSEO: known tags only

        // Tidy what removed variables leave behind: doubled separators, a separator at either end, extra spaces.
        // The separator may be stored as an entity (&ndash;) or as the character itself (–).
        $q    = '(?:' . preg_quote( $sep, '/' ) . '|' . preg_quote( html_entity_decode( $sep, ENT_QUOTES, 'UTF-8' ), '/' ) . ')';
        $text = preg_replace( '/(?:\s*' . $q . '\s*){2,}/u', ' ' . $sep . ' ', (string) $text );
        $text = preg_replace( '/^(?:\s*' . $q . ')+|(?:' . $q . '\s*)+$/u', '', (string) $text );
        return trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
    }

    public function render_page(): void {
        wp_safe_redirect( admin_url( 'admin.php?page=rankbix-seo-content&tab=import' ) );
        exit;
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public static function render_tab(): void {
        $instance  = new self();
        $available = $instance->detect();
        ?>

        <?php if ( empty( $available ) ): ?>
        <div class="rankbix-seo-import-empty">
            <div class="rankbix-seo-import-title"><?php esc_html_e( 'No importable data found', 'rankbix-seo' ); ?></div>
            <div class="rankbix-seo-import-desc"><?php esc_html_e( 'Yoast SEO, Rank Math, All in One SEO, or SEOPress post meta was not detected in your database.', 'rankbix-seo' ); ?></div>
        </div>
        <?php else: ?>

        <div class="rankbix-seo-import-grid">
            <?php foreach ( $available as $source => $info ): ?>
            <div class="rankbix-seo-import-card">
                <div class="rankbix-seo-mb-sm">
                    <div class="rankbix-seo-import-source"><?php echo esc_html( $info['label'] ); ?></div>
                    <div class="rankbix-seo-import-count"><?php echo esc_html( number_format_i18n( $info['count'] ) ); ?> <?php esc_html_e( 'posts with SEO data found', 'rankbix-seo' ); ?></div>
                </div>
                <div class="rankbix-seo-import-note--muted">
                    <strong><?php esc_html_e( 'Imports:', 'rankbix-seo' ); ?></strong> <?php echo esc_html( implode( ', ', $info['fields'] ) ); ?>
                </div>
                <label class="rankbix-seo-import-label">
                    <input type="checkbox" id="rankbix_seo_overwrite_<?php echo esc_attr( $source ); ?>">
                    <span><?php esc_html_e( 'Overwrite existing RankBix SEO data', 'rankbix-seo' ); ?></span>
                </label>
                <div class="rankbix-seo-flex">
                    <button type="button" class="rankbix-seo-btn" onclick="rmsImportPreview('<?php echo esc_js( $source ); ?>')"><?php esc_html_e( 'Preview', 'rankbix-seo' ); ?></button>
                    <button type="button" class="rankbix-seo-btn rankbix-seo-primary" onclick="rmsImportRun('<?php echo esc_js( $source ); ?>','<?php echo esc_js( $info['label'] ); ?>')">
                        <?php
                        /* translators: %s: plugin name e.g. "Yoast SEO" */
                        printf( esc_html__( 'Import from %s', 'rankbix-seo' ), esc_html( $info['label'] ) );
                        ?>
                    </button>
                </div>
                <div id="rankbix_seo_import_preview_<?php echo esc_attr( $source ); ?>" class="rankbix-seo-import-preview"></div>
                <div id="rankbix_seo_import_result_<?php echo esc_attr( $source ); ?>" class="rankbix-seo-import-result"></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
}
