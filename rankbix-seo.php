<?php
/**
 * Plugin Name: Rank Bix SEO
 * Plugin URI:  https://rankbix.com/
 * Description: Rank Bix SEO is the lightweight WordPress SEO plugin. Meta tags, AI meta generation, XML sitemaps, schema, redirections, 404 monitoring, IndexNow, LLMs.txt, and more - without the bloat.
 * Version:     1.2.16
 * Author:      Sumit Singh
 * Author URI:  https://profiles.wordpress.org/sumitsingh/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rankbix-seo
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * @package RankBixSEO
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
    add_action( 'admin_notices', function () {
        echo wp_kses_post( '<div class="notice notice-error"><p><strong>RankBix SEO</strong> requires PHP 7.4 or higher.</p></div>' );
    } );
    return;
}

/*
 * One Rank Bix at a time. Pro contains the whole free plugin and both declare the same functions, so loading both
 * stopped the site with a fatal error (activating Pro while the free plugin was active failed). The copy that loads
 * second now steps aside, and Pro switches the free plugin off (see rankbix_seo_switch_off_free()).
 */
if ( defined( 'RANKBIX_SEO_VERSION' ) ) {
    if ( file_exists( __DIR__ . '/pro/class-rankbix-pro-loader.php' ) ) {
        // Pro is being activated while the free plugin runs: switch the free plugin off. Pro loads in full from the
        // next page; the free plugin already set up the settings and tables they share.
        register_activation_hook( __FILE__, static function ( $network_wide = false ) {
            if ( function_exists( 'rankbix_seo_switch_off_free' ) ) rankbix_seo_switch_off_free( is_multisite() && $network_wide );
            // Pro's own first-install default: the tools that change server files or permissions start off.
            if ( false === get_option( 'rankbix_pro_modules' ) ) {
                add_option( 'rankbix_pro_modules', [ 'htaccess' => 0, 'role_manager' => 0 ], '', true );
            }
            delete_option( 'rewrite_rules' ); // rebuilt with Pro's rules on the next page
        } );
        // A network-active free plugin loads first on every site of a network, so Pro cannot start until it is off.
        add_action( 'admin_notices', static function () {
            if ( ! function_exists( 'rankbix_seo_free_plugin_file' ) || ! is_multisite() || null === rankbix_seo_free_plugin_file( true ) ) return;
            echo '<div class="notice notice-warning rankbix-seo-notice"><p>' . esc_html__( 'Rank Bix SEO Pro cannot start while the free Rank Bix SEO plugin is network-active. Ask your network administrator to deactivate the free plugin in Network Admin > Plugins. Pro includes all of it and keeps your settings.', 'rankbix-seo' ) . '</p></div>';
        } );
    }
    return;
}

/*
 * PHP creates a file's functions and classes when it reads the file, before the return above runs, so a second
 * copy would still stop with "Cannot redeclare". Inside this block they are only created when the block runs.
 */
if ( ! defined( 'RANKBIX_SEO_VERSION' ) ) {

define( 'RANKBIX_SEO_VERSION',  '1.2.16' );
define( 'RANKBIX_SEO_DIR',      plugin_dir_path( __FILE__ ) );
define( 'RANKBIX_SEO_URL',      plugin_dir_url( __FILE__ ) );
define( 'RANKBIX_SEO_BASENAME', plugin_basename( __FILE__ ) );

/** The free plugin's main file among the active plugins (whatever its folder is called), or null. */
function rankbix_seo_free_plugin_file( bool $network = false ): ?string {
    $list = $network ? array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) ) : (array) get_option( 'active_plugins', [] );
    foreach ( $list as $file ) {
        $file = (string) $file;
        if ( 'rankbix-seo.php' === basename( $file ) && ! file_exists( WP_PLUGIN_DIR . '/' . dirname( $file ) . '/pro/class-rankbix-pro-loader.php' ) ) {
            return $file;
        }
    }
    return null;
}

/**
 * Pro includes everything in the free plugin, so Pro switches the free plugin off when both are active. Silently:
 * the free plugin's deactivation clean-up would remove the llms.txt file and scheduled tasks Pro still uses.
 * Settings are shared, so nothing is lost.
 */
