<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * The individual steps of an AI post job. Each run() call makes at most one AI request.
 */
class RankBixSEO_AI_Writer {

    const ALLOWED_HTML = [
        'p' => [], 'h3' => [], 'h4' => [], 'ul' => [], 'ol' => [], 'li' => [],
        'strong' => [], 'em' => [], 'b' => [], 'i' => [], 'br' => [], 'blockquote' => [],
    ];

    const FORMAT_RULE = 'Format: HTML using only <p>, <h3>, <ul>, <ol>, <li>, <strong> and <em>. Do not nest lists. No <h1> or <h2>, no links, no markdown, no code fences, and no text before or after the HTML.';

    /** Extra steps added by Pro (e.g. internal links, post refresh), keyed by step name or "prefix:" for numbered steps. */
    private static $extra = [];

    /**
     * Register an extra job step.
     *
     * $def: run (callable receiving array &$job and the step name), label (string or callable($step, $job)),
     * optional (bool, a failure is skipped instead of stopping the job), auto (bool, added to every new post before "save"),
     * when (optional callable receiving the job; the auto step is only added when it returns true).
     */
    public static function add_step( string $name, array $def ): void {
        self::$extra[ $name ] = wp_parse_args( $def, [ 'run' => null, 'label' => $name, 'optional' => true, 'auto' => false, 'when' => null ] );
    }

    private static function extra( string $step ): ?array {
        if ( isset( self::$extra[ $step ] ) ) return self::$extra[ $step ];
        foreach ( self::$extra as $name => $def ) {
            if ( ':' === substr( $name, -1 ) && 0 === strpos( $step, $name ) ) return $def;
        }
        return null;
    }

    public static function is_optional( string $step ): bool {
        $extra = self::extra( $step );
        if ( $extra ) return (bool) $extra['optional'];
        return 0 === strpos( $step, 'image:' ) || 'sources' === $step;
    }

    public static function label( string $step, array $job ): string {
        $extra = self::extra( $step );
        if ( $extra ) return is_callable( $extra['label'] ) ? (string) call_user_func( $extra['label'], $step, $job ) : (string) $extra['label'];
        $outline = $job['data']['plan']['outline'] ?? [];
        if ( 'plan' === $step )       return __( 'Plan the outline, SEO title, description and FAQs', 'rankbix-seo' );
        if ( 'intro' === $step )      return __( 'Write the introduction', 'rankbix-seo' );
        if ( 'conclusion' === $step ) return __( 'Write the conclusion', 'rankbix-seo' );
        if ( 'save' === $step )       return __( 'Save the post and check the SEO score', 'rankbix-seo' );
        if ( 'sources' === $step )    return __( 'Cite a trusted external source', 'rankbix-seo' );
        if ( 'image:featured' === $step ) return __( 'Create the featured image', 'rankbix-seo' );
        if ( preg_match( '/^section:(\d+)$/', $step, $m ) ) {
            /* translators: 1: section number, 2: total sections, 3: section heading */
            return sprintf( __( 'Write section %1$d of %2$d: %3$s', 'rankbix-seo' ), (int) $m[1] + 1, count( $outline ), $outline[ (int) $m[1] ]['h2'] ?? '' );
        }
        if ( preg_match( '/^image:inline:(\d+)$/', $step, $m ) ) {
            /* translators: %s: section heading */
            return sprintf( __( 'Create an image for "%s"', 'rankbix-seo' ), $outline[ (int) $m[1] ]['h2'] ?? '' );
        }
        return $step;
    }

    /** @return string|true|WP_Error A log message on success. */
    public static function run( array &$job, string $step ) {
        if ( 'plan' === $step )       return self::plan( $job );
        if ( 'intro' === $step )      return self::write_part( $job, 'intro' );
        if ( 'conclusion' === $step ) return self::write_part( $job, 'conclusion' );
        if ( 'save' === $step )       return self::save( $job );
        if ( 'sources' === $step )    return self::sources( $job );
        if ( preg_match( '/^section:(\d+)$/', $step, $m ) ) return self::write_section( $job, (int) $m[1] );
        if ( 0 === strpos( $step, 'image:' ) )             return self::image( $job, $step );
        $extra = self::extra( $step );
        if ( $extra && is_callable( $extra['run'] ) ) {
            $args = [ &$job, $step ];
            return call_user_func_array( $extra['run'], $args );
        }
        return new WP_Error( 'rankbix_ai_fatal', 'Unknown step: ' . $step );
    }

    /* ------------------------------------------------------------------ */

    public static function settings( array $job ): array {
        return wp_parse_args( $job['data']['s'] ?? [], RankBixSEO_AI_Content::defaults() );
    }

    private static function images_enabled( array $s ): bool {
        return ! empty( $s['images'] ) && '' !== RankBixSEO_AI_Content::image_provider( $s );
    }

    private static function forced_category( array $s ): string {
        return (int) $s['category'] ? (string) get_cat_name( (int) $s['category'] ) : '';
    }

    /** Rate limits, empty quotas, outages and timeouts are worth trying elsewhere; a bad key or request is not. */
    private static function switchable( WP_Error $e ): bool {
        $d      = (array) $e->get_error_data();
        $status = (int) ( $d['status'] ?? 0 );
        return ! empty( $d['rate_limited'] ) || ! empty( $d['no_quota'] ) || $status >= 500
            || 'rankbix_ai_http' === $e->get_error_code() || 'rankbix_ai_empty' === $e->get_error_code();
    }

    /** Rest a provider for the wait it asked for (a day when it has no quota) so later steps go straight to a backup. */
    public static function bad_key_flag( string $provider ): string {
        return 'rankbix_seo_ai_bad_key_' . $provider . '_' . substr( md5( RankBixSEO_AI_Client::api_key( $provider ) ), 0, 8 );
    }

