<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_CookieBar {

    /** Keeps the consent scripts out of "delay / defer / combine JavaScript" in cache and speed plugins (WP Rocket,
     *  LiteSpeed, SiteGround, Cloudflare): a delayed Consent Mode default lets Google tags run before it. */
    const NO_OPTIMISE = ' data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" data-pagespeed-no-defer nowprocket';

    const OPTION      = 'rankbix_seo_cookiebar'; // single array option: all settings live here
    const COOKIE_NAME = 'rankbix_seo_consent';

    private static function defaults(): array {
        return [
            'position'   => 'bottom',
            'message'    => __( 'We use cookies to analyse site traffic and improve your experience. By clicking Accept, you consent to our use of analytics cookies.', 'rankbix-seo' ),
            'accept'     => __( 'Accept All', 'rankbix-seo' ),
            'reject'     => __( 'Reject All', 'rankbix-seo' ),
            'gcm'        => 1, // on by default: Google tags added anywhere (Tag Manager, Site Kit, a page builder) then wait for consent
            'matomo'     => 0,
            'bg'         => '#1c1c2e',
            'text_color' => '#ffffff',
            'btn_bg'     => '#4f46e5',
            'btn_text'   => '#ffffff',
            'days'       => 365,
            'float'      => 0,
            'float_label'=> __( 'Cookie settings', 'rankbix-seo' ),
            'handles'    => '',
        ];
    }

    /** Consent categories. Pro or a theme can add more (rankbix_seo_cookie_extra_categories). */
    private static function categories(): array {
        $extra = array_column( (array) apply_filters( 'rankbix_seo_cookie_extra_categories', [] ), 'id' );
        return array_values( array_unique( array_merge( [ 'analytics', 'marketing' ], array_map( 'sanitize_key', $extra ) ) ) );
    }

    /**
     * Script handles (from the theme or other plugins) held until consent, from the settings screen, as
     * handle => category. Each entry is "handle" (analytics) or "handle:category".
     */
    private static function held_scripts(): array {
        $out = [];
        foreach ( preg_split( '/[\s,]+/', (string) self::get_settings()['handles'] ) ?: [] as $entry ) {
            $parts  = explode( ':', $entry, 2 );
            $handle = sanitize_key( $parts[0] );
            if ( '' === $handle ) continue;
            $out[ $handle ] = isset( $parts[1] ) && '' !== sanitize_key( $parts[1] ) ? sanitize_key( $parts[1] ) : 'analytics';
        }
        /**
         * Filter the scripts held until consent, as handle => consent category.
         *
         * @param array<string,string> $scripts
         */
        return (array) apply_filters( 'rankbix_seo_cookie_held_scripts', $out );
    }

    /**
     * True when another component (Rank Bix Pro's full consent banner) draws the banner and the Consent
     * Mode defaults instead of this simple bar.
     */
    private static function replaced(): bool {
        return (bool) apply_filters( 'rankbix_seo_cookie_banner_replaced', false );
    }

    public static function get_settings(): array {
        return wp_parse_args( (array) get_option( self::OPTION, [] ), self::defaults() );
    }

    public function __construct() {
        add_action( 'wp_head',                             [ $this, 'output_gcm_defaults' ], 0 ); // before any tag, Header & Footer code included
        add_action( 'wp_footer',                           [ $this, 'output_banner' ], 100 );
        add_action( 'wp_ajax_rankbix_seo_save_cookiebar', [ $this, 'ajax_save' ] );
        add_action( 'wp_ajax_rankbix_seo_cb_google_check', [ $this, 'ajax_google_check' ] );
        add_filter( 'script_loader_tag',                   [ $this, 'hold_enqueued_script' ], 10, 2 );
        add_shortcode( 'rankbix_cookie_settings',          [ $this, 'settings_shortcode' ] );
    }

    /** Scripts listed under "Hold these scripts" load only after consent, like Header & Footer scripts. */
    public function hold_enqueued_script( string $tag, string $handle ): string {
        if ( is_admin() ) return $tag;
        $held = self::held_scripts();
        if ( ! isset( $held[ $handle ] ) ) return $tag;
        return self::block_scripts( $tag, $held[ $handle ] );
    }

    /**
     * [rankbix_cookie_settings label="Cookie settings"]: a link that opens the cookie banner again, so
     * visitors can change or withdraw consent. A plain link to #rbx-cookie-settings (for example in a
     * menu) does the same.
     */
    public function settings_shortcode( $atts ): string {
        $atts = shortcode_atts( [ 'label' => self::get_settings()['float_label'] ], $atts, 'rankbix_cookie_settings' );
        return '<a href="#rbx-cookie-settings" class="rbx-cookie-settings-link">' . esc_html( $atts['label'] ) . '</a>';
    }

    /**
     * Inject Google Consent Mode v2 defaults in <head> before any tracking scripts load.
     * All consent types start as denied; the cookie bar JS grants them on accept.
     */
    public function output_gcm_defaults(): void {
        if ( self::replaced() ) return;
        $s = self::get_settings();
        if ( ! $s['gcm'] ) return;
        echo "<script" . self::NO_OPTIMISE . ">\nwindow.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}\ngtag('consent','default',{'analytics_storage':'denied','ad_storage':'denied','ad_user_data':'denied','ad_personalization':'denied','wait_for_update':500});\ngtag('set','ads_data_redaction',true);\n</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Rewrite JavaScript <script> tags so the browser does not run them until the visitor consents.
     * Used for Header & Footer code and held script handles.
     *
     * - JSON-LD, templates and other non-JavaScript scripts are left alone.
     * - A script can choose its category: data-rbx-consent="marketing" (default "analytics"), or
     *   data-rbx-consent="necessary" to run without consent.
     * - type="module" is remembered so the script runs as a module after consent.
     */
    public static function block_scripts( string $code, string $category = 'analytics' ): string {
        return preg_replace_callback(
            '/<script(\b[^>]*)>/i',
            static function ( array $m ) use ( $category ): string {
                $attrs = $m[1] ?? '';
                $cat   = $category;
                if ( preg_match( '/\sdata-rbx-consent\s*=\s*(["\'])([a-z0-9_-]*)\1/i', $attrs, $c ) ) {
                    $cat = strtolower( $c[2] );
                    if ( in_array( $cat, [ 'necessary', 'none', '' ], true ) ) return $m[0];
                    $attrs = preg_replace( '/\s*data-rbx-consent\s*=\s*(["\'])[^"\']*\1/i', '', $attrs );
                }
                $type = '';
                if ( preg_match( '/\stype\s*=\s*(["\'])([^"\']*)\1/i', $attrs, $t ) ) {
                    $type = strtolower( trim( $t[2] ) );
                    if ( ! in_array( $type, [ '', 'text/javascript', 'application/javascript', 'module' ], true ) ) return $m[0];
                    $attrs = preg_replace( '/\s*type\s*=\s*(["\'])[^"\']*\1/i', '', $attrs );
                }
                $keep = 'module' === $type ? ' data-rbx-type="module"' : '';
                return '<script' . $attrs . ' type="text/plain" data-rbx-consent="' . esc_attr( $cat ) . '"' . $keep . '>';
            },
            $code
        ) ?? $code;
    }

    public function output_banner(): void {
        if ( self::replaced() ) return;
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
            'categories' => self::categories(),
            'float'      => (bool) $s['float'],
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
#rbx-cb-float{position:fixed;left:16px;bottom:16px;z-index:99998;background:<?php echo $bg; // phpcs:ignore ?>;color:<?php echo $text_c; // phpcs:ignore ?>;border:0;border-radius:999px;padding:8px 14px;font:600 12px/1 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;cursor:pointer;box-shadow:0 2px 10px rgba(0,0,0,.25);opacity:.85;}
#rbx-cb-float:hover,#rbx-cb-float:focus-visible{opacity:1;}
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
<?php if ( $s['float'] ) : ?>
<button id="rbx-cb-float" type="button" style="display:none;"><?php echo esc_html( $s['float_label'] ); ?></button>
<?php endif; ?>
<?php do_action( 'rankbix_seo_cookie_bar_after_banner', $extra_cats ); ?>
<script<?php echo self::NO_OPTIMISE; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attributes ?>>
(function(){
    var C=<?php echo $config; // phpcs:ignore ?>;
    var bar=document.getElementById('rbx-cookie-bar');
    if(!bar)return;
    var floatBtn=document.getElementById('rbx-cb-float');

    function getCookie(n){var m=document.cookie.match('(^|;)\\s*'+n+'\\s*=\\s*([^;]+)');return m?decodeURIComponent(m[2]):null;}
    function setCookie(n,v,d){var e=new Date;e.setTime(e.getTime()+d*864e5);document.cookie=n+'='+encodeURIComponent(v)+';expires='+e.toUTCString()+';path=/;SameSite=Lax'+(location.protocol==='https:'?';Secure':'');}
    function stored(){var v=getCookie(C.cookieName);if(v===null)return null;try{var c=JSON.parse(v);return Array.isArray(c)?c:[];}catch(e){return [];}}

    /* Run held scripts in page order. A script with src is loaded before the next one starts, so
       scripts that depend on each other keep working. */
    function unblockScripts(cats){
        var list=Array.prototype.filter.call(document.querySelectorAll('script[type="text/plain"][data-rbx-consent]'),function(s){return cats.indexOf(s.getAttribute('data-rbx-consent'))!==-1;});
        (function next(i){
            if(i>=list.length)return;
            var s=list[i],n=document.createElement('script');
            Array.prototype.forEach.call(s.attributes,function(a){if(a.name!=='type'&&a.name!=='data-rbx-consent'&&a.name!=='data-rbx-type')n.setAttribute(a.name,a.value);});
            n.type=s.getAttribute('data-rbx-type')||'text/javascript';
            if(n.src){n.async=false;n.onload=n.onerror=function(){next(i+1);};}else{n.textContent=s.textContent;}
            s.parentNode.replaceChild(n,s);
            if(!n.src)next(i+1);
        })(0);
    }

    /* Cookies that analytics and ad scripts usually set: removed when consent is withdrawn. */
    function clearTrackingCookies(){
        var host=location.hostname.split('.'),domains=[''];
        for(var i=0;i<host.length-1;i++)domains.push('.'+host.slice(i).join('.'));
        document.cookie.split(';').forEach(function(c){
            var name=c.split('=')[0].trim();
            if(!/^(_ga|_gid|_gat|_gcl|_fbp|_fbc|_pk_|_hj|_clck|_clsk|_uet|mp_)/.test(name))return;
            domains.forEach(function(d){document.cookie=name+'=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/'+(d?';domain='+d:'');});
        });
    }

    function gcmUpdate(granted){
        if(!C.gcm||typeof gtag==='undefined')return;
        var s=granted?'granted':'denied';
        gtag('consent','update',{'analytics_storage':s,'ad_storage':s,'ad_user_data':s,'ad_personalization':s});
    }

    function applyConsent(cats){
        var accepted=cats.length>0;
        gcmUpdate(accepted);
        if(C.matomo&&window._paq){
            if(accepted)window._paq.push(['setConsentGiven']);
            else window._paq.push(['forgetConsentGiven']);
        }
        if(accepted)unblockScripts(cats);
    }

    function showFloat(on){if(floatBtn)floatBtn.style.display=on&&C.float?'':'none';}
    function open(){bar.style.display='';showFloat(false);var a=document.getElementById('rbx-cb-accept');if(a)a.focus();}

    function save(cats){
        cats=Array.isArray(cats)?cats:[];
        var before=stored()||[];
        setCookie(C.cookieName,JSON.stringify(cats),C.days);
        bar.style.display='none';
        showFloat(true);
        var withdrawn=before.some(function(c){return cats.indexOf(c)===-1;});
        if(withdrawn){
            // Scripts that already ran cannot be stopped: clear their cookies and reload without them.
            gcmUpdate(false);
            if(C.matomo&&window._paq)window._paq.push(['forgetConsentGiven']);
            clearTrackingCookies();
            location.reload();
            return;
        }
        applyConsent(cats);
    }

    document.getElementById('rbx-cb-accept').onclick=function(){save(C.categories);};
    document.getElementById('rbx-cb-reject').onclick=function(){save([]);};
    <?php if ( $has_prefs ) : ?>
    document.getElementById('rbx-cb-manage').onclick=function(){document.dispatchEvent(new CustomEvent('rbxOpenPreferences',{detail:{save:save}}));};
    <?php endif; ?>
    if(floatBtn)floatBtn.onclick=open;
    // [rankbix_cookie_settings] and any link to #rbx-cookie-settings reopen the banner.
    document.addEventListener('click',function(e){
        var a=e.target.closest&&e.target.closest('a[href$="#rbx-cookie-settings"],[data-rbx-cookie-settings]');
        if(a){e.preventDefault();open();}
    });
    window.rbxCookieSettings=open;
    document.addEventListener('rbxConsentAccept',function(e){save(e.detail&&e.detail.categories||C.categories);});
    document.addEventListener('rbxConsentReject',function(){save([]);});

    var cats=stored();
    if(cats!==null){
        if(cats.length)applyConsent(cats);
        showFloat(true);
        if(location.hash==='#rbx-cookie-settings')open();
        return;
    }
    if(C.matomo&&window._paq)window._paq.push(['requireConsent']);
    open();
})();
</script>
        <?php
    }

    /**
     * Whether the homepage loads Google tags (Tag Manager, gtag.js, Analytics). The settings screen asks in the
     * background and warns when Consent Mode is off; the homepage is fetched at most every six hours.
     */
    public function ajax_google_check(): void {
        check_ajax_referer( 'rankbix_seo_cb_save', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }
        $found = get_transient( 'rankbix_seo_cb_google_tags' );
        if ( false === $found ) {
            $r     = wp_remote_get( home_url( '/' ), [ 'timeout' => 8, 'sslverify' => (bool) apply_filters( 'https_local_ssl_verify', false ), 'headers' => [ 'Cache-Control' => 'no-cache' ] ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP core hook name.
            $body  = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_body( $r );
            $found = '' === $body ? 'unknown' : ( preg_match( '#googletagmanager\.com|google-analytics\.com|gtag\(\s*[\'"]config#i', $body ) ? 'yes' : 'no' );
            set_transient( 'rankbix_seo_cb_google_tags', $found, 'unknown' === $found ? 10 * MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS );
        }
        wp_send_json_success( [ 'found' => 'yes' === $found ] );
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
            'float'      => 'absint',
            'float_label'=> 'sanitize_text_field',
            'handles'    => 'sanitize_textarea_field',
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

        update_option( self::OPTION, $saved, true ); // autoloaded: read on every front-end page
        wp_send_json_success();
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    public static function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;

        RankBixSEO_Admin::header(
            'rankbix-seo-cookie-bar',
            __( 'Cookie Bar', 'rankbix-seo' ),
            __( 'Ask visitors for consent before analytics and marketing scripts run. Works with Google Consent Mode v2 and Matomo.', 'rankbix-seo' )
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
                        <div class="rankbix-seo-flash-notice rankbix-seo-flash-notice--warn" id="rbx-cb-gcm-warn" hidden style="margin:0 0 10px">
                            <?php esc_html_e( 'Your homepage loads Google tags, and Consent Mode is off, so those tags run before visitors choose. Turn it on and save.', 'rankbix-seo' ); ?>
                        </div>
                        <label>
                            <input type="checkbox" name="cbsetting[gcm]" value="1" id="rbx-cb-gcm" <?php checked( $s['gcm'] ); ?>>
                            <?php esc_html_e( 'Enable GCM v2', 'rankbix-seo' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Keep this on if the site uses any Google tag (Analytics, Ads, Tag Manager), however it is added. Google\'s tags then start with consent denied and switch on when the visitor accepts. With it off, Google tags added outside Rank Bix (Tag Manager, Site Kit, page builder code) run before consent, and Tag Manager tags that wait for consent never fire, even after the visitor accepts.', 'rankbix-seo' ); ?></p>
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
                        <p class="description"><?php esc_html_e( 'Scripts you add in Header & Footer wait until the visitor accepts. Add data-rbx-consent="marketing" to a script tag for marketing scripts, or data-rbx-consent="necessary" for a script that must always run.', 'rankbix-seo' ); ?></p>
                        <p class="description"><strong><?php esc_html_e( 'Not blocked automatically:', 'rankbix-seo' ); ?></strong> <?php esc_html_e( 'scripts that your theme or other plugins add. List their script handles below to hold them too, or add your tracking code through Header & Footer instead.', 'rankbix-seo' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="rbx-cb-handles"><?php esc_html_e( 'Hold these scripts', 'rankbix-seo' ); ?></label></th>
                    <td>
                        <textarea id="rbx-cb-handles" name="cbsetting[handles]" rows="3" class="large-text code" placeholder="google-analytics, facebook-pixel"><?php echo esc_textarea( $s['handles'] ); ?></textarea>
                        <p class="description"><?php esc_html_e( 'WordPress script handles from your theme or other plugins, separated by commas or new lines. They load only after the visitor accepts, in their original order. Add :marketing to a handle (for example facebook-pixel:marketing) for a marketing script. Use this for tracking scripts that nothing else on the page depends on.', 'rankbix-seo' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Change or withdraw consent', 'rankbix-seo' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="cbsetting[float]" value="1" <?php checked( $s['float'] ); ?>>
                            <?php esc_html_e( 'Show a small button in the corner that reopens the cookie banner', 'rankbix-seo' ); ?>
                        </label>
                        <p><input type="text" name="cbsetting[float_label]" value="<?php echo esc_attr( $s['float_label'] ); ?>" class="regular-text" aria-label="<?php esc_attr_e( 'Button label', 'rankbix-seo' ); ?>"></p>
                        <p class="description"><?php esc_html_e( 'Visitors must be able to withdraw consent as easily as they gave it. Besides the button you can add the [rankbix_cookie_settings] shortcode, or a link to #rbx-cookie-settings in a menu or footer. When someone withdraws consent, common tracking cookies are removed and the page reloads without those scripts.', 'rankbix-seo' ); ?></p>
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
            <button type="button" id="rbx-cb-save" class="rankbix-seo-btn rankbix-seo-primary"><?php esc_html_e( 'Save Settings', 'rankbix-seo' ); ?></button>
            <span id="rbx-cb-saved" style="display:none;color:#46b450;font-weight:600;margin-left:10px;">&#10003; <?php esc_html_e( 'Saved', 'rankbix-seo' ); ?></span>
        </div>

        <script>
        (function(){
            var btn=document.getElementById('rbx-cb-save');
            var saved=document.getElementById('rbx-cb-saved');
            // Warn when the homepage loads Google tags while Consent Mode is off (checked in the background).
            var gcm=document.getElementById('rbx-cb-gcm'), warn=document.getElementById('rbx-cb-gcm-warn'), google=false;
            function showWarn(){ if(warn&&gcm) warn.hidden=!(google&&!gcm.checked); }
            if(gcm&&warn&&!gcm.checked){
                fetch('<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>',{method:'POST',body:new URLSearchParams({action:'rankbix_seo_cb_google_check',nonce:'<?php echo esc_js( wp_create_nonce( 'rankbix_seo_cb_save' ) ); ?>'})})
                    .then(function(r){return r.json();})
                    .then(function(j){google=!!(j&&j.success&&j.data.found);showWarn();})
                    .catch(function(){});
            }
            if(gcm) gcm.addEventListener('change',showWarn);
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
