<?php
/**
 * Page-builder-aware content extractor.
 *
 * Returns the visible text (or HTML) of a post regardless of which page
 * builder was used. Supported builders:
 *
 *  - Gutenberg / Classic editor  (native post_content)
 *  - Divi                        (shortcodes inside post_content)
 *  - WPBakery / Visual Composer  (shortcodes inside post_content)
 *  - Elementor                   (_elementor_data JSON meta)
 *  - Beaver Builder              (_fl_builder_data serialised meta)
 *  - Bricks Builder              (_bricks_page_content_2 meta; the published page when it uses dynamic data)
 *  - Oxygen Builder              (ct_builder_shortcodes meta)
 *  - Kirki, Breakdance, Oxygen 6, Brizy, Thrive, Zion, Themify and other builders whose data cannot be read
 *    directly: the published page is read once (from admin, AJAX, cron or WP-CLI only) and the text of its
 *    main area is kept with the post until the post changes. See from_rendered_page().
 *
 * All results are cached per post ID for the lifetime of the request so
 * multiple callers (keyword analysis, audit, score, schema, …) pay the
 * extraction cost only once.
 *
 * @package RankBixSEO
 */

defined( 'ABSPATH' ) || exit;

class RankBixSEO_ContentExtract {

    /** In-request HTML cache: post_id → HTML string. */
    private static array $html_cache = [];

    /**
     * Minimum characters of visible text before we consider a source
     * "sufficient" and stop trying other builders.
     */
    private const MIN_CHARS = 50;

    /* ------------------------------------------------------------------
     * Public API
     * ------------------------------------------------------------------ */

    /**
     * Plain text suitable for word-count, keyword-density, and
     * keyword-in-content checks.
     *
     * @param int          $post_id Post ID.
     * @param WP_Post|null $post    Optional WP_Post to avoid a re-fetch.
     * @return string
     */
    public static function word_count( string $text ): int {
        $text = wp_strip_all_tags( $text );
        // str_word_count() only understands English letters, so Hindi, Arabic, Russian and similar text counted as ~0.
        if ( preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u', $text ) ) {
            // Scripts written without spaces: roughly 2 characters per word.
            return (int) ceil( preg_match_all( '/[\p{L}\p{N}]/u', $text ) / 2 );
        }
        // Words in any script, keeping contractions like "don't" as one word and skipping bare numbers, as before.
        return (int) preg_match_all( "/[\p{L}\p{M}]+(?:['\x{2019}][\p{L}\p{M}]+)*/u", $text );
    }

    public static function get( int $post_id, ?\WP_Post $post = null ): string {
        return wp_strip_all_tags( self::get_html( $post_id, $post ) );
    }

    /**
     * HTML content suitable for structural checks:
     * headings (<h2>/<h3>), images (<img>), and links (<a href>).
     *
     * For post_content builders the real HTML is returned.
     * For Elementor / BB / Bricks the method re-assembles HTML from
     * widget settings (e.g. wraps heading-widget text in <h2> tags).
     *
     * @param int          $post_id Post ID.
     * @param WP_Post|null $post    Optional WP_Post to avoid a re-fetch.
     * @return string
     */
    public static function get_html( int $post_id, ?\WP_Post $post = null ): string {
        if ( isset( self::$html_cache[ $post_id ] ) ) {
            return self::$html_cache[ $post_id ];
        }

        if ( null === $post ) {
            $post = get_post( $post_id );
        }
        if ( ! $post ) {
            return self::$html_cache[ $post_id ] = '';
        }

        $html = self::from_post_content( $post )
             ?: self::from_elementor( $post_id )
             ?: self::from_beaver_builder( $post_id )
             ?: self::from_bricks( $post_id )
             ?: self::from_oxygen( $post_id )
             ?: self::from_rendered_page( $post );

        return self::$html_cache[ $post_id ] = (string) $html;
    }

    /**
     * Invalidate the cache for one post (or all posts when $post_id = 0).
     * Call after saving a post if you need fresh results in the same request.
     */
    /**
     * The editor's unsaved content for this request's checks, so the SEO analysis follows what is being typed
     * instead of the last saved version. Used only when that content would be read anyway (block or classic
     * editor content with enough text); a page builder page keeps its builder content. Request memory only:
     * nothing is cached elsewhere or saved.
     */
    public static function use_live_html( int $post_id, \WP_Post $post, string $html ): bool {
        $live               = clone $post;
        $live->post_content = $html;
        $from_editor        = self::from_post_content( $live );
        if ( '' === $from_editor ) return false;
        self::$html_cache[ $post_id ] = $from_editor;
        return true;
    }

    public static function flush( int $post_id = 0 ): void {
        if ( $post_id ) {
            unset( self::$html_cache[ $post_id ] );
        } else {
            self::$html_cache = [];
        }
    }

    /* ------------------------------------------------------------------
     * Extractors  -  each returns HTML or empty string
     * ------------------------------------------------------------------ */

    /**
     * Gutenberg, Classic editor, Divi, WPBakery, Kadence, and any builder
     * that stores content in post_content.
     *
     * Shortcode tags are stripped (keeping inner content / inner HTML) so
     * Divi [et_pb_text]<p>…</p>[/et_pb_text] and WPBakery
     * [vc_column_text]<p>…</p>[/vc_column_text] yield their HTML without
     * executing the shortcode handlers (which may have side-effects).
     */
    private static function from_post_content( \WP_Post $post ): string {
        // Remove [tag attr="…"] and [/tag] markers but keep inner HTML.
        $html = (string) preg_replace( '/\[\/?\w[\w-]*[^\]]*\]/', '', $post->post_content );
        return self::is_sufficient( wp_strip_all_tags( $html ) ) ? $html : '';
    }

    /* ------------------------------------------------------------------
     * Elementor
     * ------------------------------------------------------------------ */

    /**
     * Elementor stores a deeply nested JSON tree in _elementor_data.
     * We recursively walk the tree and reconstruct HTML from widget settings:
     *  – heading widget   → <h{N}>title</h{N}>
     *  – text-editor widget → settings.editor (already HTML)
     *  – text widget        → settings.text   (already HTML)
     *  – image widget       → <img …/>
     *  – button widget      → <a href="…">label</a>
     *  – any other widget   → plain-text values of common text fields
     */
    private static function from_elementor( int $post_id ): string {
        $json = (string) get_post_meta( $post_id, '_elementor_data', true );
        if ( ! $json ) {
            return '';
        }

        $tree = json_decode( $json, true );
        if ( ! is_array( $tree ) ) {
            return '';
        }

        $parts = [];
        self::walk_elementor( $tree, $parts );
        $html = implode( "\n", array_filter( $parts ) );
        return self::is_sufficient( wp_strip_all_tags( $html ) ) ? $html : '';
    }

