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
            'rank-bix-seo_page_rankbix-seo-modules',
            'rank-bix-seo_page_rankbix-seo-redirections',
            'rank-bix-seo_page_rankbix-seo-sitemap',
            'rank-bix-seo_page_rankbix-seo-duplicate',
            'rank-bix-seo_page_rankbix-seo-import',
            'rank-bix-seo_page_rankbix-seo-404-monitor',
            'rank-bix-seo_page_rankbix-seo-content',
            'rank-bix-seo_page_rankbix-seo-image-audit',
            'rank-bix-seo_page_rankbix-seo-header-footer',
            'rank-bix-seo_page_rankbix-seo-cookie-bar',
            'rank-bix-seo_page_rankbix-seo-ai-content',
        ] );
    }

    public function __construct() {
        add_action( 'admin_menu',            [ $this, 'add_menu' ] );
        add_action( 'admin_menu',            [ $this, 'reorder_menu' ], 9999 );
        add_action( 'admin_init',            [ $this, 'register_settings' ] );
        add_action( 'update_option_rankbix_seo_modules', [ __CLASS__, 'headless_switched' ], 10, 2 ); // every way of saving the module switches
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'wp_ajax_rankbix_seo_save_ai_model', [ $this, 'ajax_save_ai_model' ] );
        add_filter( 'plugin_action_links_' . RANKBIX_SEO_BASENAME, [ $this, 'plugin_links' ] );
        add_filter( 'plugin_row_meta',                               [ $this, 'plugin_row_meta' ], 10, 2 );
        add_action( 'admin_init',            [ $this, 'maybe_create_redirects_table' ] );
        add_action( 'template_redirect',     [ $this, 'handle_redirects' ], 1 );
        add_action( 'admin_notices',         [ $this, 'suppress_all_notices' ], 0 );
        add_action( 'all_admin_notices',     [ $this, 'suppress_all_notices' ], 0 );
        add_action( 'in_admin_header',       [ $this, 'strip_third_party_notices' ], 9999 ); // just before notices print
        add_action( 'admin_head',            [ $this, 'suppress_notices_css' ] );
        add_action( 'wp_ajax_rankbix_seo_export_redirects',      [ $this, 'ajax_export_redirects' ] );
        add_action( 'wp_ajax_rankbix_seo_import_redirects',      [ $this, 'ajax_import_redirects' ] );
        add_action( 'wp_ajax_rankbix_seo_bulk_delete_redirects', [ $this, 'ajax_bulk_delete_redirects' ] );
        add_action( 'wp_ajax_rankbix_seo_dismiss_onboarding',    [ $this, 'ajax_dismiss_onboarding' ] );
        add_action( 'admin_post_rankbix_seo_review',             [ $this, 'handle_review' ] );
        add_action( 'admin_post_rankbix_seo_404_redirect',       [ $this, 'handle_404_redirect' ] );
        add_action( 'wp_ajax_rankbix_seo_onboarding_step_done', [ $this, 'ajax_onboarding_step_done' ] );
        add_action( 'rankbix_seo_page_intro_actions',            [ $this, 'render_head_tools' ], 5 );
        add_filter( 'admin_body_class',                          [ $this, 'body_class' ] );
        add_action( 'wp_ajax_rankbix_seo_set_theme',             [ $this, 'ajax_set_theme' ] );
        add_action( 'wp_ajax_rankbix_seo_set_side',              [ $this, 'ajax_set_side' ] );
        add_action( 'wp_ajax_rankbix_seo_reset_settings',      [ $this, 'ajax_reset_settings' ] );
        add_action( 'wp_ajax_rankbix_seo_delete_all_data',      [ $this, 'ajax_delete_all_data' ] );
        add_action( 'wp_ajax_rankbix_seo_toolbar_mark', [ $this, 'ajax_toolbar_mark' ] );
        add_action( 'wp_footer',    [ $this, 'output_toolbar_mark_assets' ] );
        add_action( 'admin_footer', [ $this, 'output_toolbar_mark_assets' ] );
        add_action( 'wp_ajax_rankbix_seo_delete_robots',         [ $this, 'ajax_delete_robots' ] );
        add_action( 'admin_bar_menu', [ $this, 'add_toolbar_menu' ], 100 );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_toolbar_css' ] );
        if ( ! class_exists( 'RankBixPro_Loader' ) ) {
            add_action( 'wp_ajax_rankbix_toggle_free_module', [ $this, 'ajax_toggle_free_module' ] );
        }
        add_action( 'wp_ajax_rankbix_seo_score_counts', [ $this, 'ajax_seo_score_counts' ] );
        add_action( 'save_post', static function ( $post_id, $post = null ) {
            if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) return;
            if ( $post instanceof WP_Post && 'auto-draft' === $post->post_status ) return; // "Add New" screen
            $pt = get_post_type( $post_id );
            if ( $pt ) delete_transient( 'rankbix_seo_scores_v2_' . sanitize_key( $pt ) );
        }, 10, 2 );
    }

    public function ajax_dismiss_onboarding(): void {
        check_ajax_referer( 'rankbix_seo_dismiss_onboarding', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );
        update_option( 'rankbix_seo_onboarding_dismissed', 1 );
        wp_send_json_success();
    }

    public function ajax_onboarding_step_done(): void {
        check_ajax_referer( 'rankbix_seo_dismiss_onboarding', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized', 403 );
        $step = sanitize_key( wp_unslash( $_POST['step'] ?? '' ) );
        if ( ! in_array( $step, [ 'sitemap_submitted' ], true ) ) {
            wp_send_json_error( 'Unknown step' );
            return;
        }
        $steps   = (array) get_option( 'rankbix_seo_onboarding_steps', [] );
        $steps[] = $step;
        update_option( 'rankbix_seo_onboarding_steps', array_unique( $steps ), false );
        wp_send_json_success();
    }

    /** Rank Bix search (press /) and the light / dark switch, at the right of each Rank Bix page header. */
    public function render_head_tools(): void {
        if ( ! wp_script_is( 'rankbix-seo-command', 'enqueued' ) ) return; // only where the scripts loaded
        $dark = self::is_dark();
        echo '<div class="rbs-head-tools">';
        echo '<button type="button" class="rbs-search-field" data-rbs-cmd-open aria-keyshortcuts="/" title="' . esc_attr__( 'Search Rank Bix screens and settings (press /)', 'rankbix-seo' ) . '">';
        echo '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>';
        echo '<span>' . esc_html__( 'Search Rank Bix', 'rankbix-seo' ) . '</span>';
        echo '<kbd>/</kbd>';
        echo '</button>';
        echo '<button type="button" class="rbs-theme-btn" data-rbs-theme aria-pressed="' . ( $dark ? 'true' : 'false' ) . '" title="' . esc_attr__( 'Switch between light and dark', 'rankbix-seo' ) . '">';
        echo '<svg class="rbs-theme-moon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>';
        echo '<svg class="rbs-theme-sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';
        echo '<span class="rbs-theme-label">' . esc_html( $dark ? __( 'Light', 'rankbix-seo' ) : __( 'Dark', 'rankbix-seo' ) ) . '</span>';
        echo '</button>';
        echo '</div>';
    }

    /** True when the current user picked the dark look for Rank Bix screens. */
    public static function is_dark(): bool {
        return 'dark' === get_user_meta( get_current_user_id(), 'rankbix_seo_admin_theme', true );
    }

    /** True when the current user collapsed the Rank Bix sidebar to icons only. */
    public static function is_side_folded(): bool {
        return '1' === (string) get_user_meta( get_current_user_id(), 'rankbix_seo_side_folded', true );
    }

    public function body_class( string $classes ): string {
        if ( ! $this->is_our_page() ) return $classes;
        // Both are set on the server, so the page never draws one way and then jumps to the other.
        if ( self::is_dark() ) $classes .= ' rbs-theme-dark';
        if ( self::is_side_folded() ) $classes .= ' rbs-side-folded';
        return $classes;
    }

    public function ajax_set_side(): void {
        check_ajax_referer( 'rankbix_seo_theme', 'nonce' );
        if ( ! current_user_can( 'read' ) ) wp_send_json_error( 'Unauthorized', 403 );
        $folded = ! empty( $_POST['folded'] ) && '1' === sanitize_key( wp_unslash( $_POST['folded'] ) );
        if ( $folded ) update_user_meta( get_current_user_id(), 'rankbix_seo_side_folded', '1' );
        else delete_user_meta( get_current_user_id(), 'rankbix_seo_side_folded' );
        wp_send_json_success( $folded );
    }

    public function ajax_set_theme(): void {
        check_ajax_referer( 'rankbix_seo_theme', 'nonce' );
        if ( ! current_user_can( 'read' ) ) wp_send_json_error( 'Unauthorized', 403 );
        $theme = 'dark' === sanitize_key( wp_unslash( $_POST['theme'] ?? '' ) ) ? 'dark' : 'light';
        if ( 'dark' === $theme ) update_user_meta( get_current_user_id(), 'rankbix_seo_admin_theme', 'dark' );
        else delete_user_meta( get_current_user_id(), 'rankbix_seo_admin_theme' );
        wp_send_json_success( $theme );
    }

    /**
     * Everything the search can jump to: each Rank Bix screen in the menu, each settings tab and the
     * settings people look for most, with words they might type. Only screens this site has are listed.
     */
    private function command_items(): array {
        global $submenu;
        $items = [];
        $pages = [];
        foreach ( (array) ( $submenu['rankbix-seo'] ?? [] ) as $entry ) {
            if ( empty( $entry[2] ) || ! current_user_can( $entry[1] ?? 'manage_options' ) ) continue;
            $slug  = (string) $entry[2];
            $title = trim( preg_replace( '/\s*\d+\s*$/', '', wp_strip_all_tags( (string) $entry[0] ) ) );
            if ( '' === $title || isset( $pages[ $slug ] ) ) continue;
            $pages[ $slug ] = true;
            $url = false !== strpos( $slug, '.php' ) || 0 === strpos( $slug, 'http' ) ? $slug : admin_url( 'admin.php?page=' . $slug );
            $items[] = [ 't' => $title, 'w' => __( 'Screen', 'rankbix-seo' ), 'u' => $url, 's' => 1 ];
        }
        // Deep entries: a tab of a screen, or one section of it. 'f' is the heading the search scrolls to and highlights.
        $add = static function ( string $label, string $where, string $url, string $words = '', string $focus = '' ) use ( &$items ): void {
            $item = [ 't' => $label, 'w' => $where, 'u' => $url, 'k' => $words ];
            if ( '' !== $focus ) $item['f'] = $focus;
            $items[] = $item;
        };
        $settings = admin_url( 'admin.php?page=rankbix-seo-settings' );
        $set      = static function ( string $tab, string $focus = '' ) use ( $settings ): string {
            return '' === $focus ? $settings . '#' . $tab : add_query_arg( 'rbs_focus', rawurlencode( $focus ), $settings ) . '#' . $tab;
        };
        $tab_name = [
            'general' => __( 'Settings › General', 'rankbix-seo' ), 'social' => __( 'Settings › Social', 'rankbix-seo' ),
            'local' => __( 'Settings › Local Business', 'rankbix-seo' ), 'sitemap' => __( 'Settings › Sitemap', 'rankbix-seo' ),
            'breadcrumbs' => __( 'Settings › Breadcrumbs', 'rankbix-seo' ), 'advanced' => __( 'Settings › Advanced', 'rankbix-seo' ),
            'robots' => __( 'Settings › Robots & Indexing', 'rankbix-seo' ), 'tools' => __( 'Settings › Tools', 'rankbix-seo' ),
        ];
        $is_admin = current_user_can( 'manage_options' ); // other roles never see the Tools tab or the importer
        if ( ! $is_admin ) unset( $tab_name['tools'] );
        foreach ( $tab_name as $tab => $where ) {
            $mod = [ 'sitemap' => 'sitemap', 'breadcrumbs' => 'breadcrumbs' ][ $tab ] ?? '';
            if ( $mod && ! rankbix_seo_module( $mod ) ) continue;
            $add( $where, __( 'Settings tab', 'rankbix-seo' ), $set( $tab ), 'settings options' );
        }
        // [ label, tab, focus heading, search words, module or '' ]
        $sections = [
            [ __( 'Homepage SEO title and description', 'rankbix-seo' ), 'general', 'Homepage SEO', 'home front page meta', '' ],
            [ __( 'Title separator', 'rankbix-seo' ), 'general', 'Title Separator', 'dash pipe', '' ],
            [ __( 'Content analysis (focus keyword)', 'rankbix-seo' ), 'general', 'Content Analysis', 'keyword score checks', '' ],
            [ __( 'Title and description templates', 'rankbix-seo' ), 'general', 'Title & Description Templates', 'meta automatic post type variables', '' ],
            [ __( 'SEO box: which post types', 'rankbix-seo' ), 'general', 'SEO Meta Box - Post Types', 'meta box enable custom post type', '' ],
            [ __( 'Image alt and title templates', 'rankbix-seo' ), 'general', 'Image SEO', 'alt text title upload filename', '' ],
            [ __( 'Admin toolbar', 'rankbix-seo' ), 'general', 'Admin Toolbar', 'admin bar score badge alerts', '' ],
            [ __( 'Open Graph and Twitter / X cards', 'rankbix-seo' ), 'social', 'Open Graph', 'og facebook twitter x card default share image', '' ],
            [ __( 'Social accounts', 'rankbix-seo' ), 'social', 'Social Accounts', 'facebook twitter instagram linkedin youtube profiles', '' ],
            [ __( 'Organization or person (Knowledge Graph)', 'rankbix-seo' ), 'social', 'Organization / Person', 'logo knowledge graph schema company founder alternate name description', '' ],
            [ __( 'Local business details', 'rankbix-seo' ), 'local', 'Local Business Schema', 'address phone opening hours map schema', '' ],
            [ __( 'Sitemap status', 'rankbix-seo' ), 'sitemap', 'Sitemap Status', 'xml sitemap url', 'sitemap' ],
            [ __( 'Exclude post types from the sitemap', 'rankbix-seo' ), 'sitemap', 'Exclude Post Types', 'xml hide remove', 'sitemap' ],
            [ __( 'Exclude taxonomies from the sitemap', 'rankbix-seo' ), 'sitemap', 'Exclude Taxonomies', 'categories tags product categories hide remove', 'sitemap' ],
            [ __( 'Sitemap settings', 'rankbix-seo' ), 'sitemap', 'Sitemap Settings', 'xml html news format', 'sitemap' ],
            [ __( 'Breadcrumb separator and home label', 'rankbix-seo' ), 'breadcrumbs', 'Display Settings', 'navigation trail', 'breadcrumbs' ],
            [ __( 'Breadcrumb shortcode and block', 'rankbix-seo' ), 'breadcrumbs', 'Usage', 'shortcode php template block', 'breadcrumbs' ],
            [ __( 'Site verification (Google, Bing, Pinterest, Yandex)', 'rankbix-seo' ), 'advanced', 'Site Verification Tags', 'search console webmaster meta tag verify', '' ],
            [ __( 'RSS feed source link', 'rankbix-seo' ), 'advanced', 'RSS Feed', 'feed scraper appeared first', '' ],
            [ __( 'llms.txt file', 'rankbix-seo' ), 'robots', 'LLMs.txt', 'ai crawlers chatgpt llm', 'llmstxt' ],
            [ __( 'Noindex search, author and date pages', 'rankbix-seo' ), 'robots', 'Auto-noindex Archive Pages', 'archive index thin', '' ],
            [ __( 'Redirect attachment pages', 'rankbix-seo' ), 'robots', 'Attachment Pages', 'media image attachment 301', '' ],
            [ __( 'Search snippet controls', 'rankbix-seo' ), 'robots', 'Search Snippet Controls', 'max snippet image preview video', '' ],
            [ __( 'Noindex a post type', 'rankbix-seo' ), 'robots', 'Noindex by Post Type', 'hide from google custom post type', '' ],
            [ __( 'Noindex a taxonomy', 'rankbix-seo' ), 'robots', 'Noindex by Taxonomy', 'category tag hide from google', '' ],
            [ __( 'Noindex thin content', 'rankbix-seo' ), 'robots', 'Auto-noindex Thin Content', 'word count short posts', '' ],
            [ __( 'AI API keys', 'rankbix-seo' ), 'tools', 'API Keys', 'openai chatgpt claude anthropic gemini groq cohere openrouter deepseek key', '' ],
            [ __( 'Preferred AI models', 'rankbix-seo' ), 'tools', 'Preferred AI Models', 'gpt model default', '' ],
            [ __( 'IndexNow key', 'rankbix-seo' ), 'tools', 'IndexNow', 'bing yandex ping key file', 'indexnow' ],
            [ __( 'Broken link checker', 'rankbix-seo' ), 'tools', 'Broken Link Checker', 'dead links scan', 'broken_links' ],
            [ __( 'Export or import settings', 'rankbix-seo' ), 'tools', 'Export and Import Settings', 'backup move copy json migrate', '' ],
            [ __( 'Keep or delete data on uninstall', 'rankbix-seo' ), 'tools', 'Data Retention on Uninstall', 'remove clean uninstall', '' ],
        ];
        foreach ( $sections as [ $label, $tab, $focus, $words, $mod ] ) {
            if ( ! isset( $tab_name[ $tab ] ) ) continue;
            if ( $mod && ! rankbix_seo_module( $mod ) ) continue;
            if ( in_array( $tab, [ 'sitemap', 'breadcrumbs' ], true ) && ! rankbix_seo_module( $tab ) ) continue;
            $add( $label, $tab_name[ $tab ], $set( $tab, $focus ), $words, $focus );
        }
        // Tabs and sections of the other screens: [ label, page, extra query or #anchor, where, words, focus ]
        $screens = [
            [ __( 'Bulk SEO Editor', 'rankbix-seo' ), 'rankbix-seo-content', '&tab=bulk', __( 'Content Manager', 'rankbix-seo' ), 'bulk edit titles descriptions focus keyword noindex', '' ],
            [ __( 'Import SEO data', 'rankbix-seo' ), 'rankbix-seo-content', '&tab=import', __( 'Content Manager', 'rankbix-seo' ), 'import yoast rank math aioseo seopress migrate switch', '' ],
            [ __( 'Add a redirect', 'rankbix-seo' ), 'rankbix-seo-redirections', '', __( 'Redirections', 'rankbix-seo' ), '301 302 307 410 move url', 'Add New Redirect' ],
            [ __( 'Import or export redirects (CSV)', 'rankbix-seo' ), 'rankbix-seo-redirections', '', __( 'Redirections', 'rankbix-seo' ), 'csv upload download backup', 'Import / Export' ],
            [ __( '404 log', 'rankbix-seo' ), 'rankbix-seo-404-monitor', '', __( '404 Monitor', 'rankbix-seo' ), 'not found errors broken urls', '' ],
            [ __( 'Fill missing image alt text', 'rankbix-seo' ), 'rankbix-seo-image-audit', '', __( 'Image SEO', 'rankbix-seo' ), 'alt audit images media accessibility', '' ],
            [ __( 'Generate a post with AI', 'rankbix-seo' ), 'rankbix-seo-ai-content', '&tab=generate', __( 'AI Content', 'rankbix-seo' ), 'write draft article keyword', '' ],
            [ __( 'Queue several posts', 'rankbix-seo' ), 'rankbix-seo-ai-content', '&tab=generate', __( 'AI Content', 'rankbix-seo' ), 'schedule queue keywords cron', 'Queue several posts' ],
            [ __( 'AI history and logs', 'rankbix-seo' ), 'rankbix-seo-ai-content', '&tab=history', __( 'AI Content', 'rankbix-seo' ), 'jobs log retry failed queued', '' ],
            [ __( 'AI content defaults', 'rankbix-seo' ), 'rankbix-seo-ai-content', '&tab=content', __( 'AI Content', 'rankbix-seo' ), 'brand tone language length images faq prompt', '' ],
            [ __( 'AI connection test', 'rankbix-seo' ), 'rankbix-seo-ai-content', '&tab=providers', __( 'AI Content', 'rankbix-seo' ), 'test api key provider model', '' ],
            [ __( 'Scripts in the header', 'rankbix-seo' ), 'rankbix-seo-header-footer', '', __( 'Header & Footer', 'rankbix-seo' ), 'google analytics gtag tag manager pixel head code', 'Scripts in Header' ],
            [ __( 'Scripts in the body', 'rankbix-seo' ), 'rankbix-seo-header-footer', '', __( 'Header & Footer', 'rankbix-seo' ), 'gtm noscript body open code', 'Scripts in Body' ],
            [ __( 'Scripts in the footer', 'rankbix-seo' ), 'rankbix-seo-header-footer', '', __( 'Header & Footer', 'rankbix-seo' ), 'footer code chat widget', 'Scripts in Footer' ],
            [ __( 'Cookie bar settings', 'rankbix-seo' ), 'rankbix-seo-cookie-bar', '', __( 'Cookie Bar', 'rankbix-seo' ), 'gdpr consent banner message', 'Cookie Bar Settings' ],
            [ __( 'Cookie bar: Consent Mode and Matomo', 'rankbix-seo' ), 'rankbix-seo-cookie-bar', '', __( 'Cookie Bar', 'rankbix-seo' ), 'google consent mode v2 matomo integrations', 'Integrations' ],
            [ __( 'Cookie bar appearance', 'rankbix-seo' ), 'rankbix-seo-cookie-bar', '', __( 'Cookie Bar', 'rankbix-seo' ), 'colours position text button', 'Appearance' ],
            [ __( 'Duplicate page settings', 'rankbix-seo' ), 'rankbix-seo-duplicate', '', __( 'Duplicate Page', 'rankbix-seo' ), 'clone copy post', '' ],
            [ __( 'Turn modules on or off', 'rankbix-seo' ), 'rankbix-seo-modules', '', __( 'Features', 'rankbix-seo' ), 'enable disable features modules', '' ],
        ];
        /**
         * Filter the tabs and sections of Rank Bix screens the search can open (Pro adds its own).
         *
         * @param array $screens Each: [ label, page slug, extra query (&tab=...) or #anchor, where, search words, heading to highlight ].
         */
        $screens = (array) apply_filters( 'rankbix_seo_command_screens', $screens );
        foreach ( $screens as $row ) {
            [ $label, $slug, $extra, $where, $words ] = $row;
            $focus = (string) ( $row[5] ?? '' );
            if ( ! isset( $pages[ $slug ] ) ) continue; // module off or Pro screen without Pro
            if ( ! $is_admin && false !== strpos( (string) $extra, 'tab=import' ) ) continue;
            $hash = '';
            if ( 0 === strpos( (string) $extra, '#' ) ) { $hash = $extra; $extra = ''; }
            $url = admin_url( 'admin.php?page=' . $slug . $extra );
            if ( '' !== $focus ) $url = add_query_arg( 'rbs_focus', rawurlencode( $focus ), $url );
            $add( $label, $where, $url . $hash, $words, $focus );
        }
        if ( rankbix_seo_module( 'sitemap' ) ) {
            $items[] = [ 't' => __( 'View your XML sitemap', 'rankbix-seo' ), 'w' => __( 'Your site', 'rankbix-seo' ), 'u' => home_url( '/sitemap_index.xml' ), 'k' => 'xml open' ];
        }
        $items[] = [ 't' => __( 'Documentation', 'rankbix-seo' ), 'w' => 'rankbix.com', 'u' => 'https://rankbix.com/docs/', 'k' => 'help guide how' ];
        /**
         * Filter what the Rank Bix search (Ctrl K) can jump to.
         *
         * @param array $items Each: t (name), w (where it is), u (URL), k (optional extra search words),
         *                     s (1 for a menu screen, which WordPress 6.9+ already lists in its own palette).
         */
        return (array) apply_filters( 'rankbix_seo_command_items', $items );
    }

    /** Link that opens the right screen and highlights the field ("Show me" guide). */
    public static function guide_url( string $key ): string {
        $pages = [
            'home_title' => 'admin.php?page=rankbix-seo-settings&rbs_guide=home_title#general',
            'og_image'   => 'admin.php?page=rankbix-seo-settings&rbs_guide=og_image#social',
            'sitemap'    => 'admin.php?page=rankbix-seo-modules&rbs_guide=sitemap',
            'import'     => 'admin.php?page=rankbix-seo-content&tab=import&rbs_guide=import',
        ];
        return admin_url( $pages[ $key ] );
    }

    private function guide( string $key, string $page ): ?array {
        $save_settings = [
            'target' => '.rbs-settings-save-bar',
            'title'  => __( 'Save your changes', 'rankbix-seo' ),
            'text'   => __( 'Click Save Settings. The checklist on the dashboard ticks this step off automatically.', 'rankbix-seo' ),
        ];
        $static_front = 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' );

        $guides = [
            'home_title' => [
                'page'  => 'rankbix-seo-settings',
                'tab'   => 'general',
                'steps' => $static_front
                    ? [ [
                        'target' => '.rbs-info-banner-btn',
                        'title'  => __( 'Your homepage is a page', 'rankbix-seo' ),
                        'text'   => __( 'Its SEO title is set in the page editor. Click Edit, then fill in SEO Title in the Rank Bix box below the content.', 'rankbix-seo' ),
                    ] ]
                    : [
                        [
                            'target'  => 'input[name="rankbix_seo_home_title"]',
                            'closest' => '.rankbix-seo-field',
                            'title'   => __( 'Type your homepage title', 'rankbix-seo' ),
                            'text'    => __( 'This is the blue link people click in Google. Aim for 50 to 60 characters and put your main keyword near the start.', 'rankbix-seo' ),
                        ],
                        $save_settings,
                    ],
            ],
            'og_image' => [
                'page'  => 'rankbix-seo-settings',
                'tab'   => 'social',
                'steps' => [
                    [
                        'target'  => '#rankbix_seo_og_preview',
                        'closest' => '.rankbix-seo-field',
                        'title'   => __( 'Pick a default share image', 'rankbix-seo' ),
                        'text'    => __( 'Shown on Facebook, LinkedIn and X when a post has no featured image. Click Choose Image. 1200 x 630 px works best.', 'rankbix-seo' ),
                    ],
                    $save_settings,
                ],
            ],
            'sitemap' => [
                'page'  => 'rankbix-seo-modules',
                'steps' => [
                    [
                        'targets' => [
                            '.rankbix-pro-card[data-slug="sitemap"]',
                            '.rbs-module-card:has(input[type="checkbox"][name="rankbix_seo_modules[sitemap]"])',
                        ],
                        'title'   => __( 'Switch on XML Sitemap', 'rankbix-seo' ),
                        'text'    => __( 'Flip the toggle so search engines can find every post and page on your site.', 'rankbix-seo' ),
                    ],
                    [
                        'target' => 'form[action="options.php"] p.submit',
                        'title'  => __( 'Save your changes', 'rankbix-seo' ),
                        'text'   => __( 'Click Save Changes to turn the sitemap on.', 'rankbix-seo' ),
                    ],
                ],
            ],
            'import' => [
                'page'  => 'rankbix-seo-content',
                'steps' => [
                    [
                        'target' => '.rankbix-seo-import-card',
                        'title'  => __( 'Bring your old SEO data across', 'rankbix-seo' ),
                        'text'   => __( 'Click Preview to see what will be copied, then Import. Nothing is deleted from your old plugin.', 'rankbix-seo' ),
                    ],
                ],
            ],
        ];

        if ( ! isset( $guides[ $key ] ) || $guides[ $key ]['page'] !== $page ) return null;
        return [
            'label' => __( 'Setup guide', 'rankbix-seo' ),
            'tab'   => $guides[ $key ]['tab'] ?? '',
            'steps' => $guides[ $key ]['steps'],
        ];
    }

    public function ajax_delete_robots(): void {
        check_ajax_referer( 'rankbix_seo_robots_file', 'nonce' );
        // Deleting a server file: administrators only (not roles given SEO settings), network admins on multisite.
        if ( ! rankbix_seo_can( 'settings' ) || ! rankbix_seo_can_edit_server_files() ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', 'rankbix-seo' ) ] );
        }
        $path = ABSPATH . 'robots.txt';
        if ( ! file_exists( $path ) ) {
            wp_send_json_error( [ 'message' => __( 'File does not exist.', 'rankbix-seo' ) ] );
        }
        wp_delete_file( $path );
        if ( file_exists( $path ) ) {
            wp_send_json_error( [ 'message' => __( 'Could not delete robots.txt. Check file-system permissions.', 'rankbix-seo' ) ] );
        }
        wp_send_json_success( [ 'message' => __( 'robots.txt deleted. WordPress will now serve a virtual robots.txt.', 'rankbix-seo' ) ] );
    }

    public function add_menu(): void {
        $svg = RankBixSEO_Icons::menu_icon();
        add_menu_page( __('Rank Bix SEO','rankbix-seo'), __('Rank Bix SEO','rankbix-seo'), 'manage_options', 'rankbix-seo', [ $this, 'render_dashboard' ], $svg, 59 );
        add_submenu_page( 'rankbix-seo', __('Dashboard','rankbix-seo'),      __('Dashboard','rankbix-seo'),      'manage_options', 'rankbix-seo',               [ $this, 'render_dashboard' ] );
        // Combined Content Tools page (Bulk Editor + Import)
        add_submenu_page( 'rankbix-seo', __( 'Content Manager', 'rankbix-seo' ), __( 'Content Manager', 'rankbix-seo' ), rankbix_seo_cap( 'bulk_editor' ), 'rankbix-seo-content', [ $this, 'render_content_page' ] );
        if ( rankbix_seo_module( 'redirections' ) ) {
            add_submenu_page( 'rankbix-seo', __('Redirections','rankbix-seo'), __('Redirections','rankbix-seo'), rankbix_seo_cap( 'redirections' ), 'rankbix-seo-redirections', [ $this, 'render_redirections_page' ] );
        }
        if ( rankbix_seo_module( 'header_footer' ) ) {
            add_submenu_page( 'rankbix-seo', __( 'Header & Footer', 'rankbix-seo' ), __( 'Header & Footer', 'rankbix-seo' ), 'unfiltered_html', 'rankbix-seo-header-footer', [ 'RankBixSEO_HeaderFooter', 'render_page' ] );
        }
        if ( rankbix_seo_module( 'ai_content', false ) ) {
            add_submenu_page( 'rankbix-seo', __( 'AI Content', 'rankbix-seo' ), __( 'AI Content', 'rankbix-seo' ), 'manage_options', 'rankbix-seo-ai-content', [ 'RankBixSEO_AI_Content', 'render_page' ] );
        }
        if ( rankbix_seo_module( 'cookiebar', false ) ) {
            add_submenu_page( 'rankbix-seo', __( 'Cookie Bar', 'rankbix-seo' ), __( 'Cookie Bar', 'rankbix-seo' ), 'manage_options', 'rankbix-seo-cookie-bar', [ 'RankBixSEO_CookieBar', 'render_page' ] );
        }
        // 404 Monitor page
        if ( rankbix_seo_module( '404_monitor' ) ) {
            add_submenu_page( 'rankbix-seo', __( '404 Monitor', 'rankbix-seo' ), __( '404 Monitor', 'rankbix-seo' ), rankbix_seo_cap( '404_monitor' ), 'rankbix-seo-404-monitor', [ $this, 'render_404_monitor_page' ] );
        }
        if ( rankbix_seo_module( 'duplicate' ) ) {
            add_submenu_page( 'rankbix-seo', __('Duplicate Page','rankbix-seo'), __('Duplicate Page','rankbix-seo'), 'manage_options', 'rankbix-seo-duplicate', [ $this, 'render_duplicate_page' ] );
        }
        if ( ! class_exists( 'RankBixPro_Loader' ) ) {
            add_submenu_page( 'rankbix-seo', __( 'Features', 'rankbix-seo' ), __( 'Features', 'rankbix-seo' ), 'manage_options', 'rankbix-seo-modules', [ $this, 'render_free_modules_page' ] );
        }
        add_submenu_page( 'rankbix-seo', __('Settings','rankbix-seo'),       __('Settings','rankbix-seo'),       rankbix_seo_cap( 'settings' ), 'rankbix-seo-settings',      [ $this, 'render_settings_page' ] );
        // Hidden backward-compat redirects for old URLs:
        if ( rankbix_seo_module( 'sitemap' ) ) {
            add_submenu_page( null, __( 'Sitemap', 'rankbix-seo' ), __( 'Sitemap', 'rankbix-seo' ), 'manage_options', 'rankbix-seo-sitemap', [ $this, 'redirect_sitemap' ] );
        }
        if ( rankbix_seo_module( '404_monitor' ) ) {
            add_submenu_page( null, __( '404 Monitor', 'rankbix-seo' ), __( '404 Monitor', 'rankbix-seo' ), 'manage_options', 'rankbix-seo-404', [ $this, 'redirect_404' ] );
            add_submenu_page( null, __( 'Technical SEO', 'rankbix-seo' ), __( 'Technical SEO', 'rankbix-seo' ), 'manage_options', 'rankbix-seo-technical', [ $this, 'redirect_404' ] );
        }
    }

    public function reorder_menu(): void {
        global $submenu;
        if ( empty( $submenu['rankbix-seo'] ) ) {
            return;
        }

        $desired_order = [
            'rankbix-seo',
            'rankbix-seo-audit',
            'rankbix-seo-gsc',
            'rankbix-seo-content',
            'rankbix-seo-schema',
            'rankbix-seo-image-audit',
            'rankbix-seo-duplicate',
            'rankbix-seo-ai-content',
            'rankbix-seo-redirections',
            'rankbix-seo-404-monitor',
            'rankbix-seo-header-footer',
            'rankbix-seo-cookie-bar',
            'edit.php?post_type=rankbix_location',
            'rankbix-seo-reports',
            'rankbix-seo-role-manager',
            'rankbix-seo-modules',
            'rankbix-seo-settings',
            'rankbix-seo-license',
        ];

        $items   = array_values( $submenu['rankbix-seo'] );
        $indexed = [];
        $hidden  = [];

        foreach ( $items as $item ) {
            $slug = $item[2] ?? '';
            $pos  = array_search( $slug, $desired_order, true );
            if ( $pos !== false ) {
                $indexed[ $pos ] = $item;
            } else {
                $hidden[] = $item;
            }
        }

        ksort( $indexed );
        $submenu['rankbix-seo'] = array_values( array_merge( $indexed, $hidden ) );
    }

    public function add_toolbar_menu( WP_Admin_Bar $wp_admin_bar ): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $icon   = '<img class="rankbix-seo-toolbar-icon" src="' . esc_url( RANKBIX_SEO_URL . 'assets/images/menu-icon.svg' ) . '" width="12" height="32" style="width: 12px;height: 32px;vertical-align: top;margin: 0px 5px;" alt="">';
        $alerts = $this->get_seo_alerts();
        $nav_dot = ! empty( $alerts ) ? ' <span class="rankbix-seo-nav-dot"></span>' : '';

        // ── Score badge ───────────────────────────────────────────────────────────
        $rbx_score_pid = 0;
        if ( ! is_admin() && is_singular() ) {
            $rbx_score_pid = (int) get_queried_object_id();
        } elseif ( is_admin() ) {
            $rbx_screen = get_current_screen();
            if ( $rbx_screen && $rbx_screen->base === 'post' && isset( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $rbx_score_pid = (int) $_GET['post']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            }
        }
        $rbx_score_badge = '';
        $rbx_raw_content = wp_strip_all_tags( strip_shortcodes( (string) get_post_field( 'post_content', $rbx_score_pid ) ) );
        if ( $rbx_score_pid > 0 && ! get_option( 'rankbix_seo_toolbar_score_hidden', 0 ) && RankBixSEO_ContentExtract::word_count( $rbx_raw_content ) >= 50 ) {
            $rbx_stored = (int) apply_filters( 'rankbix_seo_calculate_post_score', 0, $rbx_score_pid );
            $rbx_has_kw = (bool) get_post_meta( $rbx_score_pid, '_rankbix_seo_focus_keyword', true );
            $rbx_pill   = 'display:inline-flex;align-items:center;justify-content:center;vertical-align:middle;margin-left:6px;padding:2px 8px;border-radius:20px;min-width:22px;font-size:11px;font-weight:800;line-height:1;color:#fff;box-shadow:0 1px 3px rgba(0,0,0,.4);pointer-events:none;';
            if ( $rbx_stored > 0 ) {
                $rbx_bg  = $rbx_stored >= 70 ? '#27ae60' : ( $rbx_stored >= 40 ? '#e67e22' : '#c0392b' );
                $rbx_score_badge = ' <span style="' . $rbx_pill . 'background:' . $rbx_bg . ';">' . $rbx_stored . '</span>';
            } elseif ( $rbx_has_kw ) {
                $rbx_score_badge = ' <span style="' . $rbx_pill . 'background:#e67e22;font-size:8px;">&#9679;</span>';
            }
        }
        $wp_admin_bar->add_node( [
            'id'    => 'rankbix-seo-toolbar',
            'title' => $icon . ' Rank Bix SEO' . $nav_dot . $rbx_score_badge,
            'href'  => admin_url( 'admin.php?page=rankbix-seo' ),
            'meta'  => [ 'class' => 'rankbix-seo-toolbar-root' ],
        ] );

        // Resolve current post ID early  -  used by Duplicate and Mark this page.
        $mark_post_id = 0;
        if ( ! is_admin() && is_singular() ) {
            $mark_post_id = (int) get_queried_object_id();
        } elseif ( is_admin() ) {
            $screen = get_current_screen();
            if ( $screen && $screen->base === 'post' && isset( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $mark_post_id = (int) $_GET['post']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            }
        }

        // ── Dashboard + Settings ──────────────────────────────────────────────
        foreach ( [
            'rankbix-seo-toolbar-dashboard' => [ __( 'Dashboard', 'rankbix-seo' ), 'rankbix-seo' ],
            'rankbix-seo-toolbar-settings'  => [ __( 'Settings', 'rankbix-seo' ),  'rankbix-seo-settings' ],
        ] as $id => [ $label, $page ] ) {
            $wp_admin_bar->add_node( [
                'parent' => 'rankbix-seo-toolbar',
                'id'     => $id,
                'title'  => $label,
                'href'   => admin_url( 'admin.php?page=' . $page ),
            ] );
        }

        // ── Duplicate  -  top-level, shown after Settings when applicable ───────
        if ( $mark_post_id > 0 && class_exists( 'RankBixSEO_Duplicate' ) ) {
            // Same rules as every other Duplicate link, and shown only when "Admin bar" is a chosen location.
            $rbx_dup_post = get_post( $mark_post_id );
            $rbx_dup_url  = $rbx_dup_post instanceof WP_Post ? RankBixSEO_Duplicate::admin_bar_url( $rbx_dup_post ) : '';
            if ( '' !== $rbx_dup_url ) {
                $wp_admin_bar->add_node( [
                    'parent' => 'rankbix-seo-toolbar',
                    'id'     => 'rankbix-seo-toolbar-duplicate',
                    'title'  => esc_html( (string) get_option( RankBixSEO_Duplicate::OPTION_LINK_TITLE, __( 'Duplicate', 'rankbix-seo' ) ) ?: __( 'Duplicate', 'rankbix-seo' ) ),
                    'href'   => esc_url( $rbx_dup_url ),
                ] );
            }
        }

        // ── Remaining nav links ───────────────────────────────────────────────
        $items = [];
        if ( rankbix_seo_module( 'redirections' ) ) {
            $items['rankbix-seo-toolbar-redirections'] = [ __( 'Redirections', 'rankbix-seo' ), 'rankbix-seo-redirections' ];
        }
        if ( rankbix_seo_module( '404_monitor' ) ) {
            $items['rankbix-seo-toolbar-404-monitor'] = [ __( '404 Monitor', 'rankbix-seo' ), 'rankbix-seo-404-monitor' ];
        }
        if ( rankbix_seo_module( 'header_footer' ) ) {
            $items['rankbix-seo-toolbar-header-footer'] = [ __( 'Header & Footer', 'rankbix-seo' ), 'rankbix-seo-header-footer' ];
        }
        if ( rankbix_seo_module( 'cookiebar', false ) ) {
            $items['rankbix-seo-toolbar-cookie-bar'] = [ __( 'Cookie Bar', 'rankbix-seo' ), 'rankbix-seo-cookie-bar' ];
        }
        $items['rankbix-seo-toolbar-content'] = [ __( 'Content Manager', 'rankbix-seo' ), 'rankbix-seo-content' ];

        foreach ( $items as $id => [ $label, $page ] ) {
            $wp_admin_bar->add_node( [
                'parent' => 'rankbix-seo-toolbar',
                'id'     => $id,
                'title'  => $label,
                'href'   => admin_url( 'admin.php?page=' . $page ),
            ] );
        }

        // Current page URL for external tool links  -  falls back to home on admin screens.
        $current_url = is_admin() ? home_url( '/' ) : ( is_singular() ? get_permalink() : home_url( '/' ) );

        // ── "Mark this page" submenu ──────────────────────────────────────────
        if ( $mark_post_id > 0 && get_post( $mark_post_id ) ) {
            $rbx_is_noindex  = get_post_meta( $mark_post_id, '_rankbix_seo_noindex',        true ) === '1';
            $rbx_is_nofollow = get_post_meta( $mark_post_id, '_rankbix_seo_nofollow',       true ) === '1';
            $rbx_is_pillar   = get_post_meta( $mark_post_id, '_rankbix_seo_cornerstone', true ) === '1';
            $rbx_mark_url    = function( string $act ) use ( $mark_post_id ): string {
                return esc_url( add_query_arg( [
                    'rankbix_seo_toolbar_action' => $act,
                    'post_id'                    => $mark_post_id,
                    '_wpnonce'                   => wp_create_nonce( 'rankbix_seo_toolbar_mark_' . $act . '_' . $mark_post_id ),
                ] ) );
            };
            $rbx_tick  = '<span class="rbx-mark-check" style="color:#16a34a;font-weight:700;margin-right:6px;display:inline-block;width:14px;text-align:center;vertical-align:middle;line-height:1;flex-shrink:0;">&#10003;</span>';
            $rbx_empty = '<span class="rbx-mark-check" style="color:#16a34a;font-weight:700;margin-right:6px;display:inline-block;width:14px;text-align:center;vertical-align:middle;line-height:1;flex-shrink:0;visibility:hidden;">&#10003;</span>';
            $wp_admin_bar->add_node( [
                'parent' => 'rankbix-seo-toolbar',
                'id'     => 'rankbix-seo-toolbar-mark',
                'title'  => __( 'Mark this page', 'rankbix-seo' ),
                'href'   => false,
            ] );
            $wp_admin_bar->add_node( [
                'parent' => 'rankbix-seo-toolbar-mark',
                'id'     => 'rankbix-seo-toolbar-mark-pillar',
                'title'  => ( $rbx_is_pillar ? $rbx_tick : $rbx_empty ) . __( 'Cornerstone', 'rankbix-seo' ),
                'href'   => $rbx_mark_url( 'pillar_content' ),
                'meta'   => [ 'class' => 'rankbix-seo-toolbar-mark-item' ],
            ] );
            $wp_admin_bar->add_node( [
                'parent' => 'rankbix-seo-toolbar-mark',
                'id'     => 'rankbix-seo-toolbar-mark-noindex',
                'title'  => ( $rbx_is_noindex ? $rbx_tick : $rbx_empty ) . __( 'NoIndex', 'rankbix-seo' ),
                'href'   => $rbx_mark_url( 'noindex' ),
                'meta'   => [ 'class' => 'rankbix-seo-toolbar-mark-item' ],
            ] );
            $wp_admin_bar->add_node( [
                'parent' => 'rankbix-seo-toolbar-mark',
                'id'     => 'rankbix-seo-toolbar-mark-nofollow',
                'title'  => ( $rbx_is_nofollow ? $rbx_tick : $rbx_empty ) . __( 'NoFollow', 'rankbix-seo' ),
                'href'   => $rbx_mark_url( 'nofollow' ),
                'meta'   => [ 'class' => 'rankbix-seo-toolbar-mark-item' ],
            ] );
        }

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
            'rankbix-seo-ext-linkedin' => [ // refreshes LinkedIn's cached preview (title, description, image)
                __( 'LinkedIn Post Inspector', 'rankbix-seo' ),
                'https://www.linkedin.com/post-inspector/inspect/' . rawurlencode( $current_url ),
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

    public function ajax_toolbar_mark(): void {
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( null, 403 );

        $action  = sanitize_key( wp_unslash( $_POST['rbx_action'] ?? '' ) );
        $post_id = absint( wp_unslash( $_POST['post_id'] ?? 0 ) );
        $nonce   = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

        if ( ! wp_verify_nonce( $nonce, 'rankbix_seo_toolbar_mark_' . $action . '_' . $post_id ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed.' ], 403 );
        }
        if ( ! get_post( $post_id ) ) wp_send_json_error( null, 404 );

        $meta_map = [
            'pillar_content' => '_rankbix_seo_cornerstone',
            'noindex'        => '_rankbix_seo_noindex',
            'nofollow'       => '_rankbix_seo_nofollow',
        ];
        if ( ! array_key_exists( $action, $meta_map ) ) wp_send_json_error( null, 400 );

        $meta_key = $meta_map[ $action ];
        $current  = get_post_meta( $post_id, $meta_key, true );
        $new_val  = $current === '1' ? '0' : '1';
        update_post_meta( $post_id, $meta_key, $new_val );

        wp_send_json_success( [ 'active' => $new_val === '1', 'action' => $action ] );
    }

    public function output_toolbar_mark_assets(): void {
        if ( ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) return;
        $ajax = esc_url( admin_url( 'admin-ajax.php' ) );
        ?>
<style id="rbx-toolbar-mark-css">
#wpadminbar .rankbix-seo-toolbar-mark-item > a.ab-item {
    display: flex !important;
    align-items: center !important;
}
</style>
<script id="rbx-toolbar-mark-js">
(function () {
    var ajaxUrl = '<?php echo esc_js( $ajax ); ?>';
    var markIds = [
        'wp-admin-bar-rankbix-seo-toolbar-mark-pillar',
        'wp-admin-bar-rankbix-seo-toolbar-mark-noindex',
        'wp-admin-bar-rankbix-seo-toolbar-mark-nofollow'
    ];
    // capture phase  -  fires before WP admin bar's own click handlers
    document.addEventListener('click', function (e) {
        var target = e.target;
        var link   = target.closest ? target.closest('a.ab-item') : null;
        if ( ! link ) return;
        var li = link.parentElement;
        if ( ! li || markIds.indexOf(li.id) === -1 ) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        var href = link.href || '';
        var qs;
        try { qs = new URL(href); } catch (err) { return; }
        var action = qs.searchParams.get('rankbix_seo_toolbar_action');
        var postId = qs.searchParams.get('post_id');
        var nonce  = qs.searchParams.get('_wpnonce');
        if ( ! action || ! postId || ! nonce ) return;
        link.style.opacity = '0.5';
        fetch(ajaxUrl, {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=rankbix_seo_toolbar_mark'
                + '&rbx_action='  + encodeURIComponent(action)
                + '&post_id='     + encodeURIComponent(postId)
                + '&_wpnonce='    + encodeURIComponent(nonce)
        }).then(function (r) { return r.json(); }).then(function (data) {
            link.style.opacity = '';
            if ( data && data.success ) {
                var span = link.querySelector('.rbx-mark-check');
                if ( span ) span.style.visibility = data.data.active ? 'visible' : 'hidden';
            }
        }).catch(function () { link.style.opacity = ''; });
    }, true); // true = capture phase
}());
</script>
        <?php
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
        $rbs_front_is_page = get_option( 'show_on_front' ) === 'page';
        $rbs_front_page_id = (int) get_option( 'page_on_front' );
        if ( $rbs_front_is_page && $rbs_front_page_id ) {
            if ( ! trim( (string) get_post_meta( $rbs_front_page_id, '_rankbix_seo_title', true ) ) ) {
                $alerts[] = [
                    'id'    => 'rankbix-seo-alert-home-title',
                    'label' => __( 'SEO: No Home Title', 'rankbix-seo' ),
                    'tip'   => sprintf(
                        /* translators: %s: static front page title */
                        __( 'Your homepage is a static page ("%s") with no SEO title. Edit the page and set it in the SEO meta box.', 'rankbix-seo' ),
                        get_the_title( $rbs_front_page_id )
                    ),
                    'href'  => get_edit_post_link( $rbs_front_page_id, 'raw' ) ?: admin_url( 'admin.php?page=rankbix-seo-settings#general' ),
                ];
            }
        } elseif ( ! get_option( 'rankbix_seo_home_title' ) ) {
            $alerts[] = [
                'id'    => 'rankbix-seo-alert-home-title',
                'label' => __( 'SEO: No Home Title', 'rankbix-seo' ),
                'tip'   => __( 'Your homepage SEO title is empty. Set it in Rank Bix SEO → Settings → General.', 'rankbix-seo' ),
                'href'  => admin_url( 'admin.php?page=rankbix-seo-settings#general' ),
            ];
        }
        if ( ! rankbix_seo_module( 'sitemap' ) ) {
            $alerts[] = [
                'id'    => 'rankbix-seo-alert-sitemap',
                'label' => __( 'SEO: Sitemap Off', 'rankbix-seo' ),
                'tip'   => __( 'Your XML sitemap is disabled. Turn on the XML Sitemap module in Features so search engines can discover your pages.', 'rankbix-seo' ),
                // The module is off, so its settings tab cannot switch it back on: go to its Features toggle.
                'href'  => self::guide_url( 'sitemap' ),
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
            /* Themes and plugins style every img (display:block, height:auto, max-width:100%, borders): that put
               the icon on its own line and pushed "Rank Bix SEO" below the toolbar. */
            #wpadminbar #wp-admin-bar-rankbix-seo-toolbar > .ab-item { white-space: nowrap !important; }
            #wpadminbar img.rankbix-seo-toolbar-icon {
                display: inline-block !important;
                float: none !important;
                position: static !important;
                width: 12px !important;
                height: 32px !important;
                min-width: 0 !important;
                max-width: none !important;
                max-height: none !important;
                margin: 0 5px !important;
                padding: 0 !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                background: none !important;
                vertical-align: top !important;
                object-fit: contain !important;
                opacity: 1 !important;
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
            'rankbix_seo_separator', 'rankbix_seo_site_description',
            'rankbix_seo_twitter_card',
            'rankbix_seo_noindex_archives', 'rankbix_seo_noindex_search', 'rankbix_seo_breadcrumb_sep',
            'rankbix_seo_breadcrumb_home_label', 'rankbix_seo_breadcrumb_prefix',
            'rankbix_seo_schema_type', 'rankbix_seo_local_name', 'rankbix_seo_local_type',
            'rankbix_seo_local_phone', 'rankbix_seo_local_address', 'rankbix_seo_local_city', 'rankbix_seo_local_postcode',
            'rankbix_seo_local_country', 'rankbix_seo_local_lat', 'rankbix_seo_local_lng',
            'rankbix_seo_sitemap_enabled', 'rankbix_seo_sitemap_format', 'rankbix_seo_keyword_analysis',
            'rankbix_seo_img_alt_template', 'rankbix_seo_img_title_template',
            'rankbix_seo_twitter_site', 'rankbix_seo_fb_app_id',
            'rankbix_seo_noindex_author', 'rankbix_seo_noindex_date', 'rankbix_seo_noindex_attachment', 'rankbix_seo_attachment_redirect', 'rankbix_seo_rss_source_link',
            'rankbix_seo_max_snippet', 'rankbix_seo_max_image_preview', 'rankbix_seo_max_video_preview',
            'rankbix_seo_org_type', 'rankbix_seo_org_name', 'rankbix_seo_org_url', 'rankbix_seo_org_alt_name',
        ];
        foreach ( $text_options as $opt ) {
            register_setting( 'rankbix_seo_group', $opt, [ 'sanitize_callback' => 'sanitize_text_field' ] );
        }

        // Global noindex by post type and taxonomy  -  registered dynamically.
        foreach ( get_post_types( [ 'public' => true ] ) as $pt_slug ) {
            register_setting( 'rankbix_seo_group', 'rankbix_seo_noindex_pt_' . $pt_slug, [
                'sanitize_callback' => 'sanitize_text_field',
            ] );
        }
        foreach ( get_taxonomies( [ 'public' => true ] ) as $tax_slug ) {
            register_setting( 'rankbix_seo_group', 'rankbix_seo_noindex_tax_' . $tax_slug, [
                'sanitize_callback' => 'sanitize_text_field',
            ] );
        }

        // Default OG image stored as attachment ID
        register_setting( 'rankbix_seo_group', 'rankbix_seo_og_default_image', [ 'sanitize_callback' => 'absint' ] );


        // Delete all data on uninstall  -  default 0 (No) so accidental uninstalls never lose data
        register_setting( 'rankbix_seo_group', 'rankbix_seo_delete_on_uninstall', [ 'sanitize_callback' => 'absint' ] );

        // Organization logo attachment ID
        register_setting( 'rankbix_seo_group', 'rankbix_seo_org_logo', [ 'sanitize_callback' => 'absint' ] );

        // Sitemap post-type exclusions (serialized array)
        register_setting( 'rankbix_seo_group', 'rankbix_seo_sitemap_exclude_taxonomies', [
            'sanitize_callback' => function( $val ) {
                return is_array( $val ) ? array_map( 'sanitize_key', $val ) : [];
            },
        ] );
        register_setting( 'rankbix_seo_group', 'rankbix_seo_sitemap_exclude_types', [
            'sanitize_callback' => function( $val ) {
                return is_array( $val ) ? array_map( 'sanitize_key', $val ) : [];
            },
        ] );

        // Organization social profiles (one URL per line)
        register_setting( 'rankbix_seo_group', 'rankbix_seo_org_social', [ 'sanitize_callback' => 'sanitize_textarea_field' ] );
        register_setting( 'rankbix_seo_group', 'rankbix_seo_org_description', [ 'sanitize_callback' => 'sanitize_textarea_field' ] );
        register_setting( 'rankbix_seo_group', 'rankbix_seo_org_founder', [ 'sanitize_callback' => 'absint' ] );

        // Breadcrumb: show post/CPT archive page in trail
        register_setting( 'rankbix_seo_group', 'rankbix_seo_breadcrumb_show_archive', [ 'sanitize_callback' => 'absint' ] );
        // Multi-line / textarea options  -  must use sanitize_textarea_field to preserve content.
        // The whole robots.txt (Robots & Indexing tab). The old extra-rules option is no longer saved from the form.
        register_setting( 'rankbix_seo_group', RankBixSEO_Robots::OPTION, [ 'sanitize_callback' => [ 'RankBixSEO_Robots', 'sanitize' ] ] );
        register_setting( 'rankbix_seo_group', 'rankbix_seo_local_hours', [ 'sanitize_callback' => 'sanitize_textarea_field' ] );
        // Homepage title and description can hold variables (%sep%, %category%...), so they keep "%".
        register_setting( 'rankbix_seo_group', 'rankbix_seo_home_title', [ 'sanitize_callback' => [ 'RankBixSEO_Meta', 'clean_template' ] ] );
        register_setting( 'rankbix_seo_group', 'rankbix_seo_home_description', [ 'sanitize_callback' => [ 'RankBixSEO_Meta', 'clean_template_multiline' ] ] );

        // API keys.
        // The key fields are sent blank unless the user types a new key, so a blank value keeps the saved key.
        // A key is only removed when its "Remove" box is ticked.
        foreach ( RankBixSEO_AI_Client::providers() as $ai ) {
            $opt = $ai['option'];
            register_setting( 'rankbix_seo_group', $opt, [ 'sanitize_callback' => static function ( $v ) use ( $opt ) {
                $v = trim( sanitize_text_field( (string) $v ) );
                if ( '' !== $v ) return $v;
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php checked the settings nonce
                $remove = isset( $_POST['rankbix_seo_remove_key'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['rankbix_seo_remove_key'] ) ) : [];
                return in_array( $opt, $remove, true ) ? '' : (string) get_option( $opt, '' );
            } ] );
        }
        register_setting( 'rankbix_seo_group', RankBixSEO_AI_Client::CUSTOM_URL_OPTION, [ 'sanitize_callback' => function( $v ) {
            return untrailingslashit( esc_url_raw( trim( (string) $v ), [ 'http', 'https' ] ) );
        } ] );

        // Whether to allow sending post content to AI providers for generation (1 = allow, 0 = disallow)
        register_setting( 'rankbix_seo_group', 'rankbix_seo_ai_send_content', [ 'sanitize_callback' => 'absint' ] );

        // Preferred model per provider (site-wide default)
        foreach ( array_keys( RankBixSEO_AI_Client::providers() ) as $slug ) {
            register_setting( 'rankbix_seo_group', 'rankbix_seo_ai_model_' . $slug, [ 'sanitize_callback' => 'sanitize_text_field' ] );
        }

        // Large texts read only for /llms.txt, /robots.txt and this screen: not loaded on every request.
        $big_options = [ 'rankbix_seo_llmstxt_content', 'rankbix_seo_robots_extra', 'rankbix_seo_robots_txt' ];
        add_filter( 'wp_default_autoload_value', static fn( $autoload, $option ) => in_array( $option, $big_options, true ) ? false : $autoload, 10, 2 );
        if ( function_exists( 'wp_set_option_autoload' ) ) {
            $alloptions = wp_load_alloptions();
            foreach ( $big_options as $big ) {
                // once: saved before this version (WordPress 6.4+, checked above; older versions keep loading it)
                if ( isset( $alloptions[ $big ] ) ) call_user_func( 'wp_set_option_autoload', $big, false );
            }
        }

        // Roles given Settings access by an add-on (the Pro Role Manager) may save this form, but the Tools tab
        // options (AI keys and models, sending content to AI, deleting data on uninstall) stay administrator-only:
        // for anyone else their saved values are kept whatever the form sends.
        add_filter( 'option_page_capability_rankbix_seo_group', static fn() => rankbix_seo_cap( 'settings' ) );
        add_filter( 'allowed_options', [ __CLASS__, 'keep_unshown_options' ], PHP_INT_MAX );
        if ( ! current_user_can( 'manage_options' ) ) {
            $admin_only = [ RankBixSEO_AI_Client::CUSTOM_URL_OPTION, 'rankbix_seo_ai_send_content', 'rankbix_seo_delete_on_uninstall' ];
            foreach ( RankBixSEO_AI_Client::providers() as $slug => $ai ) {
                $admin_only[] = $ai['option'];
                $admin_only[] = 'rankbix_seo_ai_model_' . $slug;
            }
            foreach ( $admin_only as $opt ) {
                add_filter( 'pre_update_option_' . $opt, static fn( $value, $old ) => $old, 10, 2 );
            }
        }

        // Webmaster verification codes.
        foreach ( [ 'rankbix_seo_verify_google', 'rankbix_seo_verify_bing', 'rankbix_seo_verify_pinterest', 'rankbix_seo_verify_yandex' ] as $vk ) {
            register_setting( 'rankbix_seo_group', $vk, [ 'sanitize_callback' => 'sanitize_text_field' ] );
        }

        // Duplicate Page settings  -  own group so saving this form doesn't wipe unrelated options.
        // Note: rankbix_seo_duplicate_enabled is no longer registered here  -  the module
        // enabled state is now controlled exclusively via rankbix_seo_modules (Features page).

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
        foreach ( [ 'rankbix_seo_indexnow_enabled', 'rankbix_seo_llmstxt_enabled', 'rankbix_seo_block_ai_crawlers', 'rankbix_seo_404_monitor_enabled', 'rankbix_seo_broken_links_enabled', 'rankbix_seo_toolbar_alerts_enabled', 'rankbix_seo_toolbar_score_hidden' ] as $opt ) {
            register_setting( 'rankbix_seo_group', $opt, [ 'sanitize_callback' => 'absint' ] );
        }
        // Automation settings.
        register_setting( 'rankbix_seo_group', 'rankbix_seo_thin_content_words', [ 'sanitize_callback' => 'absint' ] );
        // llms.txt is Markdown, not HTML: save it as plain text, so a quote line ("> ...") is not stored as "&gt; ...".
        register_setting( 'rankbix_seo_group', 'rankbix_seo_llmstxt_content', [ 'sanitize_callback' => static function ( $v ) {
            return html_entity_decode( sanitize_textarea_field( (string) $v ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        } ] );

        // Title/description templates  -  registered here (admin_init) so options.php saves them correctly.
        $tpl_post_types = get_post_types( [ 'public' => true, '_builtin' => false ] ) + [ 'post' => 'post', 'page' => 'page' ];
        unset( $tpl_post_types['attachment'] );
        foreach ( $tpl_post_types as $pt_name ) {
            register_setting( 'rankbix_seo_group', 'rankbix_seo_tpl_' . $pt_name, [ 'sanitize_callback' => [ 'RankBixSEO_Meta', 'clean_template' ] ] );
            register_setting( 'rankbix_seo_group', 'rankbix_seo_desc_tpl_' . $pt_name, [ 'sanitize_callback' => [ 'RankBixSEO_Meta', 'clean_template' ] ] );
        }
        // clean_text, not sanitize_text_field: that one deletes "%" plus two hex letters, so %category% was saved
        // as "tegory%" and %cf_price% as "_price%".
        register_setting( 'rankbix_seo_group', 'rankbix_seo_tpl_taxonomy', [ 'sanitize_callback' => [ 'RankBixSEO_Meta', 'clean_template' ] ] );

        // Free module toggles  -  only register this group when pro isn't handling it.
        if ( ! class_exists( 'RankBixPro_Loader' ) ) {
            register_setting( 'rankbix_seo_modules_free_group', 'rankbix_seo_modules', [
                'sanitize_callback' => [ $this, 'sanitize_free_modules' ],
            ] );
        }

        // Per-post-type SEO meta box toggle.
        register_setting( 'rankbix_seo_group', 'rankbix_seo_enabled_post_types', [
            'sanitize_callback' => function( $v ) {
                $public   = array_keys( RankBixSEO_Indexing::content_post_types() );
                $filtered = array_filter( array_map( 'sanitize_key', (array) $v ) );
                $result   = array_values( array_intersect( $filtered, $public ) );
                // post and page are always enabled regardless of what was submitted.
                foreach ( [ 'post', 'page' ] as $always ) {
                    if ( ! in_array( $always, $result, true ) ) {
                        array_unshift( $result, $always );
                    }
                }
                return $result;
            },
        ] );

    }


    public function sanitize_array_option( $value ): array {
        if ( ! is_array( $value ) ) {
            return [];
        }

        return array_values( array_filter( array_map( 'sanitize_key', wp_unslash( $value ) ) ) );
    }

    public function enqueue_assets( string $hook ): void {
        $ours = self::our_pages();

        wp_enqueue_style( 'rankbix-admin-post-listing', RANKBIX_SEO_URL . 'assets/css/rankbix-admin.css', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/css/rankbix-admin.css' ) );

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
            /* Themes and plugins style every img (display:block, height:auto, max-width:100%, borders): that put
               the icon on its own line and pushed "Rank Bix SEO" below the toolbar. */
            #wpadminbar #wp-admin-bar-rankbix-seo-toolbar > .ab-item { white-space: nowrap !important; }
            #wpadminbar img.rankbix-seo-toolbar-icon {
                display: inline-block !important;
                float: none !important;
                position: static !important;
                width: 12px !important;
                height: 32px !important;
                min-width: 0 !important;
                max-width: none !important;
                max-height: none !important;
                margin: 0 5px !important;
                padding: 0 !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                background: none !important;
                vertical-align: top !important;
                object-fit: contain !important;
                opacity: 1 !important;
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

        if ( $hook === 'rank-bix-seo_page_rankbix-seo-settings' ) {
            wp_enqueue_media();
            RankBixSEO_Meta::enqueue_var_picker(); // Insert variable buttons on the title/description templates
        }
        // File time in the version so browsers pick up CSS changes between releases.
        wp_enqueue_style( 'rankbix-seo-admin', RANKBIX_SEO_URL . 'assets/css/admin.css', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/css/admin.css' ) );
        wp_enqueue_script( 'rankbix-seo-admin', RANKBIX_SEO_URL . 'assets/js/admin.js', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/js/admin.js' ), true );
        wp_enqueue_script( 'rankbix-seo-command', RANKBIX_SEO_URL . 'assets/js/command-palette.js', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/js/command-palette.js' ), true );
        wp_localize_script( 'rankbix-seo-command', 'rankbixSeoCmd', [
            'items' => $this->command_items(),
            'i18n'  => [
                'title'       => __( 'Search Rank Bix screens and settings', 'rankbix-seo' ),
                /* translators: prefix for Rank Bix items in the WordPress command palette, keep the trailing space */
                'prefix'      => __( 'Rank Bix: ', 'rankbix-seo' ),
                'placeholder' => __( 'Search Rank Bix: sitemap, noindex, redirect, alt text...', 'rankbix-seo' ),
                'empty'       => __( 'Nothing matches. Try a shorter word, like "sitemap" or "redirect".', 'rankbix-seo' ),
                'move'        => __( 'move', 'rankbix-seo' ),
                'open'        => __( 'open', 'rankbix-seo' ),
                'close'       => __( 'close', 'rankbix-seo' ),
            ],
        ] );
        $dark_css = RANKBIX_SEO_URL . 'assets/css/dark.css?ver=' . RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/css/dark.css' );
        if ( self::is_dark() ) {
            // Only for users who chose dark: light users never download this file.
            wp_enqueue_style( 'rankbix-seo-dark', RANKBIX_SEO_URL . 'assets/css/dark.css', [ 'rankbix-seo-admin' ], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/css/dark.css' ) );
        }
        wp_enqueue_script( 'rankbix-seo-theme', RANKBIX_SEO_URL . 'assets/js/theme-toggle.js', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/js/theme-toggle.js' ), true );
        wp_localize_script( 'rankbix-seo-theme', 'rankbixSeoTheme', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'rankbix_seo_theme' ),
            'css'     => $dark_css,
            'light'   => __( 'Light', 'rankbix-seo' ),
            'dark'    => __( 'Dark', 'rankbix-seo' ),
            'fold'    => __( 'Collapse menu', 'rankbix-seo' ),
            'unfold'  => __( 'Expand menu', 'rankbix-seo' ),
        ] );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only UI hint, validated against a fixed allowlist
        $guide_key = isset( $_GET['rbs_guide'] ) ? sanitize_key( wp_unslash( $_GET['rbs_guide'] ) ) : '';
        $page_slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        // "Show me" guides from the Getting Started checklist (the dashboard Quick tour was removed: the setup wizard covers it).
        $tour_cfg  = null;
        if ( current_user_can( 'manage_options' ) && $guide_key && ( $guide = $this->guide( $guide_key, $page_slug ) ) ) {
            $tour_cfg = [ 'guide' => $guide ];
        }
        if ( $tour_cfg ) {
            wp_enqueue_script( 'rankbix-seo-tour', RANKBIX_SEO_URL . 'assets/js/tour.js', [ 'rankbix-seo-admin' ], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/js/tour.js' ), true );
            wp_localize_script( 'rankbix-seo-tour', 'rankbixSeoTour', $tour_cfg + [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'i18n'    => [
                    /* translators: 1: current step number, 2: total steps */
                    'of'     => __( '%1$d of %2$d', 'rankbix-seo' ),
                    'next'   => __( 'Next', 'rankbix-seo' ),
                    'back'   => __( 'Back', 'rankbix-seo' ),
                    'finish' => __( 'Finish', 'rankbix-seo' ),
                    'gotit'  => __( 'Got it', 'rankbix-seo' ),
                    'close'  => __( 'Close', 'rankbix-seo' ),
                ],
            ] );
        }

        if ( 'rank-bix-seo_page_rankbix-seo-modules' === $hook ) {
            // Toast text for the module switches (free and Pro Features pages).
            wp_localize_script( 'rankbix-seo-admin', 'rankbixSeoModulesL10n', [
                'enabled'  => __( 'Enabled successfully', 'rankbix-seo' ),
                'disabled' => __( 'Disabled successfully', 'rankbix-seo' ),
                'failed'   => __( 'Could not save. Please try again.', 'rankbix-seo' ),
            ] );
        }
        if ( in_array( $hook, [ 'rank-bix-seo_page_rankbix-seo-modules', 'rank-bix-seo_page_rankbix-seo-settings' ], true ) && ! class_exists( 'RankBixPro_Loader' ) ) {
            wp_localize_script( 'rankbix-seo-admin', 'rankbixFreeModules', [
                'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
                'nonce'       => wp_create_nonce( 'rankbix_seo_modules' ),
                'settingsUrl' => admin_url( 'admin.php?page=rankbix-seo-settings' ),
            ] );
        }
        if ( $hook === 'rank-bix-seo_page_rankbix-seo-redirections' ) {
            wp_enqueue_script( 'rankbix-seo-redirections', RANKBIX_SEO_URL . 'assets/js/redirections.js', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/js/redirections.js' ), true );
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
        // Intentionally empty: other plugins' notices are removed in strip_third_party_notices(), before they print.
    }

    /**
     * Rank Bix screens show only Rank Bix and WordPress core notices. Every other plugin's or theme's notice is
     * removed before WordPress prints it (in_admin_header runs just before the notices): CSS alone missed
     * old-style <div class="error"> boxes, which WordPress then moved into the Rank Bix menu. Other admin screens
     * are not touched. Core is kept for notices such as a crashed plugin being paused.
     */
    public function strip_third_party_notices(): void {
        if ( ! $this->is_our_page() ) return;
        global $wp_filter;
        foreach ( [ 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' ] as $hook ) {
            if ( empty( $wp_filter[ $hook ] ) ) continue;
            foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
                foreach ( $callbacks as $callback ) {
                    if ( ! self::notice_is_ours_or_core( $callback['function'] ) ) {
                        remove_action( $hook, $callback['function'], $priority );
                    }
                }
            }
        }
    }

    /** Whether a notice callback is defined in Rank Bix (free or Pro) or in WordPress core, by the file it lives in. */
    private static function notice_is_ours_or_core( $fn ): bool {
        try {
            if ( is_string( $fn ) && false !== strpos( $fn, '::' ) ) $fn = explode( '::', $fn, 2 );
            if ( is_array( $fn ) && 2 === count( $fn ) ) {
                $ref = new ReflectionMethod( $fn[0], (string) $fn[1] );
            } elseif ( $fn instanceof Closure || is_string( $fn ) ) {
                $ref = new ReflectionFunction( $fn );
            } elseif ( is_object( $fn ) && method_exists( $fn, '__invoke' ) ) {
                $ref = new ReflectionMethod( $fn, '__invoke' );
            } else {
                return false;
            }
        } catch ( ReflectionException $e ) {
            return false;
        }
        $file = wp_normalize_path( (string) $ref->getFileName() );
        if ( '' === $file ) return false; // PHP's own functions: never a notice
        foreach ( [ RANKBIX_SEO_DIR, ABSPATH . 'wp-admin/', ABSPATH . WPINC . '/' ] as $dir ) {
            if ( 0 === strpos( $file, wp_normalize_path( $dir ) ) ) return true;
        }
        return false;
    }

    public function suppress_notices_css(): void {
        if ( ! $this->is_our_page() ) return;
        wp_enqueue_style( 'rankbix-seo-notice-suppress', RANKBIX_SEO_URL . 'assets/css/notice-suppress.css', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/css/notice-suppress.css' ) );
        wp_add_inline_style( 'rankbix-seo-notice-suppress', '.rankbix-seo-notice { display: flex !important; }' );
    }

    public function plugin_links( array $links ): array {
        return array_merge([
            '<a href="' . esc_url( admin_url( 'admin.php?page=rankbix-seo-settings' ) ) . '">' . esc_html__( 'Settings', 'rankbix-seo' ) . '</a>',
        ], $links);
    }

    public function plugin_row_meta( array $links, string $file ): array {
        if ( RANKBIX_SEO_BASENAME !== $file ) return $links;
        $support_url  = apply_filters( 'rankbix_seo_support_url', 'https://wordpress.org/support/plugin/rankbix-seo/' );
        $show_rate    = apply_filters( 'rankbix_seo_show_rate_link', true );
        $show_go_pro  = apply_filters( 'rankbix_seo_show_go_pro_link', true );
        $links[] = '<a href="https://rankbix.com/docs" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'rankbix-seo' ) . '</a>';
        $links[] = '<a href="https://rankbix.com/blog" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Blog', 'rankbix-seo' ) . '</a>';
        $links[] = '<a href="' . esc_url( $support_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'rankbix-seo' ) . '</a>';
        if ( $show_rate ) {
            $links[] = '<a href="https://wordpress.org/support/plugin/rankbix-seo/reviews/#new-post" target="_blank" rel="noopener noreferrer">&#9733; ' . esc_html__( 'Rate Plugin', 'rankbix-seo' ) . '</a>';
        }
        if ( $show_go_pro ) {
            $links[] = '<a href="https://rankbix.com/pricing/" target="_blank" rel="noopener noreferrer" style="color:#7c3aed;font-weight:600;">&#9733; ' . esc_html__( 'Go Pro', 'rankbix-seo' ) . '</a>';
        }
        return $links;
    }

    private function ai_key_field( string $provider, string $placeholder ): void {
        $option = RankBixSEO_AI_Client::providers()[ $provider ]['option'];
        if ( RankBixSEO_AI_Client::key_is_constant( $provider ) ) {
            echo '<input type="text" class="rankbix-seo-mono-input" disabled value="' . esc_attr__( 'Set in wp-config.php', 'rankbix-seo' ) . '">';
            echo '<input type="hidden" name="' . esc_attr( $option ) . '" value="">';
            return;
        }
        // The saved key is never printed into the page: only its last four characters, as a hint.
        $saved = (string) get_option( $option, '' );
        $hint  = '' === $saved ? $placeholder : sprintf(
            /* translators: %s: last four characters of the saved API key */
            __( 'Saved key ending in %s. Leave blank to keep it.', 'rankbix-seo' ),
            '…' . substr( $saved, -4 )
        );
        echo '<input type="password" name="' . esc_attr( $option ) . '" value="" placeholder="' . esc_attr( $hint ) . '" class="rankbix-seo-mono-input" autocomplete="new-password" data-1p-ignore data-lpignore="true">';
        if ( '' !== $saved ) {
            echo '<label class="rankbix-seo-key-remove"><input type="checkbox" name="rankbix_seo_remove_key[]" value="' . esc_attr( $option ) . '"> ' . esc_html__( 'Remove this key', 'rankbix-seo' ) . '</label>';
        }
    }

    public function ajax_save_ai_model(): void {
        check_ajax_referer( 'rankbix_seo_ai_meta', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );
        $provider = sanitize_text_field( wp_unslash( $_POST['provider'] ?? '' ) );
        $model    = sanitize_text_field( wp_unslash( $_POST['model'] ?? '' ) );
        if ( ! RankBixSEO_AI_Client::exists( $provider ) ) {
            wp_send_json_error( 'Invalid provider' );
        }
        if ( ! preg_match( '#^[a-zA-Z0-9._:/@\-]{1,120}$#', $model ) ) {
            wp_send_json_error( 'Invalid model identifier.' );
            return;
        }
        $opt = 'rankbix_seo_ai_model_' . $provider;
        update_option( $opt, $model );
        wp_send_json_success( [ 'provider' => $provider, 'model' => $model ] );
    }

    
        private function styles(): void {} // CSS now enqueued via admin.css

    public static function header( string $active, string $title = '', string $description = '' ): void {
        $logo_svg = RANKBIX_SEO_URL . 'assets/images/rankbix-favicon.svg';

        $nav_icons = [
            'rankbix-seo' => RankBixSEO_Icons::get( 'dashboard', 'rankbix-seo-nav-icon' ),
        ];
        $nav_labels = [
            'rankbix-seo' => __( 'Dashboard', 'rankbix-seo' ),
        ];
        $nav_icons['rankbix-seo-content']  = RankBixSEO_Icons::get( 'content-manager', 'rankbix-seo-nav-icon' );
        $nav_labels['rankbix-seo-content'] = __( 'Content Manager', 'rankbix-seo' );
        if ( rankbix_seo_image_page() ) {
            $nav_icons['rankbix-seo-image-audit']  = RankBixSEO_Icons::get( 'image', 'rankbix-seo-nav-icon' );
            $nav_labels['rankbix-seo-image-audit'] = __( 'Image SEO', 'rankbix-seo' );
        }
        if ( rankbix_seo_module( 'duplicate' ) ) {
            $nav_icons['rankbix-seo-duplicate']  = RankBixSEO_Icons::get( 'copy', 'rankbix-seo-nav-icon' );
            $nav_labels['rankbix-seo-duplicate'] = __( 'Duplicate Page', 'rankbix-seo' );
        }
        if ( rankbix_seo_module( 'ai_content', false ) ) {
            $nav_icons['rankbix-seo-ai-content']  = RankBixSEO_Icons::get( 'ai', 'rankbix-seo-nav-icon' );
            $nav_labels['rankbix-seo-ai-content'] = __( 'AI Content', 'rankbix-seo' );
        }
        if ( rankbix_seo_module( 'redirections' ) ) {
            $nav_icons['rankbix-seo-redirections']  = RankBixSEO_Icons::get( 'redirections', 'rankbix-seo-nav-icon' );
            $nav_labels['rankbix-seo-redirections'] = __( 'Redirections', 'rankbix-seo' );
        }
        if ( rankbix_seo_module( '404_monitor' ) ) {
            $nav_icons['rankbix-seo-404-monitor']  = RankBixSEO_Icons::get( '404', 'rankbix-seo-nav-icon' );
            $nav_labels['rankbix-seo-404-monitor'] = __( '404 Monitor', 'rankbix-seo' );
        }
        if ( rankbix_seo_module( 'header_footer' ) && current_user_can( 'unfiltered_html' ) ) {
            $nav_icons['rankbix-seo-header-footer']  = RankBixSEO_Icons::get( 'header-footer', 'rankbix-seo-nav-icon' );
            $nav_labels['rankbix-seo-header-footer'] = __( 'Header & Footer', 'rankbix-seo' );
        }
        if ( rankbix_seo_module( 'cookiebar', false ) ) {
            $nav_icons['rankbix-seo-cookie-bar']  = RankBixSEO_Icons::get( 'cookie', 'rankbix-seo-nav-icon' );
            $nav_labels['rankbix-seo-cookie-bar'] = __( 'Cookie Bar', 'rankbix-seo' );
        }
        if ( ! class_exists( 'RankBixPro_Loader' ) ) {
            $nav_icons['rankbix-seo-modules']  = RankBixSEO_Icons::get( 'modules', 'rankbix-seo-nav-icon' );
            $nav_labels['rankbix-seo-modules'] = __( 'Features', 'rankbix-seo' );
        }

        [ $nav_icons, $nav_labels ] = apply_filters( 'rankbix_seo_nav_items', [ $nav_icons, $nav_labels ] );

        $nav_icons['rankbix-seo-settings']  = RankBixSEO_Icons::get( 'settings', 'rankbix-seo-nav-icon' );
        $nav_labels['rankbix-seo-settings'] = __( 'Settings', 'rankbix-seo' );

        // Items added here always appear after Settings (e.g. License).
        [ $nav_icons, $nav_labels ] = apply_filters( 'rankbix_seo_nav_items_last', [ $nav_icons, $nav_labels ] );

        echo '<div class="wrap"><div class="rankbix-seo-wrap">';

        // Left sidebar
        echo '<aside class="rankbix-seo-sidebar">';
        echo '<div class="rankbix-seo-sidebar-brand">';
        echo '<div class="rankbix-seo-header-logo"><img width="30" height="30" src="' . esc_url( $logo_svg ) . '" alt="Rank Bix SEO"></div>';
        echo '<div class="rankbix-seo-sidebar-title">';
        echo '<h1>' . wp_kses_post( apply_filters( 'rankbix_seo_brand_name', 'Rank Bix <span class="rbs-blue">SEO</span>' ) ) . '</h1>';
        if ( class_exists( 'RankBixPro_Loader' ) ) {
            echo '<span class="rankbix-seo-badge rankbix-seo-badge--pro">' . esc_html__( 'PRO', 'rankbix-seo' ) . '</span>';
        } else {
            echo '<span class="rankbix-seo-badge rankbix-seo-badge--free">' . esc_html__( 'FREE', 'rankbix-seo' ) . '</span>';
        }
        echo '</div>';
        echo '</div>';

        // Slug → group label map (empty string = no header before this item).
        $nav_group_map = [
            'rankbix-seo'             => '',
            'rankbix-seo-audit'       => __( 'Insights', 'rankbix-seo' ),
            'rankbix-seo-gsc'         => __( 'Insights', 'rankbix-seo' ),
            'rankbix-seo-reports'     => __( 'Insights', 'rankbix-seo' ),
            'rankbix-seo-content'     => __( 'Content', 'rankbix-seo' ),
            'rankbix-seo-schema'      => __( 'Content', 'rankbix-seo' ),
            'rankbix-seo-image-audit' => __( 'Content', 'rankbix-seo' ),
            'rankbix-seo-duplicate'   => __( 'Content', 'rankbix-seo' ),
            'rankbix-seo-ai-content'  => __( 'Content', 'rankbix-seo' ),
            'rankbix-seo-redirections'   => __( 'Technical', 'rankbix-seo' ),
            'rankbix-seo-404-monitor'    => __( 'Technical', 'rankbix-seo' ),
            'rankbix-seo-header-footer'  => __( 'Technical', 'rankbix-seo' ),
            'rankbix-seo-cookie-bar'     => __( 'Technical', 'rankbix-seo' ),
            'rankbix-seo-role-manager'=> __( 'Admin', 'rankbix-seo' ),
            'rankbix-seo-modules'     => __( 'Admin', 'rankbix-seo' ),
            'rankbix-seo-license'     => __( 'Admin', 'rankbix-seo' ),
            'rankbix-seo-settings'    => __( 'Admin', 'rankbix-seo' ),
        ];

        echo '<nav class="rankbix-seo-nav">';
        $rendered_groups = [];
        foreach ( $nav_labels as $slug => $label ) {
            $group = $nav_group_map[ $slug ] ?? '';
            if ( $group !== '' && ! isset( $rendered_groups[ $group ] ) ) {
                $rendered_groups[ $group ] = true;
                echo '<div class="rankbix-seo-nav-group">' . esc_html( $group ) . '</div>';
            }
            $is_active = ( $slug === $active );
            // data-rbs-tip: the name shown next to the icon while the sidebar is collapsed.
            echo '<a href="' . esc_url( admin_url( "admin.php?page=$slug" ) ) . '"' . ( $is_active ? ' class="active" aria-current="page"' : '' ) . ' data-rbs-tip="' . esc_attr( $label ) . '">';
            echo $nav_icons[ $slug ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded SVG strings from plugin's own icon library
            echo '<span class="rankbix-seo-nav-label">' . esc_html( $label ) . '</span>';
            echo '</a>';
        }
        echo '</nav>';

        echo '<div class="rankbix-seo-sidebar-note">';
        echo '<a href="https://rankbix.com/docs" target="_blank" rel="noopener noreferrer" class="rankbix-seo-nav-docs-link" data-rbs-tip="' . esc_attr__( 'Documentation', 'rankbix-seo' ) . '">';
        echo RankBixSEO_Icons::get( 'docs', 'rankbix-seo-nav-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<span class="rankbix-seo-nav-label">' . esc_html__( 'Documentation', 'rankbix-seo' ) . '</span>';
        echo '</a>';
        // Collapse to icons only, like WordPress's own "Collapse menu". Saved per user (see ajax_set_side()).
        $folded    = self::is_side_folded();
        $fold_text = $folded ? __( 'Expand menu', 'rankbix-seo' ) : __( 'Collapse menu', 'rankbix-seo' );
        echo '<button type="button" class="rankbix-seo-side-toggle" data-rbs-side aria-expanded="' . ( $folded ? 'false' : 'true' ) . '" data-rbs-tip="' . esc_attr( $fold_text ) . '">';
        echo '<svg class="rankbix-seo-nav-icon rankbix-seo-side-arrow" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 17l-5-5 5-5"/><path d="M18 17l-5-5 5-5"/></svg>';
        echo '<span class="rankbix-seo-nav-label">' . esc_html( $fold_text ) . '</span>';
        echo '</button>';
        echo '</div>';
        echo '</aside>';

        // Main content area
        echo '<div class="rankbix-seo-main">';

        if ( $title !== '' ) {
            echo '<div class="rankbix-seo-page-intro">';
            do_action( 'rankbix_seo_page_intro_actions', $active );
            echo '<h2>' . esc_html( $title ) . '</h2>';
            if ( $description !== '' ) {
                echo '<p>' . esc_html( $description ) . '</p>';
            }
            echo '</div>';
        }
        // Notices for our own pages render here, inside the content column. WordPress moves standard
        // .notice elements next to the first <h1>, which on these pages is the logo in the sidebar.
        do_action( 'rankbix_seo_page_notices', $active );
    }

    public static function footer(): void {
        echo '</div></div></div>'; // .rankbix-seo-main, .rankbix-seo-wrap, .wrap
    }

    
    public function ajax_reset_settings(): void {
        check_ajax_referer( 'rankbix_seo_danger', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', 'rankbix-seo' ) ] );
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'rankbix_seo_' ) . '%', $wpdb->esc_like( 'rankbix_pro_' ) . '%' ) );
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
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'rankbix_seo_' ) . '%', $wpdb->esc_like( 'rankbix_pro_' ) . '%' ) );

        // Delete all post meta
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s", $wpdb->esc_like( '_rankbix_seo_' ) . '%', $wpdb->esc_like( '_rankbix_pro_' ) . '%', $wpdb->esc_like( '_rankbix_tpl_' ) . '%' ) );

        // Delete all schema template posts
        $schema_posts = get_posts( [ 'post_type' => 'rankbix_schema_tpl', 'numberposts' => -1, 'post_status' => 'any', 'fields' => 'ids' ] );
        foreach ( $schema_posts as $post_id ) {
            wp_delete_post( $post_id, true );
        }

        // Drop custom tables
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rankbix_seo_redirects" );
        delete_transient( 'rankbix_seo_redirect_count' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rankbix_seo_404_log" );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rankbix_seo_ai_jobs" );
        wp_clear_scheduled_hook( 'rankbix_seo_ai_run_queue' );
        wp_clear_scheduled_hook( 'rankbix_seo_ai_maintenance' );

        // Delete llms.txt if present
        $llms = ABSPATH . 'llms.txt';
        if ( file_exists( $llms ) ) {
            wp_delete_file( $llms );
        }

        wp_cache_flush();
        wp_send_json_success( [ 'message' => __( 'All plugin data has been permanently deleted.', 'rankbix-seo' ) ] );
    }

    public function ajax_seo_score_counts(): void {
        check_ajax_referer( 'rankbix_seo_score_counts', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );
        $pt = isset( $_POST['pt'] ) ? sanitize_key( wp_unslash( $_POST['pt'] ) ) : 'post';
        $sc = $this->get_seo_score_counts( $pt );
        $sc['base_url'] = admin_url( 'edit.php?post_status=publish' . ( 'post' !== $pt ? '&post_type=' . rawurlencode( $pt ) : '' ) );
        wp_send_json_success( $sc );
    }

    private function get_seo_score_counts( string $pt ): array {
        $key    = 'rankbix_seo_scores_v2_' . sanitize_key( $pt );
        $cached = get_transient( $key );
        if ( false !== $cached && is_array( $cached ) && isset( $cached['scored'] ) ) {
            return $cached;
        }
        $ids = get_posts( [
            'post_type'      => $pt,
            'post_status'    => 'publish',
            'has_password'   => false,
            'posts_per_page' => 500,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ] );
        $counts = [ 'good' => 0, 'ok' => 0, 'poor' => 0, 'none' => 0, 'total' => count( $ids ), 'capped' => count( $ids ) >= 500, 'scored' => 0, 'sum' => 0 ];
        foreach ( $ids as $id ) {
            $kw = trim( (string) get_post_meta( $id, '_rankbix_seo_focus_keyword', true ) );
            if ( ! $kw ) { $counts['none']++; continue; }
            $score = (int) apply_filters( 'rankbix_seo_calculate_post_score', 0, (int) $id );
            $counts['scored']++;
            $counts['sum'] += $score;
            if ( $score >= 70 )      $counts['good']++;
            elseif ( $score >= 40 )  $counts['ok']++;
            else                     $counts['poor']++;
        }
        set_transient( $key, $counts, 12 * HOUR_IN_SECONDS );
        return $counts;
    }

    /** Post types the dashboard scores: the shared list used by every score and report (RankBixSEO_Indexing). */
    private function dash_post_types(): array {
        $pts = [];
        foreach ( RankBixSEO_Indexing::scored_post_types() as $name ) {
            $obj = get_post_type_object( $name );
            if ( $obj ) $pts[ $name ] = $obj;
        }
        return $pts;
    }

    /**
     * Numbers for the dashboard's top section. Pro replaces them with its own cached figures through the
     * rankbix_seo_dashboard_health filter, so the free counts (which score each post) only run without Pro.
     */
    private function dash_health(): array {
        /**
         * Filter the dashboard health figures before the free plugin works them out.
         * Return an array with avg (int|null), scored, total, delta (int|null), history ([[date, score], ...]),
         * poor, poor_url, no_keyword, no_keyword_url and report_url to replace them.
         *
         * @param array|null $health Null to use the free plugin's own figures.
         */
        $health = apply_filters( 'rankbix_seo_dashboard_health', null );
        if ( is_array( $health ) ) return $health;

        $sum = 0; $scored = 0; $total = 0; $poor = 0; $none = 0; $poor_pt = 'post'; $none_pt = 'post'; $max_poor = -1; $max_none = -1;
        foreach ( array_keys( array_slice( $this->dash_post_types(), 0, 2, true ) ) as $pt ) { // each type is scored once, then cached 12 hours
            $c       = $this->get_seo_score_counts( $pt );
            $sum    += (int) ( $c['sum'] ?? 0 );
            $scored += (int) ( $c['scored'] ?? 0 );
            $total  += (int) $c['total'];
            $poor   += (int) $c['poor'];
            $none   += (int) $c['none'];
            if ( $c['poor'] > $max_poor ) { $max_poor = $c['poor']; $poor_pt = $pt; }
            if ( $c['none'] > $max_none ) { $max_none = $c['none']; $none_pt = $pt; }
        }
        $list = static function ( string $pt, string $score ): string {
            return admin_url( 'edit.php?post_status=publish&rankbix_seo_score=' . $score . ( 'post' !== $pt ? '&post_type=' . rawurlencode( $pt ) : '' ) );
        };
        return [
            'avg'            => $scored ? (int) round( $sum / $scored ) : null,
            'scored'         => $scored,
            'total'          => $total,
            'delta'          => null,
            'history'        => [],
            'poor'           => $poor,
            'poor_url'       => $list( $poor_pt, 'poor' ),
            'no_keyword'     => $none,
            'no_keyword_url' => $list( $none_pt, 'none' ),
            'report_url'     => '',
            'posts_pages'    => true, // these figures cover posts and pages only (Pro's cover every content type)
        ];
    }

    /** What to fix next, most urgent first. Only real problems; nothing is shown when all is well. */
    private function dash_fixes( array $health, ?int $errors_404, ?int $broken ): array {
        $fixes = [];
        foreach ( $this->get_seo_alerts() as $alert ) {
            $fixes[] = [ 'level' => 'high', 'title' => preg_replace( '/^SEO:\s*/', '', $alert['label'] ), 'text' => $alert['tip'], 'url' => $alert['href'], 'cta' => __( 'Fix', 'rankbix-seo' ) ];
        }
        if ( $broken ) {
            $fixes[] = [
                'level' => 'mid',
                /* translators: %s: number of broken links */
                'title' => sprintf( _n( '%s broken link in your content', '%s broken links in your content', $broken, 'rankbix-seo' ), number_format_i18n( $broken ) ),
                'text'  => __( 'Visitors and search engines hit a dead end. Update or remove each link.', 'rankbix-seo' ),
                'url'   => admin_url( 'admin.php?page=rankbix-seo-settings#tools' ),
                'cta'   => __( 'Review', 'rankbix-seo' ),
            ];
        }
        if ( $errors_404 ) {
            $fixes[] = [
                'level' => 'mid',
                /* translators: %s: number of 404 URLs */
                'title' => sprintf( _n( '%s URL returns "page not found"', '%s URLs return "page not found"', $errors_404, 'rankbix-seo' ), number_format_i18n( $errors_404 ) ),
                'text'  => __( 'Redirect the ones that get visits to the right page. Ignore the rest.', 'rankbix-seo' ),
                'url'   => admin_url( 'admin.php?page=rankbix-seo-404-monitor' ),
                'cta'   => __( 'Review', 'rankbix-seo' ),
            ];
        }
        // Worded for what the figures cover: posts and pages, or every published content type (guides, products...).
        $pp = ! empty( $health['posts_pages'] );
        if ( ! empty( $health['poor'] ) ) {
            $fixes[] = [
                'level' => 'mid',
                /* translators: %s: number of posts */
                'title' => $pp ? sprintf( _n( '%s post or page scores below 40', '%s posts and pages score below 40', $health['poor'], 'rankbix-seo' ), number_format_i18n( $health['poor'] ) )
                    /* translators: %s: number of published posts, pages and other content */
                    : sprintf( _n( '%s published item scores below 40', '%s published items score below 40', $health['poor'], 'rankbix-seo' ), number_format_i18n( $health['poor'] ) ),
                'text'  => __( 'Open each one: the SEO box lists exactly what to change.', 'rankbix-seo' ),
                'url'   => $health['poor_url'],
                'cta'   => __( 'Improve', 'rankbix-seo' ),
            ];
        }
        if ( ! empty( $health['no_keyword'] ) ) {
            $fixes[] = [
                'level' => 'low',
                /* translators: %s: number of posts */
                'title' => $pp ? sprintf( _n( '%s post or page has no focus keyword', '%s posts and pages have no focus keyword', $health['no_keyword'], 'rankbix-seo' ), number_format_i18n( $health['no_keyword'] ) )
                    /* translators: %s: number of published posts, pages and other content */
                    : sprintf( _n( '%s published item has no focus keyword', '%s published items have no focus keyword', $health['no_keyword'], 'rankbix-seo' ), number_format_i18n( $health['no_keyword'] ) ),
                'text'  => __( 'Without one they cannot get an SEO score. Add them in bulk from the Content Manager.', 'rankbix-seo' ),
                'url'   => $health['no_keyword_url'],
                'cta'   => __( 'Add keywords', 'rankbix-seo' ),
            ];
        }
        /**
         * Filter the "fix next" list on the dashboard. Each item: level (high, mid or low), title, text, url, cta.
         *
         * @param array $fixes  Items, most urgent first.
         * @param array $health Dashboard health figures.
         */
        return (array) apply_filters( 'rankbix_seo_dashboard_fixes', $fixes, $health );
    }

    /**
     * What to fix next, at the top of the dashboard. There is no big average score here on purpose: it only
     * covers posts with a focus keyword (often a few out of many) and read as "all is well" next to real
     * problems. The average is shown next to the count it covers, in the "With focus keyword" tile.
     */
    private function render_dash_hero( array $health, array $fixes ): void {
        $shown  = array_slice( $fixes, 0, 3 );
        $more   = array_slice( $fixes, 3 );
        $item   = static function ( array $fix, bool $primary ): void {
            ?>
            <div class="rbs-fix rbs-fix--<?php echo esc_attr( $fix['level'] ); ?>">
                <span class="rbs-fix-bar" aria-hidden="true"></span>
                <div class="rbs-fix-body">
                    <strong><?php echo esc_html( $fix['title'] ); ?></strong>
                    <span><?php echo esc_html( $fix['text'] ); ?></span>
                </div>
                <a class="rankbix-seo-btn<?php echo $primary ? ' rankbix-seo-primary' : ''; ?> rbs-fix-cta" href="<?php echo esc_url( $fix['url'] ); ?>"><?php echo esc_html( $fix['cta'] ); ?></a>
            </div>
            <?php
        };
        ?>
        <section class="rankbix-seo-card rbs-hero" aria-label="<?php esc_attr_e( 'What to fix next', 'rankbix-seo' ); ?>">
            <div class="rbs-hero-fixes">
                <?php if ( $fixes ) : ?>
                    <h2 class="rbs-hero-lede"><?php
                        /* translators: %s: number of items */
                        echo esc_html( sprintf( _n( '%s thing to fix next', '%s things to fix next', count( $fixes ), 'rankbix-seo' ), number_format_i18n( count( $fixes ) ) ) );
                    ?></h2>
                    <?php foreach ( $shown as $i => $fix ) $item( $fix, 0 === $i ); ?>
                    <?php if ( $more ) : ?>
                    <details class="rbs-fix-more">
                        <summary><?php echo esc_html( sprintf( /* translators: %d: number of items */ _n( 'Show %d more', 'Show %d more', count( $more ), 'rankbix-seo' ), count( $more ) ) ); ?></summary>
                        <?php foreach ( $more as $fix ) $item( $fix, false ); ?>
                    </details>
                    <?php endif; ?>
                <?php else : ?>
                    <div class="rbs-hero-clear">
                        <svg width="40" height="40" viewBox="0 0 40 40" fill="none" aria-hidden="true"><circle cx="20" cy="20" r="18" stroke="currentColor" stroke-width="2.5"/><path d="M12.5 20.5l5 5 10-11" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <div>
                            <h2 class="rbs-hero-lede"><?php esc_html_e( 'Nothing urgent to fix', 'rankbix-seo' ); ?></h2>
                            <p><?php esc_html_e( 'Search engines can reach your site and your content has no open problems. Keep publishing.', 'rankbix-seo' ); ?></p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
    }

    /** Per-user state of the review request: since (first dashboard visit), until (hidden until), later (times put off), done. */
    private const REVIEW_META = 'rankbix_seo_review';
    private const REVIEW_URL  = 'https://wordpress.org/support/plugin/rankbix-seo/reviews/#new-post';

    /**
     * Asks for a WordPress.org review on the dashboard, only once the plugin is in real use: 14 days after the
     * user first opened the dashboard and with at least 5 posts that have a focus keyword. "Maybe later" hides it
     * for 30 days, once; any other answer hides it for good. Nothing is offered in return for a review.
     */
    private function render_review_card( array $health ): void {
        /**
         * Filter whether the dashboard may ask for a review on WordPress.org.
         *
         * @param bool $show True to allow it. It still waits for 14 days and 5 posts with a focus keyword.
         */
        if ( ! apply_filters( 'rankbix_seo_review_request', true ) ) return;
        $uid   = get_current_user_id();
        $state = get_user_meta( $uid, self::REVIEW_META, true );
        $state = is_array( $state ) ? $state : [];
        if ( empty( $state['since'] ) ) {
            update_user_meta( $uid, self::REVIEW_META, [ 'since' => time() ] );
            return;
        }
        $scored = (int) ( $health['scored'] ?? 0 );
        if ( ! empty( $state['done'] ) || time() < (int) ( $state['until'] ?? 0 )
            || time() - (int) $state['since'] < 14 * DAY_IN_SECONDS || $scored < 5 ) {
            return;
        }
        $link = static fn( string $do ): string => wp_nonce_url( admin_url( 'admin-post.php?action=rankbix_seo_review&do=' . $do ), 'rankbix_seo_review' );
        $what = empty( $health['posts_pages'] )
            /* translators: %s: number of published items */
            ? sprintf( _n( '%s published item has a focus keyword now.', '%s published items have a focus keyword now.', $scored, 'rankbix-seo' ), number_format_i18n( $scored ) )
            /* translators: %s: number of posts and pages */
            : sprintf( _n( '%s post or page has a focus keyword now.', '%s posts and pages have a focus keyword now.', $scored, 'rankbix-seo' ), number_format_i18n( $scored ) );
        ?>
        <section class="rankbix-seo-card rbs-review" aria-labelledby="rbs-review-title">
            <svg class="rbs-review-icon" width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3.5l2.6 5.3 5.9.9-4.25 4.1 1 5.8L12 16.9l-5.25 2.7 1-5.8L3.5 9.7l5.9-.9L12 3.5z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
            <div class="rbs-review-body">
                <h2 id="rbs-review-title"><?php esc_html_e( 'How is Rank Bix working for you?', 'rankbix-seo' ); ?></h2>
                <p><?php echo esc_html( $what . ' ' . __( 'If Rank Bix is helping, a short review on WordPress.org helps other site owners find it. It takes about a minute.', 'rankbix-seo' ) ); ?></p>
                <div class="rbs-review-actions">
                    <a class="rankbix-seo-btn rankbix-seo-primary" href="<?php echo esc_url( $link( 'review' ) ); ?>" target="_blank" rel="noopener noreferrer" onclick="this.closest('.rbs-review').hidden=true"><?php esc_html_e( 'Leave a review', 'rankbix-seo' ); ?></a>
                    <a class="rankbix-seo-btn" href="<?php echo esc_url( $link( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'rankbix-seo' ); ?></a>
                    <a href="<?php echo esc_url( $link( 'done' ) ); ?>"><?php esc_html_e( 'I already did', 'rankbix-seo' ); ?></a>
                    <span class="rbs-review-help"><?php esc_html_e( 'Something not working?', 'rankbix-seo' ); ?> <a href="<?php echo esc_url( apply_filters( 'rankbix_seo_support_url', 'https://wordpress.org/support/plugin/rankbix-seo/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get help', 'rankbix-seo' ); ?></a></span>
                </div>
            </div>
        </section>
        <?php
    }

    /** The review card's buttons: remember the answer, then open WordPress.org or go back to the dashboard. */
    public function handle_review(): void {
        check_admin_referer( 'rankbix_seo_review' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'rankbix-seo' ), 403 );
        $do    = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
        $uid   = get_current_user_id();
        $state = get_user_meta( $uid, self::REVIEW_META, true );
        $state = is_array( $state ) ? $state : [ 'since' => time() ];
        if ( 'later' === $do && empty( $state['later'] ) ) {
            $state['later'] = 1;
            $state['until'] = time() + 30 * DAY_IN_SECONDS;
        } else {
            $state['done'] = 1; // reviewed, already reviewed, or put off a second time
        }
        update_user_meta( $uid, self::REVIEW_META, $state );
        if ( 'review' === $do ) {
            wp_redirect( self::REVIEW_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- a fixed WordPress.org address
            exit;
        }
        wp_safe_redirect( admin_url( 'admin.php?page=rankbix-seo' ) );
        exit;
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- All echo calls in this template use esc_html/esc_attr/esc_url/wp_kses_post; PHPCS cannot statically trace delegated helpers
    public function render_dashboard(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        self::header( 'rankbix-seo', __( 'Dashboard', 'rankbix-seo' ), __( 'Site-wide SEO overview, module status, and quick actions.', 'rankbix-seo' ) );

        $active_r  = rankbix_seo_module( 'redirections' ) ? self::enabled_redirect_count() : null; // cached count, exact above 1,000
        $errors_404 = rankbix_seo_module( '404_monitor' ) ? RankBixSEO_404Monitor::get_count() : null;
        $broken_lnk = rankbix_seo_module( 'broken_links', false ) ? count( RankBixSEO_BrokenLinks::get_results() ) : null;
        $health     = $this->dash_health();
        $this->render_review_card( $health ); // first on the page: shown at most twice per person, gone for good after one answer
        $this->render_dash_hero( $health, $this->dash_fixes( $health, $errors_404, $broken_lnk ) );

        ?>

        <!-- Stats strip -->
        <div class="rbs-dash-stats">
            <?php // The same content the score and the cards above count (only posts and pages showed here before, next to cards counting every content type). ?>
            <div class="rbs-dash-stat rbs-dash-stat--blue">
                <div class="rbs-dash-stat-icon"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'copy', 'rbs-dash-stat-svg' ) ); ?></div>
                <div class="rbs-dash-stat-num"><?php echo esc_html( number_format_i18n( (int) ( $health['total'] ?? 0 ) ) ); ?></div>
                <div class="rbs-dash-stat-lbl"><?php echo empty( $health['posts_pages'] ) ? esc_html__( 'Published items', 'rankbix-seo' ) : esc_html__( 'Posts and pages', 'rankbix-seo' ); ?></div>
            </div>
            <div class="rbs-dash-stat rbs-dash-stat--indigo">
                <div class="rbs-dash-stat-icon"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'seo', 'rbs-dash-stat-svg' ) ); ?></div>
                <div class="rbs-dash-stat-num"><?php echo esc_html( number_format_i18n( (int) ( $health['scored'] ?? 0 ) ) ); ?></div>
                <div class="rbs-dash-stat-lbl"><?php esc_html_e( 'With focus keyword', 'rankbix-seo' ); ?></div>
                <?php if ( null !== ( $health['avg'] ?? null ) && (int) ( $health['scored'] ?? 0 ) > 0 ) : ?>
                <div class="rbs-dash-stat-sub"><?php
                    /* translators: %s: average SEO score of the items counted above */
                    echo esc_html( sprintf( __( 'Average score %s/100', 'rankbix-seo' ), number_format_i18n( (int) $health['avg'] ) ) );
                ?></div>
                <?php endif; ?>
            </div>
            <?php if ( $active_r !== null ) : ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-redirections' ) ); ?>" class="rbs-dash-stat rbs-dash-stat--green rbs-dash-stat--link">
                <div class="rbs-dash-stat-icon"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'redirections', 'rbs-dash-stat-svg' ) ); ?></div>
                <div class="rbs-dash-stat-num"><?php echo (int) $active_r; ?></div>
                <div class="rbs-dash-stat-lbl"><?php esc_html_e( 'Redirects', 'rankbix-seo' ); ?></div>
            </a>
            <?php endif; ?>
            <?php if ( $errors_404 !== null ) : ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-404-monitor' ) ); ?>" class="rbs-dash-stat rbs-dash-stat--link <?php echo $errors_404 > 0 ? 'rbs-dash-stat--warn' : 'rbs-dash-stat--ok'; ?>">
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
        </div>
        <div class="rbs-dash-grid">
        <?php do_action( 'rankbix_seo_dashboard_extra_stats' ); ?>
        <?php do_action( 'rankbix_seo_dashboard_top_widgets' ); ?>
        </div>


        <?php
        if ( ! get_option( 'rankbix_seo_onboarding_dismissed', 0 ) ) :
            global $wpdb;

            // Detect source plugin with existing SEO data.
            $ob_source = null; $ob_source_label = null;
            foreach ( [
                'yoast'    => [ '_yoast_wpseo_title',    'Yoast SEO'      ],
                'rankmath' => [ 'rank_math_title',        'Rank Math'      ],
                'aioseo'   => [ '',                       'All in One SEO' ], // AIOSEO 4 keeps its data in its own table
                'seopress' => [ '_seopress_titles_title', 'SEOPress'       ],
            ] as $ob_slug => [ $ob_key, $ob_label ] ) {
                if ( 'aioseo' === $ob_slug ) {
                    // The importer reads AIOSEO 4's aioseo_posts table; the old _aioseop_title meta is AIOSEO 3 only.
                    $ob_table = $wpdb->prefix . 'aioseo_posts';
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $ob_found = $ob_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $ob_table ) ) )
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built from the prefix
                        && $wpdb->get_var( 'SELECT id FROM `' . esc_sql( $ob_table ) . "` WHERE title <> '' OR description <> '' LIMIT 1" );
                } else {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $ob_found = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key=%s LIMIT 1", $ob_key ) );
                }
                if ( $ob_found ) {
                    $ob_source = $ob_slug; $ob_source_label = $ob_label; break;
                }
            }

            // Step completion states.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $ob_import_done  = ! $ob_source || (bool) $wpdb->get_var( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key='_rankbix_seo_title' LIMIT 1" );
            $ob_front_id     = (int) get_option( 'page_on_front' );
            $ob_home_done    = 'page' === get_option( 'show_on_front' ) && $ob_front_id
                ? (bool) trim( (string) get_post_meta( $ob_front_id, '_rankbix_seo_title', true ) )
                : (bool) trim( (string) get_option( 'rankbix_seo_home_title', '' ) );
            $ob_og_done      = (bool) get_option( 'rankbix_seo_og_default_image', '' );
            $ob_sitemap_done = rankbix_seo_module( 'sitemap' );
            $ob_manual       = (array) get_option( 'rankbix_seo_onboarding_steps', [] );
            $ob_gsc_done     = in_array( 'sitemap_submitted', $ob_manual, true );

            // Build ordered step list.
            $ob_steps = [];
            if ( $ob_source ) $ob_steps['import'] = $ob_import_done;
            $ob_steps['home_title'] = $ob_home_done;
            $ob_steps['og_image']   = $ob_og_done;
            $ob_steps['sitemap']    = $ob_sitemap_done;
            $ob_steps['gsc']        = $ob_gsc_done;

            $ob_total     = count( $ob_steps );
            $ob_completed = count( array_filter( $ob_steps ) );
            $ob_nonce     = wp_create_nonce( 'rankbix_seo_dismiss_onboarding' );
            $ob_sitemap_url = esc_url( home_url( '/sitemap_index.xml' ) );

            // Icons.
            $ob_icon_done = '<svg width="10" height="10" viewBox="0 0 10 10" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1.5,5 3.8,7.5 8.5,2.5"/></svg>';
            $ob_icon_todo = '<svg width="8" height="8" viewBox="0 0 8 8" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="4" cy="4" r="3"/></svg>';
            $ob_icon_warn = '<svg width="10" height="10" viewBox="0 0 10 10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><line x1="5" y1="2.5" x2="5" y2="6.2"/><circle cx="5" cy="7.8" r=".55" fill="currentColor" stroke="none"/></svg>';

            if ( $ob_completed < $ob_total ) :
        ?>
        <div class="rankbix-seo-card rbs-ob-card" id="rbs-ob-card"
             data-nonce="<?php echo esc_attr( $ob_nonce ); ?>"
             data-total="<?php echo (int) $ob_total; ?>">

            <div class="rbs-ob-header">
                <div>
                    <h3 class="rbs-ob-title"><?php esc_html_e( 'Getting Started', 'rankbix-seo' ); ?></h3>
                    <p class="rbs-ob-meta">
                        <?php
                        /* translators: 1: completed steps count, 2: total steps count */
                        printf( esc_html__( '%1$d of %2$d steps complete', 'rankbix-seo' ), $ob_completed, $ob_total );
                        ?>
                    </p>
                </div>
                <button type="button" class="rbs-ob-dismiss"><?php esc_html_e( 'Dismiss setup', 'rankbix-seo' ); ?></button>
            </div>

            <div class="rbs-ob-progress">
                <div class="rbs-ob-bar" style="width:<?php echo $ob_total ? round( $ob_completed / $ob_total * 100 ) : 0; ?>%"></div>
            </div>

            <ul class="rbs-ob-steps">

                <?php if ( $ob_source ) : ?>
                <li class="rbs-ob-step<?php echo $ob_import_done ? ' rbs-ob-step--done' : ''; ?>">
                    <div class="rbs-ob-icon <?php echo $ob_import_done ? 'rbs-ob-icon--done' : 'rbs-ob-icon--warn'; ?>">
                        <?php echo $ob_import_done ? wp_kses_post( $ob_icon_done ) : wp_kses_post( $ob_icon_warn ); ?>
                    </div>
                    <div class="rbs-ob-body">
                        <div class="rbs-ob-step-name">
                            <?php if ( $ob_import_done ) : ?>
                                <?php
                                /* translators: %s: source plugin name e.g. "Yoast SEO" */
                                printf( esc_html__( '%s data imported', 'rankbix-seo' ), esc_html( $ob_source_label ) ); ?>
                            <?php else : ?>
                                <a href="<?php echo esc_url( self::guide_url( 'import' ) ); ?>">
                                    <?php
                                    /* translators: %s: source plugin name e.g. "Yoast SEO" */
                                    printf( esc_html__( 'Import your %s data', 'rankbix-seo' ), esc_html( $ob_source_label ) ); ?>
                                </a>
                                <span class="rbs-ob-badge rbs-ob-badge--warn"><?php esc_html_e( 'Data found', 'rankbix-seo' ); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ( ! $ob_import_done ) : ?>
                        <div class="rbs-ob-step-desc"><?php esc_html_e( 'Titles, descriptions, focus keywords and robots settings.', 'rankbix-seo' ); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if ( ! $ob_import_done ) : ?>
                    <a href="<?php echo esc_url( self::guide_url( 'import' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm rbs-ob-showme"><?php esc_html_e( 'Show me', 'rankbix-seo' ); ?></a>
                    <?php endif; ?>
                </li>
                <?php endif; ?>

                <li class="rbs-ob-step<?php echo $ob_home_done ? ' rbs-ob-step--done' : ''; ?>">
                    <div class="rbs-ob-icon <?php echo $ob_home_done ? 'rbs-ob-icon--done' : 'rbs-ob-icon--todo'; ?>">
                        <?php echo wp_kses_post( $ob_home_done ? $ob_icon_done : $ob_icon_todo ); ?>
                    </div>
                    <div class="rbs-ob-body">
                        <div class="rbs-ob-step-name">
                            <?php if ( $ob_home_done ) : ?>
                                <?php esc_html_e( 'Homepage SEO title set', 'rankbix-seo' ); ?>
                            <?php else : ?>
                                <a href="<?php echo esc_url( self::guide_url( 'home_title' ) ); ?>"><?php esc_html_e( 'Set your homepage SEO title', 'rankbix-seo' ); ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if ( ! $ob_home_done ) : ?>
                        <div class="rbs-ob-step-desc"><?php esc_html_e( 'Shown in Google search results for your front page.', 'rankbix-seo' ); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if ( ! $ob_home_done ) : ?>
                    <a href="<?php echo esc_url( self::guide_url( 'home_title' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm rbs-ob-showme"><?php esc_html_e( 'Show me', 'rankbix-seo' ); ?></a>
                    <?php endif; ?>
                </li>

                <li class="rbs-ob-step<?php echo $ob_og_done ? ' rbs-ob-step--done' : ''; ?>">
                    <div class="rbs-ob-icon <?php echo $ob_og_done ? 'rbs-ob-icon--done' : 'rbs-ob-icon--todo'; ?>">
                        <?php echo wp_kses_post( $ob_og_done ? $ob_icon_done : $ob_icon_todo ); ?>
                    </div>
                    <div class="rbs-ob-body">
                        <div class="rbs-ob-step-name">
                            <?php if ( $ob_og_done ) : ?>
                                <?php esc_html_e( 'Default social image set', 'rankbix-seo' ); ?>
                            <?php else : ?>
                                <a href="<?php echo esc_url( self::guide_url( 'og_image' ) ); ?>"><?php esc_html_e( 'Set a default social share image', 'rankbix-seo' ); ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if ( ! $ob_og_done ) : ?>
                        <div class="rbs-ob-step-desc"><?php esc_html_e( 'Used as the OG image when posts have no featured image.', 'rankbix-seo' ); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if ( ! $ob_og_done ) : ?>
                    <a href="<?php echo esc_url( self::guide_url( 'og_image' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm rbs-ob-showme"><?php esc_html_e( 'Show me', 'rankbix-seo' ); ?></a>
                    <?php endif; ?>
                </li>

                <li class="rbs-ob-step<?php echo $ob_sitemap_done ? ' rbs-ob-step--done' : ''; ?>">
                    <div class="rbs-ob-icon <?php echo $ob_sitemap_done ? 'rbs-ob-icon--done' : 'rbs-ob-icon--todo'; ?>">
                        <?php echo wp_kses_post( $ob_sitemap_done ? $ob_icon_done : $ob_icon_todo ); ?>
                    </div>
                    <div class="rbs-ob-body">
                        <div class="rbs-ob-step-name">
                            <?php if ( $ob_sitemap_done ) : ?>
                                <?php esc_html_e( 'XML Sitemap active', 'rankbix-seo' ); ?>
                            <?php else : ?>
                                <a href="<?php echo esc_url( self::guide_url( 'sitemap' ) ); ?>"><?php esc_html_e( 'Enable the XML Sitemap', 'rankbix-seo' ); ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if ( ! $ob_sitemap_done ) : ?>
                        <div class="rbs-ob-step-desc"><?php esc_html_e( 'Helps search engines discover all your content.', 'rankbix-seo' ); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if ( ! $ob_sitemap_done ) : ?>
                    <a href="<?php echo esc_url( self::guide_url( 'sitemap' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm rbs-ob-showme"><?php esc_html_e( 'Show me', 'rankbix-seo' ); ?></a>
                    <?php endif; ?>
                </li>

                <li class="rbs-ob-step<?php echo $ob_gsc_done ? ' rbs-ob-step--done' : ''; ?>">
                    <div class="rbs-ob-icon <?php echo $ob_gsc_done ? 'rbs-ob-icon--done' : 'rbs-ob-icon--todo'; ?>">
                        <?php echo wp_kses_post( $ob_gsc_done ? $ob_icon_done : $ob_icon_todo ); ?>
                    </div>
                    <div class="rbs-ob-body">
                        <div class="rbs-ob-step-name">
                            <?php if ( $ob_gsc_done ) : ?>
                                <?php esc_html_e( 'Sitemap submitted to Google Search Console', 'rankbix-seo' ); ?>
                            <?php else : ?>
                                <a href="https://search.google.com/search-console" target="_blank" rel="noopener"><?php esc_html_e( 'Submit your sitemap to Google', 'rankbix-seo' ); ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if ( ! $ob_gsc_done ) : ?>
                        <div class="rbs-ob-step-desc">
                            <?php esc_html_e( 'Add this URL in Search Console:', 'rankbix-seo' ); ?>
                            <code><?php echo esc_html( $ob_sitemap_url ); ?></code>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php if ( ! $ob_gsc_done ) : ?>
                    <button type="button" class="rankbix-seo-btn rankbix-seo-sm rbs-ob-markdone" data-step="sitemap_submitted"><?php esc_html_e( 'Mark done', 'rankbix-seo' ); ?></button>
                    <?php endif; ?>
                </li>

            </ul>
        </div>
        <script>
        (function(){
            var card = document.getElementById('rbs-ob-card');
            if(!card) return;
            var nonce = card.dataset.nonce;
            var total = parseInt(card.dataset.total, 10);
            var iconDone = '<?php echo addslashes( $ob_icon_done ); ?>';

            card.querySelector('.rbs-ob-dismiss').addEventListener('click', function(){
                var fd = new FormData();
                fd.append('action','rankbix_seo_dismiss_onboarding');
                fd.append('nonce', nonce);
                fetch(ajaxurl,{method:'POST',body:fd});
                card.style.opacity='0'; card.style.transition='opacity .25s';
                setTimeout(function(){ card.style.display='none'; }, 260);
            });

            card.querySelectorAll('.rbs-ob-markdone').forEach(function(btn){
                btn.addEventListener('click', function(){
                    var step = btn.dataset.step;
                    var fd = new FormData();
                    fd.append('action','rankbix_seo_onboarding_step_done');
                    fd.append('nonce', nonce);
                    fd.append('step', step);
                    btn.textContent = '...'; btn.disabled = true;
                    fetch(ajaxurl,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){
                        if(!d.success){btn.textContent='<?php esc_attr_e( 'Mark done', 'rankbix-seo' ); ?>'; btn.disabled=false; return;}
                        var li = btn.closest('.rbs-ob-step');
                        li.querySelector('.rbs-ob-icon').className = 'rbs-ob-icon rbs-ob-icon--done';
                        li.querySelector('.rbs-ob-icon').innerHTML = iconDone;
                        li.classList.add('rbs-ob-step--done');
                        li.querySelector('.rbs-ob-step-desc') && li.querySelector('.rbs-ob-step-desc').remove();
                        btn.remove();
                        var done = card.querySelectorAll('.rbs-ob-step--done').length;
                        card.querySelector('.rbs-ob-bar').style.width = Math.round(done/total*100)+'%';
                        card.querySelector('.rbs-ob-meta').textContent = done+' of '+total+' steps complete';
                        if(done>=total){ setTimeout(function(){ card.style.opacity='0'; card.style.transition='opacity .3s'; setTimeout(function(){ card.style.display='none'; },310); },700); }
                    });
                });
            });
        }());
        </script>
        <?php endif; ?>
        <?php endif; ?>


        <?php do_action( 'rankbix_seo_dashboard_widgets' ); ?>

        <?php
        /* ── SEO Scores widget (hidden when Pro active - merged into pro card) ── */
        if ( ! class_exists( 'RankBixPro_ContentAI' ) ) :
        $rbs_sc_pts = $this->dash_post_types(); // same post types as every score and report
        $rbs_sc_pt  = array_key_first( $rbs_sc_pts ) ?? 'post';
        $rbs_sc     = $this->get_seo_score_counts( $rbs_sc_pt );
        $rbs_sc_tot = $rbs_sc['total'];
        $rbs_denom  = max( 1, $rbs_sc_tot );
        $rbs_g      = round( $rbs_sc['good'] / $rbs_denom * 100, 2 );
        $rbs_o      = round( $rbs_sc['ok']   / $rbs_denom * 100, 2 );
        $rbs_p      = round( $rbs_sc['poor'] / $rbs_denom * 100, 2 );
        $rbs_g_off  = 25;
        $rbs_o_off  = round( 25 - $rbs_g, 2 );
        $rbs_p_off  = round( 25 - $rbs_g - $rbs_o, 2 );
        $rbs_pt_base = admin_url( 'edit.php?post_status=publish' . ( 'post' !== $rbs_sc_pt ? '&post_type=' . rawurlencode( $rbs_sc_pt ) : '' ) );
        ?>
        <div class="rankbix-seo-card rbs-score-card" id="rbs-score-card">
            <div class="rbs-dash-section-header">
                <h3><?php esc_html_e( 'SEO Scores', 'rankbix-seo' ); ?></h3>
                <?php if ( count( $rbs_sc_pts ) > 1 ) : ?>
                <select id="rbs-score-pt-sel" class="rbs-score-pt-sel">
                    <?php foreach ( $rbs_sc_pts as $rbs_sc_key => $rbs_sc_obj ) : ?>
                    <option value="<?php echo esc_attr( $rbs_sc_key ); ?>"><?php echo esc_html( $rbs_sc_obj->labels->name ); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
            </div>

            <div class="rbs-score-body">
                <div class="rbs-score-rows">
                    <?php
                    $rbs_score_rows = [
                        'good' => [ 'label' => __( 'Good',              'rankbix-seo' ), 'color' => '#16a34a', 'count' => $rbs_sc['good'] ],
                        'ok'   => [ 'label' => __( 'Okay',              'rankbix-seo' ), 'color' => '#d97706', 'count' => $rbs_sc['ok']   ],
                        'poor' => [ 'label' => __( 'Needs work',        'rankbix-seo' ), 'color' => '#dc2626', 'count' => $rbs_sc['poor'] ],
                        'none' => [ 'label' => __( 'No focus keyword',  'rankbix-seo' ), 'color' => '#d1d5db', 'count' => $rbs_sc['none'] ],
                    ];
                    foreach ( $rbs_score_rows as $rbs_sk => $rbs_row ) :
                    ?>
                    <div class="rbs-score-row">
                        <span class="rbs-score-dot" style="background:<?php echo esc_attr( $rbs_row['color'] ); ?>"></span>
                        <span class="rbs-score-lbl"><?php echo esc_html( $rbs_row['label'] ); ?></span>
                        <span class="rbs-score-num" id="rbs-score-num-<?php echo esc_attr( $rbs_sk ); ?>"><?php echo (int) $rbs_row['count']; ?></span>
                        <a href="<?php echo esc_url( $rbs_pt_base . '&rankbix_seo_score=' . $rbs_sk ); ?>" id="rbs-score-view-<?php echo esc_attr( $rbs_sk ); ?>" class="rankbix-seo-btn rankbix-seo-sm rbs-score-link"><?php esc_html_e( 'View', 'rankbix-seo' ); ?></a>
                    </div>
                    <?php endforeach; ?>
                    <p class="rbs-score-note" id="rbs-score-capped" <?php echo $rbs_sc['capped'] ? '' : 'style="display:none"'; ?>><?php esc_html_e( 'Showing first 500 posts.', 'rankbix-seo' ); ?></p>
                </div>

                <div class="rbs-score-chart" aria-hidden="true">
                    <svg class="rbs-score-svg" viewBox="0 0 42 42">
                        <circle cx="21" cy="21" r="15.9155" fill="none" stroke="#e5e7eb" stroke-width="4"/>
                        <circle id="rbs-seg-good" cx="21" cy="21" r="15.9155" fill="none" stroke="#16a34a" stroke-width="4" stroke-dasharray="<?php echo esc_attr( $rbs_g . ' ' . ( 100 - $rbs_g ) ); ?>" stroke-dashoffset="<?php echo esc_attr( $rbs_g_off ); ?>"/>
                        <circle id="rbs-seg-ok"   cx="21" cy="21" r="15.9155" fill="none" stroke="#d97706" stroke-width="4" stroke-dasharray="<?php echo esc_attr( $rbs_o . ' ' . ( 100 - $rbs_o ) ); ?>" stroke-dashoffset="<?php echo esc_attr( $rbs_o_off ); ?>"/>
                        <circle id="rbs-seg-poor" cx="21" cy="21" r="15.9155" fill="none" stroke="#dc2626" stroke-width="4" stroke-dasharray="<?php echo esc_attr( $rbs_p . ' ' . ( 100 - $rbs_p ) ); ?>" stroke-dashoffset="<?php echo esc_attr( $rbs_p_off ); ?>"/>
                    </svg>
                    <div class="rbs-score-chart-inner">
                        <span class="rbs-score-chart-num" id="rbs-score-total"><?php echo (int) $rbs_sc_tot; ?></span>
                        <span class="rbs-score-chart-sub" id="rbs-score-pt-name"><?php echo esc_html( $rbs_sc_pts[ $rbs_sc_pt ]->labels->name ?? '' ); ?></span>
                    </div>
                </div>
            </div>

            <div class="rbs-score-spinner" id="rbs-score-spinner" aria-hidden="true"></div>
        </div>
        <script>
        (function(){
            var sel     = document.getElementById('rbs-score-pt-sel');
            var card    = document.getElementById('rbs-score-card');
            var spinner = document.getElementById('rbs-score-spinner');
            if (!sel || !card) return;
            var nonce = <?php echo wp_json_encode( wp_create_nonce( 'rankbix_seo_score_counts' ) ); ?>;

            sel.addEventListener('change', function(){
                var pt = sel.value;
                card.classList.add('rbs-score--loading');
                spinner.removeAttribute('aria-hidden');
                var fd = new FormData();
                fd.append('action', 'rankbix_seo_score_counts');
                fd.append('nonce', nonce);
                fd.append('pt', pt);
                fetch(ajaxurl, {method:'POST', credentials:'same-origin', body:fd})
                    .then(function(r){ return r.json(); })
                    .then(function(res){
                        card.classList.remove('rbs-score--loading');
                        spinner.setAttribute('aria-hidden','true');
                        if (!res.success) return;
                        var d = res.data;
                        var total = d.total || 0;
                        var denom = Math.max(1, total);
                        var keys  = ['good','ok','poor','none'];
                        keys.forEach(function(k){
                            var n = document.getElementById('rbs-score-num-' + k);
                            if (n) n.textContent = d[k] || 0;
                            var v = document.getElementById('rbs-score-view-' + k);
                            if (v) v.href = d.base_url + '&rankbix_seo_score=' + k;
                        });
                        document.getElementById('rbs-score-total').textContent   = total;
                        document.getElementById('rbs-score-pt-name').textContent = sel.options[sel.selectedIndex].text;
                        var capped = document.getElementById('rbs-score-capped');
                        if (capped) capped.style.display = d.capped ? '' : 'none';
                        var g = d.good / denom * 100;
                        var o = d.ok   / denom * 100;
                        var p = d.poor / denom * 100;
                        setSeg('rbs-seg-good', g, 25);
                        setSeg('rbs-seg-ok',   o, 25 - g);
                        setSeg('rbs-seg-poor', p, 25 - g - o);
                    })
                    .catch(function(){ card.classList.remove('rbs-score--loading'); spinner.setAttribute('aria-hidden','true'); });
            });

            function setSeg(id, dash, offset) {
                var el = document.getElementById(id);
                if (!el) return;
                dash   = Math.round(Math.max(0, dash) * 100) / 100;
                offset = Math.round(offset * 100) / 100;
                el.setAttribute('stroke-dasharray', dash + ' ' + (Math.round((100 - dash) * 100) / 100));
                el.setAttribute('stroke-dashoffset', offset);
            }
        })();
        </script>
        <?php endif; // RankBixPro_ContentAI ?>

         <?php
        /* ── Quick Actions + Pro Teaser ──────────────────────────────────── */
        $rbs_is_pro = class_exists( 'RankBixPro_Loader' );
        if ( ! $rbs_is_pro ) :
        
        /* ── Module Status ───────────────────────────────────────────────── */
        $rbs_mod_list = [
            'sitemap'          => [ 'label' => 'XML Sitemap',       'icon' => 'sitemap'      ],
            'indexnow'         => [ 'label' => 'IndexNow',          'icon' => 'indexnow'     ],
            'redirections'     => [ 'label' => 'Redirections',      'icon' => 'redirections' ],
            '404_monitor'      => [ 'label' => '404 Monitor',       'icon' => '404'          ],
            'breadcrumbs'      => [ 'label' => 'Breadcrumbs',       'icon' => 'breadcrumbs'  ],
            'robots'           => [ 'label' => 'Robots.txt',        'icon' => 'robots'       ],
            'image_audit'      => [ 'label' => 'Image Alt Audit',   'icon' => 'image'        ],
            'broken_links'     => [ 'label' => 'Broken Links',      'icon' => 'broken-link', 'default' => false ],
            'toc'              => [ 'label' => 'Table of Contents', 'icon' => 'toc'          ],
            'duplicate'        => [ 'label' => 'Duplicate Page',    'icon' => 'copy'         ],
            'llmstxt'          => [ 'label' => 'LLMs.txt',          'icon' => 'ai'           ],
            'keyword_analysis' => [ 'label' => 'Keyword Analysis',  'icon' => 'keywords'     ],
            'header_footer'    => [ 'label' => 'Header & Footer',   'icon' => 'header-footer' ],
            'cookiebar'        => [ 'label' => 'Cookie Bar',         'icon' => 'cookie'        ],
            'ai_content'       => [ 'label' => 'AI Content',         'icon' => 'ai', 'default' => false ],
            'headless'         => [ 'label' => 'Headless SEO',       'icon' => 'advanced', 'default' => false ],
        ];
        ?>
        <div class="rankbix-seo-card rbs-dash-modules-card">
            <div class="rbs-dash-section-header">
                <h3><?php esc_html_e( 'Module Status', 'rankbix-seo' ); ?></h3>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-modules' ) ); ?>" class="rbs-dash-section-link"><?php esc_html_e( 'Manage', 'rankbix-seo' ); ?> &rsaquo;</a>
            </div>
            <div class="rbs-dash-mod-grid">
                <?php foreach ( $rbs_mod_list as $rbs_mod_key => $rbs_mod ) :
                    $rbs_mod_default = isset( $rbs_mod['default'] ) ? $rbs_mod['default'] : true;
                    $rbs_mod_on      = rankbix_seo_module( $rbs_mod_key, $rbs_mod_default );
                ?>
                <div class="rbs-dash-mod-item <?php echo $rbs_mod_on ? 'rbs-dash-mod-item--on' : 'rbs-dash-mod-item--off'; ?>">
                    <span class="rbs-dash-mod-icon"><?php echo wp_kses_post( RankBixSEO_Icons::get( $rbs_mod['icon'], 'rbs-dash-mod-svg' ) ); ?></span>
                    <span class="rbs-dash-mod-label"><?php echo esc_html( $rbs_mod['label'] ); ?></span>
                    <span class="rbs-dash-mod-badge"><?php echo $rbs_mod_on ? esc_html__( 'On', 'rankbix-seo' ) : esc_html__( 'Off', 'rankbix-seo' ); ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="rbs-dash-bottom-row">
            <div class="rankbix-seo-card rbs-dash-actions-card">
                <div class="rbs-dash-section-header">
                    <h3><?php esc_html_e( 'Quick Actions', 'rankbix-seo' ); ?></h3>
                </div>
                <div class="rbs-dash-actions-list">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-content' ) ); ?>" class="rbs-dash-action">
                        <?php echo wp_kses_post( RankBixSEO_Icons::get( 'content-manager', 'rbs-dash-action-svg' ) ); ?>
                        <span><?php esc_html_e( 'Content Manager', 'rankbix-seo' ); ?></span>
                    </a>
                    <a href="<?php echo esc_url( home_url( '/sitemap_index.xml' ) ); ?>" target="_blank" class="rbs-dash-action">
                        <?php echo wp_kses_post( RankBixSEO_Icons::get( 'sitemap', 'rbs-dash-action-svg' ) ); ?>
                        <span><?php esc_html_e( 'View Sitemap', 'rankbix-seo' ); ?></span>
                    </a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-image-seo' ) ); ?>" class="rbs-dash-action">
                        <?php echo wp_kses_post( RankBixSEO_Icons::get( 'image', 'rbs-dash-action-svg' ) ); ?>
                        <span><?php esc_html_e( 'Image SEO', 'rankbix-seo' ); ?></span>
                    </a>
                    <a href="<?php echo esc_url( RankBixSEO_AI_Providers::url() ); ?>" class="rbs-dash-action">
                        <?php echo wp_kses_post( RankBixSEO_Icons::get( 'ai', 'rbs-dash-action-svg' ) ); ?>
                        <span><?php esc_html_e( 'AI Settings', 'rankbix-seo' ); ?></span>
                    </a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-settings' ) ); ?>" class="rbs-dash-action">
                        <?php echo wp_kses_post( RankBixSEO_Icons::get( 'settings', 'rbs-dash-action-svg' ) ); ?>
                        <span><?php esc_html_e( 'Settings', 'rankbix-seo' ); ?></span>
                    </a>
                    <a href="https://rankbix.com/docs/" target="_blank" class="rbs-dash-action">
                        <?php echo wp_kses_post( RankBixSEO_Icons::get( 'docs', 'rbs-dash-action-svg' ) ); ?>
                        <span><?php esc_html_e( 'Documentation', 'rankbix-seo' ); ?></span>
                    </a>
                </div>
            </div>

            <div class="rankbix-seo-card rbs-dash-promo-card">
                <div class="rbs-dash-promo-badge"><span class="rankbix-seo-badge rankbix-seo-badge--pro"><?php esc_html_e( 'PRO', 'rankbix-seo' ); ?></span></div>
                <h3 class="rbs-dash-promo-title"><?php esc_html_e( 'Unlock More Power', 'rankbix-seo' ); ?></h3>
                <p class="rbs-dash-promo-sub"><?php esc_html_e( 'Upgrade to Rank Bix SEO Pro for advanced tools built for growing sites.', 'rankbix-seo' ); ?></p>
                <ul class="rbs-dash-promo-list">
                    <li><?php esc_html_e( 'GSC Performance - search traffic and keyword data', 'rankbix-seo' ); ?></li>
                    <li><?php esc_html_e( 'Site Audit - crawl issues, thin content, orphan pages', 'rankbix-seo' ); ?></li>
                    <li><?php esc_html_e( 'Internal Link Manager - link suggestions and reporting', 'rankbix-seo' ); ?></li>
                    <li><?php esc_html_e( 'Rank Tracker - monitor keyword positions over time', 'rankbix-seo' ); ?></li>
                </ul>
                <a href="https://rankbix.com/pricing/" target="_blank" class="rankbix-seo-btn rankbix-seo-primary rbs-dash-promo-btn"><?php esc_html_e( 'Learn More', 'rankbix-seo' ); ?></a>
            </div>
        </div>
        <?php endif; ?>
        <?php self::footer();
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped


    /**
     * Prints the Settings form's fields, then a hidden list of the options they belong to. options.php empties
     * every option of the group that the form does not send, so an option with no field on the page (the homepage
     * title on a site with a static front page, a field another module hides) was wiped on every save.
     * keep_unshown_options() uses the list to save only the options the form showed.
     *
     * @param string $html The fields, already escaped where they were made.
     */
    private static function echo_with_field_list( string $html ): void {
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the form's own fields, escaped where they were made
        preg_match_all( '/\sname=["\']?([A-Za-z0-9_\-]+)/', $html, $m ); // WordPress's own dropdowns write name='...'
        $names = array_values( array_unique( $m[1] ) );
        echo '<input type="hidden" name="rankbix_seo_form_fields" value="' . esc_attr( implode( ',', $names ) ) . '">';
    }

    /**
     * Leaves out of the save every option of the Settings group that the form did not show (see echo_with_field_list()).
     * A form sent without the list (an old open tab) saves as before.
     *
     * @param array $allowed Options each settings group may save.
     */
    public static function keep_unshown_options( $allowed ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- options.php checked the settings nonce before this filter runs; this only narrows what it saves
        if ( ! is_array( $allowed ) || empty( $allowed['rankbix_seo_group'] ) || ! isset( $_POST['option_page'], $_POST['rankbix_seo_form_fields'] )
            || 'rankbix_seo_group' !== sanitize_key( wp_unslash( $_POST['option_page'] ) ) ) {
            return $allowed;
        }
        $shown = array_filter( array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['rankbix_seo_form_fields'] ) ) ) ) );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        if ( ! $shown ) return $allowed;
        $allowed['rankbix_seo_group'] = array_values( array_intersect( $allowed['rankbix_seo_group'], $shown ) );
        return $allowed;
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- All echo calls in this template use esc_html/esc_attr/esc_url; PHPCS cannot statically trace delegated helpers
    public function render_settings_page(): void {
        if ( ! rankbix_seo_can( 'settings' ) ) return;
        $is_admin = current_user_can( 'manage_options' ); // the Tools tab (API keys, data removal, import) is for administrators only
        self::header( 'rankbix-seo-settings', __( 'Settings', 'rankbix-seo' ), __( 'Configure homepage SEO, social sharing, XML sitemap, and advanced options.', 'rankbix-seo' ) );
        ?>
        <div class="rankbix-seo-tabs">
            <?php $this->render_settings_tab_buttons(); ?>
        </div>
        <form method="post" action="options.php" novalidate>
            <?php settings_fields( 'rankbix_seo_group' ); ?>
            <?php ob_start(); ?>
            <?php $this->render_tab_general(); ?>
            <?php $this->render_tab_social(); ?>
            <?php $this->render_tab_local(); ?>
            <?php $this->render_tab_sitemap(); ?>
            <?php $this->render_tab_breadcrumbs(); ?>
            <?php $this->render_tab_advanced(); ?>
            <?php $this->render_tab_robots(); ?>
            <?php if ( $is_admin ) $this->render_tab_tools(); ?>
            <?php self::echo_with_field_list( (string) ob_get_clean() ); ?>
            <div class="rbs-settings-save-bar">
                <span class="rbs-save-bar-hint"><?php esc_html_e( 'Changes apply to all tabs', 'rankbix-seo' ); ?></span>
                <button type="submit" name="submit" id="submit" class="rankbix-seo-btn rankbix-seo-primary"><?php esc_html_e( 'Save Settings', 'rankbix-seo' ); ?></button>
            </div>
        </form>
        <?php if ( $is_admin ) RankBixSEO_Settings_Transfer::render_form(); ?>
        <?php do_action( 'rankbix_seo_settings_tab_panels' ); ?>
        <?php self::footer();
    }


    private function render_settings_tab_buttons(): void {
        $display_tabs = [
            'general'     => [ 'label' => 'General',        'icon' => 'general'                                    ],
            'social'      => [ 'label' => 'Social',         'icon' => 'social-settings'                            ],
            'local'       => [ 'label' => 'Local Business', 'icon' => 'local'                                      ],
            'sitemap'     => [ 'label' => 'Sitemap',        'icon' => 'sitemap',     'module' => 'sitemap'         ],
            'breadcrumbs' => [ 'label' => 'Breadcrumbs',    'icon' => 'breadcrumbs', 'module' => 'breadcrumbs'     ],
        ];
        $technical_tabs = [
            'advanced' => [ 'label' => 'Advanced',          'icon' => 'advanced-settings' ],
            'robots'   => [ 'label' => 'Robots & Indexing', 'icon' => 'robots'            ],
            'tools'    => [ 'label' => 'Tools',             'icon' => 'settings'          ],
        ];
        if ( ! current_user_can( 'manage_options' ) ) unset( $technical_tabs['tools'] );
        $active = true;
        $render = function( array $tabs ) use ( &$active ): void {
            foreach ( $tabs as $id => $tab ) {
                if ( isset( $tab['module'] ) && ! rankbix_seo_module( $tab['module'] ) ) continue;
                ?>
                <button data-tab="<?php echo esc_attr( $id ); ?>"
                        class="rankbix-seo-tab<?php echo $active ? ' active' : ''; ?>"
                        onclick="rmsTab('<?php echo esc_js( $id ); ?>',this)">
                    <?php echo wp_kses_post( RankBixSEO_Icons::get( $tab['icon'], 'rankbix-seo-tab-icon' ) ); ?>
                    <span><?php echo esc_html( $tab['label'] ); ?></span>
                </button>
                <?php
                $active = false;
            }
        };
        $render( $display_tabs );
        do_action( 'rankbix_seo_settings_tab_buttons_display' );
        $render( $technical_tabs );
        do_action( 'rankbix_seo_settings_tab_buttons' );
    }

    private function render_tab_general(): void {
        ?>
        <div id="tab-general" class="rankbix-seo-panel active">
            <div class="rankbix-seo-card">
                <h3>Homepage SEO</h3>
                <?php
                $front_is_page  = get_option( 'show_on_front' ) === 'page';
                $front_page_id  = (int) get_option( 'page_on_front' );
                if ( $front_is_page && $front_page_id ) :
                    $front_edit_url = get_edit_post_link( $front_page_id );
                    $front_title    = get_the_title( $front_page_id );
                ?>
                <div class="rbs-info-banner">
                    <svg class="rbs-info-banner-icon" xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9.5z"/><polyline points="9 21 9 12 15 12 15 21"/></svg>
                    <div class="rbs-info-banner-body">
                        <p class="rbs-info-banner-title"><?php esc_html_e( 'Homepage is a static page', 'rankbix-seo' ); ?></p>
                        <p class="rbs-info-banner-text"><?php esc_html_e( 'SEO title and meta description for your homepage are set directly on the page - not here. Open the page editor and use the SEO meta box.', 'rankbix-seo' ); ?></p>
                        <?php if ( $front_edit_url ) : ?>
                        <a href="<?php echo esc_url( $front_edit_url ); ?>" class="rankbix-seo-btn rankbix-seo-primary rbs-info-banner-btn">
                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                            <?php
                            /* translators: %s: page or post title */
                            echo esc_html( sprintf( __( 'Edit "%s"', 'rankbix-seo' ), $front_title ) );
                            ?>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="rankbix-seo-field"><label>Title Separator</label>
                    <input type="text" name="rankbix_seo_separator" value="<?php echo esc_attr( get_option( 'rankbix_seo_separator', '–' ) ); ?>" class="rankbix-seo-input-small">
                    <div class="desc">Separates the page title from the site name across all pages, e.g. Post Title <strong>–</strong> Site Name. Common choices: <code>–</code> <code>|</code> <code>•</code></div>
                </div>
                <?php else : ?>
                <p class="rankbix-seo-note">Control how your homepage appears in Google search results. These settings apply to your homepage only. Individual posts and pages have their own SEO fields in the post editor.</p>
                <div class="rankbix-seo-row2">
                    <div class="rankbix-seo-field"><label for="rankbix_seo_home_title">Homepage Title</label>
                        <div class="rbs-var-field"><input type="text" id="rankbix_seo_home_title" name="rankbix_seo_home_title" value="<?php echo esc_attr(get_option('rankbix_seo_home_title')); ?>" placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>"><?php echo RankBixSEO_Meta::var_button( 'rankbix_seo_home_title', 'site' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in var_button() ?></div>
                        <div class="desc">Shown in browser tabs and as the blue clickable link in Google. Aim for <strong>50–60 characters</strong>. If left blank, your site name is used automatically.</div>
                    </div>
                    <div class="rankbix-seo-field"><label>Title Separator</label>
                        <input type="text" name="rankbix_seo_separator" value="<?php echo esc_attr(get_option('rankbix_seo_separator','–')); ?>" class="rankbix-seo-input-small">
                        <div class="desc">Separates the page title from the site name, e.g. Post Title <strong>–</strong> Site Name. Common choices: <code>–</code> <code>|</code> <code>•</code></div>
                    </div>
                </div>
                <div class="rankbix-seo-field"><label for="rankbix_seo_home_description">Homepage Meta Description</label>
                    <div class="rbs-var-field rbs-var-field--area"><textarea id="rankbix_seo_home_description" name="rankbix_seo_home_description"><?php echo esc_textarea(get_option('rankbix_seo_home_description')); ?></textarea><?php echo RankBixSEO_Meta::var_button( 'rankbix_seo_home_description', 'site' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in var_button() ?></div>
                    <div class="desc">The short summary Google shows beneath your title in search results. Keep it between <strong>120–158 characters</strong>. A clear, compelling description helps more people click through to your site. Google may sometimes use its own snippet instead, but setting this is still recommended.</div>
                </div>
                <?php
                // The preview shows what the homepage really prints: the same variables, separator and fallbacks
                // as RankBixSEO_Meta::build_title() / build_description() for a blog homepage.
                $hp_sitename = RankBixSEO_Meta::readable( get_bloginfo( 'name' ) );
                $hp_tagline  = RankBixSEO_Meta::readable( get_bloginfo( 'description' ) );
                $hp_vars     = array_merge(
                    [ '%site_name%' => $hp_sitename, '%sitename%' => $hp_sitename, '%year%' => gmdate( 'Y' ), '%month%' => gmdate( 'F' ), '%page%' => '' ],
                    RankBixSEO_Meta::extra_vars( implode( ' ', array_column( RankBixSEO_Meta::variable_menu(), 'token' ) ), null )
                );
                $hp_icon     = get_site_icon_url( 32 );
                $hp_crumb    = untrailingslashit( (string) preg_replace( '#^https?://#', '', home_url( '/' ) ) );
                ?>
                <div class="rbs-serp-preview-wrap">
                    <p class="rbs-serp-label"><?php esc_html_e( 'Google Preview', 'rankbix-seo' ); ?></p>
                    <div class="rbs-serp-preview" aria-live="polite">
                        <div class="rbp-serp-url-row">
                            <div class="rbp-serp-favicon">
                                <?php if ( $hp_icon ) : ?>
                                <img src="<?php echo esc_url( $hp_icon ); ?>" width="16" height="16" alt="">
                                <?php else : ?>
                                <svg width="14" height="14" viewBox="0 0 14 14" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><circle cx="7" cy="7" r="7" fill="#e8eaed"/><text x="7" y="11" text-anchor="middle" font-size="8" fill="#5f6368" font-family="arial,sans-serif">G</text></svg>
                                <?php endif; ?>
                            </div>
                            <div class="rbp-serp-url-info">
                                <div class="rbp-serp-site-name"><?php echo esc_html( $hp_sitename ); ?></div>
                                <div class="rbp-serp-breadcrumb"><?php echo esc_html( $hp_crumb ); ?></div>
                            </div>
                            <div class="rbp-serp-kebab" aria-hidden="true">&#8942;</div>
                        </div>
                        <div class="rbp-serp-title" id="rbs-serp-title"></div>
                        <div class="rbp-serp-desc-row" id="rbs-serp-desc"></div>
                    </div>
                </div>
                <script>
                (function () {
                    var vars       = <?php echo wp_json_encode( (object) $hp_vars ); ?>;
                    var siteName   = <?php echo wp_json_encode( $hp_sitename ); ?>;
                    var tagline    = <?php echo wp_json_encode( $hp_tagline ); ?>;
                    var noDescText = <?php echo wp_json_encode( __( 'No description: search engines will write their own snippet from the page.', 'rankbix-seo' ) ); ?>;
                    function field( sel ) { return document.querySelector( sel ); }
                    function decode( text ) { var t = document.createElement( 'textarea' ); t.innerHTML = String( text || '' ); return t.value; }
                    // Same rules as the front end: the saved separator, or "–" when it is empty.
                    function separator() { var i = field( 'input[name="rankbix_seo_separator"]' ); var v = i ? decode( i.value ).trim() : ''; return v || '–'; }
                    function resolve( text ) {
                        text = String( text || '' );
                        if ( text.indexOf( '%' ) !== -1 ) {
                            var all = Object.assign( {}, vars, { '%sep%': separator() } );
                            Object.keys( all ).forEach( function ( k ) { text = text.split( k ).join( all[ k ] == null ? '' : String( all[ k ] ) ); } );
                            text = text.replace( /%[a-z][a-z0-9_]*%/g, '' );
                        }
                        return decode( text.replace( /\s{2,}/g, ' ' ) ).trim();
                    }
                    function update() {
                        var titleIn = field( 'input[name="rankbix_seo_home_title"]' );
                        var descIn  = field( 'textarea[name="rankbix_seo_home_description"]' );
                        var titleEl = document.getElementById( 'rbs-serp-title' );
                        var descEl  = document.getElementById( 'rbs-serp-desc' );
                        if ( ! titleEl || ! descEl ) return;
                        var t = titleIn && titleIn.value.trim() ? resolve( titleIn.value ) : ( tagline ? siteName + ' ' + separator() + ' ' + tagline : siteName );
                        var d = descIn && descIn.value.trim() ? resolve( descIn.value ) : tagline;
                        titleEl.textContent = t || siteName;
                        descEl.textContent  = d || noDescText;
                        descEl.classList.toggle( 'rbs-serp-desc--none', ! d );
                    }
                    function start() {
                        [ 'input[name="rankbix_seo_home_title"]', 'textarea[name="rankbix_seo_home_description"]', 'input[name="rankbix_seo_separator"]' ].forEach( function ( sel ) {
                            var el = field( sel );
                            if ( el ) el.addEventListener( 'input', update );
                        } );
                        update();
                    }
                    if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', start ); else start();
                }());
                </script>
                <?php endif; ?>
            </div>
            <div class="rankbix-seo-card">
                <h3>Content Analysis</h3>
                <div class="rankbix-seo-field"><label><input type="hidden" name="rankbix_seo_keyword_analysis" value="0"><input type="checkbox" name="rankbix_seo_keyword_analysis" value="1" <?php checked(get_option('rankbix_seo_keyword_analysis',1),'1'); ?>> Enable focus keyword analysis in post editor</label></div>
            </div>
            <div class="rankbix-seo-card">
                <h3>Title &amp; Description Templates</h3>
                <p class="rankbix-seo-note"><?php esc_html_e( 'The SEO title and meta description each post type gets when a post\'s own fields are empty. They stay up to date when you rename a post. Leave a template empty for the default: the post title with your site name, and the first 155 characters of the content.', 'rankbix-seo' ); ?>
                <br><?php
                echo wp_kses(
                    sprintf(
                        /* translators: 1-4: template variables shown as code, such as %post_title% */
                        __( 'Use the Variables button in a field to insert %1$s, %2$s, custom fields (%3$s) and more. Page 2 onwards of a list gets "Page 2 of 5" automatically; use %4$s to place it yourself.', 'rankbix-seo' ),
                        '<code>%post_title%</code>', '<code>%category%</code>', '<code>%cf_field_name%</code>', '<code>%page%</code>'
                    ),
                    [ 'code' => [] ]
                );
                ?>
                </p>
                <div class="rankbix-seo-grid-2">
                <?php
                $tpl_types = RankBixSEO_Indexing::content_post_types(); // no rows for builder templates
                foreach ($tpl_types as $pt_name => $pt_obj):
                    $opt = 'rankbix_seo_tpl_' . $pt_name;
                ?>
                <div class="rankbix-seo-field rbs-tpl-pair">
                    <label class="rankbix-seo-field-label-strong"><?php echo esc_html($pt_obj->labels->singular_name); ?></label>
                    <label class="rbs-tpl-sub" for="<?php echo esc_attr( $opt ); ?>"><?php esc_html_e( 'SEO title', 'rankbix-seo' ); ?></label>
                    <div class="rbs-var-field">
                    <input type="text" id="<?php echo esc_attr( $opt ); ?>" name="<?php echo esc_attr($opt); ?>"
                           value="<?php echo esc_attr(get_option($opt,'')); ?>"
                           placeholder="<?php echo esc_attr( RankBixSEO_Meta::DEFAULT_TITLE_TPL ); ?>"
                           >
                    <?php echo RankBixSEO_Meta::var_button( $opt, 'post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in var_button() ?></div>
                    <?php $dopt = 'rankbix_seo_desc_tpl_' . $pt_name; ?>
                    <label class="rbs-tpl-sub" for="<?php echo esc_attr( $dopt ); ?>"><?php esc_html_e( 'Meta description', 'rankbix-seo' ); ?></label>
                    <div class="rbs-var-field">
                    <input type="text" id="<?php echo esc_attr( $dopt ); ?>" name="<?php echo esc_attr( $dopt ); ?>"
                           value="<?php echo esc_attr( get_option( $dopt, '' ) ); ?>"
                           placeholder="<?php echo esc_attr( RankBixSEO_Meta::DEFAULT_DESC_TPL ); ?>"
                           >
                    <?php echo RankBixSEO_Meta::var_button( $dopt, 'post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in var_button() ?></div>
                </div>
                <?php endforeach; ?>
                <div class="rankbix-seo-field">
                    <label class="rankbix-seo-field-label-strong" for="rankbix_seo_tpl_taxonomy">Taxonomy Archives</label>
                    <div class="rbs-var-field">
                    <input type="text" id="rankbix_seo_tpl_taxonomy" name="rankbix_seo_tpl_taxonomy"
                           value="<?php echo esc_attr(get_option('rankbix_seo_tpl_taxonomy','')); ?>"
                           placeholder="%term_title% %sep% %site_name%">
                    <?php echo RankBixSEO_Meta::var_button( 'rankbix_seo_tpl_taxonomy', 'archive' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in var_button() ?></div>
                </div>
                </div>
            </div>
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( 'SEO Meta Box - Post Types', 'rankbix-seo' ); ?></h3>
                <p class="rankbix-seo-note"><?php esc_html_e( 'Choose which post types show the Rank Bix SEO meta box in the editor. Uncheck post types you do not need to manage SEO for.', 'rankbix-seo' ); ?></p>
                <p class="rankbix-seo-note" style="margin-top:4px;"><?php esc_html_e( 'Post and Page are always enabled and cannot be disabled. Builder templates, such as Elementor Saved Templates, are not listed: they are parts of pages, not pages search engines show.', 'rankbix-seo' ); ?></p>
                <?php
                // Real pages of the site only: builder templates (Elementor Saved Templates and the like) have no page to rank.
                $all_pts      = RankBixSEO_Indexing::content_post_types();
                $enabled_pts  = RankBixSEO_Indexing::seo_box_post_types();
                $always_on    = [ 'post', 'page' ];
                ?>
                <input type="hidden" name="rankbix_seo_enabled_post_types[]" value="">
                <div class="rankbix-seo-grid-gap-6">
                    <?php foreach ( $all_pts as $pt_slug => $pt_obj ) :
                        $is_locked = in_array( $pt_slug, $always_on, true );
                    ?>
                    <label style="<?php echo $is_locked ? 'opacity:0.6;cursor:not-allowed;' : ''; ?>">
                        <input type="checkbox"
                            name="rankbix_seo_enabled_post_types[]"
                            value="<?php echo esc_attr( $pt_slug ); ?>"
                            <?php checked( $is_locked || in_array( $pt_slug, $enabled_pts, true ) ); ?>
                            <?php disabled( $is_locked ); ?>>
                        <?php echo esc_html( $pt_obj->labels->singular_name ); ?> <code><?php echo esc_html( $pt_slug ); ?></code>
                        <?php if ( $is_locked ) : ?><span style="font-size:11px;color:#6b7280;margin-left:4px;"><?php esc_html_e( '(always on)', 'rankbix-seo' ); ?></span><?php endif; ?>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( 'Image SEO', 'rankbix-seo' ); ?></h3>
                <p class="rankbix-seo-note"><?php esc_html_e( 'Templates auto-fill alt and title attributes for newly uploaded images. Available variables:', 'rankbix-seo' ); ?> <code class="rankbix-seo-codevar">%post_title%</code> <code class="rankbix-seo-codevar">%filename%</code> <code class="rankbix-seo-codevar">%site_name%</code></p>
                <div class="rankbix-seo-row2 rankbix-seo-row2--fields">
                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Alt text template', 'rankbix-seo' ); ?></label>
                        <input type="text" name="rankbix_seo_img_alt_template"
                               value="<?php echo esc_attr( get_option( 'rankbix_seo_img_alt_template', '' ) ); ?>"
                               placeholder="<?php esc_attr_e( '%post_title%', 'rankbix-seo' ); ?>">
                        <div class="desc"><?php esc_html_e( 'Applied when an image is uploaded. Leave blank to use the cleaned filename.', 'rankbix-seo' ); ?></div>
                    </div>
                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Title attribute template', 'rankbix-seo' ); ?></label>
                        <input type="text" name="rankbix_seo_img_title_template"
                               value="<?php echo esc_attr( get_option( 'rankbix_seo_img_title_template', '' ) ); ?>"
                               placeholder="<?php esc_attr_e( '%post_title%', 'rankbix-seo' ); ?>">
                        <div class="desc"><?php esc_html_e( 'Applied to title="" in content. Leave blank to copy from alt text.', 'rankbix-seo' ); ?></div>
                    </div>
                </div>
            </div>
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( 'Admin Toolbar', 'rankbix-seo' ); ?></h3>
                <div class="rankbix-seo-field">
                    <label><input type="hidden" name="rankbix_seo_toolbar_alerts_enabled" value="0"><input type="checkbox" name="rankbix_seo_toolbar_alerts_enabled" value="1" <?php checked( get_option( 'rankbix_seo_toolbar_alerts_enabled', 1 ), '1' ); ?>>
                    <?php esc_html_e( 'Show SEO alert badges in the admin toolbar', 'rankbix-seo' ); ?></label>
                    <div class="desc"><?php esc_html_e( 'Uncheck to hide the red alert badges (e.g. "No Home Title", "Sitemap Off") from the toolbar. The Rank Bix SEO menu itself is always visible.', 'rankbix-seo' ); ?></div>
                </div>
                <div class="rankbix-seo-field">
                    <label><input type="hidden" name="rankbix_seo_toolbar_score_hidden" value="0"><input type="checkbox" name="rankbix_seo_toolbar_score_hidden" value="1" <?php checked( get_option( 'rankbix_seo_toolbar_score_hidden', 0 ), '1' ); ?>>
                    <?php esc_html_e( 'Hide SEO score badge from the admin toolbar', 'rankbix-seo' ); ?></label>
                    <div class="desc"><?php esc_html_e( 'Hides the coloured score pill (e.g. "13") shown next to the Rank Bix SEO toolbar menu when viewing or editing a post. Useful on PHP-template sites where the score may not reflect actual frontend output.', 'rankbix-seo' ); ?></div>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_tab_social(): void {
        ?>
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
                            <button type="button" class="rankbix-seo-btn" onclick="rmsMedia()">Choose Image</button>
                            <button type="button" class="rankbix-seo-btn" onclick="rmsRemoveDefaultOg()">Remove</button>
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
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( 'Social Accounts', 'rankbix-seo' ); ?></h3>
                <div class="rankbix-seo-field">
                    <label><?php esc_html_e( 'Twitter / X Site Handle', 'rankbix-seo' ); ?></label>
                    <input type="text" name="rankbix_seo_twitter_site" value="<?php echo esc_attr( get_option( 'rankbix_seo_twitter_site' ) ); ?>" placeholder="@yourbrand">
                    <div class="desc"><?php esc_html_e( 'Output as twitter:site. Include the @ sign. Identifies your brand on Twitter/X Cards.', 'rankbix-seo' ); ?></div>
                </div>
                <div class="rankbix-seo-field">
                    <label><?php esc_html_e( 'Facebook App ID', 'rankbix-seo' ); ?></label>
                    <input type="text" name="rankbix_seo_fb_app_id" value="<?php echo esc_attr( get_option( 'rankbix_seo_fb_app_id' ) ); ?>" placeholder="123456789012345">
                    <div class="desc"><?php esc_html_e( 'Output as fb:app_id. Required for Facebook Insights and proper Open Graph attribution. Get it from developers.facebook.com.', 'rankbix-seo' ); ?></div>
                </div>
            </div>
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( 'Organization / Person', 'rankbix-seo' ); ?> <small style="font-weight:400;color:#777"><?php esc_html_e( 'Knowledge Graph', 'rankbix-seo' ); ?></small></h3>
                <div class="desc rankbix-seo-mb-8"><?php esc_html_e( 'Output an Organization or Person JSON-LD block on your homepage to power Google\'s Knowledge Panel for your brand.', 'rankbix-seo' ); ?></div>
                <div class="rankbix-seo-field">
                    <label><?php esc_html_e( 'This site represents a', 'rankbix-seo' ); ?></label>
                    <select name="rankbix_seo_org_type">
                        <option value="" <?php selected( get_option( 'rankbix_seo_org_type' ), '' ); ?>><?php esc_html_e( '-- Disabled --', 'rankbix-seo' ); ?></option>
                        <option value="Organization" <?php selected( get_option( 'rankbix_seo_org_type' ), 'Organization' ); ?>><?php esc_html_e( 'Organization / Brand / Business', 'rankbix-seo' ); ?></option>
                        <option value="Person" <?php selected( get_option( 'rankbix_seo_org_type' ), 'Person' ); ?>><?php esc_html_e( 'Person / Individual / Blogger', 'rankbix-seo' ); ?></option>
                    </select>
                </div>
                <div class="rankbix-seo-field">
                    <label><?php esc_html_e( 'Name', 'rankbix-seo' ); ?></label>
                    <input type="text" name="rankbix_seo_org_name" value="<?php echo esc_attr( get_option( 'rankbix_seo_org_name' ) ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
                    <div class="desc"><?php esc_html_e( 'Your brand or personal name. Defaults to site name if empty.', 'rankbix-seo' ); ?></div>
                </div>
                <div class="rankbix-seo-field">
                    <label><?php esc_html_e( 'Alternate Name', 'rankbix-seo' ); ?></label>
                    <input type="text" name="rankbix_seo_org_alt_name" value="<?php echo esc_attr( get_option( 'rankbix_seo_org_alt_name' ) ); ?>">
                    <div class="desc"><?php esc_html_e( 'Another name people know you by, such as a longer brand name or an abbreviation. Optional.', 'rankbix-seo' ); ?></div>
                </div>
                <div class="rankbix-seo-field">
                    <label><?php esc_html_e( 'Logo', 'rankbix-seo' ); ?></label>
                    <?php
                    $org_logo_id  = (int) get_option( 'rankbix_seo_org_logo' );
                    $org_logo_url = $org_logo_id ? wp_get_attachment_image_url( $org_logo_id, 'medium' ) : '';
                    ?>
                    <div class="rankbix-seo-flex-wrap">
                        <input type="hidden" id="rankbix_seo_org_logo" name="rankbix_seo_org_logo" value="<?php echo esc_attr( $org_logo_id ); ?>">
                        <div id="rankbix_seo_org_logo_preview" class="rankbix-seo-flex">
                            <?php if ( $org_logo_url ): ?>
                                <img id="rankbix_seo_org_logo_img" src="<?php echo esc_url( $org_logo_url ); ?>" class="rankbix-seo-img-preview">
                            <?php else: ?>
                                <span id="rankbix_seo_org_logo_placeholder" class="desc"><?php esc_html_e( 'No logo set', 'rankbix-seo' ); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="rankbix-seo-flex">
                            <button type="button" class="rankbix-seo-btn" onclick="rmsOrgLogo()"><?php esc_html_e( 'Choose Logo', 'rankbix-seo' ); ?></button>
                            <button type="button" class="rankbix-seo-btn" onclick="rmsRemoveOrgLogo()"><?php esc_html_e( 'Remove', 'rankbix-seo' ); ?></button>
                        </div>
                    </div>
                    <div class="desc"><?php esc_html_e( 'Recommended: at least 112×112px, any format. Used in Google Knowledge Panel.', 'rankbix-seo' ); ?></div>
                </div>
                <div class="rankbix-seo-field">
                    <label><?php esc_html_e( 'Website URL', 'rankbix-seo' ); ?></label>
                    <input type="text" name="rankbix_seo_org_url" value="<?php echo esc_attr( get_option( 'rankbix_seo_org_url' ) ); ?>" placeholder="<?php echo esc_url( home_url( '/' ) ); ?>">
                    <div class="desc"><?php esc_html_e( 'Defaults to your site URL if empty.', 'rankbix-seo' ); ?></div>
                </div>
                <div class="rankbix-seo-field">
                    <label><?php esc_html_e( 'Description', 'rankbix-seo' ); ?></label>
                    <textarea name="rankbix_seo_org_description" rows="2" style="width:100%"><?php echo esc_textarea( get_option( 'rankbix_seo_org_description' ) ); ?></textarea>
                    <div class="desc"><?php esc_html_e( 'One or two sentences about who you are and what you do. Optional.', 'rankbix-seo' ); ?></div>
                </div>
                <div class="rankbix-seo-field">
                    <label for="rankbix_seo_org_founder"><?php esc_html_e( 'Founder', 'rankbix-seo' ); ?></label>
                    <?php
                    wp_dropdown_users( [
                        'name'              => 'rankbix_seo_org_founder',
                        'id'                => 'rankbix_seo_org_founder',
                        'selected'          => (int) get_option( 'rankbix_seo_org_founder', 0 ),
                        'capability'        => [ 'edit_posts' ],
                        'show_option_none'  => __( '-- None --', 'rankbix-seo' ),
                        'option_none_value' => 0,
                    ] );
                    ?>
                    <div class="desc"><?php esc_html_e( 'Organizations only. Adds this user as the founder, linked to their author page and the Website field in their profile.', 'rankbix-seo' ); ?></div>
                </div>
                <div class="rankbix-seo-field">
                    <label><?php esc_html_e( 'Social Profile URLs', 'rankbix-seo' ); ?></label>
                    <textarea name="rankbix_seo_org_social" rows="5" style="width:100%;font-family:monospace;font-size:13px"><?php echo esc_textarea( get_option( 'rankbix_seo_org_social' ) ); ?></textarea>
                    <div class="desc"><?php esc_html_e( 'One URL per line - Facebook, Twitter/X, LinkedIn, Instagram, YouTube, etc. Added to the sameAs property of your Knowledge Graph schema.', 'rankbix-seo' ); ?></div>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_tab_local(): void {
        ?>
        <div id="tab-local" class="rankbix-seo-panel">
            <div class="rankbix-seo-card">
                <h3>Local Business Schema <small style="font-weight:400;color:#777">(optional)</small></h3>
                <?php // Business type first on its own row, then the details in full pairs: name and phone, then the address in reading order, then the map coordinates. ?>
                <div class="rankbix-seo-field"><label>Business Type</label>
                    <select name="rankbix_seo_local_type">
                        <?php foreach(['LocalBusiness','Restaurant','Store','MedicalBusiness','LegalService','FinancialService','Hotel','AutoDealer'] as $t): ?>
                        <option value="<?php echo esc_attr( $t ); ?>" <?php selected( get_option( 'rankbix_seo_local_type', 'LocalBusiness' ), $t ); ?>><?php echo esc_html( $t ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="rankbix-seo-row2 rankbix-seo-row2--fields">
                    <div class="rankbix-seo-field"><label>Business Name</label><input type="text" name="rankbix_seo_local_name" value="<?php echo esc_attr(get_option('rankbix_seo_local_name')); ?>"></div>
                    <div class="rankbix-seo-field"><label>Phone</label><input type="text" name="rankbix_seo_local_phone" value="<?php echo esc_attr(get_option('rankbix_seo_local_phone')); ?>"></div>
                    <div class="rankbix-seo-field"><label>Street Address</label><input type="text" name="rankbix_seo_local_address" value="<?php echo esc_attr(get_option('rankbix_seo_local_address')); ?>"></div>
                    <div class="rankbix-seo-field"><label>City</label><input type="text" name="rankbix_seo_local_city" value="<?php echo esc_attr(get_option('rankbix_seo_local_city')); ?>"></div>
                    <div class="rankbix-seo-field"><label for="rankbix_seo_local_postcode"><?php esc_html_e( 'Postcode / ZIP code', 'rankbix-seo' ); ?></label><input type="text" id="rankbix_seo_local_postcode" name="rankbix_seo_local_postcode" value="<?php echo esc_attr( (string) get_option( 'rankbix_seo_local_postcode', '' ) ); ?>" placeholder="SW1A 1AA"></div>
                    <div class="rankbix-seo-field"><label>Country Code</label><input type="text" name="rankbix_seo_local_country" value="<?php echo esc_attr(get_option('rankbix_seo_local_country')); ?>" placeholder="US"></div>
                    <div class="rankbix-seo-field"><label>Latitude</label><input type="text" name="rankbix_seo_local_lat" value="<?php echo esc_attr(get_option('rankbix_seo_local_lat')); ?>" placeholder="51.5074"></div>
                    <div class="rankbix-seo-field"><label>Longitude</label><input type="text" name="rankbix_seo_local_lng" value="<?php echo esc_attr(get_option('rankbix_seo_local_lng')); ?>" placeholder="-0.1278"></div>
                </div>
                <div class="rankbix-seo-field">
                    <label><?php esc_html_e( 'Opening Hours', 'rankbix-seo' ); ?> <span style="font-weight:400;color:#777"><?php esc_html_e( '(one entry per line)', 'rankbix-seo' ); ?></span></label>
                    <textarea name="rankbix_seo_local_hours" rows="4" placeholder="Mo-Fr 09:00-17:00&#10;Sa 10:00-14:00"><?php echo esc_textarea( get_option('rankbix_seo_local_hours') ); ?></textarea>
                    <div class="desc"><?php esc_html_e( 'Format: ', 'rankbix-seo' ); ?><code>Mo-Fr 09:00-17:00</code>. <?php esc_html_e( 'Days: Mo Tu We Th Fr Sa Su. Follows ', 'rankbix-seo' ); ?><a href="https://schema.org/openingHours" target="_blank">schema.org/openingHours</a>.</div>
                </div>
            </div>
            <?php do_action( 'rankbix_seo_after_local_business_settings' ); ?>
        </div>
        <?php
    }

    private function render_tab_sitemap(): void {
        $sitemap_on = rankbix_seo_module( 'sitemap' );
        $fmt        = get_option( 'rankbix_seo_sitemap_format', 'xml' );
        ?>
        <div id="tab-sitemap" class="rankbix-seo-panel">
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( 'Sitemap Status', 'rankbix-seo' ); ?></h3>
                <?php if ( $sitemap_on ) : ?>
                    <p><?php esc_html_e( 'Sitemap is', 'rankbix-seo' ); ?> <strong><?php esc_html_e( 'active', 'rankbix-seo' ); ?></strong>:</p>
                    <p><a href="<?php echo esc_url( home_url( '/sitemap_index.xml' ) ); ?>" target="_blank" class="rankbix-seo-mono-input" style="display:inline-block;padding:4px 8px"><?php echo esc_html( home_url( '/sitemap_index.xml' ) ); ?></a></p>
                    <div class="rankbix-seo-flex-wrap rankbix-seo-mt-10">
                        <a href="<?php echo esc_url( home_url( '/sitemap_index.xml' ) ); ?>" target="_blank" class="rankbix-seo-btn rankbix-seo-primary"><?php esc_html_e( 'View Sitemap', 'rankbix-seo' ); ?> &rarr;</a>
                        <a href="https://search.google.com/search-console" target="_blank" class="rankbix-seo-btn"><?php esc_html_e( 'Submit to Google Search Console', 'rankbix-seo' ); ?> &nearr;</a>
                    </div>
                <?php else : ?>
                    <p><?php esc_html_e( 'Sitemap is', 'rankbix-seo' ); ?> <strong><?php esc_html_e( 'disabled', 'rankbix-seo' ); ?></strong>. <?php esc_html_e( 'Enable the Sitemap module in Features to activate it.', 'rankbix-seo' ); ?></p>
                <?php endif; ?>
            </div>
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( "What's Included", 'rankbix-seo' ); ?></h3>
                <div class="rankbix-seo-row2">
                    <ul style="font-size:13px;line-height:2.2">
                        <li><?php esc_html_e( 'Your homepage', 'rankbix-seo' ); ?></li>
                        <li><?php esc_html_e( 'Every public post type: posts, pages, products and custom post types', 'rankbix-seo' ); ?></li>
                        <li><?php esc_html_e( 'Featured and in-content images (image sitemap)', 'rankbix-seo' ); ?></li>
                    </ul>
                    <ul style="font-size:13px;line-height:2.2">
                        <li><?php esc_html_e( 'Every public taxonomy: categories, tags, product categories and custom taxonomies', 'rankbix-seo' ); ?></li>
                        <li><?php esc_html_e( 'Large sites are split into files of 1,000 URLs', 'rankbix-seo' ); ?></li>
                    </ul>
                </div>
                <div class="rankbix-seo-tip"><?php esc_html_e( 'Left out automatically: anything set to noindex (in the SEO box, by post type, by taxonomy or by the thin content rule), password-protected posts, and page-builder templates.', 'rankbix-seo' ); ?></div>
            </div>
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( 'Exclude Post Types', 'rankbix-seo' ); ?></h3>
                <div class="rankbix-seo-field">
                    <div class="desc rankbix-seo-mb-8"><?php esc_html_e( 'All of these are in the XML sitemap. Tick a post type to leave it out.', 'rankbix-seo' ); ?></div>
                    <?php
                    $excluded_types = (array) get_option( 'rankbix_seo_sitemap_exclude_types', [] );
                    foreach ( RankBixSEO_Indexing::content_post_types() as $pt ) :
                    ?>
                    <label class="rankbix-seo-check-row">
                        <input type="checkbox" name="rankbix_seo_sitemap_exclude_types[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( in_array( $pt->name, $excluded_types, true ), true ); ?>>
                        <?php echo esc_html( $pt->label ); ?> <code class="rankbix-seo-slug"><?php echo esc_html( $pt->name ); ?></code>
                    </label>
                    <?php endforeach; ?>
                    <input type="hidden" name="rankbix_seo_sitemap_exclude_types_submitted" value="1">
                </div>
            </div>
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( 'Exclude Taxonomies', 'rankbix-seo' ); ?></h3>
                <div class="rankbix-seo-field">
                    <div class="desc rankbix-seo-mb-8"><?php esc_html_e( 'All of these archive types are in the XML sitemap. Tick a taxonomy to leave it out.', 'rankbix-seo' ); ?></div>
                    <?php
                    $excluded_taxes = (array) get_option( 'rankbix_seo_sitemap_exclude_taxonomies', [] );
                    foreach ( RankBixSEO_Indexing::content_taxonomies() as $tax ) :
                    ?>
                    <label class="rankbix-seo-check-row">
                        <input type="checkbox" name="rankbix_seo_sitemap_exclude_taxonomies[]" value="<?php echo esc_attr( $tax->name ); ?>" <?php checked( in_array( $tax->name, $excluded_taxes, true ), true ); ?>>
                        <?php echo esc_html( $tax->label ); ?> <code class="rankbix-seo-slug"><?php echo esc_html( $tax->name ); ?></code>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( 'Sitemap Settings', 'rankbix-seo' ); ?></h3>
                <div class="rankbix-seo-field">
                    <label class="rankbix-seo-field-label-strong"><?php esc_html_e( 'Sitemap Format', 'rankbix-seo' ); ?></label>
                    <label class="rankbix-seo-label-block">
                        <input type="radio" name="rankbix_seo_sitemap_format" value="xml" <?php checked($fmt,'xml'); ?>>
                        <?php esc_html_e( 'XML only (machine-readable, submit to Google/Bing)', 'rankbix-seo' ); ?>
                    </label>
                    <label class="rankbix-seo-label-block">
                        <input type="radio" name="rankbix_seo_sitemap_format" value="html" <?php checked($fmt,'html'); ?>>
                        <?php esc_html_e( 'HTML only (human-friendly page listing)', 'rankbix-seo' ); ?>
                    </label>
                    <label class="rankbix-seo-label-block">
                        <input type="radio" name="rankbix_seo_sitemap_format" value="both" <?php checked($fmt,'both'); ?>>
                        <?php esc_html_e( 'Both (XML for search engines + HTML for visitors)', 'rankbix-seo' ); ?>
                    </label>
                </div>
                <div class="rankbix-seo-field rankbix-seo-flex-wrap">
                    <?php if ( $fmt !== 'html' ) : ?>
                    <a href="<?php echo esc_url(home_url('/sitemap_index.xml')); ?>" target="_blank" class="rankbix-seo-btn"><?php esc_html_e( 'View XML Sitemap →', 'rankbix-seo' ); ?></a>
                    <?php endif; ?>
                    <?php if ( $fmt !== 'xml' ) : ?>
                    <a href="<?php echo esc_url(home_url('/html-sitemap/')); ?>" target="_blank" class="rankbix-seo-btn"><?php esc_html_e( 'View HTML Sitemap →', 'rankbix-seo' ); ?></a>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(home_url('/news-sitemap.xml')); ?>" target="_blank" class="rankbix-seo-btn"><?php esc_html_e( 'View News Sitemap →', 'rankbix-seo' ); ?></a>
                </div>
                <?php if ( $fmt !== 'xml' ) : ?>
                <div class="rankbix-seo-tip rankbix-seo-mt-10">
                    <strong><?php esc_html_e( 'Shortcode:', 'rankbix-seo' ); ?></strong>
                    <code>[rankbix_seo_sitemap]</code>: <?php esc_html_e( 'paste into any page to show the HTML sitemap there.', 'rankbix-seo' ); ?><br>
                    <?php esc_html_e( 'Options:', 'rankbix-seo' ); ?>
                    <code>[rankbix_seo_sitemap show_tags="0" columns="3" orderby="date"]</code>
                </div>
                <?php endif; ?>
                <div class="desc rankbix-seo-mt-10">
                    <?php esc_html_e( 'Google and Bing find the sitemap through the Sitemap line in robots.txt and through Search Console or Bing Webmaster Tools. Bing and other engines are also told about new content instantly through IndexNow.', 'rankbix-seo' ); ?><br>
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
        <?php
    }

    private function render_tab_advanced(): void {
        ?>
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
                <h3><?php esc_html_e( 'RSS Feed', 'rankbix-seo' ); ?></h3>
                <p class="rankbix-seo-note"><?php esc_html_e( 'Some sites copy posts automatically from RSS feeds. A short line at the end of each feed item means those copies link back to your original post, so search engines can tell which one came first.', 'rankbix-seo' ); ?></p>
                <div class="rankbix-seo-field">
                    <label class="rankbix-seo-check-row"><input type="hidden" name="rankbix_seo_rss_source_link" value="0"><input type="checkbox" name="rankbix_seo_rss_source_link" value="1" <?php checked( get_option( 'rankbix_seo_rss_source_link', 0 ), '1' ); ?>> <?php esc_html_e( 'Add "The post ... appeared first on ..." with links to the end of each RSS item', 'rankbix-seo' ); ?></label>
                </div>
            </div>
            <?php if ( rankbix_seo_module( 'headless', false ) ) RankBixSEO_Headless::render_card(); ?>
        </div>
        <?php
    }

    private function render_tab_robots(): void {
        ?>
        <!-- ROBOTS & INDEXING TAB -->
        <div id="tab-robots" class="rankbix-seo-panel">
            <?php if ( rankbix_seo_module( 'robots' ) ) :
                $rbx_editor_text  = RankBixSEO_Robots::editor_text();
                $rbx_default_text = RankBixSEO_Robots::default_rules();
                $rbx_phys_exists  = file_exists( ABSPATH . 'robots.txt' );
                $rbx_public       = '0' !== (string) get_option( 'blog_public' );
                $rbx_site_host    = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );                $rbx_nonce        = wp_create_nonce( 'rankbix_seo_robots_file' );
                $rbx_file_raw     = $rbx_phys_exists ? (string) file_get_contents( ABSPATH . 'robots.txt' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file
                // What /robots.txt serves right now, built the way WordPress builds it (saved settings, not unsaved edits).
                if ( $rbx_phys_exists ) {
                    $rbx_served = $rbx_file_raw;
                } else {
                    $rbx_served = $rbx_default_text; // what do_robots() starts from, public or not
                    $rbx_served = (string) apply_filters( 'robots_txt', $rbx_served, $rbx_public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP core hook name.
                }
            ?>
            <div class="rankbix-seo-card rbx-rtxt-card">

                <?php if ( $rbx_phys_exists ) : ?>
                <div class="rbx-rtxt-notice">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    <span><?php esc_html_e( 'A robots.txt file in your site root is served instead of these rules, so changes here have no effect while it exists. Copy its rules into the editor, save, then delete the file.', 'rankbix-seo' ); ?></span>
                    <span class="rbx-rtxt-notice-actions">
                        <button type="button" class="rankbix-seo-btn rbx-rtxt-action-btn" onclick="rbxRtxtCopyFile()"><?php esc_html_e( 'Copy file into editor', 'rankbix-seo' ); ?></button>
                        <?php if ( rankbix_seo_can_edit_server_files() ) : ?>
                        <button type="button" class="rankbix-seo-btn rbx-rtxt-action-btn" onclick="rbxRtxtDeleteFile()"><?php esc_html_e( 'Delete file', 'rankbix-seo' ); ?></button>
                        <?php endif; ?>
                    </span>
                </div>
                <?php elseif ( ! $rbx_public ) : ?>
                <div class="rbx-rtxt-notice">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    <span><?php esc_html_e( '"Discourage search engines from indexing this site" is on in Settings > Reading, so these rules are not used. WordPress serves its default rules and asks search engines not to index every page.', 'rankbix-seo' ); ?></span>
                    <a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>"><?php esc_html_e( 'Reading settings', 'rankbix-seo' ); ?> &rarr;</a>
                </div>
                <?php endif; ?>

                <!-- Card header -->
                <div class="rbx-rtxt-hdr">
                    <div class="rbx-rtxt-title">
                        <span class="rbx-rtxt-dot<?php echo $rbx_phys_exists ? ' rbx-rtxt-dot--warn' : ''; ?>"></span>
                        <code>robots.txt</code>
                        <span class="rbx-rtxt-badge"><?php echo $rbx_phys_exists ? esc_html__( 'physical file', 'rankbix-seo' ) : esc_html__( 'virtual', 'rankbix-seo' ); ?></span>
                        <a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank" class="rbx-rtxt-view-link">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                            <?php esc_html_e( 'View', 'rankbix-seo' ); ?>
                        </a>
                    </div>
                    <div class="rbx-rtxt-tabs rbs-seg" role="tablist">
                        <button type="button" class="rankbix-seo-btn rankbix-seo-sm rankbix-seo-primary rbx-rtxt-tab rbx-rtxt-tab--on" id="rbx-rtxt-btn-editor" onclick="rbxRtxtTab('editor',this)" role="tab" aria-selected="true" aria-controls="rbx-rtxt-view-editor"><?php esc_html_e( 'Editor', 'rankbix-seo' ); ?></button>
                        <button type="button" class="rankbix-seo-btn rankbix-seo-sm rbx-rtxt-tab" id="rbx-rtxt-btn-tester" onclick="rbxRtxtTab('tester',this)" role="tab" aria-selected="false" aria-controls="rbx-rtxt-view-tester"><?php esc_html_e( 'Tester', 'rankbix-seo' ); ?></button>
                    </div>
                </div>

                <!-- ── EDITOR view ── -->
                <div class="rbx-rtxt-view rbx-rtxt-view--on" id="rbx-rtxt-view-editor" role="tabpanel" aria-labelledby="rbx-rtxt-btn-editor">

                    <div class="rbx-rtxt-sec-lbl rbx-rtxt-sec-lbl--edit">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        <?php esc_html_e( 'robots.txt rules', 'rankbix-seo' ); ?>
                        <span class="rbx-rtxt-sec-sub"><?php esc_html_e( '(the whole file; leave it empty to use the WordPress default)', 'rankbix-seo' ); ?></span>
                    </div>

                    <div class="rbx-rtxt-ta-area">
                        <div class="rbx-rtxt-lnos" id="rbx-rtxt-lnos"></div>
                        <textarea
                            class="rbx-rtxt-ta"
                            id="rbx-rtxt-ta"
                            name="<?php echo esc_attr( RankBixSEO_Robots::OPTION ); ?>"
                            spellcheck="false"
                            autocomplete="off"
                            autocorrect="off"
                            autocapitalize="off"
                            placeholder="<?php echo esc_attr( $rbx_default_text ); ?>"
                        ><?php echo esc_textarea( $rbx_editor_text ); ?></textarea>
                    </div>

                    <div class="rbx-rtxt-foot">
                        <span class="rbx-rtxt-stats" id="rbx-rtxt-stats">&nbsp;</span>
                        <div class="rbx-rtxt-actions">
                            <button type="button" class="rankbix-seo-btn rbx-rtxt-action-btn" onclick="rbxRtxtReset()">
                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 .49-3.59"/></svg>
                                <?php esc_html_e( 'Reset to WordPress default', 'rankbix-seo' ); ?>
                            </button>
                            <span class="rbx-rtxt-action-msg" id="rbx-rtxt-action-msg"></span>
                        </div>
                    </div>

                    <details class="rbx-rtxt-served">
                        <summary><?php echo $rbx_phys_exists ? esc_html__( 'What search engines see now (the physical file)', 'rankbix-seo' ) : esc_html__( 'What search engines see now', 'rankbix-seo' ); ?></summary>
                        <pre><?php echo '' !== trim( $rbx_served ) ? esc_html( $rbx_served ) : esc_html__( '(empty file: search engines get no rules and no sitemap)', 'rankbix-seo' ); ?></pre>
                        <p class="rbx-rtxt-served-note"><?php esc_html_e( 'Sitemap lines and the AI crawler rules from LLMs.txt are added automatically, and repeated lines are removed. Save the settings to update this.', 'rankbix-seo' ); ?></p>
                    </details>
                </div><!-- /editor view -->

                <!-- ── TESTER view ── -->
                <div class="rbx-rtxt-view" id="rbx-rtxt-view-tester" role="tabpanel" aria-labelledby="rbx-rtxt-btn-tester">
                    <div class="rbx-rtxt-tester-body">

                        <div class="rbx-rtxt-field-row">
                            <div class="rbx-rtxt-input-group">
                                <span class="rbx-rtxt-input-pre"><?php echo esc_html( $rbx_site_host ); ?></span>
                                <input class="rbx-rtxt-inp" id="rbx-rtxt-url-inp" type="text" value="/blog/my-post" placeholder="/path/to/page" autocomplete="off" spellcheck="false">
                            </div>
                        </div>

                        <div class="rbx-rtxt-field-row rbx-rtxt-field-row--bots">
                            <div class="rbx-rtxt-pills" id="rbx-rtxt-pills"></div>
                            <button type="button" class="rankbix-seo-btn rankbix-seo-primary rbx-rtxt-run-btn" onclick="rbxRtxtTest()"><?php esc_html_e( 'Test URL', 'rankbix-seo' ); ?></button>
                        </div>

                        <div class="rbx-rtxt-result" id="rbx-rtxt-result">
                            <div class="rbx-rtxt-result-hdr">
                                <span class="rbx-rtxt-badge-r" id="rbx-rtxt-badge-r"></span>
                                <span class="rbx-rtxt-result-url" id="rbx-rtxt-result-url"></span>
                            </div>
                            <div class="rbx-rtxt-result-body">
                                <div class="rbx-rtxt-result-eyebrow"><?php esc_html_e( 'Matched rule', 'rankbix-seo' ); ?></div>
                                <div class="rbx-rtxt-result-rule" id="rbx-rtxt-result-rule"></div>
                            </div>
                        </div>

                        <div class="rbx-rtxt-tips">
                            <div class="rbx-rtxt-tip">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                <?php esc_html_e( 'The tester uses the rules in the editor above, including unsaved changes. Click Save Settings to publish.', 'rankbix-seo' ); ?>
                            </div>
                            <div class="rbx-rtxt-tip">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                <?php esc_html_e( 'Rules run top-to-bottom. First match wins. No match means the URL is allowed by default.', 'rankbix-seo' ); ?>
                            </div>
                        </div>

                    </div>
                </div><!-- /tester view -->

            </div><!-- /rbx-rtxt-card -->

            <script>
            (function(){
                var SITE_HOST  = <?php echo wp_json_encode( $rbx_site_host ); ?>;
                var DEFAULT_TEXT = <?php echo wp_json_encode( $rbx_default_text, JSON_HEX_TAG ); ?>;
                var FILE_TEXT    = <?php echo wp_json_encode( $rbx_file_raw, JSON_HEX_TAG ); ?>;
                var RBX_RTXT_NONCE = <?php echo wp_json_encode( $rbx_nonce ); ?>;
                var RBX_AJAXURL    = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
                var BOTS = [
                    { label: '* All',       val: '*'           },
                    { label: 'Googlebot',   val: 'Googlebot'   },
                    { label: 'Bingbot',     val: 'Bingbot'     },
                    { label: 'GPTBot',      val: 'GPTBot'      },
                    { label: 'ClaudeBot',   val: 'ClaudeBot'   },
                    { label: 'Yandex',      val: 'Yandex'      },
                    { label: 'CCBot',       val: 'CCBot'       },
                ];
                var selectedBot = 'Googlebot';
                var ta      = document.getElementById('rbx-rtxt-ta');
                var lnos    = document.getElementById('rbx-rtxt-lnos');
                var statsEl = document.getElementById('rbx-rtxt-stats');
                var pillsEl = document.getElementById('rbx-rtxt-pills');
                var resultEl= document.getElementById('rbx-rtxt-result');

                /* ── pills ── */
                function renderPills() {
                    pillsEl.innerHTML = BOTS.map(function(b){
                        return '<button type="button" class="rbx-rtxt-pill' + (b.val === selectedBot ? ' rbx-rtxt-pill--on' : '') +
                            '" onclick="rbxRtxtSelectBot(\'' + b.val.replace(/'/g,"\\'") + '\',this)">' +
                            b.label.replace(/&/g,'&amp;') + '</button>';
                    }).join('');
                }
                window.rbxRtxtSelectBot = function(val, el) {
                    selectedBot = val;
                    document.querySelectorAll('.rbx-rtxt-pill').forEach(function(p){ p.classList.remove('rbx-rtxt-pill--on'); });
                    el.classList.add('rbx-rtxt-pill--on');
                };

                /* ── line numbers ── */
                function updateLnos() {
                    var n = ta.value.split('\n').length;
                    var arr = [];
                    for (var i = 0; i < n; i++) arr.push(i + 1);
                    lnos.textContent = arr.join('\n');
                    statsEl.textContent = ta.value.trim() === '' ? 'Empty: the WordPress default rules are used' : n + ' lines · ' + ta.value.length + ' chars';
                }
                ta.addEventListener('input', updateLnos);
                ta.addEventListener('scroll', function(){ lnos.scrollTop = ta.scrollTop; });

                /* ── tab switch ── */
                window.rbxRtxtTab = function(id, btn) {
                    document.querySelectorAll('.rbx-rtxt-tab').forEach(function(b){ b.classList.remove('rbx-rtxt-tab--on', 'rankbix-seo-primary'); b.setAttribute('aria-selected','false'); });
                    btn.classList.add('rbx-rtxt-tab--on', 'rankbix-seo-primary'); btn.setAttribute('aria-selected','true');
                    document.querySelectorAll('.rbx-rtxt-view').forEach(function(v){ v.classList.remove('rbx-rtxt-view--on'); });
                    document.getElementById('rbx-rtxt-view-' + id).classList.add('rbx-rtxt-view--on');
                };

                /* ── parser ── */
                function parseRobots(text) {
                    var groups = [], cur = null;
                    text.split('\n').forEach(function(rawLine){
                        var line = rawLine.trim();
                        if (line.charAt(0) === '#') return;
                        if (line === '') {
                            if (cur && cur.rules.length > 0) { groups.push(cur); cur = null; }
                            return;
                        }
                        var ci = line.indexOf(':');
                        if (ci < 0) return;
                        var key = line.slice(0, ci).trim().toLowerCase();
                        var val = line.slice(ci + 1).trim();
                        if (key === 'user-agent') {
                            if (!cur) { cur = { agents: [], rules: [] }; }
                            else if (cur.rules.length > 0) { groups.push(cur); cur = { agents: [], rules: [] }; }
                            cur.agents.push(val);
                        } else if (key === 'allow' || key === 'disallow') {
                            if (cur) cur.rules.push({ type: key, path: val, raw: rawLine.trim() });
                        }
                    });
                    if (cur) groups.push(cur);
                    return groups;
                }

                function matchPath(urlPath, rulePath) {
                    if (rulePath === '') return false;
                    if (rulePath.indexOf('*') >= 0) {
                        try {
                            var re = new RegExp('^' + rulePath.replace(/[.+?^${}()|[\]\\]/g,'\\$&').replace(/\*/g,'.*'));
                            return re.test(urlPath);
                        } catch(e) { return false; }
                    }
                    return urlPath.indexOf(rulePath) === 0;
                }

                function testUrl(urlPath, agent) {
                    var full = ta.value.trim() !== '' ? ta.value : DEFAULT_TEXT; // what the editor will serve once saved
                    var groups = parseRobots(full);
                    var exact = null, wild = null;
                    groups.forEach(function(g){
                        if (!exact && g.agents.some(function(a){ return a.toLowerCase() === agent.toLowerCase(); })) exact = g;
                        if (!wild  && g.agents.indexOf('*') >= 0) wild = g;
                    });
                    var grp = exact || wild;
                    if (!grp) return { result: 'allowed', rule: null, agentLabel: '*' };
                    var best = null, bestLen = -1;
                    grp.rules.forEach(function(r){
                        if (matchPath(urlPath, r.path) && r.path.length > bestLen) { bestLen = r.path.length; best = r; }
                    });
                    return { result: best ? (best.type === 'disallow' ? 'blocked' : 'allowed') : 'allowed', rule: best, agentLabel: grp.agents.join(', ') };
                }

                /* ── test ── */
                function escHtml(s){ var d = document.createElement('span'); d.textContent = s; return d.innerHTML; }

                window.rbxRtxtTest = function() {
                    var urlPath = (document.getElementById('rbx-rtxt-url-inp').value.trim() || '/');
                    var res = testUrl(urlPath, selectedBot);
                    var isOk = res.result === 'allowed';

                    resultEl.classList.remove('rbx-rtxt-result--show','rbx-rtxt-result--ok','rbx-rtxt-result--err');

                    var checkSvg = '<svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
                    var crossSvg = '<svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

                    var badgeEl = document.getElementById('rbx-rtxt-badge-r');
                    badgeEl.className = 'rbx-rtxt-badge-r ' + (isOk ? 'rbx-rtxt-badge-r--ok' : 'rbx-rtxt-badge-r--err');
                    badgeEl.innerHTML = isOk
                        ? checkSvg + ' <?php echo esc_js( __( 'Allowed', 'rankbix-seo' ) ); ?>'
                        : crossSvg + ' <?php echo esc_js( __( 'Blocked', 'rankbix-seo' ) ); ?>';

                    document.getElementById('rbx-rtxt-result-url').textContent = SITE_HOST + urlPath;

                    var ruleEl = document.getElementById('rbx-rtxt-result-rule');
                    if (res.rule) {
                        ruleEl.innerHTML =
                            '<span class="rbx-rtxt-r-agent">User-agent: ' + escHtml(res.agentLabel) + '</span>' +
                            '<span class="' + (res.rule.type === 'allow' ? 'rbx-rtxt-r-allow' : 'rbx-rtxt-r-disallow') + '">' + escHtml(res.rule.raw) + '</span>';
                    } else {
                        ruleEl.innerHTML =
                            '<span class="rbx-rtxt-r-agent">User-agent: ' + escHtml(res.agentLabel) + '</span>' +
                            '<span class="rbx-rtxt-r-default"><?php echo esc_js( __( 'No matching rule \342\200\224 allowed by default', 'rankbix-seo' ) ); ?></span>';
                    }
                    requestAnimationFrame(function(){
                        resultEl.classList.add('rbx-rtxt-result--show', isOk ? 'rbx-rtxt-result--ok' : 'rbx-rtxt-result--err');
                    });
                };

                /* ── file actions ── */
                function rbxRtxtAjax(action, label) {
                    var msgEl = document.getElementById('rbx-rtxt-action-msg');
                    if (!msgEl) return;
                    msgEl.className = 'rbx-rtxt-action-msg rbx-rtxt-action-msg--loading';
                    msgEl.textContent = label;
                    var fd = new FormData();
                    fd.append('action', action);
                    fd.append('nonce', RBX_RTXT_NONCE);
                    fetch(RBX_AJAXURL, { method: 'POST', credentials: 'same-origin', body: fd })
                        .then(function(r){ return r.json(); })
                        .then(function(d){
                            msgEl.className = 'rbx-rtxt-action-msg ' + (d.success ? 'rbx-rtxt-action-msg--ok' : 'rbx-rtxt-action-msg--err');
                            msgEl.textContent = (d.data && d.data.message) ? d.data.message : (d.success ? 'Done.' : 'Failed.');
                            if (d.success) { setTimeout(function(){ window.location.reload(); }, 800); }
                        })
                        .catch(function(){
                            msgEl.className = 'rbx-rtxt-action-msg rbx-rtxt-action-msg--err';
                            msgEl.textContent = 'Request failed. Please try again.';
                        });
                }
                window.rbxRtxtReset = function(){
                    if (ta.value.trim() !== '' && ta.value.trim() !== DEFAULT_TEXT.trim() && !window.confirm('Replace the rules in the editor with the WordPress default?')) return;
                    ta.value = DEFAULT_TEXT;
                    updateLnos();
                    var msgEl = document.getElementById('rbx-rtxt-action-msg');
                    if (msgEl) { msgEl.className = 'rbx-rtxt-action-msg rbx-rtxt-action-msg--ok'; msgEl.textContent = 'Default rules added. Save the settings to apply.'; }
                };
                window.rbxRtxtCopyFile = function(){
                    ta.value = FILE_TEXT.trim();
                    updateLnos();
                    ta.focus();
                    var msgEl = document.getElementById('rbx-rtxt-action-msg');
                    if (msgEl) { msgEl.className = 'rbx-rtxt-action-msg rbx-rtxt-action-msg--ok'; msgEl.textContent = 'File copied into the editor. Save the settings, then delete the file.'; }
                };
                window.rbxRtxtDeleteFile = function(){
                    if (window.confirm('Delete the physical robots.txt file?\n\nWordPress will serve a virtual robots.txt instead.')) {
                        rbxRtxtAjax('rankbix_seo_delete_robots', 'Deleting…');
                    }
                };

                /* ── init ── */
                renderPills();
                updateLnos();
            }());
            </script>

            <?php endif; // rankbix_seo_module robots ?>

            <?php if ( rankbix_seo_module( 'llmstxt' ) ) : ?>
            <?php
            $rbx_llms_stored_url = (string) get_option( 'rankbix_seo_llmstxt_url', '' );
            $rbx_llms_url_changed = $rbx_llms_stored_url !== '' && untrailingslashit( $rbx_llms_stored_url ) !== untrailingslashit( home_url() );
            ?>
            <div class="rankbix-seo-card">
                <div class="rankbix-seo-tools-header">
                    <h3><?php esc_html_e( 'LLMs.txt', 'rankbix-seo' ); ?></h3>
                    <span class="rankbix-seo-status-badge active"><?php esc_html_e( 'Active', 'rankbix-seo' ); ?></span>
                </div>
                <p class="rankbix-seo-note"><?php esc_html_e( 'Serve a /llms.txt file to describe your site to AI systems, and optionally block common AI crawlers in robots.txt.', 'rankbix-seo' ); ?></p>

                <?php if ( $rbx_llms_url_changed ) : ?>
                <div style="background:#fff8e1;border-left:4px solid #f59e0b;padding:10px 14px;border-radius:0 4px 4px 0;margin-bottom:16px;font-size:13px">
                    <strong><?php esc_html_e( 'Site URL changed', 'rankbix-seo' ); ?>:</strong>
                    <?php
                    printf(
                        /* translators: 1: old URL, 2: new URL */
                        esc_html__( 'The file was last generated for %1$s but this site is now at %2$s. If you are using the auto-generated default, click Regenerate to update it. If you have custom content, review and update any URLs manually.', 'rankbix-seo' ),
                        '<code>' . esc_html( $rbx_llms_stored_url ) . '</code>',
                        '<code>' . esc_html( home_url() ) . '</code>'
                    );
                    ?>
                    &nbsp;<button type="button" id="rbs-llms-regen" class="rankbix-seo-btn" style="margin-left:8px"><?php esc_html_e( 'Regenerate', 'rankbix-seo' ); ?></button>
                    <span id="rbs-llms-regen-msg" style="display:none;margin-left:8px;font-weight:500"></span>
                </div>
                <?php endif; ?>

                <div class="rankbix-seo-field">
                    <label class="rankbix-seo-field-label-strong"><?php esc_html_e( 'LLMs.txt URL', 'rankbix-seo' ); ?></label>
                    <div class="desc">
                        <a href="<?php echo esc_url( home_url('/llms.txt') ); ?>" target="_blank"><?php echo esc_html( home_url('/llms.txt') ); ?></a>
                        &nbsp;
                        <?php if ( file_exists( ABSPATH . 'llms.txt' ) ) : ?>
                            <span style="color:#1a7f37;font-weight:600;"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'check', 'rbp-inline-icon' ) ); ?> <?php esc_html_e( 'File exists', 'rankbix-seo' ); ?></span>
                        <?php else : ?>
                            <span style="color:#c0392b;font-weight:600;"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'cross', 'rbp-inline-icon' ) ); ?> <?php esc_html_e( 'File not found. Save settings to generate it.', 'rankbix-seo' ); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="rankbix-seo-field">
                    <label class="rankbix-seo-field-label-strong"><?php esc_html_e( 'LLMs.txt Content', 'rankbix-seo' ); ?></label>
                    <textarea id="rbs-llms-content" name="rankbix_seo_llmstxt_content" rows="8" style="font-family:monospace;font-size:12px"><?php echo esc_textarea( html_entity_decode( (string) get_option( 'rankbix_seo_llmstxt_content', '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ); // saved before as HTML, e.g. &gt; ?></textarea>
                    <div class="desc">
                        <?php esc_html_e( 'Leave blank to use the automatic version: built from your main pages, cornerstone content, latest posts and products, and updated when you publish. Or write your own in Markdown.', 'rankbix-seo' ); ?>
                        <button type="button" id="rbs-llms-regen-inline" class="button-link" style="font-size:13px;margin-left:4px"><?php esc_html_e( 'Reset to default', 'rankbix-seo' ); ?></button>
                        <span id="rbs-llms-regen-inline-msg" style="display:none;margin-left:6px;font-weight:500"></span>
                    </div>
                    <?php if ( class_exists( 'RankBixSEO_LLMsTxt' ) ) : ?>
                    <details style="margin-top:8px">
                        <summary style="cursor:pointer;font-size:13px;color:var(--wp-admin-theme-color,#2271b1)"><?php esc_html_e( 'Preview the automatic version', 'rankbix-seo' ); ?></summary>
                        <pre id="rbs-llms-preview" style="margin-top:8px;padding:12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;font-size:12px;white-space:pre-wrap;word-break:break-word"><?php echo esc_html( RankBixSEO_LLMsTxt::build_default_content() ); ?></pre>
                    </details>
                    <?php endif; ?>
                </div>
                <div class="rankbix-seo-field">
                    <input type="hidden" name="rankbix_seo_block_ai_crawlers" value="0">
                    <label><input type="checkbox" name="rankbix_seo_block_ai_crawlers" value="1" <?php checked( get_option('rankbix_seo_block_ai_crawlers',0), '1' ); ?>>
                    <?php esc_html_e( 'Block common AI crawlers via robots.txt (GPTBot, Claude-Web, CCBot, Bytespider, PerplexityBot, etc.)', 'rankbix-seo' ); ?></label>
                </div>
            </div>
            <script>
            (function($){
                var nonce = '<?php echo esc_js( wp_create_nonce( 'rankbix_seo_regen_llms' ) ); ?>';
                var ajaxUrl = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';

                function doRegen($btn, $msg) {
                    $btn.prop('disabled', true).text('<?php echo esc_js( __( 'Regenerating...', 'rankbix-seo' ) ); ?>');
                    $.post(ajaxUrl, { action: 'rankbix_seo_regen_llms', nonce: nonce }, function(res) {
                        if (res && res.success) {
                            $('#rbs-llms-content').val('');
                            if (res.data && res.data.content) {
                                $('#rbs-llms-preview').text(res.data.content);
                            }
                            $msg.text('<?php echo esc_js( __( 'Regenerated with current URL.', 'rankbix-seo' ) ); ?>').css('color','#1a7f37').show();
                            $('#rbs-llms-regen').closest('div[style*="background:#fff8e1"]').slideUp();
                        } else {
                            $msg.text('<?php echo esc_js( __( 'Failed. Try saving settings.', 'rankbix-seo' ) ); ?>').css('color','#c0392b').show();
                        }
                        $btn.prop('disabled', false).text('<?php echo esc_js( __( 'Regenerate', 'rankbix-seo' ) ); ?>');
                        setTimeout(function(){ $msg.fadeOut(); }, 4000);
                    }).fail(function(){
                        $btn.prop('disabled', false).text('<?php echo esc_js( __( 'Regenerate', 'rankbix-seo' ) ); ?>');
                        $msg.text('<?php echo esc_js( __( 'Request failed.', 'rankbix-seo' ) ); ?>').css('color','#c0392b').show();
                    });
                }

                $('#rbs-llms-regen').on('click', function(){
                    doRegen($(this), $('#rbs-llms-regen-msg'));
                });

                $('#rbs-llms-regen-inline').on('click', function(){
                    if (!confirm('<?php echo esc_js( __( 'This will clear your custom content and reset to the auto-generated default. Continue?', 'rankbix-seo' ) ); ?>')) return;
                    doRegen($(this), $('#rbs-llms-regen-inline-msg'));
                });
            }(jQuery));
            </script>
            <?php endif; ?>

            <div class="rankbix-seo-card">
                <h3>Robots &amp; Indexing</h3>
                <div class="rankbix-seo-field">
                    <label><strong><?php esc_html_e( 'Auto-noindex Archive Pages', 'rankbix-seo' ); ?></strong></label>
                    <div class="desc rankbix-seo-mb-8"><?php esc_html_e( 'These page types typically contain thin or duplicate content. Noindexing them focuses crawl budget on your real content pages.', 'rankbix-seo' ); ?></div>
                    <label class="rankbix-seo-check-row"><input type="hidden" name="rankbix_seo_noindex_search" value="0"><input type="checkbox" name="rankbix_seo_noindex_search" value="1" <?php checked( get_option( 'rankbix_seo_noindex_search', 1 ), '1' ); ?>> <?php esc_html_e( 'Search results (?s=)', 'rankbix-seo' ); ?></label>
                    <label class="rankbix-seo-check-row"><input type="hidden" name="rankbix_seo_noindex_author" value="0"><input type="checkbox" name="rankbix_seo_noindex_author" value="1" <?php checked( get_option( 'rankbix_seo_noindex_author', get_option( 'rankbix_seo_noindex_archives', 1 ) ), '1' ); ?>> <?php esc_html_e( 'Author archives (/author/name/)', 'rankbix-seo' ); ?></label>
                    <label class="rankbix-seo-check-row"><input type="hidden" name="rankbix_seo_noindex_date" value="0"><input type="checkbox" name="rankbix_seo_noindex_date" value="1" <?php checked( get_option( 'rankbix_seo_noindex_date', get_option( 'rankbix_seo_noindex_archives', 1 ) ), '1' ); ?>> <?php esc_html_e( 'Date archives (/2024/01/)', 'rankbix-seo' ); ?></label>
                    <label class="rankbix-seo-check-row"><input type="hidden" name="rankbix_seo_noindex_attachment" value="0"><input type="checkbox" name="rankbix_seo_noindex_attachment" value="1" <?php checked( get_option( 'rankbix_seo_noindex_attachment', 1 ), '1' ); ?>> <?php esc_html_e( 'Media attachment pages (/attachment/file-name/)', 'rankbix-seo' ); ?></label>
                </div>
                <div class="rankbix-seo-field">
                    <label><strong><?php esc_html_e( 'Attachment Pages', 'rankbix-seo' ); ?></strong></label>
                    <div class="desc rankbix-seo-mb-8"><?php esc_html_e( 'WordPress gives every uploaded image its own page with nothing on it but the image. Redirecting removes these thin pages from search and sends the visit to the content.', 'rankbix-seo' ); ?></div>
                    <label class="rankbix-seo-check-row"><input type="hidden" name="rankbix_seo_attachment_redirect" value="0"><input type="checkbox" name="rankbix_seo_attachment_redirect" value="1" <?php checked( get_option( 'rankbix_seo_attachment_redirect', 0 ), '1' ); ?>> <?php esc_html_e( 'Redirect attachment pages to the post they belong to, or to the file when there is no post (301)', 'rankbix-seo' ); ?></label>
                </div>
                <div class="rankbix-seo-field">
                    <label><strong><?php esc_html_e( 'Search Snippet Controls', 'rankbix-seo' ); ?></strong></label>
                    <div class="desc rankbix-seo-mb-8"><?php esc_html_e( 'Tell Google how much of your content it may show in search results. Leave blank to use Google\'s defaults. Set to -1 to allow unlimited.', 'rankbix-seo' ); ?></div>
                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px">
                        <div>
                            <label style="font-size:12px;color:#666"><?php esc_html_e( 'Max Snippet (chars)', 'rankbix-seo' ); ?></label>
                            <input type="text" name="rankbix_seo_max_snippet" value="<?php echo esc_attr( get_option( 'rankbix_seo_max_snippet', '-1' ) ); ?>" placeholder="-1" style="width:100%">
                        </div>
                        <div>
                            <label style="font-size:12px;color:#666"><?php esc_html_e( 'Max Image Preview', 'rankbix-seo' ); ?></label>
                            <select name="rankbix_seo_max_image_preview" style="width:100%">
                                <?php $mip = get_option( 'rankbix_seo_max_image_preview', 'large' ); ?>
                                <option value="none" <?php selected( $mip, 'none' ); ?>><?php esc_html_e( 'none', 'rankbix-seo' ); ?></option>
                                <option value="standard" <?php selected( $mip, 'standard' ); ?>><?php esc_html_e( 'standard', 'rankbix-seo' ); ?></option>
                                <option value="large" <?php selected( $mip, 'large' ); ?>><?php esc_html_e( 'large', 'rankbix-seo' ); ?></option>
                            </select>
                        </div>
                        <div>
                            <label style="font-size:12px;color:#666"><?php esc_html_e( 'Max Video Preview (secs)', 'rankbix-seo' ); ?></label>
                            <input type="text" name="rankbix_seo_max_video_preview" value="<?php echo esc_attr( get_option( 'rankbix_seo_max_video_preview', '-1' ) ); ?>" placeholder="-1" style="width:100%">
                        </div>
                    </div>
                    <div class="desc rankbix-seo-mt-8"><?php esc_html_e( 'Applied globally via the robots meta tag. Per-post overrides are available in the SEO meta box Advanced tab.', 'rankbix-seo' ); ?></div>
                </div>
                <div class="rankbix-seo-field">
                    <label><strong><?php esc_html_e( 'Noindex by Post Type', 'rankbix-seo' ); ?></strong></label>
                    <div class="desc"><?php esc_html_e( 'Add a noindex tag to all singular pages of the selected post types.', 'rankbix-seo' ); ?></div>
                    <?php foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $pt ) : ?>
                    <label class="rankbix-seo-check-row">
                        <input type="hidden" name="rankbix_seo_noindex_pt_<?php echo esc_attr( $pt->name ); ?>" value="0">
                        <input type="checkbox" name="rankbix_seo_noindex_pt_<?php echo esc_attr( $pt->name ); ?>" value="1" <?php checked( get_option( 'rankbix_seo_noindex_pt_' . $pt->name ), '1' ); ?>>
                        <?php echo esc_html( $pt->label ); ?> <code class="rankbix-seo-slug"><?php echo esc_html( $pt->name ); ?></code>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div class="rankbix-seo-field">
                    <label><strong><?php esc_html_e( 'Noindex by Taxonomy', 'rankbix-seo' ); ?></strong></label>
                    <div class="desc"><?php esc_html_e( 'Add a noindex tag to all term archive pages of the selected taxonomies.', 'rankbix-seo' ); ?></div>
                    <?php foreach ( get_taxonomies( [ 'public' => true ], 'objects' ) as $tax ) : ?>
                    <label class="rankbix-seo-check-row">
                        <input type="hidden" name="rankbix_seo_noindex_tax_<?php echo esc_attr( $tax->name ); ?>" value="0">
                        <input type="checkbox" name="rankbix_seo_noindex_tax_<?php echo esc_attr( $tax->name ); ?>" value="1" <?php checked( get_option( 'rankbix_seo_noindex_tax_' . $tax->name ), '1' ); ?>>
                        <?php echo esc_html( $tax->label ); ?> <code class="rankbix-seo-slug"><?php echo esc_html( $tax->name ); ?></code>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div class="rankbix-seo-field">
                    <label><strong><?php esc_html_e( 'Auto-noindex Thin Content', 'rankbix-seo' ); ?></strong></label>
                    <div class="desc rankbix-seo-mb-8"><?php esc_html_e( 'Automatically add noindex to blog posts with fewer words than the threshold below. Only applies to posts (not pages, CPTs, or template-driven content). Set to 0 to disable.', 'rankbix-seo' ); ?></div>
                    <div style="display:flex;align-items:center;gap:8px">
                        <input type="number" name="rankbix_seo_thin_content_words" value="<?php echo esc_attr( get_option( 'rankbix_seo_thin_content_words', 0 ) ); ?>" min="0" max="10000" step="50" style="width:90px">
                        <span class="rankbix-seo-small-muted"><?php esc_html_e( 'minimum words (0 = disabled)', 'rankbix-seo' ); ?></span>
                    </div>
                </div>
            </div><!-- /rankbix-seo-card robots-noindex -->

            <?php do_action( 'rankbix_seo_robots_tab_extra' ); ?>
        </div>
        <?php
    }

    private function render_tab_tools(): void {
        $indexnow_on  = rankbix_seo_module( 'indexnow' );
        $bl_on        = rankbix_seo_module( 'broken_links', false );
        $bl_count     = count( RankBixSEO_BrokenLinks::get_results() );
        $indexnow_obj = new RankBixSEO_IndexNow();
        $in_key       = $indexnow_obj->get_key();
        $rankbix_delete_on_uninstall = (int) get_option( 'rankbix_seo_delete_on_uninstall', 0 );
        ?>
        <div id="tab-tools" class="rankbix-seo-panel">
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
                        <?php $this->ai_key_field( 'claude', 'sk-ant-api03-...' ); ?>
                        <div class="desc">Get key: <a href="https://console.anthropic.com/settings/keys" target="_blank">console.anthropic.com</a> · Haiku &amp; Sonnet</div>
                    </div>

                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-inline-label">
                            <strong>ChatGPT</strong>
                            <span class="rankbix-seo-badge-sm rankbix-seo-badge-openai">OpenAI</span>
                            <span class="rankbix-seo-tag-muted">Paid</span>
                        </label>
                        <?php $this->ai_key_field( 'openai', 'sk-proj-...' ); ?>
                        <div class="desc">Get key: <a href="https://platform.openai.com/api-keys" target="_blank">platform.openai.com</a> · GPT-4o Mini &amp; GPT-4o</div>
                    </div>

                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-inline-label">
                            <strong>Google Gemini</strong>
                            <span class="rankbix-seo-badge-sm rankbix-seo-badge-google">Google</span>
                            <span class="rankbix-seo-tag-free">FREE</span>
                        </label>
                        <?php $this->ai_key_field( 'gemini', 'AIzaSy...' ); ?>
                        <div class="desc">Get key: <a href="https://aistudio.google.com/app/apikey" target="_blank">aistudio.google.com</a> · Flash &amp; Pro · No credit card</div>
                    </div>

                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-inline-label">
                            <strong>Groq</strong>
                            <span class="rankbix-seo-badge-sm rankbix-seo-badge-groq">Groq</span>
                            <span class="rankbix-seo-tag-free">FREE fastest</span>
                        </label>
                        <?php $this->ai_key_field( 'groq', 'gsk_...' ); ?>
                        <div class="desc">Get key: <a href="https://console.groq.com/keys" target="_blank">console.groq.com</a> · Llama 3 8B &amp; 70B · No credit card</div>
                    </div>

                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-inline-label">
                            <strong>Cohere</strong>
                            <span class="rankbix-seo-badge-sm rankbix-seo-badge-cohere">Cohere</span>
                            <span class="rankbix-seo-tag-free">FREE tier</span>
                        </label>
                        <?php $this->ai_key_field( 'cohere', '...' ); ?>
                        <div class="desc">Get key: <a href="https://dashboard.cohere.com/api-keys" target="_blank">dashboard.cohere.com</a> · Command R · 1000 req/month free</div>
                    </div>

                    <div class="rankbix-seo-field rbs-ai-custom-field">
                        <label class="rankbix-seo-inline-label">
                            <strong><?php esc_html_e( 'OpenAI-compatible', 'rankbix-seo' ); ?></strong>
                            <span class="rankbix-seo-tag-muted"><?php esc_html_e( 'Any provider', 'rankbix-seo' ); ?></span>
                        </label>
                        <input type="url" name="<?php echo esc_attr( RankBixSEO_AI_Client::CUSTOM_URL_OPTION ); ?>"
                               value="<?php echo esc_attr( RankBixSEO_AI_Client::custom_base_url() ); ?>"
                               placeholder="https://openrouter.ai/api/v1"
                               class="rankbix-seo-mono-input" aria-label="<?php esc_attr_e( 'Base URL', 'rankbix-seo' ); ?>">
                        <?php $this->ai_key_field( 'custom', __( 'API key (leave blank for local servers)', 'rankbix-seo' ) ); ?>
                        <input type="text" name="rankbix_seo_ai_model_custom"
                               value="<?php echo esc_attr( (string) get_option( 'rankbix_seo_ai_model_custom', '' ) ); ?>"
                               placeholder="<?php esc_attr_e( 'Model, e.g. deepseek-chat or llama3.1:8b', 'rankbix-seo' ); ?>"
                               class="rankbix-seo-mono-input" aria-label="<?php esc_attr_e( 'Model', 'rankbix-seo' ); ?>">
                        <div class="desc"><?php esc_html_e( 'Works with OpenRouter, DeepSeek, Mistral, Together, Fireworks, xAI, Perplexity, Ollama and any other service that offers an OpenAI-compatible /chat/completions endpoint. Enter the base URL ending in /v1.', 'rankbix-seo' ); ?></div>
                    </div>

                </div>

                <div class="rankbix-seo-tip--notice">
                    <?php esc_html_e( 'Only providers with a key set will appear in the post editor dropdown.', 'rankbix-seo' ); ?>
                    <?php esc_html_e( 'Keys are stored in your WordPress database (wp_options) using the same mechanism as all other plugin settings, protected by WordPress authentication. They are never exposed in HTML output or logs. For extra hardening, define them in wp-config.php instead, for example define( "RANKBIX_SEO_OPENAI_KEY", "..." ). Constants take priority over saved keys.', 'rankbix-seo' ); ?>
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
                        <div class="desc">Use (auto) if you are unsure. The plugin will suggest available Gemini models for your key.</div>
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

            <?php if ( $indexnow_on ) : ?>
            <div class="rankbix-seo-card">
                <div class="rankbix-seo-tools-header">
                    <h3><?php esc_html_e( 'IndexNow', 'rankbix-seo' ); ?></h3>
                    <span class="rankbix-seo-status-badge active"><?php esc_html_e( 'Active', 'rankbix-seo' ); ?></span>
                </div>
                <p class="rankbix-seo-note"><?php esc_html_e( 'Instantly notify Bing, Yandex, and IndexNow-enabled search engines when you publish or update content. No API account required.', 'rankbix-seo' ); ?></p>
                <div class="rankbix-seo-field">
                    <label class="rankbix-seo-field-label-strong"><?php esc_html_e( 'Your IndexNow Key', 'rankbix-seo' ); ?></label>
                    <code style="user-select:all"><?php echo esc_html( $in_key ); ?></code>
                    <div class="desc"><?php esc_html_e( 'Key file:', 'rankbix-seo' ); ?> <a href="<?php echo esc_url( home_url( "/{$in_key}.txt" ) ); ?>" target="_blank"><?php esc_html_e( 'View key file', 'rankbix-seo' ); ?></a></div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ( $bl_on ) : ?>
            <div class="rankbix-seo-card">
                <div class="rankbix-seo-tools-header">
                    <h3><?php esc_html_e( 'Broken Link Checker', 'rankbix-seo' ); ?></h3>
                    <span class="rankbix-seo-status-badge active"><?php esc_html_e( 'Active', 'rankbix-seo' ); ?></span>
                </div>
                <p class="rankbix-seo-note"><?php esc_html_e( 'Checks external links in published content via HTTP HEAD requests. Runs via WP-Cron (5 posts per run, twice daily). Stores up to 200 broken links and checks them again on every pass, so fixed links drop off the list.', 'rankbix-seo' ); ?></p>
                <?php if ( $bl_count > 0 ) : ?>
                <div class="rankbix-seo-tip" style="margin-bottom:12px;">
                    <?php echo wp_kses_post( sprintf(
                        /* translators: %d: number of broken links */
                        _n( '<strong>%d broken link</strong> found.', '<strong>%d broken links</strong> found.', $bl_count, 'rankbix-seo' ),
                        $bl_count
                    ) ); ?>
                </div>
                <?php endif; ?>
                <?php if ( $bl_count > 0 ) : ?>
                <div class="rankbix-seo-table-wrapper rankbix-seo-bl-wrap">
                    <table class="widefat striped rankbix-seo-bl-table">
                        <thead><tr>
                            <th><?php esc_html_e( 'Broken link', 'rankbix-seo' ); ?></th>
                            <th><?php esc_html_e( 'Status', 'rankbix-seo' ); ?></th>
                            <th><?php esc_html_e( 'Found in', 'rankbix-seo' ); ?></th>
                            <th><?php esc_html_e( 'Checked', 'rankbix-seo' ); ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ( RankBixSEO_BrokenLinks::get_results() as $rbx_bl_url => $rbx_bl_row ) :
                            $rbx_bl_code = (int) ( $rbx_bl_row['code'] ?? 0 );
                            $rbx_bl_ids  = RankBixSEO_BrokenLinks::post_ids( (array) $rbx_bl_row );
                        ?>
                            <tr>
                                <td data-label="<?php esc_attr_e( 'Broken link', 'rankbix-seo' ); ?>"><a href="<?php echo esc_url( $rbx_bl_url ); ?>" target="_blank" rel="noopener noreferrer" class="rankbix-seo-bl-url"><?php echo esc_html( $rbx_bl_url ); ?></a></td>
                                <td data-label="<?php esc_attr_e( 'Status', 'rankbix-seo' ); ?>"><?php echo $rbx_bl_code ? esc_html( (string) $rbx_bl_code ) : esc_html__( 'Unreachable', 'rankbix-seo' ); ?></td>
                                <td data-label="<?php esc_attr_e( 'Found in', 'rankbix-seo' ); ?>">
                                    <?php foreach ( array_slice( $rbx_bl_ids, 0, 3 ) as $rbx_bl_pid ) :
                                        $rbx_bl_edit = get_edit_post_link( $rbx_bl_pid );
                                        $rbx_bl_t    = get_the_title( $rbx_bl_pid ) ?: sprintf( '#%d', $rbx_bl_pid );
                                    ?>
                                        <div><?php if ( $rbx_bl_edit ) : ?><a href="<?php echo esc_url( $rbx_bl_edit ); ?>"><?php echo esc_html( $rbx_bl_t ); ?></a><?php else : echo esc_html( $rbx_bl_t ); endif; ?></div>
                                    <?php endforeach; ?>
                                    <?php if ( count( $rbx_bl_ids ) > 3 ) : ?>
                                        <div class="rankbix-seo-muted-13"><?php echo esc_html( sprintf( /* translators: %d: number of other posts */ __( 'and %d more', 'rankbix-seo' ), count( $rbx_bl_ids ) - 3 ) ); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?php esc_attr_e( 'Checked', 'rankbix-seo' ); ?>"><?php echo esc_html( ! empty( $rbx_bl_row['checked'] ) ? date_i18n( get_option( 'date_format' ), strtotime( $rbx_bl_row['checked'] ) ) : '' ); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                <button type="button" id="rankbix-seo-run-scan" class="rankbix-seo-btn">
                    <?php esc_html_e( 'Run Scan Now', 'rankbix-seo' ); ?>
                </button>
                <span id="rankbix-seo-scan-msg" style="margin-left:10px;font-size:13px;color:#666;display:none;"></span>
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
            </div>
            <?php endif; ?>

            <div class="rankbix-seo-card" style="border-left:4px solid <?php echo $rankbix_delete_on_uninstall === 1 ? '#dc2626' : '#f59e0b'; ?>">
                <h3 style="display:flex;align-items:center;gap:8px">
                    <?php echo wp_kses_post( RankBixSEO_Icons::get( 'warning', 'rbp-inline-icon' ) ); ?>
                    <?php esc_html_e( 'Data Retention on Uninstall', 'rankbix-seo' ); ?>
                </h3>
                <p style="margin:8px 0 16px;color:#555;font-size:13px;line-height:1.6">
                    <?php esc_html_e( 'Controls whether your SEO data is deleted when the plugin is uninstalled. By default data is always kept. You must explicitly tick the checkbox below and save to enable deletion. Free and Pro share this data, so nothing is deleted while the other one is still installed.', 'rankbix-seo' ); ?>
                </p>

                <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:20px;padding:14px 16px;background:<?php echo $rankbix_delete_on_uninstall === 1 ? '#fff5f5' : '#f9fafb'; ?>;border:1px solid <?php echo $rankbix_delete_on_uninstall === 1 ? '#fca5a5' : '#e5e7eb'; ?>;border-radius:8px">
                    <div>
                        <strong style="font-size:14px"><?php esc_html_e( 'Delete all plugin data on uninstall', 'rankbix-seo' ); ?></strong>
                        <p style="margin:6px 0 0;font-size:12px;color:#6b7280;line-height:1.6">
                            <?php esc_html_e( 'Tick this box to permanently remove ALL settings, SEO meta, redirects, 404 logs, schema templates and database tables when the plugin is uninstalled. Leave unticked to keep your data safe (recommended).', 'rankbix-seo' ); ?>
                        </p>
                        <p style="margin:8px 0 0;font-size:12px;font-weight:600">
                            <?php if ( $rankbix_delete_on_uninstall === 1 ) : ?>
                                <span style="color:#dc2626"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'warning', 'rbp-inline-icon' ) ); ?> Currently ON. Data WILL be deleted if you uninstall the plugin. Save this page with the box unticked to cancel.</span>
                            <?php else : ?>
                                <span style="color:#16a34a"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'check', 'rbp-inline-icon' ) ); ?> Currently OFF. Your data is safe even if the plugin is uninstalled (default).</span>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div style="flex-shrink:0;padding-top:4px">
                        <input type="hidden" name="rankbix_seo_delete_on_uninstall" value="0">
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;font-weight:600;color:<?php echo $rankbix_delete_on_uninstall === 1 ? '#dc2626' : '#374151'; ?>">
                            <input type="checkbox"
                                name="rankbix_seo_delete_on_uninstall"
                                value="1"
                                <?php checked( $rankbix_delete_on_uninstall, 1 ); ?>
                                style="width:17px;height:17px;accent-color:#dc2626;cursor:pointer">
                            <?php esc_html_e( 'Delete on uninstall', 'rankbix-seo' ); ?>
                        </label>
                    </div>
                </div>
            </div>

            <?php RankBixSEO_Settings_Transfer::render_card(); ?>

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
                        <button type="button" class="rankbix-seo-btn rbp-danger-btn" data-action="rankbix_seo_reset_settings" data-confirm="RESET">
                            <?php esc_html_e( 'Reset Settings', 'rankbix-seo' ); ?>
                        </button>
                    </div>
                    <div class="rbp-danger-action">
                        <div>
                            <strong><?php esc_html_e( 'Delete All Data', 'rankbix-seo' ); ?></strong>
                            <span><?php esc_html_e( 'Permanently deletes all plugin settings, redirections, 404 logs, SEO post meta, schema templates, and database tables.', 'rankbix-seo' ); ?></span>
                        </div>
                        <button type="button" class="rankbix-seo-btn rbp-danger-btn rbp-danger-btn--delete" data-action="rankbix_seo_delete_all_data" data-confirm="DELETE">
                            <?php esc_html_e( 'Delete All Data', 'rankbix-seo' ); ?>
                        </button>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <?php do_action( 'rankbix_seo_advanced_tab_extra' ); ?>
        </div>
        <?php
    }

    private function render_tab_breadcrumbs(): void {
        ?>
        <div id="tab-breadcrumbs" class="rankbix-seo-panel">
            <div>

                <div class="rankbix-seo-card">
                    <h3><?php esc_html_e( 'Display Settings', 'rankbix-seo' ); ?></h3>

                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-field-label-strong"><?php esc_html_e( 'Separator', 'rankbix-seo' ); ?></label>
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                            <input type="text" id="rbs-bc-sep" name="rankbix_seo_breadcrumb_sep" value="<?php echo esc_attr( get_option( 'rankbix_seo_breadcrumb_sep', ' › ' ) ); ?>" class="rankbix-seo-input-small" style="width:80px">
                            <span class="desc" style="margin:0"><?php esc_html_e( 'Quick pick:', 'rankbix-seo' ); ?></span>
                            <?php foreach ( [ ' › ' => '›', ' » ' => '»', ' / ' => '/', ' · ' => '·', ' | ' => '|', ' - ' => '-' ] as $val => $sep_label ) : ?>
                            <button type="button" class="rankbix-seo-btn rankbix-seo-sm rbs-bc-sep-pick" data-sep="<?php echo esc_attr( $val ); ?>" style="min-width:32px;font-size:15px;line-height:1"><?php echo esc_html( $sep_label ); ?></button>
                            <?php endforeach; ?>
                        </div>
                        <p class="desc"><?php esc_html_e( 'Character shown between breadcrumb items.', 'rankbix-seo' ); ?></p>
                    </div>

                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-field-label-strong" for="rbs-bc-home"><?php esc_html_e( 'Home Label', 'rankbix-seo' ); ?></label>
                        <input type="text" id="rbs-bc-home" name="rankbix_seo_breadcrumb_home_label" value="<?php echo esc_attr( get_option( 'rankbix_seo_breadcrumb_home_label', '' ) ); ?>" class="rankbix-seo-input-medium" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
                        <p class="desc"><?php esc_html_e( 'Label for the first (home) crumb. Leave empty to use the site name.', 'rankbix-seo' ); ?></p>
                    </div>

                    <div class="rankbix-seo-field">
                        <label class="rankbix-seo-field-label-strong" for="rbs-bc-prefix"><?php esc_html_e( 'Prefix Text', 'rankbix-seo' ); ?></label>
                        <input type="text" id="rbs-bc-prefix" name="rankbix_seo_breadcrumb_prefix" value="<?php echo esc_attr( get_option( 'rankbix_seo_breadcrumb_prefix', '' ) ); ?>" class="rankbix-seo-input-medium" placeholder="<?php esc_attr_e( 'e.g. You are here:', 'rankbix-seo' ); ?>">
                        <p class="desc"><?php esc_html_e( 'Text displayed before the trail. Leave empty for no prefix.', 'rankbix-seo' ); ?></p>
                    </div>

                    <div class="rankbix-seo-field">
                        <label><input type="hidden" name="rankbix_seo_breadcrumb_show_archive" value="0"><input type="checkbox" name="rankbix_seo_breadcrumb_show_archive" value="1" <?php checked( get_option( 'rankbix_seo_breadcrumb_show_archive', 0 ), 1 ); ?>> <?php esc_html_e( 'Include archive page in trail', 'rankbix-seo' ); ?></label>
                        <p class="desc"><?php esc_html_e( 'Adds the post type archive link before individual posts. Example: Home &rsaquo; Blog &rsaquo; Category &rsaquo; Post. Works for posts (blog page), WooCommerce products (shop page), and custom post types with archives.', 'rankbix-seo' ); ?></p>
                    </div>
                </div>

                <div class="rankbix-seo-card">
                    <h3><?php esc_html_e( 'Usage', 'rankbix-seo' ); ?></h3>
                    <p class="desc" style="margin-top:0"><?php esc_html_e( 'Add the breadcrumb trail to your theme in one of two ways:', 'rankbix-seo' ); ?></p>
                    <table class="widefat striped" style="max-width:600px;border-radius:6px;overflow:hidden">
                        <tr>
                            <td style="font-weight:600;width:130px"><?php esc_html_e( 'PHP function', 'rankbix-seo' ); ?></td>
                            <td><code>&lt;?php rankbix_seo_breadcrumbs(); ?&gt;</code></td>
                        </tr>
                        <tr>
                            <td style="font-weight:600"><?php esc_html_e( 'Shortcode', 'rankbix-seo' ); ?></td>
                            <td><code>[rankbix_seo_breadcrumbs]</code></td>
                        </tr>
                    </table>
                    <p class="desc" style="margin-top:12px"><?php esc_html_e( 'JSON-LD BreadcrumbList schema is output automatically in the page head on all singular posts, pages, archives, and custom post types. No extra configuration needed.', 'rankbix-seo' ); ?></p>
                </div>

            </div><!-- /#rbs-bc-settings-body -->

            <?php do_action( 'rankbix_seo_breadcrumbs_tab_extra' ); ?>
        </div>

        <script>
        (function(){
            document.addEventListener('DOMContentLoaded', function(){
                var sepIn = document.getElementById('rbs-bc-sep');
                if ( sepIn ) {
                    document.querySelectorAll('.rbs-bc-sep-pick').forEach(function(btn){
                        btn.addEventListener('click', function(){ sepIn.value = btn.dataset.sep; });
                    });
                }
            });
        }());
        </script>
        <?php
    }

    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped


    public function render_duplicate_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        // The module's own defaults: before, this screen showed fewer than were in use (editors could copy
        // and the editor link showed, but neither was ticked here), and saving it unchanged removed them.
        $roles             = get_option( 'rankbix_seo_duplicate_roles', RankBixSEO_Duplicate::DEFAULT_ROLES );
        $post_types        = get_option( 'rankbix_seo_duplicate_post_types', RankBixSEO_Duplicate::DEFAULT_POST_TYPES );
        $link_locations    = get_option( 'rankbix_seo_duplicate_link_locations', RankBixSEO_Duplicate::DEFAULT_LOCATIONS );
        $duplicate_status  = get_option( 'rankbix_seo_duplicate_status', 'draft' );
        $duplicate_redirect = get_option( 'rankbix_seo_duplicate_redirect', 'edit' );
        $roles             = is_array( $roles ) ? $roles : RankBixSEO_Duplicate::DEFAULT_ROLES;
        $post_types        = is_array( $post_types ) ? $post_types : RankBixSEO_Duplicate::DEFAULT_POST_TYPES;
        $link_locations    = is_array( $link_locations ) ? $link_locations : RankBixSEO_Duplicate::DEFAULT_LOCATIONS;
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

                <div class="rankbix-seo-row2 rankbix-seo-row2--fields">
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

                <div class="rankbix-seo-row2 rankbix-seo-row2--fields">
                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Clone Link Location', 'rankbix-seo' ); ?></label>
                        <?php
                        $locations = [
                            'row_actions' => __( 'Post list row actions', 'rankbix-seo' ),
                            'editor'      => __( 'Post editor (publish box or Summary panel)', 'rankbix-seo' ),
                            'admin_bar'   => __( 'Rank Bix SEO menu in the admin bar', 'rankbix-seo' ),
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

                <div class="rankbix-seo-row2 rankbix-seo-row2--fields">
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

                <div class="rankbix-seo-row2 rankbix-seo-row2--fields">
                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Post Prefix', 'rankbix-seo' ); ?></label>
                        <input type="text" name="rankbix_seo_duplicate_prefix" value="<?php echo esc_attr( get_option( 'rankbix_seo_duplicate_prefix', get_option( RankBixSEO_Duplicate::LEGACY_PREFIX, '' ) ) ); ?>" placeholder="<?php esc_attr_e( 'Copy of', 'rankbix-seo' ); ?>">
                    </div>
                    <div class="rankbix-seo-field">
                        <label><?php esc_html_e( 'Post Suffix', 'rankbix-seo' ); ?></label>
                        <input type="text" name="rankbix_seo_duplicate_suffix" value="<?php echo esc_attr( get_option( 'rankbix_seo_duplicate_suffix', get_option( RankBixSEO_Duplicate::LEGACY_SUFFIX, RankBixSEO_Duplicate::DEFAULT_SUFFIX ) ) ); ?>" placeholder="<?php esc_attr_e( 'Copy', 'rankbix-seo' ); ?>">
                    </div>
                </div>

                <div class="rankbix-seo-card" style="background:#f8fafc;margin-top:16px">
                    <h3 style="margin-top:0"><?php esc_html_e( 'Editor & Copy Options', 'rankbix-seo' ); ?></h3>
                    <div class="rankbix-seo-field"><label><input type="hidden" name="rankbix_seo_duplicate_copy_meta" value="0"><input type="checkbox" name="rankbix_seo_duplicate_copy_meta" value="1" <?php checked( get_option( 'rankbix_seo_duplicate_copy_meta', 1 ), 1 ); ?>> <?php esc_html_e( 'Copy custom fields (post meta)', 'rankbix-seo' ); ?></label></div>
                    <div class="rankbix-seo-field">
                        <label><input type="hidden" name="rankbix_seo_duplicate_copy_seo_meta" value="0"><input type="checkbox" name="rankbix_seo_duplicate_copy_seo_meta" value="1" <?php checked( get_option( \RankBixSEO_Duplicate::OPTION_COPY_SEO_META, 0 ), 1 ); ?>> <?php esc_html_e( 'Copy SEO meta data', 'rankbix-seo' ); ?></label>
                        <p class="description"><?php esc_html_e( 'When disabled (default), the SEO title, description, focus keywords, canonical and social title and description are not copied. A copy that is published straight away is also set to noindex, so two identical pages are never both in search results; a draft copy is not, so it is indexed normally once you edit and publish it.', 'rankbix-seo' ); ?></p>
                    </div>
                    <div class="rankbix-seo-field"><label><input type="hidden" name="rankbix_seo_duplicate_copy_taxonomies" value="0"><input type="checkbox" name="rankbix_seo_duplicate_copy_taxonomies" value="1" <?php checked( get_option( 'rankbix_seo_duplicate_copy_taxonomies', 1 ), 1 ); ?>> <?php esc_html_e( 'Copy categories, tags, and custom taxonomies', 'rankbix-seo' ); ?></label></div>
                    <div class="rankbix-seo-field"><label><input type="hidden" name="rankbix_seo_duplicate_keep_author" value="0"><input type="checkbox" name="rankbix_seo_duplicate_keep_author" value="1" <?php checked( (int) get_option( 'rankbix_seo_duplicate_keep_author', RankBixSEO_Duplicate::DEFAULT_KEEP_AUTHOR ), 1 ); ?>> <?php esc_html_e( 'Keep original author', 'rankbix-seo' ); ?></label></div>
                </div>
            </div>
            </div><!-- /.rankbix-seo-panel -->
            <p class="submit"><button type="submit" name="submit" id="submit" class="rankbix-seo-btn rankbix-seo-primary"><?php esc_html_e( 'Save Duplicate Page Settings', 'rankbix-seo' ); ?></button></p>
        </form>
        <?php
        self::footer();
    }

    
    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- All echo calls in this template use esc_html/esc_attr/esc_url; PHPCS cannot statically trace delegated helpers
    public function render_redirections_page(): void {
        if ( ! rankbix_seo_can( 'redirections' ) ) return;
        $this->maybe_create_redirects_table();
        self::header( 'rankbix-seo-redirections', __( 'Redirections', 'rankbix-seo' ), __( 'Manage 301/302 redirects to fix broken links and preserve SEO value.', 'rankbix-seo' ) );

        $save_warnings = [];
        $rdir_notice   = '';
        if ( isset( $_POST['rankbix_seo_redir_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rankbix_seo_redir_nonce'] ) ), 'rankbix_seo_save_redir' ) ) {
            if ( ! rankbix_seo_can( 'redirections' ) ) wp_die( -1, 403 );
            $save_warnings = $this->db_save_redirect();
            $rdir_notice   = 'saved';
        } elseif ( isset( $_GET['del'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'rankbix_seo_del_redir' ) ) {
            if ( ! rankbix_seo_can( 'redirections' ) ) wp_die( -1, 403 );
            $this->db_delete_redirect( (int) $_GET['del'] );
            $rdir_notice = 'deleted';
        } elseif ( isset( $_GET['toggle'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'rankbix_seo_toggle_redir' ) ) {
            if ( ! rankbix_seo_can( 'redirections' ) ) wp_die( -1, 403 );
            $this->db_toggle_redirect( (int) $_GET['toggle'] );
            $rdir_notice = 'toggled';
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
        // The list comes first; the add form and Import / Export open from buttons above it. The form is open when
        // editing, when a 404 address was passed in, after a save warning, when there are no redirects yet, or when
        // the command palette asked for it.
        $rbs_focus   = isset( $_GET['rbs_focus'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['rbs_focus'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        // One card at a time; editing, a passed-in 404 address or a save warning always shows the form.
        $form_needed = $edit || '' !== $prefill_from || ! empty( $save_warnings );
        $open_import = ! $form_needed && false !== strpos( $rbs_focus, 'import' );
        $open_form   = $form_needed || ( ! $open_import && ( 0 === $total || false !== strpos( $rbs_focus, 'redirect' ) ) );
        ?>

        <?php if ( $rdir_notice ) : ?>
        <div class="rankbix-seo-flash-notice rankbix-seo-flash-notice--<?php echo esc_attr( $rdir_notice ); ?>">
            <?php if ( $rdir_notice === 'saved' ) : ?>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                <?php esc_html_e( 'Redirect saved.', 'rankbix-seo' ); ?>
            <?php elseif ( $rdir_notice === 'deleted' ) : ?>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                <?php esc_html_e( 'Redirect deleted.', 'rankbix-seo' ); ?>
            <?php elseif ( $rdir_notice === 'toggled' ) : ?>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                <?php esc_html_e( 'Redirect updated.', 'rankbix-seo' ); ?>
            <?php endif; ?>
            <button type="button" class="rankbix-seo-flash-dismiss" onclick="this.parentElement.remove()" aria-label="<?php esc_attr_e( 'Dismiss', 'rankbix-seo' ); ?>">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <?php endif; ?>

        <div class="rbs-redir-actions">
            <button type="button" class="rankbix-seo-btn<?php echo $open_form ? ' rankbix-seo-primary' : ''; ?>" data-rbs-toggle="rbs-redir-form-card" aria-controls="rbs-redir-form-card" aria-expanded="<?php echo $open_form ? 'true' : 'false'; ?>">+ <?php esc_html_e( 'Add redirect', 'rankbix-seo' ); ?></button>
            <button type="button" class="rankbix-seo-btn<?php echo $open_import ? ' rankbix-seo-primary' : ''; ?>" data-rbs-toggle="rbs-redir-io-card" aria-controls="rbs-redir-io-card" aria-expanded="<?php echo $open_import ? 'true' : 'false'; ?>"><?php esc_html_e( 'Import / Export', 'rankbix-seo' ); ?></button>
        </div>

        <!-- ADD / EDIT FORM -->
        <div class="rankbix-seo-card" id="rbs-redir-form-card"<?php echo $open_form ? '' : ' hidden'; ?>>
            <h3><?php echo esc_html( $edit ? 'Edit Redirect' : 'Add New Redirect' ); ?></h3>
            <form method="post">
                <?php wp_nonce_field('rankbix_seo_save_redir','rankbix_seo_redir_nonce'); ?>
                <?php if ($edit): ?><input type="hidden" name="redirect_id" value="<?php echo (int)$edit->id; ?>"><?php endif; ?>
                <div class="rankbix-seo-grid-4">
                    <div class="rankbix-seo-field rankbix-seo-full"><label>From URL <span style="color:#999;font-weight:400">(e.g. /old-page/)</span></label>
                        <input type="text" name="from_url" required placeholder="<?php /* translators: %s: a full address on this site */ echo esc_attr( sprintf( __( '/old-page/ or %s', 'rankbix-seo' ), home_url( '/old-page/' ) ) ); ?>" value="<?php echo $edit ? esc_attr( $edit->from_url ) : esc_attr( $prefill_from ); ?>">
                    </div>
                    <div class="rankbix-seo-field rankbix-seo-full" id="rbs-redir-to-wrap"><label>To URL <span style="color:#999;font-weight:400">(relative or absolute, not needed for 410)</span></label>
                        <input type="text" name="to_url" placeholder="<?php esc_attr_e( '/new-page/ or a full web address on another site', 'rankbix-seo' ); ?>" value="<?php echo $edit ? esc_attr( $edit->to_url ) : ''; ?>">
                    </div>
                    <div class="rankbix-seo-field"><label>Type</label>
                        <select name="redirect_type" class="rankbix-seo-select" id="rbs-redir-type">
                            <option value="301" <?php echo $edit&&$edit->redirect_type==301?'selected':''; ?>>301 Permanent</option>
                            <option value="302" <?php echo $edit&&$edit->redirect_type==302?'selected':''; ?>>302 Temporary</option>
                            <option value="307" <?php echo $edit&&$edit->redirect_type==307?'selected':''; ?>>307 Strict Temp</option>
                            <option value="308" <?php echo $edit&&$edit->redirect_type==308?'selected':''; ?>>308 Permanent (keeps method)</option>
                            <option value="410" <?php echo $edit&&$edit->redirect_type==410?'selected':''; ?>>410 Gone (no destination)</option>
                        </select>
                    </div>
                    <div class="rankbix-seo-field"><label>Status</label>
                        <select name="enabled" class="rankbix-seo-select">
                            <option value="1" <?php echo !$edit||$edit->enabled?'selected':''; ?>>Enabled</option>
                            <option value="0" <?php echo $edit&&!$edit->enabled?'selected':''; ?>>Disabled</option>
                        </select>
                    </div>
                </div>
                <div class="rankbix-seo-field rankbix-seo-full"><label>Notes <span class="rankbix-seo-tag-muted">(optional: why this redirect exists)</span></label>
                    <input type="text" name="notes" placeholder="e.g. Page renamed in March 2026" value="<?php echo $edit?esc_attr($edit->notes):''; ?>">
                </div>
                <?php do_action( 'rankbix_seo_redirect_form_fields', $edit ); ?>
                <div class="rankbix-seo-flex rankbix-seo-mt-4">
                    <button type="submit" class="rankbix-seo-btn rankbix-seo-primary"><?php echo esc_html( $edit ? 'Update Redirect' : 'Add Redirect' ); ?></button>
                    <?php if($edit): ?><a href="<?php echo esc_url( admin_url('admin.php?page=rankbix-seo-redirections') ); ?>" class="rankbix-seo-btn">Cancel</a><?php elseif ( $total > 0 ) : ?><button type="button" class="rankbix-seo-btn" data-rbs-toggle="rbs-redir-form-card"><?php esc_html_e( 'Cancel', 'rankbix-seo' ); ?></button><?php endif; ?>
                </div>
            </form>
            <div class="rankbix-seo-tip"><strong>301</strong> = permanent (SEO equity passes). <strong>302</strong> = temporary (no equity). <strong>307/308</strong> = preserve request method (POST stays POST). <strong>308</strong> = permanent + preserve method. <strong>410</strong> = Gone (no destination). Avoid chaining redirects (A→B→C).</div>
            <?php if ( ! empty( $save_warnings ) ) : ?>
            <div class="rankbix-seo-flash-notice rankbix-seo-flash-notice--warn" style="margin-top:12px">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                <ul>
                    <?php foreach ( $save_warnings as $w ) : ?>
                        <li><?php echo wp_kses( $w, [ 'code' => [] ] ); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
        </div>

        <!-- IMPORT / EXPORT -->
        <div class="rankbix-seo-card rankbix-seo-mb-20" id="rbs-redir-io-card"<?php echo $open_import ? '' : ' hidden'; ?>>
            <h3>Import / Export</h3>
            <div class="rankbix-seo-flex-gap-12">
                <div>
                    <p class="rankbix-seo-muted-13">Export all redirects as a CSV file for backup or migration.</p>
                    <button type="button" class="rankbix-seo-btn rankbix-seo-primary" onclick="rmsExportRedirects()">Export CSV</button>
                </div>
                <div class="rankbix-seo-flex-grow">
                    <p class="rankbix-seo-muted-13">Import redirects from a CSV file. Required columns: <code>from_url</code>, <code>to_url</code>, <code>type</code> (301/302/307/410).</p>
                    <div id="rankbix-seo-import-zone" class="rankbix-seo-import-zone" onclick="rmsTriggerImport()">
                        <input type="file" id="rankbix-seo-import-file" accept=".csv">
                        <div class="rankbix-seo-muted-13">Drop CSV here or click to browse</div>
                    </div>
                    <div id="rankbix-seo-import-status" class="rankbix-seo-mt-8"></div>
                </div>
            </div>
        </div>

        <?php do_action( 'rankbix_seo_redirections_page_notices' ); ?>

        <!-- ALL REDIRECTIONS TABLE -->
        <div class="rankbix-seo-card">
            <div class="rbs-table-toolbar">
                <h3>
                    All Redirections
                    <span class="rankbix-seo-tag-muted"><?php echo esc_html( number_format_i18n( $total ) ); ?> total</span>
                </h3>
                <div class="rbs-table-toolbar-actions">
                    <label class="rbs-table-toolbar-show">
                        Show
                        <select onchange="location.href='<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-redirections' ) ); ?>&per_page='+this.value+'&paged=1'">
                            <?php foreach ( [ 25, 50, 100 ] as $size ) : ?>
                                <option value="<?php echo esc_attr( $size ); ?>" <?php selected( $per_page, $size ); ?>><?php echo esc_html( $size ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        rows
                    </label>
                    <button type="button" id="rms-bulk-delete" class="rankbix-seo-btn rankbix-seo-sm" style="display:none" onclick="rmsBulkDelete()">Delete Selected</button>
                </div>
            </div>
            <?php if ( empty( $redirects ) && $total === 0 ) : ?>
                <div class="rankbix-seo-empty">
                    <svg class="rankbix-seo-empty-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 3M21 7.5H7.5"/></svg>
                    <p class="rankbix-seo-empty-msg"><?php esc_html_e( 'No redirections yet.', 'rankbix-seo' ); ?></p>
                    <p class="rankbix-seo-empty-sub"><?php esc_html_e( 'Add your first redirect with the form above, or import a CSV file.', 'rankbix-seo' ); ?></p>
                </div>
            <?php else : ?>
                <input type="text" id="rankbix-seo-search" placeholder="Search redirects..." oninput="rmsSearch(this.value)" class="rankbix-seo-search-input">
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
                            <td data-label="Status"><span class="<?php echo esc_attr( $r->enabled ? 'rankbix-seo-on' : 'rankbix-seo-off' ); ?>"><?php echo esc_html( $r->enabled ? 'On' : 'Off' ); ?></span></td>
                            <td data-label="Hits" class="rankbix-seo-text-center rankbix-seo-hit-count"><?php echo (int) $r->hit_count; ?></td>
                            <td data-label="Actions" class="rankbix-seo-nowrap">
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-redirections&edit=' . rawurlencode( $r->id ) ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm">Edit</a>
                                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=rankbix-seo-redirections&toggle=' . rawurlencode( $r->id ) . '&per_page=' . $per_page . '&paged=' . $paged ), 'rankbix_seo_toggle_redir' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm rankbix-seo-toggle-muted"><?php echo $r->enabled ? 'Disable' : 'Enable'; ?></a>
                                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=rankbix-seo-redirections&del=' . rawurlencode( $r->id ) . '&per_page=' . $per_page . '&paged=' . $paged ), 'rankbix_seo_del_redir' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm" onclick="return confirm('Delete this redirect?')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ( $pages > 1 ) : ?>
                <div class="rankbix-seo-pager">
                    <?php if ( $paged > 1 ) : ?>
                        <a href="<?php echo esc_url( $base_url . '&paged=' . ( $paged - 1 ) ); ?>" class="rankbix-seo-page-link">&lsaquo;</a>
                    <?php endif; ?>
                    <?php for ( $pg = 1; $pg <= $pages; $pg++ ) : ?>
                        <a href="<?php echo esc_url( $base_url . '&paged=' . $pg ); ?>"
                           class="rankbix-seo-page-link<?php echo esc_attr( $pg === $paged ? ' active' : '' ); ?>">
                            <?php echo esc_html( $pg ); ?>
                        </a>
                    <?php endfor; ?>
                    <?php if ( $paged < $pages ) : ?>
                        <a href="<?php echo esc_url( $base_url . '&paged=' . ( $paged + 1 ) ); ?>" class="rankbix-seo-page-link">&rsaquo;</a>
                    <?php endif; ?>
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
        <script>
        (function () { // "Add redirect" and "Import / Export" open one card at a time; the open one's button is the
            // solid (primary) one. Clicking it again, or Cancel, closes the card.
            var group = document.querySelectorAll('.rbs-redir-actions [data-rbs-toggle]');
            function sync() {
                group.forEach(function (x) {
                    var c = document.getElementById(x.getAttribute('data-rbs-toggle')), open = !!c && !c.hidden;
                    x.classList.toggle('rankbix-seo-primary', open);
                    x.setAttribute('aria-expanded', open ? 'true' : 'false');
                });
            }
            document.addEventListener('click', function (e) {
                var b = e.target.closest('[data-rbs-toggle]');
                if (!b) return;
                var card = document.getElementById(b.getAttribute('data-rbs-toggle'));
                if (!card) return;
                var show = card.hidden;
                if (show) group.forEach(function (x) { var c = document.getElementById(x.getAttribute('data-rbs-toggle')); if (c && c !== card) c.hidden = true; });
                card.hidden = !show;
                sync();
                if (show) { var f = card.querySelector('input[type="text"]'); card.scrollIntoView({ block: 'nearest' }); if (f) f.focus(); }
            });
        })();
        </script>
        <?php self::footer();
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

    
    public function redirect_sitemap(): void {
        wp_safe_redirect( admin_url( 'admin.php?page=rankbix-seo-settings' ) );
        exit;
    }

    public function redirect_404(): void {
        wp_safe_redirect( admin_url( 'admin.php?page=rankbix-seo-404-monitor' ) );
        exit;
    }

    public function render_404_monitor_page(): void {
        if ( ! rankbix_seo_can( '404_monitor' ) ) return;
        self::header( 'rankbix-seo-404-monitor', __( '404 Monitor', 'rankbix-seo' ), __( 'Track broken links and missing pages on your site.', 'rankbix-seo' ) );
        $this->render_404_content();
        // Extra logging settings (Pro adds the log limit, query string and exclude rules here).
        if ( has_action( 'rankbix_seo_404_monitor_settings' ) ) {
            echo '<div class="rankbix-seo-card" style="margin-top:20px">';
            do_action( 'rankbix_seo_404_monitor_settings' );
            echo '</div>';
        }
        self::footer();
    }

    public function render_sitemap_page(): void {
        $this->redirect_sitemap();
    }

    public function render_404_page(): void {
        $this->redirect_404();
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- All echo calls in this template use esc_html/esc_attr/esc_url; PHPCS cannot statically trace delegated helpers
    private function render_404_content(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $per_page  = isset( $_GET['per_page'] ) ? (int) $_GET['per_page'] : 20;
        $per_page  = in_array( $per_page, [ 10, 20, 50 ], true ) ? $per_page : 20;
        $paged     = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
        $just_added = isset( $_GET['rbs_404_redirected'] ) ? absint( wp_unslash( $_GET['rbs_404_redirected'] ) ) : null; // display only: redirects just added
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $total      = RankBixSEO_404Monitor::get_count();
        $pages      = $total > 0 ? (int) ceil( $total / $per_page ) : 1;
        $paged      = min( $paged, $pages );
        $offset     = ( $paged - 1 ) * $per_page;
        $rows       = RankBixSEO_404Monitor::get_paged( $per_page, $offset );
        $base_url   = admin_url( 'admin.php?page=rankbix-seo-404-monitor' );
        $paged_base = $base_url . '&per_page=' . $per_page;

        $summary     = RankBixSEO_404Monitor::get_summary();
        $chart_data  = RankBixSEO_404Monitor::get_daily_new( 14 );
        $chart_max   = max( 1, max( $chart_data ) );

        // Suggested pages for the rows on this page, and the rows that already have a redirect.
        $can_redirect = rankbix_seo_module( 'redirections' ) && rankbix_seo_can( 'redirections' );
        $redirected   = $this->uris_with_redirects( wp_list_pluck( $rows, 'request_uri' ) );
        $suggestions  = [];
        foreach ( $rows as $r ) {
            if ( isset( $redirected[ $r->request_uri ] ) ) continue;
            $s = RankBixSEO_404Monitor::suggest( (string) $r->request_uri );
            if ( $s ) $suggestions[ $r->request_uri ] = $s;
        }
        $sugg_form  = static function ( array $uris, string $label, string $class ) use ( $paged, $per_page ): void {
            ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                <input type="hidden" name="action" value="rankbix_seo_404_redirect">
                <input type="hidden" name="paged" value="<?php echo (int) $paged; ?>">
                <input type="hidden" name="per_page" value="<?php echo (int) $per_page; ?>">
                <?php wp_nonce_field( 'rankbix_seo_404_redirect' ); ?>
                <?php foreach ( $uris as $u ) : ?><input type="hidden" name="uris[]" value="<?php echo esc_attr( $u ); ?>"><?php endforeach; ?>
                <button type="submit" class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
            </form>
            <?php
        };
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
                <span class="rbs-404-stat-val">-</span>
                <span class="rbs-404-stat-lbl"><?php esc_html_e( 'Top offender', 'rankbix-seo' ); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Daily bar chart -->
        <div class="rankbix-seo-card rbs-404-chart-card">
            <h3 style="margin:0 0 16px"><?php esc_html_e( 'New 404 URLs Discovered - Last 14 Days', 'rankbix-seo' ); ?></h3>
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
                        <select onchange="location.href='<?php echo esc_url( $base_url ); ?>&amp;paged=1&amp;per_page='+this.value" style="margin:0 4px">
                            <?php foreach ( [ 10, 20, 50 ] as $size ) : ?>
                                <option value="<?php echo esc_attr( $size ); ?>" <?php selected( $per_page, $size ); ?>><?php echo esc_html( $size ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php esc_html_e( 'rows', 'rankbix-seo' ); ?>
                    </label>
                    <?php if ( $can_redirect && count( $suggestions ) > 1 ) {
                        /* translators: %d: number of suggested redirects on this page */
                        $sugg_form( array_keys( $suggestions ), sprintf( _n( 'Redirect %d suggestion', 'Redirect all %d suggestions', count( $suggestions ), 'rankbix-seo' ), count( $suggestions ) ), 'rankbix-seo-btn rankbix-seo-primary' );
                    } ?>
                    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rankbix_seo_export_404s' ), 'rankbix_seo_export_404s' ) ); ?>" class="rankbix-seo-btn"><?php esc_html_e( 'Export CSV', 'rankbix-seo' ); ?></a>
                    <button type="button" class="rankbix-seo-btn" onclick="rankbixClear404s()"><?php esc_html_e( 'Clear All', 'rankbix-seo' ); ?></button>
                </div>
            </div>
            <?php if ( null !== $just_added ) : ?>
                <div class="rankbix-seo-tip--notice" style="margin:0 0 12px" role="status"><?php
                    echo $just_added
                        /* translators: %d: number of redirects added */
                        ? esc_html( sprintf( _n( '%d redirect added. Visitors to that address now go to the suggested page.', '%d redirects added. Visitors to those addresses now go to the suggested pages.', $just_added, 'rankbix-seo' ), $just_added ) )
                        : esc_html__( 'No redirect was added: those addresses already have a redirect, or no longer have a suggestion.', 'rankbix-seo' );
                ?></div>
            <?php endif; ?>

            <?php if ( empty( $rows ) ) : ?>
                <div class="rankbix-seo-empty">
                    <svg class="rankbix-seo-empty-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/></svg>
                    <p class="rankbix-seo-empty-msg"><?php esc_html_e( 'No 404 errors recorded yet.', 'rankbix-seo' ); ?></p>
                    <p class="rankbix-seo-empty-sub"><?php esc_html_e( 'Visit a non-existent URL on your site to test logging.', 'rankbix-seo' ); ?></p>
                </div>
            <?php else : ?>
                <table class="rankbix-seo-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'URL', 'rankbix-seo' ); ?></th>
                            <th><?php esc_html_e( 'Referrer', 'rankbix-seo' ); ?></th>
                            <th class="rankbix-seo-text-center"><?php esc_html_e( 'Hits', 'rankbix-seo' ); ?></th>
                            <th><?php esc_html_e( 'Last Seen', 'rankbix-seo' ); ?></th>
                            <th><?php esc_html_e( 'Suggested page', 'rankbix-seo' ); ?></th>
                            <th><?php esc_html_e( 'Action', 'rankbix-seo' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $rows as $r ) :
                        $redirect_url = admin_url( 'admin.php?page=rankbix-seo-redirections&from_url=' . rawurlencode( $r->request_uri ) );
                        $sugg         = $suggestions[ $r->request_uri ] ?? null;
                    ?>
                        <tr>
                            <td><code><?php echo esc_html( $r->request_uri ); ?></code></td>
                            <td class="rankbix-seo-small-muted"><?php echo $r->referrer ? esc_html( $r->referrer ) : '-'; ?></td>
                            <td class="rankbix-seo-text-center"><strong><?php echo (int) $r->hit_count; ?></strong></td>
                            <td class="rankbix-seo-small-muted"><?php echo esc_html( $r->last_seen ); ?></td>
                            <td class="rbs-404-sugg">
                                <?php if ( isset( $redirected[ $r->request_uri ] ) ) : ?>
                                    <span class="rbs-404-sugg-done"><?php esc_html_e( 'Redirected', 'rankbix-seo' ); ?></span>
                                <?php elseif ( $sugg ) : ?>
                                    <a href="<?php echo esc_url( $sugg['url'] ); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr( $sugg['url'] ); ?>"><?php echo esc_html( '' !== $sugg['title'] ? $sugg['title'] : $sugg['url'] ); ?></a>
                                <?php else : ?>
                                    <span class="rankbix-seo-small-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="rbs-404-actions">
                                <?php if ( $sugg && $can_redirect ) $sugg_form( [ $r->request_uri ], __( 'Redirect here', 'rankbix-seo' ), 'rankbix-seo-btn rankbix-seo-primary rankbix-seo-sm' ); ?>
                                <a href="<?php echo esc_url( $redirect_url ); ?>" class="rankbix-seo-btn rankbix-seo-sm"><?php esc_html_e( '+ Redirect', 'rankbix-seo' ); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if ( $pages > 1 ) :
                    $window     = 2;
                    $show_pages = [ 1 => true, $pages => true ];
                    for ( $p = max( 1, $paged - $window ); $p <= min( $pages, $paged + $window ); $p++ ) {
                        $show_pages[ $p ] = true;
                    }
                    ksort( $show_pages );
                ?>
                <div class="rankbix-seo-pager">
                    <?php if ( $paged > 1 ) : ?>
                        <a href="<?php echo esc_url( $paged_base . '&paged=' . ( $paged - 1 ) ); ?>" class="rankbix-seo-page-link">&lsaquo;</a>
                    <?php endif; ?>
                    <?php
                    $prev_shown = 0;
                    foreach ( array_keys( $show_pages ) as $pg ) :
                        if ( $prev_shown && $pg > $prev_shown + 1 ) : ?>
                    <span class="rankbix-seo-page-ellipsis">&hellip;</span>
                    <?php endif; ?>
                    <a href="<?php echo esc_url( $paged_base . '&paged=' . $pg ); ?>"
                       class="rankbix-seo-page-link<?php echo $pg === $paged ? ' active' : ''; ?>">
                        <?php echo esc_html( (string) $pg ); ?>
                    </a>
                    <?php $prev_shown = $pg;
                    endforeach; ?>
                    <?php if ( $paged < $pages ) : ?>
                        <a href="<?php echo esc_url( $paged_base . '&paged=' . ( $paged + 1 ) ); ?>" class="rankbix-seo-page-link">&rsaquo;</a>
                    <?php endif; ?>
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
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- All echo calls in this template use esc_html/esc_attr/esc_url; PHPCS cannot statically trace delegated helpers
    public function render_content_page(): void {
        if ( ! rankbix_seo_can( 'bulk_editor' ) ) return;
        $can_import = current_user_can( 'manage_options' ); // importing from other plugins is for administrators only
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Tab navigation only; no state change.
        $content_tab = sanitize_key( $_GET['tab'] ?? 'bulk' );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( ! $can_import ) $content_tab = 'bulk';
        self::header( 'rankbix-seo-content', __( 'Content Manager', 'rankbix-seo' ), __( 'Bulk-edit SEO fields and import or export SEO data.', 'rankbix-seo' ) );
        ?>
        <div class="rankbix-seo-tabs">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-content&tab=bulk' ) ); ?>" class="rankbix-seo-tab<?php echo $content_tab === 'bulk' ? ' active' : ''; ?>"><?php esc_html_e( 'Bulk SEO Editor', 'rankbix-seo' ); ?></a>
            <?php if ( $can_import ) : ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-content&tab=import' ) ); ?>" class="rankbix-seo-tab<?php echo $content_tab === 'import' ? ' active' : ''; ?>"><?php esc_html_e( 'Import SEO', 'rankbix-seo' ); ?></a>
            <?php endif; ?>
        </div>
        <?php
        if ( $content_tab === 'import' ) {
            if ( class_exists( 'RankBixSEO_Importer' ) ) {
                RankBixSEO_Importer::render_tab();
            }
        } else {
            if ( class_exists( 'RankBixSEO_BulkEditor' ) ) {
                RankBixSEO_BulkEditor::render_tab();
            }
        }
        self::footer();
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped


    public function maybe_create_redirects_table(): void {
        // Runs on admin_init: once the table is known to exist, skip the SHOW TABLES query on every admin page.
        if ( get_option( 'rankbix_seo_redirects_table_ready' ) ) return;
        global $wpdb;
        $table = $wpdb->prefix . 'rankbix_seo_redirects';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
            // Table exists  -  ensure the ready flag is set (handles upgrades).
            if ( ! get_option( 'rankbix_seo_redirects_table_ready' ) ) {
                update_option( 'rankbix_seo_redirects_table_ready', 1, true ); // autoloaded: read on every page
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
        update_option( 'rankbix_seo_redirects_table_ready', 1, true );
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

        // Not esc_url_raw(): it turns "old-page" into "http://old-page", which became a redirect from the homepage.
        // The normalisers below clean the text; it is stored with $wpdb->insert() and escaped wherever it is shown.
        $raw_from = isset( $_POST['from_url'] ) ? self::clean_redirect_input( wp_unslash( $_POST['from_url'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by clean_redirect_input()
        $raw_to   = isset( $_POST['to_url'] ) ? self::clean_redirect_input( wp_unslash( $_POST['to_url'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by clean_redirect_input()

        /**
         * Filter a redirect source before it is saved. Pro keeps a regex pattern exactly as typed.
         *
         * @param string $from     The source as a site path.
         * @param string $raw_from The source as typed.
         */
        $from = (string) apply_filters( 'rankbix_seo_redirect_source', $this->normalize_redirect_path( $raw_from ), $raw_from );
        $to   = $this->normalize_redirect_target( $raw_to );

        $redirect_type_raw = isset( $_POST['redirect_type'] ) ? absint( wp_unslash( $_POST['redirect_type'] ) ) : 301;
        $redirect_type     = in_array( $redirect_type_raw, [ 301, 302, 307, 308, 410 ], true ) ? $redirect_type_raw : 301;

        if ( '' === $from && '' !== $raw_from ) {
            return [ esc_html__( 'Not saved: the source is not valid (for a regex, check the pattern and its delimiters).', 'rankbix-seo' ) ];
        }
        // For 410 Gone there is no destination URL; all other types require one.
        if ( ! $from || ( ! $to && 410 !== $redirect_type ) ) return [];

        $data = [
            'from_url'      => $from,
            'to_url'        => $to,
            'redirect_type' => $redirect_type,
            'enabled'       => isset( $_POST['enabled'] ) ? absint( wp_unslash( $_POST['enabled'] ) ) : 1,
            'notes'         => isset( $_POST['notes'] ) ? sanitize_text_field( wp_unslash( $_POST['notes'] ) ) : '',
        ];
        // Allow Pro to add extra columns (e.g. match_type) to the data before insert/update.
        $data = (array) apply_filters( 'rankbix_seo_redirect_data', $data );
        $id = isset( $_POST['redirect_id'] ) ? absint( wp_unslash( $_POST['redirect_id'] ) ) : 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( ! $id ) {
            $existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE from_url = %s LIMIT 1", $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name built from $wpdb->prefix, safe to interpolate.
            if ( $existing ) $id = $existing;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom redirects table; write operations are not cacheable.
        $id ? $wpdb->update( $table, $data, [ 'id' => $id ] ) : $wpdb->insert( $table, $data );
        delete_transient( 'rankbix_seo_dw_redirect_stats' );
        delete_transient( 'rankbix_seo_redirect_count' );

        return 410 === $redirect_type ? [] : $this->detect_redirect_issues( $from, $to, $id ?: (int) $wpdb->insert_id );
    }

    /**
     * Which of these 404 addresses already have a redirect, stored the way the Redirections screen stores them.
     *
     * @param string[] $uris Addresses as logged by the 404 Monitor.
     * @return array<string, true> The addresses that have one.
     */
    private function uris_with_redirects( array $uris ): array {
        global $wpdb;
        $by_source = [];
        foreach ( $uris as $uri ) {
            $from = $this->normalize_redirect_path( self::clean_redirect_input( (string) $uri ) );
            if ( '' !== $from ) $by_source[ $from ] = (string) $uri;
        }
        if ( ! $by_source || ! get_option( 'rankbix_seo_redirects_table_ready' ) ) return [];
        $in = implode( ',', array_fill( 0, count( $by_source ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is a list of placeholders; admin screen only
        $found = (array) $wpdb->get_col( $wpdb->prepare( "SELECT from_url FROM {$wpdb->prefix}rankbix_seo_redirects WHERE from_url IN ($in)", array_keys( $by_source ) ) );
        $out = [];
        foreach ( $found as $from ) {
            if ( isset( $by_source[ $from ] ) ) $out[ $by_source[ $from ] ] = true;
        }
        return $out;
    }

    /**
     * "Redirect here" and "Redirect all suggestions" on the 404 Monitor: a 301 from each address to its suggested
     * page. The suggestion is worked out again here, so only a page the plugin itself suggests can be used, and
     * an address that already has a redirect is left alone.
     */
    public function handle_404_redirect(): void {
        check_admin_referer( 'rankbix_seo_404_redirect' );
        if ( ! rankbix_seo_can( 'redirections' ) || ! rankbix_seo_module( 'redirections' ) ) {
            wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'rankbix-seo' ), 403 );
        }
        global $wpdb;
        $this->maybe_create_redirects_table();
        $table = $wpdb->prefix . 'rankbix_seo_redirects';
        $uris  = isset( $_POST['uris'] ) ? array_map( [ __CLASS__, 'clean_redirect_input' ], (array) wp_unslash( $_POST['uris'] ) ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by clean_redirect_input()
        $uris  = array_slice( array_unique( array_filter( $uris ) ), 0, 50 ); // one page of the list at most
        $have  = $this->uris_with_redirects( $uris );
        $added = 0;
        foreach ( $uris as $uri ) {
            if ( isset( $have[ $uri ] ) ) continue;
            $sugg = RankBixSEO_404Monitor::suggest( $uri );
            $from = $this->normalize_redirect_path( $uri );
            $to   = $sugg ? $this->normalize_redirect_target( $sugg['url'] ) : '';
            if ( '' === $from || '' === $to ) continue;
            $data = (array) apply_filters( 'rankbix_seo_redirect_data', [
                'from_url'      => $from,
                'to_url'        => $to,
                'redirect_type' => 301,
                'enabled'       => 1,
                'notes'         => __( 'Suggested by the 404 Monitor', 'rankbix-seo' ),
            ] );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom redirects table
            if ( $wpdb->insert( $table, $data ) ) $added++;
        }
        if ( $added ) {
            delete_transient( 'rankbix_seo_dw_redirect_stats' );
            delete_transient( 'rankbix_seo_redirect_count' ); // also clears the redirect index, so they work at once
        }
        $paged    = isset( $_POST['paged'] ) ? absint( wp_unslash( $_POST['paged'] ) ) : 1;
        $per_page = isset( $_POST['per_page'] ) ? absint( wp_unslash( $_POST['per_page'] ) ) : 20;
        wp_safe_redirect( admin_url( 'admin.php?page=rankbix-seo-404-monitor&paged=' . max( 1, $paged ) . '&per_page=' . $per_page . '&rbs_404_redirected=' . $added ) );
        exit;
    }

    private function db_delete_redirect( int $id ): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete( $wpdb->prefix . 'rankbix_seo_redirects', [ 'id' => $id ] );
        delete_transient( 'rankbix_seo_dw_redirect_stats' );
        delete_transient( 'rankbix_seo_redirect_count' );
    }

    private function db_toggle_redirect( int $id ): void {
        global $wpdb;
        $table = $wpdb->prefix . 'rankbix_seo_redirects';
        $r     = $this->db_get_redirect( $id );
        if ( $r ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update( $table, [ 'enabled' => $r->enabled ? 0 : 1 ], [ 'id' => $id ] );
            delete_transient( 'rankbix_seo_dw_redirect_stats' );
            delete_transient( 'rankbix_seo_redirect_count' );
        }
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

        if ( $from === $to ) {
            $warnings[] = 'Loop: <code>' . esc_html( $from ) . '</code> redirects to itself.';
            return $warnings;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $chain_dest = $wpdb->get_var( $wpdb->prepare(
            "SELECT to_url FROM {$wpdb->prefix}rankbix_seo_redirects WHERE from_url = %s AND id != %d AND enabled = 1 LIMIT 1",
            $to, $exclude_id
        ) );
        if ( $chain_dest ) {
            $warnings[] = 'Chain detected: <code>' . esc_html( $from ) . '</code> → <code>' . esc_html( $to ) . '</code> → <code>' . esc_html( $chain_dest ) . '</code>. Consider pointing directly to <code>' . esc_html( $chain_dest ) . '</code>.';
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $loop = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}rankbix_seo_redirects WHERE from_url = %s AND to_url = %s AND id != %d AND enabled = 1 LIMIT 1",
            $to, $from, $exclude_id
        ) );
        if ( $loop ) {
            $warnings[] = 'Loop: <code>' . esc_html( $to ) . '</code> already redirects back to <code>' . esc_html( $from ) . '</code>.';
        }

        return $warnings;
    }

    /**
     * The address a post's own redirect starts from (the "Redirect this page" field in the SEO box): its site path,
     * or '' while it has no final address (not published) and for the homepage, which is never redirected there.
     */
    public function post_redirect_path( int $post_id ): string {
        if ( 'publish' !== get_post_status( $post_id ) ) return '';
        if ( (int) get_option( 'page_on_front' ) === $post_id ) return '';
        $url = get_permalink( $post_id );
        if ( ! $url ) return '';
        $path = $this->normalize_redirect_path( (string) $url );
        return ( '' === $path || '/' === $path ) ? '' : $path;
    }

    /** The redirect that starts at this post's address, with or without the trailing slash; null when none. */
    public function post_redirect_get( int $post_id ): ?object {
        $path = $this->post_redirect_path( $post_id );
        if ( '' === $path || ! get_option( 'rankbix_seo_redirects_table_ready' ) ) return null;
        global $wpdb;
        $one = untrailingslashit( $path );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom redirects table, editor screen only
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, from_url, to_url, redirect_type, enabled FROM {$wpdb->prefix}rankbix_seo_redirects WHERE from_url IN (%s, %s) ORDER BY id ASC LIMIT 1",
            $one, $one . '/'
        ) );
        return $row ?: null;
    }

    /**
     * Save the SEO box's "Redirect this page" field into the redirects table (the same list as the Redirections
     * screen). An empty field removes the redirect the box was showing ($shown_id) and nothing else.
     *
     * @return string[] Warnings (HTML with <code>) to show in the SEO box.
     */
    public function post_redirect_save( int $post_id, string $raw_to, int $type, int $shown_id ): array {
        $path = $this->post_redirect_path( $post_id );
        if ( '' === $path ) return [];
        $this->maybe_create_redirects_table();
        global $wpdb;
        $table = $wpdb->prefix . 'rankbix_seo_redirects';
        $row   = $this->post_redirect_get( $post_id );
        if ( $row && 410 === (int) $row->redirect_type ) return []; // "Gone" is managed on the Redirections screen
        $to = $this->normalize_redirect_target( self::clean_redirect_input( $raw_to ) );

        if ( '' === $to ) {
            if ( $row && $shown_id === (int) $row->id ) $this->db_delete_redirect( (int) $row->id );
            return [];
        }
        $to_path = untrailingslashit( substr( $to, 0, strcspn( $to, '?#' ) ) );
        if ( 0 === stripos( $to, home_url() ) || '/' === ( $to[0] ?? '' ) ) {
            $to_path = untrailingslashit( $this->normalize_redirect_path( $to ) );
        }
        if ( $to_path === untrailingslashit( $path ) ) {
            return [ 'Not saved: <code>' . esc_html( $path ) . '</code> would redirect to itself.' ];
        }

        $data = [
            'from_url'      => $row ? (string) $row->from_url : $path,
            'to_url'        => $to,
            'redirect_type' => in_array( $type, [ 301, 302, 307, 308 ], true ) ? $type : 301,
            'enabled'       => 1,
        ];
        if ( ! $row ) $data['notes'] = __( 'Set in the post editor', 'rankbix-seo' );
        $data = (array) apply_filters( 'rankbix_seo_redirect_data', $data );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom redirects table
        $row ? $wpdb->update( $table, $data, [ 'id' => (int) $row->id ] ) : $wpdb->insert( $table, $data );
        $id = $row ? (int) $row->id : (int) $wpdb->insert_id;
        delete_transient( 'rankbix_seo_dw_redirect_stats' );
        delete_transient( 'rankbix_seo_redirect_count' ); // also clears the redirect index, so it works at once
        return $this->detect_redirect_issues( (string) $data['from_url'], $to, $id );
    }

    public function ajax_bulk_delete_redirects(): void {
        check_ajax_referer( 'rankbix_seo_bulk_delete_redirects', 'nonce' );
        if ( ! rankbix_seo_can( 'redirections' ) ) wp_send_json_error();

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
        delete_transient( 'rankbix_seo_dw_redirect_stats' );
        delete_transient( 'rankbix_seo_redirect_count' );

        wp_send_json_success( [ 'deleted' => (int) $deleted ] );
    }


    /**
     * Convert a raw URL or path to a stored path: strip home URL if present,
     * normalize leading slash, strip query string. Used on both save and match.
     *
     * e.g. 'https://example.com/old-page/?foo=1' → '/old-page/'
     *      '/old-page'                           → '/old-page'
     */
    private function normalize_redirect_path( string $input, bool $decode = true ): string {
        $input = self::clean_redirect_input( $input );
        if ( '' === $input ) return '';
        // Text that is only a query or #anchor (or a regex while Pro's Advanced Redirections is off) has no path.
        // It must not become "/": that would redirect the homepage.
        if ( '?' === $input[0] || '#' === $input[0] ) return '';

        if ( preg_match( '#^(https?:)?//#i', $input ) ) {
            // A full URL: its path only.
            $input = (string) wp_parse_url( $input, PHP_URL_PATH );
        } else {
            // "example.com/old-page" or "www.example.com/old-page" on this site: drop the domain.
            $host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
            if ( '' !== $host && preg_match( '#^(www\.)?' . preg_quote( $host, '#' ) . '(?=/|$)#i', $input, $m ) ) {
                $input = (string) substr( $input, strlen( $m[0] ) );
            }
        }

        // Strip the query string and #anchor.
        $input = substr( $input, 0, strcspn( $input, '?#' ) );
        // One form for "/café/" and "/caf%C3%A9/" (a browser address bar copies the second).
        if ( $decode ) $input = rawurldecode( $input );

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

    /**
     * A redirect destination: a full URL is kept as it is; a site path is tidied like a source path but keeps
     * its query string and #fragment (/shop?cat=shoes stays /shop?cat=shoes).
     */
    private function normalize_redirect_target( string $input ): string {
        $input = self::clean_redirect_input( $input );
        if ( '' === $input ) return '';
        if ( preg_match( '#^https?://#i', $input ) ) return esc_url_raw( $input );
        if ( 0 === strpos( $input, '//' ) ) return esc_url_raw( 'https:' . $input );
        // "www.other-site.com/page" is another site, unless it is this site's own domain.
        $host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
        if ( preg_match( '#^www\.#i', $input ) && ! preg_match( '#^www\.' . preg_quote( $host, '#' ) . '(?=/|$)#i', $input ) ) {
            return esc_url_raw( 'https://' . $input );
        }
        $cut  = strcspn( $input, '?#' );
        $path = substr( $input, 0, $cut );
        return $this->normalize_redirect_path( '' === $path ? '/' : $path, false ) . substr( $input, $cut );
    }

    /**
     * Typed redirect text without control characters or surrounding spaces. %XX codes and "<" are kept (a regex
     * may use "(?<name>"); the text is stored with prepared queries and escaped wherever it is shown.
     */
    /**
     * A regex typed by the user, ready for preg_match(): as typed when it is a valid pattern with delimiters
     * ("#^/shop/(.*)$#i"), else wrapped in "#" ("^/shop/(.*)$" or "/old-page.*", which were dropped or never
     * matched). Empty when it is not a valid pattern either way.
     */
    public static function user_regex( string $pattern ): string {
        if ( '' === $pattern ) return '';
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- testing a user pattern
        if ( false !== @preg_match( $pattern, '' ) ) return $pattern;
        $wrapped = '#' . str_replace( '#', '\\#', $pattern ) . '#';
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- testing a user pattern
        return false !== @preg_match( $wrapped, '' ) ? $wrapped : '';
    }

    public static function clean_redirect_input( $input ): string {
        return trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $input ) );
    }

    /**
     * Number of enabled redirects, cached without expiry (so it is autoloaded) and cleared together with
     * the existing rankbix_seo_redirect_count transient, which every redirect write already clears.
     * Sites with no redirects then run no redirect query at all on normal page views.
     */
    public static function enabled_redirect_count(): int {
        return (int) self::redirect_index()['n'];
    }

    /**
     * Count of enabled redirects plus, while there are at most 500, the set of their source paths.
     * With the set in memory a page whose path is not a redirect runs no query at all.
     */
    /**
     * A redirect source or destination as the site-relative path sources are matched by ('/old-page'),
     * without the trailing slash, query string or #anchor. Full URLs on this site lose the subfolder of a
     * subfolder install. Null for an address on another site.
     */
    public static function redirect_path_key( string $url ): ?string {
        $url = trim( $url );
        if ( '' === $url ) return null;
        if ( preg_match( '#^(https?:)?//#i', $url ) ) {
            $host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
            $home = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
            if ( $host !== $home ) return null;
            $path = (string) wp_parse_url( $url, PHP_URL_PATH );
            $base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ); // '/mysite' on a subfolder install
            if ( '' !== $base && ( $path === $base || 0 === strpos( $path, $base . '/' ) ) ) $path = substr( $path, strlen( $base ) );
        } else {
            $path = (string) wp_parse_url( '/' . ltrim( $url, '/' ), PHP_URL_PATH ); // stored relative to the site
        }
        return '/' . trim( $path, '/' );
    }

    /** How a source path is looked up in the index: without case, like the database compares it. */
    private static function index_key( string $path ): string {
        return function_exists( 'mb_strtolower' ) ? mb_strtolower( $path, 'UTF-8' ) : strtolower( $path );
    }

    private static function redirect_index(): array {
        $idx = get_transient( 'rankbix_seo_redirect_index_v2' );
        if ( is_array( $idx ) && isset( $idx['n'] ) ) return $idx;
        global $wpdb;
        $table = $wpdb->prefix . 'rankbix_seo_redirects';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is $wpdb->prefix plus a constant, no user input
        $n     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE enabled = 1" );
        $paths = $n <= 500 ? array_fill_keys( array_map( [ __CLASS__, 'index_key' ], (array) $wpdb->get_col( "SELECT from_url FROM {$table} WHERE enabled = 1" ) ), 1 ) : null;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $idx = [ 'n' => $n, 'paths' => $paths ];
        set_transient( 'rankbix_seo_redirect_index_v2', $idx ); // v2: lower-case keys
        return $idx;
    }

    /**
     * The redirect a request address matches, worked out the same way a visit does, without sending anyone or
     * counting a hit. Used by handle_redirects() and by the Headless SEO endpoint, which asks on a visitor's behalf.
     *
     * @param string $request_uri Path with optional query string, as in REQUEST_URI (it may include a subfolder install's base path).
     * @return array{row:object,path:string}|null The matched redirect row and the site-relative path that matched.
     */
    public static function match_redirect( string $request_uri ): ?array {
        global $wpdb;

        // Turning the Redirections module off stops all redirects, not only the admin screens.
        if ( ! rankbix_seo_module( 'redirections' ) ) return null;
        // Fast guard using an option flag set at activation  -  avoids a DB query on every page load.
        if ( ! get_option( 'rankbix_seo_redirects_table_ready', false ) ) return null;
        if ( 0 === self::enabled_redirect_count() ) return null;

        $table = $wpdb->prefix . 'rankbix_seo_redirects';

        // Get the request path relative to the WordPress install root.
        // On subdirectory installs (e.g. localhost/mysite/) REQUEST_URI gives
        // /mysite/old-page/ but we store /old-page/  -  so we strip the base path.
        $home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?? '/'; // e.g. '/mysite/'
        $raw_path  = wp_parse_url( $request_uri, PHP_URL_PATH ) ?? '/';

        // Remove the home base path prefix so the remaining path is site-relative.
        if ( $home_path !== '/' && strpos( $raw_path, $home_path ) === 0 ) {
            $raw_path = '/' . ltrim( substr( $raw_path, strlen( $home_path ) ), '/' );
        }

        $encoded = '/' . ltrim( $raw_path, '/' );
        $path    = rawurldecode( $encoded ); // sources are saved decoded ("/café/"); older ones may be encoded

        // Exact match, with the trailing-slash variant as a fallback, in one query (exact path wins).
        // PHP 7.4 compatible  -  no str_ends_with.
        $alt   = ( substr( $path, -1 ) === '/' ) ? rtrim( $path, '/' ) : $path . '/';
        $ealt  = ( substr( $encoded, -1 ) === '/' ) ? rtrim( $encoded, '/' ) : $encoded . '/';
        $known = self::redirect_index()['paths'];
        $redirect = null;
        $hit = static fn( $p ) => isset( $known[ self::index_key( $p ) ] );
        if ( null === $known || $hit( $path ) || $hit( $alt ) || $hit( $encoded ) || $hit( $ealt ) ) :
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->prefix + hardcoded string, not user input
        $redirect = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE from_url IN (%s, %s, %s, %s) AND enabled = 1 ORDER BY from_url IN (%s, %s) DESC LIMIT 1",
                $path,
                $alt,
                $encoded,
                $ealt,
                $path,
                $encoded
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        endif;

        // Allow Pro to try wildcard/regex matching when exact match and trailing-slash fallback both fail.
        if ( ! $redirect ) {
            $redirect = apply_filters( 'rankbix_seo_redirect_match_fallback', null, $path );
        }
        return $redirect ? [ 'row' => $redirect, 'path' => $path ] : null;
    }

    /**
     * Where a matched redirect sends the visitor, after the rankbix_seo_redirect filter: the destination with the
     * request's query string, and the status. Null when the filter cancels it.
     *
     * @return array{url:string,status:int}|null
     */
    public static function redirect_target( object $redirect, string $path, string $request_uri ): ?array {
        $to = preg_match( '#^https?://#i', $redirect->to_url )
            ? $redirect->to_url
            : home_url( '/' . ltrim( $redirect->to_url, '/' ) );

        // A tracked link such as /old-page/?utm_source=news keeps its parameters at the destination.
        $query = (string) wp_parse_url( $request_uri, PHP_URL_QUERY );
        if ( '' !== $query && false === strpos( $to, '?' ) ) {
            $hash = strpos( $to, '#' );
            $to   = false === $hash ? $to . '?' . $query : substr( $to, 0, $hash ) . '?' . $query . substr( $to, $hash );
        }

        $to = esc_url_raw( $to );

        /**
         * Filter a redirect just before it runs: change where the visitor goes or the status code (301, 302, 303,
         * 307, 308 or 410), or return an empty url to cancel it and show the page as normal.
         *
         * @since 1.2.15
         * @param array{url:string,status:int} $target   Destination URL (with the visitor's query string) and status.
         * @param object                       $redirect The matched redirect row (from_url, to_url, redirect_type).
         * @param string                       $path     The requested path, e.g. "/old-page/".
         */
        $target = apply_filters( 'rankbix_seo_redirect', [ 'url' => $to, 'status' => (int) $redirect->redirect_type ], $redirect, $path );
        if ( ! is_array( $target ) || empty( $target['url'] ) ) return null;
        $to     = esc_url_raw( (string) $target['url'] );
        $status = (int) ( $target['status'] ?? $redirect->redirect_type );
        if ( ! in_array( $status, [ 301, 302, 303, 307, 308, 410 ], true ) ) $status = 301;
        if ( '' === $to ) return null;
        return [ 'url' => $to, 'status' => $status ];
    }

    /** Adds one to a redirect's hit count. */
    public static function count_redirect_hit( int $id ): void {
        global $wpdb;
        $table = $wpdb->prefix . 'rankbix_seo_redirects';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->prefix + hardcoded string, not user input
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET hit_count = hit_count + 1 WHERE id = %d",
                $id
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    public function handle_redirects(): void {
        $request_uri = isset( $_SERVER['REQUEST_URI'] )
            ? wp_unslash( $_SERVER['REQUEST_URI'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passed to wp_parse_url(), never output
            : '/';
        $match = self::match_redirect( $request_uri );
        if ( ! $match ) return;
        $redirect = $match['row'];
        $path     = $match['path'];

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

        $target = self::redirect_target( $redirect, $path, $request_uri );
        if ( ! $target ) return;
        $to     = $target['url'];
        $status = $target['status'];

        self::count_redirect_hit( (int) $redirect->id );

        // 410 Gone  -  signal that the resource is permanently removed; no redirect.
        if ( 410 === $status ) {
            /** This action is documented below. */
            do_action( 'rankbix_seo_before_redirect', $to, $status, $redirect );
            status_header( 410 );
            wp_die( esc_html__( 'Gone', 'rankbix-seo' ), 'Gone', [ 'response' => 410 ] );
        }

        // Guard against a redirect to the same page, which would loop forever. Both sides are compared as
        // site paths (comparing the full path missed this on sites installed in a subfolder).
        if ( self::redirect_path_key( $to ) === self::redirect_path_key( $path ) ) {
            return;
        }

        // Always use wp_safe_redirect(); dynamically add the stored destination host
        // to the allowed list so admin-saved external redirects continue to work.
        $to_host = (string) wp_parse_url( $to, PHP_URL_HOST );
        if ( $to_host ) {
            add_filter( 'allowed_redirect_hosts', static function( $hosts ) use ( $to_host ) {
                $hosts[] = $to_host;
                return $hosts;
            } );
        }
        /**
         * Fires just before Rank Bix sends a visitor to a redirect's destination (or answers 410 Gone). Use it to log
         * the redirect or send it to analytics.
         *
         * @since 1.2.15
         * @param string $to       Destination URL. For 410 Gone nobody is sent there.
         * @param int    $status   HTTP status: 301, 302, 303, 307, 308 or 410.
         * @param object $redirect The matched redirect row.
         */
        do_action( 'rankbix_seo_before_redirect', $to, $status, $redirect );
        wp_safe_redirect( $to, $status );
        exit;
    }

    public function ajax_export_redirects(): void {
        check_ajax_referer( 'rankbix_seo_export_redirects', 'nonce' );
        if ( ! rankbix_seo_can( 'redirections' ) ) wp_send_json_error( 'Unauthorized' );

        global $wpdb;
        // Every redirect, not only the latest 1,000 the list screen shows.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, read once for the export
        $rows = (array) $wpdb->get_results( "SELECT from_url, to_url, redirect_type, enabled, notes FROM {$wpdb->prefix}rankbix_seo_redirects ORDER BY id ASC" );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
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
        if ( ! rankbix_seo_can( 'redirections' ) ) wp_send_json_error( 'Unauthorized' );

        if ( empty( $_FILES['csv']['tmp_name'] ) ) {
            wp_send_json_error( 'No file uploaded.' );
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is validated via is_uploaded_file() below
        $file = wp_unslash( $_FILES['csv']['tmp_name'] );
        if ( ! is_uploaded_file( $file ) ) {
            wp_send_json_error( 'Invalid file.' );
        }
        $file = sanitize_text_field( $file );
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
            $raw_from = self::clean_redirect_input( $row[ $from_idx ] ?? '' ); // not sanitize_text_field(): it removes %C3%A9 style codes
            $raw_to   = self::clean_redirect_input( $row[ $to_idx ] ?? '' );
            $type     = $type_idx !== false ? (int) ( $row[ $type_idx ] ?? 301 ) : 301;
            $type     = in_array( $type, [ 301, 302, 307, 308, 410 ], true ) ? $type : 301;
            if ( ! $raw_from ) continue;

            $from = $this->normalize_redirect_path( $raw_from );
            $to   = 410 === $type ? '' : $this->normalize_redirect_target( $raw_to ); // 410 Gone has no destination
            if ( ! $from || ( ! $to && 410 !== $type ) ) continue;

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
        delete_transient( 'rankbix_seo_dw_redirect_stats' );
        delete_transient( 'rankbix_seo_redirect_count' );
        wp_send_json_success( [ 'imported' => $imported ] );
    }

    public function sanitize_free_modules( $input ): array {
        $known    = [ 'sitemap', 'breadcrumbs', 'redirections', 'indexnow', 'llmstxt', '404_monitor', 'broken_links', 'duplicate', 'toc', 'robots', 'image_audit', 'header_footer', 'cookiebar', 'ai_content', 'headless' ];
        $current  = (array) get_option( 'rankbix_seo_modules', [] );
        foreach ( $known as $slug ) {
            $current[ $slug ] = ! empty( $input[ $slug ] ) ? 1 : 0;
        }
        return $current;
    }

    /**
     * The llms.txt file on disk holds page addresses, written with front-end addresses while Headless SEO is on.
     * Write it again when that module is switched on or off, so it never keeps the other module state's addresses.
     *
     * @param mixed $old Previous rankbix_seo_modules value.
     * @param mixed $new New value.
     */
    public static function headless_switched( $old, $new ): void {
        $was = is_array( $old ) && ! empty( $old['headless'] );
        $now = is_array( $new ) && ! empty( $new['headless'] );
        if ( $was === $now || ! is_array( $new ) || empty( $new['llmstxt'] ) || ! class_exists( 'RankBixSEO_LLMsTxt' ) ) return;
        // This request loaded with the old state: hook the address change in or out for this one write.
        $hook = [ 'RankBixSEO_Headless', 'to_frontend' ];
        if ( $now ) add_filter( 'rankbix_seo_public_urls', $hook ); else remove_filter( 'rankbix_seo_public_urls', $hook );
        RankBixSEO_LLMsTxt::write_file();
    }

    public function ajax_toggle_free_module(): void {
        check_ajax_referer( 'rankbix_seo_modules', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }
        $slug = sanitize_key( wp_unslash( $_POST['slug'] ?? '' ) );
        if ( ! in_array( $slug, array_column( self::free_modules(), 0 ), true ) ) {
            wp_send_json_error( 'Unknown module' );
        }
        self::save_modules( [ $slug => ! empty( $_POST['enabled'] ) ] );
        wp_send_json_success();
    }

    /**
     * The free modules: [ slug, default-on, label, description, configure URL ('' = no link), button label ].
     * Shared by the Features screen and the setup wizard, so both show and save the same list.
     */
    public static function free_modules(): array {
        return [
            // [ slug, default-on, label, description, configure-url ('' = no link), btn-label (default 'Configure') ]
            [ 'sitemap',       true,  __( 'XML Sitemap', 'rankbix-seo' ),          __( 'Generate an XML sitemap index with sub-sitemaps per post type.', 'rankbix-seo' ),                                            admin_url( 'admin.php?page=rankbix-seo-settings#sitemap' )      ],
            [ 'redirections',  true,  __( 'Redirections', 'rankbix-seo' ),         __( 'Manage 301/302 URL redirects with import/export and hit counts.', 'rankbix-seo' ),                                          admin_url( 'admin.php?page=rankbix-seo-redirections' ),          __( 'Manage', 'rankbix-seo' ) ],
            [ '404_monitor',   true,  __( '404 Monitor', 'rankbix-seo' ),          __( 'Log 404 errors to spot broken links and missing pages.', 'rankbix-seo' ),                                                    admin_url( 'admin.php?page=rankbix-seo-404-monitor' ),           __( 'Manage', 'rankbix-seo' ) ],
            [ 'duplicate',     true,  __( 'Duplicate Page', 'rankbix-seo' ),       __( 'Add a Duplicate button to the post list and quick-edit row.', 'rankbix-seo' ),                                              ''                                                              ],
            [ 'breadcrumbs',   true,  __( 'Breadcrumbs', 'rankbix-seo' ),          __( 'Output schema-ready breadcrumb trail via shortcode or PHP function.', 'rankbix-seo' ),                                      admin_url( 'admin.php?page=rankbix-seo-settings#breadcrumbs' )  ],
            [ 'indexnow',      true,  __( 'IndexNow', 'rankbix-seo' ),             __( 'Instantly ping Bing and Yandex on publish/update.', 'rankbix-seo' ),                                                        admin_url( 'admin.php?page=rankbix-seo-settings#tools' )        ],
            [ 'llmstxt',       true,  __( 'LLMs.txt', 'rankbix-seo' ),            __( 'Serve /llms.txt to describe your site to AI systems.', 'rankbix-seo' ),                                                     admin_url( 'admin.php?page=rankbix-seo-settings#robots' )       ],
            [ 'broken_links',  false, __( 'Broken Link Checker', 'rankbix-seo' ), __( 'Background scan for broken external links in post content.', 'rankbix-seo' ),                                               admin_url( 'admin.php?page=rankbix-seo-settings#tools' )        ],
            [ 'toc',           true,  __( 'Table of Contents', 'rankbix-seo' ),   __( 'Auto-generate TOC via [rankbix_toc] shortcode or per-post toggle.', 'rankbix-seo' ),                                        ''                                                              ],
            [ 'robots',        true,  __( 'Robots.txt', 'rankbix-seo' ),          __( 'Edit your robots.txt in one box, with a preview of what search engines see.', 'rankbix-seo' ),                                                      admin_url( 'admin.php?page=rankbix-seo-settings#robots' )       ],
            [ 'image_audit',   true,  __( 'Image SEO', 'rankbix-seo' ),           __( 'Audit and fix missing alt attributes, and manage image SEO templates across your media library.', 'rankbix-seo' ),          admin_url( 'admin.php?page=rankbix-seo-settings#general' )      ],
            [ 'header_footer', true,  __( 'Header & Footer', 'rankbix-seo' ),     __( 'Inject scripts, styles, and tracking codes into the head, body, or footer of every page.', 'rankbix-seo' ),                admin_url( 'admin.php?page=rankbix-seo-header-footer' ),         __( 'Manage', 'rankbix-seo' ) ],
            [ 'cookiebar',     false, __( 'Cookie Bar', 'rankbix-seo' ),          __( 'Cookie consent banner with Google Consent Mode v2 and Matomo. Holds Header & Footer scripts (and any script handles you list) until the visitor accepts, and lets visitors change or withdraw consent later.', 'rankbix-seo' ), admin_url( 'admin.php?page=rankbix-seo-cookie-bar' ),            __( 'Configure', 'rankbix-seo' ) ],
            [ 'ai_content',    false, __( 'AI Content', 'rankbix-seo' ),          __( 'Write SEO-ready draft posts with your own AI key, one at a time or on a schedule, with step-by-step logs.', 'rankbix-seo' ), admin_url( 'admin.php?page=rankbix-seo-ai-content' ), __( 'Configure', 'rankbix-seo' ) ],
            [ 'headless',      false, __( 'Headless SEO', 'rankbix-seo' ),        __( 'Send SEO tags, schema and redirects to a separate front end (Next.js, Nuxt, Astro) through the REST API and WPGraphQL, with page addresses on the front end.', 'rankbix-seo' ), admin_url( 'admin.php?page=rankbix-seo-settings#advanced' ), __( 'Configure', 'rankbix-seo' ) ],
        ];
    }

    /**
     * Switch modules on or off. Every known module keeps its current state unless it is in $changes, because
     * the free Features form saves the whole list at once (a missing module would be switched off).
     *
     * @param array<string, bool|int> $changes slug => on/off.
     */
    public static function save_modules( array $changes ): void {
        $mods = (array) get_option( 'rankbix_seo_modules', [] );
        foreach ( self::free_modules() as $module ) {
            if ( ! array_key_exists( $module[0], $mods ) ) {
                $mods[ $module[0] ] = rankbix_seo_module( $module[0], $module[1] ) ? 1 : 0;
            }
        }
        foreach ( $changes as $slug => $value ) {
            $mods[ sanitize_key( (string) $slug ) ] = $value ? 1 : 0;
        }
        update_option( 'rankbix_seo_modules', $mods );
        // Older code reads these per-feature options directly: keep them in step, as the module switches do.
        $legacy_map = [
            'sitemap'      => 'rankbix_seo_sitemap_enabled',
            'indexnow'     => 'rankbix_seo_indexnow_enabled',
            'llmstxt'      => 'rankbix_seo_llmstxt_enabled',
            '404_monitor'  => 'rankbix_seo_404_monitor_enabled',
            'broken_links' => 'rankbix_seo_broken_links_enabled',
            'duplicate'    => 'rankbix_seo_duplicate_enabled',
        ];
        foreach ( $legacy_map as $slug => $opt ) {
            if ( array_key_exists( $slug, $changes ) ) {
                update_option( $opt, $changes[ $slug ] ? 1 : 0 );
            }
        }
    }

    public function render_free_modules_page(): void {
        self::header( 'rankbix-seo-modules', __( 'Features', 'rankbix-seo' ), __( 'Enable or disable modules to customise your setup.', 'rankbix-seo' ) );

        $modules = self::free_modules();
        ?>
        <p class="rbs-features-always-on"><?php esc_html_e( 'Always active (core): Meta Title &amp; Description, Open Graph, Schema / JSON-LD, Image SEO, Bulk SEO Editor.', 'rankbix-seo' ); ?></p>
        <form method="post" action="options.php">
            <?php settings_fields( 'rankbix_seo_modules_free_group' ); ?>
            <div class="rankbix-seo-card">
                <h3><?php esc_html_e( 'Modules', 'rankbix-seo' ); ?></h3>
                <p class="rankbix-seo-note"><?php esc_html_e( 'Your data is preserved when a module is disabled.', 'rankbix-seo' ); ?></p>
                <div class="rbs-modules-manager-grid">
                <?php foreach ( $modules as $module ) :
                    // Rows without a 6th value use the default button label (destructuring a missing key raised a PHP warning).
                    [ $slug, $default, $label, $desc, $configure_url ] = $module;
                    $enabled   = rankbix_seo_module( $slug, $default );
                    $btn_label = $module[5] ?? __( 'Configure', 'rankbix-seo' );
                ?>
                    <div class="rbs-module-card">
                        <div class="rbs-module-card-body">
                            <strong><?php echo esc_html( $label ); ?></strong>
                            <span class="rbs-module-card-desc"><?php echo esc_html( $desc ); ?></span>
                            <?php if ( $configure_url && $enabled ) : ?>
                            <a href="<?php echo esc_url( $configure_url ); ?>" class="rbs-module-card-configure"><?php echo esc_html( $btn_label ); ?> &rsaquo;</a>
                            <?php endif; ?>
                        </div>
                        <label class="rbs-toggle-switch">
                            <input type="hidden"   name="rankbix_seo_modules[<?php echo esc_attr( $slug ); ?>]" value="0">
                            <input type="checkbox" name="rankbix_seo_modules[<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( $enabled ); ?>>
                            <span class="rbs-toggle-slider"></span>
                        </label>
                    </div>
                <?php endforeach; ?>
                </div>
            </div>
            <p class="submit"><button type="submit" name="submit" id="submit" class="rankbix-seo-btn rankbix-seo-primary"><?php esc_html_e( 'Save Changes', 'rankbix-seo' ); ?></button></p>
        </form>
        <?php
        self::footer();
    }

}