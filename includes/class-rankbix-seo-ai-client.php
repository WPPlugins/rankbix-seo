<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Single entry point for every AI provider call made by Rank Bix (free and pro).
 */
class RankBixSEO_AI_Client {

    const CUSTOM_URL_OPTION = 'rankbix_seo_custom_ai_url';
    const MODELS_CACHE_TTL  = 6 * HOUR_IN_SECONDS;
    const MAX_FALLBACKS     = 4;

    public static function providers(): array {
        return [
            'openai' => [
                'label'        => 'OpenAI',
                'option'       => 'rankbix_seo_openai_key',
                'constant'     => 'RANKBIX_SEO_OPENAI_KEY',
                'model'        => 'gpt-4o-mini',
                'vision_model' => 'gpt-4o-mini',
            ],
            'claude' => [
                'label'        => 'Claude',
                'option'       => 'rankbix_seo_anthropic_key',
                'constant'     => 'RANKBIX_SEO_ANTHROPIC_KEY',
                'model'        => 'claude-haiku-4-5-20251001',
                'vision_model' => 'claude-haiku-4-5-20251001',
            ],
            'gemini' => [
                'label'        => 'Gemini',
                'option'       => 'rankbix_seo_gemini_key',
                'constant'     => 'RANKBIX_SEO_GEMINI_KEY',
                // gemini-2.0-flash was retired on 1 June 2026. Flash-Lite does not spend the answer budget on
                // "thinking", so short answers (titles, alt text) are not cut off. A retired default is replaced
                // automatically from the provider's model list (see text() and vision()).
                'model'        => 'gemini-2.5-flash-lite',
                'vision_model' => 'gemini-2.5-flash-lite',
            ],
            'groq' => [
                'label'        => 'Groq',
                'option'       => 'rankbix_seo_groq_key',
                'constant'     => 'RANKBIX_SEO_GROQ_KEY',
                'model'        => 'llama-3.1-8b-instant',
                'vision_model' => 'meta-llama/llama-4-scout-17b-16e-instruct', // llama-3.2-11b-vision-preview was decommissioned in 2025
            ],
            'cohere' => [
                'label'        => 'Cohere',
                'option'       => 'rankbix_seo_cohere_key',
                'constant'     => 'RANKBIX_SEO_COHERE_KEY',
                'model'        => 'command-r',
                'vision_model' => '',
            ],
            'custom' => [
                'label'        => __( 'OpenAI-compatible', 'rankbix-seo' ),
                'option'       => 'rankbix_seo_custom_ai_key',
                'constant'     => 'RANKBIX_SEO_CUSTOM_AI_KEY',
                'model'        => '',
                'vision_model' => '',
            ],
        ];
    }

    /** Settings > Tools privacy switch. Defaults to allowed, matching the checkbox shown to users. */
    public static function may_send_content(): bool {
        return 1 === (int) get_option( 'rankbix_seo_ai_send_content', 1 );
    }

    public static function exists( string $provider ): bool {
        return isset( self::providers()[ $provider ] );
    }

    public static function label( string $provider ): string {
        return self::providers()[ $provider ]['label'] ?? ucfirst( $provider );
    }

    public static function key_is_constant( string $provider ): bool {
        $p = self::providers()[ $provider ] ?? null;
        return $p && defined( $p['constant'] ) && '' !== trim( (string) constant( $p['constant'] ) );
    }

    public static function api_key( string $provider ): string {
        $p = self::providers()[ $provider ] ?? null;
        if ( ! $p ) return '';
        if ( self::key_is_constant( $provider ) ) return trim( (string) constant( $p['constant'] ) );
        return trim( (string) get_option( $p['option'], '' ) );
    }

    public static function custom_base_url(): string {
        return untrailingslashit( trim( (string) get_option( self::CUSTOM_URL_OPTION, '' ) ) );
    }

    public static function is_configured( string $provider ): bool {
        if ( ! self::exists( $provider ) ) return false;
        // Local servers such as Ollama accept requests without a key.
        if ( 'custom' === $provider ) return '' !== self::custom_base_url() && '' !== self::model( 'custom' );
        return '' !== self::api_key( $provider );
    }

    /** @return string[] Configured provider slugs, in providers() order. */
    public static function configured(): array {
        return array_values( array_filter( array_keys( self::providers() ), [ __CLASS__, 'is_configured' ] ) );
    }

    /** Model actually used by the last successful text() call. */
    private static $last_model = '';

    public static function last_model(): string {
        return self::$last_model;
    }