    /** @param array<int,string> $parts */
    private static function walk_elementor( array $elements, array &$parts ): void {
        static $plain_keys = [ 'title', 'description', 'caption', 'text', 'content' ];

        foreach ( $elements as $el ) {
            if ( ! is_array( $el ) ) {
                continue;
            }

            $type     = (string) ( $el['elType']     ?? '' );
            $widget   = (string) ( $el['widgetType'] ?? '' );
            $settings = (array)  ( $el['settings']   ?? [] );

            if ( 'widget' === $type ) {
                switch ( $widget ) {
                    case 'heading':
                        // Elementor heading widget has a header_size (h1-h6, default h2).
                        $tag = (string) ( $settings['header_size'] ?? 'h2' );
                        if ( ! in_array( $tag, [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ], true ) ) {
                            $tag = 'h2';
                        }
                        $parts[] = '<' . $tag . '>' . esc_html( $settings['title'] ?? '' ) . '</' . $tag . '>';
                        break;

                    case 'text-editor':
                        // editor field contains HTML (the Elementor rich-text editor output).
                        if ( ! empty( $settings['editor'] ) ) {
                            $parts[] = (string) $settings['editor'];
                        }
                        break;

                    case 'text':
                        if ( ! empty( $settings['text'] ) ) {
                            $parts[] = (string) $settings['text'];
                        }
                        break;

                    case 'image':
                        $img_url = (string) ( $settings['image']['url'] ?? '' );
                        if ( $img_url ) {
                            $img_id  = (int) ( $settings['image']['id'] ?? 0 );
                            $alt     = $img_id
                                ? (string) get_post_meta( $img_id, '_wp_attachment_image_alt', true )
                                : (string) ( $settings['caption'] ?? '' );
                            $parts[] = '<img src="' . esc_url( $img_url ) . '" alt="' . esc_attr( $alt ) . '" />';
                        }
                        break;

                    case 'button':
                        $url = (string) ( $settings['link']['url'] ?? '' );
                        if ( $url ) {
                            $parts[] = '<a href="' . esc_url( $url ) . '">' . esc_html( $settings['text'] ?? 'Button' ) . '</a>';
                        }
                        break;

                    default:
                        // Generic fallback: extract any plain-text settings fields.
                        foreach ( $plain_keys as $k ) {
                            if ( ! empty( $settings[ $k ] ) && is_string( $settings[ $k ] ) ) {
                                $val = trim( wp_strip_all_tags( html_entity_decode( $settings[ $k ], ENT_QUOTES, 'UTF-8' ) ) );
                                if ( mb_strlen( $val ) > 2 ) {
                                    $parts[] = '<p>' . esc_html( $val ) . '</p>';
                                }
                            }
                        }
                        // Also check for editor / html keys (some third-party widgets).
                        foreach ( [ 'editor', 'html', 'content_html' ] as $k ) {
                            if ( ! empty( $settings[ $k ] ) && is_string( $settings[ $k ] ) ) {
                                $parts[] = (string) $settings[ $k ];
                            }
                        }
                }
            }

            // Recurse into child elements (sections, columns, containers).
            if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
                self::walk_elementor( $el['elements'], $parts );
            }
        }
    }

    /* ------------------------------------------------------------------
     * Beaver Builder
     * ------------------------------------------------------------------ */

    /**
     * Beaver Builder stores all layout nodes as a flat PHP array (serialised)
     * in _fl_builder_data. Each node is a stdClass with a $type and $settings.
     */
    private static function from_beaver_builder( int $post_id ): string {
        $nodes = get_post_meta( $post_id, '_fl_builder_data', true );
        if ( ! $nodes || ! is_array( $nodes ) ) {
            return '';
        }

        $parts = [];
        foreach ( $nodes as $node ) {
            if ( ! isset( $node->settings ) ) {
                continue;
            }
            $s    = $node->settings;
            $type = (string) ( $node->type ?? '' );

            // Rich-text / basic-text module
            if ( ! empty( $s->text ) ) {
                $parts[] = (string) $s->text;
            }
            // Heading module
            if ( ! empty( $s->heading ) ) {
                $tag = (string) ( $s->tag ?? 'h2' );
                if ( ! in_array( $tag, [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ], true ) ) {
                    $tag = 'h2';
                }
                $parts[] = '<' . $tag . '>' . esc_html( $s->heading ) . '</' . $tag . '>';
            }
            // HTML module
            if ( ! empty( $s->html ) ) {
                $parts[] = (string) $s->html;
            }
            // Photo module
            if ( ! empty( $s->src ) ) {
                $parts[] = '<img src="' . esc_url( $s->src ) . '" alt="' . esc_attr( $s->alt ?? '' ) . '" />';
            }
            // Button / call-to-action link
            if ( ! empty( $s->link ) && ! empty( $s->text ) ) {
                $parts[] = '<a href="' . esc_url( $s->link ) . '">' . esc_html( $s->text ) . '</a>';
            }
        }

        $html = implode( "\n", array_filter( $parts ) );
        return self::is_sufficient( wp_strip_all_tags( $html ) ) ? $html : '';
    }

    /* ------------------------------------------------------------------
     * Bricks Builder
     * ------------------------------------------------------------------ */

    /** Meta keys that hold a post's own Bricks content: current Bricks first, then older versions. */
    const BRICKS_KEYS = [ '_bricks_page_content_2', '_bricks_page_content', '_bricks_page_elements', '_bricks_data' ];

    /**
     * Bricks stores its elements as a flat array (each with a parent and child ids) in _bricks_page_content_2.
     * Text holding dynamic data tags ({post_title}, {acf_price}, {acpt_box_field}, {cf_name}...) is only known
     * once the page is built, so such a page returns '' here and the published page is read instead
     * (from_rendered_page()).
     */
    private static function from_bricks( int $post_id ): string {
        $raw = '';
        foreach ( self::BRICKS_KEYS as $key ) {
            $raw = get_post_meta( $post_id, $key, true );
            if ( $raw ) break;
        }

        if ( ! $raw ) {
            return '';
        }

        $elements = is_string( $raw ) ? json_decode( $raw, true ) : (array) $raw;
        if ( ! is_array( $elements ) ) {
            return '';
        }

        $parts = [];
        self::walk_bricks( $elements, $parts );
        $html = implode( "\n", array_filter( $parts ) );
        if ( self::has_dynamic_tags( $html ) ) return '';
        return self::is_sufficient( wp_strip_all_tags( $html ) ) ? $html : '';
    }

    /** Bricks dynamic data tags: {post_title}, {acf_price}, {acpt_box_field}, {cf_name}, {echo:my_function}... */
    private static function has_dynamic_tags( string $html ): bool {
        return (bool) preg_match( '/\{(?:echo:)?[a-z][a-z0-9_]*(?::[^{}\s][^{}]*)?\}/', $html );
    }

    /** The site runs the Bricks theme (or a child of it): its templates can build a post's page. */
    private static function bricks_theme(): bool {
        return defined( 'BRICKS_VERSION' ) || 'bricks' === get_template();
    }

    /** @param array<int,string> $parts */
    private static function walk_bricks( array $elements, array &$parts ): void {
        foreach ( $elements as $el ) {
            if ( ! is_array( $el ) ) {
                continue;
            }
            $name     = (string) ( $el['name']     ?? '' );
            $settings = (array)  ( $el['settings'] ?? [] );

            switch ( $name ) {
                case 'heading':
                    $tag = (string) ( $settings['tag'] ?? 'h2' );
                    if ( ! in_array( $tag, [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ], true ) ) {
                        $tag = 'h2';
                    }
                    $text = wp_strip_all_tags( (string) ( $settings['text'] ?? '' ) );
                    if ( $text ) {
                        $parts[] = '<' . $tag . '>' . esc_html( $text ) . '</' . $tag . '>';
                    }
                    break;

                case 'text':
                case 'text-basic':
                    if ( ! empty( $settings['text'] ) ) {
                        $parts[] = (string) $settings['text'];
                    }
                    break;

                case 'rich-text':
                    if ( ! empty( $settings['content'] ) ) {
                        $parts[] = (string) $settings['content'];
                    }
                    break;

                case 'image':
                    $url = (string) ( $settings['image']['url'] ?? '' );
                    if ( $url ) {
                        $alt     = (string) ( $settings['image_alt'] ?? '' );
                        $parts[] = '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" />';
                    }
                    break;

                case 'button':
                    $url  = (string) ( $settings['link']['url'] ?? '' );
                    $text = (string) ( $settings['text']        ?? '' );
                    if ( $url ) {
                        $parts[] = '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
                    }
                    break;

                default:
                    // Generic: grab any text/content/html setting.
                    foreach ( [ 'text', 'content', 'html', 'description' ] as $k ) {
                        if ( ! empty( $settings[ $k ] ) && is_string( $settings[ $k ] ) ) {
                            $val = trim( $settings[ $k ] );
                            if ( mb_strlen( wp_strip_all_tags( $val ) ) > 2 ) {
                                $parts[] = $val;
                            }
                        }
                    }
            }

            // Recurse into child elements.
            if ( ! empty( $el['children'] ) && is_array( $el['children'] ) ) {
                self::walk_bricks( $el['children'], $parts );
            }
        }
    }

    /* ------------------------------------------------------------------
     * Oxygen Builder
     * ------------------------------------------------------------------ */

    /**
     * Oxygen stores its layout as shortcode-like syntax in ct_builder_shortcodes.
     * We strip all tags and shortcode markers to get plain text, then wrap it
     * in a <div> so structural regex still finds at least paragraph-level text.
     */
    private static function from_oxygen( int $post_id ): string {
        $raw = (string) get_post_meta( $post_id, 'ct_builder_shortcodes', true );
        if ( ! $raw ) {
            return '';
        }

        // Strip shortcode brackets, keeping inner content.
        $clean = preg_replace( '/\[\/?\w[\w-]*[^\]]*\]/', '', $raw );
        $clean = wp_strip_all_tags( (string) $clean );
        $clean = trim( (string) preg_replace( '/\s{2,}/', ' ', $clean ) );

        return self::is_sufficient( $clean ) ? '<p>' . esc_html( $clean ) . '</p>' : '';
    }

    /* ------------------------------------------------------------------
     * Helper
     * ------------------------------------------------------------------ */

    /* ------------------------------------------------------------------
     * Builders whose data cannot be read: the published page itself
     * ------------------------------------------------------------------ */

    /** Post meta that holds the main HTML of the rendered page, with the post's modified time it belongs to. */
    const RENDER_META = '_rankbix_seo_rendered';

    /** Added to the page request so that request never tries to read itself. */
    const RENDER_FLAG = 'rankbix_seo_render';

    /** Builders that keep the page outside post_content in a format we do not read: their marker meta keys. */
    const RENDER_MARKERS = [
        'kirki', 'kirki_editor_mode',                            // Kirki
        '_breakdance_data', 'breakdance_data', '_oxygen_data',    // Breakdance, Oxygen 6
        'brizy', 'brizy_post_uid',                               // Brizy
        'tve_updated_post', 'tcb_editor_enabled',                // Thrive Architect
        '_zionbuilder_page_elements',                            // Zion Builder
        '_themify_builder_settings_json',                        // Themify Builder
        'ct_builder_json',                                       // Oxygen 4 JSON
        '_bricks_page_content_2', '_bricks_editor_mode',         // Bricks with dynamic data (see from_bricks())
    ];

    /**
     * HTML of the main area of the published page, for builders listed in RENDER_MARKERS. The page is requested only
     * from admin, AJAX, cron or WP-CLI (never while a visitor's page is being built, which would request itself), and
     * the result is kept with the post until its modified time changes. Page views only read that saved copy.
     */
    private static function from_rendered_page( \WP_Post $post ): string {
        if ( 'publish' !== $post->post_status || '' !== $post->post_password ) return '';
        $uses_builder = false;
        foreach ( self::RENDER_MARKERS as $key ) {
            if ( metadata_exists( 'post', $post->ID, $key ) ) { $uses_builder = true; break; }
        }
        // On a Bricks site a template can build the whole page (for example from ACPT or ACF fields) while the
        // post itself holds little or no text; this reader only runs when nothing else found enough text.
        if ( ! $uses_builder && self::bricks_theme() ) $uses_builder = true;
        /**
         * Filter whether the published page is read to find the content of this post.
         *
         * @param bool    $uses_builder True when a builder that keeps content outside post_content was found.
         * @param WP_Post $post         The post.
         */
        if ( ! apply_filters( 'rankbix_seo_read_rendered_page', $uses_builder, $post ) ) return '';

        $stamp = (string) $post->post_modified_gmt;
        $saved = get_post_meta( $post->ID, self::RENDER_META, true );
        if ( is_array( $saved ) && ( $saved['stamp'] ?? '' ) === $stamp ) return (string) ( $saved['html'] ?? '' );

        $may_request = ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) )
            && empty( $_GET[ self::RENDER_FLAG ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only
        if ( ! $may_request || get_transient( 'rankbix_seo_render_wait_' . $post->ID ) ) return '';

        // A screen that lists many posts must not wait for many page loads: a few per request, the rest on later
        // requests (each result is kept with its post). Cron and WP-CLI have time, so they have no limit.
        static $fetches = 0;
        $background = wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
        if ( ! $background && $fetches >= (int) apply_filters( 'rankbix_seo_render_fetch_limit', 3 ) ) return '';
        $fetches++;

        $res = wp_remote_get( add_query_arg( self::RENDER_FLAG, '1', get_permalink( $post ) ), [
            'timeout'     => 10,
            'redirection' => 3,
            'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP core hook name.
        ] );
        $html = ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) )
            ? self::main_html( (string) wp_remote_retrieve_body( $res ) )
            : '';
        if ( '' === $html ) {
            set_transient( 'rankbix_seo_render_wait_' . $post->ID, 1, 10 * MINUTE_IN_SECONDS ); // do not retry on every request
            return '';
        }
        update_post_meta( $post->ID, self::RENDER_META, [ 'stamp' => $stamp, 'html' => mb_substr( $html, 0, 300000 ) ] );
        return $html;
    }

    /** The main content of a full page: <main>, else <article>, else <body>, without header, footer, menus and scripts. */
    private static function main_html( string $page ): string {
        if ( '' === trim( $page ) || ! class_exists( 'DOMDocument' ) ) return '';
        $doc  = new \DOMDocument();
        $prev = libxml_use_internal_errors( true );
        $doc->loadHTML( '<?xml encoding="UTF-8">' . $page );
        libxml_clear_errors();
        libxml_use_internal_errors( $prev );
        $xp = new \DOMXPath( $doc );
        $drop = '//script|//style|//noscript|//template|//svg|//iframe|//form|//header|//footer|//nav|//aside'
            . '|//*[@id="wpadminbar"]|//*[@id="comments"]|//*[@role="banner" or @role="contentinfo" or @role="navigation" or @role="complementary"]'
            . '|//*[contains(concat(" ", normalize-space(@class), " "), " screen-reader-text ")]';
        foreach ( iterator_to_array( $xp->query( $drop ) ) as $node ) {
            if ( $node->parentNode ) $node->parentNode->removeChild( $node );
        }
        $main = $xp->query( '//main|//*[@role="main"]' )->item( 0 )
            ?: $xp->query( '//article' )->item( 0 )
            ?: $doc->getElementsByTagName( 'body' )->item( 0 );
        if ( ! $main ) return '';
        $html = '';
        foreach ( $main->childNodes as $child ) {
            $html .= $doc->saveHTML( $child );
        }
        return self::is_sufficient( wp_strip_all_tags( $html ) ) ? $html : '';
    }

    private static function is_sufficient( string $text ): bool {
        return mb_strlen( trim( $text ) ) >= self::MIN_CHARS;
    }
}
