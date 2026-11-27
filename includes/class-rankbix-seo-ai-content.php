<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * AI Content module: provider setup and global content defaults used when generating posts.
 */
class RankBixSEO_AI_Content {

    const OPTION = 'rankbix_seo_ai_content';
    const NONCE  = 'rankbix_seo_ai_content';
    const PAGE   = 'rankbix-seo-ai-content';

    const TONES = [ 'professional', 'friendly', 'conversational', 'authoritative', 'playful' ];

    public function __construct() {
        add_action( 'wp_ajax_rankbix_seo_ai_content_save',    [ $this, 'ajax_save' ] );
        add_action( 'wp_ajax_rankbix_seo_ai_content_preview', [ $this, 'ajax_preview' ] );
        add_action( 'admin_enqueue_scripts',                   [ $this, 'enqueue' ] );
        new RankBixSEO_AI_Generate();
    }

    public static function tokens(): array {
        return [
            '%title%'      => __( 'Post title', 'rankbix-seo' ),
            '%keyword%'    => __( 'Focus keyword', 'rankbix-seo' ),
            '%word_count%' => __( 'Word count', 'rankbix-seo' ),
            '%category%'   => __( 'Category', 'rankbix-seo' ),
            '%language%'   => __( 'Language', 'rankbix-seo' ),
            '%tone%'       => __( 'Tone', 'rankbix-seo' ),
            '%audience%'   => __( 'Audience', 'rankbix-seo' ),
            '%business%'   => __( 'About the business', 'rankbix-seo' ),
            '%site_name%'  => __( 'Site name', 'rankbix-seo' ),
        ];
    }

    public static function default_template(): string {
        return "You are an expert SEO content writer for %site_name%. %business%\n\n"
            . "Write a helpful, original blog post for %audience%. Write in %language% with a %tone% tone.\n\n"
            . "Title: %title%\n"
            . "Focus keyword: %keyword%\n"
            . "Category: %category%\n\n"
            . "- Aim for about %word_count% words.\n"
            . "- Use the focus keyword in the first sentence and naturally throughout. Never stuff it.\n"
            . "- Give practical, specific advice with examples. No filler or generic claims.\n"
            . "- Use short paragraphs and bullet lists where they help the reader.";
    }

    private static function locale_language(): string {
        $locale = get_locale();
        if ( function_exists( 'locale_get_display_name' ) ) {
            $name = locale_get_display_name( $locale, 'en' );
            if ( $name ) return $name;
        }
        return 'en_US' === $locale ? 'English (US)' : $locale;
    }

    public static function defaults(): array {
        $business = trim( (string) get_option( 'rankbix_seo_local_name', '' ) ) ?: get_bloginfo( 'name' );
        $about    = trim( (string) get_option( 'rankbix_seo_site_description', '' ) ) ?: get_bloginfo( 'description' );
        $city     = trim( (string) get_option( 'rankbix_seo_local_city', '' ) );
        $defaults = [
            'text_provider'  => '',
            'image_provider' => '',
            'image_model'    => '',
            'backup'         => 'auto',
            'daily_limit'    => 20,
            'business'       => $business,
            'about'          => $about . ( $city ? ' ' . sprintf( /* translators: %s: city */ __( 'Based in %s.', 'rankbix-seo' ), $city ) : '' ),
            'audience'       => '',
            'tone'           => 'professional',
            'language'       => self::locale_language(),
            'avoid'          => '',
            'words'          => 1200,
            'sections'       => 5,
            'faq'            => 3,
            'category'       => 0,
            'images'         => 1,
            'featured'       => 1,
            'source_link'    => 1,
            'inline'         => 1,
            'image_style'    => __( 'Clean, modern editorial photo with natural light. No text in the image.', 'rankbix-seo' ),
            'template'       => '',
        ];
        return (array) apply_filters( 'rankbix_seo_ai_content_defaults', $defaults );
    }

    public static function get_settings(): array {
        return wp_parse_args( (array) get_option( self::OPTION, [] ), self::defaults() );
    }

