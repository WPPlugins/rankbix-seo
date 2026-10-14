<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_IndexNow {

    const OPTION_KEY     = 'rankbix_seo_indexnow_key';
    const OPTION_ENABLED = 'rankbix_seo_indexnow_enabled';

    public function __construct() {
        add_action( 'init',              [ $this, 'add_rewrite_rule' ] );
        add_filter( 'query_vars',        [ $this, 'add_query_var' ] );
        add_action( 'template_redirect', [ $this, 'serve_key_file' ] );
        add_action( 'publish_post',       [ $this, 'ping' ] );
        add_action( 'publish_page',       [ $this, 'ping' ] );
        add_action( 'save_post',          [ $this, 'ping_on_update' ], 10, 3 );
        add_action( 'wp_trash_post',      [ $this, 'ping_on_remove' ] );
        add_action( 'before_delete_post', [ $this, 'ping_on_remove' ] );
        add_action( 'transition_post_status', [ $this, 'ping_on_unpublish' ], 10, 3 );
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
            'rbs_indexnow' => is_wp_error( $code ) ? 'error' : (string) $code,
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
        if ( ! $sent ) {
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
        header( 'Content-Type: text/plain; charset=UTF-8' );
        echo esc_html( $this->get_key() );
        exit;
    }

    public function ping( int $post_id ): void {
        $this->do_ping( $post_id );
    }

    public function ping_on_remove( int $post_id ): void {
        $post = get_post( $post_id );
        if ( $post instanceof WP_Post && 'publish' === $post->post_status ) {
            $this->do_ping( $post_id );
        }
    }

    public function ping_on_unpublish( string $new_status, string $old_status, WP_Post $post ): void {
        if ( 'publish' !== $old_status ) return;
        if ( in_array( $new_status, [ 'draft', 'pending', 'private' ], true ) ) {
            $this->do_ping( $post->ID );
        }
    }

    public function ping_on_update( int $post_id, WP_Post $post, bool $update ): void {
        if ( $update && 'publish' === $post->post_status ) {
            $this->do_ping( $post_id );
        }
    }

    private function do_ping( int $post_id ): void {
        if ( ! get_option( self::OPTION_ENABLED, 1 ) ) return;
        $url = get_permalink( $post_id );
        if ( ! $url ) return;
        $this->submit( [ $url ] );
    }

    /**
     * Send URLs to IndexNow in one request (the API takes up to 10,000).
     * Non-blocking by default; when $wait is true, returns the HTTP status code or a WP_Error.
     *
     * @param string[] $urls
     * @return int|WP_Error
     */
    public function submit( array $urls, bool $wait = false ) {
        $urls = array_slice( array_values( array_unique( $urls ) ), 0, 10000 );
        if ( ! $urls ) return 0;

        $key  = $this->get_key();
        $host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

        $res = wp_remote_post( 'https://api.indexnow.org/indexnow', [
            'timeout'  => $wait ? 15 : 5,
            'blocking' => $wait,
            'headers'  => [ 'Content-Type' => 'application/json; charset=utf-8' ],
            'body'     => wp_json_encode( [
                'host'        => $host,
                'key'         => $key,
                'keyLocation' => home_url( "/{$key}.txt" ),
                'urlList'     => $urls,
            ] ),
        ] );
        if ( ! $wait ) return 0;
        return is_wp_error( $res ) ? $res : (int) wp_remote_retrieve_response_code( $res );
    }
}
