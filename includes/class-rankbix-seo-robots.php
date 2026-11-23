<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * The virtual robots.txt, edited as one text in Settings > Robots & Indexing (like the other SEO plugins).
 *
 * - rankbix_seo_robots_txt holds the whole file. Empty means the WordPress default rules.
 * - Sites that saved only extra rules before (rankbix_seo_robots_extra) keep them: those are added after the
 *   default rules until the full editor is saved once, which then replaces the old option.
 * - Sitemap lines and AI crawler rules are added by their own modules after this, and repeated lines are removed.
 * - When search engines are discouraged (Settings > Reading), WordPress's own rules are left alone, like other SEO
 *   plugins do: WordPress then adds noindex to every page instead.
 */
class RankBixSEO_Robots {

    const OPTION        = 'rankbix_seo_robots_txt';
    const LEGACY_OPTION = 'rankbix_seo_robots_extra';

    public function __construct() {
        add_filter( 'robots_txt', [ $this, 'modify_robots_txt' ], 1, 2 );      // first: the other modules add their lines after it
        add_filter( 'robots_txt', [ __CLASS__, 'remove_repeats' ], 999 );      // last: drop repeated Sitemap lines and blank runs
    }

    /** The rules WordPress itself writes for a public site. */
    public static function default_rules(): string {
        $path = (string) wp_parse_url( site_url(), PHP_URL_PATH );
        return "User-agent: *\nDisallow: {$path}/wp-admin/\nAllow: {$path}/wp-admin/admin-ajax.php\n";
    }

    /** What the editor shows: the saved text, or the default rules plus any rules saved by the old editor. */
    public static function editor_text(): string {
        $saved = self::normalize( (string) get_option( self::OPTION, '' ) );
        if ( '' !== $saved ) return $saved;
        $legacy = self::normalize( wp_strip_all_tags( (string) get_option( self::LEGACY_OPTION, '' ) ) );
        return rtrim( self::default_rules() ) . ( '' !== $legacy ? "\n\n" . $legacy : '' );
    }

    public function modify_robots_txt( $output, $public ): string {
        $output = (string) $output;
        if ( ! $public ) return $output; // "Discourage search engines" is on: keep WordPress's own rules

        $saved = self::normalize( (string) get_option( self::OPTION, '' ) );
        if ( '' !== $saved ) return $saved . "\n";

        $legacy = self::normalize( wp_strip_all_tags( (string) get_option( self::LEGACY_OPTION, '' ) ) );
        return '' !== $legacy ? rtrim( $output ) . "\n\n" . $legacy . "\n" : $output;
    }

    /** Remove repeated Sitemap lines (typed in the editor and added by a module) and runs of blank lines. */
    public static function remove_repeats( $output ): string {
        $seen  = [];
        $lines = [];
        foreach ( explode( "\n", str_replace( "\r", '', (string) $output ) ) as $line ) {
            if ( preg_match( '/^\s*sitemap\s*:\s*(\S+)/i', $line, $m ) ) {
                $key = strtolower( untrailingslashit( $m[1] ) );
                if ( isset( $seen[ $key ] ) ) continue;
                $seen[ $key ] = true;
                $line         = 'Sitemap: ' . $m[1];
            }
            $lines[] = rtrim( $line );
        }
        $text = (string) preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $lines ) );
        // Each module adds its Sitemap line after a blank line: keep them together as one block.
        $text = (string) preg_replace( "/^(Sitemap: \S+)\n\n(?=Sitemap: )/m", "$1\n", $text );
        return trim( $text ) . "\n";
    }

    /** Saving the editor: plain text, Unix line endings, and the old extra-rules option retired. */
    public static function sanitize( $value ): string {
        // options.php saves every registered option, sending null for fields that were not on the page (the robots
        // tab is hidden while the module is off). Keep the saved text then instead of wiping it.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php checked the settings nonce
        if ( ! isset( $_POST[ self::OPTION ] ) && ! RankBixSEO_Settings_Transfer::importing() ) { // an import sets it on purpose
            return (string) get_option( self::OPTION, '' );
        }
        // Not sanitize_textarea_field(): it removes "%3F" style codes and "<...>", which change what a rule matches.
        // The text is served as text/plain and shown escaped in the editor, so only bad bytes are removed.
        $value = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_check_invalid_utf8( (string) $value, true ) );
        $value = self::normalize( $value );
        delete_option( self::LEGACY_OPTION ); // its rules are part of the editor text now (see editor_text())
        return $value;
    }

    private static function normalize( string $text ): string {
        return trim( str_replace( [ "\r\n", "\r" ], "\n", $text ) );
    }
}
