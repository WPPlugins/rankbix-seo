<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_BrokenLinks {

    const CRON_HOOK      = 'rankbix_seo_broken_link_check';
    const OPTION_RESULTS = 'rankbix_seo_broken_links';
    const OPTION_CURSOR  = 'rankbix_seo_broken_links_cursor';
    const OPTION_ENABLED = 'rankbix_seo_broken_links_enabled';
    const BATCH_SIZE     = 5;   // posts per cron run
    const MAX_RESULTS    = 50;  // cap stored broken links

    public function __construct() {
        add_action( self::CRON_HOOK, [ $this, 'run_batch' ] );

        if ( get_option( self::OPTION_ENABLED, 0 ) ) {
            if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
                wp_schedule_event( time(), 'twicedaily', self::CRON_HOOK );
            }
        }

        if ( is_admin() ) {
            add_action( 'wp_ajax_rankbix_seo_clear_broken_links', [ $this, 'ajax_clear' ] );
            add_action( 'wp_ajax_rankbix_seo_rescan_broken_links', [ $this, 'ajax_rescan' ] );
        }
    }

    public function run_batch(): void {
        if ( ! get_option( self::OPTION_ENABLED, 0 ) ) return;

        $cursor = (int) get_option( self::OPTION_CURSOR, 0 );
        $posts  = get_posts( [
            'post_type'              => array_keys( RankBixSEO_Indexing::content_post_types() ), // posts, pages, products, custom post types
            'post_status'            => 'publish',
            'posts_per_page'         => self::BATCH_SIZE,
            'offset'                 => $cursor,
            'orderby'                => 'ID',
            'order'                  => 'ASC',
            'fields'                 => 'ids',
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ] );

        if ( empty( $posts ) ) {
            // Reached the end  -  reset cursor for next cycle.
            update_option( self::OPTION_CURSOR, 0, false );
            return;
        }

        $broken = (array) get_option( self::OPTION_RESULTS, [] );
        $home   = home_url();

        foreach ( $posts as $post_id ) {
            if ( count( $broken ) >= self::MAX_RESULTS ) break;

            $content = get_post_field( 'post_content', $post_id );
            preg_match_all( '#href=["\']([^"\']+)["\']#i', $content, $m );

            foreach ( $m[1] as $href ) {
                if ( count( $broken ) >= self::MAX_RESULTS ) break;
                $href = esc_url_raw( $href );
                // External links only, skip already-known broken ones.
                if ( strpos( $href, 'http' ) !== 0 || strpos( $href, $home ) === 0 ) continue;
                if ( isset( $broken[ $href ] ) ) continue;

                $code = self::check_url( $href );
                if ( null === $code ) continue; // could not be checked safely: not reported

                if ( 0 === $code || $code >= 400 ) {
                    $broken[ $href ] = [
                        'post_id' => $post_id,
                        'code'    => $code,
                        'checked' => gmdate( 'Y-m-d' ),
                    ];
                }
            }
        }

        update_option( self::OPTION_RESULTS, $broken, false );
        update_option( self::OPTION_CURSOR, $cursor + self::BATCH_SIZE, false );
    }

    /**
     * HTTP status of a link: 0 when it cannot be reached, null when it may not be checked (an address
     * WordPress refuses to request for safety, such as a local network host).
     * Many servers answer HEAD with 403, 405 or 501 while the page works, so those get a second try with a
     * GET for the first byte before the link is reported.
     */
    private static function check_url( string $url ): ?int {
        if ( ! wp_http_validate_url( $url ) ) {
            // wp_http_validate_url() also fails when the domain does not exist: that link is broken.
            // Only an address that resolves to a local or private network is skipped.
            $host = (string) wp_parse_url( $url, PHP_URL_HOST );
            if ( '' === $host ) return null;
            $ip = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : gethostbyname( $host );
            if ( $ip === $host && ! filter_var( $host, FILTER_VALIDATE_IP ) ) return 0; // domain does not resolve
            return null;
        }
        $args = [
            'timeout'     => 8,
            'redirection' => 3,
            'user-agent'  => 'Mozilla/5.0 (compatible; Rank Bix SEO link checker; +' . home_url( '/' ) . ')',
        ];
        $resp = wp_safe_remote_head( $url, $args );
        $code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
        if ( 0 === $code || in_array( $code, [ 400, 403, 405, 406, 429, 501 ], true ) ) {
            $resp = wp_safe_remote_get( $url, $args + [ 'headers' => [ 'Range' => 'bytes=0-0' ], 'limit_response_size' => 1024 ] );
            $code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
        }
        return $code;
    }

    public function ajax_clear(): void {
        check_ajax_referer( 'rankbix_seo_broken_links', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );
        delete_option( self::OPTION_RESULTS );
        delete_option( self::OPTION_CURSOR );
        wp_send_json_success();
    }

    public function ajax_rescan(): void {
        check_ajax_referer( 'rankbix_seo_broken_links', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );
        delete_option( self::OPTION_RESULTS );
        delete_option( self::OPTION_CURSOR );
        // Schedule an immediate single run.
        wp_schedule_single_event( time(), self::CRON_HOOK );
        wp_send_json_success( [ 'message' => __( 'Rescan scheduled. Check back in a minute.', 'rankbix-seo' ) ] );
    }

    public static function get_results(): array {
        return (array) get_option( self::OPTION_RESULTS, [] );
    }

    public static function deactivate(): void {
        $ts = wp_next_scheduled( self::CRON_HOOK );
        if ( $ts ) wp_unschedule_event( $ts, self::CRON_HOOK );
    }
}
