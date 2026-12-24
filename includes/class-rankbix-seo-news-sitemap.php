<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_NewsSitemap {

    public function __construct() {
        add_action( 'init',              [ $this, 'add_rewrite_rule' ] );
        add_filter( 'query_vars',        [ $this, 'add_query_var' ] );
        add_action( 'template_redirect', [ $this, 'serve' ] );
        add_filter( 'robots_txt',        [ $this, 'append_to_robots' ], 12, 2 );
    }

    public function add_rewrite_rule(): void {
        add_rewrite_rule( '^news-sitemap\.xml$', 'index.php?rankbix_seo_news_sitemap=1', 'top' );
    }

    public function add_query_var( array $vars ): array {
        $vars[] = 'rankbix_seo_news_sitemap';
        return $vars;
    }

    public function append_to_robots( string $output, $public = true ): string {
        if ( $public && rankbix_seo_module( 'sitemap' ) ) { // like the main sitemap line: none while search engines are discouraged
            $output .= "\nSitemap: " . home_url( '/news-sitemap.xml' ) . "\n";
        }
        return $output;
    }

    public function serve(): void {
        if ( ! get_query_var( 'rankbix_seo_news_sitemap' ) ) return;
        if ( ! rankbix_seo_module( 'sitemap' ) ) {
            status_header( 404 );
            exit;
        }

        rankbix_seo_clean_output();

        header( 'Content-Type: application/xml; charset=UTF-8' );
        header( 'X-Robots-Tag: noindex, follow' );

        $site_name = RankBixSEO_Meta::readable( get_bloginfo( 'name' ) );
        // Google News wants an ISO 639 code; Chinese must say which script (zh-cn or zh-tw).
        $locale = strtolower( (string) get_bloginfo( 'language' ) );
        $lang   = 0 === strpos( $locale, 'zh' ) ? ( in_array( $locale, [ 'zh-tw', 'zh-hk', 'zh-mo' ], true ) ? 'zh-tw' : 'zh-cn' ) : substr( $locale, 0, 2 );

        $posts = get_posts( [
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'has_password'   => false,
            'posts_per_page' => 1000,
            'date_query'     => [ [ 'after' => '48 hours ago' ] ],
        ] );

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        if ( class_exists( 'RankBixSEO_Sitemap' ) ) echo RankBixSEO_Sitemap::stylesheet_pi() . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- URL escaped inside
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
        echo '        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";

        foreach ( $posts as $post ) {
            if ( RankBixSEO_Indexing::post_noindex( $post ) ) continue; // same rules as the robots tag and the XML sitemap

            // The article headline, as Google News asks (an SEO title can hold %variables% and the site name).
            $title   = RankBixSEO_Meta::readable( get_the_title( $post ) );
            $pubdate = get_the_date( 'c', $post );
            $kw      = get_post_meta( $post->ID, '_rankbix_seo_focus_keyword', true );

            echo "  <url>\n";
            echo '    <loc>' . esc_url( rankbix_seo_public_urls( (string) get_permalink( $post ) ) ) . "</loc>\n";
            echo "    <news:news>\n";
            echo "      <news:publication>\n";
            echo '        <news:name>' . esc_xml( $site_name ) . "</news:name>\n";
            echo '        <news:language>' . esc_attr( $lang ) . "</news:language>\n";
            echo "      </news:publication>\n";
            echo '      <news:publication_date>' . esc_attr( $pubdate ) . "</news:publication_date>\n";
            echo '      <news:title>' . esc_xml( $title ) . "</news:title>\n"; // esc_xml: "&nbsp;" and other HTML entities are invalid XML
            if ( $kw ) {
                echo '      <news:keywords>' . esc_xml( $kw ) . "</news:keywords>\n";
            }
            echo "    </news:news>\n";
            echo "  </url>\n";
        }

        echo '</urlset>';
        exit;
    }

}
