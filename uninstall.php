<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Free and Pro share every setting and table. While another Rank Bix copy is still installed (someone moved to Pro
// and is deleting the free plugin, or the other way round), removing this one keeps all data for the copy that stays.
foreach ( (array) glob( WP_PLUGIN_DIR . '/*/rankbix-seo.php' ) as $rankbix_seo_other ) {
    if ( realpath( dirname( (string) $rankbix_seo_other ) ) !== realpath( __DIR__ ) ) {
        return;
    }
}

// Multisite: every site has its own data and its own "Delete all data on uninstall" choice, so this file runs once
// for each site (it only cleaned the main site before). It has no functions, so including it again is safe.
if ( is_multisite() && ! defined( 'RANKBIX_SEO_UNINSTALL_EACH_SITE' ) ) {
    define( 'RANKBIX_SEO_UNINSTALL_EACH_SITE', true );
    foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $rankbix_seo_site_id ) {
        switch_to_blog( (int) $rankbix_seo_site_id );
        include __FILE__;
        restore_current_blog();
    }
    return;
}

// Safety gate  -  data is only wiped when the user has explicitly ticked
// "Delete all data on uninstall" in Settings → Advanced → Data Retention
// and saved. Default stored value is 0, so ALL existing installs are safe.
// Must be strictly equal to 1  -  any other value (missing, '0', false) keeps data.
if ( (int) get_option( 'rankbix_seo_delete_on_uninstall', 0 ) !== 1 ) {
    return;
}

global $wpdb;

/**
 * Delete all _rankbix_seo_% and _rankbix_pro_% postmeta safely
 */
foreach ( [ '_rankbix_seo_%', '_rankbix_pro_%' ] as $rankbix_seo_meta_key_like ) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rankbix_seo_post_ids = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
            $rankbix_seo_meta_key_like
        )
    );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
            $rankbix_seo_meta_key_like
        )
    );

    if ( ! empty( $rankbix_seo_post_ids ) ) {
        foreach ( $rankbix_seo_post_ids as $rankbix_seo_post_id ) {
            wp_cache_delete( $rankbix_seo_post_id, 'post_meta' );
        }
    }
}

/**
 * Delete the SEO title, description and noindex of terms and author archives (term meta and user meta)
 */
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_rankbix_seo_' ) . '%' ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_rankbix_seo_' ) . '%' ) );

/**
 * Drop custom tables
 */
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rankbix_seo_redirects" );
delete_option( 'rankbix_seo_redirects_table_ready' );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rankbix_seo_404_log" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rankbix_seo_ai_jobs" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rankbix_pro_audit_issues" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rankbix_pro_consent_log" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rankbix_rank_tracking" );
wp_clear_scheduled_hook( 'rankbix_rt_daily' );
wp_clear_scheduled_hook( 'rankbix_gsc_cron_refresh' );
wp_clear_scheduled_hook( 'rankbix_pro_consent_log_cleanup' );
wp_clear_scheduled_hook( 'rankbix_seo_ai_run_queue' );
wp_clear_scheduled_hook( 'rankbix_seo_ai_maintenance' );
wp_clear_scheduled_hook( 'rankbix_seo_llms_refresh' );
delete_option( 'rankbix_seo_404_table_ready' );

/**
 * Delete all plugin options
 */
