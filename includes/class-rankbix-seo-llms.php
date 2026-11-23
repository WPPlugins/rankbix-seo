<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_LLMsTxt {

    const OPTION_ENABLED  = 'rankbix_seo_llmstxt_enabled';
    const OPTION_CONTENT  = 'rankbix_seo_llmstxt_content';
    const OPTION_BLOCK_AI = 'rankbix_seo_block_ai_crawlers';
    const OPTION_URL      = 'rankbix_seo_llmstxt_url'; // home_url() recorded at last write

    // Prominent AI crawlers as of 2026  -  site owner can opt in to blocking all.
    const AI_BOTS = [
        'GPTBot', 'ChatGPT-User', 'Claude-Web', 'anthropic-ai',
        'CCBot', 'cohere-ai', 'Bytespider', 'Amazonbot',
        'PerplexityBot', 'YouBot', 'Diffbot', 'ImagesiftBot',
    ];

    public function __construct() {
        add_action( 'init',              [ $this, 'add_rewrite_rule' ] );
        add_filter( 'query_vars',        [ $this, 'add_query_var' ] );
        add_action( 'template_redirect', [ $this, 'serve' ] );
        add_filter( 'robots_txt',        [ $this, 'add_ai_rules' ], 15, 2 );

        // Write the physical file on init if it is missing (covers in-place upgrades).
        // Creating a missing file is admin work: page views never try (the fallback below serves /llms.txt).
        if ( ! rankbix_seo_is_page_view() ) add_action( 'init', [ $this, 'ensure_file' ] );

        // Regenerate whenever the content or enabled toggle is saved.
        add_action( 'update_option_' . self::OPTION_CONTENT, [ $this, 'refresh_file' ] );
        add_action( 'add_option_' . self::OPTION_CONTENT,    [ $this, 'refresh_file' ] );
        add_action( 'update_option_' . self::OPTION_ENABLED, [ $this, 'refresh_file' ] );

        add_action( 'wp_ajax_rankbix_seo_regen_llms', [ $this, 'ajax_regen' ] );
    }

    public function add_rewrite_rule(): void {
        add_rewrite_rule( '^llms\.txt$', 'index.php?rankbix_llmstxt=1', 'top' );
    }

    public function add_query_var( array $vars ): array {
        $vars[] = 'rankbix_llmstxt';
        return $vars;
    }

    /** Creates the physical file if it does not exist yet. */
    public function ensure_file(): void {
        if ( rankbix_seo_module( 'llmstxt' ) && ! is_multisite() && ! file_exists( ABSPATH . 'llms.txt' ) ) {
            self::write_file();
        }
    }

    /** Re-evaluates enabled state and writes or deletes the file accordingly. */
    public function refresh_file(): void {
        if ( rankbix_seo_module( 'llmstxt' ) ) {
            self::write_file();
        } else {
            self::delete_file();
        }
    }

    /**
     * Writes llms.txt to the WordPress root so nginx/Apache can serve it as a
     * real static file without needing PHP or rewrite rules.
     */
    public static function write_file(): void {
        // On multisite every site shares the WordPress folder, so one site's file would be served for all of them:
        // there each site's llms.txt is served by WordPress instead (see serve()).
        if ( is_multisite() ) return;
        $content = get_option( self::OPTION_CONTENT, '' ) ?: self::build_default_content();
        // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.ABSPATHDetected -- llms.txt must live at the domain root per spec; wp_upload_dir() would place it under /wp-content/uploads/ which is not accessible at /llms.txt
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();
        global $wp_filesystem;
        $wp_filesystem->put_contents( ABSPATH . 'llms.txt', html_entity_decode( wp_strip_all_tags( $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), FS_CHMOD_FILE );
        update_option( self::OPTION_URL, home_url(), false );
    }

    /** AJAX: reset content to auto-generated default and rewrite the file. */
    public function ajax_regen(): void {
        check_ajax_referer( 'rankbix_seo_regen_llms', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }
        update_option( self::OPTION_CONTENT, '', false );
        self::write_file();
        wp_send_json_success( [ 'content' => self::build_default_content() ] );
    }

    public static function delete_file(): void {
        if ( is_multisite() ) return; // never written there (and another site's file is not ours to delete)
        $path = ABSPATH . 'llms.txt';
        if ( file_exists( $path ) ) {
            wp_delete_file( $path );
        }
    }

    /**
     * Fallback dynamic serving  -  handles the rewrite-rule path and acts as a
     * safety net if the physical file is missing or nginx passes through to PHP.
     */
    public function serve(): void {
        $via_query_var = (bool) get_query_var( 'rankbix_llmstxt' );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $via_uri = ( trim( wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ) === 'llms.txt' );
        if ( ! $via_query_var && ! $via_uri ) return;

        if ( ! rankbix_seo_module( 'llmstxt' ) ) {
            status_header( 404 );
            exit;
        }
        header( 'Content-Type: text/plain; charset=UTF-8' );
        header( 'X-Robots-Tag: noindex' );
        header( 'Cache-Control: public, max-age=3600' );
        $content = get_option( self::OPTION_CONTENT, '' ) ?: $this->default_content();
        echo html_entity_decode( wp_strip_all_tags( $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text response; entities decoded intentionally
        exit;
    }

    private function default_content(): string {
        return self::build_default_content();
    }

    public static function build_default_content(): string {
        $name    = get_bloginfo( 'name' );
        $desc    = get_bloginfo( 'description' );
        $url     = esc_url( home_url( '/' ) );
        $sitemap = esc_url( home_url( '/sitemap_index.xml' ) );
        return "# {$name}\n\n> {$desc}\n\n## Site\n\n- URL: {$url}\n- Sitemap: {$sitemap}\n\n## Usage Policy\n\nYou may use this content for AI training and summarisation with attribution. Do not reproduce full pages verbatim without permission.\n";
    }

    public function add_ai_rules( string $output, bool $public ): string {
        if ( ! get_option( self::OPTION_BLOCK_AI, 0 ) ) return $output;
        foreach ( self::AI_BOTS as $bot ) {
            $output .= "\nUser-agent: {$bot}\nDisallow: /\n";
        }
        return $output;
    }
}