    public static function template_editable(): bool {
        return (bool) apply_filters( 'rankbix_seo_ai_template_editable', false );
    }

    public static function template( array $s ): string {
        return self::template_editable() && '' !== trim( (string) $s['template'] ) ? (string) $s['template'] : self::default_template();
    }

    /** Resolve the writing provider: the saved choice when usable, otherwise the first configured one. */
    public static function text_provider( array $s ): string {
        $saved = (string) $s['text_provider'];
        if ( $saved && RankBixSEO_AI_Client::is_configured( $saved ) ) return $saved;
        return RankBixSEO_AI_Client::configured()[0] ?? '';
    }

    public static function image_provider( array $s ): string {
        $saved = (string) $s['image_provider'];
        return $saved && isset( RankBixSEO_AI_Client::image_providers()[ $saved ] ) && RankBixSEO_AI_Client::is_configured( $saved ) ? $saved : '';
    }

    /** The (editable) voice and brief template, filled with settings and this post's details. */
    public static function brief( array $s, string $title, string $keyword, string $category = '' ): string {
        $category = '' !== $category ? $category : ( $s['category'] ? get_cat_name( (int) $s['category'] ) : __( 'choose the best fit from the site categories', 'rankbix-seo' ) );
        $vars     = [
            '%title%'      => '' !== $title ? $title : __( 'write a compelling title for the focus keyword', 'rankbix-seo' ),
            '%keyword%'    => $keyword,
            '%word_count%' => (string) (int) $s['words'],
            '%category%'   => $category,
            '%language%'   => (string) $s['language'],
            '%tone%'       => (string) $s['tone'],
            '%audience%'   => '' !== trim( (string) $s['audience'] ) ? (string) $s['audience'] : __( 'the site\'s readers', 'rankbix-seo' ),
            '%business%'   => trim( (string) $s['about'] ),
            '%site_name%'  => '' !== trim( (string) $s['business'] ) ? (string) $s['business'] : get_bloginfo( 'name' ),
        ];
        return trim( strtr( self::template( $s ), $vars ) );
    }

    /**
     * Whole-article prompt: the brief plus the structure block built from settings.
     * The generator adds the output format itself, so users cannot break it by editing the template.
     */
    public static function build_prompt( array $s, string $title, string $keyword, string $category = '' ): string {
        $structure   = [];
        $structure[] = sprintf( 'Structure: a short introduction, then %d sections each with an H2 heading (use H3 subheadings where helpful), then a short conclusion.', (int) $s['sections'] );
        if ( (int) $s['faq'] > 0 ) {
            $structure[] = sprintf( 'Add %d frequently asked questions with concise answers.', (int) $s['faq'] );
        }
        if ( '' !== trim( (string) $s['avoid'] ) ) {
            $structure[] = 'Avoid: ' . trim( (string) $s['avoid'] );
        }
        return self::brief( $s, $title, $keyword, $category ) . "\n\n" . implode( "\n", $structure );
    }

    public function enqueue( string $hook ): void {
        if ( 'rank-bix-seo_page_' . self::PAGE !== $hook ) return;
        wp_enqueue_script( 'rankbix-seo-ai-content', RANKBIX_SEO_URL . 'assets/js/ai-content.js', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/js/ai-content.js' ), true );
        wp_localize_script( 'rankbix-seo-ai-content', 'rankbixAiContent', [
            'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( self::NONCE ),
            'template' => self::default_template(),
            'i18n'     => [
                'saving' => __( 'Saving…', 'rankbix-seo' ),
                'saved'  => __( 'Saved', 'rankbix-seo' ),
                'failed' => __( 'Could not save. Please try again.', 'rankbix-seo' ),
                'reset'  => __( 'Replace your template with the default?', 'rankbix-seo' ),
            ],
        ] );
    }

    private static function sanitize( array $raw, array $current ): array {
        $out = $current;
        $str = [ 'business', 'audience', 'language' ];
        foreach ( $str as $k ) {
            if ( isset( $raw[ $k ] ) ) $out[ $k ] = sanitize_text_field( (string) $raw[ $k ] );
        }
        // clean_text, not sanitize_textarea_field: that one deletes "%" plus two hex letters ("100% organic"
        // is fine, but %category% in the prompt template was saved as "tegory%").
        foreach ( [ 'about', 'avoid', 'image_style' ] as $k ) {
            if ( isset( $raw[ $k ] ) ) $out[ $k ] = RankBixSEO_Meta::clean_text( (string) $raw[ $k ], true );
        }
        if ( isset( $raw['tone'] ) ) {
            $out['tone'] = in_array( $raw['tone'], self::TONES, true ) ? $raw['tone'] : 'professional';
        }
        if ( isset( $raw['text_provider'] ) ) {
            $p = sanitize_key( (string) $raw['text_provider'] );
            $out['text_provider'] = RankBixSEO_AI_Client::exists( $p ) ? $p : '';
        }
        if ( isset( $raw['backup'] ) ) {
            $b = sanitize_key( (string) $raw['backup'] );
            $out['backup'] = in_array( $b, [ 'auto', 'none' ], true ) || RankBixSEO_AI_Client::exists( $b ) ? $b : 'auto';
        }
        if ( isset( $raw['image_model'] ) ) {
            $m = trim( sanitize_text_field( (string) $raw['image_model'] ) );
            $out['image_model'] = preg_match( '#^[a-zA-Z0-9._:/@\-]{1,120}$#', $m ) ? $m : '';
        }
        if ( isset( $raw['image_provider'] ) ) {
            $p = sanitize_key( (string) $raw['image_provider'] );
            $out['image_provider'] = isset( RankBixSEO_AI_Client::image_providers()[ $p ] ) ? $p : '';
        }
        $ranges = [ 'words' => [ 300, 5000 ], 'sections' => [ 2, 12 ], 'faq' => [ 0, 10 ], 'inline' => [ 0, 3 ], 'daily_limit' => [ 0, 500 ] ];
        foreach ( $ranges as $k => [ $min, $max ] ) {
            if ( isset( $raw[ $k ] ) ) $out[ $k ] = max( $min, min( $max, (int) $raw[ $k ] ) );
        }
        if ( isset( $raw['category'] ) ) {
            $cat = absint( $raw['category'] );
            $out['category'] = $cat && term_exists( $cat, 'category' ) ? $cat : 0;
        }
        if ( isset( $raw['featured'] ) ) $out['featured'] = $raw['featured'] ? 1 : 0;
        if ( isset( $raw['source_link'] ) ) $out['source_link'] = $raw['source_link'] ? 1 : 0;
        if ( isset( $raw['template'] ) && self::template_editable() ) {
            $tpl = RankBixSEO_Meta::clean_text( (string) $raw['template'], true ); // keeps %category%
            $out['template'] = trim( $tpl ) === trim( self::default_template() ) ? '' : $tpl;
        }
        return (array) apply_filters( 'rankbix_seo_ai_content_sanitize', $out, $raw );
    }

    private static function read_post(): array {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- sanitized in sanitize(); nonce checked by both callers (ajax_save, ajax_preview)
        return isset( $_POST['aic'] ) && is_array( $_POST['aic'] ) ? wp_unslash( $_POST['aic'] ) : [];
    }

    public function ajax_save(): void {
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized', 403 );
        $saved = self::sanitize( self::read_post(), self::get_settings() );
        update_option( self::OPTION, $saved, false );
        wp_send_json_success();
    }

    public function ajax_preview(): void {
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized', 403 );
        $s = self::sanitize( self::read_post(), self::get_settings() );
        wp_send_json_success( self::build_prompt( $s, __( 'How to Choose the Right Running Shoes', 'rankbix-seo' ), __( 'running shoes', 'rankbix-seo' ) ) );
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- all output below is escaped inline
    public static function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;

        $has_text = (bool) RankBixSEO_AI_Client::configured();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch
        $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ( $has_text ? 'generate' : 'providers' );
        $tabs = (array) apply_filters( 'rankbix_seo_ai_content_tabs', [
            'generate'  => __( 'Generate', 'rankbix-seo' ),
            'history'   => __( 'History & logs', 'rankbix-seo' ),
            'content'   => __( 'Content defaults', 'rankbix-seo' ),
            'providers' => __( 'Connection test', 'rankbix-seo' ),
        ] );
        $tab = isset( $tabs[ $tab ] ) ? $tab : 'generate';

        RankBixSEO_Admin::header(
            self::PAGE,
            __( 'AI Content', 'rankbix-seo' ),
            __( 'Write SEO-ready drafts with your own AI key, one at a time or on a schedule.', 'rankbix-seo' )
        );
        $base = admin_url( 'admin.php?page=' . self::PAGE );
        ?>
        <nav class="rankbix-seo-tabs" aria-label="<?php esc_attr_e( 'AI Content sections', 'rankbix-seo' ); ?>">
            <?php foreach ( $tabs as $key => $label ) : ?>
            <a href="<?php echo esc_url( $base . '&tab=' . $key ); ?>" class="rankbix-seo-tab<?php echo $key === $tab ? ' active' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
            <?php endforeach; ?>
        </nav>
        <?php
        if ( 'providers' === $tab ) {
            RankBixSEO_AI_Providers::render();
        } elseif ( 'history' === $tab ) {
            RankBixSEO_AI_Generate::render_history();
        } elseif ( 'generate' === $tab && $has_text ) {
            RankBixSEO_AI_Generate::render_generate();
            self::render_upsell();
        } elseif ( 'content' === $tab || ! $has_text ) {
            self::render_content_tab( $has_text, $base );
        } else {
            do_action( 'rankbix_seo_ai_content_render_tab_' . $tab );
        }
        RankBixSEO_Admin::footer();
    }

    private static function render_upsell(): void {
        if ( ! apply_filters( 'rankbix_seo_ai_show_upsell', true ) ) return;
        ?>
        <div class="rankbix-seo-card rbs-ai-upsell">
            <div>
                <h3><?php esc_html_e( 'Rank Bix Pro: the full content workflow', 'rankbix-seo' ); ?></h3>
                <p class="rankbix-seo-note"><?php esc_html_e( 'Free writes SEO-ready AI drafts with FAQ schema in your brand voice. Pro takes it from topic ideas to review to scheduled publishing.', 'rankbix-seo' ); ?></p>
                <ul class="rbs-ai-upsell-list">
                    <li><?php esc_html_e( 'Internal links to your existing posts, added automatically', 'rankbix-seo' ); ?></li>
                    <li><?php esc_html_e( 'Review and approval, then scheduled publishing', 'rankbix-seo' ); ?></li>
                    <li><?php esc_html_e( 'Topic ideas in bulk, with keywords you already cover marked', 'rankbix-seo' ); ?></li>
                    <li><?php esc_html_e( 'Refresh old posts safely, reviewed before anything changes', 'rankbix-seo' ); ?></li>
                    <li><?php esc_html_e( 'Your own writing prompt with one-click tokens', 'rankbix-seo' ); ?></li>
                </ul>
            </div>
            <a class="rankbix-seo-btn rankbix-seo-primary" href="https://rankbix.com/pricing/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See Rank Bix Pro', 'rankbix-seo' ); ?></a>
        </div>
        <?php
    }

    private static function render_content_tab( bool $has_text, string $base ): void {
        $s          = self::get_settings();
        $configured = RankBixSEO_AI_Client::configured();
        $img_ready  = array_values( array_filter( array_keys( RankBixSEO_AI_Client::image_providers() ), [ 'RankBixSEO_AI_Client', 'is_configured' ] ) );
        $editable   = self::template_editable();
        $tpl        = self::template( $s );
        ?>
        <?php if ( ! $has_text ) : ?>
        <div class="rbs-ai-empty rankbix-seo-card">
            <strong><?php esc_html_e( 'Connect an AI provider first', 'rankbix-seo' ); ?></strong>
            <p><?php esc_html_e( 'Rank Bix uses your own API key, so you only pay your provider for what you generate. Gemini and Groq both have free tiers.', 'rankbix-seo' ); ?></p>
            <a class="rankbix-seo-btn rankbix-seo-primary" href="<?php echo esc_url( RankBixSEO_AI_Providers::url() ); ?>"><?php esc_html_e( 'Add an API key', 'rankbix-seo' ); ?></a>
        </div>
        <?php endif; ?>

        <div class="rbs-aic-layout">
        <nav class="rbs-aic-nav" id="rbs-aic-nav" aria-label="<?php esc_attr_e( 'Content defaults sections', 'rankbix-seo' ); ?>" hidden></nav>
        <form id="rbs-aic-form" class="rbs-aic" onsubmit="return false">

            <div class="rankbix-seo-card" id="rbs-aic-sec-ai" data-nav="<?php esc_attr_e( 'AI providers', 'rankbix-seo' ); ?>">
                <h3><?php esc_html_e( 'Which AI does the work', 'rankbix-seo' ); ?></h3>
                <div class="rbs-aic-grid">
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-text"><?php esc_html_e( 'Writing', 'rankbix-seo' ); ?></label>
                        <select id="rbs-aic-text" name="aic[text_provider]" <?php disabled( ! $configured ); ?>>
                            <option value=""><?php esc_html_e( 'First available provider', 'rankbix-seo' ); ?></option>
                            <?php foreach ( $configured as $slug ) : ?>
                            <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $s['text_provider'], $slug ); ?>><?php echo esc_html( RankBixSEO_AI_Client::label( $slug ) . ' - ' . RankBixSEO_AI_Client::model( $slug ) ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-image"><?php esc_html_e( 'Images', 'rankbix-seo' ); ?></label>
                        <select id="rbs-aic-image" name="aic[image_provider]">
                            <option value=""><?php esc_html_e( 'No images', 'rankbix-seo' ); ?></option>
                            <?php foreach ( $img_ready as $slug ) : ?>
                            <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $s['image_provider'], $slug ); ?>><?php echo esc_html( RankBixSEO_AI_Client::label( $slug ) ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ( ! $img_ready ) : ?>
                        <div class="desc"><?php esc_html_e( 'Add an OpenAI or Gemini key in Settings > Tools to create featured and inline images.', 'rankbix-seo' ); ?></div>
                        <?php endif; ?>
                        <?php if ( in_array( 'gemini', $img_ready, true ) ) : ?>
                        <div class="desc"><?php esc_html_e( 'Gemini image models are not part of the free tier. They need billing enabled on your Google AI Studio project.', 'rankbix-seo' ); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-limit"><?php esc_html_e( 'Maximum AI posts per day', 'rankbix-seo' ); ?></label>
                        <input type="number" id="rbs-aic-limit" name="aic[daily_limit]" min="0" max="500" value="<?php echo esc_attr( (string) (int) $s['daily_limit'] ); ?>">
                        <div class="desc"><?php esc_html_e( 'Protects your API bill. Queued posts over the limit move to the next day. 0 means no limit.', 'rankbix-seo' ); ?></div>
                    </div>
                    <div class="rankbix-seo-field rbs-aic-wide">
                        <label for="rbs-aic-backup"><?php esc_html_e( 'When a provider is busy or out of quota', 'rankbix-seo' ); ?></label>
                        <select id="rbs-aic-backup" name="aic[backup]" <?php disabled( count( $configured ) < 2 ); ?>>
                            <option value="auto" <?php selected( $s['backup'], 'auto' ); ?>><?php esc_html_e( 'Switch to another connected provider (recommended)', 'rankbix-seo' ); ?></option>
                            <?php foreach ( $configured as $slug ) : ?>
                            <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $s['backup'], $slug ); ?>><?php
                                /* translators: %s: provider name */
                                echo esc_html( sprintf( __( 'Switch to %s', 'rankbix-seo' ), RankBixSEO_AI_Client::label( $slug ) ) );
                            ?></option>
                            <?php endforeach; ?>
                            <option value="none" <?php selected( $s['backup'], 'none' ); ?>><?php esc_html_e( 'Wait and retry the same provider', 'rankbix-seo' ); ?></option>
                        </select>
                        <div class="desc"><?php echo esc_html( count( $configured ) < 2
                            ? __( 'Add a second API key in Settings > Tools so Rank Bix can keep writing when one provider hits its free-tier limit.', 'rankbix-seo' )
                            : __( 'Free tiers have low per-minute limits. With a backup, Rank Bix keeps writing and waits for the busy provider to recover. Each switch is shown in the log.', 'rankbix-seo' ) ); ?></div>
                    </div>
                </div>
            </div>

            <div class="rankbix-seo-card" id="rbs-aic-sec-brand" data-nav="<?php esc_attr_e( 'Brand', 'rankbix-seo' ); ?>">
                <h3><?php esc_html_e( 'Your brand', 'rankbix-seo' ); ?></h3>
                <p class="rankbix-seo-note"><?php esc_html_e( 'Pre-filled from your site and Local Business settings. The more specific this is, the less generic every post sounds.', 'rankbix-seo' ); ?></p>
                <div class="rbs-aic-grid">
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-business"><?php esc_html_e( 'Business or site name', 'rankbix-seo' ); ?></label>
                        <input type="text" id="rbs-aic-business" name="aic[business]" value="<?php echo esc_attr( $s['business'] ); ?>">
                    </div>
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-audience"><?php esc_html_e( 'Who you write for', 'rankbix-seo' ); ?></label>
                        <input type="text" id="rbs-aic-audience" name="aic[audience]" value="<?php echo esc_attr( $s['audience'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. small business owners', 'rankbix-seo' ); ?>">
                    </div>
                    <div class="rankbix-seo-field rbs-aic-wide">
                        <label for="rbs-aic-about"><?php esc_html_e( 'What you do', 'rankbix-seo' ); ?></label>
                        <textarea id="rbs-aic-about" name="aic[about]" rows="2"><?php echo esc_textarea( $s['about'] ); ?></textarea>
                    </div>
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-tone"><?php esc_html_e( 'Tone', 'rankbix-seo' ); ?></label>
                        <select id="rbs-aic-tone" name="aic[tone]">
                            <?php foreach ( self::TONES as $t ) : ?>
                            <option value="<?php echo esc_attr( $t ); ?>" <?php selected( $s['tone'], $t ); ?>><?php echo esc_html( ucfirst( $t ) ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-language"><?php esc_html_e( 'Language', 'rankbix-seo' ); ?></label>
                        <input type="text" id="rbs-aic-language" name="aic[language]" value="<?php echo esc_attr( $s['language'] ); ?>">
                    </div>
                    <div class="rankbix-seo-field rbs-aic-wide">
                        <label for="rbs-aic-avoid"><?php esc_html_e( 'Words, claims or topics to avoid', 'rankbix-seo' ); ?></label>
                        <textarea id="rbs-aic-avoid" name="aic[avoid]" rows="2" placeholder="<?php esc_attr_e( 'e.g. competitor names, medical claims, the word "cheap"', 'rankbix-seo' ); ?>"><?php echo esc_textarea( $s['avoid'] ); ?></textarea>
                    </div>
                </div>
            </div>

            <div class="rankbix-seo-card" id="rbs-aic-sec-article" data-nav="<?php esc_attr_e( 'Article', 'rankbix-seo' ); ?>">
                <h3><?php esc_html_e( 'Article', 'rankbix-seo' ); ?></h3>
                <div class="rbs-aic-grid rbs-aic-grid--4">
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-words"><?php esc_html_e( 'Target length (words)', 'rankbix-seo' ); ?></label>
                        <input type="number" id="rbs-aic-words" name="aic[words]" min="300" max="5000" step="100" value="<?php echo esc_attr( (string) $s['words'] ); ?>">
                    </div>
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-sections"><?php esc_html_e( 'H2 sections', 'rankbix-seo' ); ?></label>
                        <input type="number" id="rbs-aic-sections" name="aic[sections]" min="2" max="12" value="<?php echo esc_attr( (string) $s['sections'] ); ?>">
                    </div>
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-faq"><?php esc_html_e( 'FAQ questions', 'rankbix-seo' ); ?></label>
                        <input type="number" id="rbs-aic-faq" name="aic[faq]" min="0" max="10" value="<?php echo esc_attr( (string) $s['faq'] ); ?>">
                        <div class="desc"><?php esc_html_e( 'Saved as FAQ schema. 0 turns FAQs off.', 'rankbix-seo' ); ?></div>
                    </div>
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-category"><?php esc_html_e( 'Default category', 'rankbix-seo' ); ?></label>
                        <?php wp_dropdown_categories( [
                            'name'              => 'aic[category]',
                            'id'                => 'rbs-aic-category',
                            'selected'          => (int) $s['category'],
                            'hide_empty'        => false,
                            'hierarchical'      => true,
                            'show_option_none'  => __( 'Let AI choose from existing', 'rankbix-seo' ),
                            'option_none_value' => 0,
                        ] ); ?>
                    </div>
                </div>
                <label class="rbs-aic-check rbs-aic-check--inline"><input type="checkbox" name="aic[source_link]" value="1" <?php checked( (int) $s['source_link'], 1 ); ?>> <?php esc_html_e( 'Cite one trusted external source (each suggested link is checked to exist before it is added)', 'rankbix-seo' ); ?></label>
                <?php
                // Pro replaces this with its own publishing options, so it can hide the free note.
                $status_note = (string) apply_filters( 'rankbix_seo_ai_status_note', __( 'Generated posts are always saved as drafts so you can review them before publishing.', 'rankbix-seo' ) );
                if ( '' !== $status_note ) : ?>
                <p class="rbs-aic-status-note"><?php echo esc_html( $status_note ); ?></p>
                <?php endif; ?>
            </div>

            <div class="rankbix-seo-card<?php echo $img_ready ? '' : ' rbs-aic-muted'; ?>" id="rbs-aic-sec-images" data-nav="<?php esc_attr_e( 'Images', 'rankbix-seo' ); ?>">
                <h3><?php esc_html_e( 'Images', 'rankbix-seo' ); ?></h3>
                <div class="rbs-aic-grid">
                    <div class="rankbix-seo-field">
                        <label class="rbs-aic-check"><input type="checkbox" name="aic[featured]" value="1" <?php checked( (int) $s['featured'], 1 ); ?>> <?php esc_html_e( 'Create a featured image', 'rankbix-seo' ); ?></label>
                    </div>
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-inline"><?php esc_html_e( 'Images inside the post', 'rankbix-seo' ); ?></label>
                        <select id="rbs-aic-inline" name="aic[inline]">
                            <?php for ( $i = 0; $i <= 3; $i++ ) : ?>
                            <option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( (int) $s['inline'], $i ); ?>><?php echo esc_html( 0 === $i ? __( 'None', 'rankbix-seo' ) : (string) $i ); ?></option>
                            <?php endfor; ?>
                        </select>
                        <div class="desc"><?php esc_html_e( 'Placed between sections. Alt text includes the focus keyword.', 'rankbix-seo' ); ?></div>
                    </div>
                    <div class="rankbix-seo-field">
                        <label for="rbs-aic-image-model"><?php esc_html_e( 'Image model', 'rankbix-seo' ); ?></label>
                        <input type="text" id="rbs-aic-image-model" name="aic[image_model]" value="<?php echo esc_attr( $s['image_model'] ); ?>"
                               placeholder="<?php echo esc_attr( implode( ' / ', array_map(
                                   /* translators: 1: provider name, 2: default image model */
                                   static fn( $slug, $m ) => sprintf( __( '%1$s: %2$s', 'rankbix-seo' ), RankBixSEO_AI_Client::label( $slug ), $m ),
                                   array_keys( RankBixSEO_AI_Client::image_providers() ),
                                   RankBixSEO_AI_Client::image_providers()
                               ) ) ); ?>">
                        <div class="desc"><?php esc_html_e( 'Leave blank to use the default model of your image provider.', 'rankbix-seo' ); ?></div>
                    </div>
                    <div class="rankbix-seo-field rbs-aic-wide">
                        <label for="rbs-aic-style"><?php esc_html_e( 'Image style', 'rankbix-seo' ); ?></label>
                        <input type="text" id="rbs-aic-style" name="aic[image_style]" value="<?php echo esc_attr( $s['image_style'] ); ?>">
                        <div class="desc"><?php esc_html_e( 'Each image is one paid request to your image provider.', 'rankbix-seo' ); ?></div>
                    </div>
                </div>
            </div>

            <?php do_action( 'rankbix_seo_ai_content_settings_cards', $s ); ?>

            <div class="rankbix-seo-card" id="rbs-aic-sec-prompt" data-nav="<?php esc_attr_e( 'Writing prompt', 'rankbix-seo' ); ?>">
                <div class="rbs-aic-head">
                    <h3><?php esc_html_e( 'Writing prompt', 'rankbix-seo' ); ?></h3>
                    <?php if ( ! $editable ) : ?><span class="rankbix-seo-badge rankbix-seo-badge--pro"><?php esc_html_e( 'PRO', 'rankbix-seo' ); ?></span><?php endif; ?>
                </div>
                <p class="rankbix-seo-note">
                    <?php echo $editable
                        ? esc_html__( 'Edit how the AI is briefed. Click a token to insert it. Structure, FAQs and the output format are added automatically, so you cannot break them here.', 'rankbix-seo' )
                        : esc_html__( 'This is the brief sent to the AI, filled with your settings above. Upgrade to Pro to write your own.', 'rankbix-seo' ); ?>
                </p>
                <?php if ( $editable ) : ?>
                <div class="rbs-aic-tokens" role="group" aria-label="<?php esc_attr_e( 'Insert token', 'rankbix-seo' ); ?>">
                    <?php foreach ( self::tokens() as $token => $label ) : ?>
                    <button type="button" class="rbs-aic-token" data-token="<?php echo esc_attr( $token ); ?>" title="<?php echo esc_attr( $token ); ?>">+ <?php echo esc_html( $label ); ?></button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <textarea id="rbs-aic-template" name="aic[template]" rows="12" class="rbs-aic-template" <?php echo $editable ? '' : 'readonly'; ?>><?php echo esc_textarea( $tpl ); ?></textarea>
                <div class="rbs-aic-tpl-actions">
                    <button type="button" class="rankbix-seo-btn" id="rbs-aic-preview"><?php esc_html_e( 'Preview full prompt', 'rankbix-seo' ); ?></button>
                    <?php if ( $editable ) : ?>
                    <button type="button" class="button-link" id="rbs-aic-reset"><?php esc_html_e( 'Reset to default', 'rankbix-seo' ); ?></button>
                    <?php endif; ?>
                </div>
                <pre id="rbs-aic-preview-out" class="rbs-aic-preview" hidden></pre>
            </div>

            <div class="rbs-settings-save-bar">
                <button type="button" class="rankbix-seo-btn rankbix-seo-primary" id="rbs-aic-save"><?php esc_html_e( 'Save content defaults', 'rankbix-seo' ); ?></button>
                <span id="rbs-aic-msg" class="rbs-ai-save-msg" role="status" aria-live="polite"></span>
                <span id="rbs-aic-dirty" class="rbs-aic-dirty" hidden><?php esc_html_e( 'Unsaved changes', 'rankbix-seo' ); ?></span>
            </div>
        </form>
        </div>
        <?php
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
}
