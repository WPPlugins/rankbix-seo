<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Setup wizard: a few short screens that set up a new site.
 *
 * Every field saves to a setting that already exists (the same option names the Settings and Features
 * screens use), through update_option(), so the sanitizer registered for that setting runs exactly as it
 * does when the Settings form is saved. Nothing here is stored only for the wizard, apart from whether it
 * has been run.
 *
 * A brand new install opens it once, right after activation (not for bulk, network or WP-CLI activation). After
 * that it never opens by itself: the Plugins screen keeps a dismissible notice until it is finished, and the
 * dashboard always has a "Setup wizard" button.
 *
 * Administrators get every step. Roles the Pro Role Manager allows to change Settings get a shorter wizard
 * (Your site, Search engines, Ready) from a button on the Settings screen: importing, modules and API keys
 * stay administrator-only, as they are elsewhere in Rank Bix.
 *
 * Add-ons can add a step with the rankbix_seo_setup_steps filter, then print it on the
 * rankbix_seo_setup_render_{step} action and save it on rankbix_seo_setup_save_{step}.
 */
final class RankBixSEO_Setup_Wizard {

    const SLUG    = 'rankbix-seo-setup';
    const HOOK    = 'admin_page_rankbix-seo-setup';
    const NONCE   = 'rankbix_seo_setup';
    const PENDING = 'rankbix_seo_setup_pending'; // set once on a brand new install
    const DONE    = 'rankbix_seo_setup_done';    // time the wizard was finished

    /** Modules offered on the Features step, in this order. The rest stay on the Features screen. */
    const MODULES = [ 'redirections', '404_monitor', 'broken_links', 'breadcrumbs', 'toc', 'indexnow', 'llmstxt', 'duplicate', 'cookiebar', 'ai_content' ];

    public static function init(): void {
        if ( ! is_admin() ) return;
        add_action( 'admin_init',                           [ __CLASS__, 'maybe_redirect' ] );
        add_action( 'admin_menu',                           [ __CLASS__, 'add_page' ] );
        add_action( 'admin_enqueue_scripts',                [ __CLASS__, 'enqueue' ] );
        add_action( 'admin_post_rankbix_seo_setup_save',    [ __CLASS__, 'save' ] );
        add_action( 'admin_post_rankbix_seo_setup_dismiss', [ __CLASS__, 'dismiss' ] );
        add_action( 'admin_notices',                        [ __CLASS__, 'plugins_notice' ] );
        add_action( 'rankbix_seo_page_intro_actions',       [ __CLASS__, 'dashboard_button' ], 11 ); // floats right in the page header
        add_filter( 'rankbix_seo_admin_pages',              [ __CLASS__, 'our_page' ] );
    }

    /** A page without a menu item (parent ''), opened from the notice and the dashboard button. */
    public static function add_page(): void {
        $hook = add_submenu_page( '', __( 'Rank Bix SEO setup', 'rankbix-seo' ), __( 'Setup wizard', 'rankbix-seo' ), rankbix_seo_cap( 'settings' ), self::SLUG, [ __CLASS__, 'render' ] );
        // Pages without a menu item have no title, so WordPress would print an empty browser tab title.
        if ( $hook ) add_action( 'load-' . $hook, static function () { $GLOBALS['title'] = __( 'Rank Bix SEO setup', 'rankbix-seo' ); } );
    }

    /** Rank Bix admin styles load here and other plugins' notices are hidden, as on every Rank Bix screen. */
    public static function our_page( array $pages ): array {
        $pages[] = self::HOOK;
        return $pages;
    }

    public static function url( string $step = '' ): string {
        $args = [ 'page' => self::SLUG ];
        if ( '' !== $step ) $args['step'] = $step;
        return add_query_arg( $args, admin_url( 'admin.php' ) );
    }

    /** Administrators get the full wizard. */
    private static function full(): bool {
        return current_user_can( 'manage_options' );
    }

    /** Administrators, and roles the Pro Role Manager allows to change Settings (they get the short wizard). */
    public static function can_run(): bool {
        return rankbix_seo_can( 'settings' );
    }

    /** Where "Exit setup" and the last step lead: the dashboard is for administrators only. */
    private static function exit_url(): string {
        return admin_url( self::full() ? 'admin.php?page=rankbix-seo' : 'admin.php?page=rankbix-seo-settings' );
    }

    /** @return array<string, string> slug => label. */
    public static function steps(): array {
        $steps = [
            'start'    => __( 'Start', 'rankbix-seo' ),
            'site'     => __( 'Your site', 'rankbix-seo' ),
            'search'   => __( 'Search engines', 'rankbix-seo' ),
            'features' => __( 'Features', 'rankbix-seo' ),
        ];
        /**
         * Add or remove setup wizard steps. "Ready" is always last.
         *
         * @param array<string, string> $steps slug => label.
         */
        $steps = (array) apply_filters( 'rankbix_seo_setup_steps', $steps );
        if ( ! self::full() ) {
            // Short wizard: only the steps whose settings are on the Settings screen (no import, modules or keys).
            $steps = array_intersect_key( $steps, [ 'site' => 1, 'search' => 1 ] );
        }
        $steps['ready'] = __( 'Ready', 'rankbix-seo' );
        return $steps;
    }

