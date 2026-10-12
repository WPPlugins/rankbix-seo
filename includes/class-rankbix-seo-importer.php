<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RankBixSEO_Importer {

    public function __construct() {
        add_action( 'admin_menu',                 [ $this, 'add_menu' ] );
        add_action( 'admin_enqueue_scripts',      [ $this, 'enqueue' ] );
        add_action( 'wp_ajax_rankbix_seo_import_preview', [ $this, 'ajax_preview' ] );
        add_action( 'wp_ajax_rankbix_seo_import_run',     [ $this, 'ajax_run' ] );
    }

    public function add_menu(): void {
        add_submenu_page(
            null,
            __( 'Import SEO Data', 'rankbix-seo' ),
            __( 'Import SEO Data', 'rankbix-seo' ),
            'manage_options',
            'rankbix-seo-import',
            [ $this, 'render_page' ]
        );
    }

    public function enqueue( string $hook ): void {
        if ( 'rank-bix-seo_page_rankbix-seo-import' !== $hook && 'rank-bix-seo_page_rankbix-seo-content' !== $hook ) {
            return;
        }
        wp_enqueue_style( 'rankbix-seo-admin', RANKBIX_SEO_URL . 'assets/css/admin.css', [], RANKBIX_SEO_VERSION );
        wp_enqueue_script( 'rankbix-seo-importer', RANKBIX_SEO_URL . 'assets/js/importer.js', [], RANKBIX_SEO_VERSION, true );
        wp_localize_script( 'rankbix-seo-importer', 'rankbixSeoImportData', [
            'nonce' => wp_create_nonce( 'rankbix_seo_import' ),
        ] );
    }

    private function detect(): array {
        global $wpdb;
        $available = [];
		
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$yoast_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s",
				'_yoast_wpseo_title'
			)
		);
        if ( $yoast_count > 0 ) {
            $available['yoast'] = [
                'label'  => __( 'Yoast SEO', 'rankbix-seo' ),
                'count'  => $yoast_count,
                'fields' => [ 'title', 'description', 'focus keyword', 'canonical', 'noindex', 'OG image' ],
            ];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rm_count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s",
                'rank_math_title'
            )
        );
        if ( $rm_count > 0 ) {
            $available['rankmath'] = [
                'label'  => __( 'Rank Math', 'rankbix-seo' ),
                'count'  => $rm_count,
                'fields' => [ 'title', 'description', 'focus keyword', 'canonical', 'noindex', 'OG image', 'FAQ', 'schema' ],
            ];
        }

        $aioseo_table = esc_sql( $wpdb->prefix . 'aioseo_posts' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $aioseo_exists = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s',
                $aioseo_table
            )
        );
        if ( $aioseo_exists > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $aioseo_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$aioseo_table}`" );
            $available['aioseo'] = [
                'label'  => __( 'All in One SEO', 'rankbix-seo' ),
                'count'  => $aioseo_count,
                'fields' => [ 'title', 'description', 'focus keyword', 'canonical', 'noindex' ],
            ];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $sp_count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s",
                '_seopress_titles_title'
            )
        );
        if ( $sp_count > 0 ) {
            $available['seopress'] = [
                'label'  => __( 'SEOPress', 'rankbix-seo' ),
                'count'  => $sp_count,
                'fields' => [ 'title', 'description', 'focus keyword', 'canonical', 'noindex', 'nofollow' ],
            ];
        }

        return $available;
    }

    public function ajax_preview(): void {
        check_ajax_referer( 'rankbix_seo_import', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Unauthorized', 'rankbix-seo' ) ); }
        $source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
        wp_send_json_success( [ 'sample' => $this->get_sample( $source, 5 ) ] );
    }

    public function ajax_run(): void {
        check_ajax_referer( 'rankbix_seo_import', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( __( 'Unauthorized', 'rankbix-seo' ) ); }
        $source    = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
        $overwrite = isset( $_POST['overwrite'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['overwrite'] ) );
        wp_send_json_success( $this->run_import( $source, $overwrite ) );
    }

    private function get_sample( string $source, int $limit = 5 ): array {
        global $wpdb;

        if ( $source === 'yoast' ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT pm.post_id,
                    MAX(CASE WHEN pm.meta_key='_yoast_wpseo_title' THEN pm.meta_value END) as title,
                    MAX(CASE WHEN pm.meta_key='_yoast_wpseo_metadesc' THEN pm.meta_value END) as description,
                    MAX(CASE WHEN pm.meta_key='_yoast_wpseo_focuskw' THEN pm.meta_value END) as focuskw,
                    p.post_title
                FROM {$wpdb->postmeta} pm
                JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key IN ('_yoast_wpseo_title','_yoast_wpseo_metadesc','_yoast_wpseo_focuskw')
                AND p.post_status = 'publish'
                GROUP BY pm.post_id
                LIMIT %d",
                $limit
            ) );
        } elseif ( $source === 'rankmath' ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT pm.post_id,
                    MAX(CASE WHEN pm.meta_key='rank_math_title' THEN pm.meta_value END) as title,
                    MAX(CASE WHEN pm.meta_key='rank_math_description' THEN pm.meta_value END) as description,
                    MAX(CASE WHEN pm.meta_key='rank_math_focus_keyword' THEN pm.meta_value END) as focuskw,
                    p.post_title
                FROM {$wpdb->postmeta} pm
                JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key IN ('rank_math_title','rank_math_description','rank_math_focus_keyword')
                AND p.post_status = 'publish'
                GROUP BY pm.post_id
                LIMIT %d",
                $limit
            ) );
        } elseif ( $source === 'aioseo' ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT a.post_id, a.title, a.description, a.keyphrases, p.post_title
                FROM {$wpdb->prefix}aioseo_posts a
                JOIN {$wpdb->posts} p ON p.ID = a.post_id
                WHERE p.post_status = 'publish'
                LIMIT %d",
                $limit
            ) );
            foreach ( $results as &$r ) {
                if ( ! empty( $r->keyphrases ) ) {
                    $kp = json_decode( $r->keyphrases, true );
                    $r->focuskw = $kp['focus']['keyphrase'] ?? '';
                }
            }
            unset( $r );
        } elseif ( $source === 'seopress' ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT pm.post_id,
                    MAX(CASE WHEN pm.meta_key='_seopress_titles_title' THEN pm.meta_value END) as title,
                    MAX(CASE WHEN pm.meta_key='_seopress_titles_desc' THEN pm.meta_value END) as description,
                    MAX(CASE WHEN pm.meta_key='_seopress_analysis_target_kw' THEN pm.meta_value END) as focuskw,
                    p.post_title
                FROM {$wpdb->postmeta} pm
                JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key IN ('_seopress_titles_title','_seopress_titles_desc','_seopress_analysis_target_kw')
                AND p.post_status = 'publish'
                GROUP BY pm.post_id
                LIMIT %d",
                $limit
            ) );
        } else {
            return [];
        }

        $rows = [];
        foreach ( $results ?? [] as $r ) {
            $rows[] = [
                'post_id'    => (int) $r->post_id,
                'post_title' => $r->post_title,
                'title'      => $this->resolve_tokens( $r->title ?? '', (int) $r->post_id ),
                'desc'       => $r->description ?? '',
                'focuskw'    => $r->focuskw ?? '',
            ];
        }
        return $rows;
    }

    private function run_import( string $source, bool $overwrite ): array {
        global $wpdb;

        if ( $source === 'aioseo' ) return $this->import_aioseo( $overwrite );
        if ( $source === 'seopress' ) return $this->import_seopress( $overwrite );

        $map = [
            'yoast' => [
                'title'     => '_yoast_wpseo_title',
                'desc'      => '_yoast_wpseo_metadesc',
                'focuskw'   => '_yoast_wpseo_focuskw',
                'canonical' => '_yoast_wpseo_canonical',
                'noindex'   => '_yoast_wpseo_meta-robots-noindex',
                'og_image'  => '_yoast_wpseo_opengraph-image-id',
            ],
            'rankmath' => [
                'title'     => 'rank_math_title',
                'desc'      => 'rank_math_description',
                'focuskw'   => 'rank_math_focus_keyword',
                'canonical' => 'rank_math_canonical_url',
                'noindex'   => 'rank_math_robots',
                'og_image'  => 'rank_math_facebook_image_id',
            ],
        ];

        if ( ! isset( $map[ $source ] ) ) return [ 'imported' => 0, 'skipped' => 0, 'error' => 'Unknown source' ];
        $keys = $map[ $source ];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $post_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s",
            $keys['title']
        ) );

        $imported = 0;
        $skipped  = 0;
        $errors   = 0;

        foreach ( $post_ids as $post_id ) {
            $post_id = (int) $post_id;
            try {
                $src_title = get_post_meta( $post_id, $keys['title'], true );
                if ( $src_title ) {
                    $src_title = $this->resolve_tokens( $src_title, $post_id );
                    if ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_title', true ) ) {
                        update_post_meta( $post_id, '_rankbix_seo_title', sanitize_text_field( $src_title ) );
                    }
                }

                $src_desc = get_post_meta( $post_id, $keys['desc'], true );
                if ( $src_desc && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_description', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_description', sanitize_textarea_field( $src_desc ) );
                }

                $src_kw = get_post_meta( $post_id, $keys['focuskw'], true );
                if ( $src_kw && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_focus_keyword', true ) ) ) {
                    if ( $source === 'rankmath' ) $src_kw = explode( ',', $src_kw )[0];
                    update_post_meta( $post_id, '_rankbix_seo_focus_keyword', sanitize_text_field( $src_kw ) );
                }

                $src_can = get_post_meta( $post_id, $keys['canonical'], true );
                if ( $src_can && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_canonical', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_canonical', esc_url_raw( $src_can ) );
                }

                $src_noindex = get_post_meta( $post_id, $keys['noindex'], true );
                $is_noindex  = false;
                if ( $source === 'yoast' )    $is_noindex = $src_noindex === '1';
                if ( $source === 'rankmath' ) {
                    $is_noindex = is_array( $src_noindex )
                        ? in_array( 'noindex', $src_noindex, true )
                        : false !== strpos( (string) $src_noindex, 'noindex' );
                }
                if ( $is_noindex && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_noindex', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_noindex', '1' );
                }

                $imported++;
            } catch ( \Throwable $e ) {
                $errors++;
            }
        }

        return [ 'imported' => $imported, 'skipped' => $skipped, 'errors' => $errors, 'total' => count( $post_ids ) ];
    }

    private function import_aioseo( bool $overwrite ): array {
        global $wpdb;
        $table    = esc_sql( $wpdb->prefix . 'aioseo_posts' );
        $imported = 0;
        $offset   = 0;
        $batch    = 100;

        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_results(
                $wpdb->prepare( "SELECT post_id, title, description, keyphrases FROM `{$table}` LIMIT %d OFFSET %d", $batch, $offset ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            );
            foreach ( $results as $row ) {
                $post_id = (int) $row->post_id;
                if ( $row->title && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_title', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_title', sanitize_text_field( $row->title ) );
                }
                if ( $row->description && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_description', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_description', sanitize_textarea_field( $row->description ) );
                }
                if ( ! empty( $row->keyphrases ) ) {
                    $kp = json_decode( $row->keyphrases, true );
                    $kw = $kp['focus']['keyphrase'] ?? '';
                    if ( $kw && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_focus_keyword', true ) ) ) {
                        update_post_meta( $post_id, '_rankbix_seo_focus_keyword', sanitize_text_field( $kw ) );
                    }
                }
                $imported++;
            }
            $offset += $batch;
        } while ( count( $results ) === $batch );

        return [ 'imported' => $imported, 'skipped' => 0, 'errors' => 0, 'total' => $imported ];
    }

    private function import_seopress( bool $overwrite ): array {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $post_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s",
            '_seopress_titles_title'
        ) );

        $imported = 0;
        $errors   = 0;

        foreach ( $post_ids as $post_id ) {
            $post_id = (int) $post_id;
            try {
                $src_title = get_post_meta( $post_id, '_seopress_titles_title', true );
                if ( $src_title ) {
                    $src_title = $this->resolve_tokens( $src_title, $post_id );
                    if ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_title', true ) ) {
                        update_post_meta( $post_id, '_rankbix_seo_title', sanitize_text_field( $src_title ) );
                    }
                }

                $src_desc = get_post_meta( $post_id, '_seopress_titles_desc', true );
                if ( $src_desc && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_description', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_description', sanitize_textarea_field( $src_desc ) );
                }

                $src_kw = get_post_meta( $post_id, '_seopress_analysis_target_kw', true );
                if ( $src_kw && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_focus_keyword', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_focus_keyword', sanitize_text_field( $src_kw ) );
                }

                $src_can = get_post_meta( $post_id, '_seopress_robots_canonical', true );
                if ( $src_can && ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_canonical', true ) ) ) {
                    update_post_meta( $post_id, '_rankbix_seo_canonical', esc_url_raw( $src_can ) );
                }

                // SEOPress: 'yes' means noindex (opposite of most plugins)
                if ( get_post_meta( $post_id, '_seopress_robots_index', true ) === 'yes' ) {
                    if ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_noindex', true ) ) {
                        update_post_meta( $post_id, '_rankbix_seo_noindex', '1' );
                    }
                }

                // SEOPress: 'yes' means nofollow
                if ( get_post_meta( $post_id, '_seopress_robots_follow', true ) === 'yes' ) {
                    if ( $overwrite || ! get_post_meta( $post_id, '_rankbix_seo_nofollow', true ) ) {
                        update_post_meta( $post_id, '_rankbix_seo_nofollow', '1' );
                    }
                }

                $imported++;
            } catch ( \Throwable $e ) {
                $errors++;
            }
        }

        return [ 'imported' => $imported, 'skipped' => 0, 'errors' => $errors, 'total' => count( $post_ids ) ];
    }

    private function resolve_tokens( string $text, int $post_id ): string {
        $post = get_post( $post_id );
        if ( ! $post ) return $text;
        $sep  = get_option( 'rankbix_seo_separator', '&ndash;' );
        return trim( str_replace(
            [ '%%title%%', '%%sitename%%', '%%sep%%', '%%page%%', '%%currentyear%%', '%title%', '%sitename%', '%sep%' ],
            [ $post->post_title, get_bloginfo( 'name' ), $sep, '', gmdate( 'Y' ), $post->post_title, get_bloginfo( 'name' ), $sep ],
            $text
        ) );
    }

    public function render_page(): void {
        wp_safe_redirect( admin_url( 'admin.php?page=rankbix-seo-content&tab=import' ) );
        exit;
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public static function render_tab(): void {
        $instance  = new self();
        $available = $instance->detect();
        ?>

        <?php if ( empty( $available ) ): ?>
        <div class="rankbix-seo-import-empty">
            <div class="rankbix-seo-import-title"><?php esc_html_e( 'No importable data found', 'rankbix-seo' ); ?></div>
            <div class="rankbix-seo-import-desc"><?php esc_html_e( 'Yoast SEO, Rank Math, All in One SEO, or SEOPress post meta was not detected in your database.', 'rankbix-seo' ); ?></div>
        </div>
        <?php else: ?>

        <div class="rankbix-seo-import-grid">
            <?php foreach ( $available as $source => $info ): ?>
            <div class="rankbix-seo-import-card">
                <div class="rankbix-seo-mb-sm">
                    <div class="rankbix-seo-import-source"><?php echo esc_html( $info['label'] ); ?></div>
                    <div class="rankbix-seo-import-count"><?php echo esc_html( number_format_i18n( $info['count'] ) ); ?> <?php esc_html_e( 'posts with SEO data found', 'rankbix-seo' ); ?></div>
                </div>
                <div class="rankbix-seo-import-note--muted">
                    <strong><?php esc_html_e( 'Imports:', 'rankbix-seo' ); ?></strong> <?php echo esc_html( implode( ', ', $info['fields'] ) ); ?>
                </div>
                <label class="rankbix-seo-import-label">
                    <input type="checkbox" id="rankbix_seo_overwrite_<?php echo esc_attr( $source ); ?>">
                    <span><?php esc_html_e( 'Overwrite existing RankBix SEO data', 'rankbix-seo' ); ?></span>
                </label>
                <div class="rankbix-seo-flex">
                    <button type="button" class="button" onclick="rmsImportPreview('<?php echo esc_js( $source ); ?>')"><?php esc_html_e( 'Preview', 'rankbix-seo' ); ?></button>
                    <button type="button" class="button button-primary" onclick="rmsImportRun('<?php echo esc_js( $source ); ?>','<?php echo esc_js( $info['label'] ); ?>')">
                        <?php
                        /* translators: %s: plugin name e.g. "Yoast SEO" */
                        printf( esc_html__( 'Import from %s', 'rankbix-seo' ), esc_html( $info['label'] ) );
                        ?>
                    </button>
                </div>
                <div id="rankbix_seo_import_preview_<?php echo esc_attr( $source ); ?>" class="rankbix-seo-import-preview"></div>
                <div id="rankbix_seo_import_result_<?php echo esc_attr( $source ); ?>" class="rankbix-seo-import-result"></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
}