    private static function saved_model( string $provider ): string {
        return trim( (string) get_option( 'rankbix_seo_ai_model_' . $provider, '' ) );
    }

    /** The user's preferred model, else a working replacement for a retired default, else the built-in default. */
    public static function model( string $provider ): string {
        $saved = self::saved_model( $provider );
        if ( '' !== $saved ) return $saved;
        $working = (string) get_transient( 'rankbix_seo_ai_default_' . $provider );
        return '' !== $working ? $working : (string) ( self::providers()[ $provider ]['model'] ?? '' );
    }

    public static function missing_key_error( string $provider ): WP_Error {
        return new WP_Error(
            'rankbix_ai_no_key',
            sprintf(
                /* translators: %s: AI provider name */
                __( '%s is not set up. Add an API key in Rank Bix SEO > Settings > Tools.', 'rankbix-seo' ),
                self::label( $provider )
            )
        );
    }

    /**
     * Send a text prompt and return the model's reply.
     *
     * Args: model, system, max_tokens, temperature, timeout, json (bool),
     * schema (string[] of required JSON keys, used by Gemini), fallback (bool: retry other models on a model error).
     *
     * @return string|WP_Error
     */
    public static function text( string $provider, string $prompt, array $args = [] ) {
        $args = wp_parse_args( $args, [
            'model'       => '',
            'system'      => '',
            'max_tokens'  => 400,
            'temperature' => 0.7,
            'timeout'     => 30,
            'json'        => false,
            'schema'      => [],
            'fallback'    => false,
        ] );

        if ( ! self::exists( $provider ) ) {
            return new WP_Error( 'rankbix_ai_unknown', __( 'Unknown AI provider.', 'rankbix-seo' ) );
        }
        if ( ! self::is_configured( $provider ) ) {
            return self::missing_key_error( $provider );
        }

        // No explicit or saved model means we are on a built-in default, which providers retire over time.
        $on_default = '' === $args['model'] && '' === self::saved_model( $provider );
        $model      = '' !== $args['model'] ? $args['model'] : self::model( $provider );
        $result     = self::request_text( $provider, $model, $prompt, $args );
        if ( ! is_wp_error( $result ) ) self::$last_model = $model;

        if ( is_wp_error( $result ) && self::is_model_error( $result ) ) {
            $available = self::list_models( $provider );
            if ( $args['fallback'] || $on_default ) {
                $tries = 0;
                foreach ( self::fallback_candidates( $available ) as $try ) {
                    if ( $try === $model ) continue;
                    if ( ++$tries > self::MAX_FALLBACKS ) break;
                    $retry = self::request_text( $provider, $try, $prompt, $args );
                    if ( ! is_wp_error( $retry ) ) {
                        self::$last_model = $try;
                        if ( $on_default ) set_transient( 'rankbix_seo_ai_default_' . $provider, $try, WEEK_IN_SECONDS );
                        return $retry;
                    }
                }
            }
            $result->add_data( [ 'status' => $result->get_error_data()['status'] ?? 0, 'available_models' => $available ] );
        }

        return $result;
    }

    /**
     * Send an image plus a prompt to a vision-capable model.
     *
     * @return string|WP_Error
     */
    public static function vision( string $provider, string $image_url, string $prompt, array $args = [] ) {
        $args = wp_parse_args( $args, [ 'max_tokens' => 150, 'timeout' => 15, 'image_timeout' => 8 ] );

        if ( ! self::is_configured( $provider ) ) return self::missing_key_error( $provider );

        $default = 'custom' === $provider ? self::model( 'custom' ) : (string) ( self::providers()[ $provider ]['vision_model'] ?? '' );
        if ( '' === $default ) {
            return new WP_Error( 'rankbix_ai_no_vision', sprintf(
                /* translators: %s: AI provider name */
                __( '%s does not support image input.', 'rankbix-seo' ),
                self::label( $provider )
            ) );
        }
        // Providers retire vision models too: use a replacement found earlier, and look for one when the
        // model is rejected (before, a retired model made every alt text request fail).
        $model   = self::vision_model( $provider );
        $result  = self::request_vision( $provider, $model, $image_url, $prompt, $args );
        if ( ! is_wp_error( $result ) || 'custom' === $provider || ! self::is_model_error( $result ) ) return $result;

        $tries = 0;
        foreach ( self::vision_candidates( $provider, self::list_models( $provider ) ) as $try ) {
            if ( $try === $model ) continue;
            if ( ++$tries > self::MAX_FALLBACKS ) break;
            $retry = self::request_vision( $provider, $try, $image_url, $prompt, $args );
            if ( ! is_wp_error( $retry ) ) {
                set_transient( 'rankbix_seo_ai_vision_' . $provider, $try, WEEK_IN_SECONDS );
                return $retry;
            }
        }
        return $result;
    }

