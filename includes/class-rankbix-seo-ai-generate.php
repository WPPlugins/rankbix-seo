<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * AI Content: Generate tab (single post or queue) and History & logs tab.
 */
class RankBixSEO_AI_Generate {

    const NONCE      = 'rankbix_seo_ai_generate';
    const MAX_ACTIVE = 100;
    const MAX_BULK   = 50;
    const PER_PAGE   = 20;
    /** A focus keyword longer than this reads like a headline: the composer and queue suggest a shorter one. */
    const KW_MAX_WORDS = 5;

    public function __construct() {
        foreach ( [ 'create', 'queue', 'step', 'log', 'cancel', 'retry', 'delete', 'titles', 'keywords', 'runqueue' ] as $a ) {
            add_action( 'wp_ajax_rankbix_seo_ai_job_' . $a, [ $this, 'ajax_' . $a ] );
        }
        add_action( RankBixSEO_AI_Jobs::CRON_HOOK, [ 'RankBixSEO_AI_Jobs', 'run_queue' ] );
        add_action( RankBixSEO_AI_Jobs::MAINT_HOOK, [ 'RankBixSEO_AI_Jobs', 'maintenance' ] );
        add_action( 'admin_init', static function () {
            if ( ! wp_next_scheduled( RankBixSEO_AI_Jobs::MAINT_HOOK ) ) {
                wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', RankBixSEO_AI_Jobs::MAINT_HOOK );
            }
        } );
    }

