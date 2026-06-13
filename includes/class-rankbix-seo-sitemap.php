<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RankBixSEO_Sitemap {

    public function __construct() {
        add_action( 'init',               [ $this, 'add_rewrite_rules' ] );
        add_filter( 'query_vars',         [ $this, 'add_query_vars' ] );
        add_action( 'template_redirect',  [ $this, 'serve_sitemap' ] );
        add_filter( 'redirect_canonical', [ $this, 'disable_canonical_redirect' ], 10, 2 );
        add_action( 'publish_post',       [ $this, 'ping_search_engines' ] );
        add_action( 'publish_page',       [ $this, 'ping_search_engines' ] );
        add_action( 'save_post',          [ $this, 'bust_sitemap_cache' ] );
        add_action( 'delete_post',        [ $this, 'bust_sitemap_cache' ] );
        add_filter( 'robots_txt',         [ $this, 'add_to_robots' ], 10, 2 );
        add_shortcode( 'rankbix_seo_sitemap', [ $this, 'shortcode' ] );
    }

    /* ---------------------------------------------------------------
     * Prevent WordPress canonical redirect from adding trailing slashes
     * ------------------------------------------------------------- */

    public function disable_canonical_redirect( $redirect_url, $requested_url ) {
        $path = strtok( wp_parse_url( $requested_url, PHP_URL_PATH ) ?? '', '?' );
        if (
            preg_match( '#/sitemap_index\.xml/?$#', $path ) ||
            preg_match( '#/sitemap\.xml/?$#', $path ) ||
            preg_match( '#/[a-z0-9_-]+-sitemap\.xml/?$#', $path )
        ) {
            return false;
        }
        return $redirect_url;
    }

    /* ---------------------------------------------------------------
     * Cache management
     * ------------------------------------------------------------- */

    public function bust_sitemap_cache(): void {
        delete_transient( 'rankbix_seo_sitemap_xml' );
        delete_transient( 'rankbix_seo_sitemap_index_xml' );

        $post_types = (array) apply_filters( 'rankbix_seo_sitemap_post_types', [ 'post', 'page' ] );
        $taxonomies = (array) apply_filters( 'rankbix_seo_sitemap_taxonomies', [ 'category', 'post_tag' ] );
        foreach ( array_merge( $post_types, $taxonomies ) as $type ) {
            delete_transient( 'rankbix_seo_sitemap_sub_' . $type );
        }
    }

    /* ---------------------------------------------------------------
     * Rewrite rules
     * ------------------------------------------------------------- */

    public function add_rewrite_rules(): void {
        add_rewrite_rule( '^sitemap_index\\.xml/?$',          'index.php?rankbix_seo_sitemap=index',                                   'top' );
        add_rewrite_rule( '^sitemap\\.xml/?$',                'index.php?rankbix_seo_sitemap=xml',                                     'top' );
        add_rewrite_rule( '^([a-z0-9_-]+)-sitemap\\.xml/?$', 'index.php?rankbix_seo_sitemap=sub&rankbix_seo_sitemap_type=$matches[1]', 'top' );
        add_rewrite_rule( '^html-sitemap/?$',                 'index.php?rankbix_seo_sitemap=html',                                    'top' );
    }

    public function add_query_vars( array $vars ): array {
        $vars[] = 'rankbix_seo_sitemap';
        $vars[] = 'rankbix_seo_sitemap_type';
        return $vars;
    }

    /* ---------------------------------------------------------------
     * Serve sitemap on request
     * ------------------------------------------------------------- */

    public function serve_sitemap(): void {
        $type = get_query_var( 'rankbix_seo_sitemap' );
        if ( ! $type ) return;
        if ( '0' === get_option( 'rankbix_seo_sitemap_enabled', '1' ) ) return;

        $format = get_option( 'rankbix_seo_sitemap_format', 'xml' );

        // Legacy sitemap.xml → redirect to index
        if ( $type === 'xml' ) {
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
            wp_redirect( home_url( $format === 'html' ? '/html-sitemap/' : '/sitemap_index.xml' ), 301 );
            exit;
        }

        // Sitemap index
        if ( $type === 'index' ) {
            if ( $format === 'html' ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/html-sitemap/' ), 301 );
                exit;
            }
            $request_path = strtok( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), '?' );
            if ( substr( $request_path, -1 ) === '/' ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/sitemap_index.xml' ), 301 );
                exit;
            }
            header( 'Content-Type: application/xml; charset=UTF-8' );
            header( 'X-Robots-Tag: noindex' );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo $this->inject_xsl_pi( $this->build_index_xml() );
            exit;
        }

        // Individual post-type / taxonomy sitemap
        if ( $type === 'sub' ) {
            if ( $format === 'html' ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/html-sitemap/' ), 301 );
                exit;
            }
            $sub_type = sanitize_key( get_query_var( 'rankbix_seo_sitemap_type' ) );
            if ( ! $sub_type ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/sitemap_index.xml' ), 301 );
                exit;
            }
            $request_path = strtok( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), '?' );
            if ( substr( $request_path, -4 ) === 'xml/' ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/' . $sub_type . '-sitemap.xml' ), 301 );
                exit;
            }
            header( 'Content-Type: application/xml; charset=UTF-8' );
            header( 'X-Robots-Tag: noindex' );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo $this->inject_xsl_pi( $this->build_sub_xml( $sub_type ) );
            exit;
        }

        if ( $type === 'html' ) {
            if ( $format === 'xml' ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/sitemap_index.xml' ), 301 );
                exit;
            }
            add_filter( 'pre_get_document_title', [ $this, 'html_sitemap_title' ], 100 );
            add_filter( 'the_content', [ $this, 'html_sitemap_content' ], 100 );
            $this->prepare_html_sitemap_query();
        }
    }

    /* ---------------------------------------------------------------
     * Inject XSL stylesheet PI — browsers render the XSL; bots ignore it.
     * ------------------------------------------------------------- */

    private function inject_xsl_pi( string $xml ): string {
        $xsl_url = esc_url( RANKBIX_SEO_URL . 'assets/sitemap.xsl' );
        $pi      = '<?xml-stylesheet type="text/xsl" href="' . $xsl_url . '"?>';
        return str_replace( '<?xml version="1.0" encoding="UTF-8"?>', '<?xml version="1.0" encoding="UTF-8"?>' . $pi, $xml );
    }

    /* ---------------------------------------------------------------
     * Data builders (shared by XML and HTML renderers)
     * ------------------------------------------------------------- */

    private function build_index_data(): array {
        $sitemaps   = [];
        $post_types = (array) apply_filters( 'rankbix_seo_sitemap_post_types', [ 'post', 'page' ] );
        $taxonomies = (array) apply_filters( 'rankbix_seo_sitemap_taxonomies', [ 'category', 'post_tag' ] );

        foreach ( $post_types as $pt ) {
            $count = wp_count_posts( $pt );
            if ( empty( $count->publish ) ) continue;

            $last    = get_posts( [ 'post_type' => $pt, 'post_status' => 'publish', 'posts_per_page' => 1, 'orderby' => 'modified', 'order' => 'DESC' ] );
            $lastmod = ! empty( $last ) ? get_the_modified_date( 'c', $last[0] ) : gmdate( 'c' );

            $sitemaps[] = [ 'loc' => home_url( '/' . $pt . '-sitemap.xml' ), 'lastmod' => $lastmod ];
        }

        foreach ( $taxonomies as $tax ) {
            $terms = get_terms( [ 'taxonomy' => $tax, 'hide_empty' => true, 'fields' => 'ids' ] );
            if ( is_wp_error( $terms ) || empty( $terms ) ) continue;
            $sitemaps[] = [ 'loc' => home_url( '/' . $tax . '-sitemap.xml' ), 'lastmod' => gmdate( 'c' ) ];
        }

        return (array) apply_filters( 'rankbix_seo_sitemap_index', $sitemaps );
    }

    private function build_sub_data( string $type ): array {
        $excluded_ids = (array) apply_filters( 'rankbix_seo_sitemap_exclude_ids', [] );
        $post_types   = (array) apply_filters( 'rankbix_seo_sitemap_post_types', [ 'post', 'page' ] );
        $taxonomies   = (array) apply_filters( 'rankbix_seo_sitemap_taxonomies', [ 'category', 'post_tag' ] );

        $urls = [];

        if ( in_array( $type, $post_types, true ) ) {
            $_offset = 0;
            $_chunk  = 500;
            do {
                $_batch = get_posts( [ 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => $_chunk, 'offset' => $_offset ] );
                foreach ( $_batch as $post ) {
                    if ( get_post_meta( $post->ID, '_rankbix_seo_noindex', true ) ) continue;
                    if ( in_array( $post->ID, $excluded_ids, true ) ) continue;
                    $url    = [
                        'loc'        => get_permalink( $post ),
                        'lastmod'    => get_the_modified_date( 'Y-m-d', $post ),
                        'priority'   => $type === 'page' ? '0.8' : '0.6',
                        'changefreq' => $type === 'page' ? 'monthly' : 'weekly',
                        'images'     => $this->get_post_images( $post ),
                    ];
                    $urls[] = (array) apply_filters( 'rankbix_seo_sitemap_url', $url, $post );
                }
                $_offset += $_chunk;
            } while ( count( $_batch ) === $_chunk );
            unset( $_batch, $_offset, $_chunk );

        } elseif ( in_array( $type, $taxonomies, true ) ) {
            $terms = get_terms( [ 'taxonomy' => $type, 'hide_empty' => true ] );
            if ( ! is_wp_error( $terms ) ) {
                foreach ( $terms as $term ) {
                    $urls[] = [ 'loc' => get_term_link( $term ), 'priority' => '0.5', 'changefreq' => 'weekly' ];
                }
            }
        }

        return (array) apply_filters( 'rankbix_seo_sitemap_sub_urls', $urls, $type );
    }

    /* ---------------------------------------------------------------
     * XML builders (for search engine crawlers)
     * ------------------------------------------------------------- */

    private function build_index_xml(): string {
        $cached = get_transient( 'rankbix_seo_sitemap_index_xml' );
        if ( false !== $cached ) return $cached;

        $sitemaps = $this->build_index_data();
        $xml      = $this->render_index_xml( $sitemaps );
        set_transient( 'rankbix_seo_sitemap_index_xml', $xml, HOUR_IN_SECONDS );
        return $xml;
    }

    private function render_index_xml( array $sitemaps ): string {
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ( $sitemaps as $sitemap ) {
            if ( empty( $sitemap['loc'] ) ) continue;
            $xml .= '  <sitemap>' . "\n";
            $xml .= '    <loc>' . esc_url( $sitemap['loc'] ) . '</loc>' . "\n";
            if ( ! empty( $sitemap['lastmod'] ) ) {
                $xml .= '    <lastmod>' . esc_html( $sitemap['lastmod'] ) . '</lastmod>' . "\n";
            }
            $xml .= '  </sitemap>' . "\n";
        }
        $xml .= '</sitemapindex>';
        return $xml;
    }

    private function build_sub_xml( string $type ): string {
        $cache_key = 'rankbix_seo_sitemap_sub_' . $type;
        $cached    = get_transient( $cache_key );
        if ( false !== $cached ) return $cached;

        $urls = $this->build_sub_data( $type );
        $xml  = $this->render_xml( $urls );
        set_transient( $cache_key, $xml, HOUR_IN_SECONDS );
        return $xml;
    }

    private function get_post_images( WP_Post $post ): array {
        $images = [];
        if ( has_post_thumbnail( $post ) ) {
            $img = wp_get_attachment_image_src( get_post_thumbnail_id( $post ), 'full' );
            if ( $img ) $images[] = [ 'loc' => $img[0], 'title' => get_the_title( $post ) ];
        }
        preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $post->post_content, $matches );
        foreach ( $matches[1] as $src ) {
            if ( count( $images ) >= 5 ) break;
            if ( strpos( $src, 'data:' ) === 0 ) continue;
            $images[] = [ 'loc' => esc_url( $src ) ];
        }
        return $images;
    }

    private function render_xml( array $urls ): string {
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
        $xml .= ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
        foreach ( $urls as $url ) {
            if ( is_wp_error( $url['loc'] ?? '' ) ) continue;
            $xml .= '  <url>' . "\n";
            $xml .= '    <loc>' . esc_url( $url['loc'] ) . '</loc>' . "\n";
            if ( ! empty( $url['lastmod'] ) )    $xml .= '    <lastmod>'    . esc_html( $url['lastmod'] )    . '</lastmod>'    . "\n";
            if ( ! empty( $url['changefreq'] ) ) $xml .= '    <changefreq>' . esc_html( $url['changefreq'] ) . '</changefreq>' . "\n";
            if ( ! empty( $url['priority'] ) )   $xml .= '    <priority>'   . esc_html( $url['priority'] )   . '</priority>'   . "\n";
            if ( ! empty( $url['images'] ) ) {
                foreach ( $url['images'] as $img ) {
                    $xml .= '    <image:image>' . "\n";
                    $xml .= '      <image:loc>' . esc_url( $img['loc'] ) . '</image:loc>' . "\n";
                    if ( ! empty( $img['title'] ) ) {
                        $xml .= '      <image:title>' . esc_html( $img['title'] ) . '</image:title>' . "\n";
                    }
                    $xml .= '    </image:image>' . "\n";
                }
            }
            $xml .= '  </url>' . "\n";
        }
        $xml .= '</urlset>';
        return $xml;
    }

    /* ---------------------------------------------------------------
     * HTML sitemap (shortcode + /html-sitemap/)
     * ------------------------------------------------------------- */

    public function html_sitemap_title( string $title ): string {
        return esc_html__( 'HTML Sitemap', 'rankbix-seo' );
    }

    public function html_sitemap_content( string $content ): string {
        global $post;
        if ( ! $post || get_query_var( 'rankbix_seo_sitemap' ) !== 'html' ) {
            return $content;
        }
        return $this->build_html();
    }

    private function prepare_html_sitemap_query(): void {
        if ( get_query_var( 'rankbix_seo_sitemap' ) !== 'html' ) return;

        global $wp_query;
        if ( ! isset( $wp_query ) ) return;

        $post_data = (object) [
            'ID'             => 0,
            'post_author'    => 0,
            'post_date'      => current_time( 'mysql' ),
            'post_date_gmt'  => get_gmt_from_date( current_time( 'mysql' ) ),
            'post_content'   => '',
            'post_title'     => esc_html__( 'HTML Sitemap', 'rankbix-seo' ),
            'post_excerpt'   => '',
            'post_status'    => 'publish',
            'comment_status' => 'closed',
            'ping_status'    => 'closed',
            'post_name'      => 'html-sitemap',
            'post_type'      => 'page',
            'guid'           => home_url( '/html-sitemap/' ),
            'filter'         => 'raw',
        ];

        $post = new WP_Post( $post_data );

        $wp_query->posts             = [ $post ];
        $wp_query->post              = $post;
        $wp_query->queried_object    = $post;
        $wp_query->queried_object_id = 0;
        $wp_query->post_count        = 1;
        $wp_query->found_posts       = 1;
        $wp_query->max_num_pages     = 1;
        $wp_query->is_404            = false;
        $wp_query->is_page           = true;
        $wp_query->is_singular       = true;
        $wp_query->is_home           = false;
        $wp_query->is_front_page     = false;
        $wp_query->is_archive        = false;
        $wp_query->is_search         = false;

        status_header( 200 );
        nocache_headers();
    }

    /* ---------------------------------------------------------------
     * Shortcode  [rankbix_seo_sitemap]
     * Attributes:
     *   show_pages="1"  show_posts="1"  show_categories="1"  show_tags="1"
     *   columns="2"     orderby="title" (title|date)
     * ------------------------------------------------------------- */

    public function shortcode( $atts ): string {
        $atts = shortcode_atts( [
            'show_pages'      => '1',
            'show_posts'      => '1',
            'show_categories' => '1',
            'show_tags'       => '1',
            'columns'         => '2',
            'orderby'         => 'title',
        ], $atts, 'rankbix_seo_sitemap' );
        return $this->build_html( $atts );
    }

    private function build_html( array $atts = [] ): string {
        $show_pages      = isset( $atts['show_pages'] )      ? '0' !== $atts['show_pages']      : true;
        $show_posts      = isset( $atts['show_posts'] )      ? '0' !== $atts['show_posts']      : true;
        $show_categories = isset( $atts['show_categories'] ) ? '0' !== $atts['show_categories'] : true;
        $show_tags       = isset( $atts['show_tags'] )       ? '0' !== $atts['show_tags']       : true;
        $columns         = isset( $atts['columns'] )         ? max( 1, min( 4, (int) $atts['columns'] ) ) : 2;
        $orderby         = ( isset( $atts['orderby'] ) && $atts['orderby'] === 'date' ) ? 'date' : 'title';
        $excluded_ids    = (array) apply_filters( 'rankbix_seo_sitemap_exclude_ids', [] );

        if ( function_exists( 'wp_enqueue_style' ) ) {
            wp_enqueue_style( 'rankbix-seo-frontend', RANKBIX_SEO_URL . 'assets/css/frontend.css', [], RANKBIX_SEO_VERSION );
            $inline  = '.rankbix-seo-html-sitemap .rankbix-seo-sm-grid{grid-template-columns:repeat(' . esc_attr( (string) $columns ) . ',1fr);}';
            $inline .= '@media(max-width:600px){.rankbix-seo-html-sitemap .rankbix-seo-sm-grid{grid-template-columns:1fr;}}';
            wp_add_inline_style( 'rankbix-seo-frontend', $inline );
        }

        ob_start();
        echo '<div class="rankbix-seo-html-sitemap">';

        if ( $show_pages ) {
            $all = [];
            $_o  = 0;
            do {
                $_b  = get_posts( [ 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 500, 'offset' => $_o, 'orderby' => $orderby, 'order' => 'ASC' ] );
                $all = array_merge( $all, $_b );
                $_o += 500;
            } while ( count( $_b ) === 500 );
            $pages = array_filter( $all, fn( $p ) => ! in_array( $p->ID, $excluded_ids, true ) && ! get_post_meta( $p->ID, '_rankbix_seo_noindex', true ) );
            if ( ! empty( $pages ) ) {
                echo '<div class="rankbix-seo-sm-section"><h3>' . esc_html__( 'Pages', 'rankbix-seo' ) . '</h3><div class="rankbix-seo-sm-grid">';
                foreach ( $pages as $p ) {
                    echo '<a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_post_field( 'post_title', $p->ID ) );
                    if ( $orderby === 'date' ) echo '<span class="rankbix-seo-sm-date">' . esc_html( get_the_modified_date( 'M j, Y', $p ) ) . '</span>';
                    echo '</a>';
                }
                echo '</div></div>';
            }
        }

        if ( $show_posts ) {
            $all   = get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => $orderby, 'order' => 'ASC' ] );
            $posts = array_filter( $all, fn( $p ) => ! in_array( $p->ID, $excluded_ids, true ) && ! get_post_meta( $p->ID, '_rankbix_seo_noindex', true ) );
            if ( ! empty( $posts ) ) {
                echo '<div class="rankbix-seo-sm-section"><h3>' . esc_html__( 'Posts', 'rankbix-seo' ) . '</h3><div class="rankbix-seo-sm-grid">';
                foreach ( $posts as $p ) {
                    echo '<a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_post_field( 'post_title', $p->ID ) );
                    if ( $orderby === 'date' ) echo '<span class="rankbix-seo-sm-date">' . esc_html( get_the_modified_date( 'M j, Y', $p ) ) . '</span>';
                    echo '</a>';
                }
                echo '</div></div>';
            }
        }

        if ( $show_categories ) {
            $cats = get_terms( [ 'taxonomy' => 'category', 'hide_empty' => true, 'orderby' => 'name', 'order' => 'ASC' ] );
            if ( ! is_wp_error( $cats ) && ! empty( $cats ) ) {
                echo '<div class="rankbix-seo-sm-section"><h3>' . esc_html__( 'Categories', 'rankbix-seo' ) . '</h3><ul class="rankbix-seo-sm-cat-list">';
                foreach ( $cats as $cat ) {
                    echo '<li><a href="' . esc_url( get_term_link( $cat ) ) . '">' . esc_html( $cat->name ) . '<span class="count">(' . esc_html( (string) $cat->count ) . ')</span></a></li>';
                }
                echo '</ul></div>';
            }
        }

        if ( $show_tags ) {
            $tags = get_terms( [ 'taxonomy' => 'post_tag', 'hide_empty' => true, 'orderby' => 'name', 'order' => 'ASC' ] );
            if ( ! is_wp_error( $tags ) && ! empty( $tags ) ) {
                echo '<div class="rankbix-seo-sm-section"><h3>' . esc_html__( 'Tags', 'rankbix-seo' ) . '</h3><div class="rankbix-seo-sm-grid">';
                foreach ( $tags as $tag ) {
                    echo '<a href="' . esc_url( get_term_link( $tag ) ) . '">' . esc_html( $tag->name ) . '<span class="rankbix-seo-sm-date">(' . esc_html( (string) $tag->count ) . ' ' . esc_html__( 'posts', 'rankbix-seo' ) . ')</span></a>';
                }
                echo '</div></div>';
            }
        }

        echo '</div>';
        return (string) ob_get_clean();
    }

    /* ---------------------------------------------------------------
     * Ping search engines on publish
     * ------------------------------------------------------------- */

    public function ping_search_engines(): void {
        if ( '0' === get_option( 'rankbix_seo_sitemap_enabled', '1' ) ) return;
        if ( ! get_option( 'rankbix_seo_sitemap_autoping', 1 ) ) return;

        $sitemap_url = urlencode( home_url( '/sitemap_index.xml' ) );
        foreach ( [
            'https://www.google.com/ping?sitemap=' . $sitemap_url,
            'https://www.bing.com/ping?sitemap='   . $sitemap_url,
        ] as $url ) {
            wp_remote_get( $url, [ 'blocking' => false, 'timeout' => 5 ] );
        }
    }

    /* ---------------------------------------------------------------
     * robots.txt
     * ------------------------------------------------------------- */

    public function add_to_robots( string $output, bool $public ): string {
        if ( ! $public ) return $output;
        $format = get_option( 'rankbix_seo_sitemap_format', 'xml' );
        if ( $format !== 'html' ) $output .= "\nSitemap: " . home_url( '/sitemap_index.xml' ) . "\n";
        if ( $format !== 'xml' )  $output .= "\nSitemap: " . home_url( '/html-sitemap/' ) . "\n";
        return $output;
    }
}
