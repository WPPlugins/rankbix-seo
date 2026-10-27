<?php
/**
 * Site-wide image alt-text audit.
 *
 * Shows every image in the media library that is missing its alt text, with
 * inline editing, per-image auto-suggestion, and a one-click batch auto-fill.
 *
 * @package RankBixSEO
 */

defined( 'ABSPATH' ) || exit;

class RankBixSEO_ImageAudit {

    private const PER_PAGE = 40;
    private const NONCE    = 'rankbix_seo_image_audit';

    public function __construct() {
        add_action( 'admin_menu',             [ $this, 'add_menu' ], 20 );
        add_action( 'admin_enqueue_scripts',  [ $this, 'enqueue' ] );
        add_action( 'wp_ajax_rankbix_seo_save_image_alt',       [ $this, 'ajax_save' ] );
        add_action( 'wp_ajax_rankbix_seo_suggest_image_alt',    [ $this, 'ajax_suggest' ] );
        add_action( 'wp_ajax_rankbix_seo_bulk_fill_image_alts', [ $this, 'ajax_bulk_fill' ] );
    }

    public function enqueue( string $hook ): void {
        if ( 'rank-bix-seo_page_rankbix-seo-image-audit' !== $hook ) return;

        wp_enqueue_style( 'rankbix-seo-admin',       RANKBIX_SEO_URL . 'assets/css/admin.css',        [], RANKBIX_SEO_VERSION );
        wp_enqueue_style( 'rankbix-seo-image-audit', RANKBIX_SEO_URL . 'assets/css/image-audit.css',  [ 'rankbix-seo-admin' ], RANKBIX_SEO_VERSION );
    }

    public function add_menu(): void {
        add_submenu_page(
            'rankbix-seo',
            __( 'Image SEO', 'rankbix-seo' ),
            __( 'Image SEO', 'rankbix-seo' ),
            'manage_options',
            'rankbix-seo-image-audit',
            [ $this, 'render_page' ]
        );
    }

    /* ------------------------------------------------------------------
     * AJAX handlers
     * ------------------------------------------------------------------ */

