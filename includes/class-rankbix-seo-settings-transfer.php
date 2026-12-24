<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Settings > Tools > Export and import settings.
 *
 * Exports every Rank Bix setting to one JSON file and imports it on another site. Secrets (API and
 * licence keys), site-specific values (media IDs, the llms.txt URL) and internal state (scan results,
 * caches, version flags) are never exported or imported. Admin only; nothing runs on the front end.
 */
final class RankBixSEO_Settings_Transfer {

    const NONCE  = 'rankbix_seo_settings_transfer';
    const FORMAT = 'rankbix-seo-settings';

    /** True while an import saves settings (sanitizers that keep the saved value when a form field is missing use it). */
    private static $importing = false;

    public static function importing(): bool {
        return self::$importing;
    }

    public static function init(): void {
        add_action( 'admin_post_rankbix_seo_export_settings', [ __CLASS__, 'export' ] );
        add_action( 'admin_post_rankbix_seo_import_settings', [ __CLASS__, 'import' ] );
        add_action( 'rankbix_seo_page_notices',               [ __CLASS__, 'notice' ] );
    }

    /** True for a Rank Bix setting that may be moved between sites. */
    public static function transferable( string $name ): bool {
        if ( ! preg_match( '/^rankbix_(seo|pro)_[a-z0-9_-]+$/', $name ) ) return false;
        $skip = '/(_key$|license|token|secret|password|oauth|^rankbix_pro_gsc_|_results$|_history$|_snapshot$|_last$|_last_checked$'
              . '|_ready$|_version$|_db$|_db_v\d+$|_v\d*$|missing_options|onboarding|setup_|tour_|pa_last|_scan|_queue|_cache|_detected$)/'; // _detected: this site's cookie scan
        $skip_names = [
            'rankbix_seo_og_default_image',    // media ID, different on every site
            'rankbix_seo_org_logo',            // media ID
            'rankbix_seo_llmstxt_url',         // this site's address
            'rankbix_seo_delete_on_uninstall', // a destructive choice each site makes for itself
            'rankbix_seo_custom_ai_url',       // may point at a local AI server
        ];
        $ok = ! preg_match( $skip, $name ) && ! in_array( $name, $skip_names, true );
        /**
         * Filter whether one Rank Bix option is included in a settings export or import.
         *
         * @param bool   $ok   True to include it.
         * @param string $name Option name.
         */
        return (bool) apply_filters( 'rankbix_seo_settings_transferable', $ok, $name );
    }

    public static function export_url(): string {
        return wp_nonce_url( admin_url( 'admin-post.php?action=rankbix_seo_export_settings' ), self::NONCE );
    }

    public static function export(): void {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You do not have permission to export settings.', 'rankbix-seo' ), 403 );
        check_admin_referer( self::NONCE );

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one admin request, needs every option name
        $names = (array) $wpdb->get_col( $wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s ORDER BY option_name",
            $wpdb->esc_like( 'rankbix_seo_' ) . '%',
            $wpdb->esc_like( 'rankbix_pro_' ) . '%'
        ) );

        $options = [];
        foreach ( $names as $name ) {
            if ( self::transferable( $name ) ) $options[ $name ] = get_option( $name );
        }

        $data = [
            'format'   => self::FORMAT,
            'version'  => RANKBIX_SEO_VERSION,
            'pro'      => class_exists( 'RankBixPro_Loader' ),
            'site'     => home_url( '/' ),
            'exported' => gmdate( 'c' ),
            'options'  => $options,
        ];

        $host = sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="rankbix-seo-settings-' . $host . '-' . gmdate( 'Y-m-d' ) . '.json"' );
        echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download
        exit;
    }

    public static function import(): void {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You do not have permission to import settings.', 'rankbix-seo' ), 403 );
        check_admin_referer( self::NONCE );

        $back = admin_url( 'admin.php?page=rankbix-seo-settings#tools' );
        $file = $_FILES['rankbix_seo_settings_file'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked below, only read as JSON
        if ( ! is_array( $file ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
            self::done( $back, 'nofile' );
        }
        if ( (int) $file['size'] > 2 * MB_IN_BYTES ) self::done( $back, 'invalid' );

        $data = json_decode( (string) file_get_contents( (string) $file['tmp_name'] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded temp file
        if ( ! is_array( $data ) || ( $data['format'] ?? '' ) !== self::FORMAT || ! is_array( $data['options'] ?? null ) ) {
            self::done( $back, 'invalid' );
        }

        [ $imported, $skipped ] = self::apply( $data );

        // Modules may have been switched on: rebuild rewrite rules and cached values on the next admin page.
        delete_option( 'rankbix_seo_version' );
        delete_transient( 'rankbix_seo_og_default_img' );
        delete_transient( 'rankbix_seo_redirect_count' );

        self::done( $back, 'ok', $imported, $skipped );
    }

    /**
     * Save the settings from an export file's data. Separate from the upload handler so it can be tested.
     *
     * @return array{0:int,1:int,2:string[]} Imported, skipped, settings that mention the other site.
     */
    public static function apply( array $data ): array {
        // Header and footer code runs on every page, so only users who may post raw HTML can import it.
        $raw_html   = current_user_can( 'unfiltered_html' );
        $imported   = 0;
        $skipped    = 0;
        $registered = get_registered_settings();
        $other_site = untrailingslashit( (string) ( $data['site'] ?? '' ) );
        $here       = untrailingslashit( home_url( '/' ) );
        $mentions   = [];
        self::$importing = true;
        foreach ( $data['options'] as $name => $value ) {
            $name = (string) $name;
            $code = 0 === strpos( $name, 'rankbix_seo_hf_' );
            if ( ! self::transferable( $name ) || ( ! $raw_html && $code ) || is_object( $value ) ) {
                $skipped++;
                continue;
            }
            // A list where this site stores text (or the other way round) is a damaged or edited file.
            $current = get_option( $name, null );
            if ( null !== $current && is_array( $current ) !== is_array( $value ) ) {
                $skipped++;
                continue;
            }
            // Settings saved by their own screens have no registered sanitizer, so update_option() would store the
            // file's values unchecked: clean them like those screens do (text only, "%" kept). Code is left alone.
            if ( ! isset( $registered[ $name ] ) && ! $code ) $value = self::clean_value( $value );
            /**
             * Check or change one imported setting before it is saved. Return null to skip it.
             *
             * @param mixed  $value The value from the file.
             * @param string $name  Option name.
             */
            $value = apply_filters( 'rankbix_seo_settings_import_value', $value, $name );
            if ( null === $value ) {
                $skipped++;
                continue;
            }
            // update_option() runs each registered setting's own sanitize callback, the same as saving the form.
            update_option( $name, $value );
            $imported++;
            if ( '' !== $other_site && $other_site !== $here && false !== strpos( (string) wp_json_encode( $value ), str_replace( '/', '\\/', $other_site ) ) ) {
                $mentions[] = $name;
            }
        }
        self::$importing = false;
        // Links to the other site (a privacy policy page, a logo) are kept as they are; name them so they can be checked.
        set_transient( 'rankbix_seo_import_mentions_' . get_current_user_id(), $mentions, HOUR_IN_SECONDS );
        return [ $imported, $skipped, $mentions ];

    }

    /**
     * Plain text for every string in a setting (tags removed, "%" variables kept); numbers and booleans as they are.
     *
     * @param mixed $value
     * @return mixed
     */
    private static function clean_value( $value ) {
        if ( is_array( $value ) ) {
            $out = [];
            foreach ( $value as $k => $v ) $out[ is_int( $k ) ? $k : sanitize_text_field( (string) $k ) ] = self::clean_value( $v );
            return $out;
        }
        return is_string( $value ) ? RankBixSEO_Meta::clean_text( $value, true ) : ( is_scalar( $value ) || null === $value ? $value : '' );
    }

    private static function done( string $url, string $result, int $imported = 0, int $skipped = 0 ): void {
        wp_safe_redirect( add_query_arg( [
            'rbs_import' => $result,
            'rbs_n'      => $imported,
            'rbs_s'      => $skipped,
        ], $url ) );
        exit;
    }

    public static function notice( string $page ): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only result message after a nonce-checked import
        if ( 'rankbix-seo-settings' !== $page || ! isset( $_GET['rbs_import'] ) ) return;
        $result   = sanitize_key( wp_unslash( $_GET['rbs_import'] ) );
        $imported = absint( $_GET['rbs_n'] ?? 0 );
        $skipped  = absint( $_GET['rbs_s'] ?? 0 );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( 'ok' === $result ) {
            /* translators: %d: number of settings imported */
            $msg = sprintf( _n( 'Imported %d setting.', 'Imported %d settings.', $imported, 'rankbix-seo' ), $imported );
            if ( $skipped ) {
                /* translators: %d: number of settings skipped */
                $msg .= ' ' . sprintf( _n( '%d setting was skipped because it cannot be moved between sites.', '%d settings were skipped because they cannot be moved between sites.', $skipped, 'rankbix-seo' ), $skipped );
            }
            $class    = 'notice-success';
            $mentions = (array) get_transient( 'rankbix_seo_import_mentions_' . get_current_user_id() );
            if ( $mentions ) {
                /* translators: %s: list of setting names */
                $msg .= ' ' . sprintf( __( 'These settings link to the site they came from, so check them: %s.', 'rankbix-seo' ), implode( ', ', array_map( 'sanitize_key', $mentions ) ) );
            }
        } elseif ( 'nofile' === $result ) {
            $msg   = __( 'Choose a settings file to import.', 'rankbix-seo' );
            $class = 'notice-error';
        } else {
            $msg   = __( 'That file is not a Rank Bix settings export. Export the settings again from the other site and import that file.', 'rankbix-seo' );
            $class = 'notice-error';
        }
        echo '<div class="notice ' . esc_attr( $class ) . ' inline"><p>' . esc_html( $msg ) . '</p></div>';
    }

    /** The card in Settings > Tools. It sits inside the settings form, so the upload uses its own form by id. */
    public static function render_card(): void {
        ?>
        <div class="rankbix-seo-card">
            <h3><?php esc_html_e( 'Export and Import Settings', 'rankbix-seo' ); ?></h3>
            <p class="rankbix-seo-note"><?php esc_html_e( 'Copy your Rank Bix settings to another site, or keep a backup before big changes. API keys, licence keys, logo and image choices and scan results are never included.', 'rankbix-seo' ); ?></p>
            <div class="rankbix-seo-grid-2">
                <div class="rankbix-seo-field">
                    <label class="rankbix-seo-field-label-strong"><?php esc_html_e( 'Export', 'rankbix-seo' ); ?></label>
                    <div class="desc rankbix-seo-mb-8"><?php esc_html_e( 'Downloads one .json file with all your settings.', 'rankbix-seo' ); ?></div>
                    <a class="rankbix-seo-btn" href="<?php echo esc_url( self::export_url() ); ?>"><?php esc_html_e( 'Download settings file', 'rankbix-seo' ); ?></a>
                </div>
                <div class="rankbix-seo-field">
                    <label class="rankbix-seo-field-label-strong" for="rbs-settings-file"><?php esc_html_e( 'Import', 'rankbix-seo' ); ?></label>
                    <div class="desc rankbix-seo-mb-8"><?php esc_html_e( 'Replaces the settings found in the file. Settings not in the file stay as they are. Export this site first if you may want to go back.', 'rankbix-seo' ); ?></div>
                    <input type="file" id="rbs-settings-file" name="rankbix_seo_settings_file" accept=".json,application/json" form="rbs-settings-import">
                    <button type="submit" class="rankbix-seo-btn" form="rbs-settings-import"><?php esc_html_e( 'Import settings', 'rankbix-seo' ); ?></button>
                </div>
            </div>
        </div>
        <?php
    }

    /** The upload form itself, printed after the settings form because forms cannot be nested. */
    public static function render_form(): void {
        ?>
        <form id="rbs-settings-import" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
            <input type="hidden" name="action" value="rankbix_seo_import_settings">
            <?php wp_nonce_field( self::NONCE ); ?>
        </form>
        <?php
    }
}
