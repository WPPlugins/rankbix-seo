<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_NewsSitemap {

    public function __construct() {
        add_action( 'init',              [ $this, 'add_rewrite_rule' ] );
        add_filter( 'query_vars',        [ $this, 'add_query_var' ] );
        add_action( 'template_redirect', [ $this, 'serve' ] );
        add_action( 'publish_post',      [ $this, 'ping_google' ] );
        add_filter( 'robots_txt',        [ $this, 'append_to_robots' ], 12 );
    }

    public function add_rewrite_rule(): void {
        add_rewrite_rule( '^news-sitemap\.xml$', 'index.php?rankbix_seo_news_sitemap=1', 'top' );
    }

    public function add_query_var( array $vars ): array {
        $vars[] = 'rankbix_seo_news_sitemap';
        return $vars;
    }

    public function append_to_robots( string $output ): string {
        if ( '0' !== get_option( 'rankbix_seo_sitemap_enabled', '1' ) ) {
            $output .= "\nSitemap: " . home_url( '/news-sitemap.xml' ) . "\n";
        }
        return $output;
    }

    public function serve(): void {
        if ( ! get_query_var( 'rankbix_seo_news_sitemap' ) ) return;
        if ( '0' === get_option( 'rankbix_seo_sitemap_enabled', '1' ) ) {
            status_header( 404 );
            exit;
        }

        header( 'Content-Type: application/xml; charset=UTF-8' );
        header( 'X-Robots-Tag: noindex, follow' );

        $site_name = get_bloginfo( 'name' );
        $lang      = substr( get_bloginfo( 'language' ), 0, 2 );

        $posts = get_posts( [
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => 1000,
            'date_query'     => [ [ 'after' => '48 hours ago' ] ],
        ] );

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
        echo '        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";

        foreach ( $posts as $post ) {
            if ( get_post_meta( $post->ID, '_rankbix_seo_noindex', true ) === '1' ) continue;

            $title   = get_post_meta( $post->ID, '_rankbix_seo_title', true ) ?: get_the_title( $post );
            $pubdate = get_the_date( 'c', $post );
            $kw      = get_post_meta( $post->ID, '_rankbix_seo_focus_keyword', true );

            echo "  <url>\n";
            echo '    <loc>' . esc_url( get_permalink( $post ) ) . "</loc>\n";
            echo "    <news:news>\n";
            echo "      <news:publication>\n";
            echo '        <news:name>' . esc_html( $site_name ) . "</news:name>\n";
            echo '        <news:language>' . esc_attr( $lang ) . "</news:language>\n";
            echo "      </news:publication>\n";
            echo '      <news:publication_date>' . esc_attr( $pubdate ) . "</news:publication_date>\n";
            echo '      <news:title>' . esc_html( $title ) . "</news:title>\n";
            if ( $kw ) {
                echo '      <news:keywords>' . esc_html( $kw ) . "</news:keywords>\n";
            }
            echo "    </news:news>\n";
            echo "  </url>\n";
        }

        echo '</urlset>';
        exit;
    }

    public function ping_google( int $post_id ): void {
        if ( ! get_option( 'rankbix_seo_sitemap_autoping', 1 ) ) return;
        if ( get_post_meta( $post_id, '_rankbix_seo_noindex', true ) === '1' ) return;
        $url = 'https://www.google.com/ping?sitemap=' . urlencode( home_url( '/news-sitemap.xml' ) );
        wp_remote_get( $url, [ 'timeout' => 3, 'blocking' => false ] );
    }
}
