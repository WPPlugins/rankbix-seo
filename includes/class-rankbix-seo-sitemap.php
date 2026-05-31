<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RankBixSEO_Sitemap {

    public function __construct() {
        add_action( 'init',              [ $this, 'add_rewrite_rules' ] );
        add_filter( 'query_vars',        [ $this, 'add_query_vars' ] );
        add_action( 'template_redirect', [ $this, 'serve_sitemap' ] );
        add_action( 'publish_post',      [ $this, 'ping_search_engines' ] );
        add_action( 'publish_page',      [ $this, 'ping_search_engines' ] );
        add_action( 'save_post',         [ $this, 'bust_sitemap_cache' ] );
        add_action( 'delete_post',       [ $this, 'bust_sitemap_cache' ] );
        add_filter( 'robots_txt',        [ $this, 'add_to_robots' ], 10, 2 );
        add_shortcode( 'rankbix_seo_sitemap', [ $this, 'shortcode' ] );
    }

    public function bust_sitemap_cache(): void {
        delete_transient( 'rankbix_seo_sitemap_xml' );
    }

    /* ---------------------------------------------------------------
     * Rewrite rules
     * ------------------------------------------------------------- */

    public function add_rewrite_rules(): void {
        add_rewrite_rule( '^sitemap\\.xml$',    'index.php?rankbix_seo_sitemap=xml',  'top' );
        add_rewrite_rule( '^html-sitemap/?$',   'index.php?rankbix_seo_sitemap=html', 'top' );
    }

    public function add_query_vars( array $vars ): array {
        $vars[] = 'rankbix_seo_sitemap';
        return $vars;
    }

    /* ---------------------------------------------------------------
     * Serve sitemap on request
     * ------------------------------------------------------------- */

    public function serve_sitemap(): void {
        $type = get_query_var( 'rankbix_seo_sitemap' );
        if ( ! $type ) return;
        if ( ! get_option( 'rankbix_seo_sitemap_enabled', 1 ) ) return;

        $format = get_option( 'rankbix_seo_sitemap_format', 'xml' );

        if ( $type === 'xml' ) {
            if ( $format === 'html' ) {
				// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/html-sitemap/' ), 301 );
                exit;
            }
            header( 'Content-Type: application/xml; charset=UTF-8' );
            header( 'X-Robots-Tag: noindex' );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo $this->build_xml();
            exit;
        }

        if ( $type === 'html' ) {
            if ( $format === 'xml' ) {
				// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
                wp_redirect( home_url( '/sitemap.xml' ), 301 );
                exit;
            }
            // Render as a proper WP page. Use document title filter instead of the_title
            // to avoid replacing other post titles while building the sitemap.
            add_filter( 'pre_get_document_title', [ $this, 'html_sitemap_title' ], 100 );
            add_filter( 'the_content', [ $this, 'html_sitemap_content' ], 100 );
            $this->prepare_html_sitemap_query();
        }
    }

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
        if ( get_query_var( 'rankbix_seo_sitemap' ) !== 'html' ) {
            return;
        }

        global $wp_query;
        if ( ! isset( $wp_query ) ) {
            return;
        }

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

        $wp_query->posts           = [ $post ];
        $wp_query->post            = $post;
        $wp_query->queried_object  = $post;
        $wp_query->queried_object_id = 0;
        $wp_query->post_count      = 1;
        $wp_query->found_posts     = 1;
        $wp_query->max_num_pages   = 1;
        $wp_query->is_404          = false;
        $wp_query->is_page         = true;
        $wp_query->is_singular     = true;
        $wp_query->is_home         = false;
        $wp_query->is_front_page   = false;
        $wp_query->is_archive      = false;
        $wp_query->is_search       = false;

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

    /* ---------------------------------------------------------------
     * Build HTML sitemap
     * ------------------------------------------------------------- */

    private function build_html( array $atts = [] ): string {
        $show_pages      = isset( $atts['show_pages'] )      ? (bool) $atts['show_pages']      : true;
        $show_posts      = isset( $atts['show_posts'] )      ? (bool) $atts['show_posts']      : true;
        $show_categories = isset( $atts['show_categories'] ) ? (bool) $atts['show_categories'] : true;
        $show_tags       = isset( $atts['show_tags'] )       ? (bool) $atts['show_tags']       : true;
        $columns         = isset( $atts['columns'] )         ? max( 1, min( 4, (int) $atts['columns'] ) ) : 2;
        $orderby         = ( isset( $atts['orderby'] ) && $atts['orderby'] === 'date' ) ? 'date' : 'title';

        $excluded_ids = (array) apply_filters( 'rankbix_seo_sitemap_exclude_ids', [] );

        // Enqueue frontend stylesheet and add per-shortcode inline rule for column count
        if ( function_exists( 'wp_enqueue_style' ) ) {
            wp_enqueue_style( 'rankbix-seo-frontend', RANKBIX_SEO_URL . 'assets/css/frontend.css', [], RANKBIX_SEO_VERSION );
            $inline = '.rankbix-seo-html-sitemap .rankbix-seo-sm-grid{grid-template-columns:repeat(' . esc_attr( (string) $columns ) . ',1fr);}';
            $inline .= '@media(max-width:600px){.rankbix-seo-html-sitemap .rankbix-seo-sm-grid{grid-template-columns:1fr;}}';
            wp_add_inline_style( 'rankbix-seo-frontend', $inline );
        }

        ob_start();
        ?>
        <div class="rankbix-seo-html-sitemap">
        <?php

        /* --- Pages --- */

        if ( $show_pages ) {

			// Get all published pages
			$all_pages = get_posts( [
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => $orderby,
				'order'          => 'ASC',
			] );

			// Filter out excluded IDs in PHP instead of using post__not_in
			if ( ! empty( $excluded_ids ) ) {
				$pages = array_filter(
					$all_pages,
					function( $page ) use ( $excluded_ids ) {
						return ! in_array( $page->ID, $excluded_ids, true );
					}
				);
			} else {
				$pages = $all_pages;
			}

			// Filter out pages with _rankbix_seo_noindex
			$pages = array_filter( $pages, function( $p ) {
				return ! get_post_meta( $p->ID, '_rankbix_seo_noindex', true );
			} );

			// Display the pages if any
			if ( ! empty( $pages ) ) {
				echo '<div class="rankbix-seo-sm-section">';
				echo '<h3>' . esc_html__( 'Pages', 'rankbix-seo' ) . '</h3>';
				echo '<div class="rankbix-seo-sm-grid">';
				foreach ( $pages as $p ) {
					echo '<a href="' . esc_url( get_permalink( $p ) ) . '">';
                    echo esc_html( get_post_field( 'post_title', $p->ID ) );
					if ( $orderby === 'date' ) {
						echo '<span class="rankbix-seo-sm-date">' . esc_html( get_the_modified_date( 'M j, Y', $p ) ) . '</span>';
					}
					echo '</a>';
				}
				echo '</div></div>';
			}
		}
        /* --- Posts --- */
        if ( $show_posts ) {

		// Get all published posts
		$all_posts = get_posts( [
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => $orderby,
			'order'          => 'ASC',
		] );

		// Filter out excluded IDs in PHP instead of using post__not_in
		if ( ! empty( $excluded_ids ) ) {
			$posts = array_filter(
				$all_posts,
				function( $post ) use ( $excluded_ids ) {
					return ! in_array( $post->ID, $excluded_ids, true );
				}
			);
		} else {
			$posts = $all_posts;
		}

		// Filter out posts with _rankbix_seo_noindex
		$posts = array_filter( $posts, function( $p ) {
			return ! get_post_meta( $p->ID, '_rankbix_seo_noindex', true );
		} );

		// Display posts
		if ( ! empty( $posts ) ) {
			echo '<div class="rankbix-seo-sm-section">';
			echo '<h3>' . esc_html__( 'Posts', 'rankbix-seo' ) . '</h3>';
			echo '<div class="rankbix-seo-sm-grid">';
			foreach ( $posts as $p ) {
				echo '<a href="' . esc_url( get_permalink( $p ) ) . '">';
                echo esc_html( get_post_field( 'post_title', $p->ID ) );
				if ( $orderby === 'date' ) {
					echo '<span class="rankbix-seo-sm-date">' . esc_html( get_the_modified_date( 'M j, Y', $p ) ) . '</span>';
				}
				echo '</a>';
			}
			echo '</div></div>';
		}
	}

        /* --- Categories --- */
        if ( $show_categories ) {
            $cats = get_terms( [ 'taxonomy' => 'category', 'hide_empty' => true, 'orderby' => 'name', 'order' => 'ASC' ] );
            if ( ! is_wp_error( $cats ) && ! empty( $cats ) ) {
                echo '<div class="rankbix-seo-sm-section">';
                echo '<h3>' . esc_html__( 'Categories', 'rankbix-seo' ) . '</h3>';
                echo '<ul class="rankbix-seo-sm-cat-list">';
                foreach ( $cats as $cat ) {
                    echo '<li><a href="' . esc_url( get_term_link( $cat ) ) . '">';
                    echo esc_html( $cat->name );
                    echo '<span class="count">(' . esc_html( (string) $cat->count ) . ')</span>';
                    echo '</a></li>';
                }
                echo '</ul></div>';
            }
        }

        /* --- Tags --- */
        if ( $show_tags ) {
            $tags = get_terms( [ 'taxonomy' => 'post_tag', 'hide_empty' => true, 'orderby' => 'name', 'order' => 'ASC' ] );
            if ( ! is_wp_error( $tags ) && ! empty( $tags ) ) {
                echo '<div class="rankbix-seo-sm-section">';
                echo '<h3>' . esc_html__( 'Tags', 'rankbix-seo' ) . '</h3>';
                echo '<div class="rankbix-seo-sm-grid">';
                foreach ( $tags as $tag ) {
                    echo '<a href="' . esc_url( get_term_link( $tag ) ) . '">';
                    echo esc_html( $tag->name );
                    echo '<span class="rankbix-seo-sm-date">(' . esc_html( (string) $tag->count ) . ' ' . esc_html__( 'posts', 'rankbix-seo' ) . ')</span>';
                    echo '</a>';
                }
                echo '</div></div>';
            }
        }

        echo '</div>'; // .rankbix-seo-html-sitemap

        return (string) ob_get_clean();
    }

    /* ---------------------------------------------------------------
     * Build XML sitemap
     * ------------------------------------------------------------- */

    private function build_xml(): string {
        $cached = get_transient( 'rankbix_seo_sitemap_xml' );
        if ( false !== $cached ) {
            return $cached;
        }

        $urls = [];

        $urls[] = [
            'loc'        => home_url( '/' ),
            'lastmod'    => gmdate( 'Y-m-d' ),
            'priority'   => '1.0',
            'changefreq' => 'daily',
        ];

        /**
         * Filter which post types are included in the XML sitemap.
         *
         * @since 1.3.0
         * @param string[] $post_types Default: ['post','page'].
         */
        $post_types = (array) apply_filters( 'rankbix_seo_sitemap_post_types', [ 'post', 'page' ] );

        /**
         * Filter post IDs to exclude from the sitemap.
         *
         * @since 1.3.0
         * @param int[] $excluded_ids
         */
        $excluded_ids = (array) apply_filters( 'rankbix_seo_sitemap_exclude_ids', [] );

        $posts = get_posts( [
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
        ] );

        foreach ( $posts as $post ) {
            if ( get_post_meta( $post->ID, '_rankbix_seo_noindex', true ) ) continue;
            if ( in_array( $post->ID, $excluded_ids, true ) ) continue;

            $url = [
                'loc'        => get_permalink( $post ),
                'lastmod'    => get_the_modified_date( 'Y-m-d', $post ),
                'priority'   => $post->post_type === 'page' ? '0.8' : '0.6',
                'changefreq' => $post->post_type === 'page' ? 'monthly' : 'weekly',
                'images'     => $this->get_post_images( $post ),
            ];

            /**
             * Filter URL data for a single post in the XML sitemap.
             *
             * @since 1.3.0
             * @param array   $url
             * @param WP_Post $post
             */
            $urls[] = (array) apply_filters( 'rankbix_seo_sitemap_url', $url, $post );
        }

        $terms = get_terms( [ 'taxonomy' => [ 'category', 'post_tag' ], 'hide_empty' => true ] );
        if ( ! is_wp_error( $terms ) ) {
            foreach ( $terms as $term ) {
                $urls[] = [
                    'loc'        => get_term_link( $term ),
                    'priority'   => '0.5',
                    'changefreq' => 'weekly',
                ];
            }
        }

        /**
         * Filter the complete URL array for the XML sitemap.
         *
         * @since 1.3.0
         * @param array[] $urls
         */
        $urls = (array) apply_filters( 'rankbix_seo_sitemap_urls', $urls );

        $xml = $this->render_xml( $urls );
        set_transient( 'rankbix_seo_sitemap_xml', $xml, HOUR_IN_SECONDS );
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
     * Ping search engines on publish
     * ------------------------------------------------------------- */

    public function ping_search_engines(): void {
        // Respect plugin and admin settings: only ping if sitemap enabled and auto-ping is allowed
        if ( ! get_option( 'rankbix_seo_sitemap_enabled', 1 ) ) return;
        if ( ! get_option( 'rankbix_seo_sitemap_autoping', 1 ) ) return;

        $sitemap_url = urlencode( home_url( '/sitemap.xml' ) );
        $endpoints   = [
            'https://www.google.com/ping?sitemap=' . $sitemap_url,
            'https://www.bing.com/ping?sitemap='   . $sitemap_url,
        ];
        foreach ( $endpoints as $url ) {
            wp_remote_get( $url, [ 'blocking' => false, 'timeout' => 5 ] );
        }
    }

    /* ---------------------------------------------------------------
     * robots.txt
     * ------------------------------------------------------------- */

    public function add_to_robots( string $output, bool $public ): string {
        if ( ! $public ) return $output;
        $format = get_option( 'rankbix_seo_sitemap_format', 'xml' );
        if ( $format !== 'html' ) {
            $output .= "\nSitemap: " . home_url( '/sitemap.xml' ) . "\n";
        }
        if ( $format !== 'xml' ) {
            $output .= "\nSitemap: " . home_url( '/html-sitemap/' ) . "\n";
        }
        return $output;
    }
}