$rankbix_seo_all_options = array(
    // Core SEO settings
    'rankbix_seo_settings',
    'rankbix_seo_redirects',
    'rankbix_seo_separator',
    'rankbix_seo_site_description',
    'rankbix_seo_home_title',
    'rankbix_seo_home_description',
    'rankbix_seo_og_default_image',
    'rankbix_seo_twitter_card',
    'rankbix_seo_noindex_archives',
    'rankbix_seo_noindex_search',
    'rankbix_seo_robots_extra',
    'rankbix_seo_robots_txt',
    'rankbix_seo_breadcrumb_sep',
    'rankbix_seo_schema_type',
    'rankbix_seo_local_name',
    'rankbix_seo_local_type',
    'rankbix_seo_local_phone',
    'rankbix_seo_local_address',
    'rankbix_seo_local_city',
    'rankbix_seo_local_country',
    'rankbix_seo_keyword_analysis',
    'rankbix_seo_sitemap_enabled',
    'rankbix_seo_sitemap_format',
    'rankbix_seo_sitemap_autoping',
    // API keys  -  must be deleted on uninstall
    'rankbix_seo_anthropic_key',
    'rankbix_seo_openai_key',
    'rankbix_seo_gemini_key',
    'rankbix_seo_groq_key',
    'rankbix_seo_cohere_key',
    'rankbix_seo_custom_ai_key',
    'rankbix_seo_custom_ai_url',
    // AI preferences
    'rankbix_seo_ai_send_content',
    'rankbix_seo_ai_model_openai',
    'rankbix_seo_ai_model_claude',
    'rankbix_seo_ai_model_gemini',
    'rankbix_seo_ai_model_groq',
    'rankbix_seo_ai_model_cohere',
    'rankbix_seo_ai_model_custom',
    'rankbix_seo_ai_content',
    'rankbix_seo_ai_jobs_db',
    // Webmaster verification
    'rankbix_seo_verify_google',
    'rankbix_seo_verify_bing',
    'rankbix_seo_verify_pinterest',
    'rankbix_seo_verify_yandex',
    // Duplicate Page settings
    'rankbix_seo_duplicate_enabled',
    'rankbix_seo_duplicate_roles',
    'rankbix_seo_duplicate_post_types',
    'rankbix_seo_duplicate_link_locations',
    'rankbix_seo_duplicate_status',
    'rankbix_seo_duplicate_redirect',
    'rankbix_seo_duplicate_link_title',
    'rankbix_seo_duplicate_title_prefix',
    'rankbix_seo_duplicate_title_suffix',
    // legacy key names written by activation before the fix
    'rankbix_seo_duplicate_prefix',
    'rankbix_seo_duplicate_suffix',
    'rankbix_seo_duplicate_copy_meta',
    'rankbix_seo_duplicate_copy_taxonomies',
    'rankbix_seo_duplicate_keep_author',
    'rankbix_seo_duplicate_copy_author',
    'rankbix_seo_duplicate_copy_slug',
    // v1.1 features
    'rankbix_seo_indexnow_key',
    'rankbix_seo_indexnow_enabled',
    'rankbix_seo_llmstxt_enabled',
    'rankbix_seo_llmstxt_content',
    'rankbix_seo_block_ai_crawlers',
    'rankbix_seo_404_monitor_enabled',
    'rankbix_seo_broken_links_enabled',
    'rankbix_seo_broken_links',
    'rankbix_seo_broken_links_cursor',
    'rankbix_seo_serp_preview_device',
    // v1.1.1+ additions
    'rankbix_seo_onboarding_dismissed',
    'rankbix_seo_setup_pending',
    'rankbix_seo_setup_done',
    'rankbix_seo_version',
    'rankbix_seo_delete_on_uninstall',
    'rankbix_seo_enabled_post_types',
    // Free Local Business (lat/lng/hours were missing from previous list)
    'rankbix_seo_local_lat',
    'rankbix_seo_local_lng',
    'rankbix_seo_local_hours',
    // Free Image SEO templates
    'rankbix_seo_img_alt_template',
    'rankbix_seo_img_title_template',
    // Pro options
    'rankbix_pro_gsc_token',
    'rankbix_pro_gsc_site',
    'rankbix_pro_gsc_creds',      // holds the Google client secret
    'rankbix_pro_gsc_auth_error',
    'rankbix_pro_white_label',
    'rankbix_pro_role_caps',
    'rankbix_pro_schema_templates',
    'rankbix_pro_video_sitemap_post_types',
    'rankbix_pro_audit_ai_provider',
    // Pro  -  added in v1.1.7
    'rankbix_pro_schema_rules',
    'rankbix_pro_multi_location_enabled',
    'rankbix_pro_img_caption_tpl',
    'rankbix_pro_img_desc_tpl',
);
foreach ( $rankbix_seo_all_options as $rankbix_seo_option ) {
    delete_option( $rankbix_seo_option );
}

// Delete dynamic per-post-type template options (rankbix_seo_tpl_*)
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$rankbix_seo_tpl_options = $wpdb->get_col(
    $wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
        'rankbix_seo_tpl_%'
    )
);
foreach ( $rankbix_seo_tpl_options as $rankbix_seo_tpl_option ) {
    delete_option( $rankbix_seo_tpl_option );
}

// Delete every remaining Rank Bix option and transient. The list above misses options added over time
// (per post type / taxonomy noindex, TOC colours, licence, scan results), so sweep by prefix too.
foreach ( [ 'rankbix\_seo\_%', 'rankbix\_pro\_%', 'rankbix\_rt\_%', '\_transient\_rankbix%', '\_transient\_timeout\_rankbix%', 'rankbix_pro_img_alt_tpl_%', 'rankbix_pro_img_title_tpl_%', '_transient_rankbix_seo_ai_models_%', '_transient_timeout_rankbix_seo_ai_models_%', '_transient_rankbix_seo_ai_default_%', '_transient_timeout_rankbix_seo_ai_default_%' ] as $rankbix_seo_img_like ) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rankbix_seo_img_opts = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
            $rankbix_seo_img_like
        )
    );
    foreach ( $rankbix_seo_img_opts as $rankbix_seo_img_opt ) {
        delete_option( $rankbix_seo_img_opt );
    }
}

// With a persistent object cache (Redis, Memcached) transients are not rows in wp_options, so the sweep above
// misses them: delete the fixed ones by name.
foreach ( [ 'rankbix_seo_redirect_index_v2', 'rankbix_pro_redirect_patterns', 'rankbix_pro_schema_tpl_index', 'rankbix_seo_og_default_img', 'rankbix_seo_sitemap_xml', 'rankbix_seo_sitemap_index_xml', 'rankbix_seo_sitemap_pages', 'rankbix_seo_html_sm_keys', 'rankbix_seo_cf_keys', 'rankbix_pro_dash_data_v2', 'rankbix_seo_dw_404_stats', 'rankbix_seo_dw_redirect_stats', 'rankbix_seo_rules_restored', 'rankbix_seo_llms_auto', 'rankbix_seo_404_suggestions' ] as $rankbix_seo_transient ) {
    delete_transient( $rankbix_seo_transient );
}

// Delete all Multi-location CPT posts and their meta.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$rankbix_seo_loc_ids = $wpdb->get_col(
    $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'rankbix_location' )
);
foreach ( $rankbix_seo_loc_ids as $rankbix_seo_loc_id ) {
    wp_delete_post( (int) $rankbix_seo_loc_id, true );
}

// Delete physical llms.txt from WordPress root if it exists.
$rankbix_seo_llms_file = ABSPATH . 'llms.txt';
if ( ! is_multisite() && file_exists( $rankbix_seo_llms_file ) ) { // on multisite the file is shared and never written by Rank Bix
    wp_delete_file( $rankbix_seo_llms_file );
}