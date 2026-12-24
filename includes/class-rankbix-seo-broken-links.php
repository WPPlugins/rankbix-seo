<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_BrokenLinks {

    const CRON_HOOK      = 'rankbix_seo_broken_link_check';
    const OPTION_RESULTS = 'rankbix_seo_broken_links';
    const OPTION_CURSOR  = 'rankbix_seo_broken_links_cursor';
    const OPTION_ENABLED = 'rankbix_seo_broken_links_enabled';
    const OPTION_PASS    = 'rankbix_seo_broken_links_pass'; // when the current pass over all posts started
    const BATCH_SIZE     = 5;   // posts per cron run
    const MAX_RESULTS    = 200; // cap stored broken links (new ones stop being added; checking carries on)
    const TIME_BUDGET    = 25;  // seconds per run, so a slow site never times the run out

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

    /**
     * Check the external links of the next few posts. Progress is saved after every post, so a run that
     * times out continues where it stopped. A link found broken in an earlier pass is checked again and
     * removed once it works or is no longer in the post.
     */
    public function run_batch(): void {
        if ( ! get_option( self::OPTION_ENABLED, 0 ) ) return;

        $cursor = (int) get_option( self::OPTION_CURSOR, 0 );
        if ( 0 === $cursor ) update_option( self::OPTION_PASS, time(), false ); // a new pass begins
        $pass   = (int) get_option( self::OPTION_PASS, time() );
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
            // Reached the end: drop links whose post is no longer published, and start a new pass next run.
            $broken = (array) get_option( self::OPTION_RESULTS, [] );
            $kept   = [];
            foreach ( $broken as $url => $row ) {
                $ids = array_values( array_filter( self::post_ids( $row ), static fn( $id ) => 'publish' === get_post_status( $id ) ) );
                if ( $ids ) $kept[ $url ] = self::with_posts( $row, $ids );
            }
            if ( $kept !== $broken ) update_option( self::OPTION_RESULTS, $kept, false );
            update_option( self::OPTION_CURSOR, 0, false );
            return;
        }

        $broken  = (array) get_option( self::OPTION_RESULTS, [] );
        $home    = home_url();
        $started = time();
        $seen    = []; // URL => code, so a link in several posts is checked once per run

        foreach ( $posts as $post_id ) {
            $content = (string) get_post_field( 'post_content', $post_id );
            preg_match_all( '#href=["\']([^"\']+)["\']#i', $content, $m );
            $links = [];
            foreach ( $m[1] as $href ) {
                $href = esc_url_raw( $href );
                if ( strpos( $href, 'http' ) === 0 && strpos( $href, $home ) !== 0 ) $links[ $href ] = true; // external links only
            }

            // A stored broken link this post no longer contains has been fixed or removed here.
            foreach ( $broken as $url => $row ) {
                $ids = self::post_ids( $row );
                if ( isset( $links[ $url ] ) || ! in_array( (int) $post_id, $ids, true ) ) continue;
                $ids = array_values( array_diff( $ids, [ (int) $post_id ] ) );
                if ( $ids ) $broken[ $url ] = self::with_posts( $row, $ids );
                else unset( $broken[ $url ] );
            }

            foreach ( array_keys( $links ) as $href ) {
                if ( time() - $started > self::TIME_BUDGET ) break; // out of time: the rest of this post waits for the next pass
                // Already checked in this pass (found in another post): just note that this post has it too.
                if ( isset( $broken[ $href ] ) && (int) ( $broken[ $href ]['pass'] ?? 0 ) === $pass ) {
                    $broken[ $href ] = self::with_posts( $broken[ $href ], array_merge( self::post_ids( $broken[ $href ] ), [ (int) $post_id ] ) );
                    continue;
                }
                $is_new = ! isset( $broken[ $href ] );
                if ( $is_new && count( $broken ) >= self::MAX_RESULTS ) continue; // full: keep checking the known ones only

                $code = $seen[ $href ] ?? ( $seen[ $href ] = self::check_url( $href ) );
                if ( null === $code ) continue; // could not be checked safely: not reported

                if ( 0 === $code || $code >= 400 ) {
                    $broken[ $href ] = self::with_posts( [
                        'code'    => $code,
                        'checked' => gmdate( 'Y-m-d' ),
                        'pass'    => $pass,
                    ], array_merge( isset( $broken[ $href ] ) ? self::post_ids( $broken[ $href ] ) : [], [ (int) $post_id ] ) );
                } else {
                    unset( $broken[ $href ] ); // works again
                }
            }

            // Save after every post: a run that hits a time limit picks up from the next post.
            update_option( self::OPTION_RESULTS, $broken, false );
            update_option( self::OPTION_CURSOR, ++$cursor, false );
            if ( time() - $started > self::TIME_BUDGET ) break;
        }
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
        delete_option( self::OPTION_PASS );
        wp_send_json_success();
    }

    public function ajax_rescan(): void {
        check_ajax_referer( 'rankbix_seo_broken_links', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );
        delete_option( self::OPTION_RESULTS );
        delete_option( self::OPTION_CURSOR );
        delete_option( self::OPTION_PASS );
        // Schedule an immediate single run.
        wp_schedule_single_event( time(), self::CRON_HOOK );
        wp_send_json_success( [ 'message' => __( 'Rescan scheduled. Check back in a minute.', 'rankbix-seo' ) ] );
    }

    /** IDs of the posts a stored broken link was found in (older results stored one 'post_id'). */
    public static function post_ids( array $row ): array {
        $ids = isset( $row['posts'] ) ? (array) $row['posts'] : [ $row['post_id'] ?? 0 ];
        return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
    }

    /** The row with its list of posts (and 'post_id' kept as the first one, for code that reads it). */
    private static function with_posts( array $row, array $ids ): array {
        $ids            = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
        $row['posts']   = $ids;
        $row['post_id'] = $ids[0] ?? 0;
        return $row;
    }

    public static function get_results(): array {
        return (array) get_option( self::OPTION_RESULTS, [] );
    }

    public static function deactivate(): void {
        $ts = wp_next_scheduled( self::CRON_HOOK );
        if ( $ts ) wp_unschedule_event( $ts, self::CRON_HOOK );
    }
}