function rankbix_seo_switch_off_free( $network = false ): void {
    $network = true === $network; // admin_init passes nothing; Network Activate of Pro passes true
    $free    = rankbix_seo_free_plugin_file( $network );
    if ( null === $free ) return;
    if ( ! function_exists( 'deactivate_plugins' ) ) require_once ABSPATH . 'wp-admin/includes/plugin.php';
    deactivate_plugins( $free, true, $network );
    set_transient( 'rankbix_seo_free_switched_off', 1, DAY_IN_SECONDS );
}

if ( file_exists( __DIR__ . '/pro/class-rankbix-pro-loader.php' ) ) {
    add_action( 'admin_init', 'rankbix_seo_switch_off_free' ); // the free plugin activated while Pro is active
    add_action( 'admin_notices', static function () {
        if ( ! get_transient( 'rankbix_seo_free_switched_off' ) || ! current_user_can( 'activate_plugins' ) ) return;
        delete_transient( 'rankbix_seo_free_switched_off' );
        $name = '<strong>' . esc_html__( 'Rank Bix SEO Pro', 'rankbix-seo' ) . '</strong>';
        /* translators: %s: "Rank Bix SEO Pro" in bold */
        $text = sprintf( esc_html__( '%s is active. The free Rank Bix SEO plugin was switched off because Pro already includes all of it. Your settings are unchanged, and you can delete the free plugin.', 'rankbix-seo' ), $name );
        echo '<div class="notice notice-success is-dismissible rankbix-seo-notice"><p>' . wp_kses( $text, [ 'strong' => [] ] ) . '</p></div>';
    } );
}

$rankbix_seo_modules = [
    'includes/class-rankbix-seo-icons.php',
    'includes/class-rankbix-seo-indexing.php',
    'includes/class-rankbix-seo-archive-seo.php',
    'includes/class-rankbix-seo-blocks.php',
    'includes/class-rankbix-seo-meta.php',
    'includes/class-rankbix-seo-sitemap.php',
    'includes/class-rankbix-seo-opengraph.php',
    'includes/class-rankbix-seo-schema.php',
    'includes/class-rankbix-seo-image-seo.php',
    'includes/class-rankbix-seo-keywords.php',
    'includes/class-rankbix-seo-breadcrumbs.php',
    'includes/class-rankbix-seo-canonical.php',
    'includes/class-rankbix-seo-robots.php',
    'includes/class-rankbix-seo-admin.php',
    'includes/class-rankbix-seo-toc.php',
    'includes/class-rankbix-seo-news-sitemap.php',
    'includes/class-rankbix-seo-duplicate.php',
    'includes/class-rankbix-seo-header-footer.php',
    'includes/class-rankbix-seo-cookie-bar.php',
    // v1.1 features
    'includes/class-rankbix-seo-indexnow.php',
    'includes/class-rankbix-seo-llms.php',
    'includes/class-rankbix-seo-404-monitor.php',
    'includes/class-rankbix-seo-broken-links.php',
    'includes/class-rankbix-seo-multilingual.php',
];

/**
 * Whether this request is a visitor's page view, not the admin, AJAX, cron, the REST API or WP-CLI.
 * Code only the admin or background work needs is not loaded or started on page views.
 */
