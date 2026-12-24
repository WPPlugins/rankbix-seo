<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_HeaderFooter {

    const OPT_HEAD   = 'rankbix_seo_hf_head';
    const OPT_BODY   = 'rankbix_seo_hf_body';
    const OPT_FOOTER = 'rankbix_seo_hf_footer';

    const OPT_HEAD_COND   = 'rankbix_seo_hf_head_cond';
    const OPT_BODY_COND   = 'rankbix_seo_hf_body_cond';
    const OPT_FOOTER_COND = 'rankbix_seo_hf_footer_cond';

    private static array $conditions = [];

    public function __construct() {
        add_action( 'admin_enqueue_scripts',       [ $this, 'enqueue_editor' ] );
        add_action( 'wp_head',                     [ $this, 'output_head' ],   1 );
        add_action( 'wp_body_open',                [ $this, 'output_body' ],   1 );
        add_action( 'wp_footer',                   [ $this, 'output_footer' ], 99 );
        add_action( 'wp_ajax_rankbix_seo_save_hf', [ $this, 'ajax_save' ] );
    }

    /**
     * Code saved here runs on every page for every visitor, so only users who may post raw HTML and
     * JavaScript can edit it. On multisite only super admins have unfiltered_html, and
     * DISALLOW_UNFILTERED_HTML removes it from everyone.
     */
    public static function can_edit(): bool {
        return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
    }

    private static function condition_labels(): array {
        return [
            'all'      => __( 'All pages', 'rankbix-seo' ),
            'homepage' => __( 'Homepage only', 'rankbix-seo' ),
            'singular' => __( 'All singular pages (posts, pages, CPTs)', 'rankbix-seo' ),
            'posts'    => __( 'Blog posts only', 'rankbix-seo' ),
            'pages'    => __( 'Pages only', 'rankbix-seo' ),
        ];
    }

    private function passes_condition( string $cond ): bool {
        if ( is_singular() && '1' === get_post_meta( get_queried_object_id(), '_rankbix_seo_hf_disable', true ) ) {
            return false;
        }
        switch ( $cond ) {
            case 'homepage': return is_front_page();
            case 'singular': return is_singular();
            case 'posts':    return is_singular( 'post' );
            case 'pages':    return is_page();
            default:         return true;
        }
    }

    public function enqueue_editor( string $hook ): void {
        if ( 'rank-bix-seo_page_rankbix-seo-header-footer' !== $hook ) return;

        $settings = wp_enqueue_code_editor( [ 'type' => 'text/html' ] );
        if ( false === $settings ) return;

        $config = wp_json_encode( [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'rankbix_seo_hf_save' ),
        ] );
        $editor_settings = wp_json_encode( $settings );

        wp_add_inline_script( 'code-editor', sprintf(
            'var rbsHF = %s;
            jQuery(function($){
                var editors = {};
                var lintTimer;

                function hasLintErrors() {
                    return Object.keys(editors).some(function(id) {
                        var cm = editors[id] && editors[id].codemirror;
                        if (!cm) return false;
                        var lint = cm.state && cm.state.lint;
                        return lint && lint.marked && lint.marked.length > 0;
                    });
                }

                function updateSaveBtn() {
                    var errors = hasLintErrors();
                    $("#rbs-hf-form [type=submit]").prop("disabled", errors);
                    $("#rbs-hf-lint-err").toggle(errors);
                }

                ["rbs-hf-head","rbs-hf-body","rbs-hf-footer"].forEach(function(id){
                    var el = document.getElementById(id);
                    if (!el) return;
                    editors[id] = wp.codeEditor.initialize(el, %s);
                    var cm = editors[id] && editors[id].codemirror;
                    if (cm) {
                        cm.on("change", function() {
                            clearTimeout(lintTimer);
                            lintTimer = setTimeout(updateSaveBtn, 800);
                        });
                    }
                });

                setTimeout(updateSaveBtn, 1000);

                function b64(s){
                    try { return btoa(unescape(encodeURIComponent(s))); } catch(e) { return btoa(s); }
                }

                $("#rbs-hf-form").on("submit", function(e){
                    e.preventDefault();
                    if (hasLintErrors()) return;
                    var $btn = $(this).find("[type=submit]");
                    $btn.prop("disabled", true).text("Saving…");
                    Object.keys(editors).forEach(function(id){
                        var cm = editors[id] && editors[id].codemirror;
                        if (cm) document.getElementById(id).value = cm.getValue();
                    });
                    $.post(rbsHF.ajaxUrl, {
                        action:       "rankbix_seo_save_hf",
                        nonce:        rbsHF.nonce,
                        head:         b64(document.getElementById("rbs-hf-head").value),
                        body:         b64(document.getElementById("rbs-hf-body").value),
                        footer:       b64(document.getElementById("rbs-hf-footer").value),
                        head_cond:   $("#rbs-hf-head-cond").val(),
                        body_cond:   $("#rbs-hf-body-cond").val(),
                        footer_cond: $("#rbs-hf-footer-cond").val(),
                    }, function(res){
                        $btn.prop("disabled", false).text("Save");
                        var $m = $("#rbs-hf-msg");
                        if (res && res.success) {
                            $m.text("Saved.").css("color","#27ae60").show();
                        } else {
                            $m.text("Save failed.").css("color","#c0392b").show();
                        }
                        setTimeout(function(){ $m.fadeOut(); }, 3000);
                        updateSaveBtn();
                    }).fail(function(){
                        $btn.prop("disabled", false).text("Save");
                        $("#rbs-hf-msg").text("Save failed.").css("color","#c0392b").show();
                        updateSaveBtn();
                    });
                });
            });',
            $config,
            $editor_settings
        ) );
    }

    public function ajax_save(): void {
        check_ajax_referer( 'rankbix_seo_hf_save', 'nonce' );
        if ( ! self::can_edit() ) {
            wp_send_json_error( __( 'Your account is not allowed to add scripts to the site (the unfiltered_html capability).', 'rankbix-seo' ), 403 );
            return;
        }

        $valid_conds = array_keys( self::condition_labels() );

        $fields = [
            self::OPT_HEAD   => wp_unslash( $_POST['head']   ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            self::OPT_BODY   => wp_unslash( $_POST['body']   ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            self::OPT_FOOTER => wp_unslash( $_POST['footer'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        ];
        foreach ( $fields as $opt => $b64 ) {
            $decoded = base64_decode( $b64, true );
            $code    = ( false !== $decoded ) ? $decoded : $b64;
            // Autoloaded: these are read on every front-end page.
            update_option( $opt, $this->sanitize_code( $code ), true );
        }

        $cond_fields = [
            self::OPT_HEAD_COND   => sanitize_key( wp_unslash( $_POST['head_cond']   ?? 'all' ) ),
            self::OPT_BODY_COND   => sanitize_key( wp_unslash( $_POST['body_cond']   ?? 'all' ) ),
            self::OPT_FOOTER_COND => sanitize_key( wp_unslash( $_POST['footer_cond'] ?? 'all' ) ),
        ];
        foreach ( $cond_fields as $opt => $val ) {
            $safe = in_array( $val, $valid_conds, true ) ? $val : 'all';
            update_option( $opt, $safe, true ); // read on every page view, like the code fields above
        }

        wp_send_json_success();
    }

    public function sanitize_code( string $code ): string {
        $code = preg_replace( '/<\?(?:php\b|=)?.*?\?>/is', '', $code ) ?? $code; // PHP blocks, including the short echo form
        $code = str_replace( [ '<?', '?>' ], '', $code );
        return $code;
    }

    public function output_head(): void {
        $cond = (string) get_option( self::OPT_HEAD_COND, 'all' );
        if ( ! $this->passes_condition( $cond ) ) return;
        $code = (string) get_option( self::OPT_HEAD, '' );
        if ( '' !== $code ) {
            if ( rankbix_seo_module( 'cookiebar', false ) ) $code = RankBixSEO_CookieBar::block_scripts( $code, (string) apply_filters( 'rankbix_seo_hf_consent_category', 'analytics', 'head' ) );
            echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }

    public function output_body(): void {
        $cond = (string) get_option( self::OPT_BODY_COND, 'all' );
        if ( ! $this->passes_condition( $cond ) ) return;
        $code = (string) get_option( self::OPT_BODY, '' );
        if ( '' !== $code ) {
            if ( rankbix_seo_module( 'cookiebar', false ) ) $code = RankBixSEO_CookieBar::block_scripts( $code, (string) apply_filters( 'rankbix_seo_hf_consent_category', 'analytics', 'body' ) );
            echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }

    public function output_footer(): void {
        // Themes without wp_body_open() never print the "after <body>" code: it goes here instead of being lost.
        if ( ! did_action( 'wp_body_open' ) ) $this->output_body();
        $cond = (string) get_option( self::OPT_FOOTER_COND, 'all' );
        if ( ! $this->passes_condition( $cond ) ) return;
        $code = (string) get_option( self::OPT_FOOTER, '' );
        if ( '' !== $code ) {
            if ( rankbix_seo_module( 'cookiebar', false ) ) $code = RankBixSEO_CookieBar::block_scripts( $code, (string) apply_filters( 'rankbix_seo_hf_consent_category', 'analytics', 'footer' ) );
            echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }

    public static function render_page(): void {
        if ( ! self::can_edit() ) {
            wp_die( esc_html__( 'Your account is not allowed to add scripts to the site. Ask a user with the unfiltered_html capability (on multisite, a network admin).', 'rankbix-seo' ), 403 );
        }

        RankBixSEO_Admin::header( 'rankbix-seo-header-footer', __( 'Header & Footer', 'rankbix-seo' ), __( 'Inject scripts, styles, and tracking codes into the head, body, or footer of every page.', 'rankbix-seo' ) );

        $cond_labels = self::condition_labels();

        $sections = [
            [
                'id'        => 'rbs-hf-head',
                'cond_id'   => 'rbs-hf-head-cond',
                'cond_val'  => (string) get_option( self::OPT_HEAD_COND, 'all' ),
                'label'     => __( 'Scripts in Header', 'rankbix-seo' ),
                'desc'      => __( 'Printed inside the <code>&lt;head&gt;</code> tag.', 'rankbix-seo' ),
                'value'     => (string) get_option( self::OPT_HEAD, '' ),
            ],
            [
                'id'        => 'rbs-hf-body',
                'cond_id'   => 'rbs-hf-body-cond',
                'cond_val'  => (string) get_option( self::OPT_BODY_COND, 'all' ),
                'label'     => __( 'Scripts in Body', 'rankbix-seo' ),
                'desc'      => __( 'Printed immediately after the opening <code>&lt;body&gt;</code> tag. Requires a theme that calls <code>wp_body_open()</code>.', 'rankbix-seo' ),
                'value'     => (string) get_option( self::OPT_BODY, '' ),
            ],
            [
                'id'        => 'rbs-hf-footer',
                'cond_id'   => 'rbs-hf-footer-cond',
                'cond_val'  => (string) get_option( self::OPT_FOOTER_COND, 'all' ),
                'label'     => __( 'Scripts in Footer', 'rankbix-seo' ),
                'desc'      => __( 'Printed before the closing <code>&lt;/body&gt;</code> tag.', 'rankbix-seo' ),
                'value'     => (string) get_option( self::OPT_FOOTER, '' ),
            ],
        ];
        ?>
        <form id="rbs-hf-form">
            <?php if ( rankbix_seo_module( 'cookiebar', false ) ) : // scripts here are held until consent (output_*() above) ?>
            <div class="rankbix-seo-tip rbs-hf-consent-tip" style="margin:0 0 16px">
                <strong><?php esc_html_e( 'The Cookie Bar is on, so scripts here wait until a visitor accepts cookies.', 'rankbix-seo' ); ?></strong>
                <?php esc_html_e( 'That is right for tracking codes. A script that must always run, such as one that only changes the page layout, needs this opening tag:', 'rankbix-seo' ); ?>
                <code>&lt;script data-rbx-consent="necessary"&gt;</code>.
                <?php esc_html_e( 'For advertising tags use', 'rankbix-seo' ); ?> <code>data-rbx-consent="marketing"</code>.
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=rankbix-seo-cookie-bar' ) ); ?>"><?php esc_html_e( 'Cookie Bar settings', 'rankbix-seo' ); ?></a>
            </div>
            <?php endif; ?>
            <?php foreach ( $sections as $section ) : ?>
            <div class="rankbix-seo-card" style="margin-bottom:16px">
                <div class="rankbix-seo-tools-header" style="margin-bottom:10px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px">
                    <h3 style="margin:0"><?php echo esc_html( $section['label'] ); ?></h3>
                    <label style="display:flex;align-items:center;gap:6px;font-size:13px;font-weight:500">
                        <?php esc_html_e( 'Apply to:', 'rankbix-seo' ); ?>
                        <select id="<?php echo esc_attr( $section['cond_id'] ); ?>" style="font-size:13px">
                            <?php foreach ( $cond_labels as $val => $label ) : ?>
                            <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $section['cond_val'], $val ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <p class="rankbix-seo-note" style="margin-bottom:10px"><?php echo wp_kses( $section['desc'], [ 'code' => [] ] ); ?></p>
                <textarea
                    id="<?php echo esc_attr( $section['id'] ); ?>"
                    rows="8"
                    style="width:100%;font-family:monospace;font-size:13px;resize:vertical"
                    spellcheck="false"><?php echo esc_textarea( $section['value'] ); ?></textarea>
            </div>
            <?php endforeach; ?>

            <p class="rankbix-seo-note" style="margin-bottom:16px">
                <?php esc_html_e( 'Only HTML is accepted. PHP is not executed. Use ', 'rankbix-seo' ); ?>
                <code>&lt;script&gt;</code>, <code>&lt;style&gt;</code>, <code>&lt;link&gt;</code>, <code>&lt;meta&gt;</code>, <code>&lt;noscript&gt;</code>.
            </p>

            <div class="rbs-settings-save-bar">
                <button type="submit" class="rankbix-seo-btn rankbix-seo-primary"><?php esc_html_e( 'Save', 'rankbix-seo' ); ?></button>
                <span id="rbs-hf-msg" style="display:none;margin-left:10px;font-weight:500"></span>
                <span id="rbs-hf-lint-err" style="display:none;margin-left:10px;color:#c0392b;font-weight:500"><?php esc_html_e( 'Fix syntax errors before saving.', 'rankbix-seo' ); ?></span>
            </div>
        </form>
        <?php
        RankBixSEO_Admin::footer();
    }
}
