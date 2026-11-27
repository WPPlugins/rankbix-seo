<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Read-only provider status with a connection test. Keys and models are managed in Settings > Tools.
 */
class RankBixSEO_AI_Providers {

    const NONCE = 'rankbix_seo_ai_providers';

    public static function init(): void {
        add_action( 'wp_ajax_rankbix_seo_ai_test_provider', [ __CLASS__, 'ajax_test' ] );
    }

    /** Where AI keys are edited. */
    public static function url(): string {
        return admin_url( 'admin.php?page=rankbix-seo-settings#tools' );
    }

    /**
     * Shows the "add an API key" card when no AI provider has a key, so AI tabs never look ready when they are not.
     * Returns true when the card was shown and the caller should stop rendering.
     */
    public static function no_provider_card(): bool {
        if ( RankBixSEO_AI_Client::configured() ) return false;
        ?>
        <div class="rbs-ai-empty rankbix-seo-card">
            <strong><?php esc_html_e( 'No AI provider is set up yet', 'rankbix-seo' ); ?></strong>
            <p><?php esc_html_e( 'Add an API key in Settings > Tools. Rank Bix uses your own key, so you only pay your provider for what you generate. Gemini and Groq both have free tiers.', 'rankbix-seo' ); ?></p>
            <a class="rankbix-seo-btn rankbix-seo-primary" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Add an API key', 'rankbix-seo' ); ?></a>
        </div>
        <?php
        return true;
    }

    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- all output below is escaped inline
    public static function render(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        if ( self::no_provider_card() ) return;

        $configured = RankBixSEO_AI_Client::configured();

        wp_enqueue_script( 'rankbix-seo-ai-providers', RANKBIX_SEO_URL . 'assets/js/ai-providers.js', [], RANKBIX_SEO_VERSION . '.' . (int) filemtime( RANKBIX_SEO_DIR . 'assets/js/ai-providers.js' ), true );
        wp_localize_script( 'rankbix-seo-ai-providers', 'rankbixAiProviders', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( self::NONCE ),
            'i18n'    => [
                'testing' => __( 'Testing…', 'rankbix-seo' ),
                'failed'  => __( 'Request failed. Check your connection and try again.', 'rankbix-seo' ),
            ],
        ] );
        ?>
        <div class="rankbix-seo-card rbs-ai-providers">
            <div class="rbs-ai-providers-head">
                <div>
                    <h3><?php esc_html_e( 'Connected providers', 'rankbix-seo' ); ?></h3>
                    <p class="rankbix-seo-note"><?php esc_html_e( 'Test that each key and model works before generating content.', 'rankbix-seo' ); ?></p>
                </div>
                <a class="rankbix-seo-btn" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Manage API keys', 'rankbix-seo' ); ?></a>
            </div>
            <ul class="rbs-ai-list">
                <?php foreach ( $configured as $slug ) :
                    $model = RankBixSEO_AI_Client::model( $slug );
                ?>
                <li class="rbs-ai-row" data-provider="<?php echo esc_attr( $slug ); ?>">
                    <div class="rbs-ai-row-main">
                        <strong><?php echo esc_html( RankBixSEO_AI_Client::label( $slug ) ); ?></strong>
                        <span class="rbs-ai-model"><?php echo esc_html( $model ); ?></span>
                        <?php if ( RankBixSEO_AI_Client::key_is_constant( $slug ) ) : ?>
                        <span class="rbs-ai-status is-on"><?php esc_html_e( 'Key in wp-config.php', 'rankbix-seo' ); ?></span>
                        <?php endif; ?>
                        <?php if ( isset( RankBixSEO_AI_Client::image_providers()[ $slug ] ) ) : ?>
                        <span class="rbs-ai-status is-img"><?php esc_html_e( 'Can create images', 'rankbix-seo' ); ?></span>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="rankbix-seo-btn rbs-ai-test"><?php esc_html_e( 'Test connection', 'rankbix-seo' ); ?></button>
                    <span class="rbs-ai-result" role="status" aria-live="polite"></span>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php
    }
    // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

    public static function ajax_test(): void {
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized', 403 );

        $slug = sanitize_key( wp_unslash( $_POST['provider'] ?? '' ) );
        if ( ! RankBixSEO_AI_Client::exists( $slug ) ) wp_send_json_error( __( 'Unknown AI provider.', 'rankbix-seo' ) );

        $res = RankBixSEO_AI_Client::test( $slug );
        if ( is_wp_error( $res ) ) wp_send_json_error( $res->get_error_message() );

        /* translators: 1: model id, 2: response time in seconds */
        $msg = sprintf( __( 'Connected. %1$s answered in %2$ss.', 'rankbix-seo' ), $res['model'], number_format_i18n( $res['ms'] / 1000, 1 ) );
        if ( $res['switched'] ) {
            /* translators: %s: model id that is no longer available */
            $msg .= ' ' . sprintf( __( '%s is no longer available, so Rank Bix will use this model instead.', 'rankbix-seo' ), $res['requested'] );
        }
        wp_send_json_success( $msg );
    }
}
