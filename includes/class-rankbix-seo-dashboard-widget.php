<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_DashboardWidget {

    public function __construct() {
        add_action( 'wp_dashboard_setup', [ $this, 'register_widget' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_styles' ] );
    }

    public function enqueue_styles( string $hook ): void {
        if ( $hook !== 'index.php' ) return;
        wp_register_style( 'rankbix-seo-dashboard-widget', false, [], RANKBIX_SEO_VERSION );
        wp_enqueue_style( 'rankbix-seo-dashboard-widget' );
        wp_add_inline_style( 'rankbix-seo-dashboard-widget', $this->widget_css() );
    }

    public function register_widget(): void {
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
        $stats    = $this->get_stats();
        $is_clean = empty( $alerts );
        ?>
        <div class="rankbix-dw">

            <!-- SEO Health -->
            <div class="rankbix-dw-section">
                <?php if ( $is_clean ) : ?>
                    <div class="rankbix-dw-health-ok">
                        <span class="rankbix-dw-health-icon">&#10003;</span>
                        <?php esc_html_e( 'SEO health looks good — no critical issues found.', 'rankbix-seo' ); ?>
                    </div>
                <?php else : ?>
                    <div class="rankbix-dw-health-label"><?php esc_html_e( 'Issues to fix:', 'rankbix-seo' ); ?></div>
                    <ul class="rankbix-dw-alerts">
                        <?php foreach ( $alerts as $alert ) : ?>
                            <li>
                                <span class="rankbix-dw-dot"></span>
                                <a href="<?php echo esc_url( $alert['href'] ); ?>"><?php echo esc_html( $alert['label'] ); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <!-- Stats -->
            <div class="rankbix-dw-stats">
                <?php foreach ( $stats as $stat ) : ?>
                    <?php if ( $stat['value'] === null ) continue; ?>
                    <div class="rankbix-dw-stat <?php echo $stat['warn'] ? 'rankbix-dw-stat--warn' : ''; ?>">
                        <a href="<?php echo esc_url( $stat['href'] ); ?>" class="rankbix-dw-stat-num"><?php echo esc_html( $stat['value'] ); ?></a>
                        <span class="rankbix-dw-stat-lbl"><?php echo esc_html( $stat['label'] ); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Quick links -->
            <div class="rankbix-dw-links">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-settings#general' ) ); ?>" class="rankbix-dw-btn">
                    <?php esc_html_e( 'Settings', 'rankbix-seo' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-redirections' ) ); ?>" class="rankbix-dw-btn">
                    <?php esc_html_e( 'Redirections', 'rankbix-seo' ); ?>
                </a>
                <?php if ( get_option( 'rankbix_seo_404_monitor_enabled', 1 ) ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-404' ) ); ?>" class="rankbix-dw-btn">
                    <?php esc_html_e( '404 Monitor', 'rankbix-seo' ); ?>
                </a>
                <?php endif; ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-bulk' ) ); ?>" class="rankbix-dw-btn">
                    <?php esc_html_e( 'Bulk SEO', 'rankbix-seo' ); ?>
                </a>
                <?php foreach ( apply_filters( 'rankbix_seo_dashboard_quick_links', [] ) as $link ) : ?>
                    <?php if ( empty( $link['href'] ) || empty( $link['label'] ) ) continue; ?>
                    <a href="<?php echo esc_url( $link['href'] ); ?>" class="rankbix-dw-btn rankbix-dw-btn--pro">
                        <?php echo esc_html( $link['label'] ); ?>
                    </a>
                <?php endforeach; ?>
            </div>

        </div>

        <!-- Footer — styled like rank-math-widget-footer -->
        <div class="rankbix-dw-footer">
            <a href="https://wordpress.org/plugins/rankbix-seo/" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e( 'Documentation', 'rankbix-seo' ); ?> <span class="dashicons dashicons-external" style="font-size:13px;line-height:1.4;vertical-align:middle"></span>
            </a>
            <a href="https://wordpress.org/support/plugin/rankbix-seo/" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e( 'Support', 'rankbix-seo' ); ?> <span class="dashicons dashicons-external" style="font-size:13px;line-height:1.4;vertical-align:middle"></span>
            </a>
            <a href="https://wordpress.org/support/plugin/rankbix-seo/reviews/#new-post" target="_blank" rel="noopener noreferrer">
                &#9733; <?php esc_html_e( 'Rate Plugin', 'rankbix-seo' ); ?> <span class="dashicons dashicons-external" style="font-size:13px;line-height:1.4;vertical-align:middle"></span>
            </a>
        </div>
        <?php
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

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

        if ( ! get_option( 'rankbix_seo_home_title' ) ) {
            $alerts[] = [
                'label' => __( 'Homepage SEO title is not set', 'rankbix-seo' ),
                'href'  => admin_url( 'admin.php?page=rankbix-seo-settings#general' ),
            ];
        }

        if ( ! get_option( 'rankbix_seo_sitemap_enabled', 1 ) ) {
            $alerts[] = [
                'label' => __( 'XML sitemap is disabled', 'rankbix-seo' ),
                'href'  => admin_url( 'admin.php?page=rankbix-seo-settings#sitemap' ),
            ];
        }

        return $alerts;
    }

    private function get_stats(): array {
        $posts     = wp_count_posts( 'post' );
        $pages     = wp_count_posts( 'page' );
        $monitor   = get_option( 'rankbix_seo_404_monitor_enabled', 1 );
        $errors404 = $monitor ? RankBixSEO_404Monitor::get_count() : null;
        $bl_on     = get_option( 'rankbix_seo_broken_links_enabled', 0 );
        $broken    = $bl_on ? count( RankBixSEO_BrokenLinks::get_results() ) : null;

        $redir_count = 0;
        if ( get_option( 'rankbix_seo_redirects_table_ready' ) ) {
            $cache_key   = 'rankbix_seo_redirect_count';
            $redir_count = wp_cache_get( $cache_key );
            if ( false === $redir_count ) {
                global $wpdb;
                $table = esc_sql( $wpdb->prefix . 'rankbix_seo_redirects' );
                $redir_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE enabled = %d", 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                wp_cache_set( $cache_key, $redir_count, '', 300 );
            }
            $redir_count = (int) $redir_count;
        }

        return [
            [
                'label' => __( 'Posts', 'rankbix-seo' ),
                'value' => (int) ( $posts->publish ?? 0 ),
                'href'  => admin_url( 'edit.php' ),
                'warn'  => false,
            ],
            [
                'label' => __( 'Pages', 'rankbix-seo' ),
                'value' => (int) ( $pages->publish ?? 0 ),
                'href'  => admin_url( 'edit.php?post_type=page' ),
                'warn'  => false,
            ],
            [
                'label' => __( 'Redirects', 'rankbix-seo' ),
                'value' => $redir_count,
                'href'  => admin_url( 'admin.php?page=rankbix-seo-redirections' ),
                'warn'  => false,
            ],
            [
                'label' => __( '404 Errors', 'rankbix-seo' ),
                'value' => $errors404,
                'href'  => admin_url( 'admin.php?page=rankbix-seo-404' ),
                'warn'  => $errors404 > 0,
            ],
            [
                'label' => __( 'Broken Links', 'rankbix-seo' ),
                'value' => $broken,
                'href'  => admin_url( 'admin.php?page=rankbix-seo-settings#tools' ),
                'warn'  => $broken > 0,
            ],
        ];
    }

    private function widget_css(): string {
        return '
/* Rank Bix SEO Dashboard Widget */
#rankbix_seo_overview .inside { padding: 0; margin: 0; }
#rankbix_seo_overview .hndle { display: inline; }

.rankbix-dw { padding: 12px 14px 6px; }

/* Health */
.rankbix-dw-health-ok {
    display: flex; align-items: center; gap: 7px;
    background: #f0faf4; border: 1px solid #c3e6cb;
    border-radius: 4px; padding: 8px 12px;
    color: #1a7f37; font-size: 13px; font-weight: 500;
    margin-bottom: 12px;
}
.rankbix-dw-health-icon {
    font-size: 16px; font-weight: 700; color: #1a7f37;
}
.rankbix-dw-health-label {
    font-size: 12px; font-weight: 600; color: #50575e;
    text-transform: uppercase; letter-spacing: .4px;
    margin-bottom: 6px;
}
.rankbix-dw-alerts {
    margin: 0 0 12px; padding: 0; list-style: none;
}
.rankbix-dw-alerts li {
    display: flex; align-items: center; gap: 7px;
    padding: 5px 0; border-bottom: 1px solid #f0f0f0;
    font-size: 13px;
}
.rankbix-dw-alerts li:last-child { border-bottom: none; }
.rankbix-dw-dot {
    display: inline-block; width: 8px; height: 8px;
    background: #d63638; border-radius: 50%; flex-shrink: 0;
}
.rankbix-dw-alerts a { color: #d63638; text-decoration: none; font-weight: 500; }
.rankbix-dw-alerts a:hover { text-decoration: underline; }

/* Stats */
.rankbix-dw-stats {
    display: flex; flex-wrap: wrap; gap: 0;
    border: 1px solid #e5e5e5; border-radius: 4px;
    overflow: hidden; margin-bottom: 12px;
}
.rankbix-dw-stat {
    flex: 1; min-width: 70px;
    display: flex; flex-direction: column; align-items: center;
    padding: 10px 6px; text-align: center;
    border-right: 1px solid #e5e5e5;
}
.rankbix-dw-stat:last-child { border-right: none; }
.rankbix-dw-stat--warn { background: #fff8f0; }
.rankbix-dw-stat-num {
    font-size: 20px; font-weight: 700; color: #1d2327;
    line-height: 1.2; text-decoration: none;
}
.rankbix-dw-stat--warn .rankbix-dw-stat-num { color: #d63638; }
.rankbix-dw-stat-num:hover { color: #016AEA; }
.rankbix-dw-stat-lbl {
    font-size: 11px; color: #787c82; margin-top: 2px; white-space: nowrap;
}

/* Quick links */
.rankbix-dw-links {
    display: flex; flex-wrap: wrap; gap: 6px;
    padding-bottom: 12px;
}
.rankbix-dw-btn {
    font-size: 12px; font-weight: 500;
    padding: 4px 10px; border-radius: 3px;
    background: #f0f0f1; color: #1d2327;
    text-decoration: none; border: 1px solid #c3c4c7;
    line-height: 1.6;
}
.rankbix-dw-btn:hover {
    background: #016AEA; color: #fff; border-color: #016AEA;
}
.rankbix-dw-btn--pro {
    background: #f5f0ff; color: #6941c6; border-color: #d6bcfa;
}
.rankbix-dw-btn--pro:hover {
    background: #6941c6; color: #fff; border-color: #6941c6;
}

/* Footer — mirrors rank-math-widget-footer */
.rankbix-dw-footer {
    display: flex; align-items: center; gap: 0;
    border-top: 1px solid #e5e5e5;
    background: #f6f7f7;
    padding: 8px 14px;
    margin-top: 0;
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
