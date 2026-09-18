<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_CookieBar {

    const OPTION      = 'rankbix_seo_cookiebar'; // single array option — all settings live here
    const COOKIE_NAME = 'rankbix_seo_consent';

    private static function defaults(): array {
        return [
            'position'   => 'bottom',
            'message'    => __( 'We use cookies to analyse site traffic and improve your experience. By clicking Accept, you consent to our use of analytics cookies.', 'rankbix-seo' ),
            'accept'     => __( 'Accept All', 'rankbix-seo' ),
            'reject'     => __( 'Reject All', 'rankbix-seo' ),
            'gcm'        => 0,
            'matomo'     => 0,
            'bg'         => '#1c1c2e',
            'text_color' => '#ffffff',
            'btn_bg'     => '#4f46e5',
            'btn_text'   => '#ffffff',
            'days'       => 365,
        ];
    }

    public static function get_settings(): array {
        return wp_parse_args( (array) get_option( self::OPTION, [] ), self::defaults() );
    }

    public function __construct() {
        add_action( 'wp_head',                             [ $this, 'output_gcm_defaults' ], 1 );
        add_action( 'wp_footer',                           [ $this, 'output_banner' ], 100 );
        add_action( 'wp_ajax_rankbix_seo_save_cookiebar', [ $this, 'ajax_save' ] );
    }

    /**
     * Inject Google Consent Mode v2 defaults in <head> before any tracking scripts load.
     * All consent types start as denied; the cookie bar JS grants them on accept.
     */
    public function output_gcm_defaults(): void {
        $s = self::get_settings();
        if ( ! $s['gcm'] ) return;
        echo "<script>\nwindow.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}\ngtag('consent','default',{'analytics_storage':'denied','ad_storage':'denied','ad_user_data':'denied','ad_personalization':'denied','wait_for_update':500});\ngtag('set','ads_data_redaction',true);\n</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Transform <script> tags in Header & Footer injector output so the browser
     * won't execute them until consent is granted. Called by RankBixSEO_HeaderFooter.
     */
    public static function block_scripts( string $code ): string {
        return preg_replace_callback(
            '/<script(\b[^>]*)>/i',
            static function ( array $m ): string {
                $attrs = preg_replace( '/\s*type\s*=\s*(["\'])[^"\']*\1/i', '', $m[1] ?? '' );
                return '<script' . $attrs . ' type="text/plain" data-rbx-consent="analytics">';
            },
            $code
        ) ?? $code;
    }

    public function output_banner(): void {
        $s = self::get_settings();

        $position = 'top' === $s['position'] ? 'top' : 'bottom';
        $bg       = sanitize_hex_color( $s['bg'] )        ?: '#1c1c2e';
        $text_c   = sanitize_hex_color( $s['text_color'] ) ?: '#ffffff';
        $btn_bg   = sanitize_hex_color( $s['btn_bg'] )    ?: '#4f46e5';
        $btn_text = sanitize_hex_color( $s['btn_text'] )  ?: '#ffffff';
        $days     = max( 1, (int) $s['days'] );
        $gcm      = (bool) $s['gcm'];
        $matomo   = (bool) $s['matomo'];

        // Pro can add extra categories (e.g. marketing, functional) via this filter.
        $extra_cats   = (array) apply_filters( 'rankbix_seo_cookie_extra_categories', [] );
        $has_prefs    = ! empty( $extra_cats );
        $manage_label = $has_prefs ? esc_html( apply_filters( 'rankbix_seo_cookie_manage_label', __( 'Manage Preferences', 'rankbix-seo' ) ) ) : '';

        $pos_css = 'top' === $position
            ? 'top:0;bottom:auto;border-bottom:1px solid rgba(255,255,255,.1);'
            : 'bottom:0;top:auto;border-top:1px solid rgba(255,255,255,.1);';

        $config = wp_json_encode( [
            'cookieName' => self::COOKIE_NAME,
            'days'       => $days,
            'gcm'        => $gcm,
            'matomo'     => $matomo,
            'categories' => array_merge( [ 'analytics' ], array_column( $extra_cats, 'id' ) ),
        ] );
        ?>
<style id="rbx-cb-style">
#rbx-cookie-bar{position:fixed;left:0;right:0;<?php echo $pos_css; // phpcs:ignore ?>z-index:99999;background:<?php echo $bg; // phpcs:ignore ?>;color:<?php echo $text_c; // phpcs:ignore ?>;padding:16px 24px;display:flex;align-items:center;flex-wrap:wrap;gap:14px;font:14px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;box-shadow:0 4px 24px rgba(0,0,0,.3);}
#rbx-cookie-bar p{margin:0;flex:1 1 280px;}
.rbx-cb-btns{display:flex;gap:8px;flex-wrap:wrap;align-items:center;}
.rbx-cb-btns button{padding:8px 20px;border:2px solid transparent;border-radius:5px;cursor:pointer;font:600 13px/1 inherit;transition:opacity .15s,transform .1s;white-space:nowrap;}
.rbx-cb-btns button:hover{opacity:.88;transform:translateY(-1px);}
.rbx-cb-btns button:focus-visible{outline:2px solid <?php echo $btn_bg; // phpcs:ignore ?>;outline-offset:2px;}
#rbx-cb-accept{background:<?php echo $btn_bg; // phpcs:ignore ?>;color:<?php echo $btn_text; // phpcs:ignore ?>;border-color:<?php echo $btn_bg; // phpcs:ignore ?>;}
#rbx-cb-reject{background:transparent;color:<?php echo $text_c; // phpcs:ignore ?>;border-color:currentColor;opacity:.8;}
#rbx-cb-manage{background:transparent;color:<?php echo $text_c; // phpcs:ignore ?>;border-color:transparent;text-decoration:underline;padding:8px 12px;opacity:.7;}
</style>
<div id="rbx-cookie-bar" role="dialog" aria-label="<?php esc_attr_e( 'Cookie consent', 'rankbix-seo' ); ?>" style="display:none;">
    <p><?php echo esc_html( $s['message'] ); ?></p>
    <div class="rbx-cb-btns">
        <?php if ( $has_prefs ) : ?>
        <button id="rbx-cb-manage" type="button"><?php echo $manage_label; // phpcs:ignore ?></button>
        <?php endif; ?>
        <button id="rbx-cb-reject" type="button"><?php echo esc_html( $s['reject'] ); ?></button>
        <button id="rbx-cb-accept" type="button"><?php echo esc_html( $s['accept'] ); ?></button>
    </div>
</div>
<?php do_action( 'rankbix_seo_cookie_bar_after_banner', $extra_cats ); ?>
<script>
(function(){
    var C=<?php echo $config; // phpcs:ignore ?>;
    var bar=document.getElementById('rbx-cookie-bar');
    if(!bar)return;

    function getCookie(n){var m=document.cookie.match('(^|;)\\s*'+n+'\\s*=\\s*([^;]+)');return m?decodeURIComponent(m[2]):null;}
    function setCookie(n,v,d){var e=new Date;e.setTime(e.getTime()+d*864e5);document.cookie=n+'='+encodeURIComponent(v)+';expires='+e.toUTCString()+';path=/;SameSite=Lax';}

    function unblockScripts(cat){
        document.querySelectorAll('script[type="text/plain"][data-rbx-consent="'+cat+'"]').forEach(function(s){
            var n=document.createElement('script');
            Array.from(s.attributes).forEach(function(a){n.setAttribute(a.name,a.value);});
            n.type='text/javascript';n.removeAttribute('data-rbx-consent');
            if(!n.src)n.textContent=s.textContent;
            s.parentNode.replaceChild(n,s);
        });
    }

    function gcmUpdate(granted){
        if(!C.gcm||typeof gtag==='undefined')return;
        var s=granted?'granted':'denied';
        gtag('consent','update',{'analytics_storage':s,'ad_storage':s,'ad_user_data':s,'ad_personalization':s});
    }

    function applyConsent(cats){
        var accepted=cats&&cats.length>0;
        gcmUpdate(accepted);
        if(C.matomo&&window._paq){
            if(accepted)window._paq.push(['setConsentGiven']);
            else window._paq.push(['forgetConsentGiven']);
        }
        if(accepted)(cats||C.categories).forEach(function(c){unblockScripts(c);});
    }

    function save(cats){
        setCookie(C.cookieName,JSON.stringify(cats),C.days);
        applyConsent(cats);
        bar.style.display='none';
    }

    var stored=getCookie(C.cookieName);
    if(stored!==null){
        try{var cats=JSON.parse(stored);if(cats&&cats.length)applyConsent(cats);}catch(e){}
        return;
    }

    if(C.matomo&&window._paq)window._paq.push(['requireConsent']);
    bar.style.display='';

    document.getElementById('rbx-cb-accept').onclick=function(){save(C.categories);};
    document.getElementById('rbx-cb-reject').onclick=function(){save([]);};
    <?php if ( $has_prefs ) : ?>
    document.getElementById('rbx-cb-manage').onclick=function(){document.dispatchEvent(new CustomEvent('rbxOpenPreferences',{detail:{save:save}}));};
    <?php endif; ?>

    document.addEventListener('rbxConsentAccept',function(e){save(e.detail&&e.detail.categories||C.categories);});
    document.addEventListener('rbxConsentReject',function(){save([]);});
})();
</script>
        <?php
    }

    public function ajax_save(): void {
        check_ajax_referer( 'rankbix_seo_cb_save', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above
        $raw = isset( $_POST['cbsetting'] ) && is_array( $_POST['cbsetting'] )
            ? wp_unslash( $_POST['cbsetting'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per-key below
            : [];

        $sanitizers = [
            'position'   => 'sanitize_text_field',
            'message'    => 'sanitize_textarea_field',
            'accept'     => 'sanitize_text_field',
            'reject'     => 'sanitize_text_field',
            'gcm'        => 'absint',
            'matomo'     => 'absint',
            'bg'         => 'sanitize_hex_color',
            'text_color' => 'sanitize_hex_color',
            'btn_bg'     => 'sanitize_hex_color',
            'btn_text'   => 'sanitize_hex_color',
            'days'       => 'absint',
        ];

        $saved = (array) get_option( self::OPTION, [] );
        foreach ( $sanitizers as $key => $cb ) {
            if ( array_key_exists( $key, $raw ) ) {
                $val = $cb( $raw[ $key ] );
                // Keep hex color blank/empty as a reset only if explicitly sent.
                $saved[ $key ] = $val;
            }
        }

        do_action( 'rankbix_seo_cookiebar_save', $raw, $saved );

        update_option( self::OPTION, $saved, false );
        wp_send_json_success();
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public static function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;

        RankBixSEO_Admin::header(
            'rankbix-seo-cookie-bar',
            __( 'Cookie Bar', 'rankbix-seo' ),
            __( 'Manage user consent for GDPR. Customise the cookie bar and integrate with Google Consent Mode v2 and Matomo.', 'rankbix-seo' )
        );

        $s = self::get_settings();
        ?>
        <div class="rankbix-seo-card">
            <h3><?php esc_html_e( 'Cookie Bar Settings', 'rankbix-seo' ); ?></h3>
            <table class="form-table rankbix-seo-form-table" role="presentation">
                <tr>
                    <th><label><?php esc_html_e( 'Bar position', 'rankbix-seo' ); ?></label></th>
                    <td>
                        <label class="rankbix-seo-radio-label">
                            <input type="radio" name="cbsetting[position]" value="bottom" <?php checked( $s['position'], 'bottom' ); ?>>
                            <?php esc_html_e( 'Bottom', 'rankbix-seo' ); ?>
                        </label>
                        &nbsp;
                        <label class="rankbix-seo-radio-label">
                            <input type="radio" name="cbsetting[position]" value="top" <?php checked( $s['position'], 'top' ); ?>>
                            <?php esc_html_e( 'Top', 'rankbix-seo' ); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th><label for="rbx-cb-message"><?php esc_html_e( 'Message', 'rankbix-seo' ); ?></label></th>
                    <td><textarea id="rbx-cb-message" name="cbsetting[message]" rows="3" class="large-text"><?php echo esc_textarea( $s['message'] ); ?></textarea></td>
                </tr>
                <tr>
                    <th><label for="rbx-cb-accept"><?php esc_html_e( 'Accept button label', 'rankbix-seo' ); ?></label></th>
                    <td><input id="rbx-cb-accept" type="text" name="cbsetting[accept]" value="<?php echo esc_attr( $s['accept'] ); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th><label for="rbx-cb-reject"><?php esc_html_e( 'Reject button label', 'rankbix-seo' ); ?></label></th>
                    <td><input id="rbx-cb-reject" type="text" name="cbsetting[reject]" value="<?php echo esc_attr( $s['reject'] ); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th><label for="rbx-cb-days"><?php esc_html_e( 'Remember consent for', 'rankbix-seo' ); ?></label></th>
                    <td>
                        <input id="rbx-cb-days" type="number" min="1" max="730" name="cbsetting[days]" value="<?php echo esc_attr( max( 1, (int) $s['days'] ) ); ?>" class="small-text">
                        <?php esc_html_e( 'days', 'rankbix-seo' ); ?>
                    </td>
                </tr>
            </table>
        </div>

        <div class="rankbix-seo-card">
            <h3><?php esc_html_e( 'Integrations', 'rankbix-seo' ); ?></h3>
            <table class="form-table rankbix-seo-form-table" role="presentation">
                <tr>
                    <th><?php esc_html_e( 'Google Consent Mode v2', 'rankbix-seo' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="cbsetting[gcm]" value="1" <?php checked( $s['gcm'] ); ?>>
                            <?php esc_html_e( 'Enable GCM v2', 'rankbix-seo' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Injects consent defaults before any GA4 script loads. Consent state updates automatically when the visitor accepts or rejects. Requires GA4 added via Header & Footer or another snippet in the page head.', 'rankbix-seo' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Matomo', 'rankbix-seo' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="cbsetting[matomo]" value="1" <?php checked( $s['matomo'] ); ?>>
                            <?php esc_html_e( 'Enable Matomo consent', 'rankbix-seo' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Calls requireConsent() before Matomo loads. Grants or forgets consent automatically when the visitor responds.', 'rankbix-seo' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Script blocking', 'rankbix-seo' ); ?></th>
                    <td>
                        <span class="rankbix-seo-badge rankbix-seo-badge--active"><?php esc_html_e( 'Active', 'rankbix-seo' ); ?></span>
                        <p class="description"><?php esc_html_e( 'Scripts added via Header & Footer are automatically blocked until the visitor consents. No extra configuration needed.', 'rankbix-seo' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="rankbix-seo-card">
            <h3><?php esc_html_e( 'Appearance', 'rankbix-seo' ); ?></h3>
            <table class="form-table rankbix-seo-form-table" role="presentation">
                <tr>
                    <th><label for="rbx-cb-bg"><?php esc_html_e( 'Bar background', 'rankbix-seo' ); ?></label></th>
                    <td><input id="rbx-cb-bg" type="color" name="cbsetting[bg]" value="<?php echo esc_attr( $s['bg'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="rbx-cb-text-color"><?php esc_html_e( 'Text color', 'rankbix-seo' ); ?></label></th>
                    <td><input id="rbx-cb-text-color" type="color" name="cbsetting[text_color]" value="<?php echo esc_attr( $s['text_color'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="rbx-cb-btn-bg"><?php esc_html_e( 'Accept button background', 'rankbix-seo' ); ?></label></th>
                    <td><input id="rbx-cb-btn-bg" type="color" name="cbsetting[btn_bg]" value="<?php echo esc_attr( $s['btn_bg'] ); ?>"></td>
                </tr>
                <tr>
                    <th><label for="rbx-cb-btn-text"><?php esc_html_e( 'Accept button text color', 'rankbix-seo' ); ?></label></th>
                    <td><input id="rbx-cb-btn-text" type="color" name="cbsetting[btn_text]" value="<?php echo esc_attr( $s['btn_text'] ); ?>"></td>
                </tr>
            </table>
        </div>

        <?php do_action( 'rankbix_seo_cookiebar_settings_cards' ); ?>

        <div class="rankbix-seo-sticky-bar">
            <button type="button" id="rbx-cb-save" class="button button-primary"><?php esc_html_e( 'Save Settings', 'rankbix-seo' ); ?></button>
            <span id="rbx-cb-saved" style="display:none;color:#46b450;font-weight:600;margin-left:10px;">&#10003; <?php esc_html_e( 'Saved', 'rankbix-seo' ); ?></span>
        </div>

        <script>
        (function(){
            var btn=document.getElementById('rbx-cb-save');
            var saved=document.getElementById('rbx-cb-saved');
            if(!btn)return;
            btn.addEventListener('click',function(){
                btn.disabled=true;
                var data={
                    action:'rankbix_seo_save_cookiebar',
                    nonce:'<?php echo esc_js( wp_create_nonce( 'rankbix_seo_cb_save' ) ); ?>'
                };
                // Collect all cbsetting[*] fields into data as cbsetting[key]=value.
                // Checkboxes send 0 when unchecked so the server always sees them.
                document.querySelectorAll('[name^="cbsetting"]').forEach(function(el){
                    var key=el.name; // e.g. cbsetting[gcm]
                    if(el.type==='checkbox')data[key]=el.checked?1:0;
                    else if(el.type==='radio'){if(el.checked)data[key]=el.value;}
                    else data[key]=el.value;
                });
                fetch('<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>',{method:'POST',body:new URLSearchParams(data)})
                    .then(function(r){return r.json();})
                    .then(function(){btn.disabled=false;saved.style.display='';setTimeout(function(){saved.style.display='none';},2500);})
                    .catch(function(){btn.disabled=false;});
            });
        })();
        </script>
        <?php
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
}