    /** The vision model in use: a replacement found earlier, else the built-in one. */
    public static function vision_model( string $provider ): string {
        if ( 'custom' === $provider ) return self::model( 'custom' );
        $working = (string) get_transient( 'rankbix_seo_ai_vision_' . $provider );
        return '' !== $working ? $working : (string) ( self::providers()[ $provider ]['vision_model'] ?? '' );
    }

    /** Models of this provider that read images: every Gemini model, GPT-4o/4.1/5 family, Llama 4 on Groq. */
    private static function vision_candidates( string $provider, array $ids ): array {
        $pattern = [
            'gemini' => '/^(?:models\/)?gemini-\d/i',
            'openai' => '/^gpt-(?:4o|4\.1|5)/i',
            'groq'   => '/llama-4|vision/i',
            'claude' => '/^claude-/i',
        ][ $provider ] ?? '';
        if ( '' === $pattern ) return [];
        $ids = array_values( array_filter( $ids, static fn( $id ) => (bool) preg_match( $pattern, $id ) ) );
        return self::fallback_candidates( array_merge( $ids, [] ) ) ?: $ids;
    }

    /** One vision request with a given model. @return string|WP_Error */
    private static function request_vision( string $provider, string $model, string $image_url, string $prompt, array $args ) {
        $key = self::api_key( $provider );

        switch ( $provider ) {
            case 'claude':
                return self::post_claude( $key, [
                    'model'      => $model,
                    'max_tokens' => $args['max_tokens'],
                    'messages'   => [ [ 'role' => 'user', 'content' => [
                        [ 'type' => 'image', 'source' => [ 'type' => 'url', 'url' => $image_url ] ],
                        [ 'type' => 'text', 'text' => $prompt ],
                    ] ] ],
                ], $args['timeout'] );

            case 'gemini':
                // Gemini needs inline image bytes; it cannot fetch arbitrary URLs.
                $img = wp_remote_get( $image_url, [ 'timeout' => $args['image_timeout'] ] );
                if ( is_wp_error( $img ) ) return $img;
                $bytes = wp_remote_retrieve_body( $img );
                if ( '' === $bytes ) return new WP_Error( 'rankbix_ai_image', __( 'Could not read the image.', 'rankbix-seo' ) );
                $mime = (string) strtok( (string) ( wp_remote_retrieve_header( $img, 'content-type' ) ?: 'image/jpeg' ), ';' );
                return self::post_gemini( $key, $model, [
                    'contents'         => [ [ 'parts' => [
                        [ 'inlineData' => [ 'mimeType' => $mime, 'data' => base64_encode( $bytes ) ] ],
                        [ 'text' => $prompt ],
                    ] ] ],
                    'generationConfig' => [ 'maxOutputTokens' => $args['max_tokens'], 'temperature' => 0.7 ],
                ], $args['timeout'] );

            case 'openai':
            case 'groq':
            case 'custom':
                $body = [
                    'model'    => $model,
                    'messages' => [ [ 'role' => 'user', 'content' => [
                        [ 'type' => 'image_url', 'image_url' => [ 'url' => $image_url ] ],
                        [ 'type' => 'text', 'text' => $prompt ],
                    ] ] ],
                ];
                $body[ 'openai' === $provider ? 'max_completion_tokens' : 'max_tokens' ] = $args['max_tokens'];
                return self::post_openai_style( $provider, $key, $body, $args['timeout'] );
        }

        return new WP_Error( 'rankbix_ai_no_vision', __( 'This provider does not support image input.', 'rankbix-seo' ) );
    }

    /** @return array<string,string> Image-capable providers => default image model. */
    public static function image_providers(): array {
        return [
            'openai' => 'gpt-image-1',
            'gemini' => 'gemini-2.5-flash-image',
        ];
    }

    public static function image_model( string $provider ): string {
        return (string) ( self::image_providers()[ $provider ] ?? '' );
    }

