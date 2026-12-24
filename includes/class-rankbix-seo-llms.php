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

        // The automatic version is built from the site's content: rebuild it when published content changes.
        add_action( 'transition_post_status', [ $this, 'content_changed' ], 10, 3 );
        add_action( 'deleted_post',           [ __CLASS__, 'queue_refresh' ] );
        foreach ( [ 'blogname', 'blogdescription', 'page_on_front', 'rankbix_seo_home_description' ] as $opt ) {
            add_action( 'update_option_' . $opt, [ __CLASS__, 'queue_refresh' ] );
        }
        add_action( self::REFRESH_HOOK, [ __CLASS__, 'refresh_auto_file' ] );
    }

    const REFRESH_HOOK = 'rankbix_seo_llms_refresh';
    const AUTO_CACHE   = 'rankbix_seo_llms_auto';
    /** Most links per section, so the file stays a short summary rather than a copy of the sitemap. */
    const MAX_LINKS    = 15;

    /** A published post was added, changed or unpublished: the automatic version may need rebuilding. */
    public function content_changed( string $new_status, string $old_status, WP_Post $post ): void {
        if ( 'publish' !== $new_status && 'publish' !== $old_status ) return;
        if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) return;
        if ( ! in_array( $post->post_type, RankBixSEO_Indexing::sitemap_post_types(), true ) ) return;
        self::queue_refresh();
    }

    /**
     * Clears the cached automatic version and rebuilds the file a minute later, once. Saving many posts in a row
     * (an import, the Bulk Editor) then rebuilds it a single time instead of on every save.
     */
    public static function queue_refresh(): void {
        delete_transient( self::AUTO_CACHE );
        if ( '' !== trim( (string) get_option( self::OPTION_CONTENT, '' ) ) ) return; // written by hand: nothing to rebuild
        if ( ! wp_next_scheduled( self::REFRESH_HOOK ) ) {
            wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::REFRESH_HOOK );
        }
    }

    /** Scheduled rebuild of the physical file from the site's current content. */
    public static function refresh_auto_file(): void {
        delete_transient( self::AUTO_CACHE );
        if ( ! rankbix_seo_module( 'llmstxt' ) || '' !== trim( (string) get_option( self::OPTION_CONTENT, '' ) ) ) return;
        self::write_file();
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
        $wp_filesystem->put_contents( ABSPATH . 'llms.txt', rankbix_seo_public_urls( html_entity_decode( wp_strip_all_tags( $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), FS_CHMOD_FILE );
        update_option( self::OPTION_URL, home_url(), false );
    }

    /** AJAX: reset content to auto-generated default and rewrite the file. */
    public function ajax_regen(): void {
        check_ajax_referer( 'rankbix_seo_regen_llms', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }
        update_option( self::OPTION_CONTENT, '', false );
        delete_transient( self::AUTO_CACHE ); // rebuilt from the site as it is now
        self::write_file();
        wp_send_json_success( [ 'content' => self::build_default_content() ] );
    }

    public static function delete_file(): void {
        wp_clear_scheduled_hook( self::REFRESH_HOOK ); // a pending rebuild would write the file back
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
        rankbix_seo_clean_output();
        header( 'Content-Type: text/plain; charset=UTF-8' );
        header( 'X-Robots-Tag: noindex' );
        header( 'Cache-Control: public, max-age=3600' );
        $content = get_option( self::OPTION_CONTENT, '' ) ?: $this->default_content();
        echo rankbix_seo_public_urls( html_entity_decode( wp_strip_all_tags( $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text response; entities decoded intentionally
        exit;
    }

    private function default_content(): string {
        return self::build_default_content();
    }

    /**
     * The automatic llms.txt, used while the content box is empty: the site's name and summary, its main pages,
     * cornerstone content, latest posts and (on shops) products, each with a one-line description. Only content
     * that may be indexed is listed: not noindexed, not password protected, and of a type the sitemap lists.
     * Cached for a day and rebuilt when published content changes (see queue_refresh()).
     */
    public static function build_default_content(): string {
        $cached = get_transient( self::AUTO_CACHE );
        if ( is_string( $cached ) && '' !== $cached ) return $cached;
        $content = self::generate_default_content();
        set_transient( self::AUTO_CACHE, $content, DAY_IN_SECONDS );
        return $content;
    }

    /**
     * Posts and pages linked from the site's main menu, in menu order: the menu at the first theme location
     * (classic themes usually call it "primary"). Empty when the theme has no menu assigned, such as block themes.
     *
     * @param string[] $types Post types that may be listed.
     * @return int[]
     */
    private static function menu_post_ids( array $types ): array {
        $locations = (array) get_nav_menu_locations();
        $menu_id   = (int) ( $locations['primary'] ?? $locations['main'] ?? $locations['menu-1'] ?? reset( $locations ) );
        if ( ! $menu_id ) return [];
        $ids = [];
        foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $item ) {
            if ( 'post_type' === ( $item->type ?? '' ) && in_array( $item->object ?? '', $types, true ) ) {
                $ids[] = (int) $item->object_id;
            }
        }
        return array_values( array_unique( array_filter( $ids ) ) );
    }

    private static function generate_default_content(): string {
        $one_line = static fn( string $text ): string => trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
        $name    = $one_line( (string) get_bloginfo( 'name' ) );
        $summary = $one_line( (string) get_option( 'rankbix_seo_home_description', '' ) );
        if ( '' === $summary || false !== strpos( $summary, '%' ) ) $summary = $one_line( (string) get_bloginfo( 'description' ) ); // a template with variables reads badly here
        $types   = RankBixSEO_Indexing::sitemap_post_types();
        $listed  = [];

        // One list line: "- [Title](address): what the page is about".
        $line = static function ( WP_Post $post ) use ( $one_line ): string {
            $title = str_replace( [ '[', ']' ], [ '(', ')' ], $one_line( $post->post_title ) );
            $desc  = (string) get_post_meta( $post->ID, '_rankbix_seo_description', true );
            if ( '' !== trim( $desc ) ) {
                $desc = RankBixSEO_Meta::score_text( $post, $desc );
            } elseif ( has_excerpt( $post ) ) {
                $desc = $post->post_excerpt;
            } else {
                // The opening words as visitors read them: page builder content included, a space where each tag
                // was (so "Form</p><p>Get" does not become "FormGet"), and shortcodes of inactive plugins removed.
                $html = RankBixSEO_ContentExtract::get_html( $post->ID, $post );
                $text = (string) preg_replace( '/\[\/?[A-Za-z][\w-]*[^\]]*\]/', ' ', strip_shortcodes( (string) preg_replace( '/<[^>]+>/', ' ', $html ) ) );
                $desc = wp_trim_words( $text, 20, '' );
            }
            $desc  = $one_line( $desc );
            return '- [' . ( '' !== $title ? $title : get_permalink( $post ) ) . '](' . get_permalink( $post ) . ')' . ( '' !== $desc ? ': ' . $desc : '' );
        };
        // Posts that may be listed: published, open, indexable, and not listed in an earlier section.
        $pick = static function ( array $args ) use ( &$listed ): array {
            $posts = get_posts( $args + [ 'post_status' => 'publish', 'has_password' => false, 'no_found_rows' => true, 'suppress_filters' => false ] );
            $out   = [];
            foreach ( $posts as $post ) {
                if ( isset( $listed[ $post->ID ] ) || RankBixSEO_Indexing::post_noindex( $post ) ) continue;
                $listed[ $post->ID ] = true;
                $out[] = $post;
                if ( count( $out ) >= self::MAX_LINKS ) break;
            }
            return $out;
        };

        $sections = [];
        $main     = [ '- [Home](' . home_url( '/' ) . ')' . ( '' !== $summary ? ': ' . $summary : '' ) ];
        $front    = (int) get_option( 'page_on_front' );
        if ( $front ) $listed[ $front ] = true;
        // Main pages: the ones in the site's main menu, in the owner's order. Without a menu, the top-level pages.
        $menu_ids = self::menu_post_ids( $types );
        $main_posts = $menu_ids
            ? $pick( [ 'post_type' => $types, 'post__in' => $menu_ids, 'orderby' => 'post__in', 'numberposts' => count( $menu_ids ) ] )
            : ( in_array( 'page', $types, true ) ? $pick( [ 'post_type' => 'page', 'post_parent' => 0, 'numberposts' => 40, 'orderby' => [ 'menu_order' => 'ASC', 'title' => 'ASC' ] ] ) : [] );
        foreach ( $main_posts as $post ) {
            $main[] = $line( $post );
        }
        $sections['Main pages'] = $main;

        $key = array_map( $line, $pick( [ 'post_type' => $types, 'numberposts' => 40, 'meta_key' => '_rankbix_seo_cornerstone', 'meta_value' => '1' ] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- built when content changes, then cached
        if ( $key ) $sections['Key content'] = $key;
        if ( in_array( 'post', $types, true ) ) {
            $latest = array_map( $line, $pick( [ 'post_type' => 'post', 'numberposts' => 40 ] ) );
            if ( $latest ) $sections['Latest posts'] = $latest;
        }
        if ( in_array( 'product', $types, true ) ) {
            $products = array_map( $line, $pick( [ 'post_type' => 'product', 'numberposts' => 40 ] ) );
            if ( $products ) $sections['Products'] = $products;
        }
        $sections['More'] = [ '- [XML sitemap](' . home_url( '/sitemap_index.xml' ) . '): every page of this site' ];

        $out = "# {$name}\n\n" . ( '' !== $summary ? "> {$summary}\n\n" : '' );
        foreach ( $sections as $heading => $items ) {
            $out .= "## {$heading}\n\n" . implode( "\n", $items ) . "\n\n";
        }
        $out .= "## Usage Policy\n\nYou may use this content for AI training and summarisation with attribution. Do not reproduce full pages verbatim without permission.\n";
        /**
         * Filter the automatic llms.txt (used while the content box in Settings is empty).
         *
         * @param string $out Markdown text.
         */
        return (string) apply_filters( 'rankbix_seo_llms_auto_content', $out );
    }

    public function add_ai_rules( string $output, bool $public ): string {
        if ( ! get_option( self::OPTION_BLOCK_AI, 0 ) ) return $output;
        foreach ( self::AI_BOTS as $bot ) {
            $output .= "\nUser-agent: {$bot}\nDisallow: /\n";
        }
        return $output;
    }
}