    /**
     * Rest a provider for this job: for the wait it asked for, or a day when it has no quota. Writing and images rest
     * separately because providers limit them separately. A rejected key is also remembered site-wide for an hour.
     */
    private static function cool_down( array &$job, string $kind, string $provider, WP_Error $e ): void {
        $d       = (array) $e->get_error_data();
        $bad_key = in_array( (int) ( $d['status'] ?? 0 ), [ 401, 403 ], true ) || 'rankbix_ai_no_key' === $e->get_error_code();
        $secs    = $bad_key || ! empty( $d['no_quota'] ) ? DAY_IN_SECONDS : max( 30, (int) ( $d['retry_after'] ?? 60 ) );
        $job['data']['cooldown'][ $kind . ':' . $provider ] = time() + $secs;
        if ( $bad_key ) set_transient( self::bad_key_flag( $provider ), 1, HOUR_IN_SECONDS );
    }

    /** Providers to try in order: the chosen one, then backups, leaving out any that are resting or have a rejected key. */
    private static function chain( array $job, string $kind, string $primary, array $pool, string $backup ): array {
        $chain = [ $primary ];
        if ( 'none' !== $backup ) {
            foreach ( 'auto' === $backup ? $pool : [ $backup ] as $p ) {
                if ( $p !== $primary && in_array( $p, $pool, true ) && ! get_transient( self::bad_key_flag( $p ) ) ) $chain[] = $p;
            }
        }
        $cool  = (array) ( $job['data']['cooldown'] ?? [] );
        $ready = array_values( array_filter( $chain, static fn( $p ) => empty( $cool[ $kind . ':' . $p ] ) || $cool[ $kind . ':' . $p ] <= time() ) );
        // When everyone is resting, try the chosen provider anyway; the job runner waits between attempts.
        return $ready ?: [ $primary ];
    }

    private static function reason( WP_Error $e ): string {
        $d = (array) $e->get_error_data();
        if ( ! empty( $d['no_quota'] ) )     return __( 'no quota', 'rankbix-seo' );
        if ( ! empty( $d['rate_limited'] ) ) return __( 'rate limit', 'rankbix-seo' );
        if ( ! empty( $d['busy'] ) )         return __( 'overloaded', 'rankbix-seo' );
        if ( 'rankbix_ai_http' === $e->get_error_code() ) return __( 'connection failed', 'rankbix-seo' );
        return __( 'error', 'rankbix-seo' );
    }

    private static function note_switch( array &$job, string $primary, ?WP_Error $why, string $used ): void {
        RankBixSEO_AI_Jobs::log( $job, 'info', $why
            ? sprintf(
                /* translators: 1: chosen provider, 2: reason, 3: provider used instead */
                __( '%1$s was unavailable (%2$s), so %3$s handled this step.', 'rankbix-seo' ),
                RankBixSEO_AI_Client::label( $primary ), self::reason( $why ), RankBixSEO_AI_Client::label( $used )
            )
            : sprintf(
                /* translators: 1: chosen provider, 2: provider used instead */
                __( '%1$s is resting after an earlier error, so %2$s handled this step.', 'rankbix-seo' ),
                RankBixSEO_AI_Client::label( $primary ), RankBixSEO_AI_Client::label( $used )
            )
        );
    }

    public static function ask( array &$job, string $prompt, array $args ) {
        $s       = self::settings( $job );
        $primary = RankBixSEO_AI_Content::text_provider( $s );
        if ( '' === $primary ) {
            return new WP_Error( 'rankbix_ai_fatal', __( 'No AI provider is set up. Add an API key in Settings > Tools.', 'rankbix-seo' ) );
        }

        $first       = null;
        $primary_err = null;
        foreach ( self::chain( $job, 'text', $primary, RankBixSEO_AI_Client::configured(), (string) $s['backup'] ) as $p ) {
            $text = RankBixSEO_AI_Client::text( $p, $prompt, $args + [ 'timeout' => 90, 'fallback' => true ] );
            if ( ! is_wp_error( $text ) ) {
                $job['data']['last_model'] = RankBixSEO_AI_Client::label( $p ) . ' ' . RankBixSEO_AI_Client::last_model();
                if ( $p !== $primary ) self::note_switch( $job, $primary, $primary_err, $p );
                return $text;
            }
            // A problem with the chosen provider's key or request is the user's to fix; a broken backup is just skipped.
            if ( $p === $primary && ! self::switchable( $text ) ) return $text;
            if ( $p === $primary ) {
                $primary_err = $text;
            } else {
                RankBixSEO_AI_Jobs::log( $job, 'info', sprintf(
                    /* translators: 1: provider name, 2: error */
                    __( 'Backup %1$s could not be used: %2$s', 'rankbix-seo' ),
                    RankBixSEO_AI_Client::label( $p ),
                    $text->get_error_message()
                ) );
            }
            self::cool_down( $job, 'text', $p, $text );
            $first = $first ?: $text;
        }
        return $primary_err ?: $first;
    }