    /**
     * Generate one image. Args: model, aspect ('landscape'|'square'|'portrait'), timeout.
     *
     * @return array{bytes:string,mime:string}|WP_Error
     */
    public static function image( string $provider, string $prompt, array $args = [] ) {
        $args = wp_parse_args( $args, [ 'model' => '', 'aspect' => 'landscape', 'timeout' => 90 ] );

        if ( ! isset( self::image_providers()[ $provider ] ) ) {
            return new WP_Error( 'rankbix_ai_no_image', sprintf(
                /* translators: %s: AI provider name */
                __( '%s cannot generate images.', 'rankbix-seo' ),
                self::label( $provider )
            ) );
        }
        if ( ! self::is_configured( $provider ) ) return self::missing_key_error( $provider );

        $model = '' !== $args['model'] ? $args['model'] : self::image_model( $provider );
        $key   = self::api_key( $provider );

        if ( 'openai' === $provider ) {
            $sizes = [ 'landscape' => '1536x1024', 'square' => '1024x1024', 'portrait' => '1024x1536' ];
            $resp  = self::post( 'https://api.openai.com/v1/images/generations', [ 'Authorization' => 'Bearer ' . $key ], [
                'model'  => $model,
                'prompt' => $prompt,
                'size'   => $sizes[ $args['aspect'] ] ?? $sizes['landscape'],
                'n'      => 1,
            ], $args['timeout'], 'openai' );
            if ( is_wp_error( $resp ) ) return $resp;
            $b64 = (string) ( $resp['data'][0]['b64_json'] ?? '' );
            return '' !== $b64
                ? [ 'bytes' => (string) base64_decode( $b64 ), 'mime' => 'image/png' ]
                : new WP_Error( 'rankbix_ai_empty', __( 'OpenAI returned no image. Please try again.', 'rankbix-seo' ) );
        }

        $ratios = [ 'landscape' => '16:9', 'square' => '1:1', 'portrait' => '3:4' ];
        $url    = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
        $resp   = self::post( $url, [ 'X-Goog-Api-Key' => $key ], [
            'contents'         => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ],
            'generationConfig' => [
                'responseModalities' => [ 'IMAGE' ],
                'imageConfig'        => [ 'aspectRatio' => $ratios[ $args['aspect'] ] ?? $ratios['landscape'] ],
            ],
        ], $args['timeout'], 'gemini' );
        if ( is_wp_error( $resp ) ) return $resp;
        foreach ( (array) ( $resp['candidates'][0]['content']['parts'] ?? [] ) as $part ) {
            if ( ! empty( $part['inlineData']['data'] ) ) {
                return [ 'bytes' => (string) base64_decode( $part['inlineData']['data'] ), 'mime' => (string) ( $part['inlineData']['mimeType'] ?? 'image/png' ) ];
            }
        }
        return new WP_Error( 'rankbix_ai_empty', __( 'Gemini returned no image. Please try again.', 'rankbix-seo' ) );
    }

    /**
     * Cheap round trip to confirm the key and model work.
     *
     * @return array{model:string,ms:int}|WP_Error
     */
    public static function test( string $provider ) {
        $start     = microtime( true );
        $requested = self::model( $provider );
        self::$last_model = '';
        $result    = self::text( $provider, 'Reply with the single word OK.', [ 'max_tokens' => 64, 'timeout' => 20, 'fallback' => true ] );
        // A reasoning model may spend its small token budget thinking and return nothing; the key and model still worked.
        if ( is_wp_error( $result ) && 'rankbix_ai_empty' !== $result->get_error_code() ) return $result;
        $used = '' !== self::$last_model ? self::$last_model : $requested;
        return [
            'model'     => $used,
            'requested' => $requested,
            'switched'  => $used !== $requested,
            'ms'        => (int) round( ( microtime( true ) - $start ) * 1000 ),
        ];
    }

    /**
     * Decode a JSON object from model output, tolerating code fences and stray quotes.
     *
     * @param string[] $keys String fields to recover individually when strict decoding fails.
     */
    public static function parse_json( string $text, array $keys = [] ): array {
        $text = ltrim( $text, "\xEF\xBB\xBF" );
        $text = (string) preg_replace( '/^```(?:json)?\s*/i', '', trim( $text ) );
        $text = trim( (string) preg_replace( '/\s*```\s*$/i', '', $text ) );

        $parsed = json_decode( $text, true );
        if ( is_array( $parsed ) && $parsed ) return $parsed;

        if ( preg_match( '/\{.*\}/s', $text, $m ) ) {
            $parsed = json_decode( $m[0], true );
            if ( is_array( $parsed ) && $parsed ) return $parsed;
        }

        $out = [];
        foreach ( $keys as $k ) {
            if ( preg_match( '/"' . preg_quote( $k, '/' ) . '"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/us', $text, $m ) ) {
                $out[ $k ] = wp_strip_all_tags( stripcslashes( $m[1] ) );
            }
        }
        return $out;
    }

    /** @return string[] Model IDs available to the saved key, cached for a few hours. */
    public static function list_models( string $provider ): array {
        if ( ! self::is_configured( $provider ) ) return [];

        $key       = self::api_key( $provider );
        $cache_key = 'rankbix_seo_ai_models_' . $provider . '_' . substr( md5( $key . self::custom_base_url() ), 0, 10 );
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) ) return $cached;

        $models = [];
        switch ( $provider ) {
            case 'openai':
                $models = self::fetch_model_ids( 'https://api.openai.com/v1/models', [ 'Authorization' => 'Bearer ' . $key ], 'data', 'id' );
                break;
            case 'groq':
                $models = self::fetch_model_ids( 'https://api.groq.com/openai/v1/models', [ 'Authorization' => 'Bearer ' . $key ], 'data', 'id' );
                break;
            case 'custom':
                $headers = '' !== $key ? [ 'Authorization' => 'Bearer ' . $key ] : [];
                $models  = self::fetch_model_ids( self::custom_base_url() . '/models', $headers, 'data', 'id' );
                if ( ! $models ) $models = [ self::model( 'custom' ) ];
                break;
            case 'claude':
                $models = self::fetch_model_ids( 'https://api.anthropic.com/v1/models', [ 'x-api-key' => $key, 'anthropic-version' => '2023-06-01' ], 'data', 'id' );
                break;
            case 'gemini':
                $models = array_map(
                    static fn( $m ) => str_replace( 'models/', '', $m ),
                    self::fetch_model_ids( 'https://generativelanguage.googleapis.com/v1beta/models', [ 'X-Goog-Api-Key' => $key ], 'models', 'name' )
                );
                break;
            case 'cohere':
                $models = self::fetch_model_ids( 'https://api.cohere.com/v1/models', [ 'Authorization' => 'Bearer ' . $key ], 'models', 'name' );
                break;
        }

        set_transient( $cache_key, $models, $models ? self::MODELS_CACHE_TTL : 5 * MINUTE_IN_SECONDS );
        return $models;
    }

    /** @return array<string,string[]> Models per configured provider. */
    public static function list_all_models(): array {
        $out = [];
        foreach ( self::configured() as $slug ) {
            $out[ $slug ] = self::list_models( $slug );
        }
        return $out;
    }

    /* ---------------------------------------------------------------- */

    private static function request_text( string $provider, string $model, string $prompt, array $args ) {
        $key = self::api_key( $provider );

        switch ( $provider ) {
            case 'claude':
                $body = [
                    'model'       => $model,
                    'max_tokens'  => $args['max_tokens'],
                    'temperature' => $args['temperature'],
                    'messages'    => [ [ 'role' => 'user', 'content' => $prompt ] ],
                ];
                if ( '' !== $args['system'] ) $body['system'] = $args['system'];
                return self::post_claude( $key, $body, $args['timeout'] );

            case 'gemini':
                $config = [ 'maxOutputTokens' => $args['max_tokens'], 'temperature' => $args['temperature'] ];
                if ( $args['json'] ) {
                    $config['responseMimeType'] = 'application/json';
                    if ( $args['schema'] ) {
                        $config['responseSchema'] = [
                            'type'       => 'OBJECT',
                            'properties' => array_fill_keys( $args['schema'], [ 'type' => 'STRING' ] ),
                            'required'   => array_values( $args['schema'] ),
                        ];
                    }
                }
                $body = [ 'contents' => [ [ 'parts' => [ [ 'text' => $prompt ] ] ] ], 'generationConfig' => $config ];
                if ( '' !== $args['system'] ) $body['systemInstruction'] = [ 'parts' => [ [ 'text' => $args['system'] ] ] ];
                return self::post_gemini( $key, $model, $body, $args['timeout'] );

            case 'cohere':
                $messages = [];
                if ( '' !== $args['system'] ) $messages[] = [ 'role' => 'system', 'content' => $args['system'] ];
                $messages[] = [ 'role' => 'user', 'content' => $prompt ];
                $resp = self::post( 'https://api.cohere.com/v2/chat', [ 'Authorization' => 'Bearer ' . $key ], [
                    'model'       => $model,
                    'max_tokens'  => $args['max_tokens'],
                    'temperature' => $args['temperature'],
                    'messages'    => $messages,
                ], $args['timeout'], 'cohere' );
                if ( is_wp_error( $resp ) ) return $resp;
                return self::non_empty( (string) ( $resp['message']['content'][0]['text'] ?? '' ), 'cohere' );

            default: // openai, groq, custom
                $messages = [];
                if ( '' !== $args['system'] ) $messages[] = [ 'role' => 'system', 'content' => $args['system'] ];
                $messages[] = [ 'role' => 'user', 'content' => $prompt ];
                $body = [ 'model' => $model, 'messages' => $messages ];
                if ( 'openai' === $provider ) {
                    // Newer OpenAI models reject max_tokens and any non-default temperature.
                    $body['max_completion_tokens'] = $args['max_tokens'];
                    if ( ! preg_match( '/^(o\d|gpt-5)/', $model ) ) $body['temperature'] = $args['temperature'];
                    if ( $args['json'] ) $body['response_format'] = [ 'type' => 'json_object' ];
                } else {
                    $body['max_tokens']  = $args['max_tokens'];
                    $body['temperature'] = $args['temperature'];
                }
                return self::post_openai_style( $provider, $key, $body, $args['timeout'] );
        }
    }

    private static function post_claude( string $key, array $body, int $timeout ) {
        $resp = self::post( 'https://api.anthropic.com/v1/messages', [ 'x-api-key' => $key, 'anthropic-version' => '2023-06-01' ], $body, $timeout, 'claude' );
        if ( is_wp_error( $resp ) ) return $resp;
        return self::non_empty( (string) ( $resp['content'][0]['text'] ?? '' ), 'claude' );
    }

    private static function post_gemini( string $key, string $model, array $body, int $timeout ) {
        $url  = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
        $resp = self::post( $url, [ 'X-Goog-Api-Key' => $key ], $body, $timeout, 'gemini' );
        if ( is_wp_error( $resp ) ) return $resp;

        if ( empty( $resp['candidates'] ) ) {
            $block = (string) ( $resp['promptFeedback']['blockReason'] ?? '' );
            return new WP_Error( 'rankbix_ai_empty', $block
                /* translators: %s: Gemini block reason code */
                ? sprintf( __( 'Gemini blocked the request (%s).', 'rankbix-seo' ), $block )
                : __( 'Gemini returned no answer. Please try again.', 'rankbix-seo' ) );
        }
        $finish = (string) ( $resp['candidates'][0]['finishReason'] ?? 'STOP' );
        if ( ! in_array( $finish, [ 'STOP', 'MAX_TOKENS' ], true ) ) {
            /* translators: %s: Gemini finish reason code */
            return new WP_Error( 'rankbix_ai_empty', sprintf( __( 'Gemini stopped early (%s). Please try again.', 'rankbix-seo' ), $finish ) );
        }
        return self::non_empty( (string) ( $resp['candidates'][0]['content']['parts'][0]['text'] ?? '' ), 'gemini' );
    }

    private static function post_openai_style( string $provider, string $key, array $body, int $timeout ) {
        $urls = [
            'openai' => 'https://api.openai.com/v1/chat/completions',
            'groq'   => 'https://api.groq.com/openai/v1/chat/completions',
            'custom' => self::custom_base_url() . '/chat/completions',
        ];
        $headers = '' !== $key ? [ 'Authorization' => 'Bearer ' . $key ] : [];
        $resp    = self::post( $urls[ $provider ], $headers, $body, $timeout, $provider );
        if ( is_wp_error( $resp ) ) return $resp;
        $choice  = (array) ( $resp['choices'][0] ?? [] );
        $refusal = trim( (string) ( $choice['message']['refusal'] ?? '' ) );
        if ( '' !== $refusal ) {
            /* translators: 1: provider name, 2: the provider's explanation */
            return new WP_Error( 'rankbix_ai_refused', sprintf( __( '%1$s declined this request: %2$s', 'rankbix-seo' ), self::label( $provider ), $refusal ) );
        }
        if ( '' === trim( (string) ( $choice['message']['content'] ?? '' ) ) && 'length' === ( $choice['finish_reason'] ?? '' ) ) {
            /* translators: %s: provider name */
            return new WP_Error( 'rankbix_ai_empty', sprintf( __( '%s used the whole answer length before writing anything. This happens with reasoning models: choose a standard model for this provider.', 'rankbix-seo' ), self::label( $provider ) ) );
        }
        return self::non_empty( (string) ( $choice['message']['content'] ?? '' ), $provider );
    }

    /** @return array|WP_Error Decoded JSON body on HTTP 200. */
    private static function post( string $url, array $headers, array $body, int $timeout, string $provider ) {
        $resp = wp_remote_post( $url, [
            'timeout' => $timeout,
            'headers' => array_merge( [ 'Content-Type' => 'application/json' ], $headers ),
            'body'    => wp_json_encode( $body ),
        ] );

        if ( is_wp_error( $resp ) ) {
            return new WP_Error( 'rankbix_ai_http', sprintf(
                /* translators: 1: provider name, 2: error message */
                __( '%1$s connection failed: %2$s', 'rankbix-seo' ),
                self::label( $provider ),
                $resp->get_error_message()
            ), [ 'status' => 0 ] );
        }

        $code    = (int) wp_remote_retrieve_response_code( $resp );
        $raw     = (string) wp_remote_retrieve_body( $resp );
        $decoded = json_decode( $raw, true );
        $decoded = is_array( $decoded ) ? $decoded : [];

        if ( 200 !== $code ) {
            $msg  = $decoded['error']['message'] ?? $decoded['message'] ?? $decoded['detail'] ?? wp_strip_all_tags( $raw );
            $msg  = is_string( $msg ) ? $msg : (string) wp_json_encode( $msg );
            $data = [ 'status' => $code ];

            // Providers ask for a specific wait on rate limits; honour it instead of guessing.
            $wait = (string) wp_remote_retrieve_header( $resp, 'retry-after' );
            if ( is_numeric( $wait ) ) {
                $data['retry_after'] = (int) ceil( (float) $wait );
            } elseif ( preg_match( '/(?:retry|try again)\s+(?:in|after)\s+((?:[\d.]+\s*(?:ms|h|m(?!s)|s|sec|seconds?|minutes?)?\s*)+)/i', $msg, $m ) ) {
                // "1m30s", "2.5s", "450ms", "3 minutes": add up every part (only the first number was read before).
                $secs = 0.0;
                preg_match_all( '/([\d.]+)\s*(ms|h|m(?!s)|minutes?|s|sec|seconds?)?/i', $m[1], $parts, PREG_SET_ORDER );
                foreach ( $parts as $part ) {
                    $unit  = strtolower( $part[2] ?? 's' );
                    $secs += (float) $part[1] * ( 'ms' === $unit ? 0.001 : ( 'h' === $unit ? 3600 : ( in_array( $unit, [ 'm', 'minute', 'minutes' ], true ) ? 60 : 1 ) ) );
                }
                $data['retry_after'] = max( 1, (int) ceil( $secs ) );
            }
            if ( 429 === $code ) $data['rate_limited'] = true;
            // No credit left (OpenAI "insufficient_quota", Anthropic "credit balance is too low"): waiting never
            // helps, and calling it a rate limit hid a billing problem behind 20 minutes of retries.
            $err_code = (string) ( $decoded['error']['code'] ?? $decoded['error']['type'] ?? '' );
            if ( 'insufficient_quota' === $err_code || preg_match( '/exceeded your current quota|credit balance is too low|insufficient (?:credit|balance|funds)|billing (?:details|hard limit)/i', $msg ) ) {
                unset( $data['rate_limited'] );
                $data['no_quota'] = true;
                return new WP_Error( 'rankbix_ai_api', sprintf(
                    /* translators: 1: provider name, 2: HTTP status */
                    __( '%1$s Error (%2$d): your account has no credit left. Add billing or credit with the provider, or choose another provider.', 'rankbix-seo' ),
                    self::label( $provider ),
                    $code
                ), $data );
            }
            // Overloaded or temporarily unavailable (Gemini 503, Claude 529): it recovers on its own.
            if ( in_array( $code, [ 500, 502, 503, 504, 529 ], true ) ) $data['busy'] = true;

            // A quota of 0 means the plan does not include this model at all, so retrying can never succeed.
            if ( 429 === $code && preg_match( '/limit:\s*0\b/', $msg ) ) {
                $data['no_quota'] = true;
                $model = preg_match( '/model:\s*([\w.\-\/:]+)/', $msg, $mm ) ? $mm[1] : '';
                $msg   = 'gemini' === $provider && false !== stripos( $model, 'image' )
                    ? __( 'Gemini image generation is not included in the free tier. Enable billing on your Google AI Studio project, or choose OpenAI for images in Content defaults.', 'rankbix-seo' )
                    : sprintf(
                        /* translators: %s: model id */
                        __( 'Your plan has no quota for %s. Enable billing with the provider, or choose a different model or provider.', 'rankbix-seo' ),
                        '' !== $model ? $model : __( 'this model', 'rankbix-seo' )
                    );
            } elseif ( 429 === $code ) {
                $model = preg_match( '/model[`\s:]+`?([\w.\-\/:]+)`?/i', $msg, $mm ) ? $mm[1] : '';
                $msg   = '' !== $model
                    /* translators: %s: model id */
                    ? sprintf( __( 'Rate limit reached for %s.', 'rankbix-seo' ), $model )
                    : __( 'Rate limit reached.', 'rankbix-seo' );
            } else {
                // Keep the first sentence of long provider errors; the rest is links and repeated detail.
                $msg = trim( strtok( $msg, "\n" ) );
                if ( mb_strlen( $msg ) > 240 ) $msg = mb_substr( $msg, 0, 237 ) . '...';
            }
            return new WP_Error( 'rankbix_ai_api', sprintf( '%s Error (%d): %s', self::label( $provider ), $code, $msg ), $data );
        }
        return $decoded;
    }

    private static function non_empty( string $text, string $provider ) {
        // Reasoning models (Qwen3, DeepSeek R1 and others) may include their hidden thinking; it must never reach a post.
        $text = (string) preg_replace( '#<think\b[^>]*>.*?</think>#is', '', $text );
        $text = (string) preg_replace( '#^\s*<think\b[^>]*>.*$#is', '', $text );
        $text = trim( $text );
        if ( '' !== $text ) return $text;
        /* translators: %s: provider name */
        return new WP_Error( 'rankbix_ai_empty', sprintf( __( '%s returned an empty answer. Please try again.', 'rankbix-seo' ), self::label( $provider ) ) );
    }

    /** Only a wrong or retired model is worth retrying with another one; bad keys and rate limits are not. */
    private static function is_model_error( WP_Error $e ): bool {
        $status = (int) ( $e->get_error_data()['status'] ?? 0 );
        if ( ! in_array( $status, [ 400, 404 ], true ) ) return false;
        $msg = $e->get_error_message();
        // "This model's maximum context length is..." or "max_tokens is too large for this model" are request
        // problems: trying other (possibly paid) models cannot fix them.
        if ( preg_match( '/context length|max_tokens|max_completion_tokens|maximum.*tokens|too (?:long|large)/i', $msg ) ) return false;
        return (bool) preg_match( '/model.{0,80}(?:not found|does not exist|not exist|decommission|deprecat|retired|no longer|not (?:available|supported)|unknown|invalid|unsupported)|(?:unknown|invalid|unsupported|no such) model|model_not_found|\\(404\\): model:/i' /* Anthropic: "model: claude-..." */, $msg );
    }

    /** Text models worth retrying with, cheapest and fastest first. Previews and specialised variants are skipped. */
    private static function fallback_candidates( array $ids ): array {
        $ids = array_values( array_filter( $ids, static function ( $id ) {
            // Reasoning models (o1/o3/o4, deep research, codex) spend a small answer budget on thinking and
            // return nothing, so they are never picked as a stand-in.
            return self::looks_like_text_model( $id ) && ! preg_match( '/preview|exp|live|thinking|vision|native|learnlm|gemma|nano|aqa|deep-research|codex|reasoning/i', $id )
                && ! preg_match( '/^o\d/i', $id );
        } ) );
        usort( $ids, static function ( $a, $b ) {
            $fa = (int) preg_match( '/flash|mini|haiku|instant|small|lite/i', $a );
            $fb = (int) preg_match( '/flash|mini|haiku|instant|small|lite/i', $b );
            // Among equally cheap models prefer the newest version number.
            return $fb <=> $fa ?: strnatcasecmp( $b, $a );
        } );
        return $ids;
    }

    public static function looks_like_text_model( string $id ): bool {
        return ! preg_match( '/embed|whisper|tts|dall-e|image|audio|realtime|moderation|transcribe|search|rerank|guard/i', $id );
    }

    private static function fetch_model_ids( string $url, array $headers, string $list_key, string $id_key ): array {
        $resp = wp_remote_get( $url, [ 'timeout' => 10, 'headers' => $headers ] );
        if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) return [];
        $body = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
        if ( ! is_array( $body ) || ! isset( $body[ $list_key ] ) || ! is_array( $body[ $list_key ] ) ) return [];
        $ids = [];
        foreach ( $body[ $list_key ] as $m ) {
            $id = is_array( $m ) ? (string) ( $m[ $id_key ] ?? $m['id'] ?? $m['name'] ?? '' ) : (string) $m;
            if ( '' !== $id ) $ids[] = $id;
        }
        return array_values( array_unique( $ids ) );
    }
}
