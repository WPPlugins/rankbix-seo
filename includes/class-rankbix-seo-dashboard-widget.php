<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_DashboardWidget {

    public function __construct() {
        add_action( 'wp_dashboard_setup', [ $this, 'register_widget' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_styles' ] );
    }

    public function enqueue_styles( string $hook ): void {
        if ( $hook !== 'index.php' || ! current_user_can( 'manage_options' ) ) return;
        wp_register_style( 'rankbix-seo-dashboard-widget', false, [], RANKBIX_SEO_VERSION );
        wp_enqueue_style( 'rankbix-seo-dashboard-widget' );
        wp_add_inline_style( 'rankbix-seo-dashboard-widget', $this->widget_css() );
    }

    public function register_widget(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;

        $title = '<img src="' . esc_url( RANKBIX_SEO_URL . 'assets/images/rankbix-favicon.svg' ) . '"
                       width="16" height="16"
                       style="vertical-align:middle;margin-right:5px;position:relative;top:-1px"
                       alt=""> '
               . esc_html__( 'Rank Bix SEO Overview', 'rankbix-seo' );

        wp_add_dashboard_widget(
            'rankbix_seo_overview',
            $title,
            [ $this, 'render_widget' ]
        );
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public function render_widget(): void {
        $alerts   = $this->get_alerts();
        $is_clean = empty( $alerts );
        ?>
        <div class="rankbix-dw">

            <!-- SEO Health -->
            <div class="rankbix-dw-section rankbix-dw-section--health">
                <?php if ( $is_clean ) : ?>
                    <div class="rankbix-dw-health-ok">
                        <span class="rankbix-dw-health-icon"><?php echo wp_kses_post( RankBixSEO_Icons::get( 'check', 'rbp-inline-icon' ) ); ?></span>
                        <?php esc_html_e( 'SEO health looks good. No critical issues found.', 'rankbix-seo' ); ?>
                    </div>
                <?php else : ?>
                    <div class="rankbix-dw-health-label"><?php esc_html_e( 'Issues to fix:', 'rankbix-seo' ); ?></div>
                    <ul class="rankbix-dw-alerts">
                        <?php foreach ( $alerts as $alert ) : ?>
                            <li>
                                <span class="rankbix-dw-dot rankbix-dw-dot--red"></span>
                                <a href="<?php echo esc_url( $alert['href'] ); ?>"><?php echo esc_html( $alert['label'] ); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <!-- Pro: SEO Score Overview (injected by pro module) -->
            <?php do_action( 'rankbix_seo_dashboard_score_section' ); ?>

            <!-- Free: SEO Coverage -->
            <?php $this->render_coverage_section(); ?>

            <!-- Pro: Analytics / GSC (injected by pro module) -->
            <?php do_action( 'rankbix_seo_dashboard_analytics_section' ); ?>

            <!-- Free: 404 Monitor + Redirections -->
            <?php $this->render_monitor_sections(); ?>

            <!-- Quick links -->
            <div class="rankbix-dw-links">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-settings#general' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm">
                    <?php esc_html_e( 'Settings', 'rankbix-seo' ); ?>
                </a>
                <?php if ( rankbix_seo_module( 'redirections' ) ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-redirections' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm">
                    <?php esc_html_e( 'Redirections', 'rankbix-seo' ); ?>
                </a>
                <?php endif; ?>
                <?php if ( rankbix_seo_module( '404_monitor' ) ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-404-monitor' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm">
                    <?php esc_html_e( '404 Monitor', 'rankbix-seo' ); ?>
                </a>
                <?php endif; ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-content' ) ); ?>" class="rankbix-seo-btn rankbix-seo-sm">
                    <?php esc_html_e( 'Bulk SEO', 'rankbix-seo' ); ?>
                </a>
                <?php foreach ( apply_filters( 'rankbix_seo_dashboard_quick_links', [] ) as $link ) : ?>
                    <?php if ( empty( $link['href'] ) || empty( $link['label'] ) ) continue; ?>
                    <a href="<?php echo esc_url( $link['href'] ); ?>" class="rankbix-seo-btn rankbix-seo-sm">
                        <?php echo esc_html( $link['label'] ); ?>
                    </a>
                <?php endforeach; ?>
            </div>

        </div>

        <!-- Footer -->
        <?php
        $support_url = apply_filters( 'rankbix_seo_support_url', 'https://wordpress.org/support/plugin/rankbix-seo/' );
        $show_go_pro = apply_filters( 'rankbix_seo_show_go_pro_link', true );
        ?>
        <div class="rankbix-dw-footer">
            <a href="https://rankbix.com/docs" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e( 'Docs', 'rankbix-seo' ); ?> <span class="dashicons dashicons-external" style="font-size:13px;line-height:1.4;vertical-align:middle"></span>
            </a>
            <a href="<?php echo esc_url( $support_url ); ?>" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e( 'Support', 'rankbix-seo' ); ?> <span class="dashicons dashicons-external" style="font-size:13px;line-height:1.4;vertical-align:middle"></span>
            </a>
            <?php if ( $show_go_pro ) : ?>
            <a href="https://rankbix.com/pricing/" target="_blank" rel="noopener noreferrer" style="color:#7c3aed;font-weight:600;">
                <?php esc_html_e( 'Go Pro', 'rankbix-seo' ); ?> <span class="dashicons dashicons-external" style="font-size:13px;line-height:1.4;vertical-align:middle"></span>
            </a>
            <?php endif; ?>
        </div>
        <?php
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

    // -------------------------------------------------------------------------
    // SEO Coverage section (free)
    // -------------------------------------------------------------------------

    private function get_coverage_data(): array {
        $cache_key = 'rankbix_seo_dw_cov_v2';
        $cached    = get_transient( $cache_key );
        if ( false !== $cached && is_array( $cached ) ) return $cached;

        global $wpdb;
        $types = RankBixSEO_Indexing::scored_post_types(); // same posts as the dashboard and reports
        if ( empty( $types ) ) return [];

        $ph = implode( ',', array_fill( 0, count( $types ), '%s' ) );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT p.ID) AS total,
                        SUM(CASE WHEN COALESCE(pt.meta_value,'') != '' THEN 1 ELSE 0 END) AS has_title,
                        SUM(CASE WHEN COALESCE(pd.meta_value,'') != '' THEN 1 ELSE 0 END) AS has_desc,
                        SUM(CASE WHEN COALESCE(pk.meta_value,'') != '' THEN 1 ELSE 0 END) AS has_kw
                 FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pt ON pt.post_id = p.ID AND pt.meta_key = '_rankbix_seo_title'
                 LEFT JOIN {$wpdb->postmeta} pd ON pd.post_id = p.ID AND pd.meta_key = '_rankbix_seo_description'
                 LEFT JOIN {$wpdb->postmeta} pk ON pk.post_id = p.ID AND pk.meta_key = '_rankbix_seo_focus_keyword'
                 WHERE p.post_status = 'publish' AND p.post_type IN ({$ph})",
                ...$types
            )
        );
        // phpcs:enable

        $result = [
            'total'     => (int) ( $row->total     ?? 0 ),
            'has_title' => (int) ( $row->has_title ?? 0 ),
            'has_desc'  => (int) ( $row->has_desc  ?? 0 ),
            'has_kw'    => (int) ( $row->has_kw    ?? 0 ),
        ];
        set_transient( $cache_key, $result, HOUR_IN_SECONDS );
        return $result;
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    private function render_coverage_section(): void {
        $cov = $this->get_coverage_data();
        if ( empty( $cov ) || $cov['total'] < 1 ) return;

        $total     = $cov['total'];
        $no_title  = $total - $cov['has_title'];
        $no_kw     = $total - $cov['has_kw'];
        $bulk_url  = admin_url( 'admin.php?page=rankbix-seo-content' );
        ?>
        <div class="rankbix-dw-section">
            <div class="rankbix-dw-section-head">
                <span class="rankbix-dw-section-title"><?php esc_html_e( 'SEO Coverage', 'rankbix-seo' ); ?></span>
                <a href="<?php echo esc_url( $bulk_url ); ?>" class="rankbix-dw-section-link"><?php esc_html_e( 'Bulk SEO →', 'rankbix-seo' ); ?></a>
            </div>
            <ul class="rankbix-dw-rows">
                <li>
                    <span class="rankbix-dw-dot rankbix-dw-dot--green"></span>
                    <a href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>"><?php esc_html_e( 'Posts with SEO title set', 'rankbix-seo' ); ?></a>
                    <span class="rankbix-dw-row-count"><?php echo esc_html( number_format_i18n( $cov['has_title'] ) ); ?></span>
                </li>
                <?php if ( $no_title > 0 ) : ?>
                <li>
                    <span class="rankbix-dw-dot rankbix-dw-dot--red"></span>
                    <a href="<?php echo esc_url( $bulk_url ); ?>"><?php esc_html_e( 'Missing SEO title', 'rankbix-seo' ); ?></a>
                    <span class="rankbix-dw-row-count rankbix-dw-row-count--warn"><?php echo esc_html( number_format_i18n( $no_title ) ); ?></span>
                </li>
                <?php endif; ?>
                <li>
                    <span class="rankbix-dw-dot rankbix-dw-dot--grey"></span>
                    <a href="<?php echo esc_url( $bulk_url ); ?>"><?php esc_html_e( 'Posts without a focus keyphrase', 'rankbix-seo' ); ?></a>
                    <span class="rankbix-dw-row-count <?php echo $no_kw > 0 ? 'rankbix-dw-row-count--warn' : ''; ?>"><?php echo esc_html( number_format_i18n( $no_kw ) ); ?></span>
                </li>
            </ul>
        </div>
        <?php
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

    // -------------------------------------------------------------------------
    // 404 Monitor + Redirections sections (free)
    // -------------------------------------------------------------------------

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    private function render_monitor_sections(): void {
        global $wpdb;

        // 404 Monitor
        if ( rankbix_seo_module( '404_monitor' ) ) {
            $table_404  = $wpdb->prefix . 'rankbix_seo_404_log';
            $cache_404  = get_transient( 'rankbix_seo_dw_404_stats' );
            if ( false === $cache_404 ) {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $cache_404 = [
                    'url_count' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table_404}`" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
                    'hit_total' => (int) $wpdb->get_var( "SELECT COALESCE(SUM(hit_count),0) FROM `{$table_404}`" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
                ];
                // phpcs:enable
                set_transient( 'rankbix_seo_dw_404_stats', $cache_404, 5 * MINUTE_IN_SECONDS );
            }
            $url_count = $cache_404['url_count'];
            $hit_total = $cache_404['hit_total'];
            ?>
            <div class="rankbix-dw-section">
                <div class="rankbix-dw-section-head">
                    <span class="rankbix-dw-section-title"><?php esc_html_e( '404 Monitor', 'rankbix-seo' ); ?></span>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-404-monitor' ) ); ?>" class="rankbix-dw-section-link"><?php esc_html_e( 'View →', 'rankbix-seo' ); ?></a>
                </div>
                <div class="rankbix-dw-metrics">
                    <div class="rankbix-dw-metric">
                        <span class="rankbix-dw-metric-val <?php echo $url_count > 0 ? 'rankbix-dw-metric-val--warn' : ''; ?>"><?php echo esc_html( number_format_i18n( $url_count ) ); ?></span>
                        <span class="rankbix-dw-metric-lbl"><?php esc_html_e( 'Log Count', 'rankbix-seo' ); ?></span>
                    </div>
                    <div class="rankbix-dw-metric">
                        <span class="rankbix-dw-metric-val <?php echo $hit_total > 0 ? 'rankbix-dw-metric-val--warn' : ''; ?>"><?php echo esc_html( number_format_i18n( $hit_total ) ); ?></span>
                        <span class="rankbix-dw-metric-lbl"><?php esc_html_e( 'URL Hits', 'rankbix-seo' ); ?></span>
                    </div>
                </div>
            </div>
            <?php
        }

        // Redirections
        if ( rankbix_seo_module( 'redirections' ) && get_option( 'rankbix_seo_redirects_table_ready' ) ) {
            $table_red  = $wpdb->prefix . 'rankbix_seo_redirects';
            $cache_red  = get_transient( 'rankbix_seo_dw_redirect_stats' );
            if ( false === $cache_red ) {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $cache_red = [
                    'red_count' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table_red}` WHERE enabled = %d", 1 ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
                    'red_hits'  => (int) $wpdb->get_var( "SELECT COALESCE(SUM(hit_count),0) FROM `{$table_red}`" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
                ];
                // phpcs:enable
                set_transient( 'rankbix_seo_dw_redirect_stats', $cache_red, 5 * MINUTE_IN_SECONDS );
            }
            $red_count = $cache_red['red_count'];
            $red_hits  = $cache_red['red_hits'];
            ?>
            <div class="rankbix-dw-section">
                <div class="rankbix-dw-section-head">
                    <span class="rankbix-dw-section-title"><?php esc_html_e( 'Redirections', 'rankbix-seo' ); ?></span>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-redirections' ) ); ?>" class="rankbix-dw-section-link"><?php esc_html_e( 'View →', 'rankbix-seo' ); ?></a>
                </div>
                <div class="rankbix-dw-metrics">
                    <div class="rankbix-dw-metric">
                        <span class="rankbix-dw-metric-val"><?php echo esc_html( number_format_i18n( $red_count ) ); ?></span>
                        <span class="rankbix-dw-metric-lbl"><?php esc_html_e( 'Redirection Count', 'rankbix-seo' ); ?></span>
                    </div>
                    <div class="rankbix-dw-metric">
                        <span class="rankbix-dw-metric-val"><?php echo esc_html( number_format_i18n( $red_hits ) ); ?></span>
                        <span class="rankbix-dw-metric-lbl"><?php esc_html_e( 'Redirection Hits', 'rankbix-seo' ); ?></span>
                    </div>
                </div>
            </div>
            <?php
        }
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

    // -------------------------------------------------------------------------
    // Alerts
    // -------------------------------------------------------------------------

    private function get_alerts(): array {
        $alerts = [];

        if ( ! get_option( 'blog_public' ) ) {
            $alerts[] = [
                'label' => __( 'Search engines are blocked', 'rankbix-seo' ),
                'href'  => admin_url( 'options-reading.php' ),
            ];
        }

        if ( get_option( 'permalink_structure' ) === '' ) {
            $alerts[] = [
                'label' => __( 'Plain permalinks hurt SEO', 'rankbix-seo' ),
                'href'  => admin_url( 'options-permalink.php' ),
            ];
        }

        $conflicts = [
            'wordpress-seo/wp-seo.php'                            => 'Yoast SEO',
            'seo-by-rank-math/rank-math.php'                      => 'Rank Math',
            'all-in-one-seo-pack/all_in_one_seo_pack.php'         => 'All in One SEO',
        ];
        if ( ! function_exists( 'is_plugin_active' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        foreach ( $conflicts as $file => $name ) {
            if ( is_plugin_active( $file ) ) {
                $alerts[] = [
                    'label' => sprintf(
                        /* translators: %s: conflicting plugin name */
                        __( '%s is also active (duplicate meta tags)', 'rankbix-seo' ),
                        $name
                    ),
                    'href'  => admin_url( 'plugins.php' ),
                ];
                break;
            }
        }

        $home_title_missing = false;
        if ( get_option( 'show_on_front' ) === 'page' ) {
            $home_page_id = (int) get_option( 'page_on_front' );
            if ( $home_page_id && ! get_post_meta( $home_page_id, '_rankbix_seo_title', true ) ) {
                $home_title_missing = true;
                $edit_url = get_edit_post_link( $home_page_id, 'raw' ) ?: admin_url( 'admin.php?page=rankbix-seo-settings#general' );
            }
        } else {
            if ( ! get_option( 'rankbix_seo_home_title' ) ) {
                $home_title_missing = true;
                $edit_url = admin_url( 'admin.php?page=rankbix-seo-settings#general' );
            }
        }
        if ( $home_title_missing ) {
            $alerts[] = [
                'label' => __( 'Homepage SEO title is not set', 'rankbix-seo' ),
                'href'  => $edit_url,
            ];
        }

        if ( ! rankbix_seo_module( 'sitemap' ) ) {
            $alerts[] = [
                'label' => __( 'XML sitemap is disabled', 'rankbix-seo' ),
                'href'  => RankBixSEO_Admin::guide_url( 'sitemap' ), // Features toggle, highlighted
            ];
        }

        return $alerts;
    }

    // -------------------------------------------------------------------------
    // CSS
    // -------------------------------------------------------------------------

    private function widget_css(): string {
        return '
/* Rank Bix SEO Dashboard Widget */
#rankbix_seo_overview .inside { padding: 0; margin: 0; }
#rankbix_seo_overview .hndle { display: inline; }

.rankbix-dw { padding: 0; }

/* Section layout  -  mirrors Rank Math sections */
.rankbix-dw-section {
    padding: 12px 14px;
    border-bottom: 1px solid #f0f0f0;
}
.rankbix-dw-section--health { padding-bottom: 10px; }
.rankbix-dw-section:last-of-type { border-bottom: none; }

/* Section header */
.rankbix-dw-section-head {
    display: flex; align-items: center; gap: 6px;
    margin-bottom: 10px;
}
.rankbix-dw-section-title {
    font-size: 13px; font-weight: 600; color: #1d2327;
    flex: 1;
}
.rankbix-dw-section-link {
    font-size: 12px; color: #016AEA; text-decoration: none; margin-left: auto;
    white-space: nowrap;
}
.rankbix-dw-section-link:hover { text-decoration: underline; }

/* Metrics grid  -  2 columns like Rank Math */
.rankbix-dw-metrics {
    display: flex; gap: 0;
    border: 1px solid #e5e5e5; border-radius: 4px; overflow: hidden;
}
.rankbix-dw-metric {
    flex: 1; display: flex; flex-direction: column; align-items: flex-start;
    padding: 10px 14px; border-right: 1px solid #e5e5e5;
}
.rankbix-dw-metric:last-child { border-right: none; }
.rankbix-dw-metric-val {
    font-size: 20px; font-weight: 700; color: #1d2327; line-height: 1.2;
}
.rankbix-dw-metric-val--warn { color: #d63638; }
.rankbix-dw-metric-lbl {
    font-size: 11px; color: #787c82; margin-top: 2px;
}

/* Coverage + Score rows  -  Yoast-style list */
.rankbix-dw-rows {
    margin: 0; padding: 0; list-style: none;
}
.rankbix-dw-rows li {
    display: flex; align-items: center; gap: 8px;
    padding: 4px 0; font-size: 13px; color: #1d2327;
}
.rankbix-dw-rows li a { color: #1d2327; text-decoration: none; flex: 1; }
.rankbix-dw-rows li a:hover { color: #016AEA; }
.rankbix-dw-row-count {
    font-weight: 600; font-size: 13px; color: #1d2327;
    margin-left: auto; white-space: nowrap;
}
.rankbix-dw-row-count--warn { color: #d63638; }

/* Score bar */
.rankbix-dw-score-bar {
    display: flex; height: 8px; border-radius: 4px;
    overflow: hidden; background: #e5e5e5; margin-bottom: 10px;
}
.rankbix-dw-bar-good { background: #27ae60; }
.rankbix-dw-bar-ok   { background: #e67e22; }
.rankbix-dw-bar-poor { background: #d63638; }

/* Dot indicators */
.rankbix-dw-dot {
    display: inline-block; width: 10px; height: 10px;
    border-radius: 50%; flex-shrink: 0;
}
.rankbix-dw-dot--green  { background: #27ae60; }
.rankbix-dw-dot--orange { background: #e67e22; }
.rankbix-dw-dot--red    { background: #d63638; }
.rankbix-dw-dot--grey   { background: #bdc3c7; }

/* Analytics 2x2 grid */
.rankbix-dw-analytics-grid {
    display: grid; grid-template-columns: 1fr 1fr;
    gap: 0; border: 1px solid #e5e5e5; border-radius: 4px; overflow: hidden;
}
.rankbix-dw-analytics-metric {
    display: flex; flex-direction: column; align-items: flex-start;
    padding: 10px 14px; border-right: 1px solid #e5e5e5;
    border-bottom: 1px solid #e5e5e5;
}
.rankbix-dw-analytics-metric:nth-child(2n) { border-right: none; }
.rankbix-dw-analytics-metric:nth-last-child(-n+2) { border-bottom: none; }
.rankbix-dw-analytics-val {
    font-size: 18px; font-weight: 700; color: #1d2327; line-height: 1.2;
}
.rankbix-dw-analytics-lbl {
    font-size: 11px; color: #787c82; margin-top: 2px;
}
.rankbix-dw-connect-msg {
    font-size: 12px; color: #50575e; margin: 0;
}
.rankbix-dw-connect-msg a { color: #016AEA; text-decoration: none; }
.rankbix-dw-connect-msg a:hover { text-decoration: underline; }

/* Health section */
.rankbix-dw-health-ok {
    display: flex; align-items: center; gap: 7px;
    background: #f0faf4; border: 1px solid #c3e6cb;
    border-radius: 4px; padding: 8px 12px;
    color: #1a7f37; font-size: 13px; font-weight: 500;
}
.rankbix-dw-health-icon {
    font-size: 16px; font-weight: 700; color: #1a7f37;
}
.rankbix-dw-health-label {
    font-size: 12px; font-weight: 600; color: #50575e;
    text-transform: uppercase; letter-spacing: .4px; margin-bottom: 6px;
}
.rankbix-dw-alerts { margin: 0; padding: 0; list-style: none; }
.rankbix-dw-alerts li {
    display: flex; align-items: center; gap: 7px;
    padding: 4px 0; border-bottom: 1px solid #f0f0f0; font-size: 13px;
}
.rankbix-dw-alerts li:last-child { border-bottom: none; }
.rankbix-dw-alerts a { color: #d63638; text-decoration: none; font-weight: 500; }
.rankbix-dw-alerts a:hover { text-decoration: underline; }

/* Quick links */
.rankbix-dw-links {
    display: flex; flex-wrap: wrap; gap: 6px;
    padding: 12px 14px;
}
/* The secondary Rank Bix button (admin.css is not loaded on the WordPress dashboard). */
.rankbix-dw-links .rankbix-seo-btn {
    display: inline-flex; align-items: center; box-sizing: border-box;
    min-height: 32px; padding: 0 12px; border-radius: 6px;
    border: 1px solid #016AEA; background: #fff; color: #016AEA;
    font-size: 12px; font-weight: 600; line-height: 1.5; text-decoration: none; white-space: nowrap;
    transition: background-color .15s, border-color .15s, color .15s;
}
.rankbix-dw-links .rankbix-seo-btn:hover,
.rankbix-dw-links .rankbix-seo-btn:focus { background: #eef5ff; border-color: #005fcb; color: #005fcb; }

/* Footer */
.rankbix-dw-footer {
    display: flex; align-items: center; gap: 0;
    border-top: 1px solid #e5e5e5; background: #f6f7f7; padding: 8px 14px;
}
.rankbix-dw-footer a {
    font-size: 12px; color: #50575e; text-decoration: none;
    padding: 0 10px; line-height: 1.4;
    border-right: 1px solid #c3c4c7;
    display: inline-flex; align-items: center; gap: 3px;
}
.rankbix-dw-footer a:first-child { padding-left: 0; }
.rankbix-dw-footer a:last-child { border-right: none; }
.rankbix-dw-footer a:hover { color: #016AEA; }
        ';
    }
}