    public static function enqueue(): void {
        wp_enqueue_script( 'rankbix-seo-ai-generate', RANKBIX_SEO_URL . 'assets/js/ai-generate.js', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/js/ai-generate.js' ), true );
        wp_localize_script( 'rankbix-seo-ai-generate', 'rankbixAiGenerate', [
            'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
            'nonce'      => wp_create_nonce( self::NONCE ),
            'historyUrl' => admin_url( 'admin.php?page=' . RankBixSEO_AI_Content::PAGE . '&tab=history' ),
            'perPost'    => self::images_per_post(),
            'dailyLimit' => RankBixSEO_AI_Jobs::daily_limit(),
            'kwMaxWords' => self::KW_MAX_WORDS,
            'i18n'       => [
                'starting'   => __( 'Starting…', 'rankbix-seo' ),
                'done'       => __( 'Draft ready', 'rankbix-seo' ),
                'failed'     => __( 'Generation stopped', 'rankbix-seo' ),
                'cancelled'  => __( 'Cancelled', 'rankbix-seo' ),
                'offline'    => __( 'Lost connection to the server. The job keeps running in the background; check History & logs.', 'rankbix-seo' ),
                'needKw'     => __( 'Enter a focus keyword first.', 'rankbix-seo' ),
                'suggesting' => __( 'Thinking of titles…', 'rankbix-seo' ),
                'shortening' => __( 'Thinking of short keywords…', 'rankbix-seo' ),
                'kwMoved'    => __( 'Your long text is now the title.', 'rankbix-seo' ),
                /* translators: %s: line numbers, e.g. "2, 5" */
                'qLong'      => __( 'Line %s: the keyword looks like a headline. Put a short keyword first, then | and the title, e.g. "start a blog | How to Start a Blog in 2027".', 'rankbix-seo' ),
                'error'      => __( 'Something went wrong. Please try again.', 'rankbix-seo' ),
                'confirmDel' => __( 'Delete this log entry? The generated post, if any, is kept.', 'rankbix-seo' ),
                'score'      => __( 'SEO score', 'rankbix-seo' ),
                'edit'       => __( 'Edit draft', 'rankbix-seo' ),
                'noLog'      => __( 'No log entries yet.', 'rankbix-seo' ),
                'savedNote'  => __( 'Saved as a draft in Posts. Review it, then publish when you are happy.', 'rankbix-seo' ),
                // What the finished screen says once the post has left draft (Pro review, scheduling or a manual publish).
                'byStatus'   => [
                    'pending' => [ __( 'Sent for review', 'rankbix-seo' ), __( 'Saved as Pending review in Posts. Approve it from History & logs or edit it first.', 'rankbix-seo' ) ],
                    'future'  => [ __( 'Post scheduled', 'rankbix-seo' ), __( 'Scheduled to publish automatically. You can still edit it before it goes live.', 'rankbix-seo' ) ],
                    'publish' => [ __( 'Post published', 'rankbix-seo' ), __( 'The post is live on your site.', 'rankbix-seo' ) ],
                ],
                'editPost'   => __( 'Edit post', 'rankbix-seo' ),
                'running'    => __( 'You can leave this page. Unfinished work continues in the background and appears in History & logs.', 'rankbix-seo' ),
                'another'    => __( 'Write another', 'rankbix-seo' ),
                'savedWithout' => __( 'Saved without:', 'rankbix-seo' ),
                'queueRunning' => __( 'Running…', 'rankbix-seo' ),
                /* translators: 1: number of posts, 2: number of images */
                'costImages' => __( 'Creates %1$d posts and up to %2$d images (%2$d paid image requests).', 'rankbix-seo' ),
                /* translators: %d: number of posts */
                'costText'   => __( 'Creates %d posts, no images.', 'rankbix-seo' ),
                /* translators: %d: daily limit */
                'costLimit'  => __( 'At most %d per day because of your daily limit.', 'rankbix-seo' ),
                'retry'      => __( 'Retry', 'rankbix-seo' ),
                'viewQueue'  => __( 'View queue', 'rankbix-seo' ),
                /* translators: %s: number of words */
                'aboutWords' => __( 'About %s words', 'rankbix-seo' ),
                'oneImage'   => __( '1 image, with alt text that includes the keyword', 'rankbix-seo' ),
                /* translators: %d: number of images */
                'manyImages' => __( '%d images, with alt text that includes the keyword', 'rankbix-seo' ),
                'noImages'   => __( 'No images', 'rankbix-seo' ),
                /* translators: %d: number of AI requests */
                'requests'   => __( 'About %d', 'rankbix-seo' ),
                'working'    => __( 'Working…', 'rankbix-seo' ),
                /* translators: %s: list of dates */
                'qDates'     => __( 'Posts will be written: %s', 'rankbix-seo' ),
                'andMore'    => __( 'and so on', 'rankbix-seo' ),
            ],
        ] );
    }

    private static function images_per_post(): int {
        $s = RankBixSEO_AI_Content::get_settings();
        return '' !== RankBixSEO_AI_Content::image_provider( $s ) ? ( $s['featured'] ? 1 : 0 ) + (int) $s['inline'] : 0;
    }

    private static function overdue_notice(): void {
        $n = RankBixSEO_AI_Jobs::overdue();
        if ( ! $n ) return;
        ?>
        <div class="rbs-ai-empty rankbix-seo-card rbs-gen-overdue" role="status">
            <strong><?php
                /* translators: %d: number of posts */
                echo esc_html( sprintf( _n( '%d queued post is overdue', '%d queued posts are overdue', $n, 'rankbix-seo' ), $n ) );
            ?></strong>
            <p><?php esc_html_e( 'The queue runs with WordPress cron, which needs site visits to trigger it. It may be disabled or blocked on this server. Run the queue now, and ask your host to set up a real server cron for on-time drafts.', 'rankbix-seo' ); ?></p>
            <button type="button" class="rankbix-seo-btn rankbix-seo-primary" id="rbs-run-queue"><?php esc_html_e( 'Run the queue now', 'rankbix-seo' ); ?></button>
        </div>
        <?php
    }

    private static function check(): void {
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( __( 'You are not allowed to do this.', 'rankbix-seo' ), 403 );
    }

    /** Settings snapshot for a new job, with the per-post overrides from the form. */
    private static function job_settings(): array {
        $s = RankBixSEO_AI_Content::get_settings();
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in check()
        if ( isset( $_POST['category'] ) ) {
            $cat           = absint( wp_unslash( $_POST['category'] ) );
            $s['category'] = $cat && term_exists( $cat, 'category' ) ? $cat : 0;
        }
        if ( isset( $_POST['words'] ) ) $s['words'] = max( 300, min( 5000, absint( wp_unslash( $_POST['words'] ) ) ) );
        $s['images'] = ! empty( $_POST['images'] ) && '' !== RankBixSEO_AI_Content::image_provider( $s ) ? 1 : 0;
        // phpcs:enable
        return $s;
    }

    private static function guard(): void {
        if ( ! RankBixSEO_AI_Content::text_provider( RankBixSEO_AI_Content::get_settings() ) ) {
            wp_send_json_error( __( 'No AI provider is set up. Add an API key in Settings > Tools first.', 'rankbix-seo' ) );
        }
        if ( RankBixSEO_AI_Jobs::count_active() >= self::MAX_ACTIVE ) {
            /* translators: %d: maximum number of active jobs */
            wp_send_json_error( sprintf( __( 'There are already %d posts waiting or in progress. Let some finish first.', 'rankbix-seo' ), self::MAX_ACTIVE ) );
        }
    }

    // phpcs:disable WordPress.Security.NonceVerification.Missing -- every ajax_* handler below calls self::check() (check_ajax_referer + capability) first
    public function ajax_create(): void {
        self::check();
        self::guard();
        $limit = RankBixSEO_AI_Jobs::daily_limit();
        if ( $limit && RankBixSEO_AI_Jobs::started_today() >= $limit ) {
            wp_send_json_error( sprintf(
                /* translators: %d: daily limit */
                __( 'You have reached today\'s limit of %d AI posts. Raise it in Content defaults, or add this post to the queue and it will be written tomorrow.', 'rankbix-seo' ),
                $limit
            ) );
        }
        $keyword = sanitize_text_field( wp_unslash( $_POST['keyword'] ?? '' ) );
        $title   = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
        if ( '' === $keyword ) wp_send_json_error( __( 'Enter a focus keyword.', 'rankbix-seo' ) );

        $id = RankBixSEO_AI_Jobs::create( [ 'source' => 'now', 'topic' => $title, 'keyword' => $keyword, 'settings' => self::job_settings() ] );
        if ( ! $id ) wp_send_json_error( __( 'Could not create the job.', 'rankbix-seo' ) );
        // Safety net: if the browser tab closes, the background runner finishes the job.
        RankBixSEO_AI_Jobs::schedule_runner( 5 * MINUTE_IN_SECONDS );
        wp_send_json_success( RankBixSEO_AI_Jobs::state( RankBixSEO_AI_Jobs::get( $id ) ) );
    }

    public function ajax_queue(): void {
        self::check();
        self::guard();
        $lines    = preg_split( '/\r\n|\r|\n/', (string) wp_unslash( $_POST['lines'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each line sanitized below
        $interval = max( 15, min( 10080, absint( wp_unslash( $_POST['interval'] ?? 1440 ) ) ) ) * MINUTE_IN_SECONDS;
        $start    = sanitize_text_field( wp_unslash( $_POST['start'] ?? '' ) );
        $start_ts = $start ? strtotime( get_gmt_from_date( str_replace( 'T', ' ', $start ) . ':00' ) . ' UTC' ) : time();
        $start_ts = max( time(), $start_ts ?: time() );

        $settings = self::job_settings();
        $added    = 0;
        foreach ( array_slice( array_filter( array_map( 'trim', $lines ) ), 0, self::MAX_BULK ) as $line ) {
            $parts   = array_map( 'trim', explode( '|', $line, 2 ) );
            $keyword = sanitize_text_field( $parts[0] );
            if ( '' === $keyword ) continue;
            RankBixSEO_AI_Jobs::create( [
                'source'       => 'queue',
                'keyword'      => $keyword,
                'topic'        => sanitize_text_field( $parts[1] ?? '' ),
                'settings'     => $settings,
                'scheduled_at' => gmdate( 'Y-m-d H:i:s', $start_ts + $added * $interval ),
            ] );
            $added++;
        }
        if ( ! $added ) wp_send_json_error( __( 'Add at least one focus keyword, one per line.', 'rankbix-seo' ) );
        RankBixSEO_AI_Jobs::schedule_runner( max( 0, $start_ts - time() ) );
        /* translators: %d: number of posts queued */
        wp_send_json_success( sprintf( _n( '%d post added to the queue.', '%d posts added to the queue.', $added, 'rankbix-seo' ), $added ) );
    }

    public function ajax_step(): void {
        self::check();
        $state = RankBixSEO_AI_Jobs::run_step( absint( wp_unslash( $_POST['id'] ?? 0 ) ) );
        if ( 'not_found' === ( $state['error'] ?? '' ) && empty( $state['id'] ) ) wp_send_json_error( __( 'Job not found.', 'rankbix-seo' ) );
        wp_send_json_success( $state );
    }

    public function ajax_log(): void {
        self::check();
        $job = RankBixSEO_AI_Jobs::get( absint( wp_unslash( $_POST['id'] ?? 0 ) ) );
        if ( ! $job ) wp_send_json_error( __( 'Job not found.', 'rankbix-seo' ) );
        wp_send_json_success( RankBixSEO_AI_Jobs::state( $job ) );
    }

    public function ajax_cancel(): void {
        self::check();
        RankBixSEO_AI_Jobs::cancel( absint( wp_unslash( $_POST['id'] ?? 0 ) ) ) ? wp_send_json_success() : wp_send_json_error( __( 'This job has already finished.', 'rankbix-seo' ) );
    }

    public function ajax_retry(): void {
        self::check();
        if ( ! RankBixSEO_AI_Jobs::retry( absint( wp_unslash( $_POST['id'] ?? 0 ) ) ) ) wp_send_json_error( __( 'Only stopped or cancelled jobs can be retried.', 'rankbix-seo' ) );
        RankBixSEO_AI_Jobs::schedule_runner( 0 );
        wp_send_json_success();
    }

    public function ajax_delete(): void {
        self::check();
        $id  = absint( wp_unslash( $_POST['id'] ?? 0 ) );
        $job = RankBixSEO_AI_Jobs::get( $id );
        if ( $job && in_array( $job['status'], [ 'queued', 'running' ], true ) ) {
            wp_send_json_error( __( 'Cancel the job before deleting it.', 'rankbix-seo' ) );
        }
        RankBixSEO_AI_Jobs::delete( $id );
        wp_send_json_success();
    }

    /** Lets people with a broken WP-Cron process the queue by hand. */
    public function ajax_runqueue(): void {
        self::check();
        RankBixSEO_AI_Jobs::run_queue();
        wp_send_json_success();
    }

    public function ajax_titles(): void {
        self::check();
        $keyword = sanitize_text_field( wp_unslash( $_POST['keyword'] ?? '' ) );
        if ( '' === $keyword ) wp_send_json_error( __( 'Enter a focus keyword first.', 'rankbix-seo' ) );
        $s        = RankBixSEO_AI_Content::get_settings();
        $provider = RankBixSEO_AI_Content::text_provider( $s );
        if ( '' === $provider ) wp_send_json_error( __( 'No AI provider is set up. Add an API key in Settings > Tools first.', 'rankbix-seo' ) );

        $prompt = RankBixSEO_AI_Content::brief( $s, '', $keyword )
            . sprintf( "\n\nSuggest 5 different blog post titles in %s for the focus keyword \"%s\". Each under 65 characters, includes the keyword, specific and useful rather than clickbait. Reply with JSON only: {\"titles\": [\"...\"]}", $s['language'], $keyword );
        $raw = RankBixSEO_AI_Client::text( $provider, $prompt, [ 'json' => true, 'max_tokens' => 500, 'fallback' => true, 'timeout' => 45 ] );
        if ( is_wp_error( $raw ) ) wp_send_json_error( $raw->get_error_message() );

        $titles = RankBixSEO_AI_Client::parse_json( $raw )['titles'] ?? [];
        $titles = array_slice( array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', array_filter( (array) $titles, 'is_scalar' ) ) ) ) ), 0, 5 );
        $titles ? wp_send_json_success( $titles ) : wp_send_json_error( __( 'The AI did not return any titles. Please try again.', 'rankbix-seo' ) );
    }

    /** Short focus keywords (2 to 5 words) for a phrase that is too long to rank for, e.g. a whole headline. */
    public function ajax_keywords(): void {
        self::check();
        $phrase = sanitize_text_field( wp_unslash( $_POST['keyword'] ?? '' ) );
        if ( '' === $phrase ) wp_send_json_error( __( 'Enter a focus keyword first.', 'rankbix-seo' ) );
        $s        = RankBixSEO_AI_Content::get_settings();
        $provider = RankBixSEO_AI_Content::text_provider( $s );
        if ( '' === $provider ) wp_send_json_error( __( 'No AI provider is set up. Add an API key in Settings > Tools first.', 'rankbix-seo' ) );

        $prompt = RankBixSEO_AI_Content::brief( $s, '', $phrase )
            . sprintf( "\n\n\"%s\" is too long to use as a focus keyword. Suggest 3 different short focus keywords in %s for an article about it: 2 to 5 words each, the phrase someone would actually type into Google. Reply with JSON only: {\"keywords\": [\"...\"]}", $phrase, $s['language'] );
        $raw = RankBixSEO_AI_Client::text( $provider, $prompt, [ 'json' => true, 'max_tokens' => 300, 'fallback' => true, 'timeout' => 45 ] );
        if ( is_wp_error( $raw ) ) wp_send_json_error( $raw->get_error_message() );

        $list = RankBixSEO_AI_Client::parse_json( $raw )['keywords'] ?? [];
        $list = array_map( 'sanitize_text_field', array_map( 'strval', array_filter( (array) $list, 'is_scalar' ) ) );
        // Keep the promise of "short": drop anything the AI returned that is still too long.
        $list = array_filter( $list, static function ( $k ) {
            return '' !== $k && count( preg_split( '/\s+/u', trim( $k ) ) ) <= self::KW_MAX_WORDS;
        } );
        $list = array_slice( array_values( array_unique( $list ) ), 0, 3 );
        $list ? wp_send_json_success( $list ) : wp_send_json_error( __( 'The AI did not return any short keywords. Please try again.', 'rankbix-seo' ) );
    }

    /* ---- Screens ---------------------------------------------------- */

    /** "This post will..." lines. Pro adds its own (internal links, publishing) through the filter. */
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    private static function summary( array $s ): array {
        $items = [
            [ 'id' => 'words', 'icon' => 'doc', 'text' => sprintf( /* translators: %s: number of words */ __( 'About %s words', 'rankbix-seo' ), number_format_i18n( (int) $s['words'] ) ) ],
            [ 'icon' => 'list', 'text' => sprintf( /* translators: %d: number of sections */ _n( '%d section with an H2 heading', '%d sections with H2 headings', (int) $s['sections'], 'rankbix-seo' ), (int) $s['sections'] ) ],
        ];
        if ( (int) $s['faq'] > 0 ) {
            $items[] = [ 'icon' => 'faq', 'text' => sprintf( /* translators: %d: number of FAQs */ _n( '%d FAQ, saved as FAQ schema', '%d FAQs, saved as FAQ schema', (int) $s['faq'], 'rankbix-seo' ), (int) $s['faq'] ) ];
        }
        $img_n   = '' !== RankBixSEO_AI_Content::image_provider( $s ) ? ( $s['featured'] ? 1 : 0 ) + (int) $s['inline'] : 0;
        $items[] = [ 'id' => 'images', 'icon' => 'image', 'text' => $img_n
            /* translators: %d: number of images */
            ? sprintf( _n( '%d image, with alt text that includes the keyword', '%d images, with alt text that includes the keyword', $img_n, 'rankbix-seo' ), $img_n )
            : __( 'No images', 'rankbix-seo' ) ];
        if ( ! empty( $s['source_link'] ) ) {
            $items[] = [ 'icon' => 'link', 'text' => __( 'Cites one trusted source, checked to exist', 'rankbix-seo' ), 'requests' => 1 ];
        }
        $items   = (array) apply_filters( 'rankbix_seo_ai_generate_summary', $items, $s );
        $items[] = [ 'icon' => 'check', 'text' => (string) apply_filters( 'rankbix_seo_ai_publish_label', __( 'Saved as a draft for you to review', 'rankbix-seo' ), $s ) ];
        return $items;
    }

    private static function icon( string $name ): string {
        $paths = [
            'doc'   => '<path d="M5 2.5h7l3 3v12H5z"/><path d="M8 9h5M8 12h5M8 15h3"/>',
            'list'  => '<path d="M7 5.5h9M7 10h9M7 14.5h9"/><circle cx="4" cy="5.5" r=".6" fill="currentColor"/><circle cx="4" cy="10" r=".6" fill="currentColor"/><circle cx="4" cy="14.5" r=".6" fill="currentColor"/>',
            'faq'   => '<path d="M3 4h14v9H9l-4 3v-3H3z"/><path d="M8.5 7.5a1.5 1.5 0 1 1 2 1.4c-.4.2-.5.5-.5.9"/>',
            'image' => '<rect x="3" y="4" width="14" height="12" rx="1.5"/><circle cx="7.5" cy="8.5" r="1.3"/><path d="M3.5 14l4-4 3 3 2-2 4 3.5"/>',
            'link'  => '<path d="M8.5 11.5a3 3 0 0 0 4.2 0l2.6-2.6a3 3 0 0 0-4.2-4.2L10 5.8"/><path d="M11.5 8.5a3 3 0 0 0-4.2 0l-2.6 2.6a3 3 0 0 0 4.2 4.2l1.1-1.1"/>',
            'check' => '<path d="M4 10.5l3.5 3.5L16 6"/>',
            'spark' => '<path d="M10 3v3M10 14v3M3 10h3M14 10h3M5.2 5.2l2 2M12.8 12.8l2 2M5.2 14.8l2-2M12.8 7.2l2-2"/>',
            'cpu'   => '<rect x="5" y="5" width="10" height="10" rx="1.5"/><path d="M8 2.5v2.5M12 2.5v2.5M8 15v2.5M12 15v2.5M2.5 8h2.5M2.5 12h2.5M15 8h2.5M15 12h2.5"/>',
        ];
        return '<svg class="rbs-ico" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $paths[ $name ] ?? '' ) . '</svg>';
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- all output below is escaped inline; icon() returns fixed SVG markup
    public static function render_generate(): void {
        if ( RankBixSEO_AI_Providers::no_provider_card() ) return;
        self::enqueue();
        self::overdue_notice();
        $s         = RankBixSEO_AI_Content::get_settings();
        $has_img   = '' !== RankBixSEO_AI_Content::image_provider( $s );
        $img_count = ( $s['featured'] ? 1 : 0 ) + (int) $s['inline'];
        $text_p    = RankBixSEO_AI_Content::text_provider( $s );
        $backup    = '';
        if ( 'none' !== $s['backup'] ) {
            foreach ( RankBixSEO_AI_Client::configured() as $p ) {
                // Same rule as the writer: a backup whose key was just rejected is skipped.
                if ( $p !== $text_p && ( 'auto' === $s['backup'] || $p === $s['backup'] ) && ! get_transient( RankBixSEO_AI_Writer::bad_key_flag( $p ) ) ) { $backup = $p; break; }
            }
        }
        $items    = self::summary( $s );
        $base_req = 3 + (int) $s['sections'];
        foreach ( $items as $it ) $base_req += (int) ( $it['requests'] ?? 0 );
        $defaults = admin_url( 'admin.php?page=' . RankBixSEO_AI_Content::PAGE . '&tab=content' );
        ?>
        <div class="rbs-gen-layout">
            <div class="rankbix-seo-card rbs-composer">
                <label class="rbs-composer-label" for="rbs-gen-keyword"><?php esc_html_e( 'What should the post be about?', 'rankbix-seo' ); ?></label>
                <div class="rbs-composer-row">
                    <input type="text" id="rbs-gen-keyword" class="rbs-composer-input" required aria-required="true" aria-describedby="rbs-gen-kw-help" autocomplete="off" placeholder="<?php esc_attr_e( 'Focus keyword, e.g. how to start a blog', 'rankbix-seo' ); ?>">
                    <button type="button" class="rankbix-seo-btn rankbix-seo-primary rbs-composer-go" id="rbs-gen-start"><?php echo self::icon( 'spark' ); ?><span><?php esc_html_e( 'Generate', 'rankbix-seo' ); ?></span></button>
                </div>
                <p class="rbs-composer-help" id="rbs-gen-kw-help"><?php esc_html_e( 'The phrase you want to rank for. The draft is saved to Posts with its SEO title, description, focus keyword and FAQ schema filled in.', 'rankbix-seo' ); ?></p>
                <div class="rbs-kw-long" id="rbs-gen-kw-long" role="status" hidden>
                    <p><strong><?php esc_html_e( 'This looks like a headline, not a keyword.', 'rankbix-seo' ); ?></strong>
                    <?php esc_html_e( 'Long keywords are rarely searched word for word, and the draft cannot fit them into the SEO title and headings, so those checks fail. Use the short phrase someone would type into Google.', 'rankbix-seo' ); ?></p>
                    <button type="button" class="rankbix-seo-btn" id="rbs-gen-shorten"><?php echo self::icon( 'spark' ); ?><span><?php esc_html_e( 'Suggest short keywords', 'rankbix-seo' ); ?></span></button>
                    <div id="rbs-gen-kw-chips" class="rbs-title-chips" role="listbox" aria-label="<?php esc_attr_e( 'Short keyword ideas', 'rankbix-seo' ); ?>" hidden></div>
                </div>

                <div class="rbs-composer-title">
                    <label class="screen-reader-text" for="rbs-gen-title"><?php esc_html_e( 'Title (optional)', 'rankbix-seo' ); ?></label>
                    <input type="text" id="rbs-gen-title" placeholder="<?php esc_attr_e( 'Title (optional). Leave blank and the AI writes one', 'rankbix-seo' ); ?>">
                    <button type="button" class="rankbix-seo-btn rbs-composer-suggest" id="rbs-gen-suggest"><?php echo self::icon( 'spark' ); ?><span><?php esc_html_e( 'Suggest titles', 'rankbix-seo' ); ?></span></button>
                </div>
                <div id="rbs-gen-titles" class="rbs-title-chips" role="listbox" aria-label="<?php esc_attr_e( 'Title ideas', 'rankbix-seo' ); ?>" hidden></div>

                <div class="rbs-option-chips" role="group" aria-label="<?php esc_attr_e( 'Options for this post', 'rankbix-seo' ); ?>">
                    <label class="rbs-opt-chip">
                        <span class="rbs-opt-chip-label"><?php esc_html_e( 'Category', 'rankbix-seo' ); ?></span>
                        <?php wp_dropdown_categories( [
                            'id'                => 'rbs-gen-category',
                            'name'              => 'rbs-gen-category',
                            'class'             => 'rbs-opt-chip-input',
                            'selected'          => (int) $s['category'],
                            'hide_empty'        => false,
                            'hierarchical'      => true,
                            'show_option_none'  => __( 'Let AI choose', 'rankbix-seo' ),
                            'option_none_value' => 0,
                        ] ); ?>
                    </label>
                    <label class="rbs-opt-chip">
                        <span class="rbs-opt-chip-label"><?php esc_html_e( 'Length', 'rankbix-seo' ); ?></span>
                        <input type="number" id="rbs-gen-words" class="rbs-opt-chip-input rbs-opt-chip-num" min="300" max="5000" step="100" value="<?php echo esc_attr( (string) $s['words'] ); ?>">
                        <span class="rbs-opt-chip-unit"><?php esc_html_e( 'words', 'rankbix-seo' ); ?></span>
                    </label>
                    <label class="rbs-opt-chip rbs-opt-toggle<?php echo $has_img && $img_count ? '' : ' is-disabled'; ?>">
                        <input type="checkbox" id="rbs-gen-images" <?php checked( $has_img && $img_count > 0 ); ?> <?php disabled( ! $has_img || ! $img_count ); ?>>
                        <?php echo self::icon( 'image' ); ?>
                        <span><?php
                            /* translators: %d: number of images */
                            echo esc_html( $has_img && $img_count ? sprintf( _n( '%d image', '%d images', $img_count, 'rankbix-seo' ), $img_count ) : __( 'No image provider', 'rankbix-seo' ) );
                        ?></span>
                    </label>
                    <a class="rbs-opt-more" href="<?php echo esc_url( $defaults ); ?>"><?php esc_html_e( 'More options', 'rankbix-seo' ); ?></a>
                </div>
                <span id="rbs-gen-msg" class="rbs-ai-save-msg" role="status" aria-live="polite"></span>
            </div>

            <aside class="rankbix-seo-card rbs-gen-summary" aria-labelledby="rbs-sum-title">
                <h3 id="rbs-sum-title"><?php esc_html_e( 'This post will', 'rankbix-seo' ); ?></h3>
                <ul class="rbs-sum-list">
                    <?php foreach ( $items as $it ) : ?>
                    <li<?php echo ! empty( $it['id'] ) ? ' id="rbs-sum-' . esc_attr( $it['id'] ) . '"' : ''; ?>><?php echo self::icon( (string) ( $it['icon'] ?? 'check' ) ); ?><span><?php echo esc_html( (string) $it['text'] ); ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <dl class="rbs-sum-meta">
                    <div><dt><?php esc_html_e( 'Writing', 'rankbix-seo' ); ?></dt><dd><?php echo esc_html( $text_p ? RankBixSEO_AI_Client::label( $text_p ) . ' · ' . RankBixSEO_AI_Client::model( $text_p ) : '–' ); ?><?php if ( $backup ) : ?><span class="rbs-sum-backup"><?php
                        /* translators: %s: provider name */
                        echo esc_html( sprintf( __( 'Backup: %s', 'rankbix-seo' ), RankBixSEO_AI_Client::label( $backup ) ) );
                    ?></span><?php endif; ?></dd></div>
                    <div><dt><?php esc_html_e( 'Images', 'rankbix-seo' ); ?></dt><dd><?php echo esc_html( $has_img ? RankBixSEO_AI_Client::label( RankBixSEO_AI_Content::image_provider( $s ) ) : __( 'None', 'rankbix-seo' ) ); ?></dd></div>
                    <div><dt><?php esc_html_e( 'AI requests', 'rankbix-seo' ); ?></dt><dd id="rbs-sum-requests" data-base="<?php echo esc_attr( (string) $base_req ); ?>"></dd></div>
                </dl>
                <a class="rbs-sum-edit" href="<?php echo esc_url( $defaults ); ?>"><?php esc_html_e( 'Change content defaults', 'rankbix-seo' ); ?></a>
            </aside>
        </div>

        <div class="rankbix-seo-card rbs-gen-run" id="rbs-gen-run" hidden>
            <div class="rbs-gen-run-head">
                <div>
                    <h3 id="rbs-gen-run-title"><?php esc_html_e( 'Generating…', 'rankbix-seo' ); ?></h3>
                    <p class="rankbix-seo-note" id="rbs-gen-run-note"><?php esc_html_e( 'You can leave this page. Unfinished work continues in the background and appears in History & logs.', 'rankbix-seo' ); ?></p>
                </div>
                <button type="button" class="button-link rbs-gen-cancel" id="rbs-gen-cancel"><?php esc_html_e( 'Cancel', 'rankbix-seo' ); ?></button>
            </div>
            <div class="rbs-gen-result" id="rbs-gen-result" hidden></div>
            <div class="rbs-ob-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="rbs-gen-bar-wrap"><div class="rbs-ob-bar" id="rbs-gen-bar" style="width:0%"></div></div>
            <ol class="rbs-gen-steps" id="rbs-gen-steps"></ol>
            <details class="rbs-gen-logwrap">
                <summary><?php esc_html_e( 'Detailed log', 'rankbix-seo' ); ?></summary>
                <ul class="rbs-gen-log" id="rbs-gen-log"></ul>
            </details>
        </div>

        <div class="rankbix-seo-card rbs-gen-queue">
            <div class="rbs-queue-head">
                <div>
                    <h3><?php esc_html_e( 'Queue several posts', 'rankbix-seo' ); ?></h3>
                    <p class="rankbix-seo-note"><?php esc_html_e( 'Add one focus keyword per line and Rank Bix writes the drafts in the background, one at a time on your schedule.', 'rankbix-seo' ); ?></p>
                </div>
            </div>
            <label class="screen-reader-text" for="rbs-q-lines"><?php esc_html_e( 'One post per line: focus keyword | optional title', 'rankbix-seo' ); ?></label>
            <textarea id="rbs-q-lines" class="rbs-queue-lines" rows="5" placeholder="<?php esc_attr_e( "how to start a blog\nbest email marketing tools | 10 Best Email Marketing Tools for Small Businesses", 'rankbix-seo' ); ?>"></textarea>
            <p class="rbs-composer-help"><?php
                /* translators: %d: maximum lines */
                echo esc_html( sprintf( __( 'Format: focus keyword | optional title. Up to %d lines. Category, length and images use the options above.', 'rankbix-seo' ), self::MAX_BULK ) );
            ?></p>
            <p class="rbs-kw-long rbs-kw-long--queue" id="rbs-q-long" role="status" hidden></p>
            <div class="rbs-queue-bar">
                <label class="rbs-opt-chip">
                    <span class="rbs-opt-chip-label"><?php esc_html_e( 'Start', 'rankbix-seo' ); ?></span>
                    <input type="datetime-local" id="rbs-q-start" class="rbs-opt-chip-input" value="<?php echo esc_attr( wp_date( 'Y-m-d\TH:i' ) ); ?>">
                </label>
                <label class="rbs-opt-chip">
                    <span class="rbs-opt-chip-label"><?php esc_html_e( 'One every', 'rankbix-seo' ); ?></span>
                    <select id="rbs-q-interval" class="rbs-opt-chip-input">
                        <?php foreach ( [ 15 => __( '15 minutes', 'rankbix-seo' ), 60 => __( 'hour', 'rankbix-seo' ), 360 => __( '6 hours', 'rankbix-seo' ), 720 => __( '12 hours', 'rankbix-seo' ), 1440 => __( 'day', 'rankbix-seo' ), 10080 => __( 'week', 'rankbix-seo' ) ] as $min => $label ) : ?>
                        <option value="<?php echo esc_attr( (string) $min ); ?>" <?php selected( 1440, $min ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="button" class="rankbix-seo-btn rankbix-seo-primary" id="rbs-q-add"><?php esc_html_e( 'Add to queue', 'rankbix-seo' ); ?></button>
                <span id="rbs-q-msg" class="rbs-ai-save-msg" role="status" aria-live="polite"></span>
            </div>
            <div class="rbs-queue-preview" aria-live="polite">
                <p class="rbs-gen-cost" id="rbs-q-cost"></p>
                <p class="rbs-topics-dates" id="rbs-q-dates"></p>
            </div>
            <p class="rbs-aic-status-note"><?php esc_html_e( 'The queue runs with WordPress cron, which is triggered by site visits. On low-traffic sites, set up a real server cron for on-time drafts.', 'rankbix-seo' ); ?></p>
        </div>
        <?php
    }

    /**
     * One History row action. $variant: '' (outlined), 'primary' (filled) or 'danger' (red).
     * With $href it is a link (e.g. Edit draft); otherwise a button whose data-act names the AJAX action.
     */
    public static function action( string $act, string $label, string $icon, string $variant = '', string $href = '' ): string {
        $icons = [
            'edit'    => '<path d="M13.5 3.5l3 3L7 16H4v-3z"/><path d="M11.5 5.5l3 3"/>',
            'log'     => '<path d="M6 5h10M6 10h10M6 15h10"/><circle cx="3" cy="5" r=".7" fill="currentColor"/><circle cx="3" cy="10" r=".7" fill="currentColor"/><circle cx="3" cy="15" r=".7" fill="currentColor"/>',
            'retry'   => '<path d="M4 10a6 6 0 0 1 10.5-4L16 7.5"/><path d="M16 3.5v4h-4"/><path d="M16 10a6 6 0 0 1-10.5 4L4 12.5"/><path d="M4 16.5v-4h4"/>',
            'cancel'  => '<path d="M5.5 5.5l9 9M14.5 5.5l-9 9"/>',
            'delete'  => '<path d="M4 6h12M8 6V4h4v2M6 6l.7 10h6.6L14 6"/>',
            'approve' => '<rect x="3.5" y="4.5" width="13" height="12" rx="1.5"/><path d="M3.5 8h13M7 3v3M13 3v3M7.5 12l2 2 3.5-3.5"/>',
            'apply'   => '<path d="M4 10.5l3.5 3.5L16 6"/>',
        ];
        $svg   = '<svg class="rbs-act-ico" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $icons[ $icon ] ?? '' ) . '</svg>';
        $class = 'rbs-act' . ( '' !== $variant ? ' rbs-act--' . $variant : '' ) . ( 'log' === $act ? ' rbs-act--toggle' : '' );
        $inner = $svg . '<span>' . esc_html( $label ) . '</span>' . ( 'log' === $act ? '<svg class="rbs-act-chev" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8l4 4 4-4"/></svg>' : '' );
        if ( '' !== $href ) return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $href ) . '">' . $inner . '</a>';
        return '<button type="button" class="' . esc_attr( $class ) . '" data-act="' . esc_attr( $act ) . '"' . ( 'log' === $act ? ' aria-expanded="false"' : '' ) . '>' . $inner . '</button>';
    }

    /** Standard Rank Bix pager: every page number plus "Showing X of Y". */
    public static function pager( int $pages, int $current, int $shown, int $total, string $base ): void {
        if ( $pages < 2 ) return;
        ?>
        <div class="rankbix-seo-pager">
            <?php for ( $pg = 1; $pg <= $pages; $pg++ ) : ?>
            <a href="<?php echo esc_url( add_query_arg( 'paged', $pg, $base ) ); ?>" class="rankbix-seo-page-link<?php echo $pg === $current ? ' active' : ''; ?>"<?php echo $pg === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( (string) $pg ); ?></a>
            <?php endfor; ?>
            <span class="rankbix-seo-small-muted rankbix-seo-ml-6"><?php
                /* translators: 1: number of items shown, 2: total number of items */
                echo esc_html( sprintf( __( 'Showing %1$s of %2$s', 'rankbix-seo' ), number_format_i18n( $shown ), number_format_i18n( $total ) ) );
            ?></span>
        </div>
        <?php
    }

    public static function render_history(): void {
        self::enqueue();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters
        $status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
        $page   = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) );
        // phpcs:enable
        $status   = in_array( $status, [ 'queued', 'running', 'done', 'failed', 'cancelled' ], true ) ? $status : '';
        self::overdue_notice();
        $list     = RankBixSEO_AI_Jobs::list( self::PER_PAGE, $page, $status );
        $base     = admin_url( 'admin.php?page=' . RankBixSEO_AI_Content::PAGE . '&tab=history' );
        $labels   = [ '' => __( 'All', 'rankbix-seo' ), 'queued' => __( 'Queued', 'rankbix-seo' ), 'running' => __( 'In progress', 'rankbix-seo' ), 'done' => __( 'Done', 'rankbix-seo' ), 'failed' => __( 'Stopped', 'rankbix-seo' ), 'cancelled' => __( 'Cancelled', 'rankbix-seo' ) ];
        $next_run = wp_next_scheduled( RankBixSEO_AI_Jobs::CRON_HOOK );
        $counts   = RankBixSEO_AI_Jobs::status_counts();
        ?>
        <div class="rankbix-seo-card rbs-hist">
            <div class="rbs-hist-head">
                <div class="rbs-hist-filter rbs-seg" role="group" aria-label="<?php esc_attr_e( 'Filter by status', 'rankbix-seo' ); ?>">
                    <?php foreach ( $labels as $key => $label ) :
                        $n = (int) ( $counts[ '' === $key ? 'all' : $key ] ?? 0 );
                    ?>
                    <a class="rankbix-seo-btn rankbix-seo-cpt-btn<?php echo $status === $key ? ' active rankbix-seo-primary" aria-current="true' : ''; ?>" href="<?php echo esc_url( $key ? add_query_arg( 'status', $key, $base ) : $base ); ?>"<?php echo $status === $key ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?> <span class="rbs-count"><?php echo esc_html( number_format_i18n( $n ) ); ?></span></a>
                    <?php endforeach; ?>
                </div>
                <?php if ( $next_run ) : ?>
                <span class="rankbix-seo-note">
                    <?php
                    /* translators: %s: date and time */
                    echo esc_html( sprintf( __( 'Next background run: %s', 'rankbix-seo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_run ) ) );
                    ?>
                </span>
                <?php endif; ?>
            </div>

            <?php if ( ! $list['rows'] ) : ?>
                <p class="rbs-hist-empty"><?php esc_html_e( 'No AI posts yet. Generated and queued posts appear here with a full log of every step.', 'rankbix-seo' ); ?></p>
            <?php else : ?>
            <div class="rbs-hist-scroll">
            <table class="widefat striped rbs-hist-table">
                <thead><tr>
                    <th scope="col"><?php esc_html_e( 'Post', 'rankbix-seo' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Status', 'rankbix-seo' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Progress', 'rankbix-seo' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'When', 'rankbix-seo' ); ?></th>
                    <th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'rankbix-seo' ); ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $list['rows'] as $row ) :
                    $steps   = json_decode( (string) $row['steps'], true ) ?: [ 'plan' ];
                    $total   = count( $steps );
                    $done    = 'done' === $row['status'] ? $total : min( (int) $row['step_index'], $total );
                    // Show the moment that matters for each status, not when the job was added:
                    // a queue added on Monday may write its posts on Tuesday, Wednesday and so on.
                    $when_map = [
                        'queued'    => [ 'scheduled_at', __( 'Scheduled', 'rankbix-seo' ) ],
                        'running'   => [ 'started_at',   __( 'Started', 'rankbix-seo' ) ],
                        'done'      => [ 'finished_at',  __( 'Written', 'rankbix-seo' ) ],
                        'failed'    => [ 'finished_at',  __( 'Stopped', 'rankbix-seo' ) ],
                        'cancelled' => [ 'finished_at',  __( 'Cancelled', 'rankbix-seo' ) ],
                    ];
                    [ $when_col, $when_label ] = $when_map[ $row['status'] ] ?? [ 'created_at', '' ];
                    $when_raw = ! empty( $row[ $when_col ] ) ? $row[ $when_col ] : ( $row['started_at'] ?? '' ); // older jobs have no started_at
                    $when_ts  = strtotime( ( $when_raw ?: $row['created_at'] ) . ' UTC' );
                    $edit    = (int) $row['post_id'] ? get_edit_post_link( (int) $row['post_id'] ) : '';
                ?>
                    <tr data-id="<?php echo esc_attr( $row['id'] ); ?>">
                        <td>
                            <strong><?php echo esc_html( '' !== $row['topic'] ? $row['topic'] : $row['keyword'] ); ?></strong>
                            <div class="rbs-hist-kw"><?php echo esc_html( $row['keyword'] ); ?><?php
                                $pst = (int) $row['post_id'] ? get_post_status( (int) $row['post_id'] ) : '';
                                if ( $pst && 'draft' !== $pst ) {
                                    $pso = get_post_status_object( $pst );
                                    echo ' &middot; ' . esc_html( $pso ? $pso->label : $pst );
                                    if ( 'future' === $pst ) echo ' ' . esc_html( get_the_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $row['post_id'] ) );
                                }
                            ?></div>
                            <?php if ( 'failed' === $row['status'] && $row['error'] ) : ?><div class="rbs-hist-err"><?php echo esc_html( $row['error'] ); ?></div><?php endif; ?>
                        </td>
                        <?php $skipped = (int) ( $row['skipped'] ?? 0 ); $partial = 'done' === $row['status'] && $skipped; ?>
                        <td><span class="rbs-job-status is-<?php echo esc_attr( $partial ? 'partial' : $row['status'] ); ?>"><?php echo esc_html( $partial ? __( 'Done with warnings', 'rankbix-seo' ) : ( $labels[ $row['status'] ] ?? $row['status'] ) ); ?></span></td>
                        <td class="rbs-hist-progress">
                            <?php echo esc_html( $total > 1 || 'done' === $row['status'] ? max( 0, $done - $skipped ) . ' / ' . $total : '–' ); ?>
                            <?php if ( $skipped ) : ?><span class="rbs-hist-skipped"><?php
                                /* translators: %d: number of skipped steps */
                                echo esc_html( sprintf( _n( '%d skipped', '%d skipped', $skipped, 'rankbix-seo' ), $skipped ) );
                            ?></span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ( '' !== $when_label ) : ?><span class="rbs-hist-when-label"><?php echo esc_html( $when_label ); ?></span><br><?php endif; ?>
                            <?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $when_ts ) ); ?>
                        </td>
                        <td class="rbs-hist-actions">
                            <div class="rbs-act-group">
                            <?php
                            do_action( 'rankbix_seo_ai_history_row_actions', $row );
                            // Only a post that is still a draft is called a draft; once approved, scheduled or published it is the post.
                            // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- action() escapes every part it outputs
                            if ( $edit ) echo self::action( 'edit', in_array( $pst, [ 'draft', 'auto-draft' ], true ) ? __( 'Edit draft', 'rankbix-seo' ) : __( 'Edit post', 'rankbix-seo' ), 'edit', '', $edit );
                            echo self::action( 'log', __( 'Log', 'rankbix-seo' ), 'log' );
                            if ( in_array( $row['status'], [ 'failed', 'cancelled' ], true ) ) echo self::action( 'retry', __( 'Retry', 'rankbix-seo' ), 'retry' );
                            if ( in_array( $row['status'], [ 'queued', 'running' ], true ) ) echo self::action( 'cancel', __( 'Cancel', 'rankbix-seo' ), 'cancel', 'danger' );
                            else echo self::action( 'delete', __( 'Delete', 'rankbix-seo' ), 'delete', 'danger' );
                            // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
                            ?>
                            </div>
                        </td>
                    </tr>
                    <tr class="rbs-hist-logrow" hidden><td colspan="5"><ul class="rbs-gen-log"></ul></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php
            self::pager( (int) ceil( $list['total'] / self::PER_PAGE ), $page, count( $list['rows'] ), (int) $list['total'], $status ? add_query_arg( 'status', $status, $base ) : $base );
            endif;
            ?>
        </div>
        <?php
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
}