    public function ajax_save(): void {
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( ! current_user_can( 'upload_files' ) ) wp_send_json_error( 'Unauthorized' );

        $id  = absint( $_POST['id'] ?? 0 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Integer; no backslashes possible.
        $alt = sanitize_text_field( wp_unslash( $_POST['alt'] ?? '' ) );

        if ( ! $id || ! wp_attachment_is_image( $id ) ) {
            wp_send_json_error( 'Invalid attachment.' );
        }
        if ( ! current_user_can( 'edit_post', $id ) ) wp_send_json_error( 'Unauthorized', 403 );

        update_post_meta( $id, '_wp_attachment_image_alt', $alt );
        wp_send_json_success( [ 'alt' => $alt ] );
    }

    public function ajax_suggest(): void {
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( ! current_user_can( 'upload_files' ) ) wp_send_json_error( 'Unauthorized' );

        $id = absint( $_POST['id'] ?? 0 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Integer; no backslashes possible.
        if ( ! $id ) wp_send_json_error( 'Invalid' );
        if ( ! current_user_can( 'edit_post', $id ) ) wp_send_json_error( 'Unauthorized', 403 );

        wp_send_json_success( [ 'alt' => $this->generate_alt( $id ) ] );
    }

    public function ajax_bulk_fill(): void {
        check_ajax_referer( self::NONCE, 'nonce' );
        // Writes to every image in the library: the same capability as the Image SEO screen.
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized', 403 );

        $offset     = absint( $_POST['offset'] ?? 0 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Integer; no backslashes possible.
        $batch_size = (int) apply_filters( 'rankbix_seo_image_audit_bulk_batch_size', 30 );
        @set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged -- Bulk AJAX handler; best-effort time limit extension, safe to fail silently.

        $query = new WP_Query( [
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => 'image',
            'posts_per_page' => $batch_size,
            'offset'         => $offset,
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'meta_query'     => $this->missing_alt_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        ] );

        $filled = 0;
        foreach ( $query->posts as $att ) {
            if ( ! current_user_can( 'edit_post', $att->ID ) ) continue;
            $alt = $this->generate_alt( $att->ID );
            if ( $alt ) {
                update_post_meta( $att->ID, '_wp_attachment_image_alt', $alt );
                $filled++;
            }
        }

        // Filled images leave the "missing alt" set, so only the ones left unfilled are skipped next time.
        // Moving on by the whole batch would jump over images that still need alt text.
        $next_offset   = $offset + ( $query->post_count - $filled );
        $all_remaining = $query->post_count === $batch_size; // might be more

        wp_send_json_success( [
            'filled'      => $filled,
            'next_offset' => $next_offset,
            'done'        => ! $all_remaining,
        ] );
    }

    /* ------------------------------------------------------------------
     * Page render
     * ------------------------------------------------------------------ */

    public function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only navigation; no state change.
        $active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'audit';
        $filter     = isset( $_GET['alt_filter'] ) ? sanitize_key( wp_unslash( $_GET['alt_filter'] ) ) : 'missing';
        $paged      = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Integer; no backslashes possible.
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $per_page = self::PER_PAGE;

        // ---- Stats (fast direct query) ----
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- COUNT queries on a live audit page; caching would show stale progress.
        $total_images = (int) $wpdb->get_var( "
            SELECT COUNT(ID) FROM {$wpdb->posts}
            WHERE post_type = 'attachment'
              AND post_mime_type LIKE 'image/%'
              AND post_status = 'inherit'
        " );

        $missing_count = (int) $wpdb->get_var( "
            SELECT COUNT(p.ID)
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} m
                ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt'
            WHERE p.post_type = 'attachment'
              AND p.post_mime_type LIKE 'image/%'
              AND p.post_status = 'inherit'
              AND ( m.meta_value IS NULL OR m.meta_value = '' )
        " );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        $has_alt_count = $total_images - $missing_count;
        $pct           = $total_images > 0 ? round( ( $has_alt_count / $total_images ) * 100 ) : 100;

        // ---- Main query ----
        $query_args = [
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => 'image',
            'posts_per_page' => $per_page,
            'paged'          => $paged,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ];

        if ( $filter === 'missing' ) {
            $query_args['meta_query'] = $this->missing_alt_meta_query(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        } elseif ( $filter === 'has_alt' ) {
            $query_args['meta_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                [ 'key' => '_wp_attachment_image_alt', 'value' => '', 'compare' => '!=' ],
            ];
        }

        $query       = new WP_Query( $query_args );
        $attachments = $query->posts;
        $total_found = $query->found_posts;
        $total_pages = (int) ceil( $total_found / $per_page );

        // Preload parent post titles in one query.
        $parent_ids = array_filter( array_unique( array_column( $attachments, 'post_parent' ) ) );
        if ( $parent_ids ) {
            _prime_post_caches( $parent_ids, false, false );
        }

        $filter_base   = admin_url( 'admin.php?page=rankbix-seo-image-audit&alt_filter=' . $filter );
        $nonce         = wp_create_nonce( self::NONCE );
        $missing_color = $missing_count > 0 ? '#c0392b' : '#27ae60';
        $done_color    = $pct >= 80 ? '#27ae60' : ( $pct >= 50 ? '#e67e22' : '#c0392b' );

        RankBixSEO_Admin::header( 'rankbix-seo-image-audit', __( 'Image SEO', 'rankbix-seo' ), __( 'Audit and fix missing alt attributes across your media library.', 'rankbix-seo' ) );

        // Tab bar  -  only rendered when pro registers extra tabs via filter.
        $extra_tabs = (array) apply_filters( 'rankbix_image_seo_tabs', [] );
        if ( ! empty( $extra_tabs ) ) {
            echo '<div class="rankbix-seo-tabs">';
            printf(
                '<a href="%s" class="rankbix-seo-tab%s">%s</a>',
                esc_url( admin_url( 'admin.php?page=rankbix-seo-image-audit' ) ),
                $active_tab === 'audit' ? ' active' : '',
                esc_html__( 'Alt Audit', 'rankbix-seo' )
            );
            foreach ( $extra_tabs as $key => $label ) {
                printf(
                    '<a href="%s" class="rankbix-seo-tab%s">%s</a>',
                    esc_url( admin_url( 'admin.php?page=rankbix-seo-image-audit&tab=' . $key ) ),
                    $active_tab === $key ? ' active' : '',
                    esc_html( $label )
                );
            }
            echo '</div>';
        }

        // Non-audit tab: delegate to pro and exit.
        if ( $active_tab !== 'audit' ) {
            do_action( 'rankbix_image_seo_tab_panel', $active_tab );
            RankBixSEO_Admin::footer();
            return;
        }
        ?>

        <!-- Stats -->
        <div class="rbx-ia-stats" style="--rbx-ia-missing-color:<?php echo esc_attr( $missing_color ); ?>;--rbx-ia-done-color:<?php echo esc_attr( $done_color ); ?>">
            <div class="rbx-ia-stat rbx-ia-stat--total">
                <div class="rbx-ia-stat-val"><?php echo esc_html( number_format_i18n( $total_images ) ); ?></div>
                <div class="rbx-ia-stat-lbl"><?php esc_html_e( 'Total Images', 'rankbix-seo' ); ?></div>
            </div>
            <div class="rbx-ia-stat rbx-ia-stat--missing">
                <div class="rbx-ia-stat-val"><?php echo esc_html( number_format_i18n( $missing_count ) ); ?></div>
                <div class="rbx-ia-stat-lbl"><?php esc_html_e( 'Missing Alt Text', 'rankbix-seo' ); ?></div>
            </div>
            <div class="rbx-ia-stat rbx-ia-stat--done">
                <div class="rbx-ia-stat-val"><?php echo esc_html( $pct ); ?>%</div>
                <div class="rbx-ia-stat-lbl"><?php esc_html_e( 'Have Alt Text', 'rankbix-seo' ); ?></div>
                <div class="rbx-ia-progress-bar">
                    <div class="rbx-ia-progress-fill" style="width:<?php echo esc_attr( (string) $pct ); ?>%"></div>
                </div>
            </div>
        </div>

        <?php do_action( 'rankbix_seo_image_audit_settings' ); ?>

        <!-- Toolbar -->
        <div class="rankbix-seo-card" style="padding:14px 18px;">
            <div class="rbx-ia-toolbar">
                <div class="rbx-ia-filters">
                    <?php
                    $tabs = [
                        'missing' => sprintf(
                            /* translators: %d: count */
                            __( 'Missing Alt (%d)', 'rankbix-seo' ), $missing_count ),
                        'all'     => __( 'All Images', 'rankbix-seo' ),
                        'has_alt' => sprintf(
                            /* translators: %d: count */
                            __( 'Has Alt (%d)', 'rankbix-seo' ), $has_alt_count ),
                    ];
                    foreach ( $tabs as $key => $label ) :
                        $href = admin_url( 'admin.php?page=rankbix-seo-image-audit&alt_filter=' . $key );
                        ?>
                        <a class="rankbix-seo-cpt-btn<?php echo $filter === $key ? ' active' : ''; ?>" href="<?php echo esc_url( $href ); ?>">
                            <?php echo esc_html( $label ); ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <?php if ( $missing_count > 0 ) : ?>
                <div class="rbx-ia-bulk-wrap">
                    <button id="rbx-bulk-fill" class="button button-secondary" data-nonce="<?php echo esc_attr( $nonce ); ?>">
                        <?php esc_html_e( 'Auto-fill All Missing', 'rankbix-seo' ); ?>
                    </button>
                    <span id="rbx-bulk-status" class="rbx-ia-bulk-status" style="display:none"></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Table -->
        <?php if ( empty( $attachments ) ) : ?>
            <div class="rankbix-seo-card" style="text-align:center;padding:40px 20px;color:#888;">
                <?php if ( $filter === 'missing' ) : ?>
                    <?php
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo wp_kses_post( RankBixSEO_Icons::get( 'check', 'rbx-ia-empty-icon', 48 ) );
                    ?>
                    <p style="font-size:16px;font-weight:600;margin:.75em 0 .25em;color:#27ae60">
                        <?php esc_html_e( 'All images have alt text!', 'rankbix-seo' ); ?>
                    </p>
                    <p style="margin:0"><?php esc_html_e( 'Great job! Your media library is fully optimised.', 'rankbix-seo' ); ?></p>
                <?php else : ?>
                    <p><?php esc_html_e( 'No images found.', 'rankbix-seo' ); ?></p>
                <?php endif; ?>
            </div>
        <?php else : ?>

        <div class="rankbix-seo-card" style="padding:0;overflow:hidden;">
        <div class="rankbix-seo-table-wrapper">
        <table class="rankbix-seo-bulk-table rbx-ia-table" id="rbx-ia-table">
            <thead>
                <tr>
                    <th class="rbx-ia-th-thumb"><?php esc_html_e( 'Image', 'rankbix-seo' ); ?></th>
                    <th><?php esc_html_e( 'File', 'rankbix-seo' ); ?></th>
                    <th class="rbx-ia-th-parent"><?php esc_html_e( 'Used in', 'rankbix-seo' ); ?></th>
                    <th><?php esc_html_e( 'Alt Text', 'rankbix-seo' ); ?></th>
                    <th class="rbx-ia-th-actions"><?php esc_html_e( 'Actions', 'rankbix-seo' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $attachments as $att ) :
                $alt        = (string) get_post_meta( $att->ID, '_wp_attachment_image_alt', true );
                $parent     = $att->post_parent ? get_post( $att->post_parent ) : null;
                $thumb_html = wp_get_attachment_image( $att->ID, [ 70, 70 ], false, [ 'class' => 'rbx-ia-thumb' ] );
                $edit_url   = esc_url( get_edit_post_link( $att->ID ) ?: '' );
                $filename   = basename( get_attached_file( $att->ID ) ?: $att->post_title );
                $is_missing = $alt === '';
                $alt_len    = mb_strlen( $alt );
                $ext        = strtoupper( pathinfo( $filename, PATHINFO_EXTENSION ) );
                $char_class = $alt_len === 0 ? '' : ( $alt_len < 30 ? ' error' : ( $alt_len <= 125 ? ' good' : ' warn' ) );
                ?>
                <tr class="rbx-ia-row<?php echo $is_missing ? ' rbx-ia-row--missing' : ' rbx-ia-row--ok'; ?>" data-id="<?php echo esc_attr( (string) $att->ID ); ?>">
                    <td class="rbx-ia-td-thumb">
                        <div class="rbx-ia-thumb-wrap">
                        <?php if ( $thumb_html ) : ?>
                            <a href="<?php echo esc_url( $edit_url ); ?>" target="_blank"><?php echo $thumb_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $thumb_html is wp_get_attachment_image() output, already sanitized by WordPress. ?></a>
                        <?php else : ?>
                            <div class="rbx-ia-no-thumb"><?php // phpcs:ignore
                                echo wp_kses_post( RankBixSEO_Icons::get( 'image', 'rbx-ia-no-thumb-icon', 32 ) );
                            ?></div>
                        <?php endif; ?>
                        </div>
                    </td>
                    <td class="rbx-ia-td-file">
                        <div class="rbx-ia-file-top">
                            <a class="rbx-ia-filename" href="<?php echo esc_url( $edit_url ); ?>" target="_blank">
                                <?php echo esc_html( $filename ); ?>
                            </a>
                            <?php if ( $ext ) : ?>
                            <span class="rbx-ia-ext-badge"><?php echo esc_html( $ext ); ?></span>
                            <?php endif; ?>
                            <span class="rbx-ia-status-badge rbx-ia-status-badge--<?php echo $is_missing ? 'missing' : 'ok'; ?>">
                                <?php echo $is_missing ? esc_html__( 'Missing', 'rankbix-seo' ) : esc_html__( 'OK', 'rankbix-seo' ); ?>
                            </span>
                        </div>
                        <span class="rankbix-seo-bulk-post-meta">
                            #<?php echo esc_html( (string) $att->ID ); ?>
                            &middot; <?php echo esc_html( get_the_date( (string) get_option( 'date_format' ), $att ) ); ?>
                        </span>
                    </td>
                    <td class="rbx-ia-td-parent">
                        <?php if ( $parent ) : ?>
                            <a href="<?php echo esc_url( get_edit_post_link( $parent ) ?: '' ); ?>">
                                <?php echo esc_html( wp_trim_words( $parent->post_title, 6, '…' ) ); ?>
                            </a>
                        <?php else : ?>
                            <span class="rankbix-seo-bulk-post-meta">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="rbx-ia-td-alt">
                        <input
                            type="text"
                            class="rbx-ia-input rankbix-seo-bulk-input<?php echo $is_missing ? '' : ' good'; ?>"
                            value="<?php echo esc_attr( $alt ); ?>"
                            placeholder="<?php esc_attr_e( 'Enter alt text…', 'rankbix-seo' ); ?>"
                            data-orig="<?php echo esc_attr( $alt ); ?>"
                        >
                        <div class="rbx-ia-char-meta">
                            <span class="rbx-ia-char-count<?php echo esc_attr( $char_class ); ?>">
                                <span class="rbx-ia-cc"><?php echo esc_html( (string) $alt_len ); ?></span><?php esc_html_e( ' chars', 'rankbix-seo' ); ?>
                            </span>
                            <span class="rbx-ia-char-hint"><?php esc_html_e( 'Ideal: 50–125', 'rankbix-seo' ); ?></span>
                        </div>
                    </td>
                    <td class="rbx-ia-td-actions">
                        <div class="rbx-ia-actions-wrap">
                            <button type="button" class="button button-primary button-small rbx-ia-save" data-id="<?php echo esc_attr( (string) $att->ID ); ?>">
                                <?php esc_html_e( 'Save', 'rankbix-seo' ); ?>
                            </button>
                            <button type="button" class="button button-small rbx-ia-suggest" data-id="<?php echo esc_attr( (string) $att->ID ); ?>">
                                <?php esc_html_e( 'Suggest', 'rankbix-seo' ); ?>
                            </button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        </div>

        <?php if ( $total_pages > 1 ) :
            $window     = 2;
            $show_pages = [ 1 => true, $total_pages => true ];
            for ( $p = max( 1, $paged - $window ); $p <= min( $total_pages, $paged + $window ); $p++ ) {
                $show_pages[ $p ] = true;
            }
            ksort( $show_pages );
        ?>
        <div class="rankbix-seo-pager">
            <?php
            $prev_shown = 0;
            foreach ( array_keys( $show_pages ) as $pg ) :
                if ( $prev_shown && $pg > $prev_shown + 1 ) : ?>
            <span class="rankbix-seo-page-ellipsis">&hellip;</span>
            <?php endif; ?>
            <a href="<?php echo esc_url( add_query_arg( 'paged', $pg, $filter_base ) ); ?>"
               class="rankbix-seo-page-link<?php echo $pg === $paged ? ' active' : ''; ?>">
                <?php echo esc_html( (string) $pg ); ?>
            </a>
            <?php $prev_shown = $pg;
            endforeach; ?>
            <span class="rankbix-seo-small-muted rankbix-seo-ml-6">
                <?php echo esc_html( sprintf(
                    /* translators: 1: images on this page, 2: total images */
                    __( 'Showing %1$s of %2$s', 'rankbix-seo' ),
                    number_format_i18n( count( $attachments ) ),
                    number_format_i18n( $total_found )
                ) ); ?>
            </span>
        </div>
        <?php endif; ?>

        <?php endif; // end empty/table check ?>

        <?php RankBixSEO_Admin::footer(); ?>

        <script>
        (function($){
            var nonce = <?php echo wp_json_encode( $nonce ); ?>;

            // Character counter + colour coding
            $(document).on('input', '.rbx-ia-input', function(){
                var len    = $(this).val().length;
                var $td    = $(this).closest('td');
                var $count = $td.find('.rbx-ia-char-count');
                $td.find('.rbx-ia-cc').text(len);
                $count.removeClass('error good warn');
                if (len > 0 && len < 30)        $count.addClass('error');
                else if (len >= 30 && len <= 125) $count.addClass('good');
                else if (len > 125)               $count.addClass('warn');
            });

            // Save single alt
            $(document).on('click', '.rbx-ia-save', function(){
                var $btn = $(this);
                var $row = $btn.closest('tr');
                var id   = $btn.data('id');
                var alt  = $row.find('.rbx-ia-input').val().trim();

                $btn.prop('disabled', true).text('<?php echo esc_js( __( 'Saving…', 'rankbix-seo' ) ); ?>');

                $.post(ajaxurl, { action:'rankbix_seo_save_image_alt', nonce:nonce, id:id, alt:alt }, function(r){
                    if ( r.success ) {
                        $btn.text('<?php echo esc_js( __( 'Saved', 'rankbix-seo' ) ); ?>').addClass('saved');
                        if ( alt ) {
                            $row.removeClass('rbx-ia-row--missing');
                            $row.find('.rbx-ia-input').removeClass('').addClass('good');
                            $row.find('.rbx-ia-char-count').addClass('good');
                        } else {
                            $row.addClass('rbx-ia-row--missing');
                            $row.find('.rbx-ia-input').removeClass('good');
                            $row.find('.rbx-ia-char-count').removeClass('good');
                        }
                        setTimeout(function(){
                            $btn.text('<?php echo esc_js( __( 'Save', 'rankbix-seo' ) ); ?>').removeClass('saved').prop('disabled', false);
                        }, 2000);
                    } else {
                        $btn.text('<?php echo esc_js( __( 'Error', 'rankbix-seo' ) ); ?>').prop('disabled', false);
                    }
                });
            });

            // Suggest alt for single image
            $(document).on('click', '.rbx-ia-suggest', function(){
                var $btn   = $(this);
                var $row   = $btn.closest('tr');
                var id     = $btn.data('id');
                var $input = $row.find('.rbx-ia-input');

                $btn.prop('disabled', true).text('<?php echo esc_js( __( '…', 'rankbix-seo' ) ); ?>');

                $.post(ajaxurl, { action:'rankbix_seo_suggest_image_alt', nonce:nonce, id:id }, function(r){
                    if ( r.success && r.data.alt ) {
                        $input.val(r.data.alt).trigger('input');
                    }
                    $btn.text('<?php echo esc_js( __( 'Suggest', 'rankbix-seo' ) ); ?>').prop('disabled', false);
                });
            });

            // Bulk auto-fill
            var totalFilled = 0;
            $('#rbx-bulk-fill').on('click', function(){
                if ( ! confirm('<?php echo esc_js( __( 'Auto-fill alt text for all images that are currently missing it. Continue?', 'rankbix-seo' ) ); ?>') ) return;
                $(this).prop('disabled', true).text('<?php echo esc_js( __( 'Filling…', 'rankbix-seo' ) ); ?>');
                $('#rbx-bulk-status').show().text('<?php echo esc_js( __( 'Starting…', 'rankbix-seo' ) ); ?>');
                totalFilled = 0;
                processBatch(0);
            });

            function processBatch(offset) {
                $.post(ajaxurl, { action:'rankbix_seo_bulk_fill_image_alts', nonce:nonce, offset:offset }, function(r){
                    if ( ! r.success ) {
                        $('#rbx-bulk-status').text('<?php echo esc_js( __( 'Error during processing.', 'rankbix-seo' ) ); ?>');
                        return;
                    }
                    totalFilled += r.data.filled;
                    if ( r.data.done ) {
                        $('#rbx-bulk-fill').text('<?php echo esc_js( __( 'Done!', 'rankbix-seo' ) ); ?>');
                        $('#rbx-bulk-status').text(
                            totalFilled + ' <?php echo esc_js( __( 'images updated. Reload to see the results.', 'rankbix-seo' ) ); ?>'
                        );
                    } else {
                        $('#rbx-bulk-status').text(totalFilled + ' <?php echo esc_js( __( 'images updated so far…', 'rankbix-seo' ) ); ?>');
                        processBatch(r.data.next_offset);
                    }
                });
            }
        })(jQuery);
        </script>
        <?php
    }

    /* ------------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------------ */

    /** @return array<int,array<string,mixed>> */
    private function missing_alt_meta_query(): array {
        return [
            'relation' => 'OR',
            [ 'key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS' ],
            [ 'key' => '_wp_attachment_image_alt', 'value'   => '', 'compare' => '=' ],
        ];
    }

    private function generate_alt( int $attachment_id ): string {
        $att = get_post( $attachment_id );
        if ( ! $att ) return '';

        $template = (string) get_option( 'rankbix_seo_img_alt_template', '' );
        if ( $template ) {
            $alt = $this->apply_template( $template, $att );
        } else {
            $alt = $this->clean_filename( $att->post_title );
        }

        return (string) apply_filters( 'rankbix_seo_image_alt_generate', $alt, $attachment_id );
    }

    private function apply_template( string $template, \WP_Post $att ): string {
        $title    = $this->clean_filename( $att->post_title );
        $file     = (string) get_attached_file( $att->ID );
        $filename = $file
            ? $this->clean_filename( pathinfo( $file, PATHINFO_FILENAME ) )
            : $title;
        return trim( str_replace(
            [ '%post_title%', '%filename%', '%site_name%' ],
            [ $title, $filename, get_bloginfo( 'name' ) ],
            $template
        ) );
    }

    private function clean_filename( string $name ): string {
        // Remove an image file extension only: pathinfo() would also cut titles such as "Version 2.5 launch".
        $name = preg_replace( '/\.(?:jpe?g|png|gif|webp|avif|svg|bmp|tiff?|heic|ico)$/i', '', trim( $name ) );
        $name = preg_replace( '/[-_]+/', ' ', (string) $name );
        $name = preg_replace( '/\s+\d{4,}$/', '', (string) $name );
        return ucfirst( trim( (string) $name ) );
    }
}
