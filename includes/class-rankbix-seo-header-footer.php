<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_HeaderFooter {

    const OPT_HEAD   = 'rankbix_seo_hf_head';
    const OPT_BODY   = 'rankbix_seo_hf_body';
    const OPT_FOOTER = 'rankbix_seo_hf_footer';

    public function __construct() {
        add_action( 'admin_enqueue_scripts',       [ $this, 'enqueue_editor' ] );
        add_action( 'wp_head',                     [ $this, 'output_head' ],   1 );
        add_action( 'wp_body_open',                [ $this, 'output_body' ],   1 );
        add_action( 'wp_footer',                   [ $this, 'output_footer' ], 99 );
        add_action( 'wp_ajax_rankbix_seo_save_hf', [ $this, 'ajax_save' ] );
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

                // Check once after linting runs on initial content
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
                        action: "rankbix_seo_save_hf",
                        nonce:  rbsHF.nonce,
                        head:   b64(document.getElementById("rbs-hf-head").value),
                        body:   b64(document.getElementById("rbs-hf-body").value),
                        footer: b64(document.getElementById("rbs-hf-footer").value),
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
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $fields = [
            self::OPT_HEAD   => wp_unslash( $_POST['head']   ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            self::OPT_BODY   => wp_unslash( $_POST['body']   ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            self::OPT_FOOTER => wp_unslash( $_POST['footer'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        ];
        foreach ( $fields as $opt => $b64 ) {
            $decoded = base64_decode( $b64, true );
            $code    = ( false !== $decoded ) ? $decoded : $b64;
            update_option( $opt, $this->sanitize_code( $code ), false ); // false = no autoload
        }
        wp_send_json_success();
    }

    public function sanitize_code( string $code ): string {
        $code = preg_replace( '/<\?(?:php|=)?\b.*?\?>/is', '', $code ) ?? $code;
        $code = str_replace( [ '<?', '?>' ], '', $code );
        return $code;
    }

    public function output_head(): void {
        $code = (string) get_option( self::OPT_HEAD, '' );
        if ( '' !== $code ) {
            echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }

    public function output_body(): void {
        $code = (string) get_option( self::OPT_BODY, '' );
        if ( '' !== $code ) {
            echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }

    public function output_footer(): void {
        $code = (string) get_option( self::OPT_FOOTER, '' );
        if ( '' !== $code ) {
            echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }

    public static function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;

        RankBixSEO_Admin::header( 'rankbix-seo-header-footer', __( 'Header & Footer', 'rankbix-seo' ), __( 'Inject scripts, styles, and tracking codes into the head, body, or footer of every page.', 'rankbix-seo' ) );

        $sections = [
            [
                'id'    => 'rbs-hf-head',
                'label' => __( 'Scripts in Header', 'rankbix-seo' ),
                'desc'  => __( 'Printed inside the <code>&lt;head&gt;</code> tag on every page.', 'rankbix-seo' ),
                'value' => (string) get_option( self::OPT_HEAD, '' ),
            ],
            [
                'id'    => 'rbs-hf-body',
                'label' => __( 'Scripts in Body', 'rankbix-seo' ),
                'desc'  => __( 'Printed immediately after the opening <code>&lt;body&gt;</code> tag. Requires a theme that calls <code>wp_body_open()</code>.', 'rankbix-seo' ),
                'value' => (string) get_option( self::OPT_BODY, '' ),
            ],
            [
                'id'    => 'rbs-hf-footer',
                'label' => __( 'Scripts in Footer', 'rankbix-seo' ),
                'desc'  => __( 'Printed before the closing <code>&lt;/body&gt;</code> tag on every page.', 'rankbix-seo' ),
                'value' => (string) get_option( self::OPT_FOOTER, '' ),
            ],
        ];
        ?>
        <form id="rbs-hf-form">
            <?php foreach ( $sections as $section ) : ?>
            <div class="rankbix-seo-card" style="margin-bottom:16px">
                <div class="rankbix-seo-tools-header" style="margin-bottom:10px">
                    <h3><?php echo esc_html( $section['label'] ); ?></h3>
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
                <button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save', 'rankbix-seo' ); ?></button>
                <span id="rbs-hf-msg" style="display:none;margin-left:10px;font-weight:500"></span>
                <span id="rbs-hf-lint-err" style="display:none;margin-left:10px;color:#c0392b;font-weight:500"><?php esc_html_e( 'Fix syntax errors before saving.', 'rankbix-seo' ); ?></span>
            </div>
        </form>
        <?php
        RankBixSEO_Admin::footer();
    }
}
