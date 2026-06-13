<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RankBixSEO_Admin {

    private function is_our_page(): bool {
        $screen = get_current_screen();
        if ( ! $screen ) return false;
        return in_array( $screen->id, self::our_pages(), true );
    }

    private static function our_pages(): array {
        return apply_filters( 'rankbix_seo_admin_pages', [
            'toplevel_page_rankbix-seo',
            'rank-bix-seo_page_rankbix-seo-settings',
            'rank-bix-seo_page_rankbix-seo-redirections',
            'rank-bix-seo_page_rankbix-seo-sitemap',
            'rank-bix-seo_page_rankbix-seo-bulk',
            'rank-bix-seo_page_rankbix-seo-duplicate',
            'rank-bix-seo_page_rankbix-seo-import',
            'rank-bix-seo_page_rankbix-seo-404',
        ] );
    }

    public function __construct() {
        add_action( 'admin_menu',            [ $this, 'add_menu' ] );
        add_action( 'admin_init',            [ $this, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'wp_ajax_rankbix_seo_save_ai_model', [ $this, 'ajax_save_ai_model' ] );
        add_filter( 'plugin_action_links_' . RANKBIX_SEO_BASENAME, [ $this, 'plugin_links' ] );
        add_filter( 'plugin_row_meta',                               [ $this, 'plugin_row_meta' ], 10, 2 );
        add_action( 'admin_init',            [ $this, 'maybe_create_redirects_table' ] );
        add_action( 'template_redirect',     [ $this, 'handle_redirects' ], 1 );
        add_action( 'admin_notices',         [ $this, 'suppress_all_notices' ], 0 );
        add_action( 'all_admin_notices',     [ $this, 'suppress_all_notices' ], 0 );
        add_action( 'admin_head',            [ $this, 'suppress_notices_css' ] );
        add_action( 'wp_ajax_rankbix_seo_export_redirects',       [ $this, 'ajax_export_redirects' ] );
        add_action( 'wp_ajax_rankbix_seo_import_redirects',       [ $this, 'ajax_import_redirects' ] );
        add_action( 'wp_ajax_rankbix_seo_bulk_delete_redirects',  [ $this, 'ajax_bulk_delete_redirects' ] );
        add_action( 'wp_ajax_rankbix_seo_dismiss_onboarding',   [ $this, 'ajax_dismiss_onboarding' ] );
        add_action( 'wp_ajax_rankbix_seo_reset_settings',       [ $this, 'ajax_reset_settings' ] );
        add_action( 'wp_ajax_rankbix_seo_delete_all_data',      [ $this, 'ajax_delete_all_data' ] );
        add_action( 'admin_bar_menu', [ $this, 'add_toolbar_menu' ], 100 );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_toolbar_css' ] );
    }

    public function ajax_dismiss_onboarding(): void {
        check_ajax_referer( 'rankbix_seo_dismiss_onboarding', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );
        update_option( 'rankbix_seo_onboarding_dismissed', 1 );
        wp_send_json_success();
    }

    public function add_menu(): void {
        $svg = RankBixSEO_Icons::menu_icon();
        add_menu_page( __('Rank Bix SEO','rankbix-seo'), __('Rank Bix SEO','rankbix-seo'), 'manage_options', 'rankbix-seo', [ $this, 'render_dashboard' ], $svg, 58 );
        add_submenu_page( 'rankbix-seo', __('Dashboard','rankbix-seo'),      __('Dashboard','rankbix-seo'),      'manage_options', 'rankbix-seo',               [ $this, 'render_dashboard' ] );
        add_submenu_page( 'rankbix-seo', __('Settings','rankbix-seo'),       __('Settings','rankbix-seo'),       'manage_options', 'rankbix-seo-settings',      [ $this, 'render_settings_page' ] );
        add_submenu_page( 'rankbix-seo', __('404 Monitor','rankbix-seo'),    __('404 Monitor','rankbix-seo'),    'manage_options', 'rankbix-seo-404',           [ $this, 'render_404_page' ] );
        add_submenu_page( 'rankbix-seo', __('Redirections','rankbix-seo'),   __('Redirections','rankbix-seo'),   'manage_options', 'rankbix-seo-redirections',  [ $this, 'render_redirections_page' ] );
        add_submenu_page( 'rankbix-seo', __('Sitemap','rankbix-seo'),        __('Sitemap','rankbix-seo'),        'manage_options', 'rankbix-seo-sitemap',       [ $this, 'render_sitemap_page' ] );
        add_submenu_page( 'rankbix-seo', __('Duplicate Page','rankbix-seo'), __('Duplicate Page','rankbix-seo'), 'manage_options', 'rankbix-seo-duplicate',    [ $this, 'render_duplicate_page' ] );
    }

    public function add_toolbar_menu( WP_Admin_Bar $wp_admin_bar ): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $icon   = '<img src="' . esc_url( RANKBIX_SEO_URL . 'assets/images/menu-icon.svg' ) . '" style="width: 12px;height: 32px;vertical-align: top;margin: 0px 5px;" alt="">';
        $alerts = $this->get_seo_alerts();
        $nav_dot = ! empty( $alerts ) ? ' <span class="rankbix-seo-nav-dot"></span>' : '';

        $wp_admin_bar->add_node( [
            'id'    => 'rankbix-seo-toolbar',
            'title' => $icon . ' Rank Bix SEO' . $nav_dot,
            'href'  => admin_url( 'admin.php?page=rankbix-seo' ),
            'meta'  => [ 'class' => 'rankbix-seo-toolbar-root' ],
        ] );

        $items = [
            'rankbix-seo-toolbar-dashboard'    => [ __( 'Dashboard', 'rankbix-seo' ),    'rankbix-seo' ],
            'rankbix-seo-toolbar-settings'     => [ __( 'Settings', 'rankbix-seo' ),     'rankbix-seo-settings' ],
            'rankbix-seo-toolbar-redirections' => [ __( 'Redirections', 'rankbix-seo' ), 'rankbix-seo-redirections' ],
            'rankbix-seo-toolbar-sitemap'      => [ __( 'Sitemap', 'rankbix-seo' ),      'rankbix-seo-sitemap' ],
            'rankbix-seo-toolbar-bulk'         => [ __( 'Bulk SEO', 'rankbix-seo' ),     'rankbix-seo-bulk' ],
        ];

        if ( get_option( 'rankbix_seo_404_monitor_enabled', 1 ) ) {
            $items['rankbix-seo-toolbar-404'] = [ __( '404 Monitor', 'rankbix-seo' ), 'rankbix-seo-404' ];
        }

        foreach ( $items as $id => [ $label, $page ] ) {
            $wp_admin_bar->add_node( [
                'parent' => 'rankbix-seo-toolbar',
                'id'     => $id,
                'title'  => $label,
                'href'   => admin_url( 'admin.php?page=' . $page ),
            ] );
        }

        // Current page URL for external tool links — falls back to home on admin screens.
        $current_url = is_admin() ? home_url( '/' ) : ( is_singular() ? get_permalink() : home_url( '/' ) );

        $wp_admin_bar->add_node( [
            'parent' => 'rankbix-seo-toolbar',
            'id'     => 'rankbix-seo-toolbar-external',
            'title'  => __( 'External Tools', 'rankbix-seo' ),
            'href'   => false,
        ] );

        $external_tools = [
            'rankbix-seo-ext-pagespeed' => [
                __( 'Google PageSpeed Insights', 'rankbix-seo' ),
                'https://pagespeed.web.dev/analysis?url=' . rawurlencode( $current_url ),
            ],
            'rankbix-seo-ext-richresults' => [
                __( 'Google Rich Results Test', 'rankbix-seo' ),
                'https://search.google.com/test/rich-results?url=' . rawurlencode( $current_url ),
            ],
            'rankbix-seo-ext-gsc' => [
                __( 'Google Search Console', 'rankbix-seo' ),
                'https://search.google.com/search-console',
            ],
            'rankbix-seo-ext-fb' => [
                __( 'Facebook Sharing Debugger', 'rankbix-seo' ),
                'https://developers.facebook.com/tools/debug/?q=' . rawurlencode( $current_url ),
            ],
            'rankbix-seo-ext-schema' => [
                __( 'Schema Markup Validator', 'rankbix-seo' ),
                'https://validator.schema.org/#url=' . rawurlencode( $current_url ),
            ],
        ];

        foreach ( $external_tools as $id => [ $label, $url ] ) {
            $wp_admin_bar->add_node( [
                'parent' => 'rankbix-seo-toolbar-external',
                'id'     => $id,
                'title'  => $label,
                'href'   => $url,
                'meta'   => [ 'target' => '_blank', 'rel' => 'noopener noreferrer' ],
            ] );
        }

        $dot = '<span class="rankbix-seo-toolbar-dot"></span>';

        if ( get_option( 'rankbix_seo_toolbar_alerts_enabled', 1 ) && ! empty( $alerts ) ) {
            $wp_admin_bar->add_node( [
                'parent' => 'rankbix-seo-toolbar',
                'id'     => 'rankbix-seo-toolbar-alerts-sep',
                'title'  => '&#9472;&#9472;&#9472;&#9472;&#9472;&#9472;&#9472;&#9472;&#9472;&#9472;',
                'href'   => false,
                'meta'   => [ 'class' => 'rankbix-seo-toolbar-sep' ],
            ] );
            foreach ( $alerts as $alert ) {
                $wp_admin_bar->add_node( [
                    'parent' => 'rankbix-seo-toolbar',
                    'id'     => $alert['id'],
                    'title'  => $dot . esc_html( $alert['label'] ),
                    'href'   => $alert['href'],
                    'meta'   => [ 'class' => 'rankbix-seo-toolbar-alert', 'title' => $alert['tip'] ],
                ] );
            }
        }
    }

    private function get_seo_alerts(): array {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $alerts = [];
        if ( ! get_option( 'blog_public' ) ) {
            $alerts[] = [
                'id'    => 'rankbix-seo-alert-visibility',
                'label' => __( 'Search Engines: Blocked', 'rankbix-seo' ),
                'tip'   => __( 'WordPress is set to discourage search engines. Fix in Reading Settings.', 'rankbix-seo' ),
                'href'  => admin_url( 'options-reading.php' ),
            ];
        }
        if ( get_option( 'permalink_structure' ) === '' ) {
            $alerts[] = [
                'id'    => 'rankbix-seo-alert-permalinks',
                'label' => __( 'SEO: Plain Permalinks', 'rankbix-seo' ),
                'tip'   => __( 'Your permalink structure is set to Plain (?p=123). Use a URL-friendly structure for better SEO.', 'rankbix-seo' ),
                'href'  => admin_url( 'options-permalink.php' ),
            ];
        }
        $conflicts = [
            'wordpress-seo/wp-seo.php'                    => 'Yoast SEO',
            'seo-by-rank-math/rank-math.php'              => 'Rank Math',
            'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'All in One SEO',
        ];
        foreach ( $conflicts as $plugin_file => $plugin_name ) {
            if ( is_plugin_active( $plugin_file ) ) {
                $alerts[] = [
                    'id'    => 'rankbix-seo-alert-conflict',
                    'label' => __( 'SEO: Plugin Conflict', 'rankbix-seo' ),
                    /* translators: %s: conflicting SEO plugin name */
                    'tip'   => sprintf( __( '%s is also active. Multiple SEO plugins cause duplicate meta tags.', 'rankbix-seo' ), $plugin_name ),
                    'href'  => admin_url( 'plugins.php' ),
                ];
                break;
            }
        }
        if ( ! get_option( 'rankbix_seo_home_title' ) ) {
            $alerts[] = [
                'id'    => 'rankbix-seo-alert-home-title',
                'label' => __( 'SEO: No Home Title', 'rankbix-seo' ),
                'tip'   => __( 'Your homepage SEO title is empty. Set it in Rank Bix SEO → Settings → General.', 'rankbix-seo' ),
                'href'  => admin_url( 'admin.php?page=rankbix-seo-settings#general' ),
            ];
        }
        if ( ! get_option( 'rankbix_seo_sitemap_enabled', 1 ) ) {
            $alerts[] = [
                'id'    => 'rankbix-seo-alert-sitemap',
                'label' => __( 'SEO: Sitemap Off', 'rankbix-seo' ),
                'tip'   => __( 'Your XML sitemap is disabled. Enable it so search engines can discover your pages.', 'rankbix-seo' ),
                'href'  => admin_url( 'admin.php?page=rankbix-seo-settings#sitemap' ),
            ];
        }
        return $alerts;
    }

    public function enqueue_frontend_toolbar_css(): void {
        if ( ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) return;

        wp_register_style( 'rankbix-seo-toolbar-alert', false, [], RANKBIX_SEO_VERSION );
        wp_enqueue_style( 'rankbix-seo-toolbar-alert' );
        wp_add_inline_style( 'rankbix-seo-toolbar-alert', '
            #wpadminbar li.rankbix-seo-toolbar-alert > .ab-item {
                background: #d63638 !important;
                color: #fff !important;
                font-weight: 600;
            }
            #wpadminbar li.rankbix-seo-toolbar-alert > .ab-item:hover,
            #wpadminbar li.rankbix-seo-toolbar-alert:hover > .ab-item {
                background: #b32d2e !important;
                color: #fff !important;
            }
            #wpadminbar li.rankbix-seo-toolbar-alert .ab-sub-wrapper {
                min-width: 320px;
            }
            .rankbix-seo-toolbar-dot {
                display: inline-block;
                width: 7px;
                height: 7px;
                background: #fff;
                border-radius: 50%;
                margin-left: 1px;
                margin-right: 4px;
                vertical-align: middle;
                position: relative;
                top: -1px;
                flex-shrink: 0;
            }
            @keyframes rankbix-nav-pulse {
                0%, 100% { opacity: 1; box-shadow: 0 0 0 0 rgba(248, 113, 113, 0.7); }
                50%       { opacity: 0.85; box-shadow: 0 0 0 4px rgba(248, 113, 113, 0); }
            }
            #wpadminbar .rankbix-seo-nav-dot {
                display: inline-block;
                width: 8px;
                height: 8px;
                background: #f87171;
                border-radius: 50%;
                margin-left: 5px;
                vertical-align: middle;
                position: relative;
                top: -1px;
                animation: rankbix-nav-pulse 1.4s ease-in-out infinite;
            }
        ' );
    }

    public function register_settings(): void {
        // Single-line text options.
        $text_options = [
            'rankbix_seo_separator', 'rankbix_seo_site_description', 'rankbix_seo_home_title',
            'rankbix_seo_twitter_card',
            'rankbix_seo_noindex_archives', 'rankbix_seo_noindex_search', 'rankbix_seo_breadcrumb_sep',
            'rankbix_seo_schema_type', 'rankbix_seo_local_name', 'rankbix_seo_local_type',
            'rankbix_seo_local_phone', 'rankbix_seo_local_address', 'rankbix_seo_local_city',
            'rankbix_seo_local_country', 'rankbix_seo_sitemap_enabled', 'rankbix_seo_sitemap_format', 'rankbix_seo_keyword_analysis',
        ];
        foreach ( $text_options as $opt ) {
            register_setting( 'rankbix_seo_group', $opt, [ 'sanitize_callback' => 'sanitize_text_field' ] );
        }

        // Default OG image stored as attachment ID
        register_setting( 'rankbix_seo_group', 'rankbix_seo_og_default_image', [ 'sanitize_callback' => 'absint' ] );

        // Sitemap auto-ping (1 = enabled, 0 = disabled)
        register_setting( 'rankbix_seo_group', 'rankbix_seo_sitemap_autoping', [ 'sanitize_callback' => 'absint' ] );
        // Multi-line / textarea options — must use sanitize_textarea_field to preserve content.
        foreach ( [ 'rankbix_seo_home_description', 'rankbix_seo_robots_extra' ] as $opt ) {
            register_setting( 'rankbix_seo_group', $opt, [ 'sanitize_callback' => 'sanitize_textarea_field' ] );
        }

        // API keys.
        foreach ( [ 'rankbix_seo_anthropic_key', 'rankbix_seo_openai_key', 'rankbix_seo_gemini_key', 'rankbix_seo_groq_key', 'rankbix_seo_cohere_key' ] as $key ) {
            register_setting( 'rankbix_seo_group', $key, [ 'sanitize_callback' => function( $v ) { return trim( sanitize_text_field( $v ) ); } ] );
        }

        // Whether to allow sending post content to AI providers for generation (1 = allow, 0 = disallow)
        register_setting( 'rankbix_seo_group', 'rankbix_seo_ai_send_content', [ 'sanitize_callback' => 'absint' ] );

        // Preferred model per provider (site-wide default)
        foreach ( [ 'rankbix_seo_ai_model_openai', 'rankbix_seo_ai_model_claude', 'rankbix_seo_ai_model_gemini', 'rankbix_seo_ai_model_groq', 'rankbix_seo_ai_model_cohere' ] as $m ) {
            register_setting( 'rankbix_seo_group', $m, [ 'sanitize_callback' => 'sanitize_text_field' ] );
        }

        // Webmaster verification codes.
        foreach ( [ 'rankbix_seo_verify_google', 'rankbix_seo_verify_bing', 'rankbix_seo_verify_pinterest', 'rankbix_seo_verify_yandex' ] as $vk ) {
            register_setting( 'rankbix_seo_group', $vk, [ 'sanitize_callback' => 'sanitize_text_field' ] );
        }

        // Duplicate Page settings — own group so saving this form doesn't wipe unrelated options.
        register_setting( 'rankbix_seo_duplicate_group', 'rankbix_seo_duplicate_enabled', [ 'sanitize_callback' => 'absint' ] );

        $duplicate_array_options = [
            'rankbix_seo_duplicate_roles',
            'rankbix_seo_duplicate_post_types',
            'rankbix_seo_duplicate_link_locations',
        ];
        foreach ( $duplicate_array_options as $opt ) {
            register_setting( 'rankbix_seo_duplicate_group', $opt, [ 'sanitize_callback' => [ $this, 'sanitize_array_option' ] ] );
        }

        foreach ( [ 'rankbix_seo_duplicate_status', 'rankbix_seo_duplicate_redirect', 'rankbix_seo_duplicate_link_title', 'rankbix_seo_duplicate_prefix', 'rankbix_seo_duplicate_suffix' ] as $opt ) {
            register_setting( 'rankbix_seo_duplicate_group', $opt, [ 'sanitize_callback' => 'sanitize_text_field' ] );
        }

        foreach ( [ 'rankbix_seo_duplicate_copy_meta', 'rankbix_seo_duplicate_copy_taxonomies', 'rankbix_seo_duplicate_keep_author' ] as $opt ) {
            register_setting( 'rankbix_seo_duplicate_group', $opt, [ 'sanitize_callback' => 'absint' ] );
        }

        // v1.1 feature toggles.
        foreach ( [ 'rankbix_seo_indexnow_enabled', 'rankbix_seo_llmstxt_enabled', 'rankbix_seo_block_ai_crawlers', 'rankbix_seo_404_monitor_enabled', 'rankbix_seo_broken_links_enabled', 'rankbix_seo_toolbar_alerts_enabled' ] as $opt ) {
            register_setting( 'rankbix_seo_group', $opt, [ 'sanitize_callback' => 'absint' ] );
        }
        register_setting( 'rankbix_seo_group', 'rankbix_seo_llmstxt_content', [ 'sanitize_callback' => 'wp_kses_post' ] );

        // Title/description templates — registered here (admin_init) so options.php saves them correctly.
        $tpl_post_types = get_post_types( [ 'public' => true, '_builtin' => false ] ) + [ 'post' => 'post', 'page' => 'page' ];
        unset( $tpl_post_types['attachment'] );
        foreach ( $tpl_post_types as $pt_name ) {
            register_setting( 'rankbix_seo_group', 'rankbix_seo_tpl_' . $pt_name, [ 'sanitize_callback' => 'sanitize_text_field' ] );
        }
        register_setting( 'rankbix_seo_group', 'rankbix_seo_tpl_taxonomy', [ 'sanitize_callback' => 'sanitize_text_field' ] );
    }


    public function sanitize_array_option( $value ): array {
        if ( ! is_array( $value ) ) {
            return [];
        }

        return array_values( array_filter( array_map( 'sanitize_key', wp_unslash( $value ) ) ) );
    }

    public function enqueue_assets( string $hook ): void {
        $ours = self::our_pages();

        wp_enqueue_style( 'rankbix-admin-post-listing', RANKBIX_SEO_URL . 'assets/css/rankbix-admin.css', [], RANKBIX_SEO_VERSION );

        wp_add_inline_style( 'rankbix-admin-post-listing', '
            #wpadminbar li.rankbix-seo-toolbar-alert > .ab-item {
                background: #d63638 !important;
                color: #fff !important;
                font-weight: 600;
            }
            #wpadminbar li.rankbix-seo-toolbar-alert > .ab-item:hover,
            #wpadminbar li.rankbix-seo-toolbar-alert:hover > .ab-item {
                background: #b32d2e !important;
                color: #fff !important;
            }
            #wpadminbar li.rankbix-seo-toolbar-alert .ab-sub-wrapper {
                min-width: 320px;
            }
            .rankbix-seo-toolbar-dot {
                display: inline-block;
                width: 7px;
                height: 7px;
                background: #fff;
                border-radius: 50%;
                margin-left: 1px;
                margin-right: 4px;
                vertical-align: middle;
                position: relative;
                top: -1px;
                flex-shrink: 0;
            }
            @keyframes rankbix-nav-pulse {
                0%, 100% { opacity: 1; box-shadow: 0 0 0 0 rgba(248, 113, 113, 0.7); }
                50%       { opacity: 0.85; box-shadow: 0 0 0 4px rgba(248, 113, 113, 0); }
            }
            #wpadminbar .rankbix-seo-nav-dot {
                display: inline-block;
                width: 8px;
                height: 8px;
                background: #f87171;
                border-radius: 50%;
                margin-left: 5px;
                vertical-align: middle;
                position: relative;
                top: -1px;
                animation: rankbix-nav-pulse 1.4s ease-in-out infinite;
            }
        ' );

        if ( ! in_array( $hook, $ours, true ) ) return;

        wp_enqueue_media();
        wp_enqueue_style( 'rankbix-seo-admin', RANKBIX_SEO_URL . 'assets/css/admin.css', [], RANKBIX_SEO_VERSION );
        wp_enqueue_script( 'rankbix-seo-admin', RANKBIX_SEO_URL . 'assets/js/admin.js', [], RANKBIX_SEO_VERSION, true );
        
        if ( $hook === 'rank-bix-seo_page_rankbix-seo-redirections' ) {
            wp_enqueue_script( 'rankbix-seo-redirections', RANKBIX_SEO_URL . 'assets/js/redirections.js', [], RANKBIX_SEO_VERSION, true );
            wp_localize_script( 'rankbix-seo-redirections', 'rankbixSeoRedirData', [
                'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
                'siteUrl'      => home_url( '/' ),
                'nonceExport'  => wp_create_nonce( 'rankbix_seo_export_redirects' ),
                'nonceImport'  => wp_create_nonce( 'rankbix_seo_import_redirects' ),
                'nonceBulkDel' => wp_create_nonce( 'rankbix_seo_bulk_delete_redirects' ),
            ] );
        }
    }

    public function suppress_all_notices(): void {
        // Intentionally empty — notice suppression is CSS-only (notice-suppress.css).
        // Removing all admin_notices hooks would also hide critical security alerts
        // from other plugins (Wordfence, Jetpack, core update nags, etc.).
    }

    public function suppress_notices_css(): void {
        if ( ! $this->is_our_page() ) return;
        wp_enqueue_style( 'rankbix-seo-notice-suppress', RANKBIX_SEO_URL . 'assets/css/notice-suppress.css', [], RANKBIX_SEO_VERSION );
        wp_add_inline_style( 'rankbix-seo-notice-suppress', '.rankbix-seo-notice { display: flex !important; }' );
    }

    public function own_notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset($_GET['settings-updated']) ) {
            echo '<div class="notice rankbix-seo-notice notice-success is-dismissible"><p><strong>' . esc_html__( 'Rank Bix SEO settings saved.', 'rankbix-seo' ) . '</strong></p></div>';
        }
    }

    public function plugin_links( array $links ): array {
        return array_merge([
            '<a href="' . esc_url( admin_url( 'admin.php?page=rankbix-seo-settings' ) ) . '">' . esc_html__( 'Settings', 'rankbix-seo' ) . '</a>',
        ], $links);
    }

    public function plugin_row_meta( array $links, string $file ): array {
        if ( RANKBIX_SEO_BASENAME !== $file ) return $links;
        $links[] = '<a href="https://wordpress.org/plugins/rankbix-seo/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'rankbix-seo' ) . '</a>';
        $links[] = '<a href="https://wordpress.org/support/plugin/rankbix-seo/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'rankbix-seo' ) . '</a>';
        $links[] = '<a href="https://wordpress.org/support/plugin/rankbix-seo/reviews/#new-post" target="_blank" rel="noopener noreferrer">&#9733; ' . esc_html__( 'Rate Plugin', 'rankbix-seo' ) . '</a>';
        return $links;
    }

    public function ajax_save_ai_model(): void {
        check_ajax_referer( 'rankbix_seo_ai_meta', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );
        $provider = sanitize_text_field( wp_unslash( $_POST['provider'] ?? '' ) );
        $model    = sanitize_text_field( wp_unslash( $_POST['model'] ?? '' ) );
        if ( ! in_array( $provider, [ 'openai', 'claude', 'gemini', 'groq', 'cohere' ], true ) ) {
            wp_send_json_error( 'Invalid provider' );
        }
        $opt = 'rankbix_seo_ai_model_' . $provider;
        update_option( $opt, $model );
        wp_send_json_success( [ 'provider' => $provider, 'model' => $model ] );
    }

    
        private function styles(): void {} // CSS now enqueued via admin.css

    public static function header( string $active, string $title = '', string $description = '' ): void {
        $logo_svg = RANKBIX_SEO_URL . 'assets/images/rankbix-favicon.svg';

        $nav_icons = [
            'rankbix-seo'              => RankBixSEO_Icons::get( 'dashboard', 'rankbix-seo-nav-icon' ),
            'rankbix-seo-settings'     => RankBixSEO_Icons::get( 'settings', 'rankbix-seo-nav-icon' ),
        ];
        $nav_labels = [
            'rankbix-seo'              => __( 'Dashboard', 'rankbix-seo' ),
            'rankbix-seo-settings'     => __( 'Settings', 'rankbix-seo' ),
        ];
        if ( get_option( 'rankbix_seo_404_monitor_enabled', 1 ) ) {
            $nav_icons['rankbix-seo-404']  = RankBixSEO_Icons::get( '404', 'rankbix-seo-nav-icon' );
            $nav_labels['rankbix-seo-404'] = __( '404 Monitor', 'rankbix-seo' );
        }
        $nav_icons  += [
            'rankbix-seo-redirections' => RankBixSEO_Icons::get( 'redirections', 'rankbix-seo-nav-icon' ),
            'rankbix-seo-sitemap'      => RankBixSEO_Icons::get( 'sitemap-nav', 'rankbix-seo-nav-icon' ),
            'rankbix-seo-bulk'         => RankBixSEO_Icons::get( 'bulk', 'rankbix-seo-nav-icon' ),
            'rankbix-seo-duplicate'    => RankBixSEO_Icons::get( 'copy', 'rankbix-seo-nav-icon' ),
            'rankbix-seo-import'       => RankBixSEO_Icons::get( 'import', 'rankbix-seo-nav-icon' ),
        ];
        $nav_labels += [
            'rankbix-seo-redirections' => __( 'Redirections', 'rankbix-seo' ),
            'rankbix-seo-sitemap'      => __( 'Sitemap', 'rankbix-seo' ),
            'rankbix-seo-bulk'         => __( 'Bulk SEO', 'rankbix-seo' ),
            'rankbix-seo-duplicate'    => __( 'Duplicate Page', 'rankbix-seo' ),
            'rankbix-seo-import'       => __( 'Import SEO', 'rankbix-seo' ),
        ];

        echo '<div class="wrap"><div class="rankbix-seo-wrap">';
        echo '<div class="rankbix-seo-header">';
        echo '<div class="rankbix-seo-header-brand">';
        echo '<div class="rankbix-seo-header-logo"><img width="32" height="32" src="' . esc_url( $logo_svg ) . '" alt="Rank Bix SEO"> </div>';
        echo '<h1>' . apply_filters( 'rankbix_seo_brand_name', 'Rank Bix <span class="rbs-blue">SEO</span>' ) . '</h1>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<span class="rankbix-seo-badge">v' . esc_html( RANKBIX_SEO_VERSION ) . '</span>';
        echo '</div>';
        echo '<span class="rankbix-seo-header-note">' . esc_html__( 'Lightweight SEO', 'rankbix-seo' ) . ' &mdash; ' . esc_html__( 'No bloat', 'rankbix-seo' ) . '</span>';
        echo '</div>';

        echo '<div class="rankbix-seo-nav">';
        foreach ( $nav_labels as $slug => $label ) {
            $cls = ( $slug === $active ) ? ' active' : '';
            echo '<a href="' . esc_url( admin_url( "admin.php?page=$slug" ) ) . '" class="' . esc_attr( $cls ) . '">';
            echo $nav_icons[ $slug ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded SVG strings from plugin's own icon library
            echo esc_html( $label );
            echo '</a>';
        }
        echo '</div>';

        if ( $title !== '' ) {
            echo '<div class="rankbix-seo-page-intro">';
            echo '<h2>' . esc_html( $title ) . '</h2>';
            if ( $description !== '' ) {
                echo '<p>' . esc_html( $description ) . '</p>';
            }
            echo '</div>';
        }
    }

    public static function footer(): void {
        echo '</div></div>';
    }

    
    public function ajax_reset_settings(): void {
        check_ajax_referer( 'rankbix_seo_danger', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', 'rankbix-seo' ) ] );
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'rankbix\_seo\_%' OR option_name LIKE 'rankbix\_pro\_%'" );
        wp_cache_flush();
        wp_send_json_success( [ 'message' => __( 'All plugin settings have been reset.', 'rankbix-seo' ) ] );
    }

    public function ajax_delete_all_data(): void {
        check_ajax_referer( 'rankbix_seo_danger', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', 'rankbix-seo' ) ] );
        }
        global $wpdb;

        // Delete all plugin options
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'rankbix\_seo\_%' OR option_name LIKE 'rankbix\_pro\_%'" );

        // Delete all post meta
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\_rankbix\_seo\_%' OR meta_key LIKE '\_rankbix\_pro\_%' OR meta_key LIKE '\_rankbix\_tpl\_%'" );

        // Delete all schema template posts
        $schema_posts = get_posts( [ 'post_type' => 'rankbix_schema_tpl', 'numberposts' => -1, 'post_status' => 'any', 'fields' => 'ids' ] );
        foreach ( $schema_posts as $post_id ) {
            wp_delete_post( $post_id, true );
        }

        // Drop custom tables
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rankbix_seo_redirects" );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rankbix_seo_404_log" );

        // Delete llms.txt if present
        $llms = ABSPATH . 'llms.txt';
        if ( file_exists( $llms ) ) {
            wp_delete_file( $llms );
        }

        wp_cache_flush();
        wp_send_json_success( [ 'message' => __( 'All plugin data has been permanently deleted.', 'rankbix-seo' ) ] );
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public function render_dashboard(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        self::header( 'rankbix-seo', __( 'Dashboard', 'rankbix-seo' ), __( 'Site-wide SEO overview, module status, and quick actions.', 'rankbix-seo' ) );

        $posts      = wp_count_posts( 'post' );
        $pages      = wp_count_posts( 'page' );
        $redirects  = $this->get_redirects();
        $active_r   = count( array_filter( $redirects, function( $r ) { return isset( $r->enabled ) ? $r->enabled : false; } ) );
        $errors_404 = get_option( 'rankbix_seo_404_monitor_enabled', 1 ) ? RankBixSEO_404Monitor::get_count() : null;
        $broken_lnk = get_option( 'rankbix_seo_broken_links_enabled', 0 ) ? count( RankBixSEO_BrokenLinks::get_results() ) : null;
        $alerts     = $this->get_seo_alerts();
        ?>

        <!-- Stats strip -->
        <div class="rbs-dash-stats">
            <div class="rbs-dash-stat rbs-dash-stat--blue">
                <div class="rbs-dash-stat-icon"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'seo', 'rbs-dash-stat-svg' ) ); ?></div>
                <div class="rbs-dash-stat-num"><?php echo (int) ( $posts->publish ?? 0 ); ?></div>
                <div class="rbs-dash-stat-lbl"><?php esc_html_e( 'Posts', 'rankbix-seo' ); ?></div>
            </div>
            <div class="rbs-dash-stat rbs-dash-stat--indigo">
                <div class="rbs-dash-stat-icon"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'copy', 'rbs-dash-stat-svg' ) ); ?></div>
                <div class="rbs-dash-stat-num"><?php echo (int) ( $pages->publish ?? 0 ); ?></div>
                <div class="rbs-dash-stat-lbl"><?php esc_html_e( 'Pages', 'rankbix-seo' ); ?></div>
            </div>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-redirections' ) ); ?>" class="rbs-dash-stat rbs-dash-stat--green rbs-dash-stat--link">
                <div class="rbs-dash-stat-icon"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'redirections', 'rbs-dash-stat-svg' ) ); ?></div>
                <div class="rbs-dash-stat-num"><?php echo (int) $active_r; ?></div>
                <div class="rbs-dash-stat-lbl"><?php esc_html_e( 'Redirects', 'rankbix-seo' ); ?></div>
            </a>
            <?php if ( $errors_404 !== null ) : ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-404' ) ); ?>" class="rbs-dash-stat rbs-dash-stat--link <?php echo $errors_404 > 0 ? 'rbs-dash-stat--warn' : 'rbs-dash-stat--ok'; ?>">
                <div class="rbs-dash-stat-icon"><?php echo wp_kses_post( RankBixSEO_Icons::get( '404', 'rbs-dash-stat-svg' ) ); ?></div>
                <div class="rbs-dash-stat-num"><?php echo (int) $errors_404; ?></div>
                <div class="rbs-dash-stat-lbl"><?php esc_html_e( '404 Errors', 'rankbix-seo' ); ?></div>
            </a>
            <?php endif; ?>
            <?php if ( $broken_lnk !== null ) : ?>
            <div class="rbs-dash-stat <?php echo $broken_lnk > 0 ? 'rbs-dash-stat--warn' : 'rbs-dash-stat--ok'; ?>">
                <div class="rbs-dash-stat-icon"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'keywords', 'rbs-dash-stat-svg' ) ); ?></div>
                <div class="rbs-dash-stat-num"><?php echo (int) $broken_lnk; ?></div>
                <div class="rbs-dash-stat-lbl"><?php esc_html_e( 'Broken Links', 'rankbix-seo' ); ?></div>
            </div>
            <?php endif; ?>
            <?php do_action( 'rankbix_seo_dashboard_extra_stats' ); ?>
        </div>

        <?php do_action( 'rankbix_seo_dashboard_top_widgets' ); ?>

        <?php if ( ! empty( $alerts ) ) : ?>
        <div class="rbs-dash-alerts rankbix-seo-card">
            <div class="rbs-dash-alerts-header">
                <?php echo wp_kses_post( RankBixSEO_Icons::get( 'cross', 'rbs-dash-alerts-svg' ) ); ?>
                <strong class="rbs-dash-alerts-title">
                    <?php
                    $rbs_alert_count = count( $alerts );
                    /* translators: %d: number of SEO issues found */
                    printf( esc_html( _n( '%d SEO Issue Found', '%d SEO Issues Found', $rbs_alert_count, 'rankbix-seo' ) ), $rbs_alert_count ); ?>
                </strong>
            </div>
            <ul class="rbs-dash-alerts-list">
                <?php foreach ( $alerts as $alert ) : ?>
                <li>
                    <a href="<?php echo esc_url( $alert['href'] ); ?>"><?php echo esc_html( $alert['label'] ); ?></a>
                    <span class="rbs-dash-alerts-tip"><?php echo esc_html( $alert['tip'] ); ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php
        $dismissed       = get_option( 'rankbix_seo_onboarding_dismissed', 0 );
        $home_title_set  = (bool) trim( (string) get_option( 'rankbix_seo_home_title', '' ) );
        $sitemap_enabled = (bool) get_option( 'rankbix_seo_sitemap_enabled', 1 );
        $indexnow_on     = (bool) get_option( 'rankbix_seo_indexnow_enabled', 1 );
        $steps_done      = $home_title_set && $sitemap_enabled && $indexnow_on;
        if ( ! $dismissed && ! $steps_done ) :
        ?>
        <div class="rankbix-seo-card rankbix-seo-onboarding" id="rankbix-seo-onboarding-card">
            <div class="rbs-onboard-header">
                <h3><?php esc_html_e( 'Getting Started', 'rankbix-seo' ); ?></h3>
                <button type="button" id="rankbix-seo-dismiss-onboarding" class="rbs-onboard-dismiss">
                    <?php esc_html_e( 'Dismiss', 'rankbix-seo' ); ?>
                </button>
            </div>
            <p class="rbs-onboard-desc"><?php esc_html_e( 'Complete these steps to get the most from Rank Bix SEO.', 'rankbix-seo' ); ?></p>
            <ul class="rankbix-seo-checklist">
                <li class="<?php echo $home_title_set ? 'done' : ''; ?>">
                    <?php echo wp_kses_post( RankBixSEO_Icons::get( $home_title_set ? 'check' : 'cross', 'rankbix-seo-check-icon' ) ); ?>
                    <?php if ( $home_title_set ) : ?>
                        <span><?php esc_html_e( 'Homepage SEO title set', 'rankbix-seo' ); ?></span>
                    <?php else : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-settings' ) ); ?>">
                            <?php esc_html_e( 'Set your homepage SEO title', 'rankbix-seo' ); ?>
                        </a>
                    <?php endif; ?>
                </li>
                <li class="<?php echo $sitemap_enabled ? 'done' : ''; ?>">
                    <?php echo wp_kses_post( RankBixSEO_Icons::get( $sitemap_enabled ? 'check' : 'cross', 'rankbix-seo-check-icon' ) ); ?>
                    <?php if ( $sitemap_enabled ) : ?>
                        <span><?php esc_html_e( 'XML Sitemap enabled', 'rankbix-seo' ); ?></span>
                    <?php else : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-settings#sitemap' ) ); ?>">
                            <?php esc_html_e( 'Enable the XML Sitemap', 'rankbix-seo' ); ?>
                        </a>
                    <?php endif; ?>
                </li>
                <li class="<?php echo $indexnow_on ? 'done' : ''; ?>">
                    <?php echo wp_kses_post( RankBixSEO_Icons::get( $indexnow_on ? 'check' : 'cross', 'rankbix-seo-check-icon' ) ); ?>
                    <?php if ( $indexnow_on ) : ?>
                        <span><?php esc_html_e( 'IndexNow enabled', 'rankbix-seo' ); ?></span>
                    <?php else : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-settings#tools' ) ); ?>">
                            <?php esc_html_e( 'Enable IndexNow for instant search engine pings', 'rankbix-seo' ); ?>
                        </a>
                    <?php endif; ?>
                </li>
            </ul>
            <script>
            document.getElementById('rankbix-seo-dismiss-onboarding').addEventListener('click', function() {
                var fd = new FormData();
                fd.append('action', 'rankbix_seo_dismiss_onboarding');
                fd.append('nonce', <?php echo wp_json_encode( wp_create_nonce( 'rankbix_seo_dismiss_onboarding' ) ); ?>);
                fetch(ajaxurl, { method: 'POST', body: fd });
                document.getElementById('rankbix-seo-onboarding-card').style.display = 'none';
            });
            </script>
        </div>
        <?php endif; ?>

        <!-- Main content: modules left, actions + info right -->
        <div class="rbs-dash-main">
            <div class="rankbix-seo-card rbs-dash-modules-card">
                <h3><?php esc_html_e( 'Module Status', 'rankbix-seo' ); ?></h3>
                <?php
                $modules = [
                    [ __( 'Meta Title & Description', 'rankbix-seo' ), true,                                                           'seo'          ],
                    [ __( 'Open Graph & Twitter Cards', 'rankbix-seo' ), true,                                                         'social'       ],
                    [ __( 'XML Sitemap', 'rankbix-seo' ),                   (bool) get_option( 'rankbix_seo_sitemap_enabled', 1 ),      'sitemap-nav'  ],
                    [ __( 'Schema / JSON-LD', 'rankbix-seo' ),              true,                                                      'schema'       ],
                    [ __( 'Image SEO', 'rankbix-seo' ),                     true,                                                      'readability'  ],
                    [ __( 'Keyword Analysis', 'rankbix-seo' ),              (bool) get_option( 'rankbix_seo_keyword_analysis', 1 ),     'keywords'     ],
                    [ __( 'Breadcrumbs', 'rankbix-seo' ),                   true,                                                      'seo'          ],
                    [ __( 'Duplicate Page', 'rankbix-seo' ),                (bool) get_option( 'rankbix_seo_duplicate_enabled', 1 ),   'copy'         ],
                    [ __( 'Redirections', 'rankbix-seo' ),                  count( $redirects ) > 0,                                   'redirections' ],
                    [ __( 'Bulk SEO Editor', 'rankbix-seo' ),               true,                                                      'bulk'         ],
                    [ __( 'IndexNow', 'rankbix-seo' ),                      (bool) get_option( 'rankbix_seo_indexnow_enabled', 1 ),    'seo'          ],
                    [ __( 'LLMs.txt', 'rankbix-seo' ),                      (bool) get_option( 'rankbix_seo_llmstxt_enabled', 1 ),     'schema'       ],
                    [ __( '404 Monitor', 'rankbix-seo' ),                   (bool) get_option( 'rankbix_seo_404_monitor_enabled', 1 ), 'redirections' ],
                    [ __( 'Broken Link Checker', 'rankbix-seo' ),           (bool) get_option( 'rankbix_seo_broken_links_enabled', 0 ),'keywords'     ],
                ];
                $modules = apply_filters( 'rankbix_seo_dashboard_modules', $modules );
                ?>
                <div class="rbs-modules-grid">
                    <?php foreach ( $modules as [ $name, $on, $icon ] ) : ?>
                    <div class="rbs-module-item">
                        <span class="rbs-module-name">
                            <?php echo wp_kses_post( RankBixSEO_Icons::get( $icon, 'rankbix-seo-module-icon' ) ); ?>
                            <?php echo esc_html( $name ); ?>
                        </span>
                        <span class="rbs-module-badge <?php echo $on ? 'rbs-module-badge--on' : 'rbs-module-badge--off'; ?>">
                            <?php echo $on ? esc_html__( 'On', 'rankbix-seo' ) : esc_html__( 'Off', 'rankbix-seo' ); ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="rbs-dash-right">
                <div class="rankbix-seo-card">
                    <h3><?php esc_html_e( 'Quick Actions', 'rankbix-seo' ); ?></h3>
                    <div class="rankbix-seo-colstack">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-settings#general' ) ); ?>" class="rankbix-seo-action-btn primary">
                            <?php echo wp_kses_post( RankBixSEO_Icons::get( 'settings' ) ); ?>
                            <?php esc_html_e( 'Open Settings', 'rankbix-seo' ); ?>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-redirections' ) ); ?>" class="rankbix-seo-action-btn primary">
                            <?php echo wp_kses_post( RankBixSEO_Icons::get( 'redirections' ) ); ?>
                            <?php esc_html_e( 'Manage Redirections', 'rankbix-seo' ); ?>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-bulk' ) ); ?>" class="rankbix-seo-action-btn">
                            <?php echo wp_kses_post( RankBixSEO_Icons::get( 'bulk' ) ); ?>
                            <?php esc_html_e( 'Bulk SEO Editor', 'rankbix-seo' ); ?>
                        </a>
                        <?php if ( get_option( 'rankbix_seo_sitemap_enabled', 1 ) ) : ?>
                        <a href="<?php echo esc_url( home_url( '/sitemap_index.xml' ) ); ?>" target="_blank" class="rankbix-seo-action-btn success">
                            <?php echo wp_kses_post( RankBixSEO_Icons::get( 'sitemap-nav' ) ); ?>
                            <?php esc_html_e( 'View Sitemap', 'rankbix-seo' ); ?>
                        </a>
                        <?php endif; ?>
                        <?php if ( get_option( 'rankbix_seo_404_enabled', 1 ) ) : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-404' ) ); ?>" class="rankbix-seo-action-btn">
                            <?php echo wp_kses_post( RankBixSEO_Icons::get( '404' ) ); ?>
                            <?php esc_html_e( '404 Monitor', 'rankbix-seo' ); ?>
                        </a>
                        <?php endif; ?>
                        <?php do_action( 'rankbix_seo_quick_actions' ); ?>
                    </div>
                </div>

                <div class="rankbix-seo-card rbs-site-info-card">
                    <h3><?php esc_html_e( 'Site Info', 'rankbix-seo' ); ?></h3>
                    <dl class="rbs-site-info">
                        <?php foreach ( [
                            __( 'Version', 'rankbix-seo' )   => RANKBIX_SEO_VERSION,
                            __( 'License', 'rankbix-seo' )   => 'GPL-2.0 (Free Forever)',
                            __( 'Site URL', 'rankbix-seo' )  => home_url( '/' ),
                            __( 'WordPress', 'rankbix-seo' ) => get_bloginfo( 'version' ),
                            __( 'PHP', 'rankbix-seo' )       => PHP_VERSION,
                        ] as $k => $v ) : ?>
                        <div class="rbs-site-info-row">
                            <dt><?php echo esc_html( $k ); ?></dt>
                            <dd><?php echo esc_html( $v ); ?></dd>
                        </div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </div>
        </div>

        <?php do_action( 'rankbix_seo_dashboard_widgets' ); ?>
        <?php self::footer();
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped


    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public function render_settings_page(): void {
        if (!current_user_can('manage_options')) return;
        self::header( 'rankbix-seo-settings', __( 'Settings', 'rankbix-seo' ), __( 'Configure homepage SEO, social sharing, XML sitemap, advanced options, and AI API keys.', 'rankbix-seo' ) );
        ?>
        <div class="rankbix-seo-tabs">
            <button data-tab="general" class="rankbix-seo-tab active" onclick="rmsTab('general',this)"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'general', 'rankbix-seo-tab-icon' ) ); ?><span>General</span></button>
            <button data-tab="social" class="rankbix-seo-tab" onclick="rmsTab('social',this)"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'social-settings', 'rankbix-seo-tab-icon' ) ); ?><span>Social</span></button>
            <button data-tab="sitemap" class="rankbix-seo-tab" onclick="rmsTab('sitemap',this)"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'sitemap', 'rankbix-seo-tab-icon' ) ); ?><span>Sitemap</span></button>
            <button data-tab="advanced" class="rankbix-seo-tab" onclick="rmsTab('advanced',this)"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'advanced-settings', 'rankbix-seo-tab-icon' ) ); ?><span>Advanced</span></button>
            <button data-tab="local" class="rankbix-seo-tab" onclick="rmsTab('local',this)"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'local', 'rankbix-seo-tab-icon' ) ); ?><span>Local Business</span></button>
            <button data-tab="tools" class="rankbix-seo-tab" onclick="rmsTab('tools',this)"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'settings', 'rankbix-seo-tab-icon' ) ); ?><span>Tools</span></button>
            <?php do_action( 'rankbix_seo_settings_tab_buttons' ); ?>
        </div>
        <form method="post" action="options.php">
            <?php settings_fields('rankbix_seo_group'); ?>

            <div id="tab-general" class="rankbix-seo-panel active">
                <div class="rankbix-seo-card">
                    <h3>Homepage SEO</h3>
                    <div class="rankbix-seo-row2">
                        <div class="rankbix-seo-field"><label>Homepage Title</label>
                            <input type="text" name="rankbix_seo_home_title" value="<?php echo esc_attr(get_option('rankbix_seo_home_title')); ?>" placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>">
                        </div>
                        <div class="rankbix-seo-field"><label>Title Separator</label>
                            <input type="text" name="rankbix_seo_separator" value="<?php echo esc_attr(get_option('rankbix_seo_separator','–')); ?>" class="rankbix-seo-input-small">
                            <div class="desc">Post Title – Site Name</div>
                        </div>
                    </div>
                    <div class="rankbix-seo-field"><label>Homepage Meta Description</label>
                        <textarea name="rankbix_seo_home_description"><?php echo esc_textarea(get_option('rankbix_seo_home_description')); ?></textarea>
                    </div>
                    <div class="rbs-serp-preview-wrap">
                        <p class="rbs-serp-label"><?php esc_html_e( 'Google Preview', 'rankbix-seo' ); ?></p>
                        <div class="rbs-serp-preview">
                            <div class="rbs-serp-url-bar"><?php echo esc_html( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ); ?></div>
                            <div class="rbs-serp-title" id="rbs-serp-title"></div>
                            <div class="rbs-serp-desc" id="rbs-serp-desc"></div>
                        </div>
                    </div>
                    <script>
                    (function () {
                        var blogName   = <?php echo wp_json_encode( get_bloginfo( 'name' ) ); ?>;
                        var noDescText = <?php echo wp_json_encode( __( 'No meta description set.', 'rankbix-seo' ) ); ?>;
                        var titleEl    = document.getElementById( 'rbs-serp-title' );
                        var descEl     = document.getElementById( 'rbs-serp-desc' );
                        function update() {
                            var titleIn = document.querySelector( 'input[name="rankbix_seo_home_title"]' );
                            var descIn  = document.querySelector( 'textarea[name="rankbix_seo_home_description"]' );
                            var t = ( titleIn && titleIn.value.trim() ) ? titleIn.value.trim() : blogName;
                            var d = descIn ? descIn.value.trim() : '';
                            titleEl.textContent = t.length > 60 ? t.substring( 0, 57 ) + '…' : t;
                            titleEl.className   = 'rbs-serp-title' + ( t.length > 60 ? ' rbs-serp-title--long' : '' );
                            descEl.textContent  = d.length > 160 ? d.substring( 0, 157 ) + '…' : ( d || noDescText );
                            descEl.className    = 'rbs-serp-desc' + ( !d ? ' rbs-serp-desc--empty' : '' );
                        }
                        document.addEventListener( 'DOMContentLoaded', function () {
                            var titleIn = document.querySelector( 'input[name="rankbix_seo_home_title"]' );
                            var descIn  = document.querySelector( 'textarea[name="rankbix_seo_home_description"]' );
                            if ( titleIn ) titleIn.addEventListener( 'input', update );
                            if ( descIn )  descIn.addEventListener( 'input', update );
                            update();
                        } );
                    }());
                    </script>
                </div>
                <div class="rankbix-seo-card">
                    <h3>Content Analysis</h3>
                    <div class="rankbix-seo-field"><label><input type="hidden" name="rankbix_seo_keyword_analysis" value="0"><input type="checkbox" name="rankbix_seo_keyword_analysis" value="1" <?php checked(get_option('rankbix_seo_keyword_analysis',1),'1'); ?>> Enable focus keyword analysis in post editor</label></div>
                    <div class="rankbix-seo-field"><label>Breadcrumb Separator</label>
                        <input type="text" name="rankbix_seo_breadcrumb_sep" value="<?php echo esc_attr(get_option('rankbix_seo_breadcrumb_sep',' › ')); ?>" class="rankbix-seo-input-small">
                        <div class="desc">Theme: <code>&lt;?php rankbix_seo_breadcrumbs(); ?&gt;</code> &nbsp;|&nbsp; Shortcode: <code>[rankbix_seo_breadcrumbs]</code></div>
                    </div>
                </div>
                <div class="rankbix-seo-card">
                    <h3>Title &amp; Description Templates</h3>
                    <p class="rankbix-seo-note">Set default title templates per post type. Used when a post has no custom SEO title set.
                    Available variables: <code class="rankbix-seo-codevar">%post_title%</code>
                    <code class="rankbix-seo-codevar">%site_name%</code>
                    <code class="rankbix-seo-codevar">%sep%</code>
                    <code class="rankbix-seo-codevar">%category%</code>
                    <code class="rankbix-seo-codevar">%author%</code>
                    <code class="rankbix-seo-codevar">%year%</code>
                    <code class="rankbix-seo-codevar">%excerpt%</code>
                    <code class="rankbix-seo-codevar">%term_title%</code>
                    </p>
                    <div class="rankbix-seo-grid-2">
                    <?php
                    $tpl_types = get_post_types(['public'=>true,'_builtin'=>false],'objects') + ['post'=>get_post_type_object('post'),'page'=>get_post_type_object('page')];
                    unset($tpl_types['attachment']);
                    foreach ($tpl_types as $pt_name => $pt_obj):
                        $opt = 'rankbix_seo_tpl_' . $pt_name;
                    ?>
                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-field-label-strong"><?php echo esc_html($pt_obj->labels->singular_name); ?></label>
                        <input type="text" name="<?php echo esc_attr($opt); ?>"
                               value="<?php echo esc_attr(get_option($opt,'')); ?>"
                               placeholder="<?php echo esc_attr('%post_title% %sep% %site_name%'); ?>"
                               >
                    </div>
                    <?php endforeach; ?>
                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-field-label-strong">Taxonomy Archives</label>
                        <input type="text" name="rankbix_seo_tpl_taxonomy"
                               value="<?php echo esc_attr(get_option('rankbix_seo_tpl_taxonomy','')); ?>"
                               placeholder="%term_title% %sep% %site_name%">
                    </div>
                    </div>
                </div>
            </div>

            <div id="tab-social" class="rankbix-seo-panel">
                <div class="rankbix-seo-card">
                    <h3>Open Graph &amp; Twitter Cards</h3>
                    <div class="rankbix-seo-field"><label>Default OG / Social Image</label>
                        <div class="rankbix-seo-flex-wrap">
                            <?php
                            $default_opt = get_option( 'rankbix_seo_og_default_image' );
                            $default_url = '';
                            if ( $default_opt ) {
                                if ( is_numeric( $default_opt ) ) {
                                    $default_url = wp_get_attachment_image_url( (int) $default_opt, 'large' );
                                } else {
                                    $default_url = esc_url( $default_opt );
                                }
                            }
                            ?>
                            <input type="hidden" id="rankbix_seo_og_image" name="rankbix_seo_og_default_image" value="<?php echo esc_attr( $default_opt ); ?>">
                            <div id="rankbix_seo_og_preview" class="rankbix-seo-flex">
                                <?php if ( $default_url ): ?>
                                    <img id="rankbix_seo_og_preview_img" src="<?php echo esc_url( $default_url ); ?>" class="rankbix-seo-img-preview">
                                <?php else: ?>
                                    <span id="rankbix_seo_og_preview_placeholder" class="desc">No default image set</span>
                                <?php endif; ?>
                            </div>
                            <div class="rankbix-seo-flex">
                                <button type="button" class="button" onclick="rmsMedia()">Choose Image</button>
                                <button type="button" class="button" onclick="rmsRemoveDefaultOg()">Remove</button>
                            </div>
                        </div>
                        <div class="desc">Fallback when no featured/content image found. Recommended: 1200×630px.</div>
                    </div>
                    <div class="rankbix-seo-field"><label>Twitter Card Type</label>
                        <select name="rankbix_seo_twitter_card">
                            <option value="summary_large_image" <?php selected(get_option('rankbix_seo_twitter_card'),'summary_large_image'); ?>>Summary Large Image</option>
                            <option value="summary" <?php selected(get_option('rankbix_seo_twitter_card'),'summary'); ?>>Summary</option>
                        </select>
                    </div>
                    <div class="rankbix-seo-tip"><strong>Image priority:</strong> Custom OG per post → Featured image → 1st content image → Default image above</div>
                </div>
            </div>

            <div id="tab-sitemap" class="rankbix-seo-panel">
                <div class="rankbix-seo-card">
                    <h3><?php esc_html_e( 'Sitemap Settings', 'rankbix-seo' ); ?></h3>
                    <div class="rankbix-seo-field">
                        <label><input type="hidden" name="rankbix_seo_sitemap_enabled" value="0"><input type="checkbox" name="rankbix_seo_sitemap_enabled" value="1" <?php checked( get_option('rankbix_seo_sitemap_enabled',1), '1' ); ?>>
                        <?php esc_html_e( 'Enable Sitemap', 'rankbix-seo' ); ?></label>
                    </div>
                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-field-label-strong"><?php esc_html_e( 'Sitemap Format', 'rankbix-seo' ); ?></label>
                        <?php $fmt = get_option('rankbix_seo_sitemap_format','xml'); ?>
                        <label class="rankbix-seo-label-block">
                            <input type="radio" name="rankbix_seo_sitemap_format" value="xml" <?php checked($fmt,'xml'); ?>>
                            <?php esc_html_e( 'XML only — machine-readable, submit to Google/Bing', 'rankbix-seo' ); ?>
                        </label>
                        <label class="rankbix-seo-label-block">
                            <input type="radio" name="rankbix_seo_sitemap_format" value="html" <?php checked($fmt,'html'); ?>>
                            <?php esc_html_e( 'HTML only — human-friendly page listing', 'rankbix-seo' ); ?>
                        </label>
                        <label class="rankbix-seo-label-block">
                            <input type="radio" name="rankbix_seo_sitemap_format" value="both" <?php checked($fmt,'both'); ?>>
                            <?php esc_html_e( 'Both — XML for search engines + HTML for visitors', 'rankbix-seo' ); ?>
                        </label>
                    </div>
                    <div class="rankbix-seo-field rankbix-seo-flex-wrap">
                        <?php if ( $fmt !== 'html' ) : ?>
                        <a href="<?php echo esc_url(home_url('/sitemap_index.xml')); ?>" target="_blank" class="button button-secondary"><?php esc_html_e( 'View XML Sitemap →', 'rankbix-seo' ); ?></a>
                        <?php endif; ?>
                        <?php if ( $fmt !== 'xml' ) : ?>
                        <a href="<?php echo esc_url(home_url('/html-sitemap/')); ?>" target="_blank" class="button button-secondary"><?php esc_html_e( 'View HTML Sitemap →', 'rankbix-seo' ); ?></a>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(home_url('/news-sitemap.xml')); ?>" target="_blank" class="button button-secondary"><?php esc_html_e( 'View News Sitemap →', 'rankbix-seo' ); ?></a>
                    </div>
                    <?php if ( $fmt !== 'xml' ) : ?>
                    <div class="rankbix-seo-tip rankbix-seo-mt-10">
                        <strong><?php esc_html_e( 'Shortcode:', 'rankbix-seo' ); ?></strong>
                        <code>[rankbix_seo_sitemap]</code> — <?php esc_html_e( 'paste into any page to show the HTML sitemap there.', 'rankbix-seo' ); ?><br>
                        <?php esc_html_e( 'Options:', 'rankbix-seo' ); ?>
                        <code>[rankbix_seo_sitemap show_tags="0" columns="3" orderby="date"]</code>
                    </div>
                    <?php endif; ?>
                    <div class="desc rankbix-seo-mt-10">
                        <label><input type="hidden" name="rankbix_seo_sitemap_autoping" value="0"><input type="checkbox" name="rankbix_seo_sitemap_autoping" value="1" <?php checked( get_option( 'rankbix_seo_sitemap_autoping', 1 ), '1' ); ?>> <?php esc_html_e( 'Auto-pings Google & Bing on publish.', 'rankbix-seo' ); ?></label><br>
                        <?php if ( $fmt !== 'html' ) : ?>
                        XML: <code><?php echo esc_url( home_url('/sitemap_index.xml') ); ?></code><br>
                        <?php endif; ?>
                        <?php if ( $fmt !== 'xml' ) : ?>
                        HTML: <code><?php echo esc_url( home_url('/html-sitemap/') ); ?></code><br>
                        <?php endif; ?>
                        News: <code><?php echo esc_url( home_url('/news-sitemap.xml') ); ?></code>
                    </div>
                    <div class="rankbix-seo-tip rankbix-seo-mt-10">
                        <?php esc_html_e( 'If your sitemap is not working, save your permalink settings again to refresh rewrite rules.', 'rankbix-seo' ); ?>
                        <a href="<?php echo esc_url( admin_url( 'options-permalink.php' ) ); ?>"><?php esc_html_e( 'Permalink Settings →', 'rankbix-seo' ); ?></a>
                    </div>
                </div>
            </div>

            <div id="tab-advanced" class="rankbix-seo-panel">
                <div class="rankbix-seo-card">
                    <h3>Site Verification Tags</h3>
                    <p class="rankbix-seo-note">Paste your verification codes here to connect to webmaster tools. The meta tag will be output in your site &lt;head&gt; automatically.</p>
                    <div class="rankbix-seo-grid-2">
                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-inline-label">
                                <strong>Google Search Console</strong>
                            </label>
                            <input type="text" name="rankbix_seo_verify_google"
                                value="<?php echo esc_attr(get_option('rankbix_seo_verify_google','')); ?>"
                                placeholder="e.g. abc123def456..."
                                class="rankbix-seo-mono-input">
                            <div class="desc">Get from: <a href="https://search.google.com/search-console" target="_blank">Google Search Console</a> → Add property → HTML tag → copy only the content="..." value</div>
                        </div>
                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-inline-label">
                                <strong>Bing Webmaster Tools</strong>
                            </label>
                            <input type="text" name="rankbix_seo_verify_bing"
                                value="<?php echo esc_attr(get_option('rankbix_seo_verify_bing','')); ?>"
                                placeholder="e.g. ABC123..."
                                class="rankbix-seo-mono-input">
                            <div class="desc">Get from: <a href="https://www.bing.com/webmasters" target="_blank">Bing Webmaster</a> → Add site → XML or meta tag → copy content value</div>
                        </div>
                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-inline-label">
                                <strong>Pinterest</strong>
                            </label>
                            <input type="text" name="rankbix_seo_verify_pinterest"
                                value="<?php echo esc_attr(get_option('rankbix_seo_verify_pinterest','')); ?>"
                                placeholder="e.g. abc123..."
                                class="rankbix-seo-mono-input">
                            <div class="desc">Get from: <a href="https://www.pinterest.com/settings/claim" target="_blank">Pinterest Settings</a> → Claim website → HTML tag</div>
                        </div>
                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-inline-label">
                                <strong>Yandex Webmaster</strong>
                            </label>
                            <input type="text" name="rankbix_seo_verify_yandex"
                                value="<?php echo esc_attr(get_option('rankbix_seo_verify_yandex','')); ?>"
                                placeholder="e.g. abc123..."
                                class="rankbix-seo-mono-input">
                            <div class="desc">Get from: <a href="https://webmaster.yandex.com" target="_blank">Yandex Webmaster</a> → Add site → HTML meta tag</div>
                        </div>
                    </div>
                </div>
                <div class="rankbix-seo-card">
                    <h3>Robots &amp; Indexing</h3>
                    <div class="rankbix-seo-field">
                        <label><input type="hidden" name="rankbix_seo_noindex_search" value="0"><input type="checkbox" name="rankbix_seo_noindex_search" value="1" <?php checked(get_option('rankbix_seo_noindex_search',1),'1'); ?>> <?php esc_html_e( 'Noindex search result pages', 'rankbix-seo' ); ?></label>
                        <div class="desc"><?php esc_html_e( 'Adds a "noindex" meta tag to /?s= search result pages so Google does not index them. Recommended — search pages have no unique SEO value and waste crawl budget.', 'rankbix-seo' ); ?></div>
                    </div>
                    <div class="rankbix-seo-field">
                        <label><input type="hidden" name="rankbix_seo_noindex_archives" value="0"><input type="checkbox" name="rankbix_seo_noindex_archives" value="1" <?php checked(get_option('rankbix_seo_noindex_archives',1),'1'); ?>> <?php esc_html_e( 'Noindex date & author archives', 'rankbix-seo' ); ?></label>
                        <div class="desc"><?php esc_html_e( 'Adds a "noindex" meta tag to /2024/01/ date archives and /author/name/ pages. Recommended for most sites — these pages duplicate content found on your posts and categories.', 'rankbix-seo' ); ?></div>
                    </div>
                    <div class="rankbix-seo-field"><label>Custom robots.txt rules</label>
                        <textarea name="rankbix_seo_robots_extra" placeholder="User-agent: GPTBot&#10;Disallow: /"><?php echo esc_textarea(get_option('rankbix_seo_robots_extra')); ?></textarea>
                        <div class="desc">View: <a href="<?php echo esc_url(home_url('/robots.txt')); ?>" target="_blank">/robots.txt</a></div>
                    </div>
                </div>
                <div class="rankbix-seo-card">
                    <h3><?php esc_html_e( 'Admin Toolbar', 'rankbix-seo' ); ?></h3>
                    <div class="rankbix-seo-field">
                        <label><input type="hidden" name="rankbix_seo_toolbar_alerts_enabled" value="0"><input type="checkbox" name="rankbix_seo_toolbar_alerts_enabled" value="1" <?php checked( get_option( 'rankbix_seo_toolbar_alerts_enabled', 1 ), '1' ); ?>>
                        <?php esc_html_e( 'Show SEO alert badges in the admin toolbar', 'rankbix-seo' ); ?></label>
                        <div class="desc"><?php esc_html_e( 'Uncheck to hide the red alert badges (e.g. "No Home Title", "Sitemap Off") from the toolbar. The Rank Bix SEO menu itself is always visible.', 'rankbix-seo' ); ?></div>
                    </div>
                </div>
                <div class="rankbix-seo-card">
                    <h3>AI Meta Generator - API Keys</h3>
                    <p class="rankbix-seo-note">Add one or more API keys. The post editor will only show providers that have a key set.</p>

                    <div class="rankbix-seo-grid-2">

                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-inline-label">
                                <strong>Claude</strong>
                                <span class="rankbix-seo-badge-sm rankbix-seo-badge-anthropic">Anthropic</span>
                                <span class="rankbix-seo-tag-muted">Paid</span>
                            </label>
                            <input type="password" name="rankbix_seo_anthropic_key"
                                   value="<?php echo esc_attr(get_option('rankbix_seo_anthropic_key','')); ?>"
                                   placeholder="sk-ant-api03-..."
                                   class="rankbix-seo-mono-input">
                            <div class="desc">Get key: <a href="https://console.anthropic.com/settings/keys" target="_blank">console.anthropic.com</a> · Haiku &amp; Sonnet</div>
                        </div>

                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-inline-label">
                                <strong>ChatGPT</strong>
                                <span class="rankbix-seo-badge-sm rankbix-seo-badge-openai">OpenAI</span>
                                <span class="rankbix-seo-tag-muted">Paid</span>
                            </label>
                            <input type="password" name="rankbix_seo_openai_key"
                                   value="<?php echo esc_attr(get_option('rankbix_seo_openai_key','')); ?>"
                                   placeholder="sk-proj-..."
                                   class="rankbix-seo-mono-input">
                            <div class="desc">Get key: <a href="https://platform.openai.com/api-keys" target="_blank">platform.openai.com</a> · GPT-4o Mini &amp; GPT-4o</div>
                        </div>

                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-inline-label">
                                <strong>Google Gemini</strong>
                                <span class="rankbix-seo-badge-sm rankbix-seo-badge-google">Google</span>
                                <span class="rankbix-seo-tag-free">FREE</span>
                            </label>
                            <input type="password" name="rankbix_seo_gemini_key"
                                   value="<?php echo esc_attr(get_option('rankbix_seo_gemini_key','')); ?>"
                                   placeholder="AIzaSy..."
                                   class="rankbix-seo-mono-input">
                            <div class="desc">Get key: <a href="https://aistudio.google.com/app/apikey" target="_blank">aistudio.google.com</a> · Flash &amp; Pro · No credit card</div>
                        </div>

                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-inline-label">
                                <strong>Groq</strong>
                                <span class="rankbix-seo-badge-sm rankbix-seo-badge-groq">Groq</span>
                                <span class="rankbix-seo-tag-free">FREE fastest</span>
                            </label>
                            <input type="password" name="rankbix_seo_groq_key"
                                   value="<?php echo esc_attr(get_option('rankbix_seo_groq_key','')); ?>"
                                   placeholder="gsk_..."
                                   class="rankbix-seo-mono-input">
                            <div class="desc">Get key: <a href="https://console.groq.com/keys" target="_blank">console.groq.com</a> · Llama 3 8B &amp; 70B · No credit card</div>
                        </div>

                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-inline-label">
                                <strong>Cohere</strong>
                                <span class="rankbix-seo-badge-sm rankbix-seo-badge-cohere">Cohere</span>
                                <span class="rankbix-seo-tag-free">FREE tier</span>
                            </label>
                            <input type="password" name="rankbix_seo_cohere_key"
                                   value="<?php echo esc_attr(get_option('rankbix_seo_cohere_key','')); ?>"
                                   placeholder="..."
                                   class="rankbix-seo-mono-input">
                            <div class="desc">Get key: <a href="https://dashboard.cohere.com/api-keys" target="_blank">dashboard.cohere.com</a> · Command R · 1000 req/month free</div>
                        </div>

                    </div>

                    <div class="rankbix-seo-tip--notice">
                        <?php esc_html_e( 'Only providers with a key set will appear in the post editor dropdown.', 'rankbix-seo' ); ?>
                        <?php esc_html_e( 'Keys are stored in your WordPress database (wp_options) using the same mechanism as all other plugin settings — protected by WordPress authentication. They are never exposed in HTML output or logs. For extra hardening, define them as PHP constants in wp-config.php and use a secrets manager.', 'rankbix-seo' ); ?>
                    </div>

                    <div class="rankbix-seo-ai-consent">
                        <label><input type="hidden" name="rankbix_seo_ai_send_content" value="0"><input type="checkbox" name="rankbix_seo_ai_send_content" value="1" <?php checked( get_option( 'rankbix_seo_ai_send_content', 1 ), '1' ); ?>>
                        <?php esc_html_e( 'Allow sending post content to AI providers for generation (post title is always sent).', 'rankbix-seo' ); ?></label>
                        <div class="desc"><?php esc_html_e( 'If disabled, only the post title will be sent to the provider when generating AI suggestions. This limits data sent to third parties.', 'rankbix-seo' ); ?></div>
                    </div>
                </div>

                <div class="rankbix-seo-card">
                    <h3>Preferred AI Models (site default)</h3>
                    <p class="rankbix-seo-note">Choose a site-wide preferred model for each provider. The post editor will default to these selections when available.</p>
                    <div class="rankbix-seo-grid-2">
                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-field-label-strong">OpenAI (recommended)</label>
                            <select name="rankbix_seo_ai_model_openai" class="rankbix-seo-select">
                                <option value="">(auto)</option>
                                <option value="gpt-4o-mini" <?php selected( get_option('rankbix_seo_ai_model_openai',''), 'gpt-4o-mini' ); ?>>gpt-4o-mini</option>
                                <option value="gpt-4o" <?php selected( get_option('rankbix_seo_ai_model_openai',''), 'gpt-4o' ); ?>>gpt-4o</option>
                            </select>
                            <div class="desc">If blank, the plugin will auto-detect available OpenAI models for your key.</div>
                        </div>

                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-field-label-strong">Anthropic / Claude</label>
                            <select name="rankbix_seo_ai_model_claude" class="rankbix-seo-select">
                                <option value="">(auto)</option>
                                <option value="claude-haiku-4-5" <?php selected( get_option('rankbix_seo_ai_model_claude',''), 'claude-haiku-4-5' ); ?>>claude-haiku-4-5</option>
                                <option value="claude-sonnet-4-5" <?php selected( get_option('rankbix_seo_ai_model_claude',''), 'claude-sonnet-4-5' ); ?>>claude-sonnet-4-5</option>
                            </select>
                            <div class="desc">Leave empty to use any available Anthropic model your key supports.</div>
                        </div>

                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-field-label-strong">Google Gemini</label>
                            <select name="rankbix_seo_ai_model_gemini" class="rankbix-seo-select">
                                <option value="">(auto)</option>
                                <option value="gemini-1.5-flash" <?php selected( get_option('rankbix_seo_ai_model_gemini',''), 'gemini-1.5-flash' ); ?>>gemini-1.5-flash</option>
                                <option value="gemini-1.5-pro" <?php selected( get_option('rankbix_seo_ai_model_gemini',''), 'gemini-1.5-pro' ); ?>>gemini-1.5-pro</option>
                            </select>
                            <div class="desc">Use (auto) if you're unsure — the plugin will suggest available Gemini models for your key.</div>
                        </div>

                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-field-label-strong">Groq (Llama3)</label>
                            <select name="rankbix_seo_ai_model_groq" class="rankbix-seo-select">
                                <option value="">(auto)</option>
                                <option value="llama3-8b-8192" <?php selected( get_option('rankbix_seo_ai_model_groq',''), 'llama3-8b-8192' ); ?>>llama3-8b-8192</option>
                                <option value="llama3-70b-8192" <?php selected( get_option('rankbix_seo_ai_model_groq',''), 'llama3-70b-8192' ); ?>>llama3-70b-8192</option>
                            </select>
                            <div class="desc">Select Groq model or leave blank to auto-detect.</div>
                        </div>

                        <div class="rankbix-seo-field">
                            <label class="rankbix-seo-field-label-strong">Cohere</label>
                            <select name="rankbix_seo_ai_model_cohere" class="rankbix-seo-select">
                                <option value="">(auto)</option>
                                <option value="command-r" <?php selected( get_option('rankbix_seo_ai_model_cohere',''), 'command-r' ); ?>>command-r</option>
                            </select>
                            <div class="desc">Leave blank to use any available Cohere model.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div id="tab-tools" class="rankbix-seo-panel">
                <?php
                $indexnow_on  = (bool) get_option( 'rankbix_seo_indexnow_enabled', 1 );
                $llmstxt_on   = (bool) get_option( 'rankbix_seo_llmstxt_enabled', 1 );
                $monitor_on   = (bool) get_option( 'rankbix_seo_404_monitor_enabled', 1 );
                $bl_on        = (bool) get_option( 'rankbix_seo_broken_links_enabled', 0 );
                $bl_count     = count( RankBixSEO_BrokenLinks::get_results() );
                $indexnow_obj = new RankBixSEO_IndexNow();
                $in_key       = $indexnow_obj->get_key();
                ?>

                <div class="rankbix-seo-card">
                    <div class="rankbix-seo-tools-header">
                        <h3><?php esc_html_e( 'IndexNow', 'rankbix-seo' ); ?></h3>
                        <span class="rankbix-seo-status-badge <?php echo $indexnow_on ? 'active' : 'inactive'; ?>">
                            <?php echo $indexnow_on ? esc_html__( 'Active', 'rankbix-seo' ) : esc_html__( 'Inactive', 'rankbix-seo' ); ?>
                        </span>
                    </div>
                    <p class="rankbix-seo-note"><?php esc_html_e( 'Instantly notify Bing, Yandex, and IndexNow-enabled search engines when you publish or update content. No API account required.', 'rankbix-seo' ); ?></p>
                    <div class="rankbix-seo-field">
                        <input type="hidden" name="rankbix_seo_indexnow_enabled" value="0">
                        <label><input type="checkbox" name="rankbix_seo_indexnow_enabled" value="1" <?php checked( $indexnow_on ); ?>>
                        <?php esc_html_e( 'Enable IndexNow pings on publish / update', 'rankbix-seo' ); ?></label>
                    </div>
                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-field-label-strong"><?php esc_html_e( 'Your IndexNow Key', 'rankbix-seo' ); ?></label>
                        <code style="user-select:all"><?php echo esc_html( $in_key ); ?></code>
                        <div class="desc"><?php esc_html_e( 'Key file served at:', 'rankbix-seo' ); ?> <a href="<?php echo esc_url( home_url( "/{$in_key}.txt" ) ); ?>" target="_blank">/<?php echo esc_html( $in_key ); ?>.txt</a></div>
                    </div>
                </div>

                <div class="rankbix-seo-card">
                    <div class="rankbix-seo-tools-header">
                        <h3><?php esc_html_e( 'LLMs.txt', 'rankbix-seo' ); ?></h3>
                        <span class="rankbix-seo-status-badge <?php echo $llmstxt_on ? 'active' : 'inactive'; ?>">
                            <?php echo $llmstxt_on ? esc_html__( 'Active', 'rankbix-seo' ) : esc_html__( 'Inactive', 'rankbix-seo' ); ?>
                        </span>
                    </div>
                    <p class="rankbix-seo-note"><?php esc_html_e( 'Serve a /llms.txt file to describe your site to AI systems, and optionally block common AI crawlers in robots.txt.', 'rankbix-seo' ); ?></p>
                    <div class="rankbix-seo-field">
                        <input type="hidden" name="rankbix_seo_llmstxt_enabled" value="0">
                        <label><input type="checkbox" name="rankbix_seo_llmstxt_enabled" value="1" <?php checked( $llmstxt_on ); ?>>
                        <?php esc_html_e( 'Serve /llms.txt', 'rankbix-seo' ); ?></label>
                        <div class="desc">
                            <a href="<?php echo esc_url( home_url('/llms.txt') ); ?>" target="_blank"><?php echo esc_html( home_url('/llms.txt') ); ?></a>
                            &nbsp;
                            <?php if ( file_exists( ABSPATH . 'llms.txt' ) ) : ?>
                                <span style="color:#1a7f37;font-weight:600;">&#10003; <?php esc_html_e( 'File exists', 'rankbix-seo' ); ?></span>
                            <?php else : ?>
                                <span style="color:#c0392b;font-weight:600;">&#10005; <?php esc_html_e( 'File not found — save settings to generate it', 'rankbix-seo' ); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-field-label-strong"><?php esc_html_e( 'LLMs.txt Content', 'rankbix-seo' ); ?></label>
                        <textarea name="rankbix_seo_llmstxt_content" rows="8" style="font-family:monospace;font-size:12px"><?php echo esc_textarea( get_option('rankbix_seo_llmstxt_content','') ); ?></textarea>
                        <div class="desc"><?php esc_html_e( 'Leave blank to use the auto-generated default. Use Markdown format.', 'rankbix-seo' ); ?></div>
                    </div>
                    <div class="rankbix-seo-field">
                        <input type="hidden" name="rankbix_seo_block_ai_crawlers" value="0">
                        <label><input type="checkbox" name="rankbix_seo_block_ai_crawlers" value="1" <?php checked( get_option('rankbix_seo_block_ai_crawlers',0), '1' ); ?>>
                        <?php esc_html_e( 'Block common AI crawlers via robots.txt (GPTBot, Claude-Web, CCBot, Bytespider, PerplexityBot, etc.)', 'rankbix-seo' ); ?></label>
                    </div>
                </div>

                <div class="rankbix-seo-card">
                    <div class="rankbix-seo-tools-header">
                        <h3><?php esc_html_e( '404 Monitor', 'rankbix-seo' ); ?></h3>
                        <span class="rankbix-seo-status-badge <?php echo $monitor_on ? 'active' : 'inactive'; ?>">
                            <?php echo $monitor_on ? esc_html__( 'Active', 'rankbix-seo' ) : esc_html__( 'Inactive', 'rankbix-seo' ); ?>
                        </span>
                    </div>
                    <p class="rankbix-seo-note"><?php esc_html_e( 'Logs 404 errors to a dedicated table (up to 500 entries). Use the log to spot broken links and create redirects.', 'rankbix-seo' ); ?></p>
                    <div class="rankbix-seo-field">
                        <input type="hidden" name="rankbix_seo_404_monitor_enabled" value="0">
                        <label><input type="checkbox" name="rankbix_seo_404_monitor_enabled" value="1" <?php checked( $monitor_on ); ?>>
                        <?php esc_html_e( 'Log 404 errors (stores up to 500 URLs, auto-purges oldest)', 'rankbix-seo' ); ?></label>
                    </div>
                    <a href="<?php echo esc_url( admin_url('admin.php?page=rankbix-seo-404') ); ?>" class="button button-secondary"><?php esc_html_e( 'View 404 Log →', 'rankbix-seo' ); ?></a>
                </div>

                <div class="rankbix-seo-card">
                    <div class="rankbix-seo-tools-header">
                        <h3><?php esc_html_e( 'Broken Link Checker', 'rankbix-seo' ); ?></h3>
                        <span class="rankbix-seo-status-badge <?php echo $bl_on ? 'active' : 'inactive'; ?>">
                            <?php echo $bl_on ? esc_html__( 'Active', 'rankbix-seo' ) : esc_html__( 'Inactive', 'rankbix-seo' ); ?>
                        </span>
                    </div>
                    <p class="rankbix-seo-note"><?php esc_html_e( 'Checks external links in published post content via HTTP HEAD requests. Runs via WP-Cron (5 posts per run, twice daily). Stores up to 50 broken links.', 'rankbix-seo' ); ?></p>
                    <div class="rankbix-seo-field">
                        <input type="hidden" name="rankbix_seo_broken_links_enabled" value="0">
                        <label><input type="checkbox" name="rankbix_seo_broken_links_enabled" value="1" <?php checked( $bl_on ); ?>>
                        <?php esc_html_e( 'Enable background broken link checker', 'rankbix-seo' ); ?></label>
                    </div>
                    <?php if ( $bl_on && $bl_count > 0 ) : ?>
                    <div class="rankbix-seo-tip" style="margin-bottom:12px;">
                        <?php echo wp_kses_post( sprintf(
                            /* translators: %d: number of broken links */
                            _n( '<strong>%d broken link</strong> found.', '<strong>%d broken links</strong> found.', $bl_count, 'rankbix-seo' ),
                            $bl_count
                        ) ); ?>
                    </div>
                    <?php endif; ?>
                    <?php if ( $bl_on ) : ?>
                    <button type="button" id="rankbix-seo-run-scan" class="button button-secondary">
                        <?php esc_html_e( 'Run Scan Now', 'rankbix-seo' ); ?>
                    </button>
                    <span id="rankbix-seo-scan-msg" style="margin-left:10px;font-size:13px;color:#666;display:none;"></span>
                    <?php else : ?>
                    <p class="rankbix-seo-small-muted"><?php esc_html_e( 'Enable the broken link checker above to use the manual scan.', 'rankbix-seo' ); ?></p>
                    <?php endif; ?>
                    <?php if ( $bl_on ) : ?>
                    <script>
                    document.getElementById('rankbix-seo-run-scan').addEventListener('click', function() {
                        var btn = this;
                        var msg = document.getElementById('rankbix-seo-scan-msg');
                        btn.disabled = true;
                        btn.textContent = <?php echo wp_json_encode( __( 'Scheduling…', 'rankbix-seo' ) ); ?>;
                        var fd = new FormData();
                        fd.append('action', 'rankbix_seo_rescan_broken_links');
                        fd.append('nonce', <?php echo wp_json_encode( wp_create_nonce( 'rankbix_seo_broken_links' ) ); ?>);
                        fetch(ajaxurl, { method: 'POST', body: fd })
                            .then(function(r) { return r.json(); })
                            .then(function(data) {
                                btn.textContent = <?php echo wp_json_encode( __( 'Run Scan Now', 'rankbix-seo' ) ); ?>;
                                btn.disabled = false;
                                msg.style.display = 'inline';
                                msg.style.color = data.success ? '#27ae60' : '#c0392b';
                                msg.textContent = data.success ? data.data.message : <?php echo wp_json_encode( __( 'Scan failed. Try again.', 'rankbix-seo' ) ); ?>;
                            })
                            .catch(function() {
                                btn.textContent = <?php echo wp_json_encode( __( 'Run Scan Now', 'rankbix-seo' ) ); ?>;
                                btn.disabled = false;
                                msg.style.display = 'inline';
                                msg.style.color = '#c0392b';
                                msg.textContent = <?php echo wp_json_encode( __( 'Request failed.', 'rankbix-seo' ) ); ?>;
                            });
                    });
                    </script>
                    <?php endif; ?>
                </div>

                <?php if ( class_exists( 'RankBixPro_Loader' ) ) : ?>
                <div class="rankbix-seo-card rbp-danger-zone">
                    <h3><?php esc_html_e( 'Danger Zone', 'rankbix-seo' ); ?></h3>
                    <p><?php esc_html_e( 'These actions are permanent and cannot be undone. You will need to type a confirmation phrase before proceeding.', 'rankbix-seo' ); ?></p>
                    <div class="rbp-danger-actions">
                        <div class="rbp-danger-action">
                            <div>
                                <strong><?php esc_html_e( 'Reset Settings', 'rankbix-seo' ); ?></strong>
                                <span><?php esc_html_e( 'Deletes all plugin options and returns settings to their defaults. Post meta and redirections are kept.', 'rankbix-seo' ); ?></span>
                            </div>
                            <button type="button" class="button rbp-danger-btn" data-action="rankbix_seo_reset_settings" data-confirm="RESET">
                                <?php esc_html_e( 'Reset Settings', 'rankbix-seo' ); ?>
                            </button>
                        </div>
                        <div class="rbp-danger-action">
                            <div>
                                <strong><?php esc_html_e( 'Delete All Data', 'rankbix-seo' ); ?></strong>
                                <span><?php esc_html_e( 'Permanently deletes all plugin settings, redirections, 404 logs, SEO post meta, schema templates, and database tables.', 'rankbix-seo' ); ?></span>
                            </div>
                            <button type="button" class="button rbp-danger-btn rbp-danger-btn--delete" data-action="rankbix_seo_delete_all_data" data-confirm="DELETE">
                                <?php esc_html_e( 'Delete All Data', 'rankbix-seo' ); ?>
                            </button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div id="tab-local" class="rankbix-seo-panel">
                <div class="rankbix-seo-card">
                    <h3>Local Business Schema <small style="font-weight:400;color:#777">(optional)</small></h3>
                    <div class="rankbix-seo-row2">
                        <div class="rankbix-seo-field"><label>Business Name</label><input type="text" name="rankbix_seo_local_name" value="<?php echo esc_attr(get_option('rankbix_seo_local_name')); ?>"></div>
                        <div class="rankbix-seo-field"><label>Business Type</label>
                            <select name="rankbix_seo_local_type">
                                <?php foreach(['LocalBusiness','Restaurant','Store','MedicalBusiness','LegalService','FinancialService','Hotel','AutoDealer'] as $t): ?>
                                <option value="<?php echo esc_attr( $t ); ?>" <?php selected( get_option( 'rankbix_seo_local_type', 'LocalBusiness' ), $t ); ?>><?php echo esc_html( $t ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="rankbix-seo-field"><label>Phone</label><input type="text" name="rankbix_seo_local_phone" value="<?php echo esc_attr(get_option('rankbix_seo_local_phone')); ?>"></div>
                        <div class="rankbix-seo-field"><label>Street Address</label><input type="text" name="rankbix_seo_local_address" value="<?php echo esc_attr(get_option('rankbix_seo_local_address')); ?>"></div>
                        <div class="rankbix-seo-field"><label>City</label><input type="text" name="rankbix_seo_local_city" value="<?php echo esc_attr(get_option('rankbix_seo_local_city')); ?>"></div>
                        <div class="rankbix-seo-field"><label>Country Code</label><input type="text" name="rankbix_seo_local_country" value="<?php echo esc_attr(get_option('rankbix_seo_local_country')); ?>" placeholder="US"></div>
                    </div>
                </div>
            </div>

            <?php submit_button('Save Settings','primary large'); ?>
        </form>
        <?php do_action( 'rankbix_seo_settings_tab_panels' ); ?>
<!-- admin.js handles rmsTab() and rmsMedia() -->
        <?php self::footer();
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped


    public function render_duplicate_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $roles             = get_option( 'rankbix_seo_duplicate_roles', [ 'administrator' ] );
        $post_types        = get_option( 'rankbix_seo_duplicate_post_types', [ 'post', 'page' ] );
        $link_locations    = get_option( 'rankbix_seo_duplicate_link_locations', [ 'row_actions' ] );
        $duplicate_status  = get_option( 'rankbix_seo_duplicate_status', 'draft' );
        $duplicate_redirect = get_option( 'rankbix_seo_duplicate_redirect', 'edit' );
        $roles             = is_array( $roles ) ? $roles : [ 'administrator' ];
        $post_types        = is_array( $post_types ) ? $post_types : [ 'post', 'page' ];
        $link_locations    = is_array( $link_locations ) ? $link_locations : [ 'row_actions' ];
        $editable_roles    = get_editable_roles();
        $public_post_types = get_post_types( [ 'public' => true, 'show_ui' => true ], 'objects' );
        unset( $public_post_types['attachment'] );
        self::header( 'rankbix-seo-duplicate', __( 'Duplicate Page', 'rankbix-seo' ), __( 'Settings for the one-click page and post duplication feature.', 'rankbix-seo' ) );
        ?>
        <form method="post" action="options.php">
            <?php settings_fields( 'rankbix_seo_duplicate_group' ); ?>
            <div class="rankbix-seo-panel active">
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( 'Duplicate Page', 'rankbix-seo' ); ?></h3>
                    <div class="rankbix-seo-field"><label><input type="hidden" name="rankbix_seo_duplicate_enabled" value="0"><input type="checkbox" name="rankbix_seo_duplicate_enabled" value="1" <?php checked( get_option( 'rankbix_seo_duplicate_enabled', 1 ), '1' ); ?>> <?php esc_html_e( 'Enable Duplicate Page module', 'rankbix-seo' ); ?></label></div>
                <div class="rankbix-seo-row2">
                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'User Roles', 'rankbix-seo' ); ?></label>
                        <div class="rankbix-seo-grid-gap-6">
                            <?php foreach ( $editable_roles as $role_key => $role_data ) : ?>
                                <label><input type="checkbox" name="rankbix_seo_duplicate_roles[]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( $role_key, $roles, true ) ); ?>> <?php echo esc_html( translate_user_role( $role_data['name'] ) ); ?></label>
                            <?php endforeach; ?>
                        </div>
                        <div class="desc"><?php esc_html_e( 'Only selected roles can access duplicate links.', 'rankbix-seo' ); ?></div>
                    </div>

                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Post Types', 'rankbix-seo' ); ?></label>
                        <div class="rankbix-seo-grid-gap-6">
                            <?php foreach ( $public_post_types as $post_type => $post_type_obj ) : ?>
                                <label><input type="checkbox" name="rankbix_seo_duplicate_post_types[]" value="<?php echo esc_attr( $post_type ); ?>" <?php checked( in_array( $post_type, $post_types, true ) ); ?>> <?php echo esc_html( $post_type_obj->labels->name ); ?></label>
                            <?php endforeach; ?>
                        </div>
                        <div class="desc"><?php esc_html_e( 'Choose where the duplicate link should be available.', 'rankbix-seo' ); ?></div>
                    </div>
                </div>

                <div class="rankbix-seo-row2">
                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Clone Link Location', 'rankbix-seo' ); ?></label>
                        <?php
                        $locations = [
                            'row_actions' => __( 'Post list row actions', 'rankbix-seo' ),
                            'editor'      => __( 'Post editor publish box', 'rankbix-seo' ),
                            'admin_bar'   => __( 'Admin bar on edit screen', 'rankbix-seo' ),
                        ];
                        ?>
                        <div class="rankbix-seo-grid-gap-6">
                            <?php foreach ( $locations as $value => $label ) : ?>
                                <label><input type="checkbox" name="rankbix_seo_duplicate_link_locations[]" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( $value, $link_locations, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Status', 'rankbix-seo' ); ?></label>
                        <select name="rankbix_seo_duplicate_status">
                            <?php foreach ( [ 'draft' => __( 'Draft', 'rankbix-seo' ), 'publish' => __( 'Published', 'rankbix-seo' ), 'pending' => __( 'Pending Review', 'rankbix-seo' ), 'private' => __( 'Private', 'rankbix-seo' ) ] as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $duplicate_status, $value ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="desc"><?php esc_html_e( 'Status assigned to the duplicated content.', 'rankbix-seo' ); ?></div>
                    </div>
                </div>

                <div class="rankbix-seo-row2">
                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Redirection', 'rankbix-seo' ); ?></label>
                        <select name="rankbix_seo_duplicate_redirect">
                            <option value="edit" <?php selected( $duplicate_redirect, 'edit' ); ?>><?php esc_html_e( 'Open edit screen of duplicate', 'rankbix-seo' ); ?></option>
                            <option value="list" <?php selected( $duplicate_redirect, 'list' ); ?>><?php esc_html_e( 'Go back to post list', 'rankbix-seo' ); ?></option>
                            <option value="new" <?php selected( $duplicate_redirect, 'new' ); ?>><?php esc_html_e( 'View duplicated content', 'rankbix-seo' ); ?></option>
                        </select>
                    </div>
                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Clone Link Title', 'rankbix-seo' ); ?></label>
                        <input type="text" name="rankbix_seo_duplicate_link_title" value="<?php echo esc_attr( get_option( 'rankbix_seo_duplicate_link_title', 'Duplicate' ) ); ?>" placeholder="<?php esc_attr_e( 'Duplicate', 'rankbix-seo' ); ?>">
                    </div>
                </div>

                <div class="rankbix-seo-row2">
                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Post Prefix', 'rankbix-seo' ); ?></label>
                        <input type="text" name="rankbix_seo_duplicate_prefix" value="<?php echo esc_attr( get_option( 'rankbix_seo_duplicate_prefix', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Copy of ', 'rankbix-seo' ); ?>">
                    </div>
                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Post Suffix', 'rankbix-seo' ); ?></label>
                        <input type="text" name="rankbix_seo_duplicate_suffix" value="<?php echo esc_attr( get_option( 'rankbix_seo_duplicate_suffix', ' Copy' ) ); ?>" placeholder="<?php esc_attr_e( ' Copy', 'rankbix-seo' ); ?>">
                    </div>
                </div>

                <div class="rankbix-seo-card" style="background:#f8fafc;margin-top:16px">
                    <h3 style="margin-top:0"><?php esc_html_e( 'Editor & Copy Options', 'rankbix-seo' ); ?></h3>
                    <div class="rankbix-seo-field"><label><input type="hidden" name="rankbix_seo_duplicate_copy_meta" value="0"><input type="checkbox" name="rankbix_seo_duplicate_copy_meta" value="1" <?php checked( get_option( 'rankbix_seo_duplicate_copy_meta', 1 ), 1 ); ?>> <?php esc_html_e( 'Copy custom fields (page builder fields, plugin data, etc.)', 'rankbix-seo' ); ?></label></div>
                    <div class="rankbix-seo-field">
                        <label><input type="hidden" name="rankbix_seo_duplicate_copy_seo_meta" value="0"><input type="checkbox" name="rankbix_seo_duplicate_copy_seo_meta" value="1" <?php checked( get_option( 'rankbix_seo_duplicate_copy_seo_meta', 0 ), 1 ); ?>> <?php esc_html_e( 'Copy SEO meta data (title, description, focus keyword)', 'rankbix-seo' ); ?></label>
                        <div class="desc"><?php esc_html_e( 'Off by default. When disabled, the duplicate gets blank SEO fields and is set to noindex until you add unique SEO content.', 'rankbix-seo' ); ?></div>
                    </div>
                    <div class="rankbix-seo-field"><label><input type="hidden" name="rankbix_seo_duplicate_copy_taxonomies" value="0"><input type="checkbox" name="rankbix_seo_duplicate_copy_taxonomies" value="1" <?php checked( get_option( 'rankbix_seo_duplicate_copy_taxonomies', 1 ), 1 ); ?>> <?php esc_html_e( 'Copy categories, tags, and custom taxonomies', 'rankbix-seo' ); ?></label></div>
                    <div class="rankbix-seo-field"><label><input type="hidden" name="rankbix_seo_duplicate_keep_author" value="0"><input type="checkbox" name="rankbix_seo_duplicate_keep_author" value="1" <?php checked( get_option( 'rankbix_seo_duplicate_keep_author', 1 ), 1 ); ?>> <?php esc_html_e( 'Keep original author', 'rankbix-seo' ); ?></label></div>
                </div>
            </div>
            <?php submit_button( __( 'Save Duplicate Page Settings', 'rankbix-seo' ), 'primary large' ); ?>
        </form>
        <?php
        self::footer();
    }

    
    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public function render_redirections_page(): void {
        if (!current_user_can('manage_options')) return;
        $this->maybe_create_redirects_table();
        self::header( 'rankbix-seo-redirections', __( 'Redirections', 'rankbix-seo' ), __( 'Manage 301/302 redirects to fix broken links and preserve SEO value.', 'rankbix-seo' ) );

        $save_warnings = [];
        if ( isset( $_POST['rankbix_seo_redir_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rankbix_seo_redir_nonce'] ) ), 'rankbix_seo_save_redir' ) ) {
            $save_warnings = $this->db_save_redirect();
            echo '<div class="notice rankbix-seo-notice notice-success is-dismissible"><p><strong>Redirect saved.</strong></p></div>';
        }
        if ( isset( $_GET['del'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'rankbix_seo_del_redir' ) ) {
            $this->db_delete_redirect((int)$_GET['del']);
            echo '<div class="notice rankbix-seo-notice notice-success is-dismissible"><p><strong>Redirect deleted.</strong></p></div>';
        }
        if ( isset( $_GET['toggle'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'rankbix_seo_toggle_redir' ) ) {
            $this->db_toggle_redirect((int)$_GET['toggle']);
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $per_page  = isset( $_GET['per_page'] ) ? (int) $_GET['per_page'] : 25;
        $per_page  = in_array( $per_page, [ 25, 50, 100 ], true ) ? $per_page : 25;
        $paged     = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
        $edit_id   = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0;
        $prefill_from = ( ! $edit_id && isset( $_GET['from_url'] ) )
            ? esc_url_raw( wp_unslash( $_GET['from_url'] ) )
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $offset    = ( $paged - 1 ) * $per_page;
        $total     = $this->get_redirects_count();
        $pages     = $total > 0 ? (int) ceil( $total / $per_page ) : 1;
        $redirects = $this->get_redirects_paged( $per_page, $offset );
        $edit      = $edit_id ? $this->db_get_redirect( $edit_id ) : null;
        $base_url  = admin_url( 'admin.php?page=rankbix-seo-redirections&per_page=' . $per_page );
        ?>

        <!-- ADD / EDIT FORM -->
        <div class="rankbix-seo-card">
            <h3><?php echo $edit ? 'Edit Redirect' : 'Add New Redirect'; ?></h3>
            <form method="post">
                <?php wp_nonce_field('rankbix_seo_save_redir','rankbix_seo_redir_nonce'); ?>
                <?php if ($edit): ?><input type="hidden" name="redirect_id" value="<?php echo (int)$edit->id; ?>"><?php endif; ?>
                <div class="rankbix-seo-grid-4">
                    <div class="rankbix-seo-field rankbix-seo-full"><label>From URL <span style="color:#999;font-weight:400">(e.g. /old-page/)</span></label>
                        <input type="text" name="from_url" required placeholder="/old-page/ or https://example.com/old-page/" value="<?php echo $edit ? esc_attr( $edit->from_url ) : esc_attr( $prefill_from ); ?>">
                    </div>
                    <div class="rankbix-seo-field rankbix-seo-full"><label>To URL <span style="color:#999;font-weight:400">(relative or absolute)</span></label>
                        <input type="text" name="to_url" required placeholder="/new-page/ or https://external.com/page/" value="<?php echo $edit ? esc_attr( $edit->to_url ) : ''; ?>">
                    </div>
                    <div class="rankbix-seo-field"><label>Type</label>
                        <select name="redirect_type" class="rankbix-seo-select">
                            <option value="301" <?php echo $edit&&$edit->redirect_type==301?'selected':''; ?>>301 Permanent</option>
                            <option value="302" <?php echo $edit&&$edit->redirect_type==302?'selected':''; ?>>302 Temporary</option>
                            <option value="307" <?php echo $edit&&$edit->redirect_type==307?'selected':''; ?>>307 Strict Temp</option>
                            <option value="308" <?php echo $edit&&$edit->redirect_type==308?'selected':''; ?>>308 Permanent (keeps method)</option>
                        </select>
                    </div>
                    <div class="rankbix-seo-field"><label>Status</label>
                        <select name="enabled" class="rankbix-seo-select">
                            <option value="1" <?php echo !$edit||$edit->enabled?'selected':''; ?>>Enabled</option>
                            <option value="0" <?php echo $edit&&!$edit->enabled?'selected':''; ?>>Disabled</option>
                        </select>
                    </div>
                </div>
                <div class="rankbix-seo-field rankbix-seo-full"><label>Notes <span class="rankbix-seo-tag-muted">(optional — why this redirect exists)</span></label>
                    <input type="text" name="notes" placeholder="e.g. Page renamed in March 2026" value="<?php echo $edit?esc_attr($edit->notes):''; ?>">
                </div>
                <div class="rankbix-seo-flex rankbix-seo-mt-4">
                    <button type="submit" class="rankbix-seo-btn rankbix-seo-primary"><?php echo $edit?'Update Redirect':'Add Redirect'; ?></button>
                    <?php if($edit): ?><a href="<?php echo esc_url( admin_url('admin.php?page=rankbix-seo-redirections') ); ?>" class="button">Cancel</a><?php endif; ?>
                </div>
            </form>
            <div class="rankbix-seo-tip"><strong>301</strong> = permanent (SEO equity passes). <strong>302</strong> = temporary (no equity). <strong>307/308</strong> = preserve request method (POST stays POST). <strong>308</strong> = permanent + preserve method. Avoid chaining redirects (A→B→C).</div>
            <?php if ( ! empty( $save_warnings ) ) : ?>
            <div class="notice notice-warning inline" style="margin:12px 0 0;padding:8px 12px">
                <?php foreach ( $save_warnings as $w ) : ?>
                    <p style="margin:4px 0">⚠️ <?php echo wp_kses( $w, [ 'code' => [] ] ); ?></p>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- IMPORT / EXPORT -->
        <div class="rankbix-seo-card rankbix-seo-mb-20">
            <h3>Import / Export</h3>
            <div class="rankbix-seo-flex-gap-12">
                <div>
                    <p class="rankbix-seo-muted-13">Export all redirects as a CSV file for backup or migration.</p>
                    <button type="button" class="rankbix-seo-btn rankbix-seo-primary" onclick="rmsExportRedirects()">Export CSV</button>
                </div>
                <div class="rankbix-seo-flex-grow">
                    <p class="rankbix-seo-muted-13">Import redirects from a CSV file. Required columns: <code>from_url</code>, <code>to_url</code>, <code>type</code> (301/302/307).</p>
                    <div id="rankbix-seo-import-zone" class="rankbix-seo-import-zone" onclick="rmsTriggerImport()">
                        <input type="file" id="rankbix-seo-import-file" accept=".csv">
                        <div class="rankbix-seo-muted-13">Drop CSV here or click to browse</div>
                    </div>
                    <div id="rankbix-seo-import-status" class="rankbix-seo-mt-8"></div>
                </div>
            </div>
        </div>

        <!-- ALL REDIRECTIONS TABLE -->
        <div class="rankbix-seo-card">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:8px">
                <h3 style="margin:0">
                    All Redirections
                    <span class="rankbix-seo-tag-muted"><?php echo esc_html( number_format_i18n( $total ) ); ?> total</span>
                </h3>
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    <label style="font-size:13px">
                        Show
                        <select onchange="location.href='<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-redirections' ) ); ?>&per_page='+this.value+'&paged=1'" style="margin:0 4px">
                            <?php foreach ( [ 25, 50, 100 ] as $size ) : ?>
                                <option value="<?php echo esc_attr( $size ); ?>" <?php selected( $per_page, $size ); ?>><?php echo esc_html( $size ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        rows
                    </label>
                    <button type="button" id="rms-bulk-delete" class="rankbix-seo-btn rankbix-seo-sm rankbix-seo-danger" style="display:none" onclick="rmsBulkDelete()">Delete Selected</button>
                </div>
            </div>
            <?php if ( empty( $redirects ) && $total === 0 ) : ?>
                <div class="rankbix-seo-empty">No redirections yet. Add one above.</div>
            <?php else : ?>
                <input type="text" id="rankbix-seo-search" placeholder="Search redirects..." oninput="rmsSearch(this.value)" class="rankbix-seo-search-input" style="margin-bottom:10px">
                <table class="rankbix-seo-table" id="rankbix-seo-tbl">
                    <thead>
                        <tr>
                            <th style="width:32px"><input type="checkbox" id="rms-select-all" title="Select all"></th>
                            <th>From URL</th>
                            <th>To URL</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th class="rankbix-seo-text-center">Hits</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($redirects as $r): ?>
                        <tr data-s="<?php echo esc_attr( strtolower( $r->from_url . ' ' . $r->to_url . ' ' . $r->notes ) ); ?>" data-id="<?php echo (int) $r->id; ?>">
                            <td><input type="checkbox" class="rms-row-cb" value="<?php echo (int) $r->id; ?>"></td>
                            <td data-label="From URL">
                                <span class="from"><?php echo esc_html( $r->from_url ); ?></span>
                                <?php if ( $r->notes ) : ?><br><small class="rankbix-seo-small-muted"><?php echo esc_html( $r->notes ); ?></small><?php endif; ?>
                            </td>
                            <td data-label="To URL"><span class="to"><?php echo esc_html( $r->to_url ); ?></span></td>
                            <td data-label="Type"><span class="rankbix-seo-badge-<?php echo (int) $r->redirect_type; ?>"><?php echo (int) $r->redirect_type; ?></span></td>
                            <td data-label="Status"><span class="<?php echo $r->enabled ? 'rankbix-seo-on' : 'rankbix-seo-off'; ?>"><?php echo $r->enabled ? 'On' : 'Off'; ?></span></td>
                            <td data-label="Hits" class="rankbix-seo-text-center rankbix-seo-hit-count"><?php echo (int) $r->hit_count; ?></td>
                            <td data-label="Actions" class="rankbix-seo-nowrap">
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-redirections&edit=' . rawurlencode( $r->id ) ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm rankbix-seo-edit">Edit</a>
                                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=rankbix-seo-redirections&toggle=' . rawurlencode( $r->id ) . '&per_page=' . $per_page . '&paged=' . $paged ), 'rankbix_seo_toggle_redir' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm rankbix-seo-toggle-muted"><?php echo $r->enabled ? 'Disable' : 'Enable'; ?></a>
                                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=rankbix-seo-redirections&del=' . rawurlencode( $r->id ) . '&per_page=' . $per_page . '&paged=' . $paged ), 'rankbix_seo_del_redir' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm rankbix-seo-danger" onclick="return confirm('Delete this redirect?')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ( $pages > 1 ) : ?>
                <div class="rankbix-seo-pager" style="margin-top:12px">
                    <?php for ( $pg = 1; $pg <= $pages; $pg++ ) : ?>
                        <a href="<?php echo esc_url( $base_url . '&paged=' . $pg ); ?>"
                           class="rankbix-seo-page-link<?php echo $pg === $paged ? ' active' : ''; ?>">
                            <?php echo esc_html( $pg ); ?>
                        </a>
                    <?php endfor; ?>
                    <span class="rankbix-seo-small-muted rankbix-seo-ml-6">
                        <?php echo esc_html( sprintf(
                            'Showing %1$s–%2$s of %3$s',
                            number_format_i18n( $offset + 1 ),
                            number_format_i18n( min( $offset + $per_page, $total ) ),
                            number_format_i18n( $total )
                        ) ); ?>
                    </span>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
<!-- redirections.js handles search, import/export, bulk delete -->
        <?php self::footer();
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

    
    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public function render_sitemap_page(): void {
        if (!current_user_can('manage_options')) return;
        self::header( 'rankbix-seo-sitemap', __( 'XML Sitemap', 'rankbix-seo' ), __( 'Submit your sitemap to search engines and control which content gets indexed.', 'rankbix-seo' ) );
        $on = get_option('rankbix_seo_sitemap_enabled',1);
        ?>
        <div class="rankbix-seo-card">
            <h3>Sitemap Status</h3>
            <?php if($on): ?>
                <p>Sitemap is <strong>active</strong>:</p>
                <p><a href="<?php echo esc_url(home_url('/sitemap_index.xml')); ?>" target="_blank" style="font-family:monospace"><?php echo esc_html( home_url('/sitemap_index.xml') ); ?></a></p>
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:10px">
                    <a href="<?php echo esc_url(home_url('/sitemap_index.xml')); ?>" target="_blank" class="rankbix-seo-btn rankbix-seo-primary">View Sitemap →</a>
                    <a href="https://search.google.com/search-console" target="_blank" class="rankbix-seo-btn" style="background:#e8f5e9;color:#2e7d32">Submit to Google Search Console ↗</a>
                </div>
            <?php else: ?>
                <p>Sitemap is <strong>disabled</strong>. <a href="<?php echo esc_url( admin_url('admin.php?page=rankbix-seo-settings') ); ?>">Enable in Settings → Sitemap tab</a>.</p>
            <?php endif; ?>
        </div>
        <div class="rankbix-seo-card">
            <h3>What's Included</h3>
            <div class="rankbix-seo-row2">
                <ul style="font-size:13px;line-height:2.2">
                    <li>Homepage</li><li>All published posts</li><li>All published pages</li>
                </ul>
                <ul style="font-size:13px;line-height:2.2">
                    <li>Category archives</li><li>Tag archives</li><li>Post images (image sitemap)</li>
                </ul>
            </div>
            <div class="rankbix-seo-tip">Posts marked <strong>Noindex</strong> in the SEO meta box are automatically excluded from the sitemap.</div>
        </div>
        <?php self::footer();
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public function render_404_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $per_page  = isset( $_GET['per_page'] ) ? (int) $_GET['per_page'] : 20;
        $per_page  = in_array( $per_page, [ 10, 20, 50 ], true ) ? $per_page : 20;
        $paged     = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $offset    = ( $paged - 1 ) * $per_page;
        $total     = RankBixSEO_404Monitor::get_count();
        $pages     = $total > 0 ? (int) ceil( $total / $per_page ) : 1;
        $rows      = RankBixSEO_404Monitor::get_paged( $per_page, $offset );
        $base_url  = admin_url( 'admin.php?page=rankbix-seo-404&per_page=' . $per_page );

        $summary     = RankBixSEO_404Monitor::get_summary();
        $chart_data  = RankBixSEO_404Monitor::get_daily_new( 14 );
        $chart_max   = max( 1, max( $chart_data ) );

        self::header( 'rankbix-seo-404', __( '404 Monitor', 'rankbix-seo' ), __( 'Track 404 errors visitors encounter on your site and fix them with redirects.', 'rankbix-seo' ) );
        ?>

        <!-- Summary stat cards -->
        <div class="rbs-404-summary">
            <div class="rbs-404-stat <?php echo $summary['total_urls'] > 0 ? 'rbs-404-stat--warn' : 'rbs-404-stat--ok'; ?>">
                <span class="rbs-404-stat-val"><?php echo number_format_i18n( $summary['total_urls'] ); ?></span>
                <span class="rbs-404-stat-lbl"><?php esc_html_e( 'Unique 404 URLs', 'rankbix-seo' ); ?></span>
            </div>
            <div class="rbs-404-stat <?php echo $summary['total_hits'] > 0 ? 'rbs-404-stat--warn' : 'rbs-404-stat--ok'; ?>">
                <span class="rbs-404-stat-val"><?php echo number_format_i18n( $summary['total_hits'] ); ?></span>
                <span class="rbs-404-stat-lbl"><?php esc_html_e( 'Total Hits', 'rankbix-seo' ); ?></span>
            </div>
            <div class="rbs-404-stat <?php echo $summary['last_24h'] > 0 ? 'rbs-404-stat--warn' : 'rbs-404-stat--ok'; ?>">
                <span class="rbs-404-stat-val"><?php echo number_format_i18n( $summary['last_24h'] ); ?></span>
                <span class="rbs-404-stat-lbl"><?php esc_html_e( 'Active in Last 24h', 'rankbix-seo' ); ?></span>
            </div>
            <div class="rbs-404-stat">
                <?php if ( $summary['top_url'] ) : ?>
                <span class="rbs-404-stat-val rbs-404-stat-val--sm" title="<?php echo esc_attr( $summary['top_url']['url'] ); ?>">
                    <?php echo esc_html( strlen( $summary['top_url']['url'] ) > 30 ? '…' . substr( $summary['top_url']['url'], -28 ) : $summary['top_url']['url'] ); ?>
                </span>
                <span class="rbs-404-stat-lbl"><?php
                    /* translators: %d: hit count */
                    printf( esc_html__( 'Top offender · %d hits', 'rankbix-seo' ), (int) $summary['top_url']['hits'] );
                ?></span>
                <?php else : ?>
                <span class="rbs-404-stat-val">—</span>
                <span class="rbs-404-stat-lbl"><?php esc_html_e( 'Top offender', 'rankbix-seo' ); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Daily bar chart -->
        <div class="rankbix-seo-card rbs-404-chart-card">
            <h3 style="margin:0 0 16px"><?php esc_html_e( 'New 404 URLs Discovered — Last 14 Days', 'rankbix-seo' ); ?></h3>
            <div class="rbs-404-chart">
                <div class="rbs-404-chart-bars">
                    <?php foreach ( $chart_data as $date => $count ) :
                        $h     = $count > 0 ? max( 4, (int) round( $count / $chart_max * 100 ) ) : 0;
                        $label = gmdate( 'j M', strtotime( $date ) );
                    ?>
                    <div class="rbs-404-chart-col" title="<?php echo esc_attr( $label . ': ' . $count . ' new' ); ?>">
                        <span class="rbs-404-bar-val"><?php echo $count > 0 ? (int) $count : ''; ?></span>
                        <div class="rbs-404-bar<?php echo $count === 0 ? ' rbs-404-bar--zero' : ''; ?>" style="height:<?php echo esc_attr( $h ); ?>%"></div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="rbs-404-chart-xlabels">
                    <?php $xi = 0; foreach ( $chart_data as $date => $count ) :
                        $xi++;
                    ?>
                    <span class="rbs-404-xlabel"><?php echo $xi % 2 === 1 ? esc_html( gmdate( 'j M', strtotime( $date ) ) ) : ''; ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="rankbix-seo-card">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
                <h3 style="margin:0">
                    <?php esc_html_e( 'Recent 404 Errors', 'rankbix-seo' ); ?>
                    <span class="rankbix-seo-tag-muted"><?php echo esc_html( number_format_i18n( $total ) ); ?> <?php esc_html_e( 'total', 'rankbix-seo' ); ?></span>
                </h3>
                <div style="display:flex;align-items:center;gap:10px">
                    <label style="font-size:13px">
                        <?php esc_html_e( 'Show', 'rankbix-seo' ); ?>
                        <select onchange="location.href='<?php echo esc_url( $base_url ); ?>&paged=1&per_page='+this.value" style="margin:0 4px">
                            <?php foreach ( [ 10, 20, 50 ] as $size ) : ?>
                                <option value="<?php echo esc_attr( $size ); ?>" <?php selected( $per_page, $size ); ?>><?php echo esc_html( $size ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php esc_html_e( 'rows', 'rankbix-seo' ); ?>
                    </label>
                    <button type="button" class="button" onclick="rankbixClear404s()"><?php esc_html_e( 'Clear All', 'rankbix-seo' ); ?></button>
                </div>
            </div>

            <?php if ( empty( $rows ) ) : ?>
                <div class="rankbix-seo-empty"><?php esc_html_e( 'No 404 errors recorded yet. Visit a non-existent URL on your site to test.', 'rankbix-seo' ); ?></div>
            <?php else : ?>
                <table class="rankbix-seo-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'URL', 'rankbix-seo' ); ?></th>
                            <th><?php esc_html_e( 'Referrer', 'rankbix-seo' ); ?></th>
                            <th class="rankbix-seo-text-center"><?php esc_html_e( 'Hits', 'rankbix-seo' ); ?></th>
                            <th><?php esc_html_e( 'Last Seen', 'rankbix-seo' ); ?></th>
                            <th><?php esc_html_e( 'Action', 'rankbix-seo' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $rows as $r ) :
                        $redirect_url = admin_url( 'admin.php?page=rankbix-seo-redirections&from_url=' . rawurlencode( $r->request_uri ) );
                    ?>
                        <tr>
                            <td><code><?php echo esc_html( $r->request_uri ); ?></code></td>
                            <td class="rankbix-seo-small-muted"><?php echo $r->referrer ? esc_html( $r->referrer ) : '&mdash;'; ?></td>
                            <td class="rankbix-seo-text-center"><strong><?php echo (int) $r->hit_count; ?></strong></td>
                            <td class="rankbix-seo-small-muted"><?php echo esc_html( $r->last_seen ); ?></td>
                            <td><a href="<?php echo esc_url( $redirect_url ); ?>" class="button button-small"><?php esc_html_e( '+ Redirect', 'rankbix-seo' ); ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if ( $pages > 1 ) : ?>
                <div class="rankbix-seo-pager">
                    <?php for ( $pg = 1; $pg <= $pages; $pg++ ) : ?>
                        <a href="<?php echo esc_url( $base_url . '&paged=' . $pg ); ?>"
                           class="rankbix-seo-page-link<?php echo $pg === $paged ? ' active' : ''; ?>">
                            <?php echo esc_html( $pg ); ?>
                        </a>
                    <?php endfor; ?>
                    <span class="rankbix-seo-small-muted rankbix-seo-ml-6">
                        <?php
                        echo esc_html( sprintf(
                            /* translators: 1: showing count 2: total count */
                            __( 'Showing %1$s of %2$s', 'rankbix-seo' ),
                            number_format_i18n( count( $rows ) ),
                            number_format_i18n( $total )
                        ) );
                        ?>
                    </span>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <script>
        function rankbixClear404s() {
            if ( ! confirm( <?php echo wp_json_encode( __( 'Clear all 404 log entries?', 'rankbix-seo' ) ); ?> ) ) return;
            fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=rankbix_seo_clear_404s&nonce=' + <?php echo wp_json_encode( wp_create_nonce( 'rankbix_seo_clear_404s' ) ); ?>
            }).then( function(r){ return r.json(); } ).then( function(d){ if ( d.success ) location.reload(); } );
        }
        </script>
        <?php
        self::footer();
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped


    public function maybe_create_redirects_table(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'rankbix_seo_redirects';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
            // Table exists — ensure the ready flag is set (handles upgrades).
            if ( ! get_option( 'rankbix_seo_redirects_table_ready' ) ) {
                update_option( 'rankbix_seo_redirects_table_ready', 1, false );
            }
            return;
        }
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE $table (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            from_url varchar(500) NOT NULL,
            to_url varchar(500) NOT NULL,
            redirect_type smallint(4) NOT NULL DEFAULT 301,
            enabled tinyint(1) NOT NULL DEFAULT 1,
            hit_count bigint(20) NOT NULL DEFAULT 0,
            notes varchar(255) DEFAULT '',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY from_url (from_url(191))
        ) $charset;");
        update_option( 'rankbix_seo_redirects_table_ready', 1, false );
    }

    private function get_redirects(): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}rankbix_seo_redirects ORDER BY id DESC" ) ?: [];
    }

    private function db_get_redirect( int $id ): ?object {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}rankbix_seo_redirects WHERE id=%d", $id ) );
    }

    private function db_save_redirect(): array {
        global $wpdb;
		if (
			! isset( $_POST['rankbix_seo_redir_nonce'] ) ||
			! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST['rankbix_seo_redir_nonce'] ) ),
				'rankbix_seo_save_redir'
			)
		) {
			return [];
		}

        $table = $wpdb->prefix . 'rankbix_seo_redirects';

        $raw_from = isset( $_POST['from_url'] ) ? esc_url_raw( wp_unslash( $_POST['from_url'] ) ) : '';
        $raw_to   = isset( $_POST['to_url'] ) ? esc_url_raw( wp_unslash( $_POST['to_url'] ) ) : '';

        // If to_url is a full URL keep it; only normalize relative paths.
        $from = $this->normalize_redirect_path( $raw_from );
        $to   = preg_match( '#^https?://#i', $raw_to )
            ? esc_url_raw( $raw_to )
            : $this->normalize_redirect_path( $raw_to );

        if ( ! $from || ! $to ) return [];

        $redirect_type_raw = isset( $_POST['redirect_type'] ) ? absint( wp_unslash( $_POST['redirect_type'] ) ) : 301;
        $redirect_type     = in_array( $redirect_type_raw, [ 301, 302, 307, 308 ], true ) ? $redirect_type_raw : 301;

        $data = [
            'from_url'      => $from,
            'to_url'        => $to,
            'redirect_type' => $redirect_type,
            'enabled'       => isset( $_POST['enabled'] ) ? absint( wp_unslash( $_POST['enabled'] ) ) : 1,
            'notes'         => isset( $_POST['notes'] ) ? sanitize_text_field( wp_unslash( $_POST['notes'] ) ) : '',
        ];
        $id = isset( $_POST['redirect_id'] ) ? absint( wp_unslash( $_POST['redirect_id'] ) ) : 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $id ? $wpdb->update( $table, $data, [ 'id' => $id ] ) : $wpdb->insert( $table, $data );

        return $this->detect_redirect_issues( $from, $to, $id ?: (int) $wpdb->insert_id );
    }

    private function db_delete_redirect( int $id ): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete( $wpdb->prefix . 'rankbix_seo_redirects', [ 'id' => $id ] );
    }

    private function db_toggle_redirect( int $id ): void {
        global $wpdb;
        $table = $wpdb->prefix . 'rankbix_seo_redirects';
        $r     = $this->db_get_redirect( $id );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $r ) $wpdb->update( $table, [ 'enabled' => $r->enabled ? 0 : 1 ], [ 'id' => $id ] );
    }

    private function get_redirects_paged( int $per_page, int $offset ): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}rankbix_seo_redirects ORDER BY id DESC LIMIT %d OFFSET %d",
            $per_page, $offset
        ) ) ?: [];
    }

    private function get_redirects_count(): int {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rankbix_seo_redirects" );
    }

    private function detect_redirect_issues( string $from, string $to, int $exclude_id ): array {
        global $wpdb;
        $warnings = [];

        // Self-loop.
        if ( $from === $to ) {
            $warnings[] = "Loop: <code>{$from}</code> redirects to itself.";
            return $warnings;
        }

        // Chain: the destination already has a redirect from it.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $chain_dest = $wpdb->get_var( $wpdb->prepare(
            "SELECT to_url FROM {$wpdb->prefix}rankbix_seo_redirects WHERE from_url = %s AND id != %d AND enabled = 1 LIMIT 1",
            $to, $exclude_id
        ) );
        if ( $chain_dest ) {
            $warnings[] = "Chain detected: <code>{$from}</code> → <code>{$to}</code> → <code>{$chain_dest}</code>. Consider pointing directly to <code>{$chain_dest}</code>.";
        }

        // Mutual loop: destination redirects back to source.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $loop = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}rankbix_seo_redirects WHERE from_url = %s AND to_url = %s AND id != %d AND enabled = 1 LIMIT 1",
            $to, $from, $exclude_id
        ) );
        if ( $loop ) {
            $warnings[] = "Loop: <code>{$to}</code> already redirects back to <code>{$from}</code>.";
        }

        return $warnings;
    }

    public function ajax_bulk_delete_redirects(): void {
        check_ajax_referer( 'rankbix_seo_bulk_delete_redirects', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

        $raw = isset( $_POST['ids'] ) ? sanitize_text_field( wp_unslash( $_POST['ids'] ) ) : '';
        $ids = array_filter( array_map( 'absint', explode( ',', $raw ) ) );

        if ( empty( $ids ) ) {
            wp_send_json_error( [ 'message' => 'No IDs provided.' ] );
        }

        global $wpdb;
        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $deleted = $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}rankbix_seo_redirects WHERE id IN ({$placeholders})",
            ...$ids
        ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

        wp_send_json_success( [ 'deleted' => (int) $deleted ] );
    }

    
    /**
     * Convert a raw URL or path to a stored path: strip home URL if present,
     * normalize leading slash, strip query string. Used on both save and match.
     *
     * e.g. 'https://example.com/old-page/?foo=1' → '/old-page/'
     *      '/old-page'                           → '/old-page'
     */
    private function normalize_redirect_path( string $input ): string {
        $input = trim( $input );
        if ( ! $input ) return '';

        // Strip full URL (http:// or https://) down to path only.
        if ( preg_match( '#^https?://#i', $input ) ) {
            $input = '/' . ltrim( wp_parse_url( $input, PHP_URL_PATH ) ?? '', '/' );
        }

        // Strip query string.
        $input = strtok( $input, '?' );

        // On subdirectory installs (e.g. /bella-duke/) the browser path always
        // starts with that prefix. Strip it so paths are stored site-relative
        // (e.g. /bella-duke/page/ → /page/), matching how handle_redirects
        // normalises the incoming REQUEST_URI before looking up the redirect.
        $home_path = rtrim( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?? '/', '/' );
        if ( $home_path !== '' && strpos( $input, $home_path . '/' ) === 0 ) {
            $input = substr( $input, strlen( $home_path ) );
        }

        // Ensure leading slash, never double-slash.
        return '/' . ltrim( $input, '/' );
    }

    public function handle_redirects(): void {
        global $wpdb;

        // Fast guard using an option flag set at activation — avoids a DB query on every page load.
        if ( ! get_option( 'rankbix_seo_redirects_table_ready', false ) ) return;

        $table = esc_sql( $wpdb->prefix . 'rankbix_seo_redirects' );

        // Get the request path relative to the WordPress install root.
        // On subdirectory installs (e.g. localhost/mysite/) REQUEST_URI gives
        // /mysite/old-page/ but we store /old-page/ — so we strip the base path.
        $home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?? '/'; // e.g. '/mysite/'
        $request_uri = isset( $_SERVER['REQUEST_URI'] )
            ? wp_unslash( $_SERVER['REQUEST_URI'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passed to wp_parse_url(), never output
            : '/';
        $raw_path  = wp_parse_url( $request_uri, PHP_URL_PATH ) ?? '/';

        // Remove the home base path prefix so the remaining path is site-relative.
        if ( $home_path !== '/' && strpos( $raw_path, $home_path ) === 0 ) {
            $raw_path = '/' . ltrim( substr( $raw_path, strlen( $home_path ) ), '/' );
        }

        $path = '/' . ltrim( $raw_path, '/' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        // Exact match first.
        $redirect = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE from_url = %s AND enabled = 1 LIMIT 1",
                $path
            )
        );

        // Trailing-slash fallback (PHP 7.4 compatible — no str_ends_with).
        if ( ! $redirect ) {
            $alt      = ( substr( $path, -1 ) === '/' ) ? rtrim( $path, '/' ) : $path . '/';
            $redirect = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM {$table} WHERE from_url = %s AND enabled = 1 LIMIT 1",
                    $alt
                )
            );
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ( ! $redirect ) return;

        // Admin debug mode: visit ?rankbix_seo_debug_redirect=1 to see match info instead of redirecting.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['rankbix_seo_debug_redirect'] ) && current_user_can( 'manage_options' ) ) {
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
            wp_die(
                '<h2>rankbix-seo Redirect Debug</h2>'
                . '<p><strong>Matched path:</strong> ' . esc_html( $path ) . '</p>'
                . '<p><strong>From:</strong> ' . esc_html( $redirect->from_url ) . '</p>'
                . '<p><strong>To:</strong> ' . esc_html( $redirect->to_url ) . '</p>'
                . '<p><strong>Type:</strong> ' . (int) $redirect->redirect_type . '</p>'
                . '<p><strong>Enabled:</strong> ' . (int) $redirect->enabled . '</p>',
                'rankbix-seo Redirect Debug'
            );
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET hit_count = hit_count + 1 WHERE id = %d",
                $redirect->id
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $to = preg_match( '#^https?://#i', $redirect->to_url )
            ? $redirect->to_url
            : home_url( '/' . ltrim( $redirect->to_url, '/' ) );

        $to = esc_url_raw( $to );

        // wp_safe_redirect() rejects external hosts — use wp_redirect() for those.
        // This is safe because the destination was explicitly saved by an administrator.
        $home_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
        $to_host   = (string) wp_parse_url( $to, PHP_URL_HOST );
        if ( $to_host && $to_host !== $home_host ) {
            wp_redirect( $to, (int) $redirect->redirect_type ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
        } else {
            wp_safe_redirect( $to, (int) $redirect->redirect_type );
        }
        exit;
    }

    public function ajax_export_redirects(): void {
        check_ajax_referer( 'rankbix_seo_export_redirects', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        $rows = $this->get_redirects();
        $csv  = "from_url,to_url,type,enabled,notes\n";
        foreach ( $rows as $r ) {
            $csv .= implode( ',', [
                '"' . str_replace( '"', '""', $r->from_url ) . '"',
                '"' . str_replace( '"', '""', $r->to_url ) . '"',
                (int) $r->redirect_type,
                (int) $r->enabled,
                '"' . str_replace( '"', '""', $r->notes ) . '"',
            ] ) . "\n";
        }
        wp_send_json_success( [ 'csv' => $csv ] );
    }

    public function ajax_import_redirects(): void {
        check_ajax_referer( 'rankbix_seo_import_redirects', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        if ( empty( $_FILES['csv']['tmp_name'] ) ) {
            wp_send_json_error( 'No file uploaded.' );
        }

        $file = sanitize_text_field( wp_unslash( $_FILES['csv']['tmp_name'] ) );
        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();
        global $wp_filesystem;
        $contents = $wp_filesystem ? $wp_filesystem->get_contents( $file ) : false;
        if ( false === $contents || '' === $contents ) {
            wp_send_json_error( 'Could not read file.' );
        }

        $lines = preg_split( '/\r\n|\r|\n/', trim( $contents ) );
        $header = str_getcsv( array_shift( $lines ) );
        $header = array_map( 'trim', $header );
        $from_idx = array_search( 'from_url', $header );
        $to_idx   = array_search( 'to_url', $header );
        $type_idx = array_search( 'type', $header );
        $enab_idx = array_search( 'enabled', $header );
        $note_idx = array_search( 'notes', $header );

        if ( $from_idx === false || $to_idx === false ) {
            wp_send_json_error( 'CSV must have "from_url" and "to_url" columns.' );
        }

        global $wpdb;
        $table    = esc_sql( $wpdb->prefix . 'rankbix_seo_redirects' );
        $imported = 0;

        foreach ( $lines as $line ) {
            if ( '' === trim( $line ) ) {
                continue;
            }
            $row = str_getcsv( $line );
            $raw_from = sanitize_text_field( $row[ $from_idx ] ?? '' );
            $raw_to   = sanitize_text_field( $row[ $to_idx ] ?? '' );
            if ( ! $raw_from || ! $raw_to ) continue;

            $from = $this->normalize_redirect_path( $raw_from );
            $to   = preg_match( '#^https?://#i', $raw_to )
                ? esc_url_raw( $raw_to )
                : $this->normalize_redirect_path( $raw_to );
            if ( ! $from || ! $to ) continue;
            $type = $type_idx !== false ? (int) ( $row[ $type_idx ] ?? 301 ) : 301;
            $type = in_array( $type, [ 301, 302, 307, 308 ], true ) ? $type : 301;

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $existing = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM {$table} WHERE from_url = %s",
                    $from
                )
            );
            if ( $existing ) {
                $wpdb->update( $table, [
                    'to_url'        => $to,
                    'redirect_type' => $type,
                    'enabled'       => $enab_idx !== false ? (int) ( $row[ $enab_idx ] ?? 1 ) : 1,
                    'notes'         => $note_idx !== false ? sanitize_text_field( $row[ $note_idx ] ?? '' ) : '',
                ], [ 'id' => $existing ] );
            } else {
                $wpdb->insert( $table, [
                    'from_url'      => $from,
                    'to_url'        => $to,
                    'redirect_type' => $type,
                    'enabled'       => $enab_idx !== false ? (int) ( $row[ $enab_idx ] ?? 1 ) : 1,
                    'notes'         => $note_idx !== false ? sanitize_text_field( $row[ $note_idx ] ?? '' ) : '',
                ] );
            }
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $imported++;
        }
        wp_send_json_success( [ 'imported' => $imported ] );
    }

}