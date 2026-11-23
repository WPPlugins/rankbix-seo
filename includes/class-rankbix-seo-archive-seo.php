<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SEO title, meta description and noindex for one category, tag or custom taxonomy term, and for one
 * author archive. Stored in term meta and user meta with the same keys as posts.
 *
 * The fields sit on the term edit screen and, for administrators, on the user profile. Empty fields keep
 * the archive templates from Settings, exactly as before.
 *
 * Page views: a flag (rankbix_seo_archive_seo) records whether any term or author has its own values, so
 * sites that never use them read no term or user meta at all.
 */
final class RankBixSEO_Archive_SEO {

    const TITLE   = '_rankbix_seo_title';
    const DESC    = '_rankbix_seo_description';
    const NOINDEX = '_rankbix_seo_noindex';
    const FLAG    = 'rankbix_seo_archive_seo';
    const NONCE   = 'rankbix_seo_archive_seo';

    public static function init(): void {
        if ( rankbix_seo_is_page_view() ) return; // the getters below are all a page view needs
        add_action( 'admin_init', [ __CLASS__, 'register_term_fields' ] );
        add_action( 'show_user_profile', [ __CLASS__, 'render_user_fields' ] );
        add_action( 'edit_user_profile', [ __CLASS__, 'render_user_fields' ] );
        add_action( 'personal_options_update', [ __CLASS__, 'save_user' ] );
        add_action( 'edit_user_profile_update', [ __CLASS__, 'save_user' ] );
    }

    /* ---------------------------------------------------------------
     * Reading (front end)
     * ------------------------------------------------------------- */

    /** Whether any term ('terms') or author ('users') has its own values yet. */
    private static function used( string $kind ): bool {
        return ! empty( ( (array) get_option( self::FLAG, [] ) )[ $kind ] );
    }

    /** The term's own SEO title, or '' to use the taxonomy template. */
    public static function term_title( WP_Term $term ): string {
        return self::used( 'terms' ) ? trim( (string) get_term_meta( $term->term_id, self::TITLE, true ) ) : '';
    }

    public static function term_description( WP_Term $term ): string {
        return self::used( 'terms' ) ? trim( (string) get_term_meta( $term->term_id, self::DESC, true ) ) : '';
    }

    /** Noindex ticked on this term (the whole taxonomy can also be noindexed in Settings). */
    public static function term_noindex( WP_Term $term ): bool {
        return self::used( 'terms' ) && '1' === (string) get_term_meta( $term->term_id, self::NOINDEX, true );
    }

    public static function author_title( WP_User $user ): string {
        return self::used( 'users' ) ? trim( (string) get_user_meta( $user->ID, self::TITLE, true ) ) : '';
    }

    public static function author_description( WP_User $user ): string {
        return self::used( 'users' ) ? trim( (string) get_user_meta( $user->ID, self::DESC, true ) ) : '';
    }

    public static function author_noindex( WP_User $user ): bool {
        return self::used( 'users' ) && '1' === (string) get_user_meta( $user->ID, self::NOINDEX, true );
    }

    /** IDs of the terms of a taxonomy noindexed on their own, in one query (none until any term has values). */
    public static function noindexed_term_ids( string $taxonomy ): array {
        if ( ! self::used( 'terms' ) ) return [];
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- used while building a cached sitemap
        return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
            "SELECT tm.term_id FROM {$wpdb->termmeta} tm JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
             WHERE tm.meta_key = %s AND tm.meta_value = '1' AND tt.taxonomy = %s",
            self::NOINDEX,
            $taxonomy
        ) ) );
    }

    /** Remember that terms or authors now have their own values (one small autoloaded option). */
    public static function mark_used( string $kind ): void {
        $flag = (array) get_option( self::FLAG, [] );
        if ( ! empty( $flag[ $kind ] ) ) return;
        $flag[ $kind ] = 1;
        update_option( self::FLAG, $flag, true );
    }

    /* ---------------------------------------------------------------
     * Term edit screen
     * ------------------------------------------------------------- */

    /** Taxonomies that have archive pages: public ones with an admin screen. */
    private static function taxonomies(): array {
        $taxes = get_taxonomies( [ 'public' => true, 'show_ui' => true ], 'names' );
        unset( $taxes['post_format'] );
        /**
         * Filter the taxonomies whose terms get SEO title, description and noindex fields.
         *
         * @param string[] $taxes Taxonomy names.
         */
        return array_values( (array) apply_filters( 'rankbix_seo_archive_seo_taxonomies', array_values( $taxes ) ) );
    }

    public static function register_term_fields(): void {
        foreach ( self::taxonomies() as $tax ) {
            add_action( "{$tax}_edit_form_fields", [ __CLASS__, 'render_term_fields' ], 20, 2 );
            add_action( "edited_{$tax}", [ __CLASS__, 'save_term' ], 10, 1 );
        }
    }

    public static function render_term_fields( WP_Term $term, string $taxonomy ): void {
        $title   = (string) get_term_meta( $term->term_id, self::TITLE, true );
        $desc    = (string) get_term_meta( $term->term_id, self::DESC, true );
        $noindex = '1' === (string) get_term_meta( $term->term_id, self::NOINDEX, true );
        $tpl     = (string) get_option( 'rankbix_seo_tpl_taxonomy', '' );
        $sep     = RankBixSEO_Meta::separator();
        $auto    = '' !== $tpl ? str_replace( [ '%term_title%', '%archive_title%', '%title%', '%sep%', '%site_name%', '%sitename%' ], [ $term->name, $term->name, $term->name, $sep, get_bloginfo( 'name' ), get_bloginfo( 'name' ) ], $tpl ) : $term->name . ' ' . $sep . ' ' . get_bloginfo( 'name' );
        $auto    = trim( (string) preg_replace( '/\s{2,}/', ' ', (string) preg_replace( RankBixSEO_Meta::LEFTOVER_VAR, '', $auto ) ) );
        $tax_off = RankBixSEO_Indexing::taxonomy_noindex( $taxonomy );
        wp_nonce_field( self::NONCE, 'rankbix_seo_archive_nonce' );
        ?>
        <tr class="form-field rankbix-seo-term-heading">
            <th scope="row" colspan="2"><h2><?php esc_html_e( 'Rank Bix SEO', 'rankbix-seo' ); ?></h2></th>
        </tr>
        <tr class="form-field">
            <th scope="row"><label for="rankbix_seo_term_title"><?php esc_html_e( 'SEO title', 'rankbix-seo' ); ?></label></th>
            <td>
                <input type="text" id="rankbix_seo_term_title" name="rankbix_seo_term_title" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php echo esc_attr( $auto ); ?>" maxlength="200">
                <p class="description"><?php esc_html_e( 'Leave empty to use the taxonomy title template from Settings. The same variables as in that template work here.', 'rankbix-seo' ); ?></p>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row"><label for="rankbix_seo_term_desc"><?php esc_html_e( 'Meta description', 'rankbix-seo' ); ?></label></th>
            <td>
                <textarea id="rankbix_seo_term_desc" name="rankbix_seo_term_desc" rows="3" maxlength="320" placeholder="<?php echo esc_attr( wp_strip_all_tags( (string) $term->description ) ); ?>"><?php echo esc_textarea( $desc ); ?></textarea>
                <p class="description"><?php esc_html_e( 'Aim for 120 to 160 characters. Leave empty to use the description above.', 'rankbix-seo' ); ?></p>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row"><?php esc_html_e( 'Search engines', 'rankbix-seo' ); ?></th>
            <td>
                <?php if ( $tax_off && $noindex ) : ?><input type="hidden" name="rankbix_seo_term_noindex" value="1"><?php endif; // a disabled box is not sent: keep the term's own choice ?>
                <label><input type="checkbox" name="rankbix_seo_term_noindex" value="1" <?php checked( $noindex || $tax_off ); ?> <?php disabled( $tax_off ); ?>> <?php esc_html_e( 'Hide this archive from search results (noindex)', 'rankbix-seo' ); ?></label>
                <p class="description">
                    <?php
                    echo $tax_off
                        ? esc_html__( 'Every archive of this taxonomy is hidden in Settings > Robots & Indexing.', 'rankbix-seo' )
                        : esc_html__( 'Also leaves it out of the XML and HTML sitemaps. Links on the page are still followed.', 'rankbix-seo' );
                    ?>
                </p>
            </td>
        </tr>
        <?php
    }

    public static function save_term( $term_id ): void {
        $term_id = (int) $term_id;
        if ( ! isset( $_POST['rankbix_seo_archive_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rankbix_seo_archive_nonce'] ) ), self::NONCE ) ) return;
        if ( ! current_user_can( 'edit_term', $term_id ) ) return;
        $values = [
            self::TITLE   => RankBixSEO_Meta::clean_text( wp_unslash( $_POST['rankbix_seo_term_title'] ?? '' ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by clean_text(), which keeps %category% and %cf_name%
            self::DESC    => RankBixSEO_Meta::clean_text( wp_unslash( $_POST['rankbix_seo_term_desc'] ?? '' ), true ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by clean_text()
            self::NOINDEX => isset( $_POST['rankbix_seo_term_noindex'] ) ? '1' : '',
        ];
        foreach ( $values as $key => $value ) {
            // Empty means "use the default": no row is kept.
            if ( '' === $value ) delete_term_meta( $term_id, $key );
            else update_term_meta( $term_id, $key, $value );
        }
        if ( array_filter( $values ) ) self::mark_used( 'terms' );
    }

    /* ---------------------------------------------------------------
     * User profile (author archive)
     * ------------------------------------------------------------- */

    public static function render_user_fields( WP_User $user ): void {
        if ( ! current_user_can( 'edit_users' ) ) return; // author archives are a site-wide SEO setting
        $title   = (string) get_user_meta( $user->ID, self::TITLE, true );
        $desc    = (string) get_user_meta( $user->ID, self::DESC, true );
        $noindex = '1' === (string) get_user_meta( $user->ID, self::NOINDEX, true );
        $all_off = (bool) get_option( 'rankbix_seo_noindex_author', get_option( 'rankbix_seo_noindex_archives', 1 ) );
        wp_nonce_field( self::NONCE, 'rankbix_seo_archive_nonce' );
        ?>
        <h2><?php esc_html_e( 'Rank Bix SEO: author archive', 'rankbix-seo' ); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="rankbix_seo_user_title"><?php esc_html_e( 'SEO title', 'rankbix-seo' ); ?></label></th>
                <td>
                    <input type="text" class="regular-text" id="rankbix_seo_user_title" name="rankbix_seo_user_title" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php echo esc_attr( $user->display_name . ' ' . get_option( 'rankbix_seo_separator', '–' ) . ' ' . get_bloginfo( 'name' ) ); ?>" maxlength="200">
                    <p class="description"><?php esc_html_e( 'The title of this author\'s archive page. Leave empty for the default.', 'rankbix-seo' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="rankbix_seo_user_desc"><?php esc_html_e( 'Meta description', 'rankbix-seo' ); ?></label></th>
                <td>
                    <textarea class="large-text" id="rankbix_seo_user_desc" name="rankbix_seo_user_desc" rows="3" maxlength="320" placeholder="<?php echo esc_attr( wp_strip_all_tags( (string) $user->description ) ); ?>"><?php echo esc_textarea( $desc ); ?></textarea>
                    <p class="description"><?php esc_html_e( 'Leave empty to use the biographical info.', 'rankbix-seo' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Search engines', 'rankbix-seo' ); ?></th>
                <td>
                    <?php if ( $all_off && $noindex ) : ?><input type="hidden" name="rankbix_seo_user_noindex" value="1"><?php endif; // a disabled box is not sent: keep the author's own choice ?>
                    <label><input type="checkbox" name="rankbix_seo_user_noindex" value="1" <?php checked( $noindex || $all_off ); ?> <?php disabled( $all_off ); ?>> <?php esc_html_e( 'Hide this author archive from search results (noindex)', 'rankbix-seo' ); ?></label>
                    <?php if ( $all_off ) : ?>
                        <p class="description"><?php esc_html_e( 'All author archives are hidden in Settings > Robots & Indexing.', 'rankbix-seo' ); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
        <?php
    }

    public static function save_user( $user_id ): void {
        $user_id = (int) $user_id;
        if ( ! isset( $_POST['rankbix_seo_archive_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rankbix_seo_archive_nonce'] ) ), self::NONCE ) ) return;
        if ( ! current_user_can( 'edit_users' ) || ! current_user_can( 'edit_user', $user_id ) ) return;
        $values = [
            self::TITLE   => RankBixSEO_Meta::clean_text( wp_unslash( $_POST['rankbix_seo_user_title'] ?? '' ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by clean_text()
            self::DESC    => RankBixSEO_Meta::clean_text( wp_unslash( $_POST['rankbix_seo_user_desc'] ?? '' ), true ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by clean_text()
            self::NOINDEX => isset( $_POST['rankbix_seo_user_noindex'] ) ? '1' : '',
        ];
        foreach ( $values as $key => $value ) {
            if ( '' === $value ) delete_user_meta( $user_id, $key );
            else update_user_meta( $user_id, $key, $value );
        }
        if ( array_filter( $values ) ) self::mark_used( 'users' );
    }
}
