<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RankBixSEO_BulkEditor {

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'add_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
        add_action( 'wp_ajax_rankbix_seo_bulk_save', [ $this, 'ajax_save' ] );
    }

    public function add_menu() {
        add_submenu_page(
            'rankbix-seo',
            __( 'Bulk SEO Editor', 'rankbix-seo' ),
            __( 'Bulk SEO Editor', 'rankbix-seo' ),
            'edit_posts',
            'rankbix-seo-bulk',
            [ $this, 'render_page' ]
        );
    }

    public function enqueue( $hook ) {
        if ( 'rankbix-seo_page_rankbix-seo-bulk' !== $hook ) {
            return;
        }

        wp_enqueue_style( 'rankbix-seo-admin', RANKBIX_SEO_URL . 'assets/css/admin.css', [], RANKBIX_SEO_VERSION );
        wp_enqueue_style( 'rankbix-seo-bulk-editor', RANKBIX_SEO_URL . 'assets/css/bulk-editor.css', [ 'rankbix-seo-admin' ], RANKBIX_SEO_VERSION );
        wp_enqueue_script( 'rankbix-seo-bulk-editor', RANKBIX_SEO_URL . 'assets/js/bulk-editor.js', [], RANKBIX_SEO_VERSION, true );
        wp_localize_script( 'rankbix-seo-bulk-editor', 'rankbixSeoBulkData', [
            'nonce'   => wp_create_nonce( 'rankbix_seo_bulk_save' ),
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'saving'  => __( 'Saving…', 'rankbix-seo' ),
            'saved'   => __( 'Save All Changes', 'rankbix-seo' ),
        ] );
    }

    private function render_header( $active ) {
        $logo_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none"><circle cx="10" cy="10" r="8" stroke="#fff" stroke-width="1.4"/><path d="M6 10 L10 6 L14 10" stroke="#fff" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" fill="none"/><path d="M6 10 L10 14 L14 10" stroke="#fff" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" fill="none" opacity="0.55"/><circle cx="10" cy="10" r="2" fill="#fff"/></svg>';

        $nav_icons = [
            'rankbix-seo'              => RankBixSEO_Icons::get( 'dashboard', 'rankbix-seo-nav-icon' ),
            'rankbix-seo-settings'     => RankBixSEO_Icons::get( 'settings', 'rankbix-seo-nav-icon' ),
            'rankbix-seo-redirections' => RankBixSEO_Icons::get( 'redirections', 'rankbix-seo-nav-icon' ),
            'rankbix-seo-sitemap'      => RankBixSEO_Icons::get( 'sitemap-nav', 'rankbix-seo-nav-icon' ),
            'rankbix-seo-bulk'         => RankBixSEO_Icons::get( 'bulk', 'rankbix-seo-nav-icon' ),
            'rankbix-seo-duplicate'    => RankBixSEO_Icons::get( 'copy', 'rankbix-seo-nav-icon' ),
            'rankbix-seo-import'       => RankBixSEO_Icons::get( 'import', 'rankbix-seo-nav-icon' ),
        ];

        $nav_items = [
            'rankbix-seo'              => [ __( 'Dashboard', 'rankbix-seo' ), RankBixSEO_Icons::get( 'dashboard', 'rankbix-seo-nav-icon' ) ],
            'rankbix-seo-settings'     => [ __( 'Settings', 'rankbix-seo' ), RankBixSEO_Icons::get( 'settings', 'rankbix-seo-nav-icon' ) ],
            'rankbix-seo-redirections' => [ __( 'Redirections', 'rankbix-seo' ), RankBixSEO_Icons::get( 'redirections', 'rankbix-seo-nav-icon' ) ],
            'rankbix-seo-sitemap'      => [ __( 'Sitemap', 'rankbix-seo' ), RankBixSEO_Icons::get( 'sitemap-nav', 'rankbix-seo-nav-icon' ) ],
            'rankbix-seo-bulk'         => [ __( 'Bulk SEO', 'rankbix-seo' ), RankBixSEO_Icons::get( 'bulk', 'rankbix-seo-nav-icon' ) ],
            'rankbix-seo-duplicate'    => [ __( 'Duplicate Page', 'rankbix-seo' ), RankBixSEO_Icons::get( 'duplicate', 'rankbix-seo-nav-icon' ) ],
            'rankbix-seo-import'       => [ __( 'Import SEO', 'rankbix-seo' ), RankBixSEO_Icons::get( 'import', 'rankbix-seo-nav-icon' ) ],
        ];

        echo '<div class="wrap"><div class="rankbix-seo-wrap">';
        echo '<div class="rankbix-seo-header">';
        echo '<div class="rankbix-seo-header-brand">';
        echo '<div class="rankbix-seo-header-logo">' . wp_kses_post( $logo_svg ) . '</div>';
        echo '<h1>' . esc_html__( 'RankBix SEO', 'rankbix-seo' ) . '</h1>';
        echo '<span class="rankbix-seo-badge">v' . esc_html( RANKBIX_SEO_VERSION ) . '</span>';
        echo '</div>';
        echo '<span class="rankbix-seo-header-note">' . esc_html__( 'Bulk editor for posts, pages, products and custom post types', 'rankbix-seo' ) . '</span>';
        echo '</div>';
        echo '<div class="rankbix-seo-nav">';
        foreach ( $nav_items as $slug => $item ) {
            $class = ( $slug === $active ) ? ' active' : '';
            echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '" class="' . esc_attr( $class ) . '">';
            echo  $item[1] ;
            echo esc_html( $item[0] );
            echo '</a>';
        }
        echo '</div>';
    }

    private function render_footer() {
        echo '</div></div>';
    }

    public function ajax_save() {
        check_ajax_referer( 'rankbix_seo_bulk_save', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized', 'rankbix-seo' ) ) );
        }

        $rows_json = isset( $_POST['rows'] )
		? sanitize_textarea_field( wp_unslash( $_POST['rows'] ) )
		: '';

        $rows      = json_decode( $rows_json, true );
        if ( ! is_array( $rows ) ) {
            wp_send_json_error( array( 'message' => __( 'No data', 'rankbix-seo' ) ) );
        }

        $saved = 0;
        foreach ( $rows as $row ) {
            $id = absint( $row['id'] ?? 0 );
            if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
                continue;
            }

            update_post_meta( $id, '_rankbix_seo_title', sanitize_text_field( $row['title'] ?? '' ) );
            update_post_meta( $id, '_rankbix_seo_description', sanitize_textarea_field( $row['desc'] ?? '' ) );
            update_post_meta( $id, '_rankbix_seo_focus_keyword', sanitize_text_field( $row['kw'] ?? '' ) );
            update_post_meta( $id, '_rankbix_seo_noindex', ( ( $row['noindex'] ?? '' ) === '1' ) ? '1' : '0' );
            $saved++;
        }

        wp_send_json_success( [ 'saved' => $saved ] );
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public function render_page() {

       // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		 
		// Only verify nonce if the form is submitted
		// We detect this by checking a required form field; here we use 'page' and 'rankbix_seo_nonce'
		$is_form_submit = isset( $_GET['page'], $_GET['rankbix_seo_nonce'] ) && $_GET['page'] === 'rankbix-seo-bulk';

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
        $per_page  = isset( $_GET['per_page'] ) ? max( 20, min( 200, absint( wp_unslash( $_GET['per_page'] ) ) ) ) : 50;
        $status    = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : 'any';
        $seo_state = isset( $_GET['seo_state'] ) ? sanitize_key( wp_unslash( $_GET['seo_state'] ) ) : '';

        $cpts = get_post_types( array( 'public' => true, 'show_ui' => true ), 'objects' );
        $exclude = array( 'attachment', 'product_variation', 'elementor_library', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_block', 'bricks_template', 'ct_template', 'fl-builder-template', 'breakdance_template', 'acf-field-group', 'acf-post-type', 'acf-taxonomy', 'acf-ui-options-page', 'jet-popup' );
        foreach ( $exclude as $excluded_type ) {
            unset( $cpts[ $excluded_type ] );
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
        }

        $post_status_query = ( 'any' === $status ) ? array( 'publish', 'draft', 'pending', 'private', 'future' ) : $status;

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

        $this->render_header( 'rankbix-seo-bulk' );
        ?>
        <div class="rankbix-seo-card">
            <h3><?php esc_html_e( 'Bulk SEO Editor', 'rankbix-seo' ); ?></h3>
            <p class="desc rankbix-seo-tight-desc"><?php esc_html_e( 'Built for large sites: this editor works in paginated batches, so it stays fast even when you have thousands of posts, pages, products, or custom post types.', 'rankbix-seo' ); ?></p>

            <div class="rankbix-seo-cpt-filter">
                <?php foreach ( $cpts as $cpt ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-bulk&type=' . $cpt->name . '&post_status=' . $status . '&per_page=' . $per_page . ( $search ? '&s=' . rawurlencode( $search ) : '' ) . ( $seo_state ? '&seo_state=' . $seo_state : '' ) ) ); ?>"
                       class="rankbix-seo-cpt-btn <?php echo ( $type === $cpt->name ) ? 'active' : ''; ?>">
                        <?php echo esc_html( $cpt->labels->name ); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <form method="get" class="rankbix-seo-bulk-filters rankbix-seo-filters-row">
                <input type="hidden" name="page" value="rankbix-seo-bulk">
                <?php wp_nonce_field( 'rankbix_seo_filter_action', 'rankbix_seo_nonce' ); ?>
                <input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>">
                <input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search title or content…', 'rankbix-seo' ); ?>" class="rankbix-seo-input-medium">
                <select name="post_status">
                    <?php foreach ( [ 'any' => __( 'Any status', 'rankbix-seo' ), 'publish' => __( 'Published', 'rankbix-seo' ), 'draft' => __( 'Drafts', 'rankbix-seo' ), 'pending' => __( 'Pending', 'rankbix-seo' ), 'private' => __( 'Private', 'rankbix-seo' ) ] as $value => $label ) : ?>
                        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="seo_state">
                    <option value="" <?php selected( $seo_state, '' ); ?>><?php esc_html_e( 'All SEO states', 'rankbix-seo' ); ?></option>
                    <option value="missing_title" <?php selected( $seo_state, 'missing_title' ); ?>><?php esc_html_e( 'Missing SEO title', 'rankbix-seo' ); ?></option>
                    <option value="missing_description" <?php selected( $seo_state, 'missing_description' ); ?>><?php esc_html_e( 'Missing meta description', 'rankbix-seo' ); ?></option>
                    <option value="missing_keyword" <?php selected( $seo_state, 'missing_keyword' ); ?>><?php esc_html_e( 'Missing focus keyword', 'rankbix-seo' ); ?></option>
                </select>
                <select name="per_page">
					<?php foreach ( [ 20, 50, 100, 200 ] as $size ) : ?>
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
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-bulk&type=' . $type ) ); ?>" class="button"><?php esc_html_e( 'Reset', 'rankbix-seo' ); ?></a>
            </form>

            <div class="rankbix-seo-bulk-toolbar">
                <button type="button" onclick="rmsBulkSave()" class="button button-primary" id="rankbix_seo_bulk_save_btn"><?php esc_html_e( 'Save All Changes', 'rankbix-seo' ); ?></button>
                <button type="button" onclick="rmsBulkReset()" class="button" id="rankbix_seo_bulk_reset_btn"><?php esc_html_e( 'Undo Changes', 'rankbix-seo' ); ?></button>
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
                            $score     = $this->quick_score( $p, $seo_title, $seo_desc, $focus_kw );
                            $score_col = $score >= 70 ? '#27ae60' : ( $score >= 40 ? '#e67e22' : ( $focus_kw ? '#c0392b' : '#bdc3c7' ) );
                            $tl        = strlen( $seo_title );
                            $dl        = strlen( $seo_desc );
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
                                    <input type="text" class="rankbix-seo-bulk-input rankbix-seo-title-input <?php echo ( $tl >= 40 && $tl <= 65 ) ? 'good' : ( $tl > 0 ? 'warn' : '' ); ?>"
                                        value="<?php echo esc_attr( $seo_title ); ?>"
                                        placeholder="<?php echo esc_attr( wp_trim_words( $p->post_title, 10, '' ) ); ?>"
                                        data-orig="<?php echo esc_attr( $seo_title ); ?>"
                                        oninput="rmsBulkCount(this,'title',40,65)">
                                    <div class="rankbix-seo-char-count <?php echo ( $tl >= 40 && $tl <= 65 ) ? 'good' : ( $tl > 65 ? 'bad' : ( $tl > 0 ? 'warn' : '' ) ); ?>">
                                        <span class="rankbix-seo-cc"><?php echo esc_html( (string) $tl ); ?></span>/65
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
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-bulk&type=' . $type . '&paged=' . $pg . '&post_status=' . $status . '&per_page=' . $per_page . ( $search ? '&s=' . rawurlencode( $search ) : '' ) . ( $seo_state ? '&seo_state=' . $seo_state : '' ) ) ); ?>" class="rankbix-seo-page-link<?php echo esc_attr( $active ); ?>">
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
            <?php endif; ?>
        </div>
        <?php
        $this->render_footer();
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

    private function quick_score( WP_Post $post, string $title, string $desc, string $kw ): int {
        if ( ! $kw ) {
            return 0;
        }
        $score = 0;
        $kw_l  = strtolower( $kw );
        if ( false !== strpos( strtolower( $title ), $kw_l ) ) {
            $score += 20;
        }
        if ( false !== strpos( strtolower( $desc ), $kw_l ) ) {
            $score += 20;
        }
        if ( $title && strlen( $title ) >= 40 && strlen( $title ) <= 65 ) {
            $score += 15;
        }
        if ( $desc && strlen( $desc ) >= 120 && strlen( $desc ) <= 160 ) {
            $score += 15;
        }
        if ( false !== strpos( strtolower( $post->post_name ), str_replace( ' ', '-', $kw_l ) ) ) {
            $score += 10;
        }
        if ( has_post_thumbnail( $post ) ) {
            $score += 10;
        }
        if ( str_word_count( wp_strip_all_tags( $post->post_content ) ) >= 300 ) {
            $score += 10;
        }
        return min( 100, $score );
    }
}
