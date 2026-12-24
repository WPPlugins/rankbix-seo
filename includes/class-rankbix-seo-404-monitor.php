<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_404Monitor {

    const TABLE          = 'rankbix_seo_404_log';
    const MAX_ROWS       = 500;
    const OPTION_ENABLED = 'rankbix_seo_404_monitor_enabled';
    const OPTION_READY   = 'rankbix_seo_404_table_ready';

    public function __construct() {
        // Create the table if it doesn't exist yet  -  handles the case where the
        // plugin was already active when v1.1 was deployed (activation hook doesn't re-run).
        add_action( 'admin_init', [ $this, 'maybe_create_table' ] );

        // Attach 404 logging on the frontend  -  checked after admin_init has run
        // so the table is guaranteed to exist before we try to write to it.
        add_action( 'template_redirect', [ $this, 'maybe_log_404' ], 99 );

        // Admin-only: AJAX clear action.
        if ( is_admin() ) {
            add_action( 'wp_ajax_rankbix_seo_clear_404s', [ $this, 'ajax_clear' ] );
            add_action( 'admin_post_rankbix_seo_export_404s', [ $this, 'handle_export_csv' ] );
        }
    }

    public function maybe_create_table(): void {
        if ( ! get_option( self::OPTION_READY ) ) {
            self::create_table();
        } elseif ( ! get_option( 'rankbix_seo_404_v2' ) ) {
            self::migrate_v2();
        }
    }

    public function maybe_log_404(): void {
        if ( get_option( self::OPTION_READY ) && rankbix_seo_module( '404_monitor' ) ) {
            $this->log_404();
        }
    }

    public function log_404(): void {
        self::log_request();
    }

    /**
     * Logs the current request when it is a 404: its address (REQUEST_URI) and referrer. Static so the Headless SEO
     * endpoint can log a 404 a separate front end reports, with the query set up as that visit.
     */
    public static function log_request(): void {
        if ( ! is_404() ) return;

        global $wpdb;
        $table = esc_sql( $wpdb->prefix . self::TABLE );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $uri      = isset( $_SERVER['REQUEST_URI'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), 0, 255 ) : '/';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $referrer = isset( $_SERVER['HTTP_REFERER'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 255 ) : '';

        // Ad and campaign tracking parameters would give the same missing page a new row for every click.
        if ( false !== strpos( $uri, '?' ) ) {
            $query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
            parse_str( $query, $params );
            $tracking = array_filter( array_keys( $params ), static fn( $k ) => 0 === strpos( (string) $k, 'utm_' ) || in_array( $k, [ 'fbclid', 'gclid', 'gbraid', 'wbraid', 'msclkid', 'dclid', 'ttclid', 'twclid', 'li_fat_id', 'igshid', 'mc_cid', 'mc_eid', '_ga', '_gl' ], true ) );
            if ( $tracking ) $uri = remove_query_arg( $tracking, $uri );
        }

        // Allow Pro to normalize the URI (e.g. strip query params) before logging.
        $uri = substr( (string) apply_filters( 'rankbix_seo_404_uri', $uri ), 0, 255 );

        // Allow Pro to skip logging entirely (e.g. excluded paths).
        if ( ! (bool) apply_filters( 'rankbix_seo_404_should_log', true, $uri ) ) {
            return;
        }

        // Prune oldest (lowest hit-count, least-recently-seen) entries so the table stays near MAX_ROWS.
        // Checked on about 1 in 100 misses: a lock transient here cost six option writes on every 404,
        // which hurt most exactly when bots hammer missing URLs.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $max_rows = (int) apply_filters( 'rankbix_seo_404_max_rows', self::MAX_ROWS );
        if ( $max_rows > 0 && 1 === wp_rand( 1, 100 ) ) {
            $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
            if ( $total >= $max_rows ) {
                $wpdb->query(
                    $wpdb->prepare(
                        "DELETE FROM `{$table}` ORDER BY hit_count ASC, last_seen ASC LIMIT %d",
                        $total - $max_rows + 1
                    )
                );
            }
        }

        $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO `{$table}` (request_uri, hit_count, first_seen, last_seen, referrer)
                 VALUES (%s, 1, NOW(), NOW(), %s)
                 ON DUPLICATE KEY UPDATE hit_count = hit_count + 1, last_seen = NOW()",
                $uri,
                $referrer
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        // The dashboard's 404 count is cached for 5 minutes; no need to clear it on every hit.
    }

    public function ajax_clear(): void {
        check_ajax_referer( 'rankbix_seo_clear_404s', 'nonce' );
        if ( ! rankbix_seo_can( '404_monitor' ) ) wp_send_json_error( 'Unauthorized' );
        global $wpdb;
        $table = esc_sql( $wpdb->prefix . self::TABLE );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query( "TRUNCATE TABLE `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        wp_send_json_success();
    }

    public function handle_export_csv(): void {
        check_admin_referer( 'rankbix_seo_export_404s' );
        if ( ! rankbix_seo_can( '404_monitor' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'rankbix-seo' ) );
        }

        $rows = self::get_all_for_export();

        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="404-errors-' . gmdate( 'Y-m-d' ) . '.csv"' );
        header( 'Pragma: no-cache' );

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- direct output stream for CSV download; no file written to disk.
        fputcsv( $out, [ 'URL', 'Referrer', 'Hits', 'First Seen', 'Last Seen' ] );
        foreach ( $rows as $row ) {
            fputcsv( $out, [ $row->request_uri, $row->referrer, $row->hit_count, $row->first_seen, $row->last_seen ] );
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    public static function get_all_for_export(): array {
        global $wpdb;
        if ( ! get_option( self::OPTION_READY ) ) return [];
        $table = esc_sql( $wpdb->prefix . self::TABLE );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY hit_count DESC" ) ?: [];
    }

    public static function get_paged( int $per_page = 20, int $offset = 0 ): array {
        global $wpdb;
        if ( ! get_option( self::OPTION_READY ) ) return [];
        $table = esc_sql( $wpdb->prefix . self::TABLE );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM `{$table}` ORDER BY hit_count DESC LIMIT %d OFFSET %d", $per_page, $offset ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        ) ?: [];
    }

    public static function get_count(): int {
        global $wpdb;
        if ( ! get_option( self::OPTION_READY ) ) return 0;
        $table = esc_sql( $wpdb->prefix . self::TABLE );
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function get_top( int $limit = 50 ): array {
        return self::get_paged( $limit, 0 );
    }

    const SUGGEST_CACHE = 'rankbix_seo_404_suggestions';

    /**
     * The published page a missing address most likely meant, for a one-click redirect:
     *  - a page with the same last part of the address in another place ("/blog/speed-guide" for "/speed-guide"), or
     *  - the page whose slug is closest, when it is a clear match (shared words, similar spelling).
     * Never for files (images, scripts, feeds) or WordPress's own folders, and never a noindexed or password
     * protected page. Cached for half a day per address, so the 404 Monitor list stays fast.
     *
     * @return array{id: int, title: string, url: string}|null
     */
    public static function suggest( string $uri ): ?array {
        $key   = md5( $uri );
        $cache = get_transient( self::SUGGEST_CACHE );
        $cache = is_array( $cache ) ? $cache : [];
        if ( array_key_exists( $key, $cache ) ) {
            $post = $cache[ $key ] ? get_post( (int) $cache[ $key ] ) : null;
            return ( $post && 'publish' === $post->post_status ) ? self::suggestion( $post ) : null;
        }
        $post = self::find_suggestion( $uri );
        if ( count( $cache ) > 1000 ) $cache = array_slice( $cache, -500, null, true ); // keep the cache small
        $cache[ $key ] = $post ? (int) $post->ID : 0;
        set_transient( self::SUGGEST_CACHE, $cache, 12 * HOUR_IN_SECONDS );
        return $post ? self::suggestion( $post ) : null;
    }

    private static function suggestion( WP_Post $post ): array {
        return [ 'id' => (int) $post->ID, 'title' => get_the_title( $post ), 'url' => (string) get_permalink( $post ) ];
    }

    private static function find_suggestion( string $uri ): ?WP_Post {
        global $wpdb;
        $path = strtolower( trim( rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) ), '/' ) );
        $base = strtolower( trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ) ); // 'mysite' on a subfolder install
        if ( '' !== $base && ( $path === $base || 0 === strpos( $path, $base . '/' ) ) ) $path = trim( substr( $path, strlen( $base ) ), '/' );
        if ( '' === $path || preg_match( '#^(wp-content|wp-includes|wp-admin|wp-json|xmlrpc|feed)(/|$)|/feed/?$#', $path ) ) return null;
        if ( preg_match( '/\.(jpe?g|png|gif|webp|avif|svg|ico|bmp|css|js|map|json|xml|txt|woff2?|ttf|eot|otf|pdf|zip|gz|mp4|mp3|webm|mov)$/', $path ) ) return null;
        $parts = explode( '/', $path );
        $last  = (string) preg_replace( '/\.(html?|php|aspx?)$/', '', (string) end( $parts ) ); // old "page.html" addresses
        $slug  = trim( (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', '-', remove_accents( $last ) ), '-' );
        if ( mb_strlen( $slug ) < 3 ) return null;

        $stop   = [ 'the', 'and', 'for', 'with', 'from', 'your', 'you', 'how', 'what', 'why', 'are', 'was', 'this', 'that', 'page', 'html' ];
        $tokens = array_values( array_filter( explode( '-', $slug ), static fn( $t ) => mb_strlen( $t ) >= 3 && ! is_numeric( $t ) && ! in_array( $t, $stop, true ) ) );
        if ( ! $tokens ) return null;
        usort( $tokens, static fn( $a, $b ) => mb_strlen( $b ) <=> mb_strlen( $a ) ); // longest words say most about the page
        $types = RankBixSEO_Indexing::sitemap_post_types();
        if ( ! $types ) return null;

        $in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        $like  = array_map( static fn( $t ) => '%' . $wpdb->esc_like( $t ) . '%', array_slice( $tokens, 0, 2 ) );
        $where = implode( ' OR ', array_fill( 0, count( $like ), 'post_name LIKE %s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in and $where are lists of placeholders; results cached in suggest()
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_type IN ($in) AND ( $where ) LIMIT 200", array_merge( $types, $like ) ) );

        $want   = array_unique( explode( '-', $slug ) );
        $scored = [];
        foreach ( (array) $rows as $row ) {
            $name = strtolower( rawurldecode( (string) $row->post_name ) );
            if ( $name === $slug ) {
                $score = 100; // the same page under another address
            } else {
                $have   = array_unique( explode( '-', $name ) );
                $shared = count( array_intersect( $want, $have ) );
                if ( ! $shared ) continue;
                $words  = 100 * $shared / count( array_unique( array_merge( $want, $have ) ) );
                similar_text( $slug, $name, $spelling );
                $score  = ( $words + $spelling ) / 2;
            }
            if ( $score >= 60 ) $scored[ (int) $row->ID ] = $score;
        }
        arsort( $scored );
        foreach ( array_slice( array_keys( $scored ), 0, 5 ) as $id ) {
            $post = get_post( $id );
            if ( ! $post || RankBixSEO_Indexing::post_noindex( $post ) ) continue;
            // Never suggest the missing address itself (a page published since the 404 was logged).
            $target = strtolower( trim( rawurldecode( (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH ) ), '/' ) );
            if ( '' !== $base && 0 === strpos( $target, $base . '/' ) ) $target = substr( $target, strlen( $base ) + 1 );
            if ( $target === $path ) continue;
            return $post;
        }
        return null;
    }

    public static function create_table(): void {
        global $wpdb;
        $table   = $wpdb->prefix . self::TABLE;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( "CREATE TABLE {$table} (
            id          bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            request_uri varchar(255) NOT NULL,
            hit_count   bigint(20)   NOT NULL DEFAULT 1,
            first_seen  datetime     DEFAULT NULL,
            last_seen   datetime     DEFAULT CURRENT_TIMESTAMP,
            referrer    varchar(255) DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY   request_uri (request_uri(191))
        ) {$charset};" );
        update_option( self::OPTION_READY, 1, true ); // autoloaded: read on every page
        update_option( 'rankbix_seo_404_v2', 1, true );
    }

    public static function migrate_v2(): void {
        global $wpdb;
        $table   = $wpdb->prefix . self::TABLE;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( "CREATE TABLE {$table} (
            id          bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            request_uri varchar(255) NOT NULL,
            hit_count   bigint(20)   NOT NULL DEFAULT 1,
            first_seen  datetime     DEFAULT NULL,
            last_seen   datetime     DEFAULT CURRENT_TIMESTAMP,
            referrer    varchar(255) DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY   request_uri (request_uri(191))
        ) {$charset};" );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( "UPDATE `{$table}` SET first_seen = last_seen WHERE first_seen IS NULL" );
        update_option( 'rankbix_seo_404_v2', 1, true );
    }

    public static function get_summary(): array {
        global $wpdb;
        if ( ! get_option( self::OPTION_READY ) ) {
            return [ 'total_urls' => 0, 'total_hits' => 0, 'top_url' => null, 'last_24h' => 0 ];
        }
        $table = esc_sql( $wpdb->prefix . self::TABLE );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $agg  = $wpdb->get_row( "SELECT COUNT(*) as total_urls, COALESCE(SUM(hit_count),0) as total_hits FROM `{$table}`" );
        $top  = $wpdb->get_row( "SELECT request_uri, hit_count FROM `{$table}` ORDER BY hit_count DESC LIMIT 1" );
        $h24  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE last_seen >= DATE_SUB(NOW(), INTERVAL 24 HOUR)" );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return [
            'total_urls' => (int) ( $agg->total_urls ?? 0 ),
            'total_hits' => (int) ( $agg->total_hits ?? 0 ),
            'top_url'    => $top ? [ 'url' => $top->request_uri, 'hits' => (int) $top->hit_count ] : null,
            'last_24h'   => $h24,
        ];
    }

    public static function get_daily_new( int $days = 14 ): array {
        global $wpdb;
        // Build a full date range first so days with zero 404s are included.
        $result = [];
        for ( $i = $days - 1; $i >= 0; $i-- ) {
            $result[ gmdate( 'Y-m-d', strtotime( "-{$i} days" ) ) ] = 0;
        }
        if ( ! get_option( self::OPTION_READY ) ) return $result;
        $table = esc_sql( $wpdb->prefix . self::TABLE );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DATE(first_seen) as d, COUNT(*) as cnt FROM `{$table}`
                 WHERE first_seen >= DATE_SUB(NOW(), INTERVAL %d DAY)
                 GROUP BY DATE(first_seen) ORDER BY d ASC",
                $days
            )
        ) ?: [];
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        foreach ( $rows as $r ) {
            if ( isset( $result[ $r->d ] ) ) $result[ $r->d ] = (int) $r->cnt;
        }
        return $result;
    }

    public static function drop_table(): void {
        global $wpdb;
        $wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( $wpdb->prefix . self::TABLE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared
        delete_option( self::OPTION_READY );
    }
}
