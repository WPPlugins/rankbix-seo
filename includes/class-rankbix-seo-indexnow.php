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

        $key  = $this->get_key();
        $host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

        wp_remote_post( 'https://api.indexnow.org/indexnow', [
            'timeout'  => 5,
            'blocking' => false,
            'headers'  => [ 'Content-Type' => 'application/json; charset=utf-8' ],
            'body'     => wp_json_encode( [
                'host'        => $host,
                'key'         => $key,
                'keyLocation' => home_url( "/{$key}.txt" ),
                'urlList'     => [ $url ],
            ] ),
        ] );
    }
}