    private static function plan( array &$job ) {
        $s        = self::settings( $job );
        $keyword  = (string) $job['keyword'];
        $forced   = self::forced_category( $s );
        $sections = (int) $s['sections'];
        $faq      = (int) $s['faq'];

        // Readable names: WordPress stores "Food & Drink" as "Food &amp; Drink", which the AI then copied.
        $cats = array_map( [ 'RankBixSEO_Meta', 'readable' ], wp_list_pluck( get_categories( [ 'hide_empty' => false, 'number' => 60 ] ), 'name' ) );
        $tags = array_map( [ 'RankBixSEO_Meta', 'readable' ], wp_list_pluck( get_tags( [ 'orderby' => 'count', 'order' => 'DESC', 'number' => 40, 'hide_empty' => false ] ) ?: [], 'name' ) );

        $keys   = [];
        $keys[] = sprintf( '"title": the final post title in %s, under 65 characters, including the focus keyword', $s['language'] );
        $keys[] = '"seo_title": an SEO title between 50 and 60 characters long, starting with or including the focus keyword';
        $keys[] = '"meta_description": 140 to 155 characters, including the focus keyword';
        $keys[] = '"slug": 3 to 6 lowercase words joined by hyphens';
        $keys[] = '"excerpt": one or two sentences';
        if ( '' === $forced && $cats ) {
            $keys[] = '"category": exactly one of: ' . implode( ', ', $cats );
        }
        $keys[] = '"tags": up to 5 short tags' . ( $tags ? '; reuse these existing tags where they fit: ' . implode( ', ', $tags ) : '' );
        $keys[] = sprintf( '"outline": an array of exactly %d objects, each {"h2": "section heading", "points": ["3 to 5 short notes on what the section covers"], "image": "one sentence describing a photo for this section"}', $sections );
        if ( $faq > 0 ) {
            $keys[] = sprintf( '"faq": an array of exactly %d objects, each {"q": "question", "a": "answer of 40 to 60 words"}', $faq );
            $keys[] = '"faq_heading": a short heading for the FAQ section';
        }
        $keys[] = '"conclusion_heading": a short heading for the conclusion';
        $keys[] = '"featured_image": one sentence describing a photo that represents the whole post';
        $keys[] = '"image_alt": short alt text for that photo, including the focus keyword';

        $prompt = RankBixSEO_AI_Content::build_prompt( $s, (string) $job['topic'], $keyword, $forced )
            . "\n\nPlan this post before it is written. Reply with one JSON object only, using exactly these keys:\n- "
            . implode( "\n- ", $keys )
            . "\nWrite every value in " . $s['language'] . '.';

        $raw = self::ask( $job, $prompt, [
            'system'     => 'You are an SEO content strategist. Reply with valid JSON only.',
            'json'       => true,
            'max_tokens' => min( 4000, 800 + $sections * 160 + $faq * 160 ),
        ] );
        if ( is_wp_error( $raw ) ) return $raw;

        $p       = RankBixSEO_AI_Client::parse_json( $raw );
        $outline = [];
        foreach ( array_slice( is_array( $p['outline'] ?? null ) ? $p['outline'] : [], 0, $sections ) as $sec ) {
            $h2 = sanitize_text_field( (string) ( $sec['h2'] ?? '' ) );
            if ( '' === $h2 ) continue;
            $outline[] = [
                'h2'     => $h2,
                'points' => array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', array_filter( (array) ( $sec['points'] ?? [] ), 'is_scalar' ) ) ) ) ),
                'image'  => sanitize_text_field( (string) ( $sec['image'] ?? '' ) ),
            ];
        }
        $title = sanitize_text_field( (string) ( $p['title'] ?? '' ) );
        if ( count( $outline ) < 2 || '' === $title ) {
            return new WP_Error( 'rankbix_ai_bad_plan', __( 'The AI returned an incomplete plan.', 'rankbix-seo' ) );
        }

        $faq_items = [];
        foreach ( array_slice( is_array( $p['faq'] ?? null ) ? $p['faq'] : [], 0, $faq ) as $f ) {
            $q = sanitize_text_field( (string) ( $f['q'] ?? '' ) );
            $a = sanitize_textarea_field( (string) ( $f['a'] ?? '' ) );
            if ( $q && $a ) $faq_items[] = [ 'q' => $q, 'a' => $a ];
        }

        $job['data']['plan'] = [
            'title'              => $title,
            'seo_title'          => self::fit_title( RankBixSEO_Meta::clean_text( (string) ( $p['seo_title'] ?? $title ) ), $s ),
            'meta_description'   => RankBixSEO_Meta::clean_text( (string) ( $p['meta_description'] ?? '' ) ),
            'slug'               => self::keyword_slug( sanitize_title( (string) ( $p['slug'] ?? $title ) ), $keyword ),
            'excerpt'            => sanitize_textarea_field( (string) ( $p['excerpt'] ?? '' ) ),
            'category'           => '' !== $forced ? $forced : sanitize_text_field( (string) ( $p['category'] ?? '' ) ),
            'tags'               => array_slice( array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', array_filter( (array) ( $p['tags'] ?? [] ), 'is_scalar' ) ) ) ) ), 0, 5 ),
            'outline'            => $outline,
            'faq'                => $faq_items,
            'faq_heading'        => sanitize_text_field( (string) ( $p['faq_heading'] ?? __( 'Frequently asked questions', 'rankbix-seo' ) ) ),
            'conclusion_heading' => sanitize_text_field( (string) ( $p['conclusion_heading'] ?? __( 'Conclusion', 'rankbix-seo' ) ) ),
            'featured_image'     => sanitize_text_field( (string) ( $p['featured_image'] ?? $title ) ),
            'image_alt'          => sanitize_text_field( (string) ( $p['image_alt'] ?? $keyword ) ),
        ];
        $job['topic'] = $title;

        // Title length is a scored check; if the AI missed 50 to 60 characters, one short request usually fixes it.
        $tlen = mb_strlen( $job['data']['plan']['seo_title'] );
        if ( $tlen < 50 || $tlen > 60 ) {
            $retry = self::ask( $job, sprintf(
                "Write one SEO title in %s for the article \"%s\". It must include the focus keyword \"%s\" and be between 50 and 60 characters long. Reply with the title only, no quotes.",
                $s['language'], $title, $keyword
            ), [ 'max_tokens' => 120 ] );
            if ( ! is_wp_error( $retry ) ) {
                $better = self::fit_title( sanitize_text_field( trim( (string) strtok( trim( $retry, " \t\n\r\"'" ), "\n" ) ) ), $s );
                $blen   = mb_strlen( $better );
                if ( $blen >= 50 && $blen <= 60 && ( '' === $keyword || false !== mb_stripos( $better, $keyword ) ) ) {
                    $job['data']['plan']['seo_title'] = $better;
                }
            }
        }

        $steps = [ 'plan', 'intro' ];
        foreach ( array_keys( $outline ) as $i ) $steps[] = 'section:' . $i;
        $steps[] = 'conclusion';
        if ( ! empty( $s['source_link'] ) ) $steps[] = 'sources';
        $images  = 0;
        if ( self::images_enabled( $s ) ) {
            if ( ! empty( $s['featured'] ) ) { $steps[] = 'image:featured'; $images++; }
            foreach ( self::inline_positions( count( $outline ), (int) $s['inline'] ) as $pos ) { $steps[] = 'image:inline:' . $pos; $images++; }
        }
        foreach ( self::$extra as $name => $def ) {
            if ( $def['auto'] && ':' !== substr( $name, -1 ) && ( ! is_callable( $def['when'] ) || call_user_func( $def['when'], $job ) ) ) $steps[] = $name;
        }
        $steps[]       = 'save';
        $job['steps']  = $steps;

        self::warn_duplicate_keyword( $job, $keyword );

        return sprintf(
            /* translators: 1: post title, 2: sections, 3: FAQs, 4: images */
            __( 'Planned "%1$s": %2$s, %3$s, %4$s.', 'rankbix-seo' ),
            $title,
            /* translators: %d: number of sections */
            sprintf( _n( '%d section', '%d sections', count( $outline ), 'rankbix-seo' ), count( $outline ) ),
            /* translators: %d: number of FAQs */
            sprintf( _n( '%d FAQ', '%d FAQs', count( $faq_items ), 'rankbix-seo' ), count( $faq_items ) ),
            /* translators: %d: number of images */
            sprintf( _n( '%d image', '%d images', $images, 'rankbix-seo' ), $images )
        );
    }

    /** SEO titles score best at 50 to 60 characters: pad a short one with the site name, trim a long one at a word. */
    private static function fit_title( string $t, array $s ): string {
        if ( mb_strlen( $t ) < 50 ) {
            $site = '' !== trim( (string) $s['business'] ) ? trim( (string) $s['business'] ) : get_bloginfo( 'name' );
            if ( '' !== $site && mb_strlen( $t . ' | ' . $site ) <= 60 ) $t .= ' | ' . $site;
        }
        if ( mb_strlen( $t ) > 60 ) {
            $cut = mb_substr( $t, 0, 60 );
            $pos = mb_strrpos( $cut, ' ' );
            $t   = rtrim( $pos > 40 ? mb_substr( $cut, 0, $pos ) : $cut, " |-:" );
        }
        return $t;
    }

    /** The URL should contain the focus keyword; when the AI's slug does not (e.g. it transliterated), use the keyword. */
    private static function keyword_slug( string $slug, string $keyword ): string {
        if ( '' === $keyword ) return $slug;
        $want = str_replace( ' ', '-', mb_strtolower( trim( $keyword ) ) );
        return false !== strpos( mb_strtolower( urldecode( $slug ) ), $want ) ? $slug : sanitize_title( $keyword );
    }

    /**
     * Link the first occurrence of $anchor that is plain text: not inside an existing link or a heading.
     * Returns null when the phrase is not there, so a made-up anchor never produces a link.
     */
    public static function insert_link( string $html, string $anchor, string $url, string $rel = '' ): ?string {
        $parts = preg_split( '/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
        $skip  = 0;
        foreach ( $parts as $i => $part ) {
            if ( '<' === $part[0] ) {
                if ( preg_match( '#^<(a|h[1-6])[\s>]#i', $part ) )   $skip++;
                elseif ( preg_match( '#^</(a|h[1-6])>#i', $part ) ) $skip = max( 0, $skip - 1 );
                continue;
            }
            if ( $skip ) continue;
            $text = html_entity_decode( $part, ENT_QUOTES, 'UTF-8' );
            $pos  = mb_stripos( $text, $anchor );
            if ( false === $pos ) continue;
            $parts[ $i ] = esc_html( mb_substr( $text, 0, $pos ) )
                . '<a href="' . esc_url( $url ) . '"' . ( '' !== $rel ? ' rel="' . esc_attr( $rel ) . '"' : '' ) . '>' . esc_html( mb_substr( $text, $pos, mb_strlen( $anchor ) ) ) . '</a>'
                . esc_html( mb_substr( $text, $pos + mb_strlen( $anchor ) ) );
            return implode( '', $parts );
        }
        return null;
    }

    /** A real, reachable page on another site. Guards against invented URLs. */
    private static function url_works( string $url ): bool {
        if ( ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) return false;
        $host = (string) wp_parse_url( $url, PHP_URL_HOST );
        if ( '' === $host || $host === wp_parse_url( home_url(), PHP_URL_HOST ) ) return false;
        $args = [ 'timeout' => 6, 'redirection' => 3, 'user-agent' => 'Mozilla/5.0 (compatible; RankBixSEO link check)' ];
        $res  = wp_safe_remote_head( $url, $args );
        $code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
        if ( in_array( $code, [ 0, 403, 405, 501 ], true ) ) {
            // Some sites refuse HEAD; a small GET settles it.
            $res  = wp_safe_remote_get( $url, $args + [ 'limit_response_size' => 4096 ] );
            $code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
        }
        return $code >= 200 && $code < 400;
    }

    private static function sources( array &$job ) {
        $plan     = $job['data']['plan'];
        $html     = $job['data']['html'] ?? [];
        $sections = [];
        foreach ( $html as $key => $part ) {
            $sections[] = '[' . $key . '] ' . mb_substr( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $part ) ) ), 0, 600 );
        }
        $prompt = sprintf(
            "The article \"%s\" should cite one trusted external source. Suggest up to 3 real pages that support a specific point in it: official documentation, government or standards bodies, Wikipedia or well-known publications. Give the full https URL of the exact page, one section, and an anchor phrase of 2 to 6 words copied word for word from that section's text. Do not invent URLs; only give pages you are confident exist.\n\nSections:\n%s\n\nReply with JSON only: {\"sources\": [{\"url\": \"https://...\", \"section\": \"section:0\", \"anchor\": \"exact phrase\"}]}",
            $plan['title'],
            implode( "\n", $sections )
        );
        $raw = self::ask( $job, $prompt, [ 'system' => 'You are a careful fact-checking editor. Reply with valid JSON only.', 'json' => true, 'max_tokens' => 600 ] );
        if ( is_wp_error( $raw ) ) return $raw;

