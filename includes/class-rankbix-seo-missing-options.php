<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Rank Bix reads settings that a site may never have saved, so they have no row in wp_options.
 * Without a persistent object cache, WordPress then runs one database query per missing option on
 * every page load.
 *
 * This remembers which Rank Bix options are missing, in one autoloaded option, and tells WordPress
 * up front through its own "notoptions" cache, so those reads cost nothing. get_option() then returns
 * the caller's default exactly as before.
 *
 * Safety: a name is dropped from the list the moment that option is added (added_option fires for
 * add_option() and for update_option() on a new option), and the list is re-checked against the
 * database from the admin at most every 12 hours. Every change re-reads the stored list first, so a
 * request that started earlier cannot put back a name another request has just removed, and a name is
 * only added after checking that the option still does not exist.
 */
final class RankBixSEO_Missing_Options {

    const OPTION = 'rankbix_seo_missing_options';

    /** @var array{names: array<string, int>, checked: int} */
    private static $list = [ 'names' => [], 'checked' => 0 ];

    private static $loaded = false;

    public static function boot(): void {
        // With a persistent object cache (Redis, Memcached) WordPress already remembers missing options across
        // requests, and "notoptions" is shared by every request: writing a stale copy back could hide an option
        // another request had just created. Only the plain database setup needs this.
        if ( wp_using_ext_object_cache() ) return;
        $saved = get_option( self::OPTION, null );
        if ( is_array( $saved ) && isset( $saved['names'] ) && is_array( $saved['names'] ) ) {
            self::$list = [ 'names' => $saved['names'], 'checked' => (int) ( $saved['checked'] ?? 0 ) ];
        }
        self::$loaded = is_array( $saved );

        if ( self::$list['names'] ) {
            $all = wp_load_alloptions();
            $not = wp_cache_get( 'notoptions', 'options' );
            if ( ! is_array( $not ) ) $not = [];
            foreach ( self::$list['names'] as $name => $unused ) {
                // Never hide an option WordPress has already loaded.
                if ( ! isset( $all[ $name ] ) ) $not[ $name ] = true;
            }
            wp_cache_set( 'notoptions', $not, 'options' );
        }

        add_action( 'added_option', [ __CLASS__, 'forget' ] );
        add_action( 'shutdown',     [ __CLASS__, 'learn' ], 0 );
        add_action( 'admin_init',   [ __CLASS__, 'verify' ] );
    }

    /** An option was created: it is no longer missing. */
    public static function forget( $option ): void {
        if ( ! isset( self::$list['names'][ $option ] ) ) return;
        unset( self::$list['names'][ $option ] );
        $stored = self::stored();
        unset( $stored['names'][ $option ] );
        self::save( $stored );
    }

    /** At the end of a request, add any Rank Bix option WordPress found missing this time. */
    public static function learn(): void {
        $not = wp_cache_get( 'notoptions', 'options' );
        if ( ! is_array( $not ) ) $not = [];
        $new = [];
        foreach ( $not as $name => $unused ) {
            $name = (string) $name;
            if ( self::OPTION === $name || isset( self::$list['names'][ $name ] ) ) continue;
            if ( 0 !== strpos( $name, 'rankbix_' ) ) continue;
            $new[] = $name;
        }
        if ( ! $new && self::$loaded ) return;

        // Another request may have created one of these since it was found missing: keep only real misses.
        if ( $new ) {
            global $wpdb;
            $ph    = implode( ',', array_fill( 0, count( $new ), '%s' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $ph is one %s per name, values bound by prepare()
            $exist = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name IN ($ph)", $new ) );
            $new   = array_diff( $new, $exist );
        }
        $stored = self::stored(); // the latest list, not the copy this request started with
        foreach ( $new as $name ) {
            $stored['names'][ $name ] = 1;
        }
        self::$list = $stored;
        self::save( $stored ); // also stores the (possibly empty) list once, so reading it never queries
    }

    /** From the admin, at most every 12 hours, drop names that exist after all (e.g. added by SQL). */
    public static function verify(): void {
        if ( time() - self::$list['checked'] < 12 * HOUR_IN_SECONDS ) return;
        self::$list = self::stored();
        self::$list['checked'] = time();
        if ( self::$list['names'] ) {
            global $wpdb;
            $names = array_keys( self::$list['names'] );
            $ph    = implode( ',', array_fill( 0, count( $names ), '%s' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $ph is one %s per name, values bound by prepare()
            $found = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name IN ($ph)", $names ) );
            foreach ( $found as $name ) {
                unset( self::$list['names'][ $name ] );
                wp_cache_delete( 'notoptions', 'options' ); // let WordPress read it normally again
            }
        }
        self::save( self::$list );
    }

    /** The list as stored right now, read from the database rather than this request's cached copy. */
    private static function stored(): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- must bypass the copy cached at the start of the request
        $raw   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );
        // Keep WordPress's own copy in step, so update_option() compares against what is really stored.
        $all = wp_load_alloptions();
        if ( null !== $raw && isset( $all[ self::OPTION ] ) && $all[ self::OPTION ] !== $raw ) {
            $all[ self::OPTION ] = $raw;
            wp_cache_set( 'alloptions', $all, 'options' );
        }
        $saved = null === $raw ? null : maybe_unserialize( $raw );
        if ( ! is_array( $saved ) || ! isset( $saved['names'] ) || ! is_array( $saved['names'] ) ) {
            return [ 'names' => [], 'checked' => 0 ];
        }
        return [ 'names' => $saved['names'], 'checked' => (int) ( $saved['checked'] ?? 0 ) ];
    }

    private static function save( array $list ): void {
        self::$loaded = true;
        update_option( self::OPTION, $list, true );
    }
}
