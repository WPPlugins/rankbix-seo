<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_Meta {

    private array $pre_update_data = [];

    public function __construct() {
        add_theme_support( 'title-tag' );
        add_filter( 'pre_get_document_title', [ $this, 'get_title' ], 99 );
        add_action( 'wp_head',               [ $this, 'output_meta_tags' ], 1 );
        add_action( 'add_meta_boxes',        [ $this, 'register_meta_box' ] );
        add_action( 'save_post',             [ $this, 'save_meta_box' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'wp_ajax_rankbix_seo_analyze_keyword',    [ $this, 'ajax_analyze_keyword' ] );
        add_action( 'wp_ajax_rankbix_seo_ai_meta',            [ $this, 'ajax_ai_meta' ] );
        add_action( 'wp_ajax_rankbix_seo_link_suggest',       [ $this, 'ajax_link_suggest' ] );
        add_action( 'wp_ajax_rankbix_seo_get_provider_models', [ $this, 'ajax_get_provider_models' ] );
        add_action( 'current_screen', function ( WP_Screen $screen ): void {
            if ( 'edit' !== $screen->base || empty( $screen->post_type ) ) return;
            $enabled = get_option( 'rankbix_seo_enabled_post_types' );
            $enabled = is_array( $enabled ) ? $enabled : array_values( get_post_types( [ 'public' => true ] ) );
            if ( ! in_array( $screen->post_type, $enabled, true ) ) return;
            $pt        = $screen->post_type;
            $col_hook  = 'post' === $pt ? 'manage_posts_columns'       : ( 'page' === $pt ? 'manage_pages_columns'       : "manage_{$pt}_posts_columns" );
            $cell_hook = 'post' === $pt ? 'manage_posts_custom_column' : ( 'page' === $pt ? 'manage_pages_custom_column' : "manage_{$pt}_posts_custom_column" );
            add_filter( $col_hook,  [ $this, 'add_score_column' ] );
            add_action( $cell_hook, [ $this, 'render_score_column' ], 10, 2 );
        } );
        add_action( 'restrict_manage_posts',       [ $this, 'cornerstone_filter_dropdown' ] );
        add_action( 'restrict_manage_posts',       [ $this, 'add_seo_score_filter' ] );
        add_filter( 'parse_query',                 [ $this, 'cornerstone_filter_query' ] );
        add_action( 'pre_get_posts',               [ $this, 'apply_seo_score_filter' ] );
        add_filter( 'rankbix_seo_calculate_post_score', [ $this, 'filter_get_post_score' ], 10, 2 );
        add_action( 'pre_post_update', [ $this, 'capture_pre_update_permalink' ], 1, 2 );
        add_action( 'save_post',       [ $this, 'maybe_create_slug_redirect' ], 9999, 3 );
        add_action( 'admin_notices',   [ $this, 'slug_redirect_notice' ] );
        add_action( 'add_attachment',  [ $this, 'auto_alt_from_title' ] );
    }

    public function filter_get_post_score( int $default, int $post_id ): int {
        $post  = get_post( $post_id );
        if ( ! $post ) return $default;
        $title = (string) get_post_meta( $post_id, '_rankbix_seo_title',          true );
        $desc  = (string) get_post_meta( $post_id, '_rankbix_seo_description',    true );
        $kw    = (string) get_post_meta( $post_id, '_rankbix_seo_focus_keyword',  true );
        if ( class_exists( 'RankBixPro_ContentAI' ) ) {
            $result = RankBixPro_ContentAI::instance()->calculate( $post_id );
            return isset( $result['score'] ) ? (int) $result['score'] : $default;
        }
        return $this->calculate_score( $post, $title, $desc, $kw );
    }

    public function enqueue_assets( string $hook ): void {
        if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) return;

        wp_enqueue_style( 'rankbix-seo-meta-box', RANKBIX_SEO_URL . 'assets/css/meta-box.css', [], RANKBIX_SEO_VERSION );
        wp_enqueue_media();

        global $post;
        if ( ! $post ) return;

        $faq_items   = get_post_meta( $post->ID, '_rankbix_seo_faq', true );
        $howto_steps = get_post_meta( $post->ID, '_rankbix_seo_howto_steps', true );
        if ( ! is_array( $faq_items ) )   $faq_items   = [];
        if ( ! is_array( $howto_steps ) ) $howto_steps = [];

        // Define rmsMbTab early  -  inline onclick handlers on tab buttons fire before
        // the footer JS loads, so we need the function available immediately.
        wp_add_inline_script( 'jquery', 'window.rmsMbTab=function(id,btn){'
            . 'document.querySelectorAll(".rankbix-seo-mb-panel").forEach(function(p){p.classList.remove("active");});'
            . 'document.querySelectorAll(".rankbix-seo-mb-tab").forEach(function(b){b.classList.remove("active");});'
            . 'var p=document.getElementById("rankbix-seopanel-"+id);if(p)p.classList.add("active");'
            . 'if(btn)btn.classList.add("active");};'
            // Sync the duplicate noindex checkboxes on SEO tab and Advanced tab.
            . 'document.addEventListener("DOMContentLoaded",function(){'
            . 'var boxes=document.querySelectorAll("input[name=rankbix_seo_noindex]");'
            . 'boxes.forEach(function(cb){'
            . 'cb.addEventListener("change",function(){'
            . 'boxes.forEach(function(b){b.checked=cb.checked;});'
            . '});});});'
        );

        wp_enqueue_script( 'rankbix-seo-meta-box', RANKBIX_SEO_URL . 'assets/js/meta-box.js', [ 'jquery' ], RANKBIX_SEO_VERSION, true );
        wp_localize_script( 'rankbix-seo-meta-box', 'rankbixSeoMeta', [
            'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
            'nonceKw'      => wp_create_nonce( 'rankbix_seo_analyze_keyword' ),
            'nonceAi'      => wp_create_nonce( 'rankbix_seo_ai_meta' ),
            'nonceSuggest' => wp_create_nonce( 'rankbix_seo_link_suggest' ),
            'postId'       => $post->ID,
            'postTitle'    => get_the_title( $post ),
            'postContent'  => wp_trim_words( RankBixSEO_ContentExtract::get( $post->ID, $post ), 500, '' ),
            'siteName'     => get_bloginfo( 'name' ),
            'hasFocus'     => (bool) get_post_meta( $post->ID, '_rankbix_seo_focus_keyword', true ),
            'initialScore' => (int) get_post_meta( $post->ID, '_rankbix_seo_score', true ),
            'faqCount'     => count( $faq_items ),
            'howtoCount'   => count( $howto_steps ),
            'defaultOg'    => (string) ( wp_get_attachment_image_url( get_option( 'rankbix_seo_og_default_image' ), 'large' ) ?: '' ),
            'nonceModels'     => wp_create_nonce( 'rankbix_seo_get_provider_models' ),
            'availableModels' => [],
            'preferredModels' => [
                'openai' => (string) get_option( 'rankbix_seo_ai_model_openai', '' ),
                'claude' => (string) get_option( 'rankbix_seo_ai_model_claude', '' ),
                'gemini' => (string) get_option( 'rankbix_seo_ai_model_gemini', '' ),
                'groq'   => (string) get_option( 'rankbix_seo_ai_model_groq', '' ),
                'cohere' => (string) get_option( 'rankbix_seo_ai_model_cohere', '' ),
            ],
        ] );
    }

    /**
     * Discover available models for configured AI providers using saved API keys.
     * Returns an associative array: [ 'openai' => [ 'gpt-4o', ... ], 'gemini' => [...], 'claude' => [...], 'cohere' => [...] ]
     * This is a best-effort call and will not throw on failure.
     *
     * @return array
     */
    private function get_provider_models(): array {
        $models = [];

        // OpenAI
        $openai_key = trim( get_option( 'rankbix_seo_openai_key', '' ) );
        if ( $openai_key ) {
            $resp = wp_remote_get( 'https://api.openai.com/v1/models', [ 'headers' => [ 'Authorization' => 'Bearer ' . $openai_key ], 'timeout' => 10 ] );
            if ( ! is_wp_error( $resp ) && wp_remote_retrieve_response_code( $resp ) === 200 ) {
                $body = json_decode( wp_remote_retrieve_body( $resp ), true );
                if ( isset( $body['data'] ) && is_array( $body['data'] ) ) {
                    $models['openai'] = array_values( array_filter( array_map( function( $m ) { return isset( $m['id'] ) ? (string) $m['id'] : ''; }, $body['data'] ) ) );
                }
            }
        }

        // Anthropic (Claude)
        $anthropic = trim( get_option( 'rankbix_seo_anthropic_key', '' ) );
        if ( $anthropic ) {
            $resp = wp_remote_get( 'https://api.anthropic.com/v1/models', [ 'headers' => [ 'x-api-key' => $anthropic ], 'timeout' => 10 ] );
            if ( ! is_wp_error( $resp ) && wp_remote_retrieve_response_code( $resp ) === 200 ) {
                $body = json_decode( wp_remote_retrieve_body( $resp ), true );
                if ( isset( $body['models'] ) && is_array( $body['models'] ) ) {
                    $models['claude'] = array_values( array_filter( array_map( function( $m ) { return isset( $m['id'] ) ? (string) $m['id'] : ( isset( $m['name'] ) ? (string) $m['name'] : '' ); }, $body['models'] ) ) );
                }
            }
        }

        // Google Gemini (Generative Language API)
        $gemini_key = trim( get_option( 'rankbix_seo_gemini_key', '' ) );
        if ( $gemini_key ) {
            $resp = wp_remote_get( 'https://generativelanguage.googleapis.com/v1/models', [
                'timeout' => 10,
                'headers' => [ 'X-Goog-Api-Key' => $gemini_key ],
            ] );
            if ( ! is_wp_error( $resp ) && wp_remote_retrieve_response_code( $resp ) === 200 ) {
                $body = json_decode( wp_remote_retrieve_body( $resp ), true );
                if ( isset( $body['models'] ) && is_array( $body['models'] ) ) {
                    // Strip the "models/" prefix  -  the API returns "models/gemini-2.0-flash"
                    // but the generate URL already contains "/models/", so using the full name
                    // doubles it and causes a 404.
                    $models['gemini'] = array_map( function( $m ) {
                        $name = isset( $m['name'] ) ? $m['name'] : $m;
                        return str_replace( 'models/', '', $name );
                    }, $body['models'] );
                }
            }
        }

        // Groq (OpenAI-compatible models endpoint)
        $groq = trim( get_option( 'rankbix_seo_groq_key', '' ) );
        if ( $groq ) {
            $resp = wp_remote_get( 'https://api.groq.com/openai/v1/models', [ 'headers' => [ 'Authorization' => 'Bearer ' . $groq ], 'timeout' => 10 ] );
            if ( ! is_wp_error( $resp ) && wp_remote_retrieve_response_code( $resp ) === 200 ) {
                $body = json_decode( wp_remote_retrieve_body( $resp ), true );
                if ( isset( $body['data'] ) && is_array( $body['data'] ) ) {
                    $models['groq'] = array_map( function( $m ) { return $m['id'] ?? $m; }, $body['data'] );
                }
            }
        }

        // Cohere
        $cohere = trim( get_option( 'rankbix_seo_cohere_key', '' ) );
        if ( $cohere ) {
            $resp = wp_remote_get( 'https://api.cohere.com/v1/models', [ 'headers' => [ 'Authorization' => 'Bearer ' . $cohere ], 'timeout' => 10 ] );
            if ( ! is_wp_error( $resp ) && wp_remote_retrieve_response_code( $resp ) === 200 ) {
                $body = json_decode( wp_remote_retrieve_body( $resp ), true );
                if ( isset( $body['models'] ) && is_array( $body['models'] ) ) {
                    $models['cohere'] = array_map( function( $m ) { return $m['name'] ?? $m['id'] ?? $m; }, $body['models'] );
                }
            }
        }

        return $models;
    }

    public function register_meta_box(): void {
        $all  = get_post_types( [ 'public' => true ], 'names' );
        unset( $all['attachment'] );
        $saved   = get_option( 'rankbix_seo_enabled_post_types' );
        $enabled = is_array( $saved ) ? $saved : array_values( get_post_types( [ 'public' => true ] ) );
        foreach ( array_intersect( array_keys( $all ), $enabled ) as $cpt ) {
            add_meta_box( 'rankbix_seo_meta_box', __( 'Rank Bix SEO', 'rankbix-seo' ), [ $this, 'render_meta_box' ], $cpt, 'normal', 'high' );
        }
    }

    public function render_meta_box( WP_Post $post ): void {
        wp_nonce_field( 'rankbix_seo_save_meta', 'rankbix_seo_nonce' );

        $title       = get_post_meta( $post->ID, '_rankbix_seo_title', true );
        $desc        = get_post_meta( $post->ID, '_rankbix_seo_description', true );
        $noindex     = get_post_meta( $post->ID, '_rankbix_seo_noindex', true );
        $focus       = get_post_meta( $post->ID, '_rankbix_seo_focus_keyword', true );
        $canonical   = get_post_meta( $post->ID, '_rankbix_seo_canonical', true );
        $focus_multi = get_post_meta( $post->ID, '_rankbix_seo_focus_keywords_extra', true ) ?: '';
        $cornerstone  = get_post_meta( $post->ID, '_rankbix_seo_cornerstone', true );
        $hf_disabled  = get_post_meta( $post->ID, '_rankbix_seo_hf_disable', true );
        $post_url    = get_permalink( $post );
        $post_title  = get_the_title( $post );

        $is_wc_product = ( $post->post_type === 'product' ) && function_exists( 'wc_get_product' );

        $faq_items = get_post_meta( $post->ID, '_rankbix_seo_faq', true );
        if ( ! is_array( $faq_items ) ) $faq_items = [];

        $og_image_id  = get_post_meta( $post->ID, '_rankbix_seo_og_image_id', true );
        $og_image_url = $this->get_social_preview_image( $post->ID );

        $robots_noindex   = get_post_meta( $post->ID, '_rankbix_seo_noindex',   true );
        $robots_nofollow  = get_post_meta( $post->ID, '_rankbix_seo_nofollow',  true );
        $robots_noarchive = get_post_meta( $post->ID, '_rankbix_seo_noarchive', true );
        $robots_nosnippet = get_post_meta( $post->ID, '_rankbix_seo_nosnippet', true );
        $robots_maxsnip   = get_post_meta( $post->ID, '_rankbix_seo_maxsnippet', true );

        $schema_type      = get_post_meta( $post->ID, '_rankbix_seo_schema_type', true ) ?: 'auto';
        $review_rating    = get_post_meta( $post->ID, '_rankbix_seo_review_rating', true );
        $review_author    = get_post_meta( $post->ID, '_rankbix_seo_review_author', true );
        $review_item      = get_post_meta( $post->ID, '_rankbix_seo_review_item', true );
        $product_price    = get_post_meta( $post->ID, '_rankbix_seo_product_price', true );
        $product_currency = get_post_meta( $post->ID, '_rankbix_seo_product_currency', true ) ?: 'USD';
        $product_avail    = get_post_meta( $post->ID, '_rankbix_seo_product_avail', true ) ?: 'InStock'; // schema value, not translated
        $product_brand    = get_post_meta( $post->ID, '_rankbix_seo_product_brand', true );

        $howto_steps = get_post_meta( $post->ID, '_rankbix_seo_howto_steps', true );
        if ( ! is_array( $howto_steps ) ) $howto_steps = [];
        $howto_totaltime = get_post_meta( $post->ID, '_rankbix_seo_howto_totaltime', true );

        $toc_enabled      = get_post_meta( $post->ID, '_rankbix_seo_toc_enabled', true );
        $toc_title        = get_post_meta( $post->ID, '_rankbix_seo_toc_title', true ) ?: __( 'Table of Contents', 'rankbix-seo' );
        $toc_columns      = (int) ( get_post_meta( $post->ID, '_rankbix_seo_toc_columns', true ) ?: 1 );
        $toc_collapsible  = get_post_meta( $post->ID, '_rankbix_seo_toc_collapsible', true );
        $toc_exclude      = get_post_meta( $post->ID, '_rankbix_seo_toc_exclude', true );

        $home_url = home_url();
        $internal_count = $external_count = $nofollow_count = 0;
        if ( $post->post_content ) {
            preg_match_all( '#href=["\']([^"\']+)["\']#i', $post->post_content, $href_m );
            foreach ( $href_m[1] ?? [] as $href ) {
                if ( strpos( $href, $home_url ) === 0 || ( isset( $href[0] ) && $href[0] === '/' ) ) {
                    $internal_count++;
                } elseif ( preg_match( '#^https?://#i', $href ) ) {
                    $external_count++;
                }
            }
            preg_match_all( '#rel=["\'][^"\']*nofollow#i', $post->post_content, $nf_m );
            $nofollow_count = count( $nf_m[0] );
        }

        $mb_word_count   = str_word_count( RankBixSEO_ContentExtract::get( $post->ID, $post ) );
        $mb_reading_time = max( 1, (int) round( $mb_word_count / 200 ) );

        $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
        ?>
        <div class="rankbix-seo-mb">
            <?php if ( $cornerstone ): ?>
            <div class="rankbix-seo-cornerstone-notice">Cornerstone Content: This is your most comprehensive resource on its topic.</div>
            <?php endif; ?>
            <?php
            // Live duplicate check - never reads stale stored flags.
            $dup_flags = $this->get_duplicate_meta_flags( $post->ID );
            $dup_title = $dup_flags['title'];
            $dup_desc  = $dup_flags['desc'];
            if ( $dup_title || $dup_desc ) : ?>
            <div class="rankbix-seo-dup-notice">
                <?php if ( $dup_title ) : ?>
                <div><?php esc_html_e( 'Duplicate SEO title - another published page uses the same title. Unique titles help search engines understand which page to rank.', 'rankbix-seo' ); ?></div>
                <?php endif; ?>
                <?php if ( $dup_desc ) : ?>
                <div><?php esc_html_e( 'Duplicate meta description - another published page uses the same description. Unique descriptions improve click-through rates.', 'rankbix-seo' ); ?></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php
            // Thin content notice: warn when this post is being auto-noindexed.
            $thin_threshold  = absint( get_option( 'rankbix_seo_thin_content_words', 0 ) );
            $thin_post_types = (array) apply_filters( 'rankbix_seo_thin_content_post_types', [ 'post' ] );
            if ( $thin_threshold > 0
                 && in_array( $post->post_type, $thin_post_types, true )
                 && 'publish' === $post->post_status
                 && get_post_meta( $post->ID, '_rankbix_seo_noindex', true ) !== '1'
                 && '1' !== get_option( 'rankbix_seo_noindex_pt_' . $post->post_type ) ) {
                $thin_word_count = str_word_count( RankBixSEO_ContentExtract::get( $post->ID, $post ) );
                if ( $thin_word_count < $thin_threshold ) : ?>
            <div class="rankbix-seo-thin-notice">
                <?php printf(
                    /* translators: 1: word count, 2: threshold */
                    esc_html__( 'Auto-noindex active - %1$d words detected, below your %2$d-word threshold. Add more content or adjust the threshold in Settings → Robots & Indexing to remove noindex.', 'rankbix-seo' ),
                    absint( $thin_word_count ),
                    absint( $thin_threshold )
                ); ?>
            </div>
            <?php endif;
            } ?>

            <div class="rankbix-seo-mb-tabs">
                <button class="rankbix-seo-mb-tab active" onclick="rmsMbTab('seo',this)" type="button"><?php echo wp_kses_post( RankBixSEO_Icons::tab( 'seo', 'SEO' ) ); ?></button>
                <button class="rankbix-seo-mb-tab" onclick="rmsMbTab('ai',this)" type="button"><?php echo wp_kses_post( RankBixSEO_Icons::tab( 'ai', 'AI Meta' ) ); ?></button>
                <button class="rankbix-seo-mb-tab" onclick="rmsMbTab('faq',this)" type="button"><?php echo wp_kses_post( RankBixSEO_Icons::tab( 'faq', 'FAQ Schema' ) ); ?></button>
                <button class="rankbix-seo-mb-tab" onclick="rmsMbTab('social',this)" type="button"><?php echo wp_kses_post( RankBixSEO_Icons::tab( 'social', 'Social Preview' ) ); ?></button>
                <button class="rankbix-seo-mb-tab" onclick="rmsMbTab('schema',this)" type="button"><?php echo wp_kses_post( RankBixSEO_Icons::tab( 'schema', 'Schema' ) ); ?></button>
                <button class="rankbix-seo-mb-tab" onclick="rmsMbTab('advanced',this)" type="button"><?php echo wp_kses_post( RankBixSEO_Icons::tab( 'advanced', 'Advanced' ) ); ?></button>
                <button class="rankbix-seo-mb-tab" onclick="rmsMbTab('readability',this)" type="button"><?php echo wp_kses_post( RankBixSEO_Icons::tab( 'readability', 'Readability' ) ); ?></button>
            </div>

            <!-- SEO tab -->
            <div id="rankbix-seopanel-seo" class="rankbix-seo-mb-panel active">

                <!-- Keyword header: live score ring + focus keyword + KD chip -->
                <?php
                $parsed_url = wp_parse_url( $post_url );
                $url_segs   = array_filter( explode( '/', trim( $parsed_url['path'] ?? '', '/' ) ) );
                $breadcrumb = $site_host;
                if ( $url_segs ) {
                    $breadcrumb .= ' › ' . implode( ' › ', array_slice( array_values( $url_segs ), 0, 3 ) );
                }
                $favicon_url = get_site_icon_url( 16 );
                ?>
                <div class="rbs-mb-kw-header">
                    <div class="rbs-mb-score-outer">
                        <div class="rbs-mb-score-wrap">
                            <svg class="rbs-mb-score-ring" viewBox="0 0 56 56" xmlns="http://www.w3.org/2000/svg">
                                <circle class="rbs-mb-ring-track" cx="28" cy="28" r="22"/>
                                <circle class="rbs-mb-ring-fill" id="rbs_mb_ring_fill" cx="28" cy="28" r="22" stroke-dasharray="138.2" stroke-dashoffset="138.2"/>
                            </svg>
                            <span class="rbs-mb-score-num" id="rbs_mb_score_num">-</span>
                        </div>
                        <span class="rbs-mb-score-label" id="rbs_mb_score_label"></span>
                    </div>
                    <div class="rbs-mb-kw-field">
                        <label for="rankbix_seo_focus"><?php esc_html_e( 'Focus Keyword', 'rankbix-seo' ); ?></label>
                        <div class="rankbix-seo-flex">
                            <input type="text" id="rankbix_seo_focus" name="rankbix_seo_focus_keyword"
                                   value="<?php echo esc_attr( $focus ); ?>"
                                   placeholder="<?php esc_attr_e( 'Enter your focus keyword...', 'rankbix-seo' ); ?>"
                                   oninput="rmsLiveAnalyze()"
                                   class="rankbix-seo-flex-1">
                            <?php if ( rankbix_seo_module( 'keyword_analysis' ) ) : ?>
                            <button type="button" class="rankbix-seo-btn rankbix-seo-primary rbs-kw-analyze-btn" onclick="rmsRunAnalysis()"><?php esc_html_e( 'Analyze', 'rankbix-seo' ); ?></button>
                            <?php endif; ?>
                        </div>
                        <div class="rbs-content-stats">
                            <span class="rbs-kd-chip" id="rbs_kd_chip" style="display:none">KD: --</span>
                            <span class="rbs-stat-sep"></span>
                            <span class="rbs-stat-item" title="Post word count">
                                <svg width="11" height="11" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" xmlns="http://www.w3.org/2000/svg"><path d="M2 4h12M2 8h8M2 12h10"/></svg>
                                <span id="rbs_stat_words"><?php echo number_format( $mb_word_count ); ?></span> words
                            </span>
                            <span class="rbs-stat-dot">·</span>
                            <span class="rbs-stat-item" title="Estimated reading time">
                                <svg width="11" height="11" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" xmlns="http://www.w3.org/2000/svg"><circle cx="8" cy="8" r="6.5"/><polyline points="8,4.5 8,8 10.5,10"/></svg>
                                <span id="rbs_stat_read"><?php echo absint( $mb_reading_time ); ?></span> min read
                            </span>
                            <?php if ( $internal_count + $external_count > 0 ) : ?>
                            <span class="rbs-stat-dot">·</span>
                            <span class="rbs-stat-item" title="Internal links"><?php echo absint( $internal_count ); ?> internal</span>
                            <span class="rbs-stat-dot">·</span>
                            <span class="rbs-stat-item" title="External links"><?php echo absint( $external_count ); ?> external links</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Search Preview (collapsible) -->
                <!-- Search Preview: custom collapsible with Desktop / Mobile toggle -->
                <div class="rbs-serp-section">
                    <div class="rbs-serp-card">
                        <div class="rbs-serp-header">
                            <button type="button" class="rbs-serp-toggle-btn" onclick="rmsToggleSerp(this)" aria-expanded="true">
                                <svg class="rbs-serp-chevron" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4,6 8,10 12,6"/></svg>
                                <span><?php esc_html_e( 'Search Preview', 'rankbix-seo' ); ?></span>
                            </button>
                            <div class="rbs-serp-device-toggle">
                                <button type="button" class="rbs-serp-device-btn active" data-view="desktop" onclick="rbsSerpView('desktop',this)">
                                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" xmlns="http://www.w3.org/2000/svg"><rect x="1" y="2" width="14" height="10" rx="1.5"/><line x1="5" y1="14" x2="11" y2="14"/><line x1="8" y1="12" x2="8" y2="14"/></svg>
                                    Desktop
                                </button>
                                <button type="button" class="rbs-serp-device-btn" data-view="mobile" onclick="rbsSerpView('mobile',this)">
                                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" xmlns="http://www.w3.org/2000/svg"><rect x="4.5" y="1" width="7" height="14" rx="1.5"/><circle cx="8" cy="12.5" r="0.7" fill="currentColor" stroke="none"/></svg>
                                    Mobile
                                </button>
                            </div>
                        </div>
                        <div id="rbs_serp_panel" class="rbs-serp-panel">

                        <!-- Desktop SERP -->
                        <div id="rbs_serp_desktop" class="rbs-serp-view rankbix-seo-serp">
                            <div class="rbp-serp-url-row">
                                <div class="rbp-serp-favicon">
                                    <?php if ( $favicon_url ) : ?>
                                    <img src="<?php echo esc_url( $favicon_url ); ?>" width="16" height="16" alt="">
                                    <?php else : ?>
                                    <svg width="14" height="14" viewBox="0 0 14 14" xmlns="http://www.w3.org/2000/svg"><circle cx="7" cy="7" r="7" fill="#e8eaed"/><text x="7" y="11" text-anchor="middle" font-size="8" fill="#5f6368" font-family="arial,sans-serif">G</text></svg>
                                    <?php endif; ?>
                                </div>
                                <div class="rbp-serp-url-info">
                                    <div class="rbp-serp-site-name"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></div>
                                    <div class="rbp-serp-breadcrumb"><?php echo esc_html( $breadcrumb ); ?></div>
                                </div>
                                <div class="rbp-serp-kebab">&#8942;</div>
                            </div>
                            <div class="rbs-serp-desktop-body">
                                <div class="rbs-serp-desktop-text">
                                    <div class="rbp-serp-title" id="rankbix_seo_prev_title"><?php echo esc_html( $title ?: $post_title ); ?></div>
                                    <div class="rbp-serp-desc-row">
                                        <span class="rbp-serp-date"><?php echo esc_html( get_the_date( 'M j, Y', $post ) ); ?>  - </span><span id="rankbix_seo_prev_desc"><?php echo esc_html( $desc ); ?></span>
                                    </div>
                                </div>
                                <img id="rankbix_seo_prev_img" src="<?php echo esc_url( $og_image_url ); ?>" class="rbs-serp-thumb<?php echo $og_image_url ? '' : ' rankbix-seo-hidden'; ?>" alt="">
                            </div>
                        </div>

                        <!-- Mobile SERP -->
                        <div id="rbs_serp_mobile" class="rbs-serp-view" style="display:none">
                            <div class="rbs-serp-mobile-card">
                                <div class="rbp-serp-url-row">
                                    <div class="rbp-serp-favicon">
                                        <?php if ( $favicon_url ) : ?>
                                        <img src="<?php echo esc_url( $favicon_url ); ?>" width="16" height="16" alt="">
                                        <?php else : ?>
                                        <svg width="14" height="14" viewBox="0 0 14 14" xmlns="http://www.w3.org/2000/svg"><circle cx="7" cy="7" r="7" fill="#e8eaed"/><text x="7" y="11" text-anchor="middle" font-size="8" fill="#5f6368" font-family="arial,sans-serif">G</text></svg>
                                        <?php endif; ?>
                                    </div>
                                    <div class="rbp-serp-url-info">
                                        <div class="rbp-serp-site-name"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></div>
                                        <div class="rbp-serp-breadcrumb"><?php echo esc_html( $breadcrumb ); ?></div>
                                    </div>
                                    <div class="rbp-serp-kebab">&#8942;</div>
                                </div>
                                <div class="rbs-serp-mobile-body">
                                    <div class="rbs-serp-mobile-text">
                                        <div class="rbs-serp-mobile-title" id="rbs_serp_m_title"><?php echo esc_html( $title ?: $post_title ); ?></div>
                                        <div class="rbs-serp-mobile-desc">
                                            <span class="rbp-serp-date"><?php echo esc_html( get_the_date( 'M j, Y', $post ) ); ?> - </span><span id="rbs_serp_m_desc"><?php echo esc_html( $desc ); ?></span>
                                        </div>
                                    </div>
                                    <img id="rbs_serp_m_img" src="<?php echo esc_url( $og_image_url ); ?>" class="rbs-serp-thumb rbs-serp-thumb--mobile<?php echo $og_image_url ? '' : ' rankbix-seo-hidden'; ?>" alt="">
                                </div>
                            </div>
                        </div>

                        </div>
                    </div>
                </div>

                <!-- SEO fields card: Title, Description, Canonical -->
                <div class="rbs-seo-fields-card">

                    <div class="rankbix-seo-mb-sm">
                        <label for="rankbix_seo_title"><?php esc_html_e( 'SEO Title', 'rankbix-seo' ); ?> <small class="rankbix-seo-small-note">(50-60 chars)</small> <span class="rbs-kw-indicator" id="rbs_kw_in_title"></span></label>
                        <input type="text" id="rankbix_seo_title" name="rankbix_seo_title"
                               value="<?php echo esc_attr( $title ); ?>"
                               placeholder="<?php echo esc_attr( $post_title ); ?>"
                               maxlength="60"
                               oninput="rmsCount(this,'rankbix_seo_tc',50,60);rmsLenBar('rbs_title_fill',this.value.length,50,60);document.getElementById('rankbix_seo_prev_title').textContent=this.value||'<?php echo esc_js( $post_title ); ?>';rmsUpdateKwIndicators()">
                        <?php
                        $rbs_tlen = mb_strlen( $title );
                        $rbs_tcls = $rbs_tlen > 60 ? 'bad' : ( $rbs_tlen >= 50 ? 'good' : 'warn' );
                        $rbs_tpct = $rbs_tlen > 0 ? min( 100, (int) round( $rbs_tlen / 60 * 100 ) ) : 0;
                        ?>
                        <div class="rbs-len-bar-wrap">
                            <div class="rbs-len-track"><div class="rbs-len-fill <?php echo esc_attr( $rbs_tcls ); ?>" id="rbs_title_fill" style="width:<?php echo esc_attr( $rbs_tpct ); ?>%"></div></div>
                            <div class="rankbix-seo-counter <?php echo esc_attr( $rbs_tcls ); ?>" id="rankbix_seo_tc"><?php echo esc_html( $rbs_tlen ); ?>/60</div>
                        </div>
                    </div>

                    <div class="rbs-fields-divider"></div>

                    <div class="rankbix-seo-mb-sm">
                        <label for="rankbix_seo_desc"><?php esc_html_e( 'Meta Description', 'rankbix-seo' ); ?> <small class="rankbix-seo-small-note">(120-160 chars)</small> <span class="rbs-kw-indicator" id="rbs_kw_in_desc"></span></label>
                        <textarea id="rankbix_seo_desc" name="rankbix_seo_description"
                                  placeholder="<?php esc_attr_e( 'Write a compelling meta description...', 'rankbix-seo' ); ?>"
                                  maxlength="160"
                                  oninput="rmsCount(this,'rankbix_seo_dc',120,160);rmsLenBar('rbs_desc_fill',this.value.length,120,160);document.getElementById('rankbix_seo_prev_desc').textContent=this.value;rmsUpdateKwIndicators()"><?php echo esc_textarea( $desc ); ?></textarea>
                        <?php
                        $rbs_dlen = mb_strlen( $desc );
                        $rbs_dcls = $rbs_dlen > 160 ? 'bad' : ( $rbs_dlen >= 120 ? 'good' : 'warn' );
                        $rbs_dpct = $rbs_dlen > 0 ? min( 100, (int) round( $rbs_dlen / 160 * 100 ) ) : 0;
                        ?>
                        <div class="rbs-len-bar-wrap">
                            <div class="rbs-len-track"><div class="rbs-len-fill <?php echo esc_attr( $rbs_dcls ); ?>" id="rbs_desc_fill" style="width:<?php echo esc_attr( $rbs_dpct ); ?>%"></div></div>
                            <div class="rankbix-seo-counter <?php echo esc_attr( $rbs_dcls ); ?>" id="rankbix_seo_dc"><?php echo esc_html( $rbs_dlen ); ?>/160</div>
                        </div>
                    </div>

                    <div class="rbs-fields-divider"></div>

                    <div class="rankbix-seo-mb-sm" style="margin-bottom:0">
                        <label for="rankbix_seo_canonical"><?php esc_html_e( 'Canonical URL', 'rankbix-seo' ); ?> <small class="rankbix-seo-small-note">(leave blank to use post URL)</small></label>
                        <input type="text" id="rankbix_seo_canonical" name="rankbix_seo_canonical"
                               value="<?php echo esc_url( $canonical ); ?>"
                               placeholder="<?php echo esc_url( $post_url ); ?>">
                    </div>

                </div><!-- /.rbs-seo-fields-card -->

                <?php if ( $is_wc_product ): ?>
                <div class="rankbix-seo-woo-section">
                    <h4>WooCommerce Product SEO</h4>
                    <div class="rankbix-seo-woo-grid">
                        <div>
                            <label>Brand</label>
                            <input type="text" name="rankbix_seo_product_brand" value="<?php echo esc_attr( get_post_meta( $post->ID, '_rankbix_seo_product_brand', true ) ); ?>" placeholder="e.g. Apple">
                        </div>
                        <div>
                            <label>GTIN</label>
                            <input type="text" name="rankbix_seo_product_gtin" value="<?php echo esc_attr( get_post_meta( $post->ID, '_rankbix_seo_product_gtin', true ) ); ?>" placeholder="012345678901">
                        </div>
                        <div>
                            <label>MPN</label>
                            <input type="text" name="rankbix_seo_product_mpn" value="<?php echo esc_attr( get_post_meta( $post->ID, '_rankbix_seo_product_mpn', true ) ); ?>" placeholder="Part Number">
                        </div>
                        <div>
                            <label>Condition</label>
                            <select name="rankbix_seo_product_condition">
                            <?php
                            $cond = get_post_meta( $post->ID, '_rankbix_seo_product_condition', true );
                            $conditions = [
                                'NewCondition'         => 'New',
                                'UsedCondition'        => 'Used',
                                'RefurbishedCondition' => 'Refurbished',
                            ];
                            foreach ( $conditions as $cv => $cl ) : ?>
                            <option value="<?php echo esc_attr( $cv ); ?>" <?php selected( $cond, $cv ); ?>><?php echo esc_html( $cl ); ?></option>
                            <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="rankbix-seo-flex-wrap rankbix-seo-mt-8">
                    <label class="rankbix-seo-inline-label">
                        <input type="checkbox" name="rankbix_seo_cornerstone" value="1" <?php checked( $cornerstone, '1' ); ?>>
                        <strong>Cornerstone Content</strong>
                    </label>
                    <label class="rankbix-seo-inline-label">
                        <input type="checkbox" name="rankbix_seo_noindex" value="1" <?php checked( $noindex, '1' ); ?>>
                        Noindex this page
                    </label>
                </div>

                <?php if ( rankbix_seo_module( 'keyword_analysis' ) ) : ?>
                <div class="rankbix-seo-analysis-wrap">
                    <button type="button" class="rankbix-seo-analysis-toggle" onclick="rmsToggleAnalysis(this)" aria-expanded="true">
                        <span><?php esc_html_e( 'SEO Analysis', 'rankbix-seo' ); ?></span>
                        <svg class="rankbix-seo-analysis-chevron" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4,6 8,10 12,6"/></svg>
                    </button>
                    <div id="rankbix_seo_analysis_panel" class="rankbix-seo-analysis-panel">
                        <?php if ( $focus ) : ?>
                            <div class="rankbix-seo-muted-13"><?php esc_html_e( 'Loading…', 'rankbix-seo' ); ?></div>
                        <?php else : ?>
                            <div class="rankbix-seo-muted-13 rankbix-seo-text-center"><?php esc_html_e( 'Enter a focus keyword above to see analysis', 'rankbix-seo' ); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php do_action( 'rankbix_seo_after_keyword_field', $post ); ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- AI Meta tab -->
            <div id="rankbix-seopanel-ai" class="rankbix-seo-mb-panel">
                <div class="rankbix-seo-ai-box">
                    <div class="rankbix-seo-ai-header">AI Meta Generator <span id="rankbix_seo_active_badge" class="rankbix-seo-active-badge"></span></div>
                    <div class="rankbix-seo-ai-body">
                        <div class="rankbix-seo-flex-gap-12 rankbix-seo-mb-14">
                            <div>
                                <label class="rankbix-seo-field-label-strong">AI Provider &amp; Model</label>
                                <select id="rankbix_seo_ai_provider_model" onchange="rmsOnProviderChange()" class="rankbix-seo-select">
                                    <option value="">Select AI Provider</option>
                                    <?php
                                    $has = [
                                        'claude' => (bool) get_option( 'rankbix_seo_anthropic_key', '' ),
                                        'openai' => (bool) get_option( 'rankbix_seo_openai_key', '' ),
                                        'gemini' => (bool) get_option( 'rankbix_seo_gemini_key', '' ),
                                        'groq'   => (bool) get_option( 'rankbix_seo_groq_key', '' ),
                                        'cohere' => (bool) get_option( 'rankbix_seo_cohere_key', '' ),
                                    ];
                                    $providers = [
                                        'claude|claude-haiku-4-5'  => [ 'Claude Haiku',     $has['claude'], 'fast/cheap' ],
                                        'claude|claude-sonnet-4-5' => [ 'Claude Sonnet',    $has['claude'], 'balanced' ],
                                        'openai|gpt-4o-mini'       => [ 'GPT-4o Mini',      $has['openai'], 'fast/cheap' ],
                                        'openai|gpt-4o'            => [ 'GPT-4o',           $has['openai'], 'capable' ],
                                        'gemini|gemini-2.0-flash'  => [ 'Gemini 2.0 Flash', $has['gemini'], 'FREE' ],
                                        'gemini|gemini-2.5-flash'  => [ 'Gemini 2.5 Flash', $has['gemini'], 'FREE' ],
                                        'groq|llama3-8b-8192'      => [ 'Groq Llama3 8B',  $has['groq'],   'FREE fastest' ],
                                        'groq|llama3-70b-8192'     => [ 'Groq Llama3 70B', $has['groq'],   'FREE smart' ],
                                        'cohere|command-r'         => [ 'Cohere Command R', $has['cohere'], 'FREE tier' ],
                                    ];
                                    foreach ( $providers as $val => [ $label, $has_key, $note ] ) {
										$suffix   = $has_key ? " - $note" : ' - key missing';
										$disabled = $has_key ? '' : 'disabled';

										echo '<option value="' . esc_attr( $val ) . '" ' . esc_attr( $disabled ) . '>' . esc_html( $label . $suffix ) . '</option>' . "\n";
									}
                                    ?>
                                </select>
                            </div>
                            <div>
                                <label class="rankbix-seo-field-label-strong">Tone</label>
                                <select id="rankbix_seo_ai_tone" class="rankbix-seo-select">
                                    <option value="professional">Professional</option>
                                    <option value="conversational">Conversational</option>
                                    <option value="compelling">Compelling / Sales</option>
                                    <option value="informative">Informative</option>
                                    <option value="curiosity">Curiosity / Question</option>
                                </select>
                            </div>
                        </div>
                        <div id="rankbix_seo_no_key_warn" class="rankbix-seo-ai-warn">
                            API key not set. <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-settings#advanced' ) ); ?>" target="_blank" class="rankbix-seo-link-strong">Settings &rarr; Advanced &rarr; AI Keys</a>
                        </div>
                        <div class="rankbix-seo-ai-buttons">
						<button type="button"
							class="rankbix-seo-btn rankbix-seo-primary"
							onclick="rmsAiGenerate('both')"
							id="rankbix_seo_ai_btn_both"
							disabled>
							<?php esc_html_e( 'Generate Title + Description', 'rankbix-seo' ); ?>
						</button>

						<button type="button"
							class="rankbix-seo-btn rankbix-seo-secondary"
							onclick="rmsAiGenerate('title')"
							id="rankbix_seo_ai_btn_title"
							disabled>
							<?php esc_html_e( 'Title Only', 'rankbix-seo' ); ?>
						</button>

						<button type="button"
							class="rankbix-seo-btn rankbix-seo-secondary"
							onclick="rmsAiGenerate('desc')"
							id="rankbix_seo_ai_btn_desc"
							disabled>
							<?php esc_html_e( 'Description Only', 'rankbix-seo' ); ?>
						</button>
					</div>
                        <div id="rankbix_seo_ai_title_wrap" class="rankbix-seo-ai-result-wrap">
                            <label>Suggested SEO Title</label>
                            <div class="rankbix-seo-ai-result" id="rankbix_seo_ai_title_result"></div>
                            <button type="button" class="rankbix-seo-btn rankbix-seo-green" onclick="rmsApplyAi('title')">Use This Title</button>
                        </div>
                        <div id="rankbix_seo_ai_desc_wrap" class="rankbix-seo-ai-result-wrap">
                            <label>Suggested Meta Description</label>
                            <div class="rankbix-seo-ai-result" id="rankbix_seo_ai_desc_result"></div>
                            <button type="button" class="rankbix-seo-btn rankbix-seo-green" onclick="rmsApplyAi('desc')">Use This Description</button>
                        </div>
                        <div id="rankbix_seo_ai_error" class="rankbix-seo-ai-error"></div>
                    </div>
                </div>
            </div>

            <!-- FAQ Schema tab -->
            <div id="rankbix-seopanel-faq" class="rankbix-seo-mb-panel">
                <p class="rankbix-seo-muted-13">FAQ items are output as <strong>FAQPage JSON-LD schema</strong> and can earn expandable Q&amp;A rich results in Google.</p>
                <div id="rankbix_seo_faq_list">
                    <?php foreach ( $faq_items as $idx => $item ): ?>
                          <div class="rankbix-seo-faq-item" id="rankbix_seo_faq_<?php echo esc_attr( $idx ); ?>">
                              <?php echo esc_html__( 'Question', 'rankbix-seo' ); ?> <?php echo esc_html( $idx + 1 ); ?>
                                <div class="rankbix-seo-mb-8">
                           <input type="text"
							name="rankbix_seo_faq[<?php echo esc_attr( $idx ); ?>][q]"
							value="<?php echo esc_attr( $item['q'] ?? '' ); ?>"
							placeholder="<?php esc_attr_e( 'e.g. What is RankBix SEO?', 'rankbix-seo' ); ?>">
                           <textarea
							name="rankbix_seo_faq[<?php echo esc_attr( $idx ); ?>][a]"
							placeholder="<?php esc_attr_e( 'Write a clear, helpful answer...', 'rankbix-seo' ); ?>"
						><?php echo esc_textarea( $item['a'] ?? '' ); ?></textarea>
                        </div>
                        <button type="button" class="rankbix-seo-faq-remove" onclick="rmsFaqRemove(this)" title="Remove">&times;</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="rankbix-seo-btn rankbix-seo-primary rankbix-seo-mt-10" onclick="rmsFaqAdd()">Add FAQ Item</button>
                <?php if ( ! empty( $faq_items ) ): ?>
                <div class="rankbix-seo-faq-preview">
                    <strong><?php echo count( $faq_items ); ?> FAQ item<?php echo count( $faq_items ) > 1 ? 's' : ''; ?></strong> will be output as FAQPage schema.
                    <a href="https://search.google.com/test/rich-results" target="_blank" class="rankbix-seo-ml-6">Test with Google &rarr;</a>
                </div>
                <?php endif; ?>
            </div>

            <!-- Social Preview tab -->
            <div id="rankbix-seopanel-social" class="rankbix-seo-mb-panel">
                <p class="rankbix-seo-muted-13">Control how your post appears when shared on Facebook, LinkedIn, and Twitter/X.</p>
                <div class="rankbix-seo-mb-16">
                    <label class="rankbix-seo-field-label-strong">Social Share Image (OG Image)</label>
                    <div class="rankbix-seo-flex-gap-12">
                        <div id="rankbix_seo_og_preview_wrap" <?php echo $og_image_url ? '' : 'class="rankbix-seo-hidden"'; ?>>
                            <img id="rankbix_seo_og_preview_img" <?php echo $og_image_url ? 'src="' . esc_url( $og_image_url ) . '"' : ''; ?> class="rankbix-seo-img-preview-lg" alt="">
                        </div>
                        <div class="rankbix-seo-flex-grow">
                            <input type="hidden" name="rankbix_seo_og_image_id" id="rankbix_seo_og_image_id" value="<?php echo esc_attr( $og_image_id ); ?>">
                            <button type="button" class="rankbix-seo-btn rankbix-seo-secondary" id="rankbix_seo_og_upload_btn" onclick="rmsOgUpload()"><?php echo $og_image_url ? 'Change Image' : 'Select Image'; ?></button>
                            <?php if ( $og_image_url ): ?>
                            <button type="button" class="rankbix-seo-btn rankbix-seo-danger rankbix-seo-ml-6" onclick="rmsOgRemove()">&times; Remove</button>
                            <?php endif; ?>
                            <p class="rankbix-seo-small-muted">Recommended: 1200&times;630px. Falls back to featured image.</p>
                        </div>
                    </div>
                </div>
                <label class="rankbix-seo-field-label-strong">Preview</label>
                <div class="rankbix-seo-social-preview-grid">
                    <div>
                        <div class="rankbix-seo-social-preview-label fb">Facebook</div>
                        <div class="rankbix-seo-social-card">
                            <div class="rankbix-seo-social-card-img">
                                <?php if ( $og_image_url ): ?>
                                <img src="<?php echo esc_url( $og_image_url ); ?>" alt="" onerror="this.parentElement.innerHTML='<span class=\'placeholder\'>No image selected</span>'">
                                <?php else: ?>
                                <span class="placeholder">No image selected</span>
                                <?php endif; ?>
                            </div>
                            <div class="rankbix-seo-social-card-body fb">
                                <div class="rankbix-seo-social-card-domain"><?php echo esc_html( $site_host ); ?></div>
                                <div id="rankbix_seo_fb_title" class="rankbix-seo-social-card-title fb"><?php echo esc_html( $title ?: $post_title ); ?></div>
                                <div id="rankbix_seo_fb_desc" class="rankbix-seo-social-card-desc fb"><?php echo esc_html( $desc ?: wp_trim_words( wp_strip_all_tags( $post->post_content ), 20, '...' ) ); ?></div>
                            </div>
                        </div>
                    </div>
                    <div>
                        <div class="rankbix-seo-social-preview-label tw">Twitter / X</div>
                        <div class="rankbix-seo-social-card tw">
                            <div class="rankbix-seo-social-card-img">
                                <?php if ( $og_image_url ): ?>
                                <img src="<?php echo esc_url( $og_image_url ); ?>" alt="" onerror="this.parentElement.innerHTML='<span class=\'placeholder\'>No image selected</span>'">
                                <?php else: ?>
                                <span class="placeholder">No image selected</span>
                                <?php endif; ?>
                            </div>
                            <div class="rankbix-seo-social-card-body tw">
                                <div id="rankbix_seo_tw_title" class="rankbix-seo-social-card-title tw"><?php echo esc_html( $title ?: $post_title ); ?></div>
                                <div id="rankbix_seo_tw_desc" class="rankbix-seo-social-card-desc tw"><?php echo esc_html( $desc ?: wp_trim_words( wp_strip_all_tags( $post->post_content ), 20, '...' ) ); ?></div>
                                <div class="rankbix-seo-social-card-host"><?php echo esc_html( $site_host ); ?></div>
                            </div>
                        </div>
                    </div>
                    <div>
                        <div class="rankbix-seo-social-preview-label li">LinkedIn</div>
                        <div class="rankbix-seo-social-card li">
                            <div class="rankbix-seo-social-card-img">
                                <?php if ( $og_image_url ): ?>
                                <img src="<?php echo esc_url( $og_image_url ); ?>" alt="" onerror="this.parentElement.innerHTML='<span class=\'placeholder\'></span>'">
                                <?php else: ?>
                                <span class="placeholder"></span>
                                <?php endif; ?>
                            </div>
                            <div class="rankbix-seo-social-card-body li">
                                <div id="rankbix_seo_li_title" class="rankbix-seo-social-card-title li"><?php echo esc_html( $title ?: $post_title ); ?></div>
                                <div class="rankbix-seo-social-card-domain li"><?php echo esc_html( $site_host ); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Schema tab -->
            <div id="rankbix-seopanel-schema" class="rankbix-seo-mb-panel">
                <div class="rankbix-seo-mb-14">
                    <label class="rankbix-seo-field-label-strong">Schema Type</label>
                    <select name="rankbix_seo_schema_type" id="rankbix_seo_schema_type" onchange="rmsSchemaType(this.value)" class="rankbix-seo-select rankbix-seo-input-small">
                        <option value="auto"    <?php selected( $schema_type, 'auto' ); ?>>Auto (Article / WebPage)</option>
                        <option value="none"    <?php selected( $schema_type, 'none' ); ?>>None</option>
                        <option value="review"  <?php selected( $schema_type, 'review' ); ?>>Review</option>
                        <option value="product" <?php selected( $schema_type, 'product' ); ?>>Product</option>
                        <option value="howto"   <?php selected( $schema_type, 'howto' ); ?>>HowTo Guide</option>
                        <?php do_action( 'rankbix_seo_schema_type_options', $schema_type ); ?>
                    </select>
                </div>

                <div id="rankbix_seo_schema_review" class="rankbix-seo-schema-panel rankbix-seo-schema-review <?php echo $schema_type === 'review' ? 'visible' : ''; ?>">
                    <h4>Review Schema Fields</h4>
                    <div class="rankbix-seo-schema-grid">
                        <div><label>Item Reviewed</label><input type="text" name="rankbix_seo_review_item" value="<?php echo esc_attr( $review_item ); ?>" placeholder="e.g. iPhone 16 Pro"></div>
                        <div><label>Reviewer Name</label><input type="text" name="rankbix_seo_review_author" value="<?php echo esc_attr( $review_author ); ?>" placeholder="Reviewer"></div>
                        <div><label>Rating (1-5)</label><input type="number" name="rankbix_seo_review_rating" value="<?php echo esc_attr( $review_rating ); ?>" min="1" max="5" step="0.1" placeholder="4.5"></div>
                    </div>
                </div>

                <div id="rankbix_seo_schema_product" class="rankbix-seo-schema-panel rankbix-seo-schema-product <?php echo $schema_type === 'product' ? 'visible' : ''; ?>">
                    <h4>Product Schema Fields</h4>
                    <div class="rankbix-seo-schema-grid-4">
                        <div><label>Brand</label><input type="text" name="rankbix_seo_product_brand" value="<?php echo esc_attr( $product_brand ); ?>" placeholder="Apple"></div>
                        <div><label>Price</label><input type="text" name="rankbix_seo_product_price" value="<?php echo esc_attr( $product_price ); ?>" placeholder="99.99"></div>
                        <div><label>Currency</label><input type="text" name="rankbix_seo_product_currency" value="<?php echo esc_attr( $product_currency ); ?>" placeholder="USD" maxlength="3"></div>
                        <div>
                            <label>Availability</label>
                            <select name="rankbix_seo_product_avail">
                                <option value="InStock"       <?php selected( $product_avail, 'InStock' ); ?>>In Stock</option>
                                <option value="OutOfStock"    <?php selected( $product_avail, 'OutOfStock' ); ?>>Out of Stock</option>
                                <option value="PreOrder"      <?php selected( $product_avail, 'PreOrder' ); ?>>Pre-Order</option>
                                <option value="Discontinued"  <?php selected( $product_avail, 'Discontinued' ); ?>>Discontinued</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div id="rankbix_seo_schema_howto" class="rankbix-seo-schema-panel rankbix-seo-schema-howto <?php echo $schema_type === 'howto' ? 'visible' : ''; ?>">
                    <h4>HowTo Schema Fields</h4>
                    <div class="rankbix-seo-mb-10">
                        <label class="rankbix-seo-field-label-strong">Total Time (ISO 8601)</label>
                        <input type="text" name="rankbix_seo_howto_totaltime" value="<?php echo esc_attr( $howto_totaltime ); ?>" placeholder="PT30M" class="rankbix-seo-input-small">
                        <small class="rankbix-seo-small-muted rankbix-seo-ml-6">PT30M = 30 min, PT1H = 1 hr</small>
                    </div>
                    <div id="rankbix_seo_howto_steps_list">
                        <?php foreach ( $howto_steps as $si => $step ): ?>
                        <div class="rankbix-seo-howto-step">
                            <div class="rankbix-seo-howto-step-num">
							<?php
							printf(
								/* translators: %d: step number */
								esc_html__( 'Step %d', 'rankbix-seo' ),
								esc_html( $si + 1 )
							);
							?>
						</div>

						<input
							type="text"
							name="rankbix_seo_howto_steps[<?php echo esc_attr( $si ); ?>][name]"
							value="<?php echo esc_attr( $step['name'] ?? '' ); ?>"
							placeholder="<?php esc_attr_e( 'Step name', 'rankbix-seo' ); ?>"
						>

						<textarea
							name="rankbix_seo_howto_steps[<?php echo esc_attr( $si ); ?>][text]"
							placeholder="<?php esc_attr_e( 'Describe this step...', 'rankbix-seo' ); ?>"
						><?php echo esc_textarea( $step['text'] ?? '' ); ?></textarea>

                            <button type="button" class="rankbix-seo-howto-remove-btn">&times;</button>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="rankbix-seo-btn rankbix-seo-primary rankbix-seo-mt-6" onclick="rmsHowtoAdd()">Add Step</button>
                </div>
                <?php do_action( 'rankbix_seo_schema_panels', $post, $schema_type ); ?>
            </div>

            <!-- Advanced tab -->
            <div id="rankbix-seopanel-advanced" class="rankbix-seo-mb-panel">
                <div class="rankbix-seo-section-box">
                    <h4>Robots / Indexing</h4>
                    <div class="rankbix-seo-robots-grid">
                        <label><input type="checkbox" name="rankbix_seo_noindex"   value="1" <?php checked( $robots_noindex, '1' ); ?>><span><strong>noindex</strong> - Hide from search engines</span></label>
                        <label><input type="checkbox" name="rankbix_seo_nofollow"  value="1" <?php checked( $robots_nofollow, '1' ); ?>><span><strong>nofollow</strong> - Don't follow links</span></label>
                        <label><input type="checkbox" name="rankbix_seo_noarchive" value="1" <?php checked( $robots_noarchive, '1' ); ?>><span><strong>noarchive</strong> - No cached version</span></label>
                        <label><input type="checkbox" name="rankbix_seo_nosnippet" value="1" <?php checked( $robots_nosnippet, '1' ); ?>><span><strong>nosnippet</strong> - No description snippet</span></label>
                    </div>
                    <div class="rankbix-seo-max-snippet-row">
                        <label class="rankbix-seo-field-label-strong">max-snippet:</label>
                        <input type="number" name="rankbix_seo_maxsnippet" value="<?php echo esc_attr( $robots_maxsnip ); ?>" min="-1" max="300" placeholder="-1">
                        <small>-1 = unlimited, 0 = no snippet</small>
                    </div>
                </div>
                <?php if ( rankbix_seo_module( 'toc' ) ) : ?>
                <div class="rankbix-seo-section-box">
                    <h4>Table of Contents</h4>
                    <label class="rankbix-seo-inline-label rankbix-seo-mb-10">
                        <input type="checkbox" name="rankbix_seo_toc_enabled" value="1" <?php checked( $toc_enabled, '1' ); ?>>
                        <span>Auto-insert TOC before first paragraph</span>
                    </label>
                    <div class="rankbix-seo-flex">
                        <label class="rankbix-seo-small-muted">TOC Title:</label>
                        <input type="text" name="rankbix_seo_toc_title" value="<?php echo esc_attr( $toc_title ); ?>" placeholder="Table of Contents" class="rankbix-seo-input-medium">
                    </div>
                    <div class="rankbix-seo-flex rankbix-seo-mb-4" style="align-items:center;gap:8px;margin-top:8px">
                        <label class="rankbix-seo-small-muted">Columns:</label>
                        <div class="rbs-toc-col-picker">
                            <?php foreach ( [ 1, 2, 3 ] as $n ) : ?>
                            <label class="rbs-toc-col-opt<?php echo $toc_columns === $n ? ' active' : ''; ?>">
                                <input type="radio" name="rankbix_seo_toc_columns" value="<?php echo esc_attr( (string) $n ); ?>" <?php checked( $toc_columns, $n ); ?>>
                                <?php echo esc_html( (string) $n ); ?>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <span class="rankbix-seo-small-muted">(desktop only)</span>
                    </div>
                    <label class="rankbix-seo-inline-label" style="margin-top:8px">
                        <input type="checkbox" name="rankbix_seo_toc_collapsible" value="1" <?php checked( $toc_collapsible, '1' ); ?>>
                        <span>Allow collapsing</span>
                    </label>
                    <?php if ( class_exists( 'RankBixPro_TOC' ) ) : ?>
                    <div class="rankbix-seo-flex" style="flex-direction:column;gap:4px;margin-top:10px">
                        <label class="rankbix-seo-small-muted">Exclude headings <span class="rankbix-seo-status-badge active" style="font-size:10px;vertical-align:middle;margin-left:4px">Pro</span></label>
                        <textarea name="rankbix_seo_toc_exclude"
                                  rows="3"
                                  class="rankbix-seo-input-medium"
                                  style="resize:vertical;font-size:12px"
                                  placeholder="One heading per line (partial match)"><?php echo esc_textarea( $toc_exclude ); ?></textarea>
                    </div>
                    <?php endif; ?>
                    <p class="rankbix-seo-small-muted">Or use shortcode: <code>[rankbix_seo_toc]</code></p>
                </div>
                <?php endif; ?>
                <div class="rankbix-seo-section-box">
                    <h4>Link Analyser</h4>
                    <div class="rankbix-seo-link-stats">
                        <div class="rankbix-seo-link-stat">
                            <div class="num"><?php echo esc_html( $internal_count ); ?></div>
                            <div class="lbl">Internal Links</div>
                            <div class="hint <?php echo $internal_count < 2 ? 'low' : 'ok'; ?>"><?php echo $internal_count < 2 ? 'Add more' : 'Good'; ?></div>
                        </div>
                        <div class="rankbix-seo-link-stat">
                            <div class="num"><?php echo esc_html( max( 0, $external_count ) ); ?></div>
                            <div class="lbl">External Links</div>
                        </div>
                        <div class="rankbix-seo-link-stat">
                            <div class="num"><?php echo esc_html( $nofollow_count ); ?></div>
                            <div class="lbl">Nofollow Links</div>
                        </div>
                    </div>
                </div>
                <?php if ( rankbix_seo_module( 'header_footer' ) ) : ?>
                <div class="rankbix-seo-section-box">
                    <h4><?php esc_html_e( 'Header & Footer', 'rankbix-seo' ); ?></h4>
                    <label class="rankbix-seo-inline-label">
                        <input type="checkbox" name="rankbix_seo_hf_disable" value="1" <?php checked( $hf_disabled, '1' ); ?>>
                        <span><?php esc_html_e( 'Disable head/footer code injection on this post', 'rankbix-seo' ); ?></span>
                    </label>
                    <p class="rankbix-seo-small-muted" style="margin-top:4px"><?php esc_html_e( 'Use this for landing pages or pages with their own tracking setup.', 'rankbix-seo' ); ?></p>
                </div>
                <?php endif; ?>
            </div>

            <!-- Readability tab -->
            <div id="rankbix-seopanel-readability" class="rankbix-seo-mb-panel">
                <div class="rankbix-seo-read-header">
                    <div class="rankbix-seo-read-score-box">
                        <div id="rankbix_seo_read_score" class="score">-</div>
                        <div class="sub">Flesch Score</div>
                        <div id="rankbix_seo_read_label" class="grade">Not analysed</div>
                    </div>
                    <div>
                        <button type="button" class="rankbix-seo-btn rankbix-seo-primary" onclick="rmsRunReadability()">Analyse Readability</button>
                        <p class="rankbix-seo-small-muted">Checks Flesch score, sentence length, passive voice and more.</p>
                    </div>
                </div>
                <div id="rankbix_seo_read_results" class="rankbix-seo-read-results">
                    <div id="rankbix_seo_read_checks" class="rankbix-seo-mb-12"></div>
                    <div class="rankbix-seo-read-tip">
                        <strong>Flesch Reading Ease:</strong> 90-100 = Very Easy, 70-80 = Easy, 60-70 = Standard, 50-60 = Fairly Difficult, 0-50 = Difficult.
                    </div>
                </div>
                <div id="rankbix_seo_read_error" class="rankbix-seo-hidden rankbix-seo-error"></div>

                <div class="rankbix-seo-section-box rankbix-seo-mt-16">
                    <h4>Secondary Focus Keywords</h4>
                    <p class="rankbix-seo-muted-13">Up to 4 secondary keywords checked alongside the primary keyword.</p>
                    <div class="rankbix-seo-kw-extra-wrap">
                        <?php for ( $ki = 0; $ki < 4; $ki++ ):
                            $kval = '';
                            if ( $focus_multi ) {
                                $kparts = array_map( 'trim', explode( ',', $focus_multi ) );
                                $kval   = $kparts[ $ki ] ?? '';
                            }
                        ?>
                        <input type="text"
							name="rankbix_seo_focus_kw_<?php echo esc_attr( $ki + 2 ); ?>"
							class="rankbix-seo-extra-kw rankbix-seo-select rankbix-seo-input-small"
							value="<?php echo esc_attr( $kval ); ?>"
							placeholder="<?php echo esc_attr( 'Keyword ' . ( $ki + 2 ) ); ?>">
                        <?php endfor; ?>
                    </div>
                    <div id="rankbix_seo_multi_kw_results" class="rankbix-seo-mt-10 rankbix-seo-muted-13"></div>
                </div>

                <div class="rankbix-seo-section-box">
                    <div class="rankbix-seo-flex rankbix-seo-mb-10">
                        <h4>Internal Linking Suggestions</h4>
                        <button type="button" class="rankbix-seo-btn rankbix-seo-secondary rankbix-seo-sm" onclick="rmsLinkSuggest()">Find Related Posts</button>
                    </div>
                    <div id="rankbix_seo_link_suggest_results" class="rankbix-seo-muted-13">Click to find posts you can link to from this content.</div>
                </div>
            </div>
        </div>
        <?php
    }

    public function get_title(): string {
        $sep      = get_option( 'rankbix_seo_separator', '–' );
        $sitename = get_bloginfo( 'name' );

        if ( is_singular() ) {
            global $post;
            if ( ! $post ) return get_bloginfo( 'name' );
            $custom = get_post_meta( $post->ID, '_rankbix_seo_title', true );
            if ( $custom ) {
                $title = $this->resolve_template( $custom, $post, $sep, $sitename );
            } elseif ( is_front_page() && get_option( 'rankbix_seo_home_title', '' ) !== '' ) {
                $title = $this->resolve_template( get_option( 'rankbix_seo_home_title' ), null, $sep, $sitename );
            } else {
                $tpl   = get_option( 'rankbix_seo_tpl_' . $post->post_type, '' );
                $title = $tpl
                    ? $this->resolve_template( $tpl, $post, $sep, $sitename )
                    : get_the_title() . " $sep $sitename";
            }
        } elseif ( is_home() || is_front_page() ) {
            $saved = get_option( 'rankbix_seo_home_title', '' );
            $title = $saved !== '' ? $this->resolve_template( $saved, null, $sep, $sitename ) : "$sitename $sep " . get_bloginfo( 'description' );
        } elseif ( is_post_type_archive() ) {
            $tpl   = get_option( 'rankbix_seo_tpl_archive', '' );
            $title = $tpl
                ? $this->resolve_template( $tpl, null, $sep, $sitename )
                : post_type_archive_title( '', false ) . " $sep $sitename";
        } elseif ( is_category() || is_tag() || is_tax() ) {
            $tpl   = get_option( 'rankbix_seo_tpl_taxonomy', '' );
            $title = $tpl
                ? $this->resolve_template( $tpl, null, $sep, $sitename )
                : single_term_title( '', false ) . " $sep $sitename";
        } elseif ( is_search() ) {
            /* translators: %s: search query. */
            $title = sprintf( __( 'Search: %s', 'rankbix-seo' ), get_search_query() ) . " $sep $sitename";
        } elseif ( is_404() ) {
            $title = __( 'Page Not Found', 'rankbix-seo' ) . " $sep $sitename";
        } elseif ( is_author() ) {
            $author = get_queried_object();
            $title  = ( $author->display_name ?? get_the_author() ) . " $sep $sitename";
        } elseif ( is_day() ) {
            $title = get_the_date() . " $sep $sitename";
        } elseif ( is_month() ) {
            $title = get_the_date( 'F Y' ) . " $sep $sitename";
        } elseif ( is_year() ) {
            $title = get_the_date( 'Y' ) . " $sep $sitename";
        } else {
            $title = $sitename;
        }

        /**
         * Filter the page title output by RankBix SEO.
         *
         * @since 1.3.0
         * @param string       $title The resolved page title.
         * @param string       $sep   The title separator character.
         * @param WP_Post|null $post  Current post object (null on archives/home).
         */
        return (string) apply_filters( 'rankbix_seo_title', $title, $sep, $post ?? null );
    }

    public function resolve_template( string $tpl, ?WP_Post $post, string $sep, string $sitename ): string {
        $vars = [
            '%sep%'       => $sep,
            '%site_name%' => $sitename,
            '%sitename%'  => $sitename,
            '%year%'      => gmdate( 'Y' ),
            '%month%'     => gmdate( 'F' ),
        ];

        if ( $post ) {
            $cats   = get_the_category( $post->ID );
            $tags   = get_the_tags( $post->ID );
            $author = get_the_author_meta( 'display_name', $post->post_author );
            $vars['%post_title%'] = get_the_title( $post );
            $vars['%title%']      = get_the_title( $post );
            $vars['%author%']     = $author;
            $vars['%category%']   = $cats ? $cats[0]->name : '';
            $vars['%tag%']        = $tags ? $tags[0]->name : '';
            $vars['%excerpt%']    = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( $post->post_content ), 20, '' );
        }

        if ( is_tax() || is_category() || is_tag() ) {
            $term_title           = (string) single_term_title( '', false );
            $vars['%term_title%'] = $term_title;
            // %post_title% on taxonomy pages falls back to the term title.
            if ( ! isset( $vars['%post_title%'] ) ) {
                $vars['%post_title%'] = $term_title;
                $vars['%title%']      = $term_title;
            }
        }

        if ( is_post_type_archive() ) {
            $archive_title           = (string) post_type_archive_title( '', false );
            $vars['%post_title%']    = $archive_title;
            $vars['%title%']         = $archive_title;
            $vars['%archive_title%'] = $archive_title;
            $vars['%term_title%']    = $archive_title;
        }

        if ( is_author() ) {
            $obj                  = get_queried_object();
            $author_name          = $obj->display_name ?? (string) get_the_author();
            $vars['%post_title%'] = $author_name;
            $vars['%title%']      = $author_name;
            $vars['%author%']     = $vars['%author%'] ?? $author_name;
        }

        if ( is_date() ) {
            $date_title           = is_day() ? get_the_date() : ( is_month() ? get_the_date( 'F Y' ) : get_the_date( 'Y' ) );
            $vars['%post_title%'] = $date_title;
            $vars['%title%']      = $date_title;
        }

        $result = str_replace( array_keys( $vars ), array_values( $vars ), $tpl );

        // Strip any leftover unresolved %variable% placeholders.
        $result = preg_replace( '/%[a-z_]+%/', '', $result );
        // Collapse extra whitespace from removed placeholders.
        $result = preg_replace( '/\s{2,}/', ' ', $result );

        return trim( $result );
    }

    public function output_meta_tags(): void {
        $desc = $this->get_description();
        if ( $desc ) {
            echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
        }

        if ( is_front_page() || is_home() ) {
            $verifications = [
                'google-site-verification' => get_option( 'rankbix_seo_verify_google', '' ),
                'msvalidate.01'            => get_option( 'rankbix_seo_verify_bing', '' ),
                'p:domain_verify'          => get_option( 'rankbix_seo_verify_pinterest', '' ),
                'yandex-verification'      => get_option( 'rankbix_seo_verify_yandex', '' ),
            ];
            foreach ( $verifications as $name => $val ) {
                if ( $val ) {
                    echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $val ) . '">' . "\n";
                }
            }
        }

        if ( is_singular() ) {
            global $post;
            if ( ! $post ) return;
            $directives = [];
            if ( get_post_meta( $post->ID, '_rankbix_seo_noindex', true ) === '1' )   $directives[] = 'noindex';
            if ( get_post_meta( $post->ID, '_rankbix_seo_nofollow', true ) === '1' )  $directives[] = 'nofollow';
            if ( get_post_meta( $post->ID, '_rankbix_seo_noarchive', true ) === '1' ) $directives[] = 'noarchive';
            if ( get_post_meta( $post->ID, '_rankbix_seo_nosnippet', true ) === '1' ) $directives[] = 'nosnippet';
            $maxsnip = get_post_meta( $post->ID, '_rankbix_seo_maxsnippet', true );
            if ( $maxsnip !== '' && $maxsnip !== false ) {
                $directives[] = 'max-snippet:' . (int) $maxsnip;
            }

            /**
             * Filter the robots meta directives for a singular post/page.
             *
             * @since 1.3.0
             * @param string[] $directives Array of directive strings e.g. ['noindex','nofollow'].
             * @param WP_Post  $post       Current post object.
             */
            $directives = (array) apply_filters( 'rankbix_seo_robots_directives', $directives, $post );

            if ( ! empty( $directives ) ) {
                echo '<meta name="robots" content="' . esc_attr( implode( ', ', $directives ) ) . '">' . "\n";
            }
        }

        // Search results  -  single noindex tag, no other directives needed.
        if ( is_search() && (bool) apply_filters( 'rankbix_seo_noindex_search', '0' !== get_option( 'rankbix_seo_noindex_search', '1' ) ) ) {
            echo '<meta name="robots" content="noindex, follow">' . "\n";
        }

        if ( is_author() && get_option( 'rankbix_seo_noindex_author', get_option( 'rankbix_seo_noindex_archives', 1 ) ) ) {
            echo '<meta name="robots" content="noindex, follow">' . "\n";
        }

        if ( is_date() && get_option( 'rankbix_seo_noindex_date', get_option( 'rankbix_seo_noindex_archives', 1 ) ) ) {
            echo '<meta name="robots" content="noindex, follow">' . "\n";
        }

        if ( is_attachment() && get_option( 'rankbix_seo_noindex_attachment', 1 ) ) {
            echo '<meta name="robots" content="noindex, follow">' . "\n";
        }

        // Global robots snippet controls  -  apply to all non-singular pages (singular posts
        // handle these individually via per-post meta in the block above).
        if ( ! is_singular() ) {
            $robots_parts = [];
            $max_snippet  = get_option( 'rankbix_seo_max_snippet', '-1' );
            $max_image    = get_option( 'rankbix_seo_max_image_preview', 'large' );
            $max_video    = get_option( 'rankbix_seo_max_video_preview', '-1' );
            if ( $max_snippet !== '' ) {
                $robots_parts[] = 'max-snippet:' . (int) $max_snippet;
            }
            if ( $max_image !== '' ) {
                $robots_parts[] = 'max-image-preview:' . sanitize_key( $max_image );
            }
            if ( $max_video !== '' ) {
                $robots_parts[] = 'max-video-preview:' . (int) $max_video;
            }
            if ( $robots_parts ) {
                echo '<meta name="robots" content="' . esc_attr( implode( ', ', $robots_parts ) ) . '">' . "\n";
            }
        }

        // Global noindex by post type.
        if ( is_singular() ) {
            $pt = (string) get_post_type();
            if ( $pt && '1' === get_option( 'rankbix_seo_noindex_pt_' . $pt ) ) {
                echo '<meta name="robots" content="noindex, follow">' . "\n";
            }
        }

        // Global noindex by taxonomy archive.
        if ( is_tax() || is_category() || is_tag() ) {
            $queried = get_queried_object();
            if ( $queried instanceof WP_Term && '1' === get_option( 'rankbix_seo_noindex_tax_' . $queried->taxonomy ) ) {
                echo '<meta name="robots" content="noindex, follow">' . "\n";
            }
        }

        // Auto-noindex thin content.
        // Restricted to editor-driven post types (default: 'post' only).
        // CPTs, pages with custom templates, and the front page are excluded
        // because their visible content lives in PHP templates, not post_content,
        // making word-count unreliable. Posts already covered by explicit
        // per-post noindex or the post-type noindex setting are also skipped.
        if ( is_singular() && ! is_front_page() ) {
            global $post;
            $thin_threshold  = absint( get_option( 'rankbix_seo_thin_content_words', 0 ) );
            $thin_post_types = (array) apply_filters( 'rankbix_seo_thin_content_post_types', [ 'post' ] );
            $post_type       = get_post_type( $post );
            if ( $thin_threshold > 0
                 && $post instanceof WP_Post
                 && in_array( $post_type, $thin_post_types, true )
                 && 'publish' === $post->post_status
                 && get_post_meta( $post->ID, '_rankbix_seo_noindex', true ) !== '1'
                 && '1' !== get_option( 'rankbix_seo_noindex_pt_' . $post_type ) ) {
                $thin_content = RankBixSEO_ContentExtract::get( $post->ID, $post );
                // str_word_count() only counts ASCII words; for non-Latin content it
                // returns 0 even for substantial text, which would wrongly noindex it.
                // Skip the check entirely when content is non-empty but word count is 0.
                $word_count = str_word_count( $thin_content );
                if ( $word_count < $thin_threshold && ( $word_count > 0 || '' === trim( $thin_content ) ) ) {
                    echo '<meta name="robots" content="noindex, follow">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                }
            }
        }

        /**
         * Fires inside wp_head after RankBix SEO outputs its meta tags.
         * Use this to append extra <meta> or <link> tags without touching plugin code.
         *
         * @since 1.3.0
         * @param WP_Post|null $post Current post object, or null on non-singular pages.
         */
        do_action( 'rankbix_seo_head', $post ?? null );
    }

    public function get_description(): string {
        if ( is_singular() ) {
            global $post;
            $custom = get_post_meta( $post->ID, '_rankbix_seo_description', true );
            if ( $custom ) {
                $desc = $custom;
            } elseif ( is_front_page() && get_option( 'rankbix_seo_home_description', '' ) !== '' ) {
                $desc = get_option( 'rankbix_seo_home_description' );
            } else {
                $desc = has_excerpt( $post )
                    ? get_the_excerpt()
                    : wp_trim_words( strip_shortcodes( $post->post_content ), 30, '…' );
            }
        } elseif ( is_home() || is_front_page() ) {
            $saved = get_option( 'rankbix_seo_home_description', '' );
            $desc  = $saved !== '' ? $saved : get_bloginfo( 'description' );
        } elseif ( is_post_type_archive() ) {
            $pt_obj = get_queried_object();
            $desc   = $pt_obj->description ?? '';
        } elseif ( is_category() || is_tag() || is_tax() ) {
            $d    = term_description();
            $desc = $d ? wp_strip_all_tags( $d ) : '';
        } elseif ( is_author() ) {
            $author = get_queried_object();
            $desc   = $author->description ?? '';
        } elseif ( is_search() ) {
            /* translators: %s: search query. */
            $desc = sprintf( __( 'Search results for: %s', 'rankbix-seo' ), get_search_query() );
        } elseif ( is_day() || is_month() || is_year() ) {
            $desc = '';
        } else {
            $desc = '';
        }

        /**
         * Filter the meta description string.
         *
         * @since 1.3.0
         * @param string       $desc The resolved description.
         * @param WP_Post|null $post Current post object, or null on archives/home.
         */
        return (string) apply_filters( 'rankbix_seo_description', $desc, $post ?? null );
    }

    /**
     * Resolve the social preview image URL for a post.
     * Priority:
     * 1. Custom OG image (post meta `_rankbix_seo_og_image_id`)
     * 2. Featured image (post thumbnail)
     * 3. First image found in post content
    * 4. Default OG image from settings (`rankbix_seo_og_default_image`)
     *
     * @param int|null $post_id Post ID or null to use global/post context.
     * @return string Empty string if none found.
     */
    public function get_social_preview_image( ?int $post_id = null ): string {
        if ( ! $post_id ) {
            if ( is_singular() ) {
                global $post;
                $post_id = $post->ID ?? 0;
            } else {
                return '';
            }
        }

        $post = get_post( $post_id );
        if ( ! $post ) return '';

        $resolved = '';

        // 1) Custom OG image stored as attachment ID
        $og_id = get_post_meta( $post_id, '_rankbix_seo_og_image_id', true );
        if ( $og_id ) {
            $url = wp_get_attachment_image_url( (int) $og_id, 'large' );
            if ( $url ) $resolved = $url;
        }

        // 2) Featured image
        if ( ! $resolved && has_post_thumbnail( $post ) ) {
            $url = get_the_post_thumbnail_url( $post, 'large' );
            if ( $url ) $resolved = $url;
        }

        // 3) First image in content
        if ( ! $resolved && ! empty( $post->post_content ) ) {
            if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $m ) ) {
                $resolved = $m[1];
            }
        }

        // 4) Default from settings (could be URL or attachment ID)
        if ( ! $resolved ) {
            $opt = get_option( 'rankbix_seo_og_default_image', '' );
            if ( $opt ) {
                if ( is_numeric( $opt ) ) {
                    $url = wp_get_attachment_image_url( (int) $opt, 'large' );
                    if ( $url ) $resolved = $url;
                } else {
                    $resolved = $opt;
                }
            }
        }

        /**
         * Filter the resolved preview image URL.
         *
         * @since 1.3.0
         * @param string   $resolved Resolved image URL or empty string.
         * @param int|null $post_id  Post ID used to resolve.
         */
        $resolved = (string) apply_filters( 'rankbix_seo_preview_image', $resolved, $post_id );

        return $resolved ? esc_url_raw( $resolved ) : '';
    }

    public function ajax_analyze_keyword(): void {
        check_ajax_referer( 'rankbix_seo_analyze_keyword', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Unauthorized' );

        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
        $keyword = trim( sanitize_text_field( wp_unslash( $_POST['keyword'] ?? '' ) ) );
        $title   = array_key_exists( 'title',       $_POST ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : null;
        $desc    = array_key_exists( 'description', $_POST ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : null;

        if ( ! $keyword ) {
            wp_send_json_success( [ [ 'pass' => false, 'text' => 'No focus keyword set. Add a keyword above to see SEO analysis.' ] ] );
        }

        // ---------------------------------------------------------------
        // Delegate to Pro's unified calculate()  -  single source of truth.
        // Both panels now use identical logic and always show the same score.
        // ---------------------------------------------------------------
        $pro = class_exists( 'RankBixPro_ContentAI' ) ? RankBixPro_ContentAI::instance() : null;
        if ( $pro && $post_id ) {
            $result = $pro->calculate( $post_id, $keyword, $title, $desc );
            $labels = $pro->get_check_labels();
            $checks = [];
            foreach ( $result['checks'] as $key => $pass ) {
                if ( $key === 'no_keyword' ) continue;
                $checks[] = [
                    'pass' => (bool) $pass,
                    'text' => $labels[ $key ] ?? $key,
                ];
            }
            wp_send_json_success( [
                'checks' => $checks,
                'score'  => (int) ( $result['score'] ?? 0 ),
            ] );
        }

        // ---------------------------------------------------------------
        // Fallback: free-only install (Pro not active).
        // ---------------------------------------------------------------
        $post = get_post( $post_id );
        if ( ! $post ) {
            wp_send_json_success( [] );
        }

        $kw             = mb_strtolower( trim( $keyword ) );
        $title_lc       = mb_strtolower( $title ?? (string) get_post_meta( $post_id, '_rankbix_seo_title', true ) );
        $desc_lc        = mb_strtolower( $desc  ?? (string) get_post_meta( $post_id, '_rankbix_seo_description', true ) );
        $content_html   = RankBixSEO_ContentExtract::get_html( $post_id, $post );
        $content        = mb_strtolower( RankBixSEO_ContentExtract::get( $post_id, $post ) );
        $word_count     = str_word_count( $content );
        $home           = home_url();
        $checks         = [];

        $checks[] = [ 'pass' => strpos( $title_lc, $kw ) !== false, 'text' => 'Focus keyword in SEO title' ];
        $checks[] = [ 'pass' => strpos( $desc_lc, $kw ) !== false,  'text' => 'Focus keyword in meta description' ];
        $is_special_page = ( (int) get_option( 'page_on_front' ) === $post_id || (int) get_option( 'page_for_posts' ) === $post_id );
        if ( ! $is_special_page ) {
            $checks[] = [ 'pass' => strpos( $post->post_name, str_replace( ' ', '-', $kw ) ) !== false, 'text' => 'Focus keyword in URL slug' ];
        }
        $checks[] = [ 'pass' => strpos( $content, $kw ) !== false, 'text' => 'Focus keyword in content body' ];

        if ( preg_match( '/<p[^>]*>(.*?)<\/p>/si', $content_html, $m ) ) {
            $first_p = mb_strtolower( wp_strip_all_tags( $m[1] ) );
        } else {
            $first_p = substr( $content, 0, 300 );
        }
        $checks[] = [ 'pass' => strpos( $first_p, $kw ) !== false, 'text' => 'Focus keyword in first paragraph' ];

        preg_match_all( '/<h[2-3][^>]*>(.*?)<\/h[2-3]>/si', $content_html, $h_m );
        $h_text   = $h_m[1] ? mb_strtolower( implode( ' ', array_map( 'wp_strip_all_tags', $h_m[1] ) ) ) : '';
        $checks[] = [ 'pass' => $h_text !== '' && strpos( $h_text, $kw ) !== false, 'text' => 'Focus keyword in subheadings (H2/H3)' ];

        $kw_count   = $word_count > 0 ? substr_count( $content, $kw ) : 0;
        $kw_density = $word_count > 0 ? round( ( $kw_count / $word_count ) * 100, 1 ) : 0.0;
        $density_ok = $kw_density >= 0.5 && $kw_density <= 2.5;
        $checks[]   = [ 'pass' => $density_ok, 'text' => "Keyphrase density: {$kw_density}%" . ( ! $density_ok ? ( $kw_density < 0.5 ? ' (too low, aim 0.5-2.5%)' : ' (too high, stuffing risk)' ) : ' (good)' ) ];

        $checks[] = [ 'pass' => $word_count >= 300, 'text' => "Content: {$word_count} words" . ( $word_count < 300 ? ' (aim 300+)' : ' (good)' ) ];

        $img_count = (int) preg_match_all( '/<img/i', $content_html );
        $alt_count = (int) preg_match_all( '#alt=["\'][^"\']+["\']#i', $content_html );
        $checks[]  = [ 'pass' => $img_count === 0 || $alt_count >= $img_count, 'text' => $img_count > 0 ? "Images with alt: {$alt_count}/{$img_count}" : 'No images in content' ];

        $checks[] = [ 'pass' => has_post_thumbnail( $post ), 'text' => 'Featured image is set' ];

        preg_match_all( '#href=["\']([^"\']+)["\']#i', $content_html, $href_m );
        $int = 0; $ext = 0;
        foreach ( $href_m[1] ?? [] as $h ) {
            if ( strpos( $h, $home ) === 0 || ( isset( $h[0] ) && $h[0] === '/' ) ) { $int++; }
            elseif ( strpos( $h, 'http' ) === 0 ) { $ext++; }
        }
        $checks[] = [ 'pass' => $int >= 1, 'text' => "Internal links: {$int}" . ( $int < 1 ? ' (add at least 1)' : '' ) ];
        $checks[] = [ 'pass' => $ext >= 1, 'text' => "Outbound links: {$ext}" . ( $ext < 1 ? ' (add at least 1)' : '' ) ];

        $tlen = mb_strlen( $title_lc );
        $dlen = mb_strlen( $desc_lc );
        $checks[] = [ 'pass' => $tlen >= 50 && $tlen <= 60,   'text' => "Title: {$tlen} chars" . ( $tlen < 50 ? ' (too short)' : ( $tlen > 60 ? ' (too long)' : ' (good)' ) ) ];
        $checks[] = [ 'pass' => $dlen >= 120 && $dlen <= 160, 'text' => "Description: {$dlen} chars" . ( $dlen < 120 ? ' (too short, aim 120-160)' : ( $dlen > 160 ? ' (too long)' : ' (good)' ) ) ];

        // Use calculate_score() for the ring score so it matches the admin bar and column.
        $s_title = $title ?? (string) get_post_meta( $post_id, '_rankbix_seo_title', true );
        $s_desc  = $desc  ?? (string) get_post_meta( $post_id, '_rankbix_seo_description', true );
        $score   = $this->calculate_score( $post, $s_title, $s_desc, $keyword );

        wp_send_json_success( [ 'checks' => $checks, 'score' => $score ] );
    }

    public function ajax_get_provider_models(): void {
        check_ajax_referer( 'rankbix_seo_get_provider_models', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );
        wp_send_json_success( $this->get_provider_models() );
    }

    public function ajax_ai_meta(): void {
        check_ajax_referer( 'rankbix_seo_ai_meta', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Unauthorized' );

        $user_id   = get_current_user_id();
        $rate_key  = 'rankbix_seo_ai_rate_' . $user_id;
        $rate_count = (int) get_transient( $rate_key );
        if ( $rate_count >= 20 ) {
            wp_send_json_error( 'Rate limit reached (20 requests/hour). Please wait before generating more.' );
        }
        set_transient( $rate_key, $rate_count + 1, HOUR_IN_SECONDS );

        $provider     = sanitize_text_field( wp_unslash( $_POST['provider'] ?? 'gemini' ) );
        if ( ! in_array( $provider, [ 'openai', 'claude', 'gemini', 'groq', 'cohere' ], true ) ) {
            wp_send_json_error( 'Invalid provider.' );
            return;
        }
		$model        = sanitize_text_field( wp_unslash( $_POST['model']        ?? '' ) );
		$type         = sanitize_text_field( wp_unslash( $_POST['type']         ?? 'both' ) );
		$tone         = sanitize_text_field( wp_unslash( $_POST['tone']         ?? 'professional' ) );
		$keyword      = sanitize_text_field( wp_unslash( $_POST['keyword']      ?? '' ) );
		$post_title   = sanitize_text_field( wp_unslash( $_POST['post_title']   ?? '' ) );
		$post_content = sanitize_textarea_field( wp_unslash( $_POST['post_content'] ?? '' ) );
		$site_name    = sanitize_text_field( wp_unslash( $_POST['site_name']    ?? get_bloginfo( 'name' ) ) );

        $key_map = [
            'claude' => get_option( 'rankbix_seo_anthropic_key', '' ),
            'openai' => get_option( 'rankbix_seo_openai_key', '' ),
            'gemini' => get_option( 'rankbix_seo_gemini_key', '' ),
            'groq'   => get_option( 'rankbix_seo_groq_key', '' ),
            'cohere' => get_option( 'rankbix_seo_cohere_key', '' ),
        ];
        $api_key = trim( $key_map[ $provider ] ?? '' );
        if ( ! $api_key ) {
            wp_send_json_error( ucfirst( $provider ) . ' API key is not set. Go to RankBix SEO > Settings > Advanced > AI Keys.' );
        }

        $what = 'both an SEO title (strictly under 60 characters) and a meta description (strictly under 160 characters)';
        if ( $type === 'title' ) $what = 'an SEO title only (strictly under 60 characters)';
        if ( $type === 'desc' )  $what = 'a meta description only (strictly under 160 characters)';

        $kw_line = $keyword ? 'Focus keyword: "' . $keyword . '" - include it naturally.' . "\n" : '';

        if ( $type === 'both' )  $format = '{"title":"...","description":"..."}';
        elseif ( $type === 'title' ) $format = '{"title":"..."}';
        else                     $format = '{"description":"..."}';

        $rules = '- Return ONLY valid JSON, no markdown, no explanation' . "\n"
            . '- Exact format required: ' . $format . "\n";
        if ( $type === 'both' ) {
            $rules .= '- JSON MUST contain BOTH "title" and "description" keys, do not omit either' . "\n";
        }
        if ( $type !== 'desc' ) {
            $rules .= '- SEO title: MUST be under 60 characters, count every character before writing' . "\n";
        }
        if ( $type !== 'title' ) {
            $rules .= '- Meta description: MUST be under 160 characters, count every character before writing' . "\n";
        }

        $prompt = 'You are an expert SEO copywriter. Generate ' . $what . ' for this WordPress post.' . "\n\n"
            . 'Site: '    . $site_name    . "\n"
            . 'Title: '   . $post_title   . "\n"
            . $kw_line
            . 'Tone: '    . $tone         . "\n"
            . 'Content: ' . $post_content . "\n\n"
            . 'Rules:' . "\n" . $rules;

        $text = '';

        if ( $provider === 'claude' ) {
            if ( ! $model ) $model = 'claude-haiku-4-5-20251001';
            $resp = wp_remote_post( 'https://api.anthropic.com/v1/messages', [
                'timeout' => 30,
                'headers' => [ 'Content-Type' => 'application/json', 'x-api-key' => $api_key, 'anthropic-version' => '2023-06-01' ],
                'body'    => wp_json_encode( [ 'model' => $model, 'max_tokens' => 400, 'messages' => [ [ 'role' => 'user', 'content' => $prompt ] ] ] ),
            ] );
            $body = $this->parse_response( $resp, 'claude' );
            if ( is_wp_error( $body ) ) {
                $suggest = $body->get_error_data()['available_models'] ?? $this->get_provider_models()['claude'] ?? [];
                foreach ( $suggest as $try ) {
                    if ( $try === $model ) continue;
                    $resp = wp_remote_post( 'https://api.anthropic.com/v1/messages', [
                        'timeout' => 30,
                        'headers' => [ 'Content-Type' => 'application/json', 'x-api-key' => $api_key, 'anthropic-version' => '2023-06-01' ],
                        'body'    => wp_json_encode( [ 'model' => $try, 'max_tokens' => 400, 'messages' => [ [ 'role' => 'user', 'content' => $prompt ] ] ] ),
                    ] );
                    $body = $this->parse_response( $resp, 'claude' );
                    if ( ! is_wp_error( $body ) ) { $model = $try; break; }
                }
            }
            if ( is_wp_error( $body ) ) {
                wp_send_json_error( [ 'message' => $body->get_error_message(), 'available_models' => $body->get_error_data()['available_models'] ?? [] ] );
            }
            $text = $body['content'][0]['text'] ?? '';

        } elseif ( $provider === 'openai' ) {
            if ( ! $model ) $model = 'gpt-4o-mini';
            $resp = wp_remote_post( 'https://api.openai.com/v1/chat/completions', [
                'timeout' => 30,
                'headers' => [ 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key ],
                'body'    => wp_json_encode( [ 'model' => $model, 'max_tokens' => 400, 'temperature' => 0.7,
                    'messages' => [ [ 'role' => 'system', 'content' => 'Return only valid JSON.' ], [ 'role' => 'user', 'content' => $prompt ] ] ] ),
            ] );
            $body = $this->parse_response( $resp, 'openai' );
            if ( is_wp_error( $body ) ) {
                $suggest = $body->get_error_data()['available_models'] ?? $this->get_provider_models()['openai'] ?? [];
                foreach ( $suggest as $try ) {
                    if ( $try === $model ) continue;
                    $resp = wp_remote_post( 'https://api.openai.com/v1/chat/completions', [
                        'timeout' => 30,
                        'headers' => [ 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key ],
                        'body'    => wp_json_encode( [ 'model' => $try, 'max_tokens' => 400, 'temperature' => 0.7,
                            'messages' => [ [ 'role' => 'system', 'content' => 'Return only valid JSON.' ], [ 'role' => 'user', 'content' => $prompt ] ] ] ),
                    ] );
                    $body = $this->parse_response( $resp, 'openai' );
                    if ( ! is_wp_error( $body ) ) { $model = $try; break; }
                }
            }
            if ( is_wp_error( $body ) ) {
                wp_send_json_error( [ 'message' => $body->get_error_message(), 'available_models' => $body->get_error_data()['available_models'] ?? [] ] );
            }
            $text = $body['choices'][0]['message']['content'] ?? '';

        } elseif ( $provider === 'gemini' ) {
            if ( ! $model ) $model = 'gemini-2.0-flash';
            $gemini_schema_props = [];
            if ( $type !== 'desc' )  $gemini_schema_props['title']       = [ 'type' => 'STRING' ];
            if ( $type !== 'title' ) $gemini_schema_props['description'] = [ 'type' => 'STRING' ];
            $gemini_config = [
                'maxOutputTokens' => 800,
                'temperature'     => 0.7,
                'responseMimeType' => 'application/json',
                'responseSchema'  => [
                    'type'       => 'OBJECT',
                    'properties' => $gemini_schema_props,
                    'required'   => array_keys( $gemini_schema_props ),
                ],
            ];
            $url  = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
            $resp = wp_remote_post( $url, [
                'timeout' => 30,
                'headers' => [ 'Content-Type' => 'application/json', 'X-Goog-Api-Key' => $api_key ],
                'body'    => wp_json_encode( [ 'contents' => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ], 'generationConfig' => $gemini_config ] ),
            ] );
            $body = $this->parse_response( $resp, 'gemini' );
            if ( is_wp_error( $body ) ) {
                $suggest = $body->get_error_data()['available_models'] ?? [];
                foreach ( $suggest as $try ) {
                    if ( $try === $model ) continue;
                    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $try ) . ':generateContent';
                    $resp = wp_remote_post( $url, [
                        'timeout' => 30,
                        'headers' => [ 'Content-Type' => 'application/json', 'X-Goog-Api-Key' => $api_key ],
                        'body'    => wp_json_encode( [ 'contents' => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ], 'generationConfig' => $gemini_config ] ),
                    ] );
                    $body = $this->parse_response( $resp, 'gemini' );
                    if ( ! is_wp_error( $body ) ) { $model = $try; break; }
                }
            }
            if ( is_wp_error( $body ) ) {
                wp_send_json_error( [ 'message' => $body->get_error_message(), 'available_models' => $body->get_error_data()['available_models'] ?? [] ] );
            }
            $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';

        } elseif ( $provider === 'groq' ) {
            if ( ! $model ) $model = 'llama-3.1-8b-instant';
            $groq_body = fn( $m ) => wp_json_encode( [ 'model' => $m, 'max_tokens' => 800, 'temperature' => 0.7,
                'messages' => [ [ 'role' => 'system', 'content' => 'Return only valid JSON, no markdown, no explanation.' ], [ 'role' => 'user', 'content' => $prompt ] ] ] );
            $resp = wp_remote_post( 'https://api.groq.com/openai/v1/chat/completions', [
                'timeout' => 30,
                'headers' => [ 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key ],
                'body'    => $groq_body( $model ),
            ] );
            $body = $this->parse_response( $resp, 'groq' );
            if ( is_wp_error( $body ) ) {
                $suggest = $body->get_error_data()['available_models'] ?? $this->get_provider_models()['groq'] ?? [];
                foreach ( $suggest as $try ) {
                    if ( $try === $model ) continue;
                    $resp = wp_remote_post( 'https://api.groq.com/openai/v1/chat/completions', [
                        'timeout' => 30,
                        'headers' => [ 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key ],
                        'body'    => $groq_body( $try ),
                    ] );
                    $body = $this->parse_response( $resp, 'groq' );
                    if ( ! is_wp_error( $body ) ) { $model = $try; break; }
                }
            }
            if ( is_wp_error( $body ) ) {
                wp_send_json_error( [ 'message' => $body->get_error_message(), 'available_models' => $body->get_error_data()['available_models'] ?? [] ] );
            }
            $text = $body['choices'][0]['message']['content'] ?? '';

        } elseif ( $provider === 'cohere' ) {
            if ( ! $model ) $model = 'command-r';
            $cohere_body = fn( $m ) => wp_json_encode( [ 'model' => $m, 'max_tokens' => 800,
                'messages' => [ [ 'role' => 'system', 'content' => 'Return only valid JSON, no markdown, no explanation.' ], [ 'role' => 'user', 'content' => $prompt ] ] ] );
            $resp = wp_remote_post( 'https://api.cohere.com/v2/chat', [
                'timeout' => 30,
                'headers' => [ 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key ],
                'body'    => $cohere_body( $model ),
            ] );
            $body = $this->parse_response( $resp, 'cohere' );
            if ( is_wp_error( $body ) ) {
                $suggest = $body->get_error_data()['available_models'] ?? $this->get_provider_models()['cohere'] ?? [];
                foreach ( $suggest as $try ) {
                    if ( $try === $model ) continue;
                    $resp = wp_remote_post( 'https://api.cohere.com/v2/chat', [
                        'timeout' => 30,
                        'headers' => [ 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $api_key ],
                        'body'    => $cohere_body( $try ),
                    ] );
                    $body = $this->parse_response( $resp, 'cohere' );
                    if ( ! is_wp_error( $body ) ) { $model = $try; break; }
                }
            }
            if ( is_wp_error( $body ) ) {
                wp_send_json_error( [ 'message' => $body->get_error_message(), 'available_models' => $body->get_error_data()['available_models'] ?? [] ] );
            }
            $text = $body['message']['content'][0]['text'] ?? '';
        } else {
            wp_send_json_error( 'Unknown provider.' );
        }

        if ( empty( $text ) ) {
            wp_send_json_error( 'AI returned empty text. Please try again.' );
        }

        // Strip BOM and code fences before attempting parse.
        $text = ltrim( $text, "\xEF\xBB\xBF" );
        $text = preg_replace( '/^```(?:json)?\s*/i', '', trim( $text ) );
        $text = preg_replace( '/\s*```\s*$/i', '', trim( $text ) );
        $text = trim( $text );

        $parsed = json_decode( $text, true );

        if ( ! is_array( $parsed ) || empty( $parsed ) ) {
            // json_decode failed  -  likely an unescaped quote or special char inside a string value.
            // Extract each field individually with a lenient pattern.
            $parsed = [];
            if ( preg_match( '/"title"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/us', $text, $m ) ) {
                $parsed['title'] = wp_strip_all_tags( $m[1] );
            }
            if ( preg_match( '/"description"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/us', $text, $m ) ) {
                $parsed['description'] = wp_strip_all_tags( $m[1] );
            }
        }

        if ( ! is_array( $parsed ) || empty( $parsed ) ) {
            wp_send_json_error( 'Could not parse AI response. Got: ' . esc_html( substr( wp_strip_all_tags( $text ), 0, 200 ) ) );
        }

        // Hard-enforce limits regardless of what the AI returned.
        if ( ! empty( $parsed['title'] ) && mb_strlen( $parsed['title'] ) > 60 ) {
            $t   = mb_substr( $parsed['title'], 0, 57 );
            $pos = mb_strrpos( $t, ' ' );
            $parsed['title'] = ( $pos > 40 ? mb_substr( $t, 0, $pos ) : $t ) . '...';
        }
        if ( ! empty( $parsed['description'] ) && mb_strlen( $parsed['description'] ) > 160 ) {
            $d   = mb_substr( $parsed['description'], 0, 157 );
            $pos = mb_strrpos( $d, ' ' );
            $parsed['description'] = ( $pos > 100 ? mb_substr( $d, 0, $pos ) : $d ) . '...';
        }

        wp_send_json_success( $parsed );
    }

    /**
     * Parse an HTTP response and return decoded body or WP_Error on failure.
     * Does NOT send JSON responses  -  caller should handle retries and final JSON responses.
     *
     * @param mixed $resp
     * @param string $provider
     * @return array|WP_Error
     */
    private function parse_response( $resp, string $provider ) {
        if ( is_wp_error( $resp ) ) {
            return new WP_Error( 'http_error', ucfirst( $provider ) . ' connection failed: ' . $resp->get_error_message() );
        }
        $code = wp_remote_retrieve_response_code( $resp );
        $raw  = wp_remote_retrieve_body( $resp );
        $body = json_decode( $raw, true ) ?: [];
        if ( $code !== 200 ) {
            $msg = $body['error']['message'] ?? $body['message'] ?? $body['detail'] ?? substr( $raw, 0, 200 );
            $models = $this->get_provider_models();
            $suggest = $models[ $provider ] ?? [];
            return new WP_Error( 'api_' . $code, ucfirst( $provider ) . " Error ($code): $msg", [ 'available_models' => $suggest ] );
        }
        return $body;
    }

    public function save_meta_box( int $post_id ): void {
        if ( empty( $_POST['rankbix_seo_nonce'] ) ) {
            return;
        }
        $nonce = sanitize_text_field( wp_unslash( $_POST['rankbix_seo_nonce'] ) );
        if ( ! wp_verify_nonce( $nonce, 'rankbix_seo_save_meta' ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
        if ( wp_is_post_revision( $post_id ) ) return;
        if ( ! current_user_can( 'edit_post', $post_id ) ) return;

        $text_fields = [
            '_rankbix_seo_title'         => 'rankbix_seo_title',
            '_rankbix_seo_focus_keyword' => 'rankbix_seo_focus_keyword',
        ];
        foreach ( $text_fields as $meta_key => $post_key ) {
            if ( isset( $_POST[ $post_key ] ) ) {
                $value = sanitize_text_field( wp_unslash( $_POST[ $post_key ] ) );
                update_post_meta( $post_id, $meta_key, $value );
            }
        }
        if ( isset( $_POST['rankbix_seo_description'] ) ) {
            update_post_meta( $post_id, '_rankbix_seo_description', sanitize_textarea_field( wp_unslash( $_POST['rankbix_seo_description'] ) ) );
        }
        if ( isset( $_POST['rankbix_seo_canonical'] ) ) {
            update_post_meta( $post_id, '_rankbix_seo_canonical', esc_url_raw( wp_unslash( $_POST['rankbix_seo_canonical'] ) ) );
        }

        update_post_meta( $post_id, '_rankbix_seo_noindex', isset( $_POST['rankbix_seo_noindex'] ) ? '1' : '0' );

        if ( isset( $_POST['rankbix_seo_og_image_id'] ) ) {
            update_post_meta( $post_id, '_rankbix_seo_og_image_id', absint( wp_unslash( $_POST['rankbix_seo_og_image_id'] ) ) );
        }

        foreach ( [ 'nofollow', 'noarchive', 'nosnippet' ] as $rf ) {
            update_post_meta( $post_id, '_rankbix_seo_' . $rf, isset( $_POST[ 'rankbix_seo_' . $rf ] ) ? '1' : '0' );
        }

        if ( isset( $_POST['rankbix_seo_maxsnippet'] ) && $_POST['rankbix_seo_maxsnippet'] !== '' ) {
            update_post_meta( $post_id, '_rankbix_seo_maxsnippet', max( -1, min( 300, (int) wp_unslash( $_POST['rankbix_seo_maxsnippet'] ) ) ) );
        } else {
            delete_post_meta( $post_id, '_rankbix_seo_maxsnippet' );
        }

        // update_post_meta( $post_id, '_rankbix_seo_schema_type', sanitize_text_field( $_POST['rankbix_seo_schema_type'] ?? 'auto' ) );
		$schema_type = isset( $_POST['rankbix_seo_schema_type'] ) 
			? sanitize_text_field( wp_unslash( $_POST['rankbix_seo_schema_type'] ) ) 
			: 'auto';

		update_post_meta( $post_id, '_rankbix_seo_schema_type', $schema_type );
        do_action( 'rankbix_seo_save_schema_meta', $post_id, $schema_type );

        foreach ( [ 'review_rating', 'review_author', 'review_item', 'howto_totaltime' ] as $sm ) {
			update_post_meta(
				$post_id,
				'_rankbix_seo_' . $sm,
				sanitize_text_field( wp_unslash( $_POST[ 'rankbix_seo_' . $sm ] ?? '' ) )
			);
        }

        // Product-specific fields  -  only save for product posts to avoid overwriting
        // unrelated post meta on every save_post call.
        if ( 'product' === get_post_type( $post_id ) ) {
            foreach ( [ 'product_price', 'product_currency', 'product_brand' ] as $sm ) {
                update_post_meta(
                    $post_id,
                    '_rankbix_seo_' . $sm,
                    sanitize_text_field( wp_unslash( $_POST[ 'rankbix_seo_' . $sm ] ?? '' ) )
                );
            }
            update_post_meta(
                $post_id,
                '_rankbix_seo_product_avail',
                sanitize_text_field( wp_unslash( $_POST['rankbix_seo_product_avail'] ?? 'InStock' ) )
            );
        }

        $steps_raw = isset( $_POST['rankbix_seo_howto_steps'] )
            ? wp_unslash( $_POST['rankbix_seo_howto_steps'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- array sanitized per-element in foreach below
            : [];

		// sanitize each step
		$steps = [];
		if ( is_array( $steps_raw ) ) {
			foreach ( $steps_raw as $step ) {
				$name = isset( $step['name'] ) ? sanitize_text_field( $step['name'] ) : '';
				$text = isset( $step['text'] ) ? sanitize_textarea_field( $step['text'] ) : '';
				if ( $name || $text ) {
					$steps[] = [ 'name' => $name, 'text' => $text ];
				}
			}
		}

		update_post_meta( $post_id, '_rankbix_seo_howto_steps', $steps );

        update_post_meta( $post_id, '_rankbix_seo_toc_enabled', isset( $_POST['rankbix_seo_toc_enabled'] ) ? '1' : '0' );
        $toc_title = isset( $_POST['rankbix_seo_toc_title'] )
            ? sanitize_text_field( wp_unslash( $_POST['rankbix_seo_toc_title'] ) )
            : 'Table of Contents';
        update_post_meta( $post_id, '_rankbix_seo_toc_title', $toc_title );
        $toc_cols = isset( $_POST['rankbix_seo_toc_columns'] ) ? max( 1, min( 3, (int) $_POST['rankbix_seo_toc_columns'] ) ) : 1;
        if ( $toc_cols > 1 ) {
            update_post_meta( $post_id, '_rankbix_seo_toc_columns', $toc_cols );
        } else {
            delete_post_meta( $post_id, '_rankbix_seo_toc_columns' );
        }
        update_post_meta( $post_id, '_rankbix_seo_toc_collapsible', isset( $_POST['rankbix_seo_toc_collapsible'] ) ? '1' : '0' );
        update_post_meta( $post_id, '_rankbix_seo_hf_disable', isset( $_POST['rankbix_seo_hf_disable'] ) ? '1' : '0' );
        if ( class_exists( 'RankBixPro_TOC' ) ) {
            $toc_excl = isset( $_POST['rankbix_seo_toc_exclude'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rankbix_seo_toc_exclude'] ) ) : '';
            if ( '' !== $toc_excl ) {
                update_post_meta( $post_id, '_rankbix_seo_toc_exclude', $toc_excl );
            } else {
                delete_post_meta( $post_id, '_rankbix_seo_toc_exclude' );
            }
        }

         
        // FAQ is submitted as an array of {q,a} pairs. Preserve structure and sanitize each field.
        $faq_raw = [];
        if ( isset( $_POST['rankbix_seo_faq'] ) && is_array( $_POST['rankbix_seo_faq'] ) ) {
            $faq_raw = map_deep( wp_unslash( $_POST['rankbix_seo_faq'] ), 'sanitize_text_field' );
        }
        if ( ! is_array( $faq_raw ) ) {
            $faq_raw = [];
        }

        $faq = [];
        foreach ( $faq_raw as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $q = isset( $item['q'] ) ? sanitize_text_field( $item['q'] ) : '';
            $a = isset( $item['a'] ) ? sanitize_textarea_field( $item['a'] ) : '';
            if ( $q || $a ) {
                $faq[] = [ 'q' => $q, 'a' => $a ];
            }
        }
        update_post_meta( $post_id, '_rankbix_seo_faq', $faq );

        update_post_meta( $post_id, '_rankbix_seo_cornerstone', isset( $_POST['rankbix_seo_cornerstone'] ) ? '1' : '0' );

        $extra_kws = [];
        for ( $ki = 2; $ki <= 5; $ki++ ) {
            $kv = isset( $_POST[ 'rankbix_seo_focus_kw_' . $ki ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'rankbix_seo_focus_kw_' . $ki ] ) ) : '';
            if ( $kv ) $extra_kws[] = $kv;
        }
        update_post_meta( $post_id, '_rankbix_seo_focus_keywords_extra', implode( ',', $extra_kws ) );

        foreach ( [ 'product_gtin', 'product_mpn', 'product_condition' ] as $wf ) {
            $value = isset( $_POST[ 'rankbix_seo_' . $wf ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'rankbix_seo_' . $wf ] ) ) : '';

          update_post_meta( $post_id, '_rankbix_seo_' . $wf, $value );
        }

        $flags = $this->get_duplicate_meta_flags( $post_id );
        update_post_meta( $post_id, '_rankbix_seo_dup_title', $flags['title'] ? '1' : '0' );
        update_post_meta( $post_id, '_rankbix_seo_dup_desc',  $flags['desc']  ? '1' : '0' );

        // Store score for post-list filter  -  reads meta saved above so no extra queries needed.
        $post_obj = get_post( $post_id );
        if ( $post_obj ) {
            $s_title = (string) get_post_meta( $post_id, '_rankbix_seo_title',         true );
            $s_desc  = (string) get_post_meta( $post_id, '_rankbix_seo_description',   true );
            $s_kw    = (string) get_post_meta( $post_id, '_rankbix_seo_focus_keyword', true );
            update_post_meta( $post_id, '_rankbix_seo_score', $this->calculate_score( $post_obj, $s_title, $s_desc, $s_kw ) );
        }
    }

    /**
     * Run a live duplicate-meta DB check and return the result.
     * Called from both save (to persist flags) and render (to avoid stale flags).
     *
     * @return array{title: bool, desc: bool}
     */
    private function get_duplicate_meta_flags( int $post_id ): array {
        global $wpdb;
        $title = (string) get_post_meta( $post_id, '_rankbix_seo_title', true );
        $desc  = (string) get_post_meta( $post_id, '_rankbix_seo_description', true );

        // Build exclusion list: always exclude current post; also exclude WPML translation
        // siblings (same trid in icl_translations) which share meta by design.
        $exclude_ids = [ $post_id ];
        if ( function_exists( 'icl_object_id' ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $trid = $wpdb->get_var( $wpdb->prepare(
                "SELECT trid FROM {$wpdb->prefix}icl_translations WHERE element_id = %d AND element_type LIKE 'post%%' LIMIT 1",
                $post_id
            ) );
            if ( $trid ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $siblings = $wpdb->get_col( $wpdb->prepare(
                    "SELECT element_id FROM {$wpdb->prefix}icl_translations WHERE trid = %d",
                    (int) $trid
                ) );
                $exclude_ids = array_unique( array_merge( $exclude_ids, array_map( 'intval', $siblings ) ) );
            }
        }
        $exclude_in = implode( ',', $exclude_ids ); // safe: all ints

        $dup_title = false;
        if ( $title ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off duplicate check; caching would give stale data.
            $dup_title = (bool) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT pm.post_id FROM {$wpdb->postmeta} pm
                     INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                     WHERE pm.meta_key = '_rankbix_seo_title'
                     AND pm.meta_value = %s
                     AND pm.post_id NOT IN ({$exclude_in})
                     AND p.post_status = 'publish'
                     LIMIT 1",
                    $title
                )
            );
        }

        $dup_desc = false;
        if ( $desc ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off duplicate check; caching would give stale data.
            $dup_desc = (bool) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT pm.post_id FROM {$wpdb->postmeta} pm
                     INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                     WHERE pm.meta_key = '_rankbix_seo_description'
                     AND pm.meta_value = %s
                     AND pm.post_id NOT IN ({$exclude_in})
                     AND p.post_status = 'publish'
                     LIMIT 1",
                    $desc
                )
            );
        }

        return [ 'title' => $dup_title, 'desc' => $dup_desc ];
    }

    public function auto_alt_from_title( int $attachment_id ): void {
        $post = get_post( $attachment_id );
        if ( ! $post || strpos( (string) $post->post_mime_type, 'image/' ) !== 0 ) {
            return;
        }
        if ( get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) {
            return;
        }
        $raw   = $post->post_title;
        $clean = preg_replace( '/\.\w{2,5}$/', '', $raw );
        $clean = (string) preg_replace( '/[-_]+/', ' ', (string) $clean );
        $clean = ucwords( trim( $clean ) );
        if ( $clean ) {
            update_post_meta( $attachment_id, '_wp_attachment_image_alt', $clean );
        }
    }

    public function add_score_column( array $cols ): array {
        $screen = get_current_screen();
        $saved   = get_option( 'rankbix_seo_enabled_post_types' );
        $enabled = is_array( $saved ) ? $saved : array_values( get_post_types( [ 'public' => true ] ) );
        if ( $screen && ! in_array( $screen->post_type, $enabled, true ) ) {
            return $cols;
        }
        $cols['rankbix_seo_seo_score']   = '<span title="RankBix SEO Score">SEO Score</span>';
        $cols['rankbix_seo_seo_title']   = esc_html__( 'SEO Title', 'rankbix-seo' );
        $cols['rankbix_seo_seo_desc']    = esc_html__( 'SEO Desc', 'rankbix-seo' );
        return $cols;
    }

    public function render_score_column( string $col, int $post_id ): void {
        $rbs_cols = [ 'rankbix_seo_seo_score', 'rankbix_seo_seo_title', 'rankbix_seo_seo_desc' ];
        if ( ! in_array( $col, $rbs_cols, true ) ) return;
        $post  = get_post( $post_id );
        if ( ! $post ) return;
        $title = (string) get_post_meta( $post_id, '_rankbix_seo_title', true );
        $desc  = (string) get_post_meta( $post_id, '_rankbix_seo_description', true );
        $kw    = (string) get_post_meta( $post_id, '_rankbix_seo_focus_keyword', true );

        $edit = ( get_edit_post_link( $post_id ) ?? '' ) . '#rankbix-seo-meta-box';

        if ( 'rankbix_seo_seo_title' === $col ) {
            if ( $title ) {
                echo '<span class="rbs-col-text rbs-col-text--' . ( mb_strlen( $title ) >= 50 && mb_strlen( $title ) <= 60 ? 'good' : 'warn' ) . '">' . esc_html( mb_substr( $title, 0, 60 ) . ( mb_strlen( $title ) > 60 ? '…' : '' ) ) . '</span>';
            } else {
                echo '<a href="' . esc_url( $edit ) . '" class="rbs-col-missing">' . esc_html__( 'Set title', 'rankbix-seo' ) . '</a>';
            }
            return;
        }

        if ( 'rankbix_seo_seo_desc' === $col ) {
            if ( $desc ) {
                echo '<span class="rbs-col-text rbs-col-text--' . ( mb_strlen( $desc ) >= 120 && mb_strlen( $desc ) <= 160 ? 'good' : 'warn' ) . '">' . esc_html( mb_substr( $desc, 0, 160 ) . ( mb_strlen( $desc ) > 160 ? '…' : '' ) ) . '</span>';
            } else {
                echo '<a href="' . esc_url( $edit ) . '" class="rbs-col-missing">' . esc_html__( 'Set description', 'rankbix-seo' ) . '</a>';
            }
            return;
        }

        $corn  = get_post_meta( $post_id, '_rankbix_seo_cornerstone', true );

        $pro = class_exists( 'RankBixPro_ContentAI' ) ? RankBixPro_ContentAI::instance() : null;
        if ( $pro ) {
            $result     = $pro->calculate( $post_id );
            $pro_labels = $pro->get_check_labels();
            $raw_score  = $result['score'];
            $lines      = [];
            foreach ( $result['checks'] as $key => $pass ) {
                $lines[] = ( $pass ? '✓' : '✗' ) . ' ' . ( $pro_labels[ $key ] ?? $key );
            }
            $tooltip = implode( "\n", $lines );
        } else {
            $raw_score = $this->calculate_score( $post, $title, $desc, $kw );
            $checks    = $this->get_score_checks( $post, $title, $desc, $kw );
            $lines     = [];
            foreach ( $checks as $check ) {
                $lines[] = ( $check['pass'] ? '✓' : '✗' ) . ' ' . $check['text'];
            }
            $tooltip = implode( "\n", $lines );
        }

        $score = (int) apply_filters( 'rankbix_seo_post_score', $raw_score, $post_id );

        $color = $score >= 70 ? '#27ae60' : ( $score >= 40 ? '#e67e22' : ( $kw ? '#c0392b' : '#bdc3c7' ) );
        $label = $score >= 70 ? 'Good' : ( $score >= 40 ? 'Okay' : ( $kw ? 'Poor' : 'No KW' ) );

        echo '<a href="' . esc_url( $edit ) . '" class="rankbix-seo-inline-label" title="' . esc_attr( $tooltip ) . '">';
        ?>
        <span class="rankbix-seo-avatar-badge" style="background:<?php echo esc_attr( $color ); ?>">
            <?php echo esc_html( $score ); ?>
        </span>
        <span class="rankbix-seo-badge-label" style="color:<?php echo esc_attr( $color ); ?>">
            <?php echo esc_html( $label ); ?>
        </span>
        <?php
        if ( $corn === '1' ) echo ' <span title="Cornerstone Content" class="rankbix-seo-cornerstone-badge">[C]</span>';
        echo '</a>';
    }

    private function get_score_checks( WP_Post $post, string $title, string $desc, string $kw ): array {
        $kw_l      = mb_strtolower( trim( $kw ) );
        $title_l   = mb_strtolower( trim( $title ) );
        $desc_l    = mb_strtolower( trim( $desc ) );
        $raw       = $post->post_content;
        $content_l = mb_strtolower( wp_strip_all_tags( $raw ) );
        $words     = str_word_count( $content_l );
        $tlen      = mb_strlen( $title_l );
        $dlen      = mb_strlen( $desc_l );

        // First paragraph  -  fall back to first 300 chars when no <p> found (Gutenberg blocks)
        if ( preg_match( '/<p[^>]*>(.*?)<\/p>/si', $raw, $m ) ) {
            $first_p = mb_strtolower( wp_strip_all_tags( $m[1] ) );
        } else {
            $first_p = substr( $content_l, 0, 300 );
        }

        $img_count = (int) preg_match_all( '/<img/i', $raw );
        $alt_count = (int) preg_match_all( '#alt=["\'][^"\']+["\']#i', $raw );

        $checks = [];

        // No-keyword warning check  -  shown when no focus keyword is set
        if ( $kw_l === '' ) {
            $checks[] = [ 'pass' => false, 'text' => __( 'No focus keyword set', 'rankbix-seo' ) ];
        }

        // Keyword checks  -  only included when a keyword is set (mirrors pro calculate() logic)
        if ( $kw_l !== '' ) {
            $checks[] = [ 'pass' => strpos( $title_l, $kw_l ) !== false,                                    'text' => __( 'Keyword in SEO title', 'rankbix-seo' ) ];
            $checks[] = [ 'pass' => strpos( $desc_l, $kw_l ) !== false,                                     'text' => __( 'Keyword in meta description', 'rankbix-seo' ) ];
            $is_special_page = ( (int) get_option( 'page_on_front' ) === $post->ID || (int) get_option( 'page_for_posts' ) === $post->ID );
            if ( ! $is_special_page ) {
                $checks[] = [ 'pass' => strpos( $post->post_name, str_replace( ' ', '-', $kw_l ) ) !== false,   'text' => __( 'Keyword in URL slug', 'rankbix-seo' ) ];
            }
            $checks[] = [ 'pass' => strpos( $content_l, $kw_l ) !== false,                                  'text' => __( 'Keyword in content', 'rankbix-seo' ) ];
            $checks[] = [ 'pass' => strpos( $first_p, $kw_l ) !== false,                                    'text' => __( 'Keyword in first paragraph', 'rankbix-seo' ) ];
        }

        /* translators: %d: number of words in the post content */
        $checks[] = [ 'pass' => $words >= 300,                                                               'text' => sprintf( __( 'Content length: %d words', 'rankbix-seo' ), $words ) ];
        $checks[] = [ 'pass' => $img_count === 0 || $alt_count >= $img_count,                               'text' => __( 'Images have alt text', 'rankbix-seo' ) ];
        $checks[] = [ 'pass' => has_post_thumbnail( $post ),                                                 'text' => __( 'Featured image set', 'rankbix-seo' ) ];
        $checks[] = [ 'pass' => $this->count_internal_links( $raw ) >= 1,                                   'text' => __( 'Has internal links', 'rankbix-seo' ) ];
        $checks[] = [ 'pass' => $this->count_outbound_links( $raw ) >= 1,                                   'text' => __( 'Has outbound (external) links', 'rankbix-seo' ) ];
        /* translators: %d: number of characters in the SEO title */
        $checks[] = [ 'pass' => $tlen >= 50 && $tlen <= 60,                                                 'text' => sprintf( __( 'Title length: %d chars (50–60)', 'rankbix-seo' ), $tlen ) ];
        /* translators: %d: number of characters in the meta description */
        $checks[] = [ 'pass' => $dlen >= 120 && $dlen <= 160,                                               'text' => sprintf( __( 'Description: %d chars (120–160)', 'rankbix-seo' ), $dlen ) ];

        return $checks;
    }

    private function calculate_score( WP_Post $post, string $title, string $desc, string $kw ): int {
        $checks = $this->get_score_checks( $post, $title, $desc, $kw );
        $total  = count( $checks );
        return $total > 0 ? (int) round( ( count( array_filter( array_column( $checks, 'pass' ) ) ) / $total ) * 100 ) : 0;
    }

    private function count_internal_links( string $content ): int {
        $count = 0;
        $home  = home_url();
        preg_match_all( '#href=["\']([^"\']+)["\']#i', $content, $m );
        foreach ( $m[1] ?? [] as $href ) {
            if ( strpos( $href, $home ) === 0 || ( isset( $href[0] ) && $href[0] === '/' ) ) {
                $count++;
            }
        }
        return $count;
    }

    private function count_outbound_links( string $content ): int {
        $count = 0;
        $home  = home_url();
        preg_match_all( '#href=["\']([^"\']+)["\']#i', $content, $m );
        foreach ( $m[1] ?? [] as $href ) {
            if ( strpos( $href, 'http' ) === 0 && strpos( $href, $home ) !== 0 ) {
                $count++;
            }
        }
        return $count;
    }

    public function cornerstone_filter_dropdown(): void {
		global $typenow;

		$enabled_post_types = (array) get_option( 'rankbix_seo_enabled_post_types', array_keys( get_post_types( [ 'public' => true ] ) ) );
		if ( ! in_array( $typenow, $enabled_post_types, true ) ) {
			return;
		}

		$current = '';

		if (
			isset( $_GET['rankbix_seo_cornerstone'], $_GET['rankbix_seo_cornerstone_nonce'] ) &&
			wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['rankbix_seo_cornerstone_nonce'] ) ), 'rankbix_seo_cornerstone_filter' )
		) {
			$current = sanitize_key( wp_unslash( $_GET['rankbix_seo_cornerstone'] ) );
		}

        echo '<select name="rankbix_seo_cornerstone" class="rankbix-seo-input-small">';
		echo '<option value="">All Posts</option>';
		echo '<option value="1"' . selected( $current, '1', false ) . '>Cornerstone only</option>';
		echo '<option value="0"' . selected( $current, '0', false ) . '>Non-cornerstone</option>';
		echo '</select>';

		wp_nonce_field( 'rankbix_seo_cornerstone_filter', 'rankbix_seo_cornerstone_nonce' );
	}

    public function cornerstone_filter_query( WP_Query $query ): void {
		global $pagenow, $typenow;

		if ( ! is_admin() || $pagenow !== 'edit.php' ) {
			return;
		}

		$filter = '';

		if (
			isset( $_GET['rankbix_seo_cornerstone'], $_GET['rankbix_seo_cornerstone_nonce'] ) &&
			wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_GET['rankbix_seo_cornerstone_nonce'] ) ),
				'rankbix_seo_cornerstone_filter'
			)
		) {
			$filter = sanitize_key( wp_unslash( $_GET['rankbix_seo_cornerstone'] ) );
		}

		if ( $filter === '' ) {
			return;
		}

		$meta_query = $query->get( 'meta_query' ) ?: [];

		if ( $filter === '1' ) {
			$meta_query[] = [
				'key'     => '_rankbix_seo_cornerstone',
				'value'   => '1',
				'compare' => '='
			];
		} else {
			$meta_query[] = [
				'relation' => 'OR',
				[
					'key'     => '_rankbix_seo_cornerstone',
					'value'   => '0',
					'compare' => '='
				],
				[
					'key'     => '_rankbix_seo_cornerstone',
					'compare' => 'NOT EXISTS'
				],
			];
		}

		$query->set( 'meta_query', $meta_query );
	}

    public function add_seo_score_filter(): void {
        global $typenow;
        if ( ! $typenow || 'attachment' === $typenow ) return;
        $saved_pts   = get_option( 'rankbix_seo_enabled_post_types' );
        $enabled_pts = is_array( $saved_pts ) ? $saved_pts : array_values( get_post_types( [ 'public' => true ] ) );
        if ( ! in_array( $typenow, $enabled_pts, true ) ) return;
        $filter = isset( $_GET['rankbix_seo_score'] ) ? sanitize_key( wp_unslash( $_GET['rankbix_seo_score'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        echo '<select name="rankbix_seo_score">';
        echo '<option value="">' . esc_html__( 'All SEO Scores',         'rankbix-seo' ) . '</option>';
        echo '<option value="good"'  . selected( $filter, 'good',  false ) . '>' . esc_html__( 'SEO: Good',            'rankbix-seo' ) . '</option>';
        echo '<option value="ok"'    . selected( $filter, 'ok',    false ) . '>' . esc_html__( 'SEO: Okay',            'rankbix-seo' ) . '</option>';
        echo '<option value="poor"'  . selected( $filter, 'poor',  false ) . '>' . esc_html__( 'SEO: Poor',            'rankbix-seo' ) . '</option>';
        echo '<option value="none"'     . selected( $filter, 'none',     false ) . '>' . esc_html__( 'SEO: No focus keyword', 'rankbix-seo' ) . '</option>';
        echo '<option value="noindex"'  . selected( $filter, 'noindex',  false ) . '>' . esc_html__( 'SEO: Noindexed',         'rankbix-seo' ) . '</option>';
        echo '</select>';
    }

    public function apply_seo_score_filter( WP_Query $query ): void {
        global $pagenow, $typenow;
        if ( ! is_admin() || ! $query->is_main_query() || 'edit.php' !== $pagenow ) return;
        $saved_pts   = get_option( 'rankbix_seo_enabled_post_types' );
        $enabled_pts = is_array( $saved_pts ) ? $saved_pts : array_values( get_post_types( [ 'public' => true ] ) );
        $current_pt  = $typenow ?: ( isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! in_array( $current_pt, $enabled_pts, true ) ) return;
        $filter = isset( $_GET['rankbix_seo_score'] ) ? sanitize_key( wp_unslash( $_GET['rankbix_seo_score'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! $filter ) return;

        $meta_query = (array) ( $query->get( 'meta_query' ) ?: [] );

        if ( 'noindex' === $filter ) {
            $meta_query[] = [ 'key' => '_rankbix_seo_noindex', 'value' => '1' ];
            $query->set( 'meta_query', $meta_query );
            return;
        }

        // All other filters exclude noindexed posts  -  SEO score is irrelevant for them.
        $meta_query[] = [
            'relation' => 'OR',
            [ 'key' => '_rankbix_seo_noindex', 'compare' => 'NOT EXISTS' ],
            [ 'key' => '_rankbix_seo_noindex', 'value' => '1', 'compare' => '!=' ],
        ];

        if ( 'none' === $filter ) {
            // No focus keyword: keyword meta missing or empty, AND not noindexed (above).
            $meta_query[] = [
                'relation' => 'OR',
                [ 'key' => '_rankbix_seo_focus_keyword', 'compare' => 'NOT EXISTS' ],
                [ 'key' => '_rankbix_seo_focus_keyword', 'value' => '', 'compare' => '=' ],
            ];
        } else {
            // Score filters: must have a keyword AND a stored score.
            $meta_query[] = [ 'key' => '_rankbix_seo_focus_keyword', 'value' => '', 'compare' => '!=' ];
            $meta_query[] = [ 'key' => '_rankbix_seo_score', 'compare' => 'EXISTS' ];
            switch ( $filter ) {
                case 'good':
                    $meta_query[] = [ 'key' => '_rankbix_seo_score', 'value' => 70, 'compare' => '>=', 'type' => 'NUMERIC' ];
                    break;
                case 'ok':
                    $meta_query[] = [ 'key' => '_rankbix_seo_score', 'value' => [ 40, 69 ], 'compare' => 'BETWEEN', 'type' => 'NUMERIC' ];
                    break;
                case 'poor':
                    $meta_query[] = [ 'key' => '_rankbix_seo_score', 'value' => 40, 'compare' => '<', 'type' => 'NUMERIC' ];
                    break;
            }
        }

        $query->set( 'meta_query', $meta_query );
    }

	public function ajax_link_suggest(): void {
		check_ajax_referer( 'rankbix_seo_link_suggest', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$post_id = isset( $_POST['post_id'] )
			? absint( wp_unslash( $_POST['post_id'] ) )
			: 0;

		$kw = isset( $_POST['kw'] )
			? sanitize_text_field( wp_unslash( $_POST['kw'] ) )
			: '';

		if ( ! $post_id ) {
			wp_send_json_error( 'No post ID' );
		}

		$post    = get_post( $post_id );
		$content = $post ? wp_strip_all_tags( $post->post_content ) : '';

		$search_terms = array_filter( array_unique( array_merge(
			$kw ? [ $kw ] : [],
			$this->extract_key_phrases( $content, 3 )
		) ) );

		$suggestions = [];
		$seen_ids    = [ $post_id ];
		$max_suggest = 8;

		foreach ( $search_terms as $term ) {
			if ( count( $suggestions ) >= $max_suggest ) {
				break;
			}

			// Get posts and pages matching the term
			$results = get_posts( [
				'post_type'        => [ 'post', 'page' ],
				'post_status'      => 'publish',
				'posts_per_page'   => 4,
				's'                => $term,
				'lang'             => '',    // Polylang: search across all languages.
				'suppress_filters' => false, // Keep WP_Query filters but lang='' overrides WPML language scope.
			] );

			// Filter out already seen IDs in PHP
			$results = array_filter(
				$results,
				function( $r ) use ( $seen_ids ) {
					return ! in_array( $r->ID, $seen_ids, true );
				}
			);

			// Add filtered results to suggestions
			foreach ( $results as $r ) {
				$seen_ids[] = $r->ID;
				$suggestions[] = [
					'id'    => $r->ID,
					'title' => $r->post_title,
					'url'   => get_permalink( $r ),
					'term'  => $term,
					'kw'    => get_post_meta( $r->ID, '_rankbix_seo_focus_keyword', true ),
				];

				if ( count( $suggestions ) >= $max_suggest ) {
					break;
				}
			}
		}

		wp_send_json_success( [ 'suggestions' => $suggestions ] );
	}

    private function extract_key_phrases( string $content, int $limit ): array {
        $stop  = [ 'the','and','for','are','but','not','you','all','this','that','with','have','from','they','will','been','has','had','was','were','can','than','then','when','into','more','also','just','your','their','what','about','which','would' ];
        $words = preg_split( '/\s+/', mb_strtolower( wp_strip_all_tags( $content ) ) );
        $freq  = [];
        foreach ( $words as $w ) {
            $w = preg_replace( '/[^a-z]/', '', $w );
            if ( mb_strlen( $w ) < 4 || in_array( $w, $stop ) ) continue;
            $freq[ $w ] = ( $freq[ $w ] ?? 0 ) + 1;
        }
        arsort( $freq );
        return array_slice( array_keys( $freq ), 0, $limit );
    }

    /**
     * Capture the current permalink before any plugin (e.g. Permalink Manager Pro) updates its URI table.
     * Fires at priority 1 on pre_post_update  -  before the DB write and before save_post hooks.
     */
    public function capture_pre_update_permalink( int $post_id, array $data ): void {
        if ( ! rankbix_seo_module( 'redirections' ) ) {
            return;
        }
        $post = get_post( $post_id );
        if ( ! $post ) {
            return;
        }
        $pto = get_post_type_object( $post->post_type );
        if ( ! $pto || ! $pto->public ) {
            return;
        }
        // Only track posts that are currently published and will stay published.
        $new_status = $data['post_status'] ?? $post->post_status;
        if ( $post->post_status !== 'publish' || $new_status !== 'publish' ) {
            return;
        }
        $this->pre_update_data[ $post_id ] = get_permalink( $post_id );
    }

    /**
     * Auto-create a 301 redirect when a published post's permalink changes.
     * Runs at priority 9999 on save_post  -  after third-party permalink plugins update their URI tables,
     * so get_permalink() returns the real new URL even when Permalink Manager Pro is active.
     */
    public function maybe_create_slug_redirect( int $post_id, WP_Post $post, bool $update ): void {
        $old_url = $this->pre_update_data[ $post_id ] ?? null;
        unset( $this->pre_update_data[ $post_id ] );

        if ( ! $old_url || ! $update ) {
            return;
        }

        $new_url = get_permalink( $post_id );

        if ( ! $new_url ) {
            return;
        }

        $old_path = trailingslashit( (string) wp_parse_url( $old_url, PHP_URL_PATH ) );
        $new_path = trailingslashit( (string) wp_parse_url( $new_url, PHP_URL_PATH ) );

        // On subdirectory installs (e.g. /bella-duke/) get_permalink() returns the full
        // server path. Strip the home path prefix so stored paths match what handle_redirects()
        // looks up (which also strips the prefix from REQUEST_URI).
        $home_path = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
        if ( $home_path !== '' ) {
            if ( strpos( $old_path, $home_path . '/' ) === 0 ) {
                $old_path = '/' . ltrim( substr( $old_path, strlen( $home_path ) ), '/' );
            }
            if ( strpos( $new_path, $home_path . '/' ) === 0 ) {
                $new_path = '/' . ltrim( substr( $new_path, strlen( $home_path ) ), '/' );
            }
        }

        if ( $old_path === $new_path || $old_path === '/' ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'rankbix_seo_redirects';

        // Skip if a redirect from the old path already exists.
        if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE from_url = %s LIMIT 1", $old_path ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom table; table name built from $wpdb->prefix, not user input.
            return;
        }

        // Remove any stale reverse redirect (new->old) to prevent a redirect loop.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete( $table, [ 'from_url' => $new_path, 'to_url' => $old_path ] );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $table,
            [
                'from_url'      => $old_path,
                'to_url'        => $new_path,
                'redirect_type' => 301,
                'enabled'       => 1,
                'notes'         => __( 'Auto-created: slug change', 'rankbix-seo' ),
            ],
            [ '%s', '%s', '%d', '%d', '%s' ]
        );

        if ( $wpdb->insert_id ) {
            set_transient(
                'rankbix_slug_redirect_' . get_current_user_id(),
                [ 'old' => $old_path, 'new' => $new_path ],
                60
            );
        }
    }

    /**
     * Show a one-time admin notice after an auto-redirect is created on slug change.
     */
    public function slug_redirect_notice(): void {
        $uid  = get_current_user_id();
        $data = get_transient( 'rankbix_slug_redirect_' . $uid );
        if ( ! $data ) {
            return;
        }
        delete_transient( 'rankbix_slug_redirect_' . $uid );

        $redir_url = admin_url( 'admin.php?page=rankbix-seo-redirections' );
        echo '<div class="notice notice-success is-dismissible"><p>';
        echo wp_kses(
            sprintf(
                /* translators: 1: old URL path, 2: new URL path */
                __( 'Rank Bix SEO: Permalink changed. A 301 redirect from %1$s to %2$s was created automatically.', 'rankbix-seo' ),
                '<code>' . esc_html( $data['old'] ) . '</code>',
                '<code>' . esc_html( $data['new'] ) . '</code>'
            ),
            [ 'code' => [] ]
        );
        echo ' <a href="' . esc_url( $redir_url ) . '">' . esc_html__( 'View Redirections', 'rankbix-seo' ) . '</a>';
        echo '</p></div>';
    }
}