        foreach ( array_slice( (array) ( RankBixSEO_AI_Client::parse_json( $raw )['sources'] ?? [] ), 0, 3 ) as $src ) {
            if ( ! is_array( $src ) ) continue;
            $url     = esc_url_raw( trim( (string) ( $src['url'] ?? '' ) ) );
            $section = (string) ( $src['section'] ?? '' );
            $anchor  = trim( (string) ( $src['anchor'] ?? '' ) );
            if ( '' === $url || ! isset( $html[ $section ] ) || mb_strlen( $anchor ) < 3 ) continue;
            $new = self::insert_link( $html[ $section ], $anchor, $url, 'noopener' );
            if ( null === $new || ! self::url_works( $url ) ) continue;
            $job['data']['html'][ $section ] = $new;
            /* translators: %s: website host name */
            return sprintf( __( 'Cited a source on %s (checked that the page exists).', 'rankbix-seo' ), (string) wp_parse_url( $url, PHP_URL_HOST ) );
        }
        return __( 'No suggested source could be verified, so none was added.', 'rankbix-seo' );
    }

    /** Spread inline images evenly, e.g. 1 image in 5 sections goes after section 3. */
    private static function inline_positions( int $sections, int $count ): array {
        $count = min( $count, $sections );
        $out   = [];
        for ( $k = 1; $k <= $count; $k++ ) {
            $out[] = min( $sections - 1, (int) floor( $k * $sections / ( $count + 1 ) ) );
        }
        return array_values( array_unique( $out ) );
    }

    private static function warn_duplicate_keyword( array &$job, string $keyword ): void {
        if ( '' === $keyword ) return;
        $ids = get_posts( [
            'post_type'   => 'any',
            'post_status' => [ 'publish', 'draft', 'future', 'pending' ],
            'numberposts' => 3,
            'fields'      => 'ids',
            'meta_key'    => '_rankbix_seo_focus_keyword', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'meta_value'  => $keyword, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        ] );
        if ( $ids ) {
            RankBixSEO_AI_Jobs::log( $job, 'warning', sprintf(
                /* translators: %s: list of post titles */
                __( 'This focus keyword is already used by: %s. Two posts targeting the same keyword can compete with each other in search.', 'rankbix-seo' ),
                implode( ', ', array_map( static fn( $id ) => '"' . get_the_title( $id ) . '"', $ids ) )
            ) );
        }
    }

    private static function words_per_section( array $s, int $sections ): int {
        return max( 120, (int) round( ( (int) $s['words'] - 220 ) / max( 1, $sections ) ) );
    }

    public static function brief( array $job ): string {
        $s    = self::settings( $job );
        $plan = $job['data']['plan'];
        return RankBixSEO_AI_Content::brief( $s, $plan['title'], (string) $job['keyword'], $plan['category'] );
    }

    private static function write_part( array &$job, string $part ) {
        $plan    = $job['data']['plan'];
        $outline = implode( '; ', wp_list_pluck( $plan['outline'], 'h2' ) );
        $prompt  = 'intro' === $part
            ? sprintf( "Write the introduction for the article \"%s\" (about 100 words, one or two short paragraphs). Use the focus keyword \"%s\" naturally in the first sentence and tell the reader what they will learn. The article then covers: %s. Do not add a heading.\n%s", $plan['title'], $job['keyword'], $outline, self::FORMAT_RULE )
            : sprintf( "Write a short conclusion for the article \"%s\" (about 100 words) that sums up the key points (%s) and gives the reader one clear next step. Do not add a heading.\n%s", $plan['title'], $outline, self::FORMAT_RULE );

        $html = self::ask( $job, $prompt, [ 'system' => self::brief( $job ), 'max_tokens' => 700 ] );
        if ( is_wp_error( $html ) ) return $html;
        $html = self::clean_html( $html );
        if ( self::word_count( $html ) < 25 ) {
            return new WP_Error( 'rankbix_ai_short', __( 'The AI answer was too short.', 'rankbix-seo' ) );
        }
        $job['data']['html'][ $part ] = $html;
        return true;
    }

    private static function write_section( array &$job, int $i ) {
        $s       = self::settings( $job );
        $plan    = $job['data']['plan'];
        $sec     = $plan['outline'][ $i ] ?? null;
        if ( ! $sec ) return new WP_Error( 'rankbix_ai_fatal', 'Missing section ' . $i );
        $others  = array_diff_key( wp_list_pluck( $plan['outline'], 'h2' ), [ $i => true ] );
        $words   = self::words_per_section( $s, count( $plan['outline'] ) );
        $points  = $sec['points'] ? "\n- " . implode( "\n- ", $sec['points'] ) : '';

        $prompt = sprintf(
            "Write section %d of %d for the article \"%s\".\nThe section heading is \"%s\". It is already added as an H2, so do not repeat it.\nCover:%s\nOther sections cover these topics, so do not repeat them: %s.\nLength: about %d words. Use the focus keyword \"%s\" only where it reads naturally.\n%s",
            $i + 1,
            count( $plan['outline'] ),
            $plan['title'],
            $sec['h2'],
            $points,
            implode( '; ', $others ),
            $words,
            $job['keyword'],
            self::FORMAT_RULE
        );

        $html = self::ask( $job, $prompt, [ 'system' => self::brief( $job ), 'max_tokens' => min( 4000, max( 900, $words * 3 ) ) ] );
        if ( is_wp_error( $html ) ) return $html;
        $html = self::clean_html( $html );
        if ( self::word_count( $html ) < 40 ) {
            return new WP_Error( 'rankbix_ai_short', __( 'The AI answer was too short.', 'rankbix-seo' ) );
        }
        $job['data']['html'][ 'section:' . $i ] = $html;
        return true;
    }

    /** Words in any script. Languages written without spaces (Chinese, Japanese, Thai) are counted as roughly 2 characters per word. */
    public static function word_count( string $html ): int {
        return RankBixSEO_ContentExtract::word_count( $html );
    }

    /** Keep only simple formatting. Anything the model adds beyond that is stripped. */
    public static function clean_html( string $html, ?array $allowed = null ): string {
        $html = (string) preg_replace( '/^```(?:html)?\s*|\s*```$/i', '', trim( $html ) );
        $html = (string) preg_replace( '#<(script|style|iframe|noscript)\b[^>]*>.*?</\1>#is', '', $html );
        $html = (string) preg_replace( '#<(/?)h[12](\s[^>]*)?>#i', '<$1h3>', $html );
        if ( false === strpos( $html, '<' ) ) {
            $paras = array_filter( array_map( 'trim', preg_split( "/\n\s*\n/", $html ) ) );
            $html  = '<p>' . implode( '</p><p>', array_map( 'esc_html', $paras ) ) . '</p>';
        }
        return trim( wp_kses( $html, $allowed ?? self::ALLOWED_HTML ) );
    }

    private static function image( array &$job, string $step ) {
        $s        = self::settings( $job );
        $plan     = $job['data']['plan'];
        $primary  = RankBixSEO_AI_Content::image_provider( $s );
        if ( '' === $primary ) return __( 'Skipped: no image provider is set up.', 'rankbix-seo' );

        if ( 'image:featured' === $step ) {
            $desc = $plan['featured_image'];
            $alt  = $plan['image_alt'];
        } else {
            $i    = (int) substr( $step, strlen( 'image:inline:' ) );
            $sec  = $plan['outline'][ $i ] ?? [ 'h2' => $plan['title'], 'image' => '' ];
            $desc = '' !== $sec['image'] ? $sec['image'] : $sec['h2'];
            $alt  = $sec['h2'];
        }
        if ( '' !== $job['keyword'] && false === stripos( $alt, $job['keyword'] ) ) {
            $alt = $job['keyword'] . ': ' . $alt;
        }
        $alt    = mb_substr( $alt, 0, 125 );
        $prompt = trim( $desc ) . ' Style: ' . trim( (string) $s['image_style'] ) . ' No text, letters, logos or watermarks in the image.';

        $pool  = array_values( array_filter( array_keys( RankBixSEO_AI_Client::image_providers() ), [ 'RankBixSEO_AI_Client', 'is_configured' ] ) );
        $img   = null;
        $first       = null;
        $primary_err = null;
        foreach ( self::chain( $job, 'image', $primary, $pool, (string) $s['backup'] ) as $provider ) {
            // A custom image model name only applies to the chosen provider; backups use their own default.
            $model = $provider === $primary ? (string) $s['image_model'] : '';
            $img   = RankBixSEO_AI_Client::image( $provider, $prompt, [ 'model' => $model, 'aspect' => 'landscape', 'timeout' => 120 ] );
            if ( ! is_wp_error( $img ) ) {
                if ( $provider !== $primary ) self::note_switch( $job, $primary, $primary_err, $provider );
                break;
            }
            if ( $provider === $primary && ! self::switchable( $img ) ) break;
            if ( $provider === $primary ) $primary_err = $img;
            self::cool_down( $job, 'image', $provider, $img );
            $first = $first ?: $img;
        }
        if ( is_wp_error( $img ) ) return $primary_err ?: ( $first ?: $img );

        $att = self::store_image( $img, $plan['slug'] . '-' . str_replace( [ 'image:', ':' ], [ '', '-' ], $step ), $alt, $plan['title'], (int) $job['id'] );
        if ( is_wp_error( $att ) ) return $att;

        $job['data']['images'][ $step ] = [ 'id' => $att, 'alt' => $alt ];
        $job['data']['last_model']      = RankBixSEO_AI_Client::label( $provider ) . ' ' . ( '' !== $model ? $model : RankBixSEO_AI_Client::image_model( $provider ) );
        /* translators: %d: attachment ID */
        return sprintf( __( 'Image saved to the Media Library (ID %d).', 'rankbix-seo' ), $att );
    }

    /** Save as a web-friendly JPEG (max 1600px) instead of the provider's large PNG. */
    private static function store_image( array $img, string $name, string $alt, string $title, int $job_id ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = wp_tempnam( 'rankbix-ai' );
        if ( ! $tmp || false === file_put_contents( $tmp, $img['bytes'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            return new WP_Error( 'rankbix_ai_image', __( 'Could not write the image to a temporary file.', 'rankbix-seo' ) );
        }
        if ( ! wp_getimagesize( $tmp ) ) {
            wp_delete_file( $tmp );
            return new WP_Error( 'rankbix_ai_image', __( 'The image provider did not return a valid image.', 'rankbix-seo' ) );
        }

        $path = $tmp;
        $ext  = 'image/jpeg' === $img['mime'] ? 'jpg' : 'png';
        $ed   = wp_get_image_editor( $tmp );
        if ( ! is_wp_error( $ed ) ) {
            $ed->resize( 1600, 1600, false );
            $ed->set_quality( 82 );
            $saved = $ed->save( $tmp . '.jpg', 'image/jpeg' );
            if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) ) {
                $path = $saved['path'];
                $ext  = 'jpg';
            }
        }

        $file = [ 'name' => sanitize_file_name( $name . '.' . $ext ), 'tmp_name' => $path ];
        $id   = media_handle_sideload( $file, 0, $title );
        foreach ( [ $tmp, $tmp . '.jpg' ] as $f ) {
            if ( file_exists( $f ) ) wp_delete_file( $f );
        }
        if ( is_wp_error( $id ) ) return $id;

        update_post_meta( $id, '_wp_attachment_image_alt', $alt );
        update_post_meta( $id, '_rankbix_seo_ai_job', $job_id );
        return (int) $id;
    }

    private static function save( array &$job ) {
        $s      = self::settings( $job );
        $plan   = $job['data']['plan'];
        $html   = $job['data']['html'] ?? [];
        $images = $job['data']['images'] ?? [];

        $blocks = [ self::blocks( $html['intro'] ?? '' ) ];
        foreach ( $plan['outline'] as $i => $sec ) {
            $blocks[] = self::heading( 2, $sec['h2'] );
            $blocks[] = self::blocks( $html[ 'section:' . $i ] ?? '' );
            if ( ! empty( $images[ 'image:inline:' . $i ]['id'] ) ) {
                $blocks[] = self::image_block( (int) $images[ 'image:inline:' . $i ]['id'], $images[ 'image:inline:' . $i ]['alt'] );
            }
        }
        if ( $plan['faq'] ) {
            $blocks[] = self::heading( 2, $plan['faq_heading'] );
            foreach ( $plan['faq'] as $f ) {
                $blocks[] = self::heading( 3, $f['q'] );
                $blocks[] = self::paragraph( esc_html( $f['a'] ) );
            }
        }
        if ( ! empty( $html['conclusion'] ) ) {
            $blocks[] = self::heading( 2, $plan['conclusion_heading'] );
            $blocks[] = self::blocks( $html['conclusion'] );
        }

        $cat_id = (int) $s['category'];
        if ( ! $cat_id && '' !== $plan['category'] ) {
            $term   = get_term_by( 'name', $plan['category'], 'category' );
            $cat_id = $term ? (int) $term->term_id : 0;
        }

        $postarr = [
            'post_title'   => $plan['title'],
            'post_name'    => $plan['slug'],
            'post_content' => implode( "\n\n", array_filter( $blocks ) ),
            'post_excerpt' => $plan['excerpt'],
            // Pro can send drafts for review or schedule them; the free plugin always saves drafts.
            'post_status'  => (string) apply_filters( 'rankbix_seo_ai_post_status', 'draft', $job ),
            'post_type'    => 'post',
            'post_author'  => (int) $job['user_id'] ?: get_current_user_id(),
            'tags_input'   => $plan['tags'],
        ];
        if ( $cat_id ) $postarr['post_category'] = [ $cat_id ];
        if ( $job['post_id'] && get_post( $job['post_id'] ) ) $postarr['ID'] = (int) $job['post_id'];
        $post_date = (string) apply_filters( 'rankbix_seo_ai_post_date', '', $job );
        if ( '' !== $post_date ) {
            $postarr['post_date']     = $post_date;
            $postarr['post_date_gmt'] = get_gmt_from_date( $post_date );
        }
        if ( ! in_array( $postarr['post_status'], [ 'draft', 'pending', 'future' ], true ) ) $postarr['post_status'] = 'draft';

        $post_id = wp_insert_post( wp_slash( $postarr ), true );
        if ( is_wp_error( $post_id ) ) return $post_id;
        $job['post_id'] = (int) $post_id;

        update_post_meta( $post_id, '_rankbix_seo_title', $plan['seo_title'] );
        update_post_meta( $post_id, '_rankbix_seo_description', $plan['meta_description'] );
        update_post_meta( $post_id, '_rankbix_seo_focus_keyword', (string) $job['keyword'] );
        update_post_meta( $post_id, '_rankbix_seo_faq', $plan['faq'] );
        update_post_meta( $post_id, '_rankbix_seo_ai_generated', 1 );
        update_post_meta( $post_id, '_rankbix_seo_ai_job', (int) $job['id'] );

        foreach ( $images as $step => $img ) {
            if ( empty( $img['id'] ) ) continue;
            if ( ! get_post( (int) $img['id'] ) ) {
                // The image was cleaned up while the job was stopped (e.g. a retry days later).
                RankBixSEO_AI_Jobs::log( $job, 'warning', sprintf(
                    /* translators: %s: step description */
                    __( '%s: the image is no longer in the Media Library, so the post was saved without it.', 'rankbix-seo' ),
                    self::label( $step, $job )
                ) );
                $job['data']['skipped'][ $step ] = __( 'Image removed from the Media Library before the post was saved.', 'rankbix-seo' );
                continue;
            }
            wp_update_post( [ 'ID' => (int) $img['id'], 'post_parent' => $post_id ] );
            if ( 'image:featured' === $step ) set_post_thumbnail( $post_id, (int) $img['id'] );
        }

        $score = RankBixSEO_Meta::store_score( (int) $post_id ); // the same score the posts list shows
        $job['data']['score'] = $score;

        /* translators: 1: post ID, 2: SEO score */
        // By reference so listeners (e.g. the Pro review email) can add to the job log.
        do_action_ref_array( 'rankbix_seo_ai_post_saved', [ (int) $post_id, &$job ] );
        $labels = [
            'draft'   => __( 'Draft saved', 'rankbix-seo' ),
            'pending' => __( 'Saved for review', 'rankbix-seo' ),
            'future'  => __( 'Scheduled', 'rankbix-seo' ),
        ];
        /* translators: 1: what happened, 2: post ID, 3: SEO score */
        return sprintf( __( '%1$s (ID %2$d). SEO score %3$d/100.', 'rankbix-seo' ), $labels[ get_post_status( $post_id ) ] ?? $labels['draft'], $post_id, $score );
    }

    /* ---- Gutenberg block markup ---------------------------------------- */

    public static function heading( int $level, string $text ): string {
        $attrs = 2 === $level ? '' : ' {"level":' . $level . '}';
        return "<!-- wp:heading{$attrs} -->\n<h{$level} class=\"wp-block-heading\">" . esc_html( $text ) . "</h{$level}>\n<!-- /wp:heading -->";
    }

    public static function paragraph( string $inner ): string {
        return "<!-- wp:paragraph -->\n<p>{$inner}</p>\n<!-- /wp:paragraph -->";
    }

    /**
     * An image block. $src keeps the size the original post used (default: the "large" size); $href keeps a
     * link around the image.
     */
    private static function image_block( int $id, string $alt, string $src = '', string $href = '' ): string {
        $sized = '' === $src;
        if ( $sized ) $src = (string) wp_get_attachment_image_url( $id, 'large' );
        if ( '' === $src ) return '';
        $attrs = [ 'id' => $id ];
        if ( $sized ) $attrs['sizeSlug'] = 'large';
        $attrs['linkDestination'] = '' !== $href ? 'custom' : 'none';
        $img = '<img src="' . esc_url( $src ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . $id . '"/>';
        if ( '' !== $href ) $img = '<a href="' . esc_url( $href ) . '">' . $img . '</a>';
        return '<!-- wp:image ' . wp_json_encode( $attrs ) . ' -->' . "\n"
            . '<figure class="wp-block-image' . ( $sized ? ' size-large' : '' ) . '">' . $img . '</figure>' . "\n"
            . '<!-- /wp:image -->';
    }

    /** A heading block that keeps inline formatting and links (already limited by clean_html()). */
    private static function heading_html( int $level, string $inner ): string {
        $attrs = 2 === $level ? '' : ' {"level":' . $level . '}';
        return "<!-- wp:heading{$attrs} -->\n<h{$level} class=\"wp-block-heading\">" . $inner . "</h{$level}>\n<!-- /wp:heading -->";
    }

    /** Convert cleaned HTML into native blocks so the post is editable block by block. */
    public static function blocks( string $html ): string {
        if ( '' === trim( $html ) ) return '';
        $doc  = new DOMDocument();
        $prev = libxml_use_internal_errors( true );
        $doc->loadHTML( '<?xml encoding="utf-8" ?><div id="rbx-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
        libxml_clear_errors();
        libxml_use_internal_errors( $prev );
        $root = $doc->getElementById( 'rbx-root' );
        if ( ! $root ) return self::paragraph( esc_html( wp_strip_all_tags( $html ) ) );

        $inner = static function ( DOMNode $node ) use ( $doc ): string {
            $out = '';
            foreach ( $node->childNodes as $child ) $out .= $doc->saveHTML( $child );
            return trim( $out );
        };

        $out = [];
        foreach ( $root->childNodes as $node ) {
            if ( XML_TEXT_NODE === $node->nodeType ) {
                $t = trim( $node->textContent );
                if ( '' !== $t ) $out[] = self::paragraph( esc_html( $t ) );
                continue;
            }
            if ( XML_ELEMENT_NODE !== $node->nodeType ) continue;
            $tag = strtolower( $node->nodeName );
            if ( 'p' === $tag ) {
                $c = $inner( $node );
                if ( '' !== $c ) $out[] = self::paragraph( $c );
            } elseif ( in_array( $tag, [ 'h3', 'h4' ], true ) ) {
                // Links and bold/italic in a heading are kept (textContent dropped them).
                $c = $inner( $node );
                if ( '' !== $c ) $out[] = self::heading_html( (int) substr( $tag, 1 ), $c );
            } elseif ( in_array( $tag, [ 'ul', 'ol' ], true ) ) {
                $list = self::list_block( $node, $doc );
                if ( '' !== $list ) $out[] = $list;
            } elseif ( 'blockquote' === $tag ) {
                // A quote stays a quote block, with its links (it became a plain paragraph without them).
                $paras = [];
                foreach ( $node->childNodes as $child ) {
                    $c = XML_ELEMENT_NODE === $child->nodeType && 'p' === strtolower( $child->nodeName ) ? $inner( $child ) : trim( (string) $doc->saveHTML( $child ) );
                    if ( '' !== trim( wp_strip_all_tags( $c ) ) ) $paras[] = self::paragraph( $c );
                }
                if ( $paras ) $out[] = "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . implode( "\n\n", $paras ) . "</blockquote>\n<!-- /wp:quote -->";
            } elseif ( in_array( $tag, [ 'figure', 'img', 'a' ], true ) ) {
                $img = 'img' === $tag ? $node : $node->getElementsByTagName( 'img' )->item( 0 );
                if ( $img instanceof DOMElement && '' !== $img->getAttribute( 'src' ) ) {
                    // A link around the image (<a><img></a>, or inside the figure) is kept.
                    $link  = 'a' === $tag ? $node : ( $img->parentNode instanceof DOMElement && 'a' === strtolower( $img->parentNode->nodeName ) ? $img->parentNode : null );
                    $href  = $link instanceof DOMElement ? $link->getAttribute( 'href' ) : '';
                    $id    = preg_match( '/wp-image-(\d+)/', $img->getAttribute( 'class' ), $m ) ? (int) $m[1] : 0;
                    $cap   = 'figure' === $tag ? $node->getElementsByTagName( 'figcaption' )->item( 0 ) : null;
                    $cap   = $cap ? '<figcaption class="wp-element-caption">' . $inner( $cap ) . '</figcaption>' : '';
                    $plain = '<img src="' . esc_url( $img->getAttribute( 'src' ) ) . '" alt="' . esc_attr( $img->getAttribute( 'alt' ) ) . '"/>';
                    if ( '' !== $href ) $plain = '<a href="' . esc_url( $href ) . '">' . $plain . '</a>';
                    $block = $id
                        // The image's own src: an existing post keeps the size it used.
                        ? self::image_block( $id, $img->getAttribute( 'alt' ), $img->getAttribute( 'src' ), $href )
                        : '<!-- wp:image' . ( '' !== $href ? ' {"linkDestination":"custom"}' : '' ) . " -->\n<figure class=\"wp-block-image\">" . $plain . "</figure>\n<!-- /wp:image -->";
                    // Keep the caption inside the figure.
                    $out[] = '' !== $cap ? str_replace( '</figure>', $cap . '</figure>', $block ) : $block;
                } elseif ( 'a' === $tag ) {
                    $c = trim( (string) $doc->saveHTML( $node ) );
                    if ( '' !== trim( wp_strip_all_tags( $c ) ) ) $out[] = self::paragraph( $c ); // a bare link keeps its link
                }
            } else {
                $c = trim( wp_strip_all_tags( $inner( $node ) ) );
                if ( '' !== $c ) $out[] = self::paragraph( esc_html( $c ) );
            }
        }
        return implode( "\n\n", $out );
    }

    /** A list block; a list inside an item becomes a nested list block in that item (valid block markup). */
    private static function list_block( DOMElement $list, DOMDocument $doc ): string {
        $tag   = strtolower( $list->nodeName );
        $items = '';
        foreach ( $list->childNodes as $li ) {
            if ( XML_ELEMENT_NODE !== $li->nodeType || 'li' !== strtolower( $li->nodeName ) ) continue;
            $text   = '';
            $nested = '';
            foreach ( $li->childNodes as $child ) {
                if ( $child instanceof DOMElement && in_array( strtolower( $child->nodeName ), [ 'ul', 'ol' ], true ) ) {
                    $nested .= self::list_block( $child, $doc );
                } else {
                    $text .= $doc->saveHTML( $child );
                }
            }
            $items .= "<!-- wp:list-item -->\n<li>" . trim( $text ) . ( '' !== $nested ? $nested : '' ) . "</li>\n<!-- /wp:list-item -->\n";
        }
        if ( '' === $items ) return '';
        return '<!-- wp:list' . ( 'ol' === $tag ? ' {"ordered":true}' : '' ) . " -->\n<{$tag} class=\"wp-block-list\">" . $items . "</{$tag}>\n<!-- /wp:list -->";
    }
}
