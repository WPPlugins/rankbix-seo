<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Headless SEO: Rank Bix's SEO tags, schema, redirects and 404 tracking for a front end that is not WordPress
 * (Next.js, Nuxt, Astro, Gatsby, SvelteKit and so on), through the REST API and WPGraphQL.
 *
 * The head is made by the same code that writes it on a normal page view: the request is set up as a visit to the
 * address, then only Rank Bix's own head output is run. Nothing about SEO is worked out twice, and Pro features
 * (schema types, local business, WooCommerce) come through without extra code.
 *
 * With a front-end site address saved, every page address Rank Bix sends out (head tags, schema, sitemaps,
 * robots.txt, llms.txt, IndexNow) points at the front end. Images and other files keep the WordPress address.
 */
final class RankBixSEO_Headless {

    const OPTION = 'rankbix_seo_headless'; // single array option: all settings live here
    const NS     = 'rankbix-seo/v1';

    /** Rank Bix wp_head output that is not SEO tags (visitor scripts and cookie consent): left out of the head. */
    const NOT_SEO = [ 'RankBixSEO_HeaderFooter', 'RankBixSEO_CookieBar', 'RankBixPro_CookieConsent' ];

    /** @var array<string, array> Results already worked out in this request, by object. */
    private static $memo = [];

    /* ---------------------------------------------------------------
     * Settings
     * ------------------------------------------------------------- */

    public static function defaults(): array {
        return [
            'frontend_url'      => '', // the address visitors use; '' = the same as WordPress
            'redirect_visitors' => 0,  // send visitors on the WordPress address to the front end
            'rest_fields'       => 1,  // rankbix_head and rankbix_head_json on /wp/v2 responses
        ];
    }

    public static function settings(): array {
        $saved = get_option( self::OPTION, [] );
        return array_merge( self::defaults(), is_array( $saved ) ? $saved : [] );
    }

    /** The front end's address without a trailing slash, or '' when visitors use the WordPress address. */
    public static function frontend_url(): string {
        /**
         * Filter the front-end site address, for example to set it in wp-config.php per environment.
         *
         * @since 1.2.16
         * @param string $url The saved address, '' when none.
         */
        return untrailingslashit( (string) apply_filters( 'rankbix_seo_headless_frontend_url', (string) self::settings()['frontend_url'] ) );
    }

    /** Settings API sanitize callback. A missing value (the card was not on the form) keeps what is saved. */
    public static function sanitize( $input ): array {
        $current = self::settings();
        if ( ! is_array( $input ) ) return $current;

        $raw   = trim( (string) ( $input['frontend_url'] ?? '' ) ); // options.php has already unslashed it
        $clean = '';
        if ( '' !== $raw ) {
            if ( ! preg_match( '#^https?://#i', $raw ) ) $raw = 'https://' . $raw;
            $parts = wp_parse_url( $raw );
            if ( empty( $parts['host'] ) || ! preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/i', (string) $parts['host'] ) ) {
                add_settings_error( self::OPTION, 'rankbix_seo_headless_url', __( 'The front-end site address is not a web address, so it was not saved.', 'rankbix-seo' ) );
            } else {
                $clean = strtolower( $parts['scheme'] ?? 'https' ) . '://' . strtolower( $parts['host'] )
                    . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' )
                    . untrailingslashit( (string) ( $parts['path'] ?? '' ) );
                $clean = untrailingslashit( esc_url_raw( $clean ) );
                $bare  = static fn( string $u ): string => strtolower( untrailingslashit( preg_replace( '#^https?://#i', '', $u ) ) );
                if ( $bare( $clean ) === $bare( home_url() ) ) {
                    add_settings_error( self::OPTION, 'rankbix_seo_headless_same', __( 'The front-end site address is the same as the WordPress address, so there is nothing to change. Leave it empty in that case.', 'rankbix-seo' ), 'info' );
                    $clean = '';
                }
            }
        }

        return [
            'frontend_url'      => $clean,
            'redirect_visitors' => ( '' !== (string) apply_filters( 'rankbix_seo_headless_frontend_url', $clean ) && ! empty( $input['redirect_visitors'] ) ) ? 1 : 0, // phpcs:ignore WordPress.NamingConventions.ValidHookName -- documented in frontend_url()
            'rest_fields'       => ! empty( $input['rest_fields'] ) ? 1 : 0,
        ];
    }

    /** Admin: register the setting (with the rest of the Settings screen) and react when it changes. */
    public static function register_setting(): void {
        register_setting( 'rankbix_seo_group', self::OPTION, [ 'type' => 'array', 'sanitize_callback' => [ __CLASS__, 'sanitize' ], 'default' => [] ] );
        add_action( 'update_option_' . self::OPTION, [ __CLASS__, 'settings_changed' ], 10, 2 );
        add_action( 'add_option_' . self::OPTION, static function ( $name, $value ) { self::settings_changed( [], $value ); }, 10, 2 );
    }

    /** The llms.txt file on disk holds page addresses: write it again when the front-end address changes. */
    public static function settings_changed( $old, $new ): void {
        $old = is_array( $old ) ? (string) ( $old['frontend_url'] ?? '' ) : '';
        $new = is_array( $new ) ? (string) ( $new['frontend_url'] ?? '' ) : '';
        if ( $old !== $new && rankbix_seo_module( 'llmstxt' ) && class_exists( 'RankBixSEO_LLMsTxt' ) ) {
            RankBixSEO_LLMsTxt::write_file();
        }
    }

