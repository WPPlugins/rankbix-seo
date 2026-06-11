<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_404Monitor {

    const TABLE          = 'rankbix_seo_404_log';
    const MAX_ROWS       = 500;
    const OPTION_ENABLED = 'rankbix_seo_404_monitor_enabled';
    const OPTION_READY   = 'rankbix_seo_404_table_ready';

    public function __construct() {
        // Create the table if it doesn't exist yet — handles the case where the
        // plugin was already active when v1.1 was deployed (activation hook doesn't re-run).
        add_action( 'admin_init', [ $this, 'maybe_create_table' ] );

        // Attach 404 logging on the frontend — checked after admin_init has run
        // so the table is guaranteed to exist before we try to write to it.
        add_action( 'template_redirect', [ $this, 'maybe_log_404' ], 99 );

        // Admin-only: AJAX clear action.
        if ( is_admin() ) {
            add_action( 'wp_ajax_rankbix_seo_clear_404s', [ $this, 'ajax_clear' ] );
        }
    }

    public function maybe_create_table(): void {
        if ( ! get_option( self::OPTION_READY ) ) {
            self::create_table();
        }
    }

    public function maybe_log_404(): void {
        if ( get_option( self::OPTION_READY ) && get_option( self::OPTION_ENABLED, 1 ) ) {
            $this->log_404();
        }
    }

    public function log_404(): void {
        if ( ! is_404() ) return;

        global $wpdb;
        $table = esc_sql( $wpdb->prefix . self::TABLE );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $uri      = isset( $_SERVER['REQUEST_URI'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), 0, 255 ) : '/';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $referrer = isset( $_SERVER['HTTP_REFERER'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 255 ) : '';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO `{$table}` (request_uri, hit_count, last_seen, referrer)
                 VALUES (%s, 1, NOW(), %s)
                 ON DUPLICATE KEY UPDATE hit_count = hit_count + 1, last_seen = NOW()",
                $uri,
                $referrer
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        delete_transient( 'rankbix_seo_dw_404_stats' );

        // Prune oldest entries when cap exceeded — runs probabilistically (1-in-20) to stay cheap.
        // A short-TTL transient acts as an advisory lock to prevent concurrent prune races.
        if ( wp_rand( 1, 20 ) === 1 && ! get_transient( 'rankbix_404_prune_lock' ) ) {
            set_transient( 'rankbix_404_prune_lock', 1, 60 );
            $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            if ( $total > self::MAX_ROWS ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query(
                    $wpdb->prepare(
                        "DELETE FROM `{$table}` ORDER BY last_seen ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        $total - self::MAX_ROWS
                    )
                );
            }
        }
    }

    public function ajax_clear(): void {
        check_ajax_referer( 'rankbix_seo_clear_404s', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );
        global $wpdb;
        $table = esc_sql( $wpdb->prefix . self::TABLE );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query( "TRUNCATE TABLE `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        wp_send_json_success();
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

    public static function create_table(): void {
        global $wpdb;
        $table   = $wpdb->prefix . self::TABLE;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( "CREATE TABLE {$table} (
            id          bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            request_uri varchar(255) NOT NULL,
            hit_count   bigint(20)   NOT NULL DEFAULT 1,
            last_seen   datetime     DEFAULT CURRENT_TIMESTAMP,
            referrer    varchar(255) DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY   request_uri (request_uri(191))
        ) {$charset};" );
        update_option( self::OPTION_READY, 1, false );
    }

    public static function drop_table(): void {
        global $wpdb;
        $wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( $wpdb->prefix . self::TABLE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared
        delete_option( self::OPTION_READY );
    }
}