function rankbix_seo_is_page_view(): bool {
    static $page_view = null;
    if ( null !== $page_view ) return $page_view;
    $uri       = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only searched for the REST prefix
    $rest      = false !== strpos( $uri, '/' . rest_get_url_prefix() . '/' ) || isset( $_GET['rest_route'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check
    $cron      = wp_doing_cron() || isset( $_GET['doing_wp_cron'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- ALTERNATE_WP_CRON runs events inside a page request
    $page_view = ! ( is_admin() || wp_doing_ajax() || $cron || $rest || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) );
    return $page_view;
}

/**
 * Whether the current user may use a Rank Bix screen. Administrators always can; other roles only when an
 * add-on grants it through the `rankbix_seo_user_can` filter (the Pro Role Manager does).
 *
 * @param string $area 'redirections', '404_monitor', 'settings' or 'bulk_editor'.
 */
function rankbix_seo_can( string $area ): bool {
    if ( current_user_can( 'manage_options' ) ) return true;
    return is_user_logged_in() && (bool) apply_filters( 'rankbix_seo_user_can', false, $area );
}

/** The capability to register a Rank Bix screen with: one the current user has when they may use it. */
function rankbix_seo_cap( string $area ): string {
    return rankbix_seo_can( $area ) && ! current_user_can( 'manage_options' ) ? 'read' : 'manage_options';
}

/**
 * Returns true if a free module is enabled.
 * Reads from the rankbix_seo_modules array option.
 * Second param is the default when the key hasn't been saved yet.
 */
function rankbix_seo_module( string $slug, bool $default = true ): bool {
    static $cache = null;
    if ( null === $cache ) {
        $cache = (array) get_option( 'rankbix_seo_modules', [] );
    }
    if ( array_key_exists( $slug, $cache ) ) {
        return (bool) $cache[ $slug ];
    }
    // Migration: fall back to legacy per-feature options for existing installs.
    $legacy = [
        'sitemap'          => [ 'rankbix_seo_sitemap_enabled',      true  ],
        'keyword_analysis' => [ 'rankbix_seo_keyword_analysis',     true  ],
        'duplicate'        => [ 'rankbix_seo_duplicate_enabled',    true  ],
        'indexnow'         => [ 'rankbix_seo_indexnow_enabled',     true  ],
        'llmstxt'          => [ 'rankbix_seo_llmstxt_enabled',      true  ],
        '404_monitor'      => [ 'rankbix_seo_404_monitor_enabled',  true  ],
        'broken_links'     => [ 'rankbix_seo_broken_links_enabled', false ],
    ];
    if ( isset( $legacy[ $slug ] ) ) {
        [ $opt, $def ] = $legacy[ $slug ];
        return (bool) get_option( $opt, $def );
    }
    return $default;
}

/**
 * Whether the Image SEO admin page loads: the Image SEO module, or a Pro image module that has its
 * settings on that page (via the rankbix_seo_image_page filter).
 */
function rankbix_seo_image_page(): bool {
    return (bool) apply_filters( 'rankbix_seo_image_page', rankbix_seo_module( 'image_audit' ) );
}

/**
 * Whether the current user may change a file in the WordPress folder (.htaccess, robots.txt, llms.txt). On a
 * multisite network every site shares those files, so only a network administrator may change them there.
 */
function rankbix_seo_can_edit_server_files(): bool {
    return current_user_can( 'manage_options' ) && ( ! is_multisite() || current_user_can( 'manage_network_options' ) );
}

function rankbix_pro_module( string $slug, bool $default = true ): bool {
    static $cache = null;
    if ( null === $cache ) {
        $cache = (array) get_option( 'rankbix_pro_modules', [] );
    }
    return array_key_exists( $slug, $cache ) ? (bool) $cache[ $slug ] : $default;
}

/**
 * Drops blank lines that other code printed before a file Rank Bix sends (usually a theme or plugin file with blank
 * lines after its closing ?>). An XML sitemap must start with <?xml, so browsers showed "XML declaration allowed only
 * at the start of the document" and search engines could reject it. Only buffers holding nothing but whitespace go.
 */
function rankbix_seo_clean_output(): void {
    while ( ob_get_level() > 0 && '' === trim( (string) ob_get_contents() ) ) {
        $status = ob_get_status();
        if ( empty( $status['flags'] ) || ! ( $status['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE ) ) break;
        ob_end_clean();
    }
}

/**
 * Page addresses in text Rank Bix sends out (sitemaps, robots.txt, llms.txt, IndexNow), as visitors should see them.
 * Unchanged unless something hooks rankbix_seo_public_urls: the Headless SEO module does when the site's front end
 * lives on another address, so search engines are sent there and not to the WordPress address.
 */
function rankbix_seo_public_urls( string $text ): string {
    return (string) apply_filters( 'rankbix_seo_public_urls', $text );
}

// Classes used only by the admin, AJAX, cron or the REST API: loaded the first time they are used.
spl_autoload_register( static function ( string $class ): void {
    static $lazy = [
        'RankBixSEO_AI_Client'           => 'includes/class-rankbix-seo-ai-client.php',
        'RankBixSEO_AI_Providers'        => 'includes/class-rankbix-seo-ai-providers.php',
        'RankBixSEO_AI_Content'          => 'includes/class-rankbix-seo-ai-content.php',
        'RankBixSEO_AI_Jobs'             => 'includes/class-rankbix-seo-ai-jobs.php',
        'RankBixSEO_AI_Writer'           => 'includes/class-rankbix-seo-ai-writer.php',
        'RankBixSEO_AI_Generate'         => 'includes/class-rankbix-seo-ai-generate.php',
        'RankBixSEO_BulkEditor'          => 'includes/class-rankbix-seo-bulk-editor.php',
        'RankBixSEO_Importer'            => 'includes/class-rankbix-seo-importer.php',
        'RankBixSEO_ImageAudit'          => 'includes/class-rankbix-seo-image-audit.php',
        'RankBixSEO_DashboardWidget'     => 'includes/class-rankbix-seo-dashboard-widget.php',
        'RankBixSEO_Settings_Transfer'   => 'includes/class-rankbix-seo-settings-transfer.php',
        'RankBixSEO_ContentExtract'      => 'includes/class-rankbix-seo-content-extract.php',
        'RankBixSEO_Setup_Wizard'        => 'includes/class-rankbix-seo-setup-wizard.php',
        'RankBixSEO_Headless'            => 'includes/class-rankbix-seo-headless.php',
    ];
    if ( isset( $lazy[ $class ] ) ) require_once RANKBIX_SEO_DIR . $lazy[ $class ];
} );

// First, before any module reads a setting: skip the database query for Rank Bix options this site never saved.
require_once RANKBIX_SEO_DIR . 'includes/class-rankbix-seo-missing-options.php';
RankBixSEO_Missing_Options::boot();

foreach ( $rankbix_seo_modules as $rankbix_seo_module ) {
    require_once RANKBIX_SEO_DIR . $rankbix_seo_module;
}
// The Elementor editor panel (it starts itself once Elementor has loaded) is only needed outside page views.
if ( ! rankbix_seo_is_page_view() ) {
    require_once RANKBIX_SEO_DIR . 'includes/class-rankbix-seo-elementor.php';
}

// Allow our hardcoded SVG icons through wp_kses_post().
add_filter( 'wp_kses_allowed_html', function ( array $tags, string $context ): array {
    if ( 'post' !== $context ) {
        return $tags;
    }
    $svg = [
        'class'            => true,
        'fill'             => true,
        'fill-rule'        => true,
        'stroke'           => true,
        'stroke-width'     => true,
        'stroke-linecap'   => true,
        'stroke-linejoin'  => true,
        'stroke-dasharray' => true,
        'stroke-opacity'   => true,
        'opacity'          => true,
    ];
    $tags['svg']      = array_merge( $svg, [ 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true ] );
    $tags['path']     = array_merge( $svg, [ 'd' => true ] );
    $tags['circle']   = array_merge( $svg, [ 'cx' => true, 'cy' => true, 'r' => true ] );
    $tags['line']     = array_merge( $svg, [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ] );
    $tags['polyline'] = array_merge( $svg, [ 'points' => true ] );
    $tags['polygon']  = array_merge( $svg, [ 'points' => true ] );
    $tags['rect']     = array_merge( $svg, [ 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ] );
    $tags['g']        = $svg;
    return $tags;
}, 10, 2 );

// Every redirect write clears rankbix_seo_redirect_count; the front-end redirect caches follow it.
add_action( 'delete_transient_rankbix_seo_redirect_count', static function () {
    delete_transient( 'rankbix_seo_redirect_index' );
    delete_transient( 'rankbix_seo_redirect_index_v2' );
    delete_transient( 'rankbix_seo_redirects_enabled' ); // older format
    delete_transient( 'rankbix_pro_redirect_patterns' );
} );

// The cached default social image follows any change to an attachment.
foreach ( [ 'edit_attachment', 'delete_attachment', 'wp_update_attachment_metadata' ] as $rankbix_seo_hook ) {
    add_filter( $rankbix_seo_hook, static function ( $v = null ) { delete_transient( 'rankbix_seo_og_default_img' ); return $v; } );
}
unset( $rankbix_seo_hook );

// Auto-load pro features if the pro folder is present  -  no direct class references.
$rankbix_pro_entry = RANKBIX_SEO_DIR . 'pro/class-rankbix-pro-loader.php';
if ( file_exists( $rankbix_pro_entry ) ) {
    require_once $rankbix_pro_entry;
}
unset( $rankbix_pro_entry );

final class RankBixSEO {

    private static $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'plugins_loaded', [ $this, 'init' ] );
        register_activation_hook( __FILE__,   [ $this, 'activate' ] );
        register_deactivation_hook( __FILE__, [ $this, 'deactivate' ] );
        add_action( 'wp_initialize_site',     [ $this, 'setup_new_site' ], 200 ); // after WordPress has made the site's tables
    }

    public function init(): void {

        new RankBixSEO_Multilingual();
        RankBixSEO_Indexing::init();
        RankBixSEO_Archive_SEO::init();
        new RankBixSEO_Meta();
        new RankBixSEO_OpenGraph();
        new RankBixSEO_Schema();
        new RankBixSEO_Blocks();
        new RankBixSEO_ImageSEO();
        new RankBixSEO_Canonical();
        new RankBixSEO_Admin();
        if ( rankbix_seo_is_page_view() ) {
            // Admin screens are not needed on a page view, but a post saved from the front end must still
            // refresh the Bulk Editor's coverage numbers (the class loads only when a save happens).
            add_action( 'save_post', [ 'RankBixSEO_BulkEditor', 'clear_coverage_transients' ], 10, 2 );
        } else {
            new RankBixSEO_BulkEditor();
            if ( rankbix_seo_image_page() ) new RankBixSEO_ImageAudit();
            new RankBixSEO_Importer();
            new RankBixSEO_DashboardWidget();
            RankBixSEO_Setup_Wizard::init(); // admin only; it never opens by itself
        }

        if ( rankbix_seo_module( 'sitemap' ) )            new RankBixSEO_Sitemap();
        if ( rankbix_seo_module( 'news_sitemap' ) )        new RankBixSEO_NewsSitemap();
        if ( rankbix_seo_module( 'breadcrumbs' ) )         new RankBixSEO_Breadcrumbs();
        if ( rankbix_seo_module( 'robots' ) )              new RankBixSEO_Robots();
        if ( rankbix_seo_module( 'toc' ) )                 new RankBixSEO_TOC();
        if ( rankbix_seo_module( 'duplicate' ) )           new RankBixSEO_Duplicate();
        if ( rankbix_seo_module( 'indexnow' ) )            new RankBixSEO_IndexNow();
        if ( rankbix_seo_module( 'llmstxt' ) )             new RankBixSEO_LLMsTxt();
        if ( rankbix_seo_module( '404_monitor' ) )         new RankBixSEO_404Monitor();
        if ( rankbix_seo_module( 'broken_links', false ) ) new RankBixSEO_BrokenLinks();
        if ( rankbix_seo_module( 'keyword_analysis' ) )    new RankBixSEO_Keywords();
        if ( rankbix_seo_module( 'header_footer' ) )       new RankBixSEO_HeaderFooter();
        if ( rankbix_seo_module( 'cookiebar', false ) )     new RankBixSEO_CookieBar();
        if ( rankbix_seo_module( 'headless', false ) )      RankBixSEO_Headless::init(); // REST API, WPGraphQL and front-end addresses for a separate front end
        if ( rankbix_seo_module( 'ai_content', false ) && ! rankbix_seo_is_page_view() ) new RankBixSEO_AI_Content(); // admin, AJAX and the cron queue
        if ( is_admin() )                                   RankBixSEO_AI_Providers::init();
        if ( is_admin() )                                   RankBixSEO_Settings_Transfer::init();

        do_action( 'rankbix_seo_after_init' );

        // Flush rewrite rules once after a version upgrade so new rules take effect
        // without requiring deactivate/reactivate.
        add_action( 'admin_init', [ $this, 'maybe_flush_rewrite_rules' ] );
        add_action( 'admin_init', [ __CLASS__, 'maybe_autoload_hot_options' ] );
    }

    /**
     * Options read on every front-end page must exist and be autoloaded, or WordPress runs one
     * database query per option per page. Older versions saved some as not autoloaded or never saved
     * the default, so fix that once per site. Defaults match the ones the readers pass to get_option().
     */
    public static function maybe_autoload_hot_options(): void {
        if ( (int) get_option( 'rankbix_seo_options_v', 0 ) >= 3 ) return;
        global $wpdb;
        $hot = [
            'rankbix_seo_redirects_table_ready' => null, // null: only fix autoload, never create
            'rankbix_seo_404_table_ready'       => null,
            'rankbix_seo_404_v2'                => null,
            'rankbix_pro_redir_db_v1'           => null, // Pro: read on every admin page
            'rankbix_seo_hf_head'               => '',
            'rankbix_seo_hf_body'               => '',
            'rankbix_seo_hf_footer'             => '',
            'rankbix_seo_hf_head_cond'          => 'all',
            'rankbix_seo_hf_body_cond'          => 'all',
            'rankbix_seo_hf_footer_cond'        => 'all',
            'rankbix_seo_cookiebar'             => [],
            'rankbix_seo_toolbar_score_hidden'  => 0, // admin bar, every page for logged-in users
        ];
        $hot = (array) apply_filters( 'rankbix_seo_hot_options', $hot );
        // Values WordPress 6.0 to 6.6+ treat as autoloaded. Plain SQL keeps this working on WordPress 6.0.
        $on  = [ 'yes', 'on', 'auto-on', 'auto' ];
        foreach ( $hot as $name => $default ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) );
            if ( null === $autoload ) {
                if ( null !== $default ) add_option( $name, $default, '', true );
            } elseif ( ! in_array( $autoload, $on, true ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time upgrade; caches cleared below
                $wpdb->update( $wpdb->options, [ 'autoload' => 'yes' ], [ 'option_name' => $name ] );
                wp_cache_delete( $name, 'options' );
                wp_cache_delete( 'alloptions', 'options' );
            }
        }
        update_option( 'rankbix_seo_options_v', 3, true );
    }


    public function maybe_flush_rewrite_rules(): void {
        if ( get_option( 'rankbix_seo_version' ) !== RANKBIX_SEO_VERSION ) {
            flush_rewrite_rules();
            update_option( 'rankbix_seo_version', RANKBIX_SEO_VERSION );
        }
    }

    /**
     * Activation. "Network Activate" on multisite sets up every site of the network (only the main site got its
     * defaults and tables before, so the other sites ran with the .htaccess editor and Role Manager switched on).
     */
    public function activate( $network_wide = false ): void {
        if ( is_multisite() && $network_wide ) {
            foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $site_id ) {
                switch_to_blog( (int) $site_id );
                $this->setup_site();
                restore_current_blog();
            }
            return;
        }
        // A brand new install opens the setup wizard once, on the next admin page (see RankBixSEO_Setup_Wizard).
        if ( $this->setup_site() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            set_transient( 'rankbix_seo_setup_redirect', get_current_user_id(), MINUTE_IN_SECONDS );
        }
    }

    /** A site added to a network where the plugin is network-active gets the same setup. */
    public function setup_new_site( $site ): void {
        if ( ! $site instanceof WP_Site ) return;
        if ( ! function_exists( 'is_plugin_active_for_network' ) ) require_once ABSPATH . 'wp-admin/includes/plugin.php';
        if ( ! is_plugin_active_for_network( RANKBIX_SEO_BASENAME ) ) return;
        switch_to_blog( (int) $site->blog_id );
        $this->setup_site();
        restore_current_blog();
    }

    /** Default settings and tables for the current site. Returns true on a brand new install. */
    private function setup_site(): bool {
        $defaults = [
            'rankbix_seo_separator'        => '&ndash;',
            'rankbix_seo_site_description' => get_bloginfo( 'description' ),
            'rankbix_seo_og_default_image' => '',
            'rankbix_seo_twitter_card'     => 'summary_large_image',
            'rankbix_seo_noindex_archives' => 1,
            'rankbix_seo_noindex_search'   => 1,
            'rankbix_seo_robots_extra'     => '',
            'rankbix_seo_breadcrumb_sep'   => ' &rsaquo; ',
            'rankbix_seo_schema_type'      => 'Blog',
            'rankbix_seo_local_name'       => '',
            'rankbix_seo_keyword_analysis' => 1,
            'rankbix_seo_sitemap_enabled'  => 1,
            'rankbix_seo_duplicate_enabled' => 1,
            'rankbix_seo_duplicate_roles' => [ 'administrator' ],
            'rankbix_seo_enabled_post_types'   => array_values( get_post_types( [ 'public' => true ] ) ),
            'rankbix_seo_duplicate_post_types' => [ 'post', 'page' ],
            'rankbix_seo_duplicate_link_locations' => [ 'row_actions', 'admin_bar' ],
            'rankbix_seo_duplicate_status' => 'draft',
            'rankbix_seo_duplicate_redirect' => 'edit',
            'rankbix_seo_duplicate_link_title' => 'Duplicate',
            'rankbix_seo_duplicate_prefix' => '',
            'rankbix_seo_duplicate_suffix' => 'Copy', // the keys the Duplicate Page screen saves
            'rankbix_seo_duplicate_copy_meta' => 1,
            'rankbix_seo_duplicate_copy_seo_meta' => 0,
            'rankbix_seo_duplicate_copy_taxonomies' => 1,
            'rankbix_seo_duplicate_keep_author' => 0, // a copy belongs to the person who made it
            'rankbix_seo_ai_send_content'       => 0, // AI features send only the title until the site owner allows post content
        ];
        // A brand new install (no Rank Bix settings yet) is offered the setup wizard once, on the Plugins screen.
        $fresh = false === get_option( 'rankbix_seo_separator' );
        foreach ( $defaults as $key => $value ) {
            if ( false === get_option( $key ) ) {
                add_option( $key, $value );
            }
        }
        if ( $fresh ) {
            add_option( 'rankbix_seo_setup_pending', 1 );
        }

        // Create redirects table on activation (without the admin screen's hooks, which a new network site does not need).
        delete_option( 'rankbix_seo_redirects_table_ready' );
        ( new ReflectionClass( 'RankBixSEO_Admin' ) )->newInstanceWithoutConstructor()->maybe_create_redirects_table();

        // Create 404 monitor table.
        RankBixSEO_404Monitor::create_table();

        // New feature defaults.
        $new_defaults = [
            'rankbix_seo_indexnow_enabled'    => 1,
            'rankbix_seo_llmstxt_enabled'     => 0, // optional file for AI agents; existing sites keep their setting
            'rankbix_seo_block_ai_crawlers'   => 0,
            'rankbix_seo_404_monitor_enabled' => 1,
            'rankbix_seo_broken_links_enabled' => 0,
            'rankbix_seo_serp_preview_device'  => 'desktop',
        ];
        foreach ( $new_defaults as $key => $value ) {
            if ( false === get_option( $key ) ) {
                add_option( $key, $value );
            }
        }

        // Module manager defaults  -  migrate from any existing individual options.
        $module_defaults = [
            'sitemap'          => (int) get_option( 'rankbix_seo_sitemap_enabled', 1 ),
            'news_sitemap'     => (int) get_option( 'rankbix_seo_sitemap_enabled', 1 ),
            'breadcrumbs'      => 1,
            'redirections'     => 1,
            'indexnow'         => (int) get_option( 'rankbix_seo_indexnow_enabled', 1 ),
            'llmstxt'          => (int) get_option( 'rankbix_seo_llmstxt_enabled', 1 ),
            '404_monitor'      => (int) get_option( 'rankbix_seo_404_monitor_enabled', 1 ),
            'broken_links'     => (int) get_option( 'rankbix_seo_broken_links_enabled', 0 ),
            'duplicate'        => (int) get_option( 'rankbix_seo_duplicate_enabled', 1 ),
            'keyword_analysis' => (int) get_option( 'rankbix_seo_keyword_analysis', 1 ),
            'toc'              => 1,
            'robots'           => 1,
            'image_audit'      => 1,
            'header_footer'    => 1,
            'cookiebar'        => 0,
            'ai_content'       => 0,
        ];
        if ( false === get_option( 'rankbix_seo_modules' ) ) {
            add_option( 'rankbix_seo_modules', $module_defaults );
        }

        if ( rankbix_seo_module( 'llmstxt' ) ) RankBixSEO_LLMsTxt::write_file(); // the file was written with the module off too
        // Rules are rebuilt on the site's next page load when it is not the current site.
        if ( is_multisite() && ms_is_switched() ) { // ms_is_switched() only exists on multisite
            delete_option( 'rewrite_rules' );
        } else {
            flush_rewrite_rules();
        }
        return $fresh;
    }

    public function deactivate(): void {
        RankBixSEO_BrokenLinks::deactivate();
        RankBixSEO_LLMsTxt::delete_file();
        if ( class_exists( 'RankBixPro_Licensing' ) ) {
            RankBixPro_Licensing::unschedule();
        }
        flush_rewrite_rules();
    }
}

RankBixSEO::instance();

} // end of the one-copy block opened under the RANKBIX_SEO_VERSION check
