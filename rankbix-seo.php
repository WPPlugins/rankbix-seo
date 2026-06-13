<?php
/**
 * Plugin Name: Rank Bix SEO
 * Plugin URI:  https://rankbix.com/
 * Description: Lightweight SEO plugin for WordPress. Manage meta tags, XML sitemaps, Open Graph, schema, breadcrumbs, canonical URLs, robots.txt, redirections, and more.
 * Version:     1.1.7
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
        echo '<div class="notice notice-error"><p><strong>RankBix SEO</strong> requires PHP 7.4 or higher.</p></div>';
    } );
    return;
}

define( 'RANKBIX_SEO_VERSION',  '1.1.7' );
define( 'RANKBIX_SEO_DIR',      plugin_dir_path( __FILE__ ) );
define( 'RANKBIX_SEO_URL',      plugin_dir_url( __FILE__ ) );
define( 'RANKBIX_SEO_BASENAME', plugin_basename( __FILE__ ) );

$rankbix_seo_modules = [
    'includes/class-rankbix-seo-icons.php',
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
    // v1.1 features
    'includes/class-rankbix-seo-indexnow.php',
    'includes/class-rankbix-seo-llms.php',
    'includes/class-rankbix-seo-404-monitor.php',
    'includes/class-rankbix-seo-broken-links.php',
    'includes/class-rankbix-seo-dashboard-widget.php',
];

foreach ( $rankbix_seo_modules as $rankbix_seo_module ) {
    require_once RANKBIX_SEO_DIR . $rankbix_seo_module;
}

// Auto-load pro features if the pro folder is present — no direct class references.
$rankbix_seo_pro_entry = RANKBIX_SEO_DIR . 'pro/class-rankbix-pro-loader.php';
if ( file_exists( $rankbix_seo_pro_entry ) ) {
    require_once $rankbix_seo_pro_entry;
}
unset( $rankbix_seo_pro_entry );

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

        new RankBixSEO_Meta();
        new RankBixSEO_Sitemap();
        new RankBixSEO_OpenGraph();
        new RankBixSEO_Schema();
        new RankBixSEO_ImageSEO();
        new RankBixSEO_Keywords();
        new RankBixSEO_Breadcrumbs();
        new RankBixSEO_Canonical();
        new RankBixSEO_Robots();
        new RankBixSEO_Admin();
        new RankBixSEO_TOC();
        new RankBixSEO_BulkEditor();
        new RankBixSEO_Importer();
        new RankBixSEO_NewsSitemap();
        new RankBixSEO_Duplicate();
        // v1.1 features
        new RankBixSEO_IndexNow();
        new RankBixSEO_LLMsTxt();
        new RankBixSEO_404Monitor();
        new RankBixSEO_BrokenLinks();
        new RankBixSEO_DashboardWidget();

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

        RankBixSEO_LLMsTxt::write_file();
        flush_rewrite_rules();
    }

    public function deactivate(): void {
        RankBixSEO_BrokenLinks::deactivate();
        RankBixSEO_LLMsTxt::delete_file();
        flush_rewrite_rules();
    }
}

RankBixSEO::instance();
