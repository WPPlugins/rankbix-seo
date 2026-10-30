<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RankBixSEO_Breadcrumbs {

	public function __construct() {
		add_shortcode( 'rankbix_seo_breadcrumbs', [ $this, 'shortcode' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * The stylesheet loads only on pages that show breadcrumbs: in the head when the post uses the
	 * shortcode or block, otherwise when a theme template prints them (see render()).
	 */
	public function enqueue_assets(): void {
		wp_register_style( 'rankbix-seo-frontend', RANKBIX_SEO_URL . 'assets/css/frontend.css', [], RANKBIX_SEO_VERSION );
		$css = (string) apply_filters( 'rankbix_seo_breadcrumb_inline_css', '' );
		if ( '' !== $css ) {
			wp_add_inline_style( 'rankbix-seo-frontend', $css );
		}
		$post = is_singular() ? get_queried_object() : null;
		if ( $post instanceof WP_Post && ( has_shortcode( $post->post_content, 'rankbix_seo_breadcrumbs' ) || has_block( 'rankbix-seo/breadcrumbs', $post ) ) ) {
			wp_enqueue_style( 'rankbix-seo-frontend' );
		}
	}

	public function shortcode(): string {
		return $this->render();
	}

	/**
	 * Build the structured breadcrumb trail.
	 *
	 * Returns an array of items: [ 'name' => string, 'url' => string|null ].
	 * The last item always has url = null (current page - rendered without a link).
	 * Public and static so the schema class can reuse it without re-registering hooks.
	 *
	 * @return array<int, array{name: string, url: string|null}>
	 */
	public static function build_trail(): array {
		$home_label   = trim( (string) get_option( 'rankbix_seo_breadcrumb_home_label', '' ) );
		$show_archive = (bool) get_option( 'rankbix_seo_breadcrumb_show_archive', 0 );

		if ( '' === $home_label ) {
			$home_label = get_bloginfo( 'name' );
		}

		if ( is_front_page() ) {
			return [];
		}

		$trail   = [];
		$trail[] = [ 'name' => $home_label, 'url' => home_url( '/' ) ];

		if ( is_singular() ) {
			global $post;
			$pt     = get_post_type( $post );
			$pt_obj = get_post_type_object( $pt );

			// ---- WooCommerce product ----
			if ( 'product' === $pt && class_exists( 'WooCommerce' ) ) {
				if ( $show_archive ) {
					$shop_id = (int) get_option( 'woocommerce_shop_page_id', 0 );
					if ( $shop_id > 0 ) {
						$trail[] = [
							'name' => get_the_title( $shop_id ),
							'url'  => (string) get_permalink( $shop_id ),
						];
					}
				}
				$terms = get_the_terms( $post->ID, 'product_cat' );
				if ( $terms && ! is_wp_error( $terms ) ) {
					$cat = self::deepest_term( $terms, 'product_cat' );
					foreach ( array_reverse( get_ancestors( $cat->term_id, 'product_cat', 'taxonomy' ) ) as $anc_id ) {
						$anc = get_term( $anc_id, 'product_cat' );
						if ( $anc && ! is_wp_error( $anc ) ) {
							$trail[] = [ 'name' => $anc->name, 'url' => (string) get_term_link( $anc ) ];
						}
					}
					$trail[] = [ 'name' => $cat->name, 'url' => (string) get_term_link( $cat ) ];
				}

			// ---- Standard blog post ----
			} elseif ( 'post' === $pt ) {
				if ( $show_archive ) {
					$blog_id = (int) get_option( 'page_for_posts', 0 );
					if ( $blog_id > 0 ) {
						$trail[] = [
							'name' => get_the_title( $blog_id ),
							'url'  => (string) get_permalink( $blog_id ),
						];
					}
				}
				$cats = get_the_category( $post->ID );
				if ( $cats ) {
					$cat = self::deepest_term( $cats, 'category' );
					foreach ( array_reverse( get_ancestors( $cat->term_id, 'category', 'taxonomy' ) ) as $anc_id ) {
						$anc = get_term( $anc_id, 'category' );
						if ( $anc && ! is_wp_error( $anc ) ) {
							$trail[] = [ 'name' => $anc->name, 'url' => get_category_link( $anc ) ];
						}
					}
					$trail[] = [ 'name' => $cat->name, 'url' => get_category_link( $cat ) ];
				}

			// ---- Hierarchical page ----
			} elseif ( $post->post_parent ) {
				foreach ( array_reverse( get_post_ancestors( $post ) ) as $anc_id ) {
					if ( 'publish' !== get_post_status( $anc_id ) ) continue; // no link to a private or draft parent
					$trail[] = [
						'name' => get_the_title( $anc_id ) ?: __( 'Untitled', 'rankbix-seo' ),
						'url'  => (string) get_permalink( $anc_id ),
					];
				}

			// ---- Custom post type ----
			} else {
				if ( $show_archive && $pt_obj && $pt_obj->has_archive ) {
					$archive_url = get_post_type_archive_link( $pt );
					if ( $archive_url ) {
						$trail[] = [
							'name' => $pt_obj->labels->name,
							'url'  => $archive_url,
						];
					}
				}
				// First hierarchical public taxonomy path.
				foreach ( get_object_taxonomies( $pt, 'objects' ) as $tax ) {
					if ( ! $tax->hierarchical || ! $tax->public ) {
						continue;
					}
					$terms = get_the_terms( $post->ID, $tax->name );
					if ( ! $terms || is_wp_error( $terms ) ) {
						continue;
					}
					$term = self::deepest_term( $terms, $tax->name );
					foreach ( array_reverse( get_ancestors( $term->term_id, $tax->name, 'taxonomy' ) ) as $anc_id ) {
						$anc = get_term( $anc_id, $tax->name );
						if ( $anc && ! is_wp_error( $anc ) ) {
							$trail[] = [ 'name' => $anc->name, 'url' => (string) get_term_link( $anc ) ];
						}
					}
					$trail[] = [ 'name' => $term->name, 'url' => (string) get_term_link( $term ) ];
					break;
				}
			}

			$trail[] = [
				'name' => get_the_title( $post ) ?: __( 'Untitled', 'rankbix-seo' ),
				'url'  => null,
			];

		} elseif ( is_home() ) {
			// The posts page of a site with a static front page (for example /blog/).
			$blog_id = (int) get_option( 'page_for_posts', 0 );
			$trail[] = [ 'name' => $blog_id ? get_the_title( $blog_id ) : __( 'Blog', 'rankbix-seo' ), 'url' => null ];

		} elseif ( is_post_type_archive() ) {
			$pt_obj  = get_queried_object();
			$trail[] = [
				'name' => $pt_obj->labels->name ?? post_type_archive_title( '', false ),
				'url'  => null,
			];

		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term && ! empty( $term->parent ) ) {
				foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $anc_id ) {
					$anc = get_term( $anc_id, $term->taxonomy );
					if ( $anc && ! is_wp_error( $anc ) ) {
						$trail[] = [ 'name' => $anc->name, 'url' => (string) get_term_link( $anc ) ];
					}
				}
			}
			$trail[] = [ 'name' => single_term_title( '', false ), 'url' => null ];

		} elseif ( is_date() ) {
			if ( is_day() ) {
				$trail[] = [ 'name' => get_the_date( 'Y' ), 'url' => get_year_link( (int) get_the_date( 'Y' ) ) ];
				$trail[] = [ 'name' => get_the_date( 'F' ), 'url' => get_month_link( (int) get_the_date( 'Y' ), (int) get_the_date( 'm' ) ) ];
				$trail[] = [ 'name' => get_the_date( 'j' ), 'url' => null ];
			} elseif ( is_month() ) {
				$trail[] = [ 'name' => get_the_date( 'Y' ), 'url' => get_year_link( (int) get_the_date( 'Y' ) ) ];
				$trail[] = [ 'name' => get_the_date( 'F' ), 'url' => null ];
			} else {
				$trail[] = [ 'name' => get_the_date( 'Y' ), 'url' => null ];
			}

		} elseif ( is_search() ) {
			/* translators: %s: search query. */
			$trail[] = [ 'name' => sprintf( __( 'Search: %s', 'rankbix-seo' ), get_search_query() ), 'url' => null ];

		} elseif ( is_404() ) {
			$trail[] = [ 'name' => __( 'Page Not Found', 'rankbix-seo' ), 'url' => null ];

		} elseif ( is_author() ) {
			$author  = get_queried_object();
			$trail[] = [ 'name' => $author->display_name ?? get_the_author(), 'url' => null ];
		}

		// Page 2 onwards of an archive: the archive links back to page 1, then "Page 2".
		$paged = (int) get_query_var( 'paged' );
		if ( ! is_singular() && $paged > 1 && count( $trail ) > 1 && null === $trail[ count( $trail ) - 1 ]['url'] ) {
			$trail[ count( $trail ) - 1 ]['url'] = get_pagenum_link( 1, false );
			/* translators: %d: page number. */
			$trail[] = [ 'name' => sprintf( __( 'Page %d', 'rankbix-seo' ), $paged ), 'url' => null ];
		}

		/**
		 * Filter the structured breadcrumb trail before rendering.
		 *
		 * @param array<int, array{name: string, url: string|null}> $trail Array of breadcrumb items.
		 */
		return (array) apply_filters( 'rankbix_seo_breadcrumb_trail', $trail );
	}

	public function render(): string {
		$sep_raw = (string) apply_filters(
			'rankbix_seo_breadcrumb_separator',
			get_option( 'rankbix_seo_breadcrumb_sep', ' › ' )
		);
		$sep    = html_entity_decode( $sep_raw, ENT_QUOTES, 'UTF-8' );
		$prefix = trim( (string) get_option( 'rankbix_seo_breadcrumb_prefix', '' ) );

		$trail = self::build_trail();

		if ( count( $trail ) < 2 ) {
			return '';
		}

		// Printed by a theme template or block: load the stylesheet now (WordPress adds it to the page footer).
		if ( wp_style_is( 'rankbix-seo-frontend', 'registered' ) ) {
			wp_enqueue_style( 'rankbix-seo-frontend' );
		}

		// Convert structured trail to HTML parts (preserves backward-compat filter).
		$html_parts = [];
		$last_idx   = count( $trail ) - 1;
		foreach ( $trail as $idx => $item ) {
			if ( null === $item['url'] || $idx === $last_idx ) {
				$html_parts[] = '<span class="current">' . esc_html( $item['name'] ) . '</span>';
			} else {
				$html_parts[] = '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['name'] ) . '</a>';
			}
		}

		/**
		 * Filter the breadcrumb items array (HTML strings) before rendering.
		 *
		 * @param string[] $html_parts Array of HTML strings per item.
		 * @param string   $sep        Separator string.
		 */
		$html_parts = (array) apply_filters( 'rankbix_seo_breadcrumb_items', $html_parts, $sep );

		$list_items = '';
		$part_count = count( $html_parts );
		foreach ( $html_parts as $i => $part ) {
			$aria        = ( $i === $part_count - 1 ) ? ' aria-current="page"' : '';
			$list_items .= '<li' . $aria . ' data-sep="' . esc_attr( $sep ) . '">' . $part . '</li>';
		}

		$prefix_html = ( '' !== $prefix )
			? '<span class="rankbix-seo-bc-prefix">' . esc_html( $prefix ) . '</span>'
			: '';

		$html = '<nav class="rankbix-seo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'rankbix-seo' ) . '" data-sep="' . esc_attr( $sep ) . '">'
			. $prefix_html
			. '<ol>' . $list_items . '</ol>'
			. '</nav>';

		/**
		 * Filter the final breadcrumb HTML string.
		 *
		 * @param string   $html       The rendered breadcrumb HTML.
		 * @param string[] $html_parts The breadcrumb item HTML strings.
		 * @param string   $sep        The separator string.
		 */
		return (string) apply_filters( 'rankbix_seo_breadcrumb_html', $html, $html_parts, $sep );
	}

	/**
	 * Return the term with the most ancestors (deepest in the hierarchy).
	 */
	private static function deepest_term( array $terms, string $taxonomy ): object {
		$deepest   = $terms[0];
		$max_depth = 0;
		foreach ( $terms as $term ) {
			$depth = count( get_ancestors( $term->term_id, $taxonomy, 'taxonomy' ) );
			if ( $depth > $max_depth ) {
				$max_depth = $depth;
				$deepest   = $term;
			}
		}
		return $deepest;
	}
}

function rankbix_seo_breadcrumbs(): void {
	$bc = new RankBixSEO_Breadcrumbs();
	echo wp_kses_post( $bc->render() );
}