    private static function current_step(): string {
        $first = (string) array_key_first( self::steps() );
        $step  = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : $first; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show, nothing is saved
        return isset( self::steps()[ $step ] ) ? $step : $first;
    }

    private static function next_step( string $step ): string {
        $slugs = array_keys( self::steps() );
        $i     = array_search( $step, $slugs, true );
        return false === $i ? $slugs[0] : ( $slugs[ $i + 1 ] ?? 'ready' );
    }

    public static function enqueue( string $hook ): void {
        if ( self::HOOK !== $hook ) return;
        wp_enqueue_media(); // logo and social image pickers
        wp_enqueue_script( 'rankbix-seo-setup', RANKBIX_SEO_URL . 'assets/js/setup-wizard.js', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/js/setup-wizard.js' ), true );
        wp_localize_script( 'rankbix-seo-setup', 'rankbixSeoSetup', [
            'choose' => __( 'Choose image', 'rankbix-seo' ),
            'use'    => __( 'Use this image', 'rankbix-seo' ),
            'copied' => __( 'Copied', 'rankbix-seo' ),
        ] );
        // The import cards on the first step are the Content Manager's own, with its script (administrators only).
        if ( ! self::full() ) return;
        wp_enqueue_script( 'rankbix-seo-importer', RANKBIX_SEO_URL . 'assets/js/importer.js', [], (string) filemtime( RANKBIX_SEO_DIR . 'assets/js/importer.js' ), true );
        wp_localize_script( 'rankbix-seo-importer', 'rankbixSeoImportData', [ 'nonce' => wp_create_nonce( 'rankbix_seo_import' ) ] );
    }

    /* ─────────────────────────── Entry points ─────────────────────────── */

    /**
     * Right after a brand new install is activated, open the wizard once. activate() sets the short-lived flag; it
     * is removed on the first admin page either way, so the wizard never opens a second time by itself.
     */
    public static function maybe_redirect(): void {
        $user = get_transient( 'rankbix_seo_setup_redirect' );
        if ( false === $user ) return;
        if ( wp_doing_ajax() || wp_doing_cron() || is_network_admin() ) return; // wait for a normal admin page
        delete_transient( 'rankbix_seo_setup_redirect' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which screen WordPress opened
        if ( isset( $_GET['activate-multi'] ) ) return; // several plugins activated at once: the notice is enough
        if ( (int) $user !== get_current_user_id() || ! current_user_can( 'manage_options' ) || get_option( self::DONE ) ) return;
        wp_safe_redirect( self::url() );
        exit;
    }

    /** Once, on the Plugins screen of a brand new install, until it is dismissed or the wizard is finished. */
    public static function plugins_notice(): void {
        if ( 'plugins' !== ( get_current_screen()->id ?? '' ) || ! current_user_can( 'manage_options' ) ) return;
        if ( ! get_option( self::PENDING ) || get_option( self::DONE ) ) return;
        $dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=rankbix_seo_setup_dismiss' ), self::NONCE );
        ?>
        <div class="notice notice-info">
            <p><strong><?php esc_html_e( 'Rank Bix SEO is active.', 'rankbix-seo' ); ?></strong>
            <?php esc_html_e( 'Set up your site name, logo, sitemap and features in about two minutes. You can change everything later in Settings.', 'rankbix-seo' ); ?></p>
            <p><a class="button button-primary" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Run the setup wizard', 'rankbix-seo' ); ?></a>
            <a class="button" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Not now', 'rankbix-seo' ); ?></a></p>
        </div>
        <?php
    }

    public static function dismiss(): void {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You do not have permission to do that.', 'rankbix-seo' ), 403 );
        check_admin_referer( self::NONCE );
        delete_option( self::PENDING );
        wp_safe_redirect( wp_get_referer() ?: admin_url( 'plugins.php' ) );
        exit;
    }

    /** Button in the dashboard header. */
    public static function dashboard_button( string $active ): void {
        // Administrators: on the dashboard. Roles allowed to change Settings: on Settings (they have no dashboard).
        $here = self::full() ? 'rankbix-seo' === $active : ( 'rankbix-seo-settings' === $active && self::can_run() );
        if ( ! $here ) return;
        echo '<a class="rankbix-seo-btn rbs-setup-launch" href="' . esc_url( self::url() ) . '">';
        echo '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 8.5l3 3 8-8"/></svg>';
        echo esc_html( get_option( self::DONE ) ? __( 'Run setup again', 'rankbix-seo' ) : __( 'Setup wizard', 'rankbix-seo' ) );
        echo '</a>';
    }

    /* ─────────────────────────── Saving ─────────────────────────── */

    public static function save(): void {
        if ( ! self::can_run() ) wp_die( esc_html__( 'You do not have permission to do that.', 'rankbix-seo' ), 403 );
        check_admin_referer( self::NONCE );
        $step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
        if ( ! isset( self::steps()[ $step ] ) ) {
            wp_safe_redirect( self::url() );
            exit;
        }
        $post = wp_unslash( $_POST ); // each value is cleaned by its setting's own sanitizer in update_option()
        if ( 'site' === $step )     self::save_site( $post );
        if ( 'search' === $step )   self::save_search( $post );
        if ( 'features' === $step ) self::save_features( $post );
        /** Save an add-on's step. @param array $post The submitted form, unslashed. */
        do_action( 'rankbix_seo_setup_save_' . $step, $post );

        $next = self::next_step( $step );
        if ( 'ready' === $next && self::full() ) { // the short wizard leaves the administrator's notice alone
            update_option( self::DONE, time(), false );
            delete_option( self::PENDING );
        }
        wp_safe_redirect( self::url( $next ) );
        exit;
    }

    /** Save a text setting if the field was sent. update_option() runs the setting's registered sanitizer. */
    private static function save_field( array $post, string $option ): void {
        if ( array_key_exists( $option, $post ) && ! is_array( $post[ $option ] ) ) {
            update_option( $option, (string) $post[ $option ] );
        }
    }

    private static function save_site( array $post ): void {
        $type = (string) ( $post['rankbix_seo_org_type'] ?? '' );
        update_option( 'rankbix_seo_org_type', in_array( $type, [ 'Organization', 'Person' ], true ) ? $type : '' );
        foreach ( [ 'rankbix_seo_org_name', 'rankbix_seo_org_logo', 'rankbix_seo_og_default_image', 'rankbix_seo_home_title', 'rankbix_seo_home_description' ] as $option ) {
            self::save_field( $post, $option );
        }
        delete_transient( 'rankbix_seo_og_default_img' );

        if ( ! empty( $post['rbs_local'] ) ) {
            foreach ( [ 'rankbix_seo_local_name', 'rankbix_seo_local_phone', 'rankbix_seo_local_address', 'rankbix_seo_local_city', 'rankbix_seo_local_postcode', 'rankbix_seo_local_country' ] as $option ) {
                self::save_field( $post, $option );
            }
        } elseif ( '' !== (string) get_option( 'rankbix_seo_local_name', '' ) ) {
            // Unticked: LocalBusiness schema is printed only while a business name is set. The address stays saved.
            update_option( 'rankbix_seo_local_name', '' );
        }
    }

    private static function save_search( array $post ): void {
        if ( self::full() ) { // switching a module is a Features screen action, administrators only
            RankBixSEO_Admin::save_modules( [ 'sitemap' => ! empty( $post['rbs_sitemap'] ) ] );
        }
        // The form lists the types to include; the setting stores the ones left out (as the Sitemap tab does).
        // Only when the list was on the form: with no boxes sent, every type would count as left out.
        if ( ! empty( $post['rbs_sitemap_types_sent'] ) ) {
            $include  = array_map( 'sanitize_key', (array) ( $post['rbs_sitemap_types'] ?? [] ) );
            $excluded = array_values( array_diff( array_keys( RankBixSEO_Indexing::content_post_types() ), $include ) );
            update_option( 'rankbix_seo_sitemap_exclude_types', $excluded );
        }
        foreach ( [ 'rankbix_seo_noindex_search', 'rankbix_seo_noindex_author', 'rankbix_seo_noindex_date', 'rankbix_seo_verify_google', 'rankbix_seo_verify_bing' ] as $option ) {
            self::save_field( $post, $option );
        }
    }

    private static function save_features( array $post ): void {
        $sent    = (array) ( $post['rbs_modules'] ?? [] );
        $changes = [];
        foreach ( self::MODULES as $slug ) {
            $changes[ $slug ] = ! empty( $sent[ $slug ] );
        }
        RankBixSEO_Admin::save_modules( $changes );

        // Optional AI key. A blank field keeps the saved key (the setting's sanitizer does that too).
        $providers = RankBixSEO_AI_Client::providers();
        $provider  = sanitize_key( (string) ( $post['rbs_ai_provider'] ?? '' ) );
        $key       = trim( (string) ( $post['rbs_ai_key'] ?? '' ) );
        if ( '' !== $key && isset( $providers[ $provider ]['option'] ) && 'custom' !== $provider ) {
            update_option( $providers[ $provider ]['option'], $key );
        }
    }

    /* ─────────────────────────── Screens ─────────────────────────── */

    public static function render(): void {
        if ( ! self::can_run() ) return;
        $step  = self::current_step();
        $steps = self::steps();
        $slugs = array_keys( $steps );
        $index = (int) array_search( $step, $slugs, true );
        $hints = [
            'start'    => __( 'Import from another SEO plugin', 'rankbix-seo' ),
            'site'     => __( 'Name, logo and homepage', 'rankbix-seo' ),
            'search'   => __( 'Sitemap and verification', 'rankbix-seo' ),
            'features' => __( 'Choose your modules', 'rankbix-seo' ),
            'ready'    => __( 'What is set, what is next', 'rankbix-seo' ),
        ];
        $exit  = self::exit_url();
        $count = count( $slugs );
        ?>
        <div class="wrap rbs-wizard">
            <aside class="rbs-wizard-side">
                <div class="rbs-wizard-brand">
                    <img src="<?php echo esc_url( RANKBIX_SEO_URL . 'assets/images/rankbix-favicon.svg' ); ?>" width="26" height="26" alt="">
                    <span><strong>Rank Bix SEO</strong><small><?php esc_html_e( 'Setup', 'rankbix-seo' ); ?></small></span>
                </div>
                <p class="rbs-wizard-count">
                    <?php
                    /* translators: 1: current step number, 2: number of steps, 3: step name */
                    printf( esc_html__( 'Step %1$d of %2$d: %3$s', 'rankbix-seo' ), (int) ( $index + 1 ), (int) $count, esc_html( $steps[ $step ] ) );
                    ?>
                </p>
                <div class="rbs-wizard-progress" aria-hidden="true"><span style="width:<?php echo esc_attr( (string) round( ( $index + 1 ) / $count * 100 ) ); ?>%"></span></div>
                <ol class="rbs-wizard-steps" aria-label="<?php esc_attr_e( 'Setup steps', 'rankbix-seo' ); ?>">
                    <?php foreach ( $slugs as $i => $slug ) :
                        $state = $i < $index ? 'is-done' : ( $i === $index ? 'is-current' : '' );
                        // Earlier steps are links, to go back and change something. Later steps are reached with
                        // "Save and continue" or "Skip step", so finishing always passes through the save.
                        $tag = $i < $index ? 'a' : 'span'; ?>
                    <li class="<?php echo esc_attr( $state ); ?>"<?php echo $i === $index ? ' aria-current="step"' : ''; ?>>
                        <?php echo '<' . $tag . ' class="rbs-wizard-step"' . ( 'a' === $tag ? ' href="' . esc_url( self::url( $slug ) ) . '"' : '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed tag name, URL escaped ?>
                            <span class="rbs-wizard-dot"><?php echo $i < $index ? '<svg width="12" height="12" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 6.5l2.2 2.2L9.5 3.5"/></svg>' : (int) ( $i + 1 ); ?></span>
                            <span class="rbs-wizard-step-text">
                                <span class="rbs-wizard-label"><?php echo esc_html( $steps[ $slug ] ); ?></span>
                                <?php if ( isset( $hints[ $slug ] ) ) : ?><span class="rbs-wizard-hint"><?php echo esc_html( $hints[ $slug ] ); ?></span><?php endif; ?>
                            </span>
                        <?php echo '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed tag name ?>
                    </li>
                    <?php endforeach; ?>
                </ol>
                <p class="rbs-wizard-side-note"><?php esc_html_e( 'About two minutes. Every step can be skipped and changed later in Settings.', 'rankbix-seo' ); ?></p>
                <a class="rbs-wizard-leave" href="<?php echo esc_url( $exit ); ?>"><?php esc_html_e( 'Exit setup', 'rankbix-seo' ); ?></a>
            </aside>

            <?php if ( 'ready' === $step ) : ?>
                <div class="rbs-wizard-card"><?php self::render_ready(); ?></div>
            <?php else : ?>
            <form class="rbs-wizard-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate>
                <input type="hidden" name="action" value="rankbix_seo_setup_save">
                <input type="hidden" name="step" value="<?php echo esc_attr( $step ); ?>">
                <?php wp_nonce_field( self::NONCE ); ?>
                <div class="rbs-wizard-body">
                    <?php
                    if ( 'start' === $step )    self::render_start();
                    if ( 'site' === $step )     self::render_site();
                    if ( 'search' === $step )   self::render_search();
                    if ( 'features' === $step ) self::render_features();
                    /** Print an add-on's step inside the wizard form. */
                    do_action( 'rankbix_seo_setup_render_' . $step );
                    ?>
                </div>
                <div class="rbs-wizard-foot">
                    <?php if ( 'start' === $step ) : ?>
                        <a class="rbs-wizard-back" href="<?php echo esc_url( $exit ); ?>"><?php esc_html_e( 'Not now, go to the dashboard', 'rankbix-seo' ); ?></a>
                        <span class="rbs-wizard-foot-actions">
                            <button type="submit" class="rankbix-seo-btn rankbix-seo-primary"><?php esc_html_e( 'Start setup', 'rankbix-seo' ); ?></button>
                        </span>
                    <?php else : ?>
                        <?php if ( $index > 0 ) : ?>
                        <a class="rbs-wizard-back" href="<?php echo esc_url( self::url( $slugs[ $index - 1 ] ) ); ?>">
                            <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 3.5L5.5 8l4.5 4.5"/></svg>
                            <?php esc_html_e( 'Back', 'rankbix-seo' ); ?>
                        </a>
                        <?php endif; ?>
                        <span class="rbs-wizard-foot-actions">
                            <a class="rankbix-seo-btn" href="<?php echo esc_url( self::url( self::next_step( $step ) ) ); ?>"><?php esc_html_e( 'Skip step', 'rankbix-seo' ); ?></a>
                            <button type="submit" class="rankbix-seo-btn rankbix-seo-primary"><?php esc_html_e( 'Save and continue', 'rankbix-seo' ); ?></button>
                        </span>
                    <?php endif; ?>
                </div>
            </form>
            <?php endif; ?>
        </div>
        <?php
    }

    private static function heading( string $title, string $lede ): void {
        echo '<h1 class="rbs-wizard-title">' . esc_html( $title ) . '</h1>';
        echo '<p class="rbs-wizard-lede">' . esc_html( $lede ) . '</p>';
    }

    private static function render_start(): void {
        self::heading(
            __( 'Set up Rank Bix SEO', 'rankbix-seo' ),
            __( 'Four short steps: your site, search engines and features. Every step can be skipped, and everything can be changed later in Settings.', 'rankbix-seo' )
        );
        ?>
        <div class="rbs-wizard-section">
            <h2 class="rbs-wizard-h2"><?php esc_html_e( 'Moving from another SEO plugin?', 'rankbix-seo' ); ?></h2>
            <p class="rbs-wizard-help"><?php esc_html_e( 'Rank Bix can copy your titles, descriptions, focus keywords, canonical URLs, robots settings and social data. Preview a sample first. Nothing is deleted from the other plugin.', 'rankbix-seo' ); ?></p>
            <?php RankBixSEO_Importer::render_tab(); ?>
        </div>
        <p class="rbs-wizard-help">
            <?php
            printf(
                /* translators: %s: link to Settings > Tools */
                esc_html__( 'Have a settings file from another Rank Bix site? Import it in %s instead.', 'rankbix-seo' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=rankbix-seo-settings#tools' ) ) . '">' . esc_html__( 'Settings, Tools', 'rankbix-seo' ) . '</a>'
            );
            ?>
        </p>
        <?php
    }

    /** An image field: hidden attachment ID, preview, Choose and Remove buttons (setup-wizard.js opens the media library). */
    private static function image_field( string $option, string $label, string $help ): void {
        $id  = absint( get_option( $option, 0 ) );
        $src = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
        ?>
        <div class="rankbix-seo-field rbs-wizard-image" data-rbs-image>
            <label><?php echo esc_html( $label ); ?></label>
            <input type="hidden" name="<?php echo esc_attr( $option ); ?>" value="<?php echo esc_attr( $id ?: '' ); ?>">
            <div class="rbs-wizard-image-row">
                <span class="rbs-wizard-thumb"><?php if ( $src ) : ?><img src="<?php echo esc_url( $src ); ?>" alt=""><?php endif; ?></span>
                <button type="button" class="rankbix-seo-btn" data-rbs-image-choose><?php esc_html_e( 'Choose image', 'rankbix-seo' ); ?></button>
                <button type="button" class="rankbix-seo-btn" data-rbs-image-remove<?php echo $id ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'rankbix-seo' ); ?></button>
            </div>
            <div class="desc"><?php echo esc_html( $help ); ?></div>
        </div>
        <?php
    }

    private static function render_site(): void {
        self::heading(
            __( 'Your site', 'rankbix-seo' ),
            __( 'Tell search engines who is behind the site, and pick the image shown when a page is shared.', 'rankbix-seo' )
        );
        $type  = (string) get_option( 'rankbix_seo_org_type', '' );
        $type  = '' === $type ? 'Organization' : $type;
        $local = '' !== (string) get_option( 'rankbix_seo_local_name', '' );
        ?>
        <div class="rankbix-seo-field">
            <label><?php esc_html_e( 'This site represents', 'rankbix-seo' ); ?></label>
            <div class="rbs-wizard-choices">
                <label class="rbs-wizard-choice">
                    <input type="radio" name="rankbix_seo_org_type" value="Organization" <?php checked( $type, 'Organization' ); ?>>
                    <span><strong><?php esc_html_e( 'A business or organisation', 'rankbix-seo' ); ?></strong><small><?php esc_html_e( 'A company, shop, charity, club or brand.', 'rankbix-seo' ); ?></small></span>
                </label>
                <label class="rbs-wizard-choice">
                    <input type="radio" name="rankbix_seo_org_type" value="Person" <?php checked( $type, 'Person' ); ?>>
                    <span><strong><?php esc_html_e( 'A person', 'rankbix-seo' ); ?></strong><small><?php esc_html_e( 'A personal blog, portfolio or freelancer.', 'rankbix-seo' ); ?></small></span>
                </label>
            </div>
        </div>
        <div class="rankbix-seo-field">
            <label for="rbs-org-name"><?php esc_html_e( 'Name', 'rankbix-seo' ); ?></label>
            <input type="text" id="rbs-org-name" name="rankbix_seo_org_name" value="<?php echo esc_attr( get_option( 'rankbix_seo_org_name', '' ) ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
            <div class="desc"><?php esc_html_e( 'Leave empty to use the site title.', 'rankbix-seo' ); ?></div>
        </div>
        <div class="rankbix-seo-grid-2">
            <?php
            self::image_field( 'rankbix_seo_org_logo', __( 'Logo', 'rankbix-seo' ), __( 'A square image, at least 112 by 112 pixels.', 'rankbix-seo' ) );
            self::image_field( 'rankbix_seo_og_default_image', __( 'Default social image', 'rankbix-seo' ), __( 'Shown when a page without its own image is shared. 1200 by 630 pixels works best.', 'rankbix-seo' ) );
            ?>
        </div>

        <div class="rbs-wizard-section">
            <h2 class="rbs-wizard-h2"><?php esc_html_e( 'Homepage', 'rankbix-seo' ); ?></h2>
            <?php if ( 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ) : ?>
                <p class="rbs-wizard-help">
                    <?php esc_html_e( 'Your homepage is a page, so its title and description are set in the Rank Bix box when you edit that page.', 'rankbix-seo' ); ?>
                    <a href="<?php echo esc_url( (string) get_edit_post_link( (int) get_option( 'page_on_front' ) ) ); ?>"><?php esc_html_e( 'Edit the homepage', 'rankbix-seo' ); ?></a>
                </p>
            <?php else : ?>
                <div class="rankbix-seo-field">
                    <label for="rbs-home-title"><?php esc_html_e( 'Homepage title', 'rankbix-seo' ); ?></label>
                    <input type="text" id="rbs-home-title" name="rankbix_seo_home_title" value="<?php echo esc_attr( get_option( 'rankbix_seo_home_title', '' ) ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) . ' - ' . get_bloginfo( 'description' ) ); ?>">
                </div>
                <div class="rankbix-seo-field">
                    <label for="rbs-home-desc"><?php esc_html_e( 'Homepage description', 'rankbix-seo' ); ?></label>
                    <textarea id="rbs-home-desc" name="rankbix_seo_home_description" rows="2"><?php echo esc_textarea( get_option( 'rankbix_seo_home_description', '' ) ); ?></textarea>
                    <div class="desc"><?php esc_html_e( 'One or two sentences, about 150 characters, shown under the title in search results.', 'rankbix-seo' ); ?></div>
                </div>
            <?php endif; ?>
        </div>

        <div class="rbs-wizard-section">
            <label class="rankbix-seo-check-row rbs-wizard-toggle-row">
                <input type="checkbox" name="rbs_local" value="1" data-rbs-reveal="rbs-local" <?php checked( $local ); ?>>
                <span><strong><?php esc_html_e( 'This is a local business with an address', 'rankbix-seo' ); ?></strong></span>
            </label>
            <div id="rbs-local" class="rbs-wizard-reveal"<?php echo $local ? '' : ' hidden'; ?>>
                <div class="rankbix-seo-grid-2">
                    <?php
                    $fields = [
                        'rankbix_seo_local_name'     => [ __( 'Business name', 'rankbix-seo' ), get_option( 'rankbix_seo_local_name', '' ) ?: get_bloginfo( 'name' ) ],
                        'rankbix_seo_local_phone'    => [ __( 'Phone', 'rankbix-seo' ), get_option( 'rankbix_seo_local_phone', '' ) ],
                        'rankbix_seo_local_address'  => [ __( 'Street address', 'rankbix-seo' ), get_option( 'rankbix_seo_local_address', '' ) ],
                        'rankbix_seo_local_city'     => [ __( 'Town or city', 'rankbix-seo' ), get_option( 'rankbix_seo_local_city', '' ) ],
                        'rankbix_seo_local_postcode' => [ __( 'Postcode', 'rankbix-seo' ), get_option( 'rankbix_seo_local_postcode', '' ) ],
                        'rankbix_seo_local_country'  => [ __( 'Country', 'rankbix-seo' ), get_option( 'rankbix_seo_local_country', '' ) ],
                    ];
                    foreach ( $fields as $option => [ $label, $value ] ) : ?>
                    <div class="rankbix-seo-field">
                        <label for="<?php echo esc_attr( $option ); ?>"><?php echo esc_html( $label ); ?></label>
                        <input type="text" id="<?php echo esc_attr( $option ); ?>" name="<?php echo esc_attr( $option ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="desc"><?php esc_html_e( 'Adds LocalBusiness schema. Opening hours, map position and business type are in Settings, Local Business.', 'rankbix-seo' ); ?></div>
            </div>
        </div>
        <?php
    }

    private static function render_search(): void {
        self::heading(
            __( 'Search engines', 'rankbix-seo' ),
            __( 'Choose what search engines should find, and connect Google and Bing.', 'rankbix-seo' )
        );
        $excluded = (array) get_option( 'rankbix_seo_sitemap_exclude_types', [] );
        $archives = get_option( 'rankbix_seo_noindex_archives', 1 );
        $sitemap  = rankbix_seo_module( 'sitemap' );
        ?>
        <div class="rbs-wizard-section rbs-wizard-section--first">
            <?php if ( ! self::full() ) : // switching the module is for administrators (Features screen) ?>
            <div class="rbs-wizard-switch-row">
                <span>
                    <strong><?php esc_html_e( 'XML sitemap', 'rankbix-seo' ); ?></strong>
                    <small><?php echo esc_html( $sitemap ? __( 'On. Choose what goes in it below.', 'rankbix-seo' ) : __( 'Off. An administrator can switch it on in Features.', 'rankbix-seo' ) ); ?></small>
                </span>
            </div>
            <?php else : ?>
            <div class="rbs-wizard-switch-row">
                <span>
                    <strong><?php esc_html_e( 'XML sitemap', 'rankbix-seo' ); ?></strong>
                    <small><?php esc_html_e( 'A list of your pages for search engines. Recommended for every site.', 'rankbix-seo' ); ?></small>
                </span>
                <label class="rbs-toggle-switch">
                    <input type="checkbox" name="rbs_sitemap" value="1" data-rbs-reveal="rbs-sitemap-types" <?php checked( rankbix_seo_module( 'sitemap' ) ); ?>>
                    <span class="rbs-toggle-slider"></span>
                    <span class="screen-reader-text"><?php esc_html_e( 'XML sitemap', 'rankbix-seo' ); ?></span>
                </label>
            </div>
            <?php endif; ?>
            <?php if ( self::full() || $sitemap ) : ?>
            <div id="rbs-sitemap-types" class="rbs-wizard-reveal"<?php echo $sitemap ? '' : ' hidden'; ?>>
                <input type="hidden" name="rbs_sitemap_types_sent" value="1">
                <p class="rbs-wizard-help"><?php esc_html_e( 'Include these in the sitemap:', 'rankbix-seo' ); ?></p>
                <div class="rbs-wizard-checks">
                <?php foreach ( RankBixSEO_Indexing::content_post_types() as $pt ) : ?>
                    <label class="rankbix-seo-check-row">
                        <input type="checkbox" name="rbs_sitemap_types[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( ! in_array( $pt->name, $excluded, true ) ); ?>>
                        <?php echo esc_html( $pt->label ); ?>
                    </label>
                <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="rbs-wizard-section">
            <h2 class="rbs-wizard-h2"><?php esc_html_e( 'Keep these out of search results', 'rankbix-seo' ); ?></h2>
            <p class="rbs-wizard-help"><?php esc_html_e( 'These pages repeat content found elsewhere, so most sites hide them.', 'rankbix-seo' ); ?></p>
            <?php
            $rows = [
                'rankbix_seo_noindex_search' => [ __( 'Search results pages', 'rankbix-seo' ), get_option( 'rankbix_seo_noindex_search', 1 ) ],
                'rankbix_seo_noindex_author' => [ __( 'Author archives', 'rankbix-seo' ), get_option( 'rankbix_seo_noindex_author', $archives ) ],
                'rankbix_seo_noindex_date'   => [ __( 'Date archives', 'rankbix-seo' ), get_option( 'rankbix_seo_noindex_date', $archives ) ],
            ];
            foreach ( $rows as $option => [ $label, $value ] ) : ?>
            <label class="rankbix-seo-check-row">
                <input type="hidden" name="<?php echo esc_attr( $option ); ?>" value="0">
                <input type="checkbox" name="<?php echo esc_attr( $option ); ?>" value="1" <?php checked( (bool) $value ); ?>>
                <?php echo esc_html( $label ); ?>
            </label>
            <?php endforeach; ?>
        </div>

        <div class="rbs-wizard-section">
            <h2 class="rbs-wizard-h2"><?php esc_html_e( 'Verify your site', 'rankbix-seo' ); ?></h2>
            <p class="rbs-wizard-help"><?php esc_html_e( 'Paste only the code from the verification tag (the part inside content="..."). Skip this if you verified another way, such as DNS.', 'rankbix-seo' ); ?></p>
            <div class="rankbix-seo-grid-2">
                <div class="rankbix-seo-field">
                    <label for="rbs-verify-google"><?php esc_html_e( 'Google Search Console', 'rankbix-seo' ); ?></label>
                    <input type="text" id="rbs-verify-google" class="rankbix-seo-mono-input" name="rankbix_seo_verify_google" value="<?php echo esc_attr( get_option( 'rankbix_seo_verify_google', '' ) ); ?>">
                </div>
                <div class="rankbix-seo-field">
                    <label for="rbs-verify-bing"><?php esc_html_e( 'Bing Webmaster Tools', 'rankbix-seo' ); ?></label>
                    <input type="text" id="rbs-verify-bing" class="rankbix-seo-mono-input" name="rankbix_seo_verify_bing" value="<?php echo esc_attr( get_option( 'rankbix_seo_verify_bing', '' ) ); ?>">
                </div>
            </div>
        </div>
        <?php
    }

    private static function render_features(): void {
        self::heading(
            __( 'Features', 'rankbix-seo' ),
            __( 'Switch on what you need. Features you leave off add nothing to your site, and you can change them any time on the Features screen.', 'rankbix-seo' )
        );
        $modules = [];
        foreach ( RankBixSEO_Admin::free_modules() as $module ) {
            $modules[ $module[0] ] = $module;
        }
        ?>
        <div class="rbs-wizard-modules">
            <?php foreach ( self::MODULES as $slug ) :
                if ( ! isset( $modules[ $slug ] ) ) continue;
                [ , $default, $label, $desc ] = $modules[ $slug ]; ?>
            <div class="rbs-wizard-switch-row">
                <span>
                    <strong><?php echo esc_html( $label ); ?></strong>
                    <small><?php echo esc_html( $desc ); ?></small>
                </span>
                <label class="rbs-toggle-switch">
                    <input type="hidden" name="rbs_modules[<?php echo esc_attr( $slug ); ?>]" value="0">
                    <input type="checkbox" name="rbs_modules[<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( rankbix_seo_module( $slug, $default ) ); ?>>
                    <span class="rbs-toggle-slider"></span>
                    <span class="screen-reader-text"><?php echo esc_html( $label ); ?></span>
                </label>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="rbs-wizard-section">
            <h2 class="rbs-wizard-h2"><?php esc_html_e( 'AI writing (optional)', 'rankbix-seo' ); ?></h2>
            <p class="rbs-wizard-help"><?php esc_html_e( 'Rank Bix writes titles, descriptions and draft posts with your own key, so you pay the AI provider directly and there are no credits to buy. Gemini and Groq have free tiers.', 'rankbix-seo' ); ?></p>
            <?php
            $providers  = array_diff_key( RankBixSEO_AI_Client::providers(), [ 'custom' => 1 ] );
            $configured = RankBixSEO_AI_Client::configured();
            ?>
            <div class="rankbix-seo-grid-2">
                <div class="rankbix-seo-field">
                    <label for="rbs-ai-provider"><?php esc_html_e( 'Provider', 'rankbix-seo' ); ?></label>
                    <select id="rbs-ai-provider" name="rbs_ai_provider">
                        <?php foreach ( $providers as $slug => $ai ) : ?>
                        <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $configured[0] ?? '', $slug ); ?>><?php echo esc_html( $ai['label'] ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="rankbix-seo-field">
                    <label for="rbs-ai-key"><?php esc_html_e( 'API key', 'rankbix-seo' ); ?></label>
                    <input type="password" id="rbs-ai-key" name="rbs_ai_key" value="" autocomplete="off" placeholder="<?php echo esc_attr( $configured ? __( 'A key is saved. Leave empty to keep it.', 'rankbix-seo' ) : '' ); ?>">
                </div>
            </div>
            <div class="desc"><?php esc_html_e( 'More providers, models and the option to send post content are in Settings, Tools.', 'rankbix-seo' ); ?></div>
        </div>
        <?php
    }

    private static function render_ready(): void {
        $sitemap  = rankbix_seo_module( 'sitemap' );
        $front_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
        $home_ok  = $front_id ? '' !== trim( (string) get_post_meta( $front_id, '_rankbix_seo_title', true ) ) : '' !== trim( (string) get_option( 'rankbix_seo_home_title', '' ) );
        $checks   = [
            [ '' !== (string) get_option( 'rankbix_seo_org_type', '' ), __( 'Site identity for search engines', 'rankbix-seo' ), admin_url( 'admin.php?page=rankbix-seo-settings#social' ) ],
            [ (bool) get_option( 'rankbix_seo_og_default_image' ), __( 'Default social image', 'rankbix-seo' ), self::url( 'site' ) ],
            [ $home_ok, __( 'Homepage title', 'rankbix-seo' ), $front_id ? (string) get_edit_post_link( $front_id ) : self::url( 'site' ) ],
            [ $sitemap, __( 'XML sitemap', 'rankbix-seo' ), self::url( 'search' ) ],
        ];
        $sitemap_url = home_url( '/sitemap_index.xml' );
        self::heading(
            __( 'Your site is set up', 'rankbix-seo' ),
            __( 'Rank Bix is now adding titles, descriptions, schema and social tags to your pages. Here is what is set, and what to do next.', 'rankbix-seo' )
        );
        ?>
        <ul class="rbs-wizard-summary">
            <?php foreach ( $checks as [ $ok, $label, $fix ] ) : ?>
            <li class="<?php echo $ok ? 'is-ok' : 'is-todo'; ?>">
                <span class="rbs-wizard-summary-icon" aria-hidden="true"><?php echo $ok ? '&#10003;' : '&bull;'; ?></span>
                <span><?php echo esc_html( $label ); ?></span>
                <?php if ( $ok ) : ?>
                    <span class="rbs-wizard-summary-state"><?php esc_html_e( 'Done', 'rankbix-seo' ); ?></span>
                <?php else : ?>
                    <a class="rbs-wizard-summary-state" href="<?php echo esc_url( $fix ); ?>"><?php esc_html_e( 'Set it up', 'rankbix-seo' ); ?></a>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>

        <?php if ( $sitemap ) : ?>
        <div class="rbs-wizard-section">
            <h2 class="rbs-wizard-h2"><?php esc_html_e( 'Next: tell Google about your sitemap', 'rankbix-seo' ); ?></h2>
            <p class="rbs-wizard-help"><?php esc_html_e( 'In Google Search Console, open Sitemaps, paste this address and click Submit. Do the same in Bing Webmaster Tools.', 'rankbix-seo' ); ?></p>
            <div class="rbs-wizard-copy">
                <input type="text" readonly value="<?php echo esc_attr( $sitemap_url ); ?>" aria-label="<?php esc_attr_e( 'Sitemap address', 'rankbix-seo' ); ?>">
                <button type="button" class="rankbix-seo-btn" data-rbs-copy="<?php echo esc_attr( $sitemap_url ); ?>"><?php esc_html_e( 'Copy', 'rankbix-seo' ); ?></button>
                <a class="rankbix-seo-btn" href="https://search.google.com/search-console/sitemaps" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Search Console', 'rankbix-seo' ); ?></a>
            </div>
        </div>
        <?php endif; ?>

        <div class="rbs-wizard-foot rbs-wizard-foot--ready">
            <a class="rankbix-seo-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-settings' ) ); ?>"><?php esc_html_e( 'Open Settings', 'rankbix-seo' ); ?></a>
            <?php if ( self::full() ) : ?>
            <a class="rankbix-seo-btn rankbix-seo-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo' ) ); ?>"><?php esc_html_e( 'Go to the dashboard', 'rankbix-seo' ); ?></a>
            <?php endif; ?>
        </div>
        <?php
    }
}
