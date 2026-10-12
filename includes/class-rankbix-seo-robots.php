<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class RankBixSEO_Robots {

    public function __construct() {
        add_filter( 'robots_txt', [ $this, 'modify_robots_txt' ], 10, 2 );
    }

    public function modify_robots_txt( string $output, bool $public ): string {
        $extra = get_option( 'rankbix_seo_robots_extra', '' );
        if ( $extra ) {
            $output .= "\n" . wp_strip_all_tags( trim( $extra ) ) . "\n";
        }
        // Sitemap entries are added by RankBixSEO_Sitemap::add_to_robots() to avoid duplicates.
        return $output;
    }
}
