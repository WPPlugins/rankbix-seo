<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RankBixSEO_BulkEditor {

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'add_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
        add_action( 'wp_ajax_rankbix_seo_bulk_save', [ $this, 'ajax_save' ] );
        add_action( 'save_post', [ $this, 'clear_coverage_transients' ], 10, 2 );
    }

    /**
     * Bust all coverage transients when any post is saved.
     * The transients are keyed by type+status, so it is simpler to wipe them all
     * than to reconstruct every possible key. They are cheap to rebuild on next load.
     */
    public function clear_coverage_transients( $post_id = 0, $post = null ): void {
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        // Opening "Add New" creates an auto-draft; revisions are copies. Neither changes coverage.
        if ( $post_id && ( wp_is_post_revision( $post_id ) || ( $post instanceof WP_Post && 'auto-draft' === $post->post_status ) ) ) {
            return;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_rankbix_bulk_cov_%' OR option_name LIKE '_transient_timeout_rankbix_bulk_cov_%'" );
    }

    public function add_menu() {
        add_submenu_page(
            null,
            __( 'Bulk SEO Editor', 'rankbix-seo' ),
            __( 'Bulk SEO Editor', 'rankbix-seo' ),
            'edit_posts',
            'rankbix-seo-bulk',
            [ $this, 'render_page' ]
        );
    }

    public function enqueue( $hook ) {
        if ( 'rank-bix-seo_page_rankbix-seo-bulk' !== $hook && 'rank-bix-seo_page_rankbix-seo-content' !== $hook ) {
            return;
        }

        wp_enqueue_style( 'rankbix-seo-admin', RANKBIX_SEO_URL . 'assets/css/admin.css', [], RANKBIX_SEO_VERSION );
        wp_enqueue_style( 'rankbix-seo-bulk-editor', RANKBIX_SEO_URL . 'assets/css/bulk-editor.css', [ 'rankbix-seo-admin' ], RANKBIX_SEO_VERSION );
        wp_enqueue_script( 'rankbix-seo-bulk-editor', RANKBIX_SEO_URL . 'assets/js/bulk-editor.js', [], RANKBIX_SEO_VERSION, true );
        $ai_provider = '';
        $ai_model    = '';
        if ( class_exists( 'RankBixPro_ContentAI' ) ) {
            $ai_provider = RankBixSEO_AI_Client::configured()[0] ?? '';
            $ai_model    = $ai_provider ? (string) get_option( 'rankbix_seo_ai_model_' . $ai_provider, '' ) : '';
        }

        wp_localize_script( 'rankbix-seo-bulk-editor', 'rankbixSeoBulkData', [
            'nonce'        => wp_create_nonce( 'rankbix_seo_bulk_save' ),
            'nonceScore'   => class_exists( 'RankBixPro_ContentAI' ) ? wp_create_nonce( 'rankbix_pro' ) : '',
            'nonceAiBulk'  => class_exists( 'RankBixPro_ContentAI' ) ? wp_create_nonce( 'rankbix_bulk_ai_generate' ) : '',
            'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
            'saving'       => __( 'Saving…', 'rankbix-seo' ),
            'saved'        => __( 'Save All Changes', 'rankbix-seo' ),
            'isPro'        => class_exists( 'RankBixPro_ContentAI' ),
            'hasAi'        => $ai_provider !== '',
            'aiProvider'   => $ai_provider,
            'aiModel'      => $ai_model,
        ] );
    }


    public function ajax_save() {
        check_ajax_referer( 'rankbix_seo_bulk_save', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized', 'rankbix-seo' ) ) );
        }

        $rows_json = isset( $_POST['rows'] )
            ? wp_unslash( $_POST['rows'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON envelope; individual values sanitised after decode below
            : '';

        $rows      = json_decode( $rows_json, true );
        if ( ! is_array( $rows ) ) {
            wp_send_json_error( array( 'message' => __( 'No data', 'rankbix-seo' ) ) );
        }

        $saved  = 0;
        $scores = [];
        $pro    = class_exists( 'RankBixPro_ContentAI' ) ? RankBixPro_ContentAI::instance() : null;

        $enabled_types = get_option( 'rankbix_seo_enabled_post_types' );
        foreach ( $rows as $row ) {
            $id = absint( $row['id'] ?? 0 );
            if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
                continue;
            }
            if ( is_array( $enabled_types ) ) {
                $post_type = get_post_type( $id );
                if ( ! in_array( $post_type, $enabled_types, true ) ) {
                    continue;
                }
            }

            update_post_meta( $id, '_rankbix_seo_title',         sanitize_text_field( $row['title'] ?? '' ) );
            update_post_meta( $id, '_rankbix_seo_description',   sanitize_textarea_field( $row['desc'] ?? '' ) );
            update_post_meta( $id, '_rankbix_seo_focus_keyword', sanitize_text_field( $row['kw'] ?? '' ) );
            update_post_meta( $id, '_rankbix_seo_noindex',       ( ( $row['noindex'] ?? '' ) === '1' ) ? '1' : '0' );

            if ( $pro ) {
                $result          = $pro->calculate( $id );
                update_post_meta( $id, '_rankbix_pro_seo_score',         $result['score'] );
                update_post_meta( $id, '_rankbix_pro_seo_score_details', $result['checks'] );
                $scores[ $id ] = $result['score'];
            }
            $saved++;
        }

        // Clear coverage transient so counts refresh immediately.
        $cov_type   = isset( $_POST['type'] )        ? sanitize_key( wp_unslash( $_POST['type'] ) )        : '';
        $cov_status = isset( $_POST['post_status'] ) ? sanitize_key( wp_unslash( $_POST['post_status'] ) ) : 'any';
        if ( $cov_type ) {
            $cov_status_q = ( 'any' === $cov_status )
                ? array( 'publish', 'draft', 'pending', 'future' )
                : $cov_status;
            delete_transient( 'rankbix_bulk_cov_' . md5( $cov_type . serialize( $cov_status_q ) ) );
        }

        wp_send_json_success( [ 'saved' => $saved, 'scores' => $scores ] );
    }

    public function render_page() {
        wp_safe_redirect( admin_url( 'admin.php?page=rankbix-seo-content&tab=bulk' ) );
        exit;
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public static function render_tab() {

       // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// Only verify nonce if the form is submitted
		// We detect this by checking a required form field; here we use 'page' and 'rankbix_seo_nonce'
		$is_form_submit = isset( $_GET['page'], $_GET['rankbix_seo_nonce'] ) && $_GET['page'] === 'rankbix-seo-content';

		if ( $is_form_submit ) {
			$raw_nonce = isset( $_GET['rankbix_seo_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['rankbix_seo_nonce'] ) ) : '';
			$nonce     = sanitize_text_field( $raw_nonce );       // Step 2: sanitize
			if ( ! wp_verify_nonce( $nonce, 'rankbix_seo_filter_action' ) ) { // Step 3: verify
				wp_die( __( 'Nonce verification failed', 'rankbix-seo' ) );
			}
		}



        $type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'post';
        $search    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $paged     = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
        $per_page  = isset( $_GET['per_page'] ) ? max( 20, min( 200, absint( wp_unslash( $_GET['per_page'] ) ) ) ) : 20;
        $status    = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : 'any';
        $seo_state = isset( $_GET['seo_state'] ) ? sanitize_key( wp_unslash( $_GET['seo_state'] ) ) : '';

        $cpts = get_post_types( array( 'public' => true, 'show_ui' => true, 'show_in_nav_menus' => true ), 'objects' );
        $exclude = array( 'attachment', 'product_variation', 'elementor_library', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_block', 'bricks_template', 'ct_template', 'fl-builder-template', 'breakdance_template', 'acf-field-group', 'acf-post-type', 'acf-taxonomy', 'acf-ui-options-page', 'jet-popup' );
        foreach ( $exclude as $excluded_type ) {
            unset( $cpts[ $excluded_type ] );
        }
        $enabled_types = get_option( 'rankbix_seo_enabled_post_types' );
        $enabled_types = is_array( $enabled_types ) ? $enabled_types : array_values( get_post_types( [ 'public' => true ] ) );
        foreach ( array_keys( $cpts ) as $pt ) {
            if ( ! in_array( $pt, $enabled_types, true ) ) {
                unset( $cpts[ $pt ] );
            }
        }
        if ( ! isset( $cpts[ $type ] ) ) {
            $type = 'post';
        }

        $meta_query = [];
        if ( 'missing_title' === $seo_state ) {
            $meta_query[] = [
                'relation' => 'OR',
                [ 'key' => '_rankbix_seo_title', 'compare' => 'NOT EXISTS' ],
                [ 'key' => '_rankbix_seo_title', 'value' => '', 'compare' => '=' ],
            ];
        } elseif ( 'missing_description' === $seo_state ) {
            $meta_query[] = [
                'relation' => 'OR',
                [ 'key' => '_rankbix_seo_description', 'compare' => 'NOT EXISTS' ],
                [ 'key' => '_rankbix_seo_description', 'value' => '', 'compare' => '=' ],
            ];
        } elseif ( 'missing_keyword' === $seo_state ) {
            $meta_query[] = [
                'relation' => 'OR',
                [ 'key' => '_rankbix_seo_focus_keyword', 'compare' => 'NOT EXISTS' ],
                [ 'key' => '_rankbix_seo_focus_keyword', 'value' => '', 'compare' => '=' ],
            ];
        } elseif ( 'noindexed' === $seo_state ) {
            $meta_query[] = [
                'key'   => '_rankbix_seo_noindex',
                'value' => '1',
            ];
        }

        $post_status_query = ( 'any' === $status ) ? array( 'publish', 'draft', 'pending', 'future' ) : $status;

        $args = [
            'post_type'              => $type,
            'post_status'            => $post_status_query,
            'posts_per_page'         => $per_page,
            'paged'                  => $paged,
            'orderby'                => 'date',
            'order'                  => 'DESC',
            'ignore_sticky_posts'    => true,
            'no_found_rows'          => false,
            'update_post_meta_cache' => true,
            'update_post_term_cache' => false,
            // Polylang: '' means "all languages"  -  prevents the plugin from filtering
            // the query to the current admin language and hiding posts in other languages.
            'lang'                   => '',
        ];
        if ( $search ) {
            $args['s'] = $search;
        }
        if ( ! empty( $meta_query ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            $args['meta_query'] = $meta_query;
        }

        $query = new WP_Query( $args );
        $posts = $query->posts;
        $total = (int) $query->found_posts;
        $pages = max( 1, (int) ceil( $total / $per_page ) );

        // Coverage counts  -  cached 10 min per post type + status combination.
        $cov_key  = 'rankbix_bulk_cov_' . md5( $type . serialize( $post_status_query ) );
        $coverage = get_transient( $cov_key );
        if ( $coverage === false ) {
            global $wpdb;
            $status_vals        = is_array( $post_status_query ) ? array_map( 'sanitize_key', $post_status_query ) : [ sanitize_key( $post_status_query ) ];
            $status_placeholders = implode( ', ', array_fill( 0, count( $status_vals ), '%s' ) );
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            $cov_all    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$status_placeholders})", array_merge( [ $type ], $status_vals ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $cov_miss_t = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON p.ID = m.post_id AND m.meta_key = '_rankbix_seo_title' WHERE p.post_type = %s AND p.post_status IN ({$status_placeholders}) AND (m.meta_value IS NULL OR m.meta_value = '')", array_merge( [ $type ], $status_vals ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $cov_miss_d = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON p.ID = m.post_id AND m.meta_key = '_rankbix_seo_description' WHERE p.post_type = %s AND p.post_status IN ({$status_placeholders}) AND (m.meta_value IS NULL OR m.meta_value = '')", array_merge( [ $type ], $status_vals ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            $coverage = [ 'total' => $cov_all, 'miss_title' => $cov_miss_t, 'miss_desc' => $cov_miss_d ];
            set_transient( $cov_key, $coverage, 600 );
        }
        $cov_total     = (int) $coverage['total'];
        $cov_miss_t    = (int) $coverage['miss_title'];
        $cov_miss_d    = (int) $coverage['miss_desc'];
        $cov_t_pct     = $cov_total > 0 ? max( 0, min( 100, (int) round( ( $cov_total - $cov_miss_t ) / $cov_total * 100 ) ) ) : 100;
        $cov_d_pct     = $cov_total > 0 ? max( 0, min( 100, (int) round( ( $cov_total - $cov_miss_d ) / $cov_total * 100 ) ) ) : 100;
        $cov_label     = $cpts[ $type ]->labels->name ?? $type;
        $cov_base_url  = admin_url( 'admin.php?page=rankbix-seo-content&tab=bulk&type=' . $type . '&post_status=' . $status );

        ?>
        <div class="rankbix-seo-card">
            <p class="desc rankbix-seo-tight-desc"><?php esc_html_e( 'Built for large sites: this editor works in paginated batches, so it stays fast even when you have thousands of posts, pages, products, or custom post types.', 'rankbix-seo' ); ?></p>

            <div class="rankbix-seo-cpt-filter">
                <?php foreach ( $cpts as $cpt ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-content&tab=bulk&type=' . $cpt->name . '&post_status=' . $status . '&per_page=' . $per_page . ( $search ? '&s=' . rawurlencode( $search ) : '' ) . ( $seo_state ? '&seo_state=' . $seo_state : '' ) ) ); ?>"
                       class="rankbix-seo-cpt-btn <?php echo ( $type === $cpt->name ) ? 'active' : ''; ?>">
                        <?php echo esc_html( $cpt->labels->name ); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <form method="get" class="rankbix-seo-bulk-filters rankbix-seo-filters-row">
                <input type="hidden" name="page" value="rankbix-seo-content">
                <input type="hidden" name="tab" value="bulk">
                <?php wp_nonce_field( 'rankbix_seo_filter_action', 'rankbix_seo_nonce' ); ?>
                <input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>">
                <input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search title or content…', 'rankbix-seo' ); ?>" class="rankbix-seo-input-medium">
                <select name="post_status">
                    <?php foreach ( [ 'any' => __( 'Any status', 'rankbix-seo' ), 'publish' => __( 'Published', 'rankbix-seo' ), 'draft' => __( 'Drafts', 'rankbix-seo' ), 'pending' => __( 'Pending', 'rankbix-seo' ) ] as $value => $label ) : ?>
                        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="seo_state">
                    <option value="" <?php selected( $seo_state, '' ); ?>><?php esc_html_e( 'All SEO states', 'rankbix-seo' ); ?></option>
                    <option value="missing_title" <?php selected( $seo_state, 'missing_title' ); ?>><?php esc_html_e( 'Missing SEO title', 'rankbix-seo' ); ?></option>
                    <option value="missing_description" <?php selected( $seo_state, 'missing_description' ); ?>><?php esc_html_e( 'Missing meta description', 'rankbix-seo' ); ?></option>
                    <option value="missing_keyword" <?php selected( $seo_state, 'missing_keyword' ); ?>><?php esc_html_e( 'Missing focus keyword', 'rankbix-seo' ); ?></option>
                    <option value="noindexed" <?php selected( $seo_state, 'noindexed' ); ?>><?php esc_html_e( 'Noindexed posts', 'rankbix-seo' ); ?></option>
                </select>
                <select name="per_page">
					<?php foreach ( [ 20, 30, 50, 100, 200 ] as $size ) : ?>
						<option value="<?php echo esc_attr( $size ); ?>" <?php selected( $per_page, $size ); ?>>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: number of rows per page */
									__( '%d rows', 'rankbix-seo' ),
									$size
								)
							);
							?>
						</option>
					<?php endforeach; ?>
				</select>
				
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Apply Filters', 'rankbix-seo' ); ?></button>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-content&tab=bulk&type=' . $type ) ); ?>" class="button"><?php esc_html_e( 'Reset', 'rankbix-seo' ); ?></a>
            </form>

            <?php if ( $cov_total > 0 ) : ?>
            <div class="rbs-bulk-coverage">
                <div class="rbs-bulk-cov-header">
                    <span class="rbs-bulk-cov-title"><?php
                        /* translators: %s: post type name (e.g. "Posts") */
                        echo esc_html( sprintf( __( 'SEO Coverage: %s', 'rankbix-seo' ), $cov_label ) ); ?></span>
                    <span class="rankbix-seo-small-muted"><?php echo esc_html( number_format_i18n( $cov_total ) ); ?> <?php esc_html_e( 'total posts', 'rankbix-seo' ); ?></span>
                </div>
                <div class="rbs-bulk-cov-rows">
                    <div class="rbs-bulk-cov-row">
                        <span class="rbs-bulk-cov-lbl"><?php esc_html_e( 'SEO Title', 'rankbix-seo' ); ?></span>
                        <div class="rbs-bulk-cov-track">
                            <div class="rbs-bulk-cov-fill rbs-bulk-cov-fill--title" style="width:<?php echo esc_attr( $cov_t_pct ); ?>%"></div>
                        </div>
                        <span class="rbs-bulk-cov-pct"><?php echo esc_html( $cov_t_pct ); ?>%</span>
                        <?php if ( $cov_miss_t > 0 ) : ?>
                        <a href="<?php echo esc_url( $cov_base_url . '&seo_state=missing_title' ); ?>" class="rbs-bulk-cov-fix">
                            <?php
                            /* translators: %s: number of posts missing SEO title */
                            echo esc_html( sprintf( __( 'Fix %s missing', 'rankbix-seo' ), number_format_i18n( $cov_miss_t ) ) ); ?> &rarr;
                        </a>
                        <?php endif; ?>
                    </div>
                    <div class="rbs-bulk-cov-row">
                        <span class="rbs-bulk-cov-lbl"><?php esc_html_e( 'Meta Description', 'rankbix-seo' ); ?></span>
                        <div class="rbs-bulk-cov-track">
                            <div class="rbs-bulk-cov-fill rbs-bulk-cov-fill--desc" style="width:<?php echo esc_attr( $cov_d_pct ); ?>%"></div>
                        </div>
                        <span class="rbs-bulk-cov-pct"><?php echo esc_html( $cov_d_pct ); ?>%</span>
                        <?php if ( $cov_miss_d > 0 ) : ?>
                        <a href="<?php echo esc_url( $cov_base_url . '&seo_state=missing_description' ); ?>" class="rbs-bulk-cov-fix">
                            <?php
                            /* translators: %s: number of posts missing meta description */
                            echo esc_html( sprintf( __( 'Fix %s missing', 'rankbix-seo' ), number_format_i18n( $cov_miss_d ) ) ); ?> &rarr;
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="rankbix-seo-bulk-toolbar">
                <button type="button" onclick="rmsBulkSave()" class="button button-primary" id="rankbix_seo_bulk_save_btn"><?php esc_html_e( 'Save All Changes', 'rankbix-seo' ); ?></button>
                <button type="button" onclick="rmsBulkReset()" class="button" id="rankbix_seo_bulk_reset_btn"><?php esc_html_e( 'Undo Changes', 'rankbix-seo' ); ?></button>
                <?php if ( class_exists( 'RankBixPro_ContentAI' ) ) : ?>
                <button type="button" onclick="rmsBulkGenerate()" class="button rbs-generate-btn" id="rankbix_seo_bulk_generate_btn" style="display:none;">
                    &#10024; <?php esc_html_e( 'Generate SEO for selected', 'rankbix-seo' ); ?>
                </button>
                <?php endif; ?>
                <span class="rankbix-seo-small-muted"><?php echo esc_html( number_format_i18n( $total ) ); ?> <?php esc_html_e( 'items', 'rankbix-seo' ); ?> &middot; <?php esc_html_e( 'Page', 'rankbix-seo' ); ?> <?php echo esc_html( $paged ); ?> <?php esc_html_e( 'of', 'rankbix-seo' ); ?> <?php echo esc_html( $pages ); ?></span>
                <span id="rankbix_seo_bulk_status" class="rankbix-seo-bulk-status"></span>
            </div>

            <?php if ( empty( $posts ) ) : ?>
                <div class="rankbix-seo-empty">
                    <?php esc_html_e( 'No items found for the selected filters.', 'rankbix-seo' ); ?>
                </div>
            <?php else : ?>
                <div class="rankbix-seo-table-wrapper">
                <table class="rankbix-seo-bulk-table" id="rankbix_seo_bulk_table">
                    <thead>
                        <tr>
                            <th class="rankbix-seo-w-4"><input type="checkbox" id="rankbix_seo_check_all" onchange="rmsCheckAll(this)"></th>
                            <th class="rankbix-seo-w-20"><?php esc_html_e( 'Post', 'rankbix-seo' ); ?></th>
                            <th class="rankbix-seo-w-24"><?php esc_html_e( 'SEO Title', 'rankbix-seo' ); ?></th>
                            <th class="rankbix-seo-w-30"><?php esc_html_e( 'Meta Description', 'rankbix-seo' ); ?></th>
                            <th class="rankbix-seo-w-14"><?php esc_html_e( 'Focus Keyword', 'rankbix-seo' ); ?></th>
                            <th class="rankbix-seo-w-6"><?php esc_html_e( 'Score', 'rankbix-seo' ); ?></th>
                            <th class="rankbix-seo-w-4"><?php esc_html_e( 'Noindex', 'rankbix-seo' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $posts as $p ) :
                            $seo_title = (string) get_post_meta( $p->ID, '_rankbix_seo_title', true );
                            $seo_desc  = (string) get_post_meta( $p->ID, '_rankbix_seo_description', true );
                            $focus_kw  = (string) get_post_meta( $p->ID, '_rankbix_seo_focus_keyword', true );
                            $noindex   = (string) get_post_meta( $p->ID, '_rankbix_seo_noindex', true );
                            $stored    = class_exists( 'RankBixPro_ContentAI' ) ? (int) get_post_meta( $p->ID, '_rankbix_pro_seo_score', true ) : 0;
                            $score     = (int) apply_filters( 'rankbix_seo_post_score', $stored > 0 ? $stored : self::quick_score( $p, $seo_title, $seo_desc, $focus_kw ), $p->ID );
                            $score_col = $score >= 70 ? '#27ae60' : ( $score >= 40 ? '#e67e22' : ( $focus_kw ? '#c0392b' : '#bdc3c7' ) );
                            $tl        = mb_strlen( $seo_title );
                            $dl        = mb_strlen( $seo_desc );
                            ?>
                            <tr data-id="<?php echo esc_attr( (string) $p->ID ); ?>">
                                <td data-label="Select"><input type="checkbox" class="rankbix-seo-row-check" value="<?php echo esc_attr( (string) $p->ID ); ?>"></td>
                                <td data-label="Post">
                                    <span class="rankbix-seo-bulk-post-title"><?php echo esc_html( wp_trim_words( $p->post_title, 8, '…' ) ); ?></span>
                                    <span class="rankbix-seo-bulk-post-meta">
                                        #<?php echo esc_html( (string) $p->ID ); ?> &middot;
                                        <a href="<?php echo esc_url( get_permalink( $p ) ); ?>" target="_blank"><?php esc_html_e( 'View', 'rankbix-seo' ); ?></a> &middot;
                                        <a href="<?php echo esc_url( get_edit_post_link( $p ) ); ?>"><?php esc_html_e( 'Edit', 'rankbix-seo' ); ?></a>
                                    </span>
                                </td>
                                <td data-label="SEO Title">
                                    <input type="text" class="rankbix-seo-bulk-input rankbix-seo-title-input <?php echo ( $tl >= 50 && $tl <= 60 ) ? 'good' : ( $tl > 0 ? 'warn' : '' ); ?>"
                                        value="<?php echo esc_attr( $seo_title ); ?>"
                                        placeholder="<?php echo esc_attr( wp_trim_words( $p->post_title, 10, '' ) ); ?>"
                                        data-orig="<?php echo esc_attr( $seo_title ); ?>"
                                        oninput="rmsBulkCount(this,'title',50,60)">
                                    <div class="rankbix-seo-char-count <?php echo ( $tl >= 50 && $tl <= 60 ) ? 'good' : ( $tl > 60 ? 'bad' : ( $tl > 0 ? 'warn' : '' ) ); ?>">
                                        <span class="rankbix-seo-cc"><?php echo esc_html( (string) $tl ); ?></span>/60
                                    </div>
                                </td>
                                <td data-label="Meta Description">
                                    <textarea class="rankbix-seo-bulk-input rankbix-seo-desc-input <?php echo ( $dl >= 120 && $dl <= 160 ) ? 'good' : ( $dl > 0 ? 'warn' : '' ); ?>"
                                        rows="2"
                                        placeholder="<?php esc_attr_e( 'Write a meta description…', 'rankbix-seo' ); ?>"
                                        data-orig="<?php echo esc_attr( $seo_desc ); ?>"
                                        oninput="rmsBulkCount(this,'desc',120,160)"><?php echo esc_textarea( $seo_desc ); ?></textarea>
                                    <div class="rankbix-seo-char-count <?php echo ( $dl >= 120 && $dl <= 160 ) ? 'good' : ( $dl > 160 ? 'bad' : ( $dl > 0 ? 'warn' : '' ) ); ?>">
                                        <span class="rankbix-seo-cc"><?php echo esc_html( (string) $dl ); ?></span>/160
                                    </div>
                                </td>
                                <td data-label="Focus Keyword">
                                    <input type="text" class="rankbix-seo-bulk-input rankbix-seo-kw-input" value="<?php echo esc_attr( $focus_kw ); ?>" placeholder="<?php esc_attr_e( 'focus keyword', 'rankbix-seo' ); ?>" data-orig="<?php echo esc_attr( $focus_kw ); ?>">
                                </td>
                                    <?php $score_class = $score >= 70 ? 'good' : ( $score >= 40 ? 'warn' : ( $focus_kw ? 'poor' : 'neutral' ) ); ?>
                                    <td data-label="Score" class="rankbix-seo-text-center">
                                        <div class="rankbix-seo-score-large <?php echo esc_attr( $score_class ); ?>"><?php echo esc_html( (string) $score ); ?></div>
                                        <div class="rankbix-seo-score-small">/ 100</div>
                                    </td>
                                <td data-label="Noindex" class="rankbix-seo-text-center">
                                    <input type="checkbox" class="rankbix-seo-noindex-input" <?php checked( $noindex, '1' ); ?> value="1">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if ( $pages > 1 ) : ?>
                    <div class="rankbix-seo-pager">
                        <?php for ( $pg = 1; $pg <= $pages; $pg++ ) : ?>
                            <?php $active = ( $pg === $paged ) ? ' active' : ''; ?>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-content&tab=bulk&type=' . $type . '&paged=' . $pg . '&post_status=' . $status . '&per_page=' . $per_page . ( $search ? '&s=' . rawurlencode( $search ) : '' ) . ( $seo_state ? '&seo_state=' . $seo_state : '' ) ) ); ?>" class="rankbix-seo-page-link<?php echo esc_attr( $active ); ?>">
                               <?php echo esc_html( $pg ); ?>
                            </a>
                        <?php endfor; ?>
                        <span class="rankbix-seo-small-muted rankbix-seo-ml-6">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: number of posts currently shown, 2: total number of posts */
								__( 'Showing %1$s of %2$s', 'rankbix-seo' ),
								number_format_i18n( count( $posts ) ),
								number_format_i18n( $total )
							)
						);
						?>
						</span>
                    </div>
                <?php endif; ?>
                </div><!-- /.rankbix-seo-table-wrapper -->
            <?php endif; ?>
        </div><!-- /.rankbix-seo-card -->
        <?php
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

    private static function quick_score( WP_Post $post, string $title, string $desc, string $kw ): int {
        // Same fallback as RankBixSEO_Meta::get_score_checks(): empty fields use the post type templates.
        if ( '' === trim( $title ) ) $title = RankBixSEO_Meta::auto_title( $post );
        if ( '' === trim( $desc ) )  $desc  = RankBixSEO_Meta::auto_description( $post );
        $kw_l      = mb_strtolower( trim( $kw ) );
        $title_l   = mb_strtolower( trim( $title ) );
        $desc_l    = mb_strtolower( trim( $desc ) );
        $raw       = RankBixSEO_ContentExtract::get_html( $post->ID, $post );
        $content_l = mb_strtolower( RankBixSEO_ContentExtract::get( $post->ID, $post ) );
        $tlen      = mb_strlen( $title_l );
        $dlen      = mb_strlen( $desc_l );
        $words     = RankBixSEO_ContentExtract::word_count( $content_l );

        // First paragraph  -  fall back to first 300 chars when no <p> tag found
        if ( preg_match( '/<p[^>]*>(.*?)<\/p>/si', $raw, $m ) ) {
            $first_p = mb_strtolower( wp_strip_all_tags( $m[1] ) );
        } else {
            $first_p = substr( $content_l, 0, 300 );
        }

        $img_count = (int) preg_match_all( '/<img/i', $raw );
        $alt_count = (int) preg_match_all( '#alt=["\'][^"\']+["\']#i', $raw );

        $int_links = 0;
        preg_match_all( '#href=["\']([^"\']+)["\']#i', $raw, $href_m );
        $home = home_url();
        foreach ( $href_m[1] ?? [] as $h ) {
            if ( strpos( $h, $home ) === 0 || ( isset( $h[0] ) && $h[0] === '/' ) ) {
                $int_links++;
            }
        }

        // Count outbound links  -  same logic as RankBixSEO_Meta::count_outbound_links().
        $ext_links = 0;
        $home      = home_url();
        foreach ( $href_m[1] ?? [] as $h ) {
            if ( strpos( $h, 'http' ) === 0 && strpos( $h, $home ) !== 0 ) {
                $ext_links++;
            }
        }

        // Checks must match get_score_checks() in class-rankbix-seo-meta.php exactly.
        $checks = [];
        if ( $kw_l === '' ) {
            $checks[] = false; // No focus keyword set  -  penalty to match meta class scoring.
        }
        if ( $kw_l !== '' ) {
            $checks[] = strpos( $title_l, $kw_l ) !== false;
            $checks[] = strpos( $desc_l, $kw_l ) !== false;
            $is_special_page = ( (int) get_option( 'page_on_front' ) === $post->ID || (int) get_option( 'page_for_posts' ) === $post->ID );
            if ( ! $is_special_page ) {
                $checks[] = strpos( $post->post_name, str_replace( ' ', '-', $kw_l ) ) !== false;
            }
            $checks[] = strpos( $content_l, $kw_l ) !== false;
            $checks[] = strpos( $first_p, $kw_l ) !== false;
        }
        $checks[] = $words >= 300;
        $checks[] = $img_count === 0 || $alt_count >= $img_count;
        $checks[] = has_post_thumbnail( $post->ID );
        $checks[] = $int_links >= 1;
        $checks[] = $ext_links >= 1;
        $checks[] = $tlen >= 50 && $tlen <= 60;
        $checks[] = $dlen >= 120 && $dlen <= 160;

        $total = count( $checks );
        return $total > 0 ? (int) round( ( count( array_filter( $checks ) ) / $total ) * 100 ) : 0;
    }
}
