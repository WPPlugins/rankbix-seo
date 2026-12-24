<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_IndexNow {

    const OPTION_KEY     = 'rankbix_seo_indexnow_key';
    const OPTION_ENABLED = 'rankbix_seo_indexnow_enabled';

    public function __construct() {
        add_action( 'init',              [ $this, 'add_rewrite_rule' ] );
        add_filter( 'query_vars',        [ $this, 'add_query_var' ] );
        add_action( 'template_redirect', [ $this, 'serve_key_file' ] );
        // Every change of a published page is noted once, and all of them are sent together at the end.
        add_action( 'transition_post_status', [ $this, 'on_status_change' ], 10, 3 );
        add_action( 'wp_trash_post',          [ $this, 'ping_on_remove' ] );
        add_action( 'before_delete_post',     [ $this, 'ping_on_remove' ] );
        if ( is_admin() ) {
            add_action( 'admin_init',    [ $this, 'register_bulk_action' ] );
            add_action( 'admin_notices', [ $this, 'bulk_notice' ] );
        }
    }

    /** "Submit to IndexNow" in the Bulk actions menu of every public post type list. */
    public function register_bulk_action(): void {
        if ( ! get_option( self::OPTION_ENABLED, 1 ) || ! current_user_can( 'publish_posts' ) ) return;
        foreach ( get_post_types( [ 'public' => true, 'show_ui' => true ] ) as $pt ) {
            if ( 'attachment' === $pt ) continue;
            add_filter( "bulk_actions-edit-{$pt}", [ $this, 'add_bulk_action' ] );
            add_filter( "handle_bulk_actions-edit-{$pt}", [ $this, 'handle_bulk_action' ], 10, 3 );
        }
    }

    public function add_bulk_action( array $actions ): array {
        $actions['rankbix_indexnow'] = __( 'Submit to IndexNow', 'rankbix-seo' );
        return $actions;
    }

    /** @param int[] $ids */
    public function handle_bulk_action( string $redirect, string $action, array $ids ): string {
        if ( 'rankbix_indexnow' !== $action ) return $redirect;
        $urls    = [];
        $skipped = 0;
        foreach ( $ids as $id ) {
            $post = get_post( (int) $id );
            // Only public, published content: search engines would get a 404 for anything else.
            if ( $post instanceof WP_Post && 'publish' === $post->post_status && current_user_can( 'edit_post', $post->ID ) && '' === $post->post_password ) {
                $url = get_permalink( $post );
                if ( $url ) {
                    $urls[] = $url;
                    continue;
                }
            }
            $skipped++;
        }
        $code = $urls ? $this->submit( $urls, true ) : 0;
        return add_query_arg( [
            'rbs_indexnow' => is_wp_error( $code ) ? 'error' : (string) $code, // 'private': the site is not public
            'rbs_in_sent'  => count( $urls ),
            'rbs_in_skip'  => $skipped,
        ], remove_query_arg( [ 'rbs_indexnow', 'rbs_in_sent', 'rbs_in_skip' ], $redirect ) );
    }

    public function bulk_notice(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only result message after a nonce-checked bulk action
        if ( ! isset( $_GET['rbs_indexnow'] ) ) return;
        $code = sanitize_key( wp_unslash( $_GET['rbs_indexnow'] ) );
        $sent = absint( $_GET['rbs_in_sent'] ?? 0 );
        $skip = absint( $_GET['rbs_in_skip'] ?? 0 );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $ok = in_array( $code, [ '200', '202' ], true );
        if ( 'private' === $code ) {
            $msg  = __( 'Nothing was sent to IndexNow: this site is not public (Settings > Reading discourages search engines) or is a local or development copy.', 'rankbix-seo' );
            $sent = 0;
            $skip = 0;
        } elseif ( ! $sent ) {
            $msg = __( 'Nothing was submitted to IndexNow. Only published posts without a password can be submitted.', 'rankbix-seo' );
        } elseif ( $ok ) {
            /* translators: %d: number of URLs */
            $msg = sprintf( _n( 'Submitted %d URL to IndexNow. Bing, Yandex and other IndexNow search engines will crawl it soon.', 'Submitted %d URLs to IndexNow. Bing, Yandex and other IndexNow search engines will crawl them soon.', $sent, 'rankbix-seo' ), $sent );
        } elseif ( '403' === $code ) {
            $msg = __( 'IndexNow refused the request because it could not read your key file. Check that your site is public and the key file opens from Settings > Tools > IndexNow.', 'rankbix-seo' );
        } elseif ( '429' === $code ) {
            $msg = __( 'IndexNow is receiving too many requests from this site. Try again in a few minutes.', 'rankbix-seo' );
        } else {
            /* translators: %s: HTTP status code or "error" */
            $msg = sprintf( __( 'IndexNow did not accept the request (%s). Try again later.', 'rankbix-seo' ), $code );
        }
        if ( $sent && $skip ) {
            /* translators: %d: number of posts skipped */
            $msg .= ' ' . sprintf( _n( '%d item was skipped because it is not published or is password protected.', '%d items were skipped because they are not published or are password protected.', $skip, 'rankbix-seo' ), $skip );
        }
        $class = ( $sent && $ok ) ? 'notice-success' : ( $sent ? 'notice-error' : 'notice-warning' );
        echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
    }

    public function get_key(): string {
        $key = (string) get_option( self::OPTION_KEY, '' );
        if ( ! $key ) {
            $new_key = bin2hex( random_bytes( 16 ) );
            add_option( self::OPTION_KEY, $new_key, '', false );
            $key = (string) get_option( self::OPTION_KEY, $new_key );
        }
        return $key;
    }

    public function add_rewrite_rule(): void {
        // Matches any 32-char hex filename so the key can rotate without a rewrite flush.
        add_rewrite_rule( '^[0-9a-f]{32}\.txt$', 'index.php?rankbix_indexnow_key=1', 'top' );
    }

    public function add_query_var( array $vars ): array {
        $vars[] = 'rankbix_indexnow_key';
        return $vars;
    }

    public function serve_key_file(): void {
        if ( ! get_query_var( 'rankbix_indexnow_key' ) ) return;
        // Verify the filename actually matches our stored key.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $path     = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) ?? '';
        $filename = basename( $path );
        if ( $filename !== $this->get_key() . '.txt' ) {
            status_header( 404 );
            exit;
        }
        rankbix_seo_clean_output();
        header( 'Content-Type: text/plain; charset=UTF-8' );
        echo esc_html( $this->get_key() );
        exit;
    }

    /** URLs to send at the end of this request. */
    private array $queue = [];

    /** Kept for code that called it: queues the post's URL. */
    public function ping( int $post_id ): void {
        $post = get_post( $post_id );
        if ( $post instanceof WP_Post ) $this->queue_post( $post );
    }

    /** Before trashing or deleting, while the post still has its public URL. */
    public function ping_on_remove( int $post_id ): void {
        $post = get_post( $post_id );
        if ( $post instanceof WP_Post && 'publish' === $post->post_status ) {
            $this->queue_post( $post );
        }
    }

    /**
     * Published, updated while published, or unpublished (back to draft, pending, private or scheduled).
     * Trash is handled by ping_on_remove(), before WordPress changes the slug.
     */
    public function on_status_change( string $new_status, string $old_status, WP_Post $post ): void {
        if ( 'publish' === $new_status ) {
            $this->queue_post( $post );
        } elseif ( 'publish' === $old_status && 'trash' !== $new_status ) {
            $was = clone $post;
            $was->post_status = 'publish'; // the URL search engines know, not the ?p= link of a draft
            $this->queue_post( $was, false );
        }
    }

    /**
     * Queues the URL of a real public page: a content post type, no password, and (for a page that is
     * live) not noindexed. Menus, templates, styles and other internal post types are never sent.
     */
    private function queue_post( WP_Post $post, bool $live = true ): void {
        if ( ! get_option( self::OPTION_ENABLED, 1 ) ) return;
        if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) return;
        if ( ! isset( RankBixSEO_Indexing::content_post_types()[ $post->post_type ] ) || '' !== $post->post_password ) return;
        if ( $live && RankBixSEO_Indexing::post_noindex( $post ) ) return;
        $url = get_permalink( $post );
        if ( ! $url ) return;
        if ( ! $this->queue ) add_action( 'shutdown', [ $this, 'send_queue' ] );
        $this->queue[ $url ] = true;
    }

    /** Sends everything queued in this request in one IndexNow call. */
    public function send_queue(): void {
        if ( $this->queue ) $this->submit( array_keys( $this->queue ) );
        $this->queue = [];
    }

    /**
     * True when this site may tell search engines about its pages: it is public (Settings > Reading) and not a
     * local or development copy. A staging copy must not send its addresses to Bing and Yandex.
     */
    public static function can_submit(): bool {
        $ok = '0' !== (string) get_option( 'blog_public', '1' ) && ! in_array( wp_get_environment_type(), [ 'local', 'development' ], true );
        /**
         * Filter whether IndexNow submissions are sent from this site.
         *
         * @param bool $ok
         */
        return (bool) apply_filters( 'rankbix_seo_indexnow_can_submit', $ok );
    }

    public function submit( array $urls, bool $wait = false ) {
        $urls = array_slice( array_values( array_unique( $urls ) ), 0, 10000 );
        if ( ! $urls ) return 0;
        if ( ! self::can_submit() ) return $wait ? 'private' : 0;

        // With a separate front end (Headless SEO) the addresses, host and key file are the front end's.
        $urls = array_map( static fn( $u ) => rankbix_seo_public_urls( (string) $u ), $urls );
        $key  = $this->get_key();
        $host = (string) wp_parse_url( rankbix_seo_public_urls( home_url( '/' ) ), PHP_URL_HOST );

        $res = wp_remote_post( 'https://api.indexnow.org/indexnow', [
            'timeout'  => $wait ? 15 : 5,
            'blocking' => $wait,
            'headers'  => [ 'Content-Type' => 'application/json; charset=utf-8' ],
            'body'     => wp_json_encode( [
                'host'        => $host,
                'key'         => $key,
                'keyLocation' => rankbix_seo_public_urls( home_url( "/{$key}.txt" ) ),
                'urlList'     => $urls,
            ] ),
        ] );
        if ( ! $wait ) return 0;
        return is_wp_error( $res ) ? $res : (int) wp_remote_retrieve_response_code( $res );
    }
}
