<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_Schema {

    /**
     * JSON-LD for a <script> tag. Text values are turned into readable characters first (WordPress titles carry
     * entities such as &#8217; and the separator may be "&ndash;", which JSON would show literally), and
     * JSON_HEX_TAG keeps any "<" from closing the script tag.
     */
    public static function json( $data ): string {
        // Empty values ("description": "", "telephone": "") are left out: Google reports them as errors.
        $clean = static function ( $v ) use ( &$clean ) {
            if ( is_array( $v ) ) {
                $list = array_keys( $v ) === range( 0, count( $v ) - 1 );
                $v    = array_filter( array_map( $clean, $v ), static fn( $x ) => null !== $x && '' !== $x && [] !== $x && ! ( is_array( $x ) && [ '@type' ] === array_keys( $x ) ) ); // an object with only a type says nothing
                return $list ? array_values( $v ) : $v; // a list stays a JSON array
            }
            return is_string( $v ) ? trim( html_entity_decode( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : $v;
        };
        return (string) wp_json_encode( $clean( $data ), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    }

    /** The instance that prints the schema, for type_schema(). */
    private static ?self $instance = null;

    public function __construct() {
        self::$instance = $this;
        add_action( 'wp_head', [ $this, 'output_schema' ], 3 );
    }

    /**
     * Review, Product or HowTo schema for the current post, built from the fields filled in on that post
     * (rating, price, steps). Null when the post has no such data, so nothing invented is ever output.
     * Used by Pro schema templates.
     */
    public static function type_schema( string $type ): ?array {
        if ( ! self::$instance || ! is_singular() ) return null;
        switch ( $type ) {
            case 'review':  return self::$instance->review_schema();
            case 'product':
                $s = self::$instance->product_schema();
                return ( $s && ( isset( $s['offers'] ) || isset( $s['review'] ) || isset( $s['aggregateRating'] ) ) ) ? $s : null; // a bare Product is not eligible
            case 'howto':   return self::$instance->howto_schema();
            default:        return null;
        }
    }

    /** Schema types this page's Rank Bix schema printed, lower case ("faqpage"), so Pro output never repeats one. */
    private static $printed_types = [];

    /** @return string[] */
    public static function printed_types(): array {
        return self::$printed_types;
    }

    public function output_schema(): void {
        if ( ! RankBixSEO_Meta::frontend_enabled() ) return;
        global $post;
        $schemas = [];

        if ( is_front_page() ) { // not the posts page of a site with a static front page
            /**
             * Filter the WebSite schema array.
             *
             * @since 1.3.0
             * @param array $schema The WebSite schema data.
             */
            $schemas[] = apply_filters( 'rankbix_seo_website_schema', $this->website_schema() );

            $local = $this->local_business_schema();
            if ( $local ) {
                /**
                 * Filter the LocalBusiness schema array.
                 *
                 * @since 1.3.0
                 * @param array $schema The LocalBusiness schema data.
                 */
                $schemas[] = apply_filters( 'rankbix_seo_local_business_schema', $local );
            }

            $org = $this->organization_schema();
            if ( $org ) {
                $schemas[] = apply_filters( 'rankbix_seo_organization_schema', $org );
            }
        }

        // A page that shows the Local Business block gets the matching schema too (the home page already has it).
        if ( is_singular() && ! is_front_page() && has_block( 'rankbix-seo/local-business' ) ) {
            $local = $this->local_business_schema();
            if ( $local ) {
                /** This filter is documented above. */
                $schemas[] = apply_filters( 'rankbix_seo_local_business_schema', $local );
            }
        }

        if ( is_singular() ) {
            global $post;
            $schema_type = get_post_meta( $post->ID, '_rankbix_seo_schema_type', true ) ?: 'auto';
            // Allow the Pro rules engine (or any third-party code) to override the schema type.
            $schema_type = (string) apply_filters( 'rankbix_seo_schema_type', $schema_type, $post );

            if ( $schema_type === 'review' ) {
                $s = $this->review_schema();
                if ( $s ) {
                    /**
                     * Filter the Review schema array for the current post.
                     *
                     * @since 1.3.0
                     * @param array   $schema The Review schema data.
                     * @param WP_Post $post   Current post object.
                     */
                    $schemas[] = apply_filters( 'rankbix_seo_review_schema', $s, $post );
                }
            } elseif ( $schema_type === 'product' ) {
                $s = self::type_schema( 'product' ); // only with a price or rating: a bare Product is a Search Console error
                if ( $s ) {
                    /**
                     * Filter the Product schema array for the current post.
                     *
                     * @since 1.3.0
                     * @param array   $schema The Product schema data.
                     * @param WP_Post $post   Current post object.
                     */
                    $schemas[] = apply_filters( 'rankbix_seo_product_schema', $s, $post );
                }
            } elseif ( $schema_type === 'howto' ) {
                $s = $this->howto_schema();
                if ( $s ) {
                    /**
                     * Filter the HowTo schema array for the current post.
                     *
                     * @since 1.3.0
                     * @param array   $schema The HowTo schema data.
                     * @param WP_Post $post   Current post object.
                     */
                    $schemas[] = apply_filters( 'rankbix_seo_howto_schema', $s, $post );
                }
            } else {
                // Allow Pro to output schemas for its own schema types (Recipe, Event, etc.).
                $schemas_before = count( $schemas );
                $schemas = (array) apply_filters( 'rankbix_seo_schemas_pro_types', $schemas, $schema_type, $post );
                $pro_handled = count( $schemas ) > $schemas_before;

                // Fall back to Article / WebPage for 'auto' and any unrecognised type.
                if ( ! $pro_handled && $schema_type !== 'none' ) {
                    if ( is_singular( 'post' ) || 'article' === $schema_type ) { // an "Article" choice or rule applies to pages too
                        /**
                         * Filter the Article schema array for the current post.
                         *
                         * @since 1.3.0
                         * @param array   $schema The Article schema data.
                         * @param WP_Post $post   Current post object.
                         */
                        $schemas[] = apply_filters( 'rankbix_seo_article_schema', $this->article_schema(), $post );
                    } elseif ( ! is_attachment() ) { // pages and custom post types
                        /**
                         * Filter the WebPage schema array for the current page.
                         *
                         * @since 1.3.0
                         * @param array   $schema The WebPage schema data.
                         * @param WP_Post $post   Current post object.
                         */
                        $schemas[] = apply_filters( 'rankbix_seo_webpage_schema', $this->webpage_schema(), $post );
                    }
                }
            }

            $faq = $this->faq_schema();
            if ( $faq ) {
                /**
                 * Filter the FAQPage schema array for the current post.
                 *
                 * @since 1.3.0
                 * @param array   $schema The FAQPage schema data.
                 * @param WP_Post $post   Current post object.
                 */
                $schemas[] = apply_filters( 'rankbix_seo_faq_schema', $faq, $post );
            }

            // HowTo block schema  -  fires when the block is used even if the
            // post-level schema type is not set to 'howto'. Skip when the
            // type-based howto already ran to avoid duplicate JSON-LD.
            if ( $schema_type !== 'howto' ) {
                $howto_block = $this->howto_from_block_schema();
                if ( $howto_block ) {
                    $schemas[] = apply_filters( 'rankbix_seo_howto_schema', $howto_block, $post );
                }
            }
        }

        if ( ! is_front_page() ) {
            $breadcrumb = $this->breadcrumb_schema();
            if ( $breadcrumb ) {
                /**
                 * Filter the BreadcrumbList schema array.
                 *
                 * @since 1.3.0
                 * @param array $schema The BreadcrumbList schema data.
                 */
                $schemas[] = apply_filters( 'rankbix_seo_breadcrumb_schema', $breadcrumb );
            }
        }

        /**
         * Filter the full array of JSON-LD schema objects before they are output.
         * Each item is an associative array representing one schema block.
         * Remove items, add new ones, or modify existing ones here.
         *
         * @since 1.3.0
         * @param array[]      $schemas Array of schema data arrays.
         * @param WP_Post|null $post    Current post object, or null on non-singular pages.
         */
        $schemas = (array) apply_filters( 'rankbix_seo_schemas', $schemas, $post ?? null );

        foreach ( $schemas as $schema ) {
            if ( ! $schema ) continue;
            foreach ( (array) ( $schema['@type'] ?? [] ) as $t ) {
                if ( is_string( $t ) ) self::$printed_types[ strtolower( $t ) ] = strtolower( $t );
            }
            echo '<script type="application/ld+json">' . self::json( $schema ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- self::json() is wp_json_encode() with JSON_HEX_TAG
        }
    }

    private function website_schema(): array {
        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'WebSite',
            '@id'             => home_url( '/#website' ),
            'name'            => get_bloginfo( 'name' ),
            'url'             => home_url( '/' ),
            'publisher'       => self::entity_id() ? [ '@id' => self::entity_id() ] : [],
            'potentialAction' => [
                '@type'       => 'SearchAction',
                'target'      => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => home_url( '/?s={search_term_string}' ),
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    private function article_schema(): array {
        global $post;
        $og    = RankBixSEO_OpenGraph::instance();
        $image = $og->get_og_image();

        $schema = [
            '@context'      => 'https://schema.org',
            '@type'         => 'Article',
            'headline'      => get_the_title( $post ),
            'description'   => RankBixSEO_Meta::instance()->get_description(),
            'datePublished' => get_the_date( 'c', $post ),
            'dateModified'  => get_the_modified_date( 'c', $post ),
            'url'           => get_permalink( $post ),
            'author'        => self::person( (int) $post->post_author ),
            'publisher'     => self::publisher(),
        ];

        if ( $image ) {
            $schema['image'] = [
                '@type'  => 'ImageObject',
                'url'    => $image['url'],
                'width'  => $image['width'],
                'height' => $image['height'],
            ];
        }

        $cats = get_the_category( $post->ID );
        if ( $cats ) $schema['articleSection'] = $cats[0]->name;

        return $schema;
    }

    /**
     * The stable @id of the site's Organization or Person from Settings > Social, so the WebSite, pages and
     * articles can point to it. Empty when that block is turned off.
     */
    public static function entity_id(): string {
        $type = (string) get_option( 'rankbix_seo_org_type', '' );
        if ( '' === $type ) return '';
        return home_url( 'Person' === $type ? '/#person' : '/#organization' );
    }

    /** A WordPress user as a Person, with the same @id wherever they appear (article author, founder). */
    public static function person( int $user_id ): array {
        $url     = get_author_posts_url( $user_id );
        $website = (string) get_the_author_meta( 'user_url', $user_id );
        return [
            '@type'  => 'Person',
            '@id'    => $url . '#person',
            'name'   => get_the_author_meta( 'display_name', $user_id ),
            'url'    => $url,
            'sameAs' => $website && untrailingslashit( $website ) !== untrailingslashit( home_url() ) ? [ esc_url_raw( $website ) ] : [],
        ];
    }

    /** This page's address for @id values: its canonical URL (so a theme's virtual sub-pages get their own), else the permalink. */
    public static function page_url(): string {
        $url = class_exists( 'RankBixSEO_Canonical' ) ? RankBixSEO_Canonical::current_url() : '';
        return '' !== $url ? $url : (string) get_permalink();
    }

    /** The publisher of articles: the Organization from Settings (name, address, logo) when set, else the site. */
    private static function publisher(): array {
        $publisher = [
            '@type' => 'Organization',
            '@id'   => 'Organization' === get_option( 'rankbix_seo_org_type', '' ) ? self::entity_id() : '',
            'name'  => get_option( 'rankbix_seo_org_name', '' ) ?: get_bloginfo( 'name' ),
            'url'   => get_option( 'rankbix_seo_org_url', '' ) ?: home_url( '/' ),
        ];
        $logo = (int) get_option( 'rankbix_seo_org_logo', 0 ) ? wp_get_attachment_image_url( (int) get_option( 'rankbix_seo_org_logo', 0 ), 'full' ) : '';
        if ( $logo ) $publisher['logo'] = [ '@type' => 'ImageObject', 'url' => $logo ];
        return $publisher;
    }

    private function webpage_schema(): array {
        global $post;
        return [
            '@context'    => 'https://schema.org',
            '@type'       => 'WebPage',
            '@id'         => self::page_url() . '#webpage',
            'name'        => get_the_title( $post ),
            'url'         => self::page_url(),
            'description' => RankBixSEO_Meta::instance()->get_description(),
            'isPartOf'    => [ '@id' => home_url( '/#website' ) ],
            'about'       => is_front_page() && self::entity_id() ? [ '@id' => self::entity_id() ] : [],
        ];
    }

    private function breadcrumb_schema(): ?array {
        // No meaningful breadcrumb trail for 404/search pages.
        if ( is_404() || is_search() ) {
            return null;
        }

        $trail = RankBixSEO_Breadcrumbs::build_trail();

        if ( count( $trail ) < 2 ) {
            return null;
        }

        $items    = [];
        $position = 1;
        foreach ( $trail as $item ) {
            $url = $item['url'];
            if ( null === $url ) {
                // For the current page, resolve its canonical URL.
                $url = is_singular() ? (string) get_permalink() : '';
            }
            $schema_item = [
                '@type'    => 'ListItem',
                'position' => $position++,
                'name'     => $item['name'],
            ];
            if ( '' !== $url ) {
                $schema_item['item'] = $url;
            }
            $items[] = $schema_item;
        }

        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    private function local_business_schema(): ?array {
        $name = get_option( 'rankbix_seo_local_name', '' );
        if ( ! $name ) return null;
        // Google requires an address: without a street or city nothing is output rather than an invalid block.
        if ( '' === trim( get_option( 'rankbix_seo_local_address', '' ) . get_option( 'rankbix_seo_local_city', '' ) ) ) return null;

        $schema = [
            '@context'  => 'https://schema.org',
            '@type'     => get_option( 'rankbix_seo_local_type', 'LocalBusiness' ),
            'name'      => $name,
            'url'       => home_url( '/' ),
            'telephone' => get_option( 'rankbix_seo_local_phone', '' ),
            'address'   => [
                '@type'           => 'PostalAddress',
                'streetAddress'   => get_option( 'rankbix_seo_local_address', '' ),
                'addressLocality' => get_option( 'rankbix_seo_local_city', '' ),
                'postalCode'      => trim( (string) get_option( 'rankbix_seo_local_postcode', '' ) ),
                'addressCountry'  => get_option( 'rankbix_seo_local_country', '' ),
            ],
        ];

        $lat = trim( (string) get_option( 'rankbix_seo_local_lat', '' ) );
        $lng = trim( (string) get_option( 'rankbix_seo_local_lng', '' ) );
        if ( $lat !== '' && $lng !== '' ) {
            $schema['geo'] = [
                '@type'     => 'GeoCoordinates',
                'latitude'  => (float) $lat,
                'longitude' => (float) $lng,
            ];
        }

        $hours_raw = (string) get_option( 'rankbix_seo_local_hours', '' );
        if ( $hours_raw ) {
            $hours = array_values( array_filter( array_map( 'trim', explode( "\n", $hours_raw ) ) ) );
            if ( $hours ) {
                $schema['openingHours'] = $hours;
            }
        }

        return $schema;
    }

    private function organization_schema(): ?array {
        $type = get_option( 'rankbix_seo_org_type', '' );
        if ( ! $type ) {
            return null;
        }

        $name     = get_option( 'rankbix_seo_org_name', '' ) ?: get_bloginfo( 'name' );
        $url      = get_option( 'rankbix_seo_org_url', '' ) ?: home_url( '/' );
        $logo_id  = (int) get_option( 'rankbix_seo_org_logo', 0 );
        $social   = get_option( 'rankbix_seo_org_social', '' );

        $schema = [
            '@context'      => 'https://schema.org',
            '@type'         => $type,
            '@id'           => self::entity_id(),
            'name'          => $name,
            'alternateName' => get_option( 'rankbix_seo_org_alt_name', '' ),
            'url'           => esc_url( $url ),
            'description'   => get_option( 'rankbix_seo_org_description', '' ),
        ];

        $founder = (int) get_option( 'rankbix_seo_org_founder', 0 );
        if ( 'Person' !== $type && $founder && get_userdata( $founder ) ) {
            $schema['founder'] = self::person( $founder );
        }

        if ( $logo_id ) {
            $logo_url = wp_get_attachment_image_url( $logo_id, 'full' );
            if ( $logo_url ) {
                $schema['logo'] = [
                    '@type' => 'ImageObject',
                    'url'   => esc_url( $logo_url ),
                ];
            }
        }

        if ( $social ) {
            $same_as = array_filter( array_map( 'esc_url_raw', array_map( 'trim', explode( "\n", $social ) ) ) );
            if ( $same_as ) {
                $schema['sameAs'] = array_values( $same_as );
            }
        }

        return $schema;
    }

    private function faq_schema(): ?array {
        global $post;
        if ( ! $post ) return null;

        // Gutenberg FAQ blocks take priority over meta-box data.
        $items = $this->faq_items_from_blocks( $post );

        // Fall back to meta-box data.
        if ( empty( $items ) ) {
            $items = get_post_meta( $post->ID, '_rankbix_seo_faq', true );
            // Meta-box stores ['q','a']; blocks use the same shape after normalisation.
        }

        /**
         * Filter the FAQ questions of a post before its FAQPage schema is built. Add questions from your theme's
         * own fields, change or remove some. Return an empty array for no FAQPage on this post.
         *
         * @since 1.2.15
         * @param array<int,array{q:string,a:string}> $items Questions (q) and answers (a). Answers may hold simple HTML.
         * @param WP_Post                             $post  The post.
         */
        $items = apply_filters( 'rankbix_seo_faq_items', is_array( $items ) ? $items : [], $post );
        if ( empty( $items ) || ! is_array( $items ) ) return null;

        $entities = [];
        foreach ( $items as $item ) {
            if ( ! is_array( $item ) ) continue;
            $q = trim( (string) ( $item['q'] ?? '' ) );
            $a = trim( (string) ( $item['a'] ?? '' ) );
            if ( ! $q || ! $a ) continue;
            $entities[] = [
                '@type'          => 'Question',
                'name'           => $q,
                'acceptedAnswer' => [ '@type' => 'Answer', 'text' => $a ],
            ];
        }

        if ( empty( $entities ) ) return null;

        return [
            '@context'   => 'https://schema.org',
            '@type'      => 'FAQPage',
            '@id'        => self::page_url() . '#faq',
            'isPartOf'   => [ '@id' => home_url( '/#website' ) ],
            'mainEntity' => $entities,
        ];
    }

    /**
     * Parse rankbix-seo/faq blocks from post_content and return items
     * normalised to ['q' => ..., 'a' => ...] format, or empty array.
     *
     * @param WP_Post $post
     * @return array<int,array{q:string,a:string}>
     */
    /**
     * Every block called $name in the content: also inside groups, columns and other blocks, and inside
     * synced patterns (reusable blocks), so a FAQ or HowTo block placed in a layout still gets its schema.
     */
    private static function find_blocks( array $blocks, string $name, int $depth = 0 ): array {
        $found = [];
        foreach ( $blocks as $block ) {
            $block_name = (string) ( $block['blockName'] ?? '' );
            if ( $block_name === $name ) $found[] = $block;
            if ( ! empty( $block['innerBlocks'] ) ) {
                $found = array_merge( $found, self::find_blocks( (array) $block['innerBlocks'], $name, $depth ) );
            }
            if ( 'core/block' === $block_name && ! empty( $block['attrs']['ref'] ) && $depth < 3 ) {
                $ref = get_post( (int) $block['attrs']['ref'] );
                if ( $ref instanceof \WP_Post && 'wp_block' === $ref->post_type && 'publish' === $ref->post_status ) {
                    $found = array_merge( $found, self::find_blocks( parse_blocks( $ref->post_content ), $name, $depth + 1 ) );
                }
            }
        }
        return $found;
    }

    /** True when the post may contain the block, directly or through a synced pattern (cheap text checks). */
    private static function may_have_block( \WP_Post $post, string $name ): bool {
        if ( RankBixSEO_Meta::content_locked( $post ) ) return false; // a locked post's content stays private
        return function_exists( 'has_block' ) && ( has_block( $name, $post ) || has_block( 'core/block', $post ) );
    }

    private function faq_items_from_blocks( \WP_Post $post ): array {
        if ( ! self::may_have_block( $post, 'rankbix-seo/faq' ) ) {
            return [];
        }

        $items = [];
        foreach ( self::find_blocks( parse_blocks( $post->post_content ), 'rankbix-seo/faq' ) as $block ) {
            foreach ( (array) ( $block['attrs']['items'] ?? [] ) as $it ) {
                $q = trim( wp_strip_all_tags( $it['question'] ?? '' ) );
                $a = trim( wp_strip_all_tags( $it['answer']   ?? '' ) );
                if ( $q && $a ) {
                    $items[] = [ 'q' => $q, 'a' => $a ];
                }
            }
        }
        return $items;
    }

    /**
     * HowTo schema from a rankbix-seo/howto block (runs regardless of the
     * post-level schema-type selector so editors don't need to change anything).
     */
    private function howto_from_block_schema(): ?array {
        global $post;
        if ( ! $post instanceof \WP_Post || ! self::may_have_block( $post, 'rankbix-seo/howto' ) ) return null;

        $step_objs = [];
        $title     = get_the_title( $post );
        $totaltime = '';

        foreach ( self::find_blocks( parse_blocks( $post->post_content ), 'rankbix-seo/howto' ) as $block ) {
            $attrs = $block['attrs'] ?? [];
            if ( ! empty( $attrs['title'] ) ) {
                $title = trim( $attrs['title'] );
            }
            if ( ! empty( $attrs['totaltime'] ) ) {
                $totaltime = trim( $attrs['totaltime'] );
            }
            foreach ( (array) ( $attrs['steps'] ?? [] ) as $i => $step ) {
                $name = trim( $step['name']        ?? '' );
                $text = trim( wp_strip_all_tags( $step['description'] ?? '' ) );
                if ( ! $name && ! $text ) continue;
                $step_objs[] = [
                    '@type' => 'HowToStep',
                    'name'  => $name ?: 'Step ' . ( $i + 1 ),
                    'text'  => $text,
                ];
            }
        }

        if ( empty( $step_objs ) ) return null;

        $schema = [
            '@context'    => 'https://schema.org',
            '@type'       => 'HowTo',
            'name'        => $title,
            'description' => RankBixSEO_Meta::own_description( $post )
                          ?: wp_trim_words( RankBixSEO_ContentExtract::get( $post->ID, $post ), 40, '' ),
            'step'        => $step_objs,
        ];

        if ( $totaltime && preg_match( '/^P[0-9YMWDTHS]+$/', $totaltime ) ) {
            $schema['totalTime'] = $totaltime;
        }

        $thumb = get_the_post_thumbnail_url( $post, 'large' );
        if ( $thumb ) {
            $schema['image'] = $thumb;
        }

        return $schema;
    }

    private function review_schema(): ?array {
        global $post;
        $rating = get_post_meta( $post->ID, '_rankbix_seo_review_rating', true );
        if ( ! $rating ) return null;
        $author = get_post_meta( $post->ID, '_rankbix_seo_review_author', true ) ?: get_the_author_meta( 'display_name', $post->post_author );
        $item   = get_post_meta( $post->ID, '_rankbix_seo_review_item', true ) ?: get_the_title();
        return [
            '@context'      => 'https://schema.org',
            '@type'         => 'Review',
            'name'          => get_the_title(),
            'url'           => get_permalink(),
            'datePublished' => get_the_date( 'c', $post ),
            'author'        => [ '@type' => 'Person', 'name' => $author ],
            'itemReviewed'  => [ '@type' => 'Thing', 'name' => $item ],
            'reviewRating'  => [ '@type' => 'Rating', 'ratingValue' => (float) $rating, 'bestRating' => 5, 'worstRating' => 1 ],
            'description'   => RankBixSEO_Meta::own_description( $post ) ?: ( RankBixSEO_Meta::content_locked( $post ) ? '' : wp_trim_words( wp_strip_all_tags( $post->post_content ), 40, '' ) ),
        ];
    }

    private function product_schema(): ?array {
        global $post;
        $price    = get_post_meta( $post->ID, '_rankbix_seo_product_price', true );
        $currency = get_post_meta( $post->ID, '_rankbix_seo_product_currency', true ) ?: 'USD';
        $avail_raw  = (string) get_post_meta( $post->ID, '_rankbix_seo_product_avail', true );
        $avail_list = [ 'InStock', 'OutOfStock', 'PreOrder', 'BackOrder', 'Discontinued', 'InStoreOnly', 'LimitedAvailability', 'OnlineOnly', 'PreSale', 'SoldOut' ];
        $avail      = in_array( $avail_raw, $avail_list, true ) ? $avail_raw : 'InStock';
        $brand    = get_post_meta( $post->ID, '_rankbix_seo_product_brand', true );
        $rating   = get_post_meta( $post->ID, '_rankbix_seo_review_rating', true );
        $schema   = [
            '@context'    => 'https://schema.org',
            '@type'       => 'Product',
            'name'        => get_the_title(),
            'url'         => get_permalink(),
            'description' => RankBixSEO_Meta::own_description( $post ) ?: ( RankBixSEO_Meta::content_locked( $post ) ? '' : wp_trim_words( RankBixSEO_ContentExtract::get( $post->ID, $post ), 40, '' ) ),
        ];
        // The same image as social shares (own social image, featured image, first image, site default).
        // An empty "image" is invalid for Google, so it is left out when there is none.
        $image = RankBixSEO_OpenGraph::instance()->get_og_image();
        if ( ! empty( $image['url'] ) ) $schema['image'] = $image['url'];
        if ( $brand ) $schema['brand'] = [ '@type' => 'Brand', 'name' => $brand ];
        $gtin = (string) get_post_meta( $post->ID, '_rankbix_seo_product_gtin', true );
        $mpn  = (string) get_post_meta( $post->ID, '_rankbix_seo_product_mpn', true );
        if ( '' !== $gtin ) $schema['gtin'] = $gtin;
        if ( '' !== $mpn )  $schema['mpn']  = $mpn;
        $price = self::price( (string) $price );
        if ( null !== $price ) {
            $schema['offers'] = [
                '@type'         => 'Offer',
                'price'         => $price,
                'priceCurrency' => strtoupper( $currency ),
                'availability'  => 'https://schema.org/' . $avail,
                'url'           => get_permalink(),
            ];
            $condition = (string) get_post_meta( $post->ID, '_rankbix_seo_product_condition', true );
            if ( in_array( $condition, [ 'NewCondition', 'UsedCondition', 'RefurbishedCondition', 'DamagedCondition' ], true ) ) {
                $schema['offers']['itemCondition'] = 'https://schema.org/' . $condition;
            }
        }
        if ( $rating ) {
            $review_count = (int) get_post_meta( $post->ID, '_rankbix_seo_review_count', true );
            if ( $review_count > 1 ) {
                $schema['aggregateRating'] = [ '@type' => 'AggregateRating', 'ratingValue' => (float) $rating, 'ratingCount' => $review_count, 'bestRating' => 5 ];
            } else {
                // Google requires an author on a Review; the post author wrote it.
                $schema['review'] = [
                    '@type'        => 'Review',
                    'reviewRating' => [ '@type' => 'Rating', 'ratingValue' => (float) $rating, 'bestRating' => 5 ],
                    'author'       => [ '@type' => 'Person', 'name' => get_the_author_meta( 'display_name', (int) $post->post_author ) ?: get_bloginfo( 'name' ) ],
                ];
            }
        }
        return $schema;
    }

    /**
     * A typed price as a schema number: "1,299.00", "1.299,00", "12,50", "£9.99" and "0" all work. Null when
     * there is no number, so a wrong price is never published.
     */
    public static function price( string $raw ): ?string {
        $p = (string) preg_replace( '/[^0-9.,]/', '', $raw );
        if ( '' === $p || ! preg_match( '/[0-9]/', $p ) ) return null;
        $dot   = strrpos( $p, '.' );
        $comma = strrpos( $p, ',' );
        if ( false !== $dot && false !== $comma ) {
            // Both: the last one is the decimal mark.
            $p = $dot > $comma ? str_replace( ',', '', $p ) : str_replace( [ '.', ',' ], [ '', '.' ], $p );
        } elseif ( false !== $comma ) {
            // Only commas: "12,50" is a decimal, "1,299" and "1,299,000" are thousands.
            $p = ( 1 === substr_count( $p, ',' ) && strlen( $p ) - $comma - 1 <= 2 ) ? str_replace( ',', '.', $p ) : str_replace( ',', '', $p );
        } elseif ( substr_count( $p, '.' ) > 1 ) {
            $p = str_replace( '.', '', $p ); // "1.299.000"
        }
        return is_numeric( $p ) ? (string) ( 0 + $p ) : null;
    }

    private function howto_schema(): ?array {
        global $post;
        $steps     = get_post_meta( $post->ID, '_rankbix_seo_howto_steps', true );
        $totaltime = get_post_meta( $post->ID, '_rankbix_seo_howto_totaltime', true );
        if ( empty( $steps ) || ! is_array( $steps ) ) return null;

        $step_objs = [];
        foreach ( $steps as $i => $step ) {
            $name = trim( $step['name'] ?? '' );
            $text = trim( $step['text'] ?? '' );
            if ( ! $name && ! $text ) continue;
            $step_objs[] = [
                '@type' => 'HowToStep',
                'name'  => $name ?: 'Step ' . ( $i + 1 ),
                'text'  => $text,
            ];
        }

        if ( empty( $step_objs ) ) return null;

        $schema = [
            '@context'    => 'https://schema.org',
            '@type'       => 'HowTo',
            'name'        => get_the_title(),
            'description' => RankBixSEO_Meta::own_description( $post ) ?: ( RankBixSEO_Meta::content_locked( $post ) ? '' : wp_trim_words( wp_strip_all_tags( $post->post_content ), 40, '' ) ),
            'step'        => $step_objs,
        ];
        if ( $totaltime && preg_match( '/^P[0-9YMWDTHS]+$/', $totaltime ) ) $schema['totalTime'] = $totaltime;
        $thumb = get_the_post_thumbnail_url( $post, 'large' );
        if ( $thumb ) $schema['image'] = $thumb;
        return $schema;
    }
}
