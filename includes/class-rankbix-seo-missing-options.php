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
 * database from the admin at most every 12 hours.
 */
final class RankBixSEO_Missing_Options {

    const OPTION = 'rankbix_seo_missing_options';

    /** @var array{names: array<string, int>, checked: int} */
    private static $list = [ 'names' => [], 'checked' => 0 ];

    private static $loaded = false;

    public static function boot(): void {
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
        self::save();
    }

    /** At the end of a request, add any Rank Bix option WordPress found missing this time. */
    public static function learn(): void {
        $not = wp_cache_get( 'notoptions', 'options' );
        if ( ! is_array( $not ) ) $not = [];
        $changed = ! self::$loaded; // store the (possibly empty) list once so reading it never queries
        foreach ( $not as $name => $unused ) {
            $name = (string) $name;
            if ( self::OPTION === $name || isset( self::$list['names'][ $name ] ) ) continue;
            if ( 0 !== strpos( $name, 'rankbix_' ) ) continue;
            self::$list['names'][ $name ] = 1;
            $changed = true;
        }
        if ( $changed ) self::save();
    }

    /** From the admin, at most every 12 hours, drop names that exist after all (e.g. added by SQL). */
    public static function verify(): void {
        if ( time() - self::$list['checked'] < 12 * HOUR_IN_SECONDS ) return;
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
        self::save();
    }

    private static function save(): void {
        self::$loaded = true;
        update_option( self::OPTION, self::$list, true );
    }
}
