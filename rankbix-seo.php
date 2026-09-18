<?php
/**
 * Plugin Name: Rank Bix SEO
 * Plugin URI:  https://rankbix.com/
 * Description: Rank Bix SEO is the lightweight WordPress SEO plugin. Meta tags, AI meta generation, XML sitemaps, schema, redirections, 404 monitoring, IndexNow, LLMs.txt, and more - without the bloat.
 * Version:     1.2.3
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

define( 'RANKBIX_SEO_VERSION',  '1.2.3' );
define( 'RANKBIX_SEO_DIR',      plugin_dir_path( __FILE__ ) );
define( 'RANKBIX_SEO_URL',      plugin_dir_url( __FILE__ ) );
define( 'RANKBIX_SEO_BASENAME', plugin_basename( __FILE__ ) );

$rankbix_seo_modules = [
    'includes/class-rankbix-seo-icons.php',
    'includes/class-rankbix-seo-content-extract.php',
    'includes/class-rankbix-seo-blocks.php',
    'includes/class-rankbix-seo-image-audit.php',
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
    'includes/class-rankbix-seo-bulk-editor.php',
    'includes/class-rankbix-seo-importer.php',
    'includes/class-rankbix-seo-news-sitemap.php',
    'includes/class-rankbix-seo-duplicate.php',
    'includes/class-rankbix-seo-header-footer.php',
    'includes/class-rankbix-seo-cookie-bar.php',
    // v1.1 features
    'includes/class-rankbix-seo-indexnow.php',
    'includes/class-rankbix-seo-llms.php',
    'includes/class-rankbix-seo-404-monitor.php',
    'includes/class-rankbix-seo-broken-links.php',
    'includes/class-rankbix-seo-dashboard-widget.php',
    'includes/class-rankbix-seo-multilingual.php',
    'includes/class-rankbix-seo-elementor.php',
];

foreach ( $rankbix_seo_modules as $rankbix_seo_module ) {
    require_once RANKBIX_SEO_DIR . $rankbix_seo_module;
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

function rankbix_pro_module( string $slug, bool $default = true ): bool {
    static $cache = null;
    if ( null === $cache ) {
        $cache = (array) get_option( 'rankbix_pro_modules', [] );
    }
    return array_key_exists( $slug, $cache ) ? (bool) $cache[ $slug ] : $default;
}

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
    }

    public function init(): void {

        new RankBixSEO_Multilingual();
        new RankBixSEO_Meta();
        new RankBixSEO_OpenGraph();
        new RankBixSEO_Schema();
        new RankBixSEO_Blocks();
        new RankBixSEO_ImageSEO();
        new RankBixSEO_Canonical();
        new RankBixSEO_Admin();
        new RankBixSEO_BulkEditor();
        if ( rankbix_seo_module( 'image_audit' ) ) new RankBixSEO_ImageAudit();
        new RankBixSEO_Importer();
        new RankBixSEO_DashboardWidget();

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

        do_action( 'rankbix_seo_after_init' );

        // Flush rewrite rules once after a version upgrade so new rules take effect
        // without requiring deactivate/reactivate.
        add_action( 'admin_init', [ $this, 'maybe_flush_rewrite_rules' ] );
    }

    public function maybe_flush_rewrite_rules(): void {
        if ( get_option( 'rankbix_seo_version' ) !== RANKBIX_SEO_VERSION ) {
            flush_rewrite_rules();
            update_option( 'rankbix_seo_version', RANKBIX_SEO_VERSION );
        }
    }

    public function activate(): void {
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
            'rankbix_seo_duplicate_link_locations' => [ 'row_actions' ],
            'rankbix_seo_duplicate_status' => 'draft',
            'rankbix_seo_duplicate_redirect' => 'edit',
            'rankbix_seo_duplicate_link_title' => 'Duplicate',
            'rankbix_seo_duplicate_title_prefix' => '',
            'rankbix_seo_duplicate_title_suffix' => ' Copy',
            'rankbix_seo_duplicate_copy_meta' => 1,
            'rankbix_seo_duplicate_copy_seo_meta' => 0,
            'rankbix_seo_duplicate_copy_taxonomies' => 1,
            'rankbix_seo_duplicate_keep_author' => 1,
        ];
        foreach ( $defaults as $key => $value ) {
            if ( false === get_option( $key ) ) {
                add_option( $key, $value );
            }
        }

        // Create redirects table on activation.
        $admin = new RankBixSEO_Admin();
        $admin->maybe_create_redirects_table();

        // Create 404 monitor table.
        RankBixSEO_404Monitor::create_table();

        // New feature defaults.
        $new_defaults = [
            'rankbix_seo_indexnow_enabled'    => 1,
            'rankbix_seo_llmstxt_enabled'     => 1,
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
        ];
        if ( false === get_option( 'rankbix_seo_modules' ) ) {
            add_option( 'rankbix_seo_modules', $module_defaults );
        }

        RankBixSEO_LLMsTxt::write_file();
        flush_rewrite_rules();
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