    /** The settings card on the Advanced tab of the Settings screen (part of its form). */
    public static function render_card(): void {
        $s        = self::settings();
        $api      = untrailingslashit( rest_url( self::NS ) );
        $graphql  = class_exists( 'WPGraphQL' ) || function_exists( 'register_graphql_object_type' );
        $home_url = add_query_arg( 'url', '/', $api . '/head' );
        ?>
        <div class="rankbix-seo-card" id="rbs-headless">
            <h3><?php esc_html_e( 'Headless front end', 'rankbix-seo' ); ?></h3>
            <p class="rankbix-seo-note"><?php esc_html_e( 'For sites where visitors see a separate front end (Next.js, Nuxt, Astro or similar) and WordPress holds the content. The front end gets the same SEO tags, schema and redirects a WordPress page would have.', 'rankbix-seo' ); ?></p>
            <div class="rankbix-seo-field">
                <label for="rbs-headless-url"><strong><?php esc_html_e( 'Front-end site address', 'rankbix-seo' ); ?></strong></label>
                <input type="url" id="rbs-headless-url" name="<?php echo esc_attr( self::OPTION ); ?>[frontend_url]" value="<?php echo esc_attr( (string) $s['frontend_url'] ); ?>" class="rankbix-seo-input-medium" placeholder="https://">
                <p class="desc"><?php esc_html_e( 'The address visitors use. Canonical, Open Graph, schema, sitemap, robots.txt, llms.txt and IndexNow addresses then point there. Images and other files keep the WordPress address. Leave it empty if the front end uses the WordPress address.', 'rankbix-seo' ); ?></p>
            </div>
            <div class="rankbix-seo-field">
                <label class="rankbix-seo-check-row"><input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[redirect_visitors]" value="0"><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[redirect_visitors]" value="1" <?php checked( (int) $s['redirect_visitors'], 1 ); ?>> <?php esc_html_e( 'Send visitors who open a page on the WordPress address to the same page on the front end', 'rankbix-seo' ); ?></label>
                <p class="desc"><?php esc_html_e( 'Needs a front-end site address. People who can edit posts still see WordPress pages, so previews keep working. Sitemaps, robots.txt, llms.txt and feeds are never redirected, so the front end can still fetch them.', 'rankbix-seo' ); ?></p>
            </div>
            <div class="rankbix-seo-field">
                <label class="rankbix-seo-check-row"><input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[rest_fields]" value="0"><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[rest_fields]" value="1" <?php checked( (int) $s['rest_fields'], 1 ); ?>> <?php esc_html_e( 'Add rankbix_head and rankbix_head_json to REST API results for posts, pages and terms', 'rankbix-seo' ); ?></label>
            </div>
            <p class="rbs-headless-dev"><strong><?php esc_html_e( 'For developers', 'rankbix-seo' ); ?></strong></p>
            <table class="widefat striped rbs-headless-endpoints">
                <tr>
                    <td><?php esc_html_e( 'SEO for an address', 'rankbix-seo' ); ?></td>
                    <td><code>GET <?php echo esc_html( $api ); ?>/head?url=/about/</code><br><span class="desc"><?php esc_html_e( 'Head tags, Next.js metadata, schema, status and redirect for any page, archive or the homepage.', 'rankbix-seo' ); ?></span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Redirects', 'rankbix-seo' ); ?></td>
                    <td><code>GET <?php echo esc_html( $api ); ?>/redirects</code><br><span class="desc"><?php esc_html_e( 'Every redirect, for the front end\'s own redirect list.', 'rankbix-seo' ); ?></span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Site details', 'rankbix-seo' ); ?></td>
                    <td><code>GET <?php echo esc_html( $api ); ?>/site</code><br><span class="desc"><?php esc_html_e( 'Site name, robots.txt and sitemap address.', 'rankbix-seo' ); ?></span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'GraphQL', 'rankbix-seo' ); ?></td>
                    <td><?php if ( $graphql ) : ?><code>rankbixSeo { metadata schema }</code> &middot; <code>rankbixSeoHead(url: "/about/")</code><br><span class="desc"><?php esc_html_e( 'WPGraphQL found: the field is on posts, pages and terms.', 'rankbix-seo' ); ?></span><?php else : ?><span class="desc"><?php esc_html_e( 'Install the WPGraphQL plugin to get the same data through GraphQL.', 'rankbix-seo' ); ?></span><?php endif; ?></td>
                </tr>
            </table>
            <p class="desc"><a href="<?php echo esc_url( $home_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See the result for your homepage', 'rankbix-seo' ); ?></a> &middot; <a href="https://rankbix.com/docs/headless-seo/" target="_blank" rel="noopener"><?php esc_html_e( 'Headless SEO guide with Next.js examples', 'rankbix-seo' ); ?></a></p>
        </div>
        <?php
    }

    /* ---------------------------------------------------------------
     * Start
     * ------------------------------------------------------------- */

    public static function init(): void {
        add_action( 'rest_api_init',          [ __CLASS__, 'register_routes' ] );
        add_action( 'graphql_register_types', [ __CLASS__, 'register_graphql' ] );
        if ( self::settings()['rest_fields'] ) add_action( 'rest_api_init', [ __CLASS__, 'register_fields' ] );
        if ( is_admin() ) add_action( 'admin_init', [ __CLASS__, 'register_setting' ] );

        // Cheap when no front-end address is saved (the text is returned as it is).
        add_filter( 'rankbix_seo_public_urls', [ __CLASS__, 'to_frontend' ] );
        add_filter( 'robots_txt',              [ __CLASS__, 'to_frontend' ], PHP_INT_MAX );

        if ( '' === self::frontend_url() ) return;
        // WordPress pages that are still reachable point search engines at the front end (no duplicate content).
        add_action( 'wp_head', [ __CLASS__, 'take_over_head' ], -9999 );
        if ( self::settings()['redirect_visitors'] ) add_action( 'template_redirect', [ __CLASS__, 'redirect_visitor' ], 0 );
    }

    /* ---------------------------------------------------------------
     * Front-end addresses
     * ------------------------------------------------------------- */

    /**
     * Page addresses on the WordPress site in $text, changed to the same page on the front end. Media, scripts,
     * the REST API and the admin keep the WordPress address. Handles plain and JSON-escaped (https:\/\/) addresses.
     *
     * @param mixed $text
     * @return mixed The changed text; anything that is not a string is returned as it is.
     */
    public static function to_frontend( $text ) {
        if ( ! is_string( $text ) || '' === $text ) return $text;
        $front = self::frontend_url();
        if ( '' === $front ) return $text;
        $home = preg_replace( '#^https?://#i', '', untrailingslashit( home_url() ) ); // "host" or "host/subfolder"
        if ( '' === $home || false === stripos( $text, preg_replace( '#/.*$#', '', $home ) ) ) return $text;

        /**
         * Filter the WordPress paths that keep the WordPress address when page addresses are changed to the front end.
         *
         * @since 1.2.16
         * @param string[] $keep Regular expression pieces, matched right after the site address and its slash.
         */
        $keep = (array) apply_filters( 'rankbix_seo_headless_keep_paths', self::keep_paths() );

        foreach ( [ '/', '\\/' ] as $slash ) {
            $s       = preg_quote( $slash, '#' );
            $host    = str_replace( '/', $s, preg_quote( $home, '#' ) );
            $keeps   = implode( '|', array_map( static fn( $k ) => str_replace( '/', $s, (string) $k ), $keep ) );
            $pattern = '#https?:' . $s . $s . $host . '(?=' . $s . '|["\'<>\s?\#),;\]]|$)(?!' . $s . '(?:' . $keeps . '))#i';
            $to      = str_replace( '/', $slash, $front );
            $text    = (string) preg_replace_callback( $pattern, static fn() => $to, $text );
        }
        return $text;
    }

    /**
     * Paths that stay on the WordPress address: wherever this install keeps media, plugins, themes, core files, the
     * REST API and the admin (Bedrock's /app/, WordPress in its own folder and a custom REST prefix included).
     *
     * @return string[] Regular expression pieces, matched after the site address and its slash.
     */
    private static function keep_paths(): array {
        static $keep = null;
        if ( null !== $keep ) return $keep;
        $keep = [ 'wp-content(?:/|$)', 'wp-includes(?:/|$)', 'wp-json(?:/|$)', 'wp-admin(?:/|$)', 'wp-login\.php', 'xmlrpc\.php', 'wp-cron\.php', 'favicon\.ico' ];
        $home    = preg_replace( '#^https?://#i', '', untrailingslashit( home_url() ) ) . '/';
        $uploads = wp_upload_dir( null, false );
        $bases   = [ content_url(), plugins_url(), includes_url(), (string) ( $uploads['baseurl'] ?? '' ), rest_url() ];
        $site    = untrailingslashit( site_url() );
        if ( untrailingslashit( preg_replace( '#^https?://#i', '', $site ) ) . '/' !== $home ) $bases[] = $site; // WordPress in its own folder: all of it
        foreach ( $bases as $base ) {
            $bare = preg_replace( '#^https?://#i', '', untrailingslashit( (string) $base ) ) . '/';
            if ( 0 === stripos( $bare, $home ) && strlen( $bare ) > strlen( $home ) ) {
                $keep[] = preg_quote( substr( $bare, strlen( $home ) ), '#' ) . '|' . preg_quote( rtrim( substr( $bare, strlen( $home ) ), '/' ), '#' ) . '$';
            }
        }
        return $keep = array_values( array_unique( $keep ) );
    }

    /** A path on this site ('/about/?a=1'), from a front-end or WordPress address or a path. Null for another site. */
    private static function site_path( string $url ): ?string {
        $url = trim( $url );
        if ( '' === $url ) return '/';
        if ( preg_match( '#^(https?:)?//#i', $url ) ) {
            $bare  = static fn( string $u ): string => strtolower( preg_replace( '#^(https?:)?//(www\.)?#i', '', untrailingslashit( $u ) ) );
            $given = $bare( $url );
            foreach ( array_filter( [ self::frontend_url(), home_url() ] ) as $base ) {
                $b = $bare( $base );
                if ( $given === $b || 0 === strpos( $given, $b . '/' ) || 0 === strpos( $given, $b . '?' ) ) {
                    $rest = (string) substr( preg_replace( '#^(https?:)?//(www\.)?#i', '', $url ), strlen( $b ) );
                    return '/' . ltrim( $rest, '/' );
                }
            }
            return null;
        }
        return '/' . ltrim( $url, '/' );
    }

    /** Whether a site path is an address that is not a page: the REST API, WPGraphQL, wc-api, wp-admin and the like. */
    private static function is_machine_path( string $path ): bool {
        $p = strtolower( (string) wp_parse_url( $path, PHP_URL_PATH ) );
        $q = (string) wp_parse_url( $path, PHP_URL_QUERY );
        parse_str( $q, $args );
        foreach ( [ 'rest_route', 'wc-api', 'graphql', 'graphql_query' ] as $arg ) {
            if ( isset( $args[ $arg ] ) ) return true;
        }
        $prefixes = [ '/' . rest_get_url_prefix(), '/graphql', '/wp-admin', '/wp-login.php', '/xmlrpc.php', '/wp-cron.php', '/wc-api' ];
        foreach ( $prefixes as $pre ) {
            if ( $p === $pre || 0 === strpos( $p, $pre . '/' ) ) return true;
        }
        return false;
    }

    /** REQUEST_URI for a site path: with the subfolder a WordPress install in a subfolder has. */
    private static function request_uri( string $path ): string {
        $base = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
        return $base . '/' . ltrim( strtok( $path, '#' ) ?: '/', '/' );
    }

    /* ---------------------------------------------------------------
     * Making the head
     * ------------------------------------------------------------- */

    /** Rank Bix's own wp_head callbacks that print SEO tags, in the order they run. */
    private static function head_callbacks(): array {
        global $wp_filter;
        $out = [];
        if ( empty( $wp_filter['wp_head'] ) ) return $out;
        foreach ( $wp_filter['wp_head']->callbacks as $priority => $list ) {
            foreach ( $list as $cb ) {
                $fn    = $cb['function'];
                $class = is_array( $fn ) ? ( is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0] ) : '';
                if ( ! preg_match( '/^RankBix(SEO|Pro)_/', $class ) || in_array( $class, self::NOT_SEO, true ) || __CLASS__ === $class ) continue;
                $out[] = [ 'function' => $fn, 'priority' => (int) $priority ];
            }
        }
        /**
         * Filter which wp_head callbacks make the head the Headless SEO endpoints return (Rank Bix's SEO tags).
         *
         * @since 1.2.16
         * @param array<int, array{function: callable, priority: int}> $callbacks
         */
        return (array) apply_filters( 'rankbix_seo_headless_head_callbacks', $out );
    }

    private static function run_callbacks( array $callbacks ): string {
        ob_start();
        foreach ( $callbacks as $cb ) {
            if ( is_callable( $cb['function'] ) ) call_user_func( $cb['function'] );
        }
        return (string) ob_get_clean();
    }

    /** On a WordPress page: run Rank Bix's head output in one place, with page addresses on the front end. */
    public static function take_over_head(): void {
        $callbacks = self::head_callbacks();
        if ( ! $callbacks ) return;
        foreach ( $callbacks as $cb ) remove_action( 'wp_head', $cb['function'], $cb['priority'] );
        add_action( 'wp_head', static function () use ( $callbacks ): void {
            echo self::to_frontend( self::run_callbacks( $callbacks ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rank Bix's own head output, escaped where it is made
        }, 1 );
    }

    /** The head for the query as it is now set up: title, robots and Rank Bix's tags. */
    private static function render_head(): string {
        ob_start();
        echo '<title>' . wp_get_document_title() . "</title>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by wp_get_document_title()
        if ( function_exists( 'wp_robots' ) ) wp_robots();
        echo self::run_callbacks( self::head_callbacks() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rank Bix's own head output, escaped where it is made
        return self::to_frontend( trim( (string) ob_get_clean() ) );
    }

    /**
     * Runs $fn with WordPress set up as a visit to $uri (REQUEST_URI form), then puts everything back.
     *
     * @return mixed What $fn returns.
     */
    private static function as_visit( string $uri, callable $fn ) {
        global $wp, $wp_query, $wp_the_query, $post;
        $saved_server = [];
        foreach ( [ 'REQUEST_URI', 'PATH_INFO', 'QUERY_STRING' ] as $k ) $saved_server[ $k ] = $_SERVER[ $k ] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- saved to put back, never used
        $saved_wp = [ $wp->query_vars, $wp->query_string, $wp->request, $wp->matched_rule, $wp->matched_query, $wp->did_permalink ];
        $saved    = [ $wp_query, $wp_the_query, $post, $_GET, $_POST ]; // phpcs:ignore WordPress.Security.NonceVerification -- saved to put back
        // WP::register_globals() sets one global per query var ($title, $s, $paged...) plus $posts, $request and
        // others: keep a copy so they can be put back, or code running after this (wp-admin, a REST list) sees them.
        $saved_globals = $GLOBALS;
        // Actions on parse_request answer requests themselves and stop: the REST API (an address under /wp-json/),
        // WooCommerce's wc-api, WPGraphQL. This only works out which page an address is, so none of them may run.
        global $wp_filter;
        $parse_hooks = $wp_filter['parse_request'] ?? null;
        unset( $wp_filter['parse_request'] );

        $query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
        $_SERVER['REQUEST_URI']  = $uri;
        $_SERVER['QUERY_STRING'] = $query;
        unset( $_SERVER['PATH_INFO'] );
        parse_str( $query, $get );
        $_GET  = $get;
        $_POST = [];
        $wp_the_query = new WP_Query();
        $wp_query     = $wp_the_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the visit's main query, put back below

        // parse_request() keeps a matched rule it does not replace: the homepage matches none, so it would reuse the
        // REST request's own "^wp-json/(.*)?" rule. Start from a clean request.
        $wp->query_vars    = [];
        $wp->query_string  = '';
        $wp->request       = '';
        $wp->matched_rule  = null;
        $wp->matched_query = null;
        $wp->did_permalink = false;

        // In a REST request WordPress never marks the main query as the homepage (WP_Query::parse_query()), so the
        // homepage and a static front page would come out as an empty query. Parse that one query again as a page
        // view would, while it stays the main query for pre_get_posts (WooCommerce's shop page needs that).
        $home_fix = static function ( WP_Query $q ) use ( &$home_fix ): void {
            global $wp_the_query;
            if ( $q !== $wp_the_query || $q->is_home || $q->is_singular || $q->is_archive || $q->is_search || $q->is_feed
                || $q->is_trackback || $q->is_404 || $q->is_admin || $q->is_robots || ( property_exists( $q, 'is_favicon' ) && $q->is_favicon ) ) return;
            $main         = $wp_the_query;
            $wp_the_query = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- for one parse_query() call, put back below
            remove_action( 'parse_query', $home_fix );
            $q->parse_query();
            add_action( 'parse_query', $home_fix );
            $wp_the_query = $main; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- putting back the visit's main query
        };
        add_action( 'parse_query', $home_fix );

        try {
            $wp->parse_request();
            $wp->query_posts();
            $wp->handle_404();
            $wp->register_globals();
            return $fn();
        } finally {
            remove_action( 'parse_query', $home_fix );
            if ( null !== $parse_hooks ) $wp_filter['parse_request'] = $parse_hooks; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- putting back what was there
            $set = array_merge( array_keys( (array) $wp->query_vars ), array_keys( (array) ( $wp_query instanceof WP_Query ? $wp_query->query_vars : [] ) ), [ 'query_string', 'posts', 'request', 'more', 'single', 'authordata', 'id', 'page', 'pages', 'multipage', 'numpages', 'currentday', 'currentmonth' ] );
            foreach ( array_unique( $set ) as $k ) {
                if ( ! is_string( $k ) || in_array( $k, [ 'wp', 'wp_query', 'wp_the_query', 'post', 'wp_filter', 'GLOBALS' ], true ) ) continue;
                if ( array_key_exists( $k, $saved_globals ) ) $GLOBALS[ $k ] = $saved_globals[ $k ]; else unset( $GLOBALS[ $k ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- putting back core's own globals
            }
            foreach ( $saved_server as $k => $v ) {
                if ( null === $v ) unset( $_SERVER[ $k ] ); else $_SERVER[ $k ] = $v;
            }
            [ $wp->query_vars, $wp->query_string, $wp->request, $wp->matched_rule, $wp->matched_query, $wp->did_permalink ] = $saved_wp;
            [ $wp_query, $wp_the_query, $post, $_GET, $_POST ] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- putting back what was there
            if ( $post instanceof WP_Post ) setup_postdata( $post ); // a REST list goes on with the post it was on
        }
    }

    /**
     * Runs $fn with the main query set to one post, for a post that is not public yet (a draft being previewed).
     *
     * @return mixed What $fn returns.
     */
    private static function as_post( WP_Post $p, callable $fn ) {
        global $wp_query, $wp_the_query, $post;
        $saved = [ $wp_query, $wp_the_query, $post ];
        $args  = 'page' === $p->post_type ? [ 'page_id' => $p->ID ] : [ 'p' => $p->ID, 'post_type' => $p->post_type ];
        $args['post_status'] = $p->post_status;
        $wp_the_query = new WP_Query();
        $wp_query     = $wp_the_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back below
        try {
            $wp_query->query( $args );
            $post = $p; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back below
            setup_postdata( $p );
            return $fn();
        } finally {
            [ $wp_query, $wp_the_query, $post ] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- putting back what was there
            if ( $post instanceof WP_Post ) setup_postdata( $post );
        }
    }

    /** Everything a front end needs for the query as it is now set up. */
    private static function payload( int $status = 0, string $url = '' ): array {
        global $wp;
        $head   = self::render_head();
        $parsed = self::parse_head( $head );
        $url    = $parsed['canonical'] ?: ( $url ?: self::to_frontend( home_url( user_trailingslashit( (string) $wp->request ) ) ) );
        return [
            'url'      => $url,
            'status'   => $status ?: ( is_404() ? 404 : 200 ),
            'redirect' => null,
            'head'     => $head,
            'metadata' => self::next_metadata( $parsed ),
            'schema'   => $parsed['schema'],
            'json'     => array_diff_key( $parsed, [ 'schema' => 1 ] ),
        ];
    }

    /** Whether anyone may see a post's SEO data: published, of a type visitors can view. */
    private static function is_public( WP_Post $p ): bool {
        return 'publish' === $p->post_status && is_post_type_viewable( $p->post_type ) && 'attachment' !== $p->post_type;
    }

    /* ---------------------------------------------------------------
     * Results (shared by the REST API and WPGraphQL)
     * ------------------------------------------------------------- */

    /**
     * The SEO result for an address: a redirect when one matches (as a visit would), otherwise the head.
     *
     * @param bool   $track    Count a matched redirect's hit and log a 404 in the 404 Monitor (a real visit).
     * @param string $referrer The page the visitor came from, for the 404 log.
     * @return array|WP_Error
     */
    public static function for_url( string $url, bool $track = false, string $referrer = '' ) {
        $path = self::site_path( $url );
        if ( null === $path ) {
            return new WP_Error( 'rankbix_seo_other_site', __( 'That address is not on this site.', 'rankbix-seo' ), [ 'status' => 400 ] );
        }
        if ( self::is_machine_path( $path ) ) {
            return new WP_Error( 'rankbix_seo_not_a_page', __( 'That address is not a page: it belongs to the REST API or another service.', 'rankbix-seo' ), [ 'status' => 400 ] );
        }
        $uri = self::request_uri( $path );
        $key = 'u' . $uri . '|' . (int) $track;
        if ( isset( self::$memo[ $key ] ) ) return self::$memo[ $key ];

        $redirect = self::redirect_for( $uri, $track );
        if ( $redirect ) {
            return self::$memo[ $key ] = [
                'url'      => self::to_frontend( home_url( $path ) ),
                'status'   => $redirect['status'],
                'redirect' => 410 === $redirect['status'] ? null : $redirect,
                'head'     => '',
                'metadata' => null,
                'schema'   => [],
                'json'     => null,
            ];
        }

        return self::$memo[ $key ] = self::as_visit( $uri, static function () use ( $track, $referrer ) {
            $result = self::payload();
            if ( $track && 404 === $result['status'] && rankbix_seo_module( '404_monitor' ) && get_option( RankBixSEO_404Monitor::OPTION_READY ) ) {
                $saved = $_SERVER['HTTP_REFERER'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- put back below
                $_SERVER['HTTP_REFERER'] = $referrer;
                RankBixSEO_404Monitor::log_request();
                if ( null === $saved ) unset( $_SERVER['HTTP_REFERER'] ); else $_SERVER['HTTP_REFERER'] = $saved;
            }
            return $result;
        } );
    }

    /** The SEO result for a post. Drafts and other posts that are not public only for people who can edit them. */
    public static function for_post( WP_Post $p ): ?array {
        $key = 'p' . $p->ID;
        if ( isset( self::$memo[ $key ] ) ) return self::$memo[ $key ];
        if ( self::is_public( $p ) ) {
            $result = self::for_url( (string) get_permalink( $p ) );
            return self::$memo[ $key ] = is_wp_error( $result ) ? null : $result;
        }
        if ( ! current_user_can( 'edit_post', $p->ID ) ) return null;
        return self::$memo[ $key ] = self::as_post( $p, static fn() => self::payload( 200, self::to_frontend( (string) get_permalink( $p ) ) ) );
    }

    /** The SEO result for a term archive. */
    public static function for_term( WP_Term $term ): ?array {
        $link = get_term_link( $term );
        if ( is_wp_error( $link ) || ! is_taxonomy_viewable( $term->taxonomy ) ) return null;
        $result = self::for_url( (string) $link );
        return is_wp_error( $result ) ? null : $result;
    }

    /**
     * The redirect a visit to $uri gets from the Redirections module, with the destination on the front end.
     *
     * @return array{url:string,status:int}|null
     */
    private static function redirect_for( string $uri, bool $track ): ?array {
        $match = RankBixSEO_Admin::match_redirect( $uri );
        if ( ! $match ) return null;
        $target = RankBixSEO_Admin::redirect_target( $match['row'], $match['path'], $uri );
        if ( ! $target ) return null;
        if ( 410 !== $target['status'] && RankBixSEO_Admin::redirect_path_key( $target['url'] ) === RankBixSEO_Admin::redirect_path_key( $match['path'] ) ) {
            return null; // a redirect to the same page: a visit shows the page, so does this
        }
        if ( $track ) RankBixSEO_Admin::count_redirect_hit( (int) $match['row']->id );
        return [ 'url' => 410 === $target['status'] ? '' : self::to_frontend( $target['url'] ), 'status' => $target['status'] ];
    }

    /* ---------------------------------------------------------------
     * Reading the head
     * ------------------------------------------------------------- */

    /** Attributes of one HTML tag, names in lower case, values decoded. */
    private static function attrs( string $tag ): array {
        $out = [];
        preg_match_all( '#([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#', $tag, $m, PREG_SET_ORDER );
        foreach ( $m as $a ) {
            $out[ strtolower( $a[1] ) ] = html_entity_decode( isset( $a[3] ) ? $a[3] : $a[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        }
        return $out;
    }

    /** The head as data: title, description, canonical, robots, every meta and link tag, and the JSON-LD. */
    private static function parse_head( string $html ): array {
        $out = [ 'title' => '', 'description' => '', 'canonical' => '', 'robots' => '', 'meta' => [], 'links' => [], 'schema' => [] ];
        if ( preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ) {
            $out['title'] = html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        }
        preg_match_all( '#<meta\s([^>]*?)/?>#i', $html, $metas );
        foreach ( $metas[1] as $tag ) {
            $a = self::attrs( $tag );
            if ( ! isset( $a['content'] ) ) continue;
            if ( isset( $a['property'] ) )  $out['meta'][] = [ 'property' => $a['property'], 'content' => $a['content'] ];
            elseif ( isset( $a['name'] ) )  $out['meta'][] = [ 'name' => $a['name'], 'content' => $a['content'] ];
            else continue;
            $name = strtolower( $a['name'] ?? '' );
            if ( 'description' === $name ) $out['description'] = $a['content'];
            if ( 'robots' === $name )      $out['robots']      = $a['content'];
        }
        preg_match_all( '#<link\s([^>]*?)/?>#i', $html, $links );
        foreach ( $links[1] as $tag ) {
            $a = self::attrs( $tag );
            if ( empty( $a['rel'] ) || empty( $a['href'] ) ) continue;
            $out['links'][] = $a;
            if ( 'canonical' === strtolower( $a['rel'] ) ) $out['canonical'] = $a['href'];
        }
        preg_match_all( '#<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $scripts );
        foreach ( $scripts[1] as $json ) {
            $data = json_decode( trim( $json ), true );
            if ( is_array( $data ) ) $out['schema'][] = $data;
        }
        return $out;
    }

    /**
     * The head in the shape of a Next.js Metadata object, so generateMetadata() can return it as it is.
     * Tags Next.js has no field for stay in "json" (pagination links, for example).
     */
    private static function next_metadata( array $p ): array {
        $md = [];
        if ( '' !== $p['title'] )       $md['title']       = [ 'absolute' => $p['title'] ]; // not added to by a layout's title template
        if ( '' !== $p['description'] ) $md['description'] = $p['description'];
        if ( '' !== $p['robots'] )      $md['robots']      = $p['robots'];

        $alternates = [];
        if ( '' !== $p['canonical'] ) $alternates['canonical'] = $p['canonical'];
        foreach ( $p['links'] as $l ) {
            if ( 'alternate' === strtolower( $l['rel'] ) && ! empty( $l['hreflang'] ) ) $alternates['languages'][ $l['hreflang'] ] = $l['href'];
        }
        if ( $alternates ) $md['alternates'] = $alternates;

        $og = []; $tw = []; $verification = []; $other = [];
        $og_map      = [ 'og:title' => 'title', 'og:description' => 'description', 'og:url' => 'url', 'og:site_name' => 'siteName', 'og:locale' => 'locale', 'og:type' => 'type', 'article:published_time' => 'publishedTime', 'article:modified_time' => 'modifiedTime', 'article:section' => 'section', 'og:determiner' => 'determiner' ];
        $og_lists    = [ 'og:locale:alternate' => 'alternateLocale', 'article:tag' => 'tags', 'article:author' => 'authors' ];
        $tw_map      = [ 'twitter:card' => 'card', 'twitter:title' => 'title', 'twitter:description' => 'description', 'twitter:site' => 'site', 'twitter:site:id' => 'siteId', 'twitter:creator' => 'creator', 'twitter:creator:id' => 'creatorId' ];
        $verify_map  = [ 'google-site-verification' => 'google', 'yandex-verification' => 'yandex', 'y_key' => 'yahoo' ];
        $media_props = [ 'width' => 'width', 'height' => 'height', 'alt' => 'alt', 'type' => 'type', 'secure_url' => 'secureUrl' ];

        foreach ( $p['meta'] as $m ) {
            $key = strtolower( $m['property'] ?? $m['name'] );
            $val = $m['content'];
            if ( isset( $og_map[ $key ] ) ) {
                $og[ $og_map[ $key ] ] = $val;
            } elseif ( isset( $og_lists[ $key ] ) ) {
                $og[ $og_lists[ $key ] ][] = $val;
            } elseif ( in_array( $key, [ 'og:image', 'og:image:url', 'og:video', 'og:video:url' ], true ) ) {
                $og[ 0 === strpos( $key, 'og:image' ) ? 'images' : 'videos' ][] = [ 'url' => $val ];
            } elseif ( preg_match( '#^og:(image|video):(width|height|alt|type|secure_url)$#', $key, $mm ) ) {
                $list = 'image' === $mm[1] ? 'images' : 'videos';
                if ( ! empty( $og[ $list ] ) ) {
                    $og[ $list ][ count( $og[ $list ] ) - 1 ][ $media_props[ $mm[2] ] ] = in_array( $mm[2], [ 'width', 'height' ], true ) ? (int) $val : $val;
                }
            } elseif ( isset( $tw_map[ $key ] ) ) {
                $tw[ $tw_map[ $key ] ] = $val;
            } elseif ( 'twitter:image' === $key || 'twitter:image:src' === $key ) {
                $tw['images'][] = [ 'url' => $val ];
            } elseif ( 'twitter:image:alt' === $key && ! empty( $tw['images'] ) ) {
                $tw['images'][ count( $tw['images'] ) - 1 ]['alt'] = $val;
            } elseif ( isset( $verify_map[ $key ] ) ) {
                $verification[ $verify_map[ $key ] ] = $val;
            } elseif ( in_array( $key, [ 'msvalidate.01', 'p:domain_verify', 'norton-safeweb-site-verification' ], true ) ) {
                $verification['other'][ $key ] = $val;
            } elseif ( 'fb:app_id' === $key ) {
                $md['facebook'] = [ 'appId' => $val ];
            } elseif ( isset( $m['name'] ) && ! in_array( $key, [ 'description', 'robots', 'generator', 'viewport' ], true ) ) {
                $other[ $m['name'] ] = $val; // printed by Next.js as <meta name="..." content="...">
            }
        }
        if ( $og )           $md['openGraph']    = $og;
        if ( $tw )           $md['twitter']      = $tw;
        if ( $verification ) $md['verification'] = $verification;
        if ( $other )        $md['other']        = $other;
        return $md;
    }

    /* ---------------------------------------------------------------
     * REST API
     * ------------------------------------------------------------- */

    public static function register_routes(): void {
        register_rest_route( self::NS, '/head', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [ __CLASS__, 'rest_head' ],
            'permission_callback' => '__return_true', // the same tags any visitor sees in the page source; drafts are checked below
            'args'                => [
                'url'      => [ 'type' => 'string', 'description' => __( 'A front-end or WordPress address, or a path such as /about/.', 'rankbix-seo' ) ],
                'id'       => [ 'type' => 'integer', 'minimum' => 1, 'description' => __( 'A post ID, instead of url. Drafts need a logged-in user who can edit the post (for previews).', 'rankbix-seo' ) ],
                'track'    => [ 'type' => 'boolean', 'default' => false, 'description' => __( 'Count redirect hits and log 404s in the 404 Monitor. Send it for real visits only, not for builds.', 'rankbix-seo' ) ],
                'referrer' => [ 'type' => 'string', 'default' => '', 'description' => __( 'The page the visitor came from, for the 404 log.', 'rankbix-seo' ) ],
            ],
        ] );
        register_rest_route( self::NS, '/redirects', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [ __CLASS__, 'rest_redirects' ],
            // Each redirect is what a visitor finds by opening the old address, so the list is public by default.
            // Return false from rankbix_seo_headless_public_redirects to keep it for signed-in editors (an application
            // password at build time).
            'permission_callback' => static fn() => (bool) apply_filters( 'rankbix_seo_headless_public_redirects', true ) || current_user_can( 'edit_posts' ),
            'args'                => [
                'page'     => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1 ],
                'per_page' => [ 'type' => 'integer', 'default' => 500, 'minimum' => 1, 'maximum' => 1000 ],
            ],
        ] );
        register_rest_route( self::NS, '/site', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [ __CLASS__, 'rest_site' ],
            'permission_callback' => '__return_true',
        ] );
    }

    public static function rest_head( WP_REST_Request $req ) {
        $id = (int) $req['id'];
        if ( $id ) {
            $p = get_post( $id );
            if ( ! $p || ! ( self::is_public( $p ) || current_user_can( 'edit_post', $id ) ) ) {
                // The same answer for a missing post and one the user may not see, so IDs of drafts are not revealed.
                return new WP_Error( 'rankbix_seo_not_found', __( 'No public post has that ID.', 'rankbix-seo' ), [ 'status' => 404 ] );
            }
            $result = self::for_post( $p );
        } else {
            $result = self::for_url( (string) $req['url'], (bool) $req['track'], esc_url_raw( (string) $req['referrer'] ) );
        }
        return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
    }

    public static function rest_redirects( WP_REST_Request $req ) {
        global $wpdb;
        $per   = (int) $req['per_page'];
        $page  = (int) $req['page'];
        $rows  = [];
        $total = 0;
        if ( rankbix_seo_module( 'redirections' ) && get_option( 'rankbix_seo_redirects_table_ready' ) ) {
            $table = $wpdb->prefix . 'rankbix_seo_redirects';
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->prefix + a constant
            $has_type = (bool) $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'match_type' ) );
            $total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE enabled = 1" );
            $offset   = ( $page - 1 ) * $per;
            $rows     = (array) ( $has_type // Pro adds match_type (wildcard and regex rules)
                ? $wpdb->get_results( $wpdb->prepare( "SELECT from_url, to_url, redirect_type, match_type FROM {$table} WHERE enabled = 1 ORDER BY id ASC LIMIT %d OFFSET %d", $per, $offset ) )
                : $wpdb->get_results( $wpdb->prepare( "SELECT from_url, to_url, redirect_type FROM {$table} WHERE enabled = 1 ORDER BY id ASC LIMIT %d OFFSET %d", $per, $offset ) ) );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        }
        $items = array_map( static function ( $r ) {
            $to = (string) $r->to_url;
            return [
                'from'   => (string) $r->from_url,
                'to'     => preg_match( '#^https?://#i', $to ) ? self::to_frontend( $to ) : $to, // paths stay paths: they work on any address
                'status' => (int) $r->redirect_type,
                'match'  => isset( $r->match_type ) && '' !== (string) $r->match_type ? (string) $r->match_type : 'exact',
            ];
        }, $rows );
        $response = rest_ensure_response( $items );
        $response->header( 'X-WP-Total', (string) $total );
        $response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $total / $per ) ) );
        return $response;
    }

    public static function rest_site() {
        $public = (bool) get_option( 'blog_public' );
        // robots.txt exactly as WordPress writes it (do_robots()), so a front end can serve it without a proxy.
        $robots = "User-agent: *\n";
        if ( ! $public ) {
            $robots .= "Disallow: /\n";
        } else {
            $site_path = (string) wp_parse_url( site_url(), PHP_URL_PATH );
            $robots   .= "Disallow: {$site_path}/wp-admin/\nAllow: {$site_path}/wp-admin/admin-ajax.php\n";
        }
        $robots  = (string) apply_filters( 'robots_txt', $robots, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook
        $sitemap = rankbix_seo_module( 'sitemap' ) && 'html' !== get_option( 'rankbix_seo_sitemap_format', 'xml' );
        return rest_ensure_response( [
            'name'           => RankBixSEO_Meta::readable( get_bloginfo( 'name' ) ),
            'description'    => RankBixSEO_Meta::readable( get_bloginfo( 'description' ) ),
            'language'       => get_bloginfo( 'language' ),
            'frontend_url'   => self::frontend_url() ?: untrailingslashit( home_url() ),
            'wordpress_url'  => untrailingslashit( home_url() ),
            'search_engines' => $public, // false when "Discourage search engines" is ticked
            'sitemap'        => $sitemap ? self::to_frontend( home_url( '/sitemap_index.xml' ) ) : null,
            'llms_txt'       => rankbix_seo_module( 'llmstxt' ) ? self::to_frontend( home_url( '/llms.txt' ) ) : null,
            'robots_txt'     => $robots,
        ] );
    }

    /** rankbix_head and rankbix_head_json on posts, pages, other public post types and terms. */
    public static function register_fields(): void {
        $schema_html = [ 'description' => __( 'Rank Bix SEO head tags as HTML.', 'rankbix-seo' ), 'type' => [ 'string', 'null' ], 'context' => [ 'view', 'edit' ], 'readonly' => true ];
        $schema_json = [ 'description' => __( 'Rank Bix SEO head as data: url, status, redirect, metadata (Next.js), schema and json.', 'rankbix-seo' ), 'type' => [ 'object', 'null' ], 'context' => [ 'view', 'edit' ], 'readonly' => true ];
        // Not in wp-admin (the block editor preloads posts through the REST API) or for context=edit: that is
        // editing, not a front end asking for a page, and a simulated visit there is wasted work.
        $skip = static fn( $request ): bool => is_admin() || ( $request instanceof WP_REST_Request && 'edit' === $request['context'] );
        $post_cb = static function ( string $part ) use ( $skip ) {
            return static function ( $obj, $field = '', $request = null ) use ( $part, $skip ) {
                if ( $skip( $request ) ) return null;
                $p = get_post( (int) ( $obj['id'] ?? 0 ) );
                $r = $p ? self::for_post( $p ) : null;
                return self::field_part( $r, $part );
            };
        };
        $term_cb = static function ( string $part ) use ( $skip ) {
            return static function ( $obj, $field = '', $request = null ) use ( $part, $skip ) {
                if ( $skip( $request ) ) return null;
                $t = get_term( (int) ( $obj['id'] ?? 0 ) );
                $r = $t instanceof WP_Term ? self::for_term( $t ) : null;
                return self::field_part( $r, $part );
            };
        };
        foreach ( get_post_types( [ 'show_in_rest' => true ] ) as $type ) {
            if ( 'attachment' === $type || ! is_post_type_viewable( $type ) ) continue;
            register_rest_field( $type, 'rankbix_head',      [ 'get_callback' => $post_cb( 'head' ), 'schema' => $schema_html ] );
            register_rest_field( $type, 'rankbix_head_json', [ 'get_callback' => $post_cb( 'json' ), 'schema' => $schema_json ] );
        }
        foreach ( get_taxonomies( [ 'show_in_rest' => true ], 'objects' ) as $tax ) {
            if ( ! is_taxonomy_viewable( $tax ) ) continue;
            $object = 'post_tag' === $tax->name ? 'tag' : $tax->name; // the name the Terms controller registers fields under
            register_rest_field( $object, 'rankbix_head',      [ 'get_callback' => $term_cb( 'head' ), 'schema' => $schema_html ] );
            register_rest_field( $object, 'rankbix_head_json', [ 'get_callback' => $term_cb( 'json' ), 'schema' => $schema_json ] );
        }
    }

    /** @return string|array|null */
    private static function field_part( ?array $result, string $part ) {
        if ( 'head' === $part ) return $result['head'] ?? '';
        return $result ? array_diff_key( $result, [ 'head' => 1 ] ) : null;
    }

    /* ---------------------------------------------------------------
     * WPGraphQL
     * ------------------------------------------------------------- */

    public static function register_graphql(): void {
        if ( ! function_exists( 'register_graphql_object_type' ) || ! function_exists( 'register_graphql_field' ) ) return;
        $json = static fn( $v ) => null === $v ? null : wp_json_encode( $v );
        register_graphql_object_type( 'RankBixSeo', [
            'description' => __( 'Rank Bix SEO head for a page.', 'rankbix-seo' ),
            'fields'      => [
                'head'           => [ 'type' => 'String', 'description' => __( 'Head tags as HTML.', 'rankbix-seo' ), 'resolve' => static fn( $r ) => $r['head'] ],
                'title'          => [ 'type' => 'String', 'resolve' => static fn( $r ) => $r['json']['title'] ?? null ],
                'description'    => [ 'type' => 'String', 'resolve' => static fn( $r ) => $r['json']['description'] ?? null ],
                'canonical'      => [ 'type' => 'String', 'resolve' => static fn( $r ) => $r['json']['canonical'] ?? null ],
                'robots'         => [ 'type' => 'String', 'resolve' => static fn( $r ) => $r['json']['robots'] ?? null ],
                'url'            => [ 'type' => 'String', 'resolve' => static fn( $r ) => $r['url'] ],
                'status'         => [ 'type' => 'Int', 'description' => __( 'HTTP status a visit gets: 200, 404, 410 or a redirect status.', 'rankbix-seo' ), 'resolve' => static fn( $r ) => $r['status'] ],
                'redirectUrl'    => [ 'type' => 'String', 'resolve' => static fn( $r ) => $r['redirect']['url'] ?? null ],
                'metadata'       => [ 'type' => 'String', 'description' => __( 'JSON: a Next.js Metadata object.', 'rankbix-seo' ), 'resolve' => static fn( $r ) => $json( $r['metadata'] ) ],
                'schema'         => [ 'type' => 'String', 'description' => __( 'JSON: the JSON-LD blocks, as an array.', 'rankbix-seo' ), 'resolve' => static fn( $r ) => $json( $r['schema'] ) ],
                'json'           => [ 'type' => 'String', 'description' => __( 'JSON: title, description, canonical, robots and every meta and link tag.', 'rankbix-seo' ), 'resolve' => static fn( $r ) => $json( $r['json'] ) ],
            ],
        ] );

        $type_name = static function ( string $name ): string {
            return class_exists( '\WPGraphQL\Utils\Utils' ) ? \WPGraphQL\Utils\Utils::format_type_name( $name ) : ucfirst( $name );
        };
        foreach ( get_post_types( [ 'show_in_graphql' => true ], 'objects' ) as $pt ) {
            if ( 'attachment' === $pt->name || ! is_post_type_viewable( $pt ) || empty( $pt->graphql_single_name ) ) continue;
            register_graphql_field( $type_name( $pt->graphql_single_name ), 'rankbixSeo', [
                'type'        => 'RankBixSeo',
                'description' => __( 'Rank Bix SEO head for this item.', 'rankbix-seo' ),
                'resolve'     => static function ( $node ) {
                    $p = get_post( (int) ( $node->databaseId ?? 0 ) );
                    return $p ? self::for_post( $p ) : null;
                },
            ] );
        }
        foreach ( get_taxonomies( [ 'show_in_graphql' => true ], 'objects' ) as $tax ) {
            if ( ! is_taxonomy_viewable( $tax ) || empty( $tax->graphql_single_name ) ) continue;
            register_graphql_field( $type_name( $tax->graphql_single_name ), 'rankbixSeo', [
                'type'        => 'RankBixSeo',
                'description' => __( 'Rank Bix SEO head for this term archive.', 'rankbix-seo' ),
                'resolve'     => static function ( $node ) {
                    $t = get_term( (int) ( $node->databaseId ?? 0 ) );
                    return $t instanceof WP_Term ? self::for_term( $t ) : null;
                },
            ] );
        }
        register_graphql_field( 'RootQuery', 'rankbixSeoHead', [
            'type'        => 'RankBixSeo',
            'description' => __( 'Rank Bix SEO head for any address on the site: a page, archive, the homepage or a 404.', 'rankbix-seo' ),
            'args'        => [
                'url'   => [ 'type' => [ 'non_null' => 'String' ], 'description' => __( 'A front-end or WordPress address, or a path such as /about/.', 'rankbix-seo' ) ],
                'track' => [ 'type' => 'Boolean', 'description' => __( 'Count redirect hits and log 404s (real visits only).', 'rankbix-seo' ) ],
            ],
            'resolve'     => static function ( $root, array $args ) {
                $r = self::for_url( (string) $args['url'], ! empty( $args['track'] ) );
                return is_wp_error( $r ) ? null : $r;
            },
        ] );
    }

    /* ---------------------------------------------------------------
     * Visitors on the WordPress address
     * ------------------------------------------------------------- */

    /** Sends a visitor who opens a page on the WordPress address to the same page on the front end. */
    public static function redirect_visitor(): void {
        if ( ! rankbix_seo_is_page_view() || is_preview() || is_robots() || is_feed() || is_trackback() || is_embed() ) return;
        if ( function_exists( 'is_favicon' ) && is_favicon() ) return;
        if ( current_user_can( 'edit_posts' ) ) return; // editors keep WordPress pages, so previews and checks still work
        $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
        if ( ! in_array( $method, [ 'GET', 'HEAD' ], true ) ) return; // a form sent to a page is not moved
        // The front-end address reaching this WordPress (a www alias, DNS not switched yet, a proxy passing the host):
        // sending the visitor there would loop.
        $front_host = strtolower( (string) wp_parse_url( self::frontend_url(), PHP_URL_HOST ) );
        $req_host   = strtolower( preg_replace( '/:\d+$/', '', (string) ( isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '' ) ) );
        if ( '' === $front_host || $req_host === $front_host ) return;
        global $wp;
        foreach ( array_keys( (array) $wp->query_vars ) as $var ) {
            if ( 0 === strpos( (string) $var, 'rankbix' ) ) return; // sitemaps, llms.txt and key files: the front end fetches them from here
        }
        $uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only rebuilt into an address on the front end
        $path = (string) wp_parse_url( $uri, PHP_URL_PATH );
        if ( preg_match( '#\.(xml|xsl|txt)$#i', $path ) ) return;
        /**
         * Filter whether a visitor on the WordPress address is sent to the front end.
         *
         * @since 1.2.16
         * @param bool   $send Default true.
         * @param string $uri  The request address (REQUEST_URI).
         */
        if ( ! apply_filters( 'rankbix_seo_headless_redirect_visitor', true, $uri ) ) return;

        $base   = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
        $rest   = '' !== $base && 0 === strpos( $uri, $base ) ? (string) substr( $uri, strlen( $base ) ) : $uri;
        $target = self::to_frontend( untrailingslashit( home_url() ) . '/' . ltrim( $rest, '/' ) );
        if ( 0 === strpos( $target, untrailingslashit( home_url() ) ) ) return; // not changed: nowhere else to send them

        $host = (string) wp_parse_url( $target, PHP_URL_HOST );
        add_filter( 'allowed_redirect_hosts', static function ( $hosts ) use ( $host ) {
            $hosts[] = $host;
            return $hosts;
        } );
        wp_safe_redirect( esc_url_raw( $target ), (int) apply_filters( 'rankbix_seo_headless_redirect_status', 301 ) );
        exit;
    }
}
