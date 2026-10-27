<?php
/**
 * Duplicate Page/Post module for RankBix SEO.
 *
 * @package RankBixSEO
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RankBixSEO_Duplicate {

    const OPTION_ROLES       = 'rankbix_seo_duplicate_roles';
    const OPTION_POST_TYPES  = 'rankbix_seo_duplicate_post_types';
    const OPTION_LOCATIONS   = 'rankbix_seo_duplicate_link_locations';
    const OPTION_STATUS      = 'rankbix_seo_duplicate_status';
    const OPTION_REDIRECT    = 'rankbix_seo_duplicate_redirect';
    const OPTION_LINK_TITLE  = 'rankbix_seo_duplicate_link_title';
    const OPTION_PREFIX      = 'rankbix_seo_duplicate_title_prefix';
    const OPTION_SUFFIX      = 'rankbix_seo_duplicate_title_suffix';
    const OPTION_COPY_META     = 'rankbix_seo_duplicate_copy_meta';
    const OPTION_COPY_SEO_META = 'rankbix_seo_duplicate_copy_seo_meta';
    const OPTION_COPY_TAX      = 'rankbix_seo_duplicate_copy_taxonomies';
    const OPTION_COPY_AUTHOR = 'rankbix_seo_duplicate_keep_author';
    const OPTION_COPY_SLUG   = 'rankbix_seo_duplicate_copy_slug';

    /**
     * Constructor.
     */
    public function __construct() {
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_filter( 'post_row_actions', array( $this, 'add_row_action' ), 10, 2 );
        add_filter( 'page_row_actions', array( $this, 'add_row_action' ), 10, 2 );
        add_action( 'post_submitbox_misc_actions', array( $this, 'add_editor_link' ) );
        add_action( 'admin_post_rankbix_seo_duplicate_post', array( $this, 'handle_duplicate_request' ) );
        add_action( 'admin_notices', array( $this, 'show_duplicate_notice' ) );
    }

    /**
     * Enqueue admin assets for duplicate settings page.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_assets( string $hook ): void {
        if ( 'rank-bix-seo_page_rankbix-seo-duplicate' !== $hook ) {
            return;
        }

        wp_enqueue_style( 'rankbix-seo-admin', RANKBIX_SEO_URL . 'assets/css/admin.css', array(), RANKBIX_SEO_VERSION );
    }

    /**
     * Register duplicate settings.
     */
    public function register_settings(): void {
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_ROLES, array( 'sanitize_callback' => array( $this, 'sanitize_roles' ) ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_POST_TYPES, array( 'sanitize_callback' => array( $this, 'sanitize_post_types' ) ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_LOCATIONS, array( 'sanitize_callback' => array( $this, 'sanitize_locations' ) ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_STATUS, array( 'sanitize_callback' => array( $this, 'sanitize_status' ) ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_REDIRECT, array( 'sanitize_callback' => array( $this, 'sanitize_redirect' ) ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_LINK_TITLE, array( 'sanitize_callback' => 'sanitize_text_field' ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_PREFIX, array( 'sanitize_callback' => 'sanitize_text_field' ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_SUFFIX, array( 'sanitize_callback' => 'sanitize_text_field' ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_COPY_META,     array( 'sanitize_callback' => 'absint' ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_COPY_SEO_META, array( 'sanitize_callback' => 'absint' ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_COPY_TAX,      array( 'sanitize_callback' => 'absint' ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_COPY_AUTHOR, array( 'sanitize_callback' => 'absint' ) );
        register_setting( 'rankbix_seo_duplicate_group', self::OPTION_COPY_SLUG, array( 'sanitize_callback' => 'absint' ) );
    }

    /**
     * Add duplicate link to row actions.
     *
     * @param array   $actions Row actions.
     * @param WP_Post $post    Post object.
     * @return array
     */
    public function add_row_action( array $actions, WP_Post $post ): array {
        if ( ! in_array( 'row_actions', $this->get_link_locations(), true ) || ! $this->can_duplicate( $post ) ) {
            return $actions;
        }

        $actions['rankbix_seo_duplicate'] = '<a href="' . esc_url( $this->get_duplicate_url( $post->ID ) ) . '" aria-label="' . esc_attr__( 'Duplicate this item', 'rankbix-seo' ) . '">' . esc_html( $this->get_link_title() ) . '</a>';
        return $actions;
    }

    /**
     * Add duplicate link inside editor publish box.
     */
    public function add_editor_link(): void {
        global $post;

        if ( ! $post instanceof WP_Post || ! in_array( 'editor', $this->get_link_locations(), true ) || ! $this->can_duplicate( $post ) ) {
            return;
        }

        echo '<div class="misc-pub-section rankbix-seo-duplicate-editor-link">';
        echo '<a href="' . esc_url( $this->get_duplicate_url( $post->ID ) ) . '" class="button button-secondary">' . esc_html( $this->get_link_title() ) . '</a>';
        echo '</div>';
    }

    /**
     * Add duplicate link to admin bar.
     *
     * @param WP_Admin_Bar $admin_bar Admin bar object.
     */
    public function add_admin_bar_link( WP_Admin_Bar $admin_bar ): void {
        if ( ! is_admin_bar_showing() || ! in_array( 'admin_bar', $this->get_link_locations(), true ) ) {
            return;
        }

        $post = null;
        if ( is_admin() ) {
            $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
            if ( $screen && 'post' === $screen->base ) {
                $post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $post    = $post_id ? get_post( $post_id ) : null;
            }
        } else {
            $post = get_queried_object();
        }

        if ( ! $post instanceof WP_Post || ! $this->can_duplicate( $post ) ) {
            return;
        }

        $admin_bar->add_node(
            array(
                'id'    => 'rankbix-seo-duplicate-post',
                'title' => esc_html( $this->get_link_title() ),
                'href'  => esc_url( $this->get_duplicate_url( $post->ID ) ),
                'meta'  => array( 'class' => 'rankbix-seo-duplicate-admin-bar' ),
            )
        );
    }

    /**
     * Handle duplicate request.
     */
    public function handle_duplicate_request(): void {
        $post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        check_admin_referer( 'rankbix_seo_duplicate_post_' . $post_id );

        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post || ! $this->can_duplicate( $post ) ) {
            wp_die( esc_html__( 'You are not allowed to duplicate this item.', 'rankbix-seo' ) );
        }

        $new_post_id = $this->duplicate_post( $post );
        if ( is_wp_error( $new_post_id ) ) {
            wp_die( esc_html( $new_post_id->get_error_message() ) );
        }

        $redirect = $this->get_redirect_url( $new_post_id, $post );
        wp_safe_redirect( $redirect );
        exit;
    }

    /**
     * Duplicate a post.
     *
     * @param WP_Post $post Original post.
     * @return int|WP_Error
     */
    private function duplicate_post( WP_Post $post ) {
        $pto        = get_post_type_object( $post->post_type );
        // Keep the original author only when this user may edit other people's posts of this type;
        // otherwise the copy belongs to whoever made it.
        $keep       = get_option( self::OPTION_COPY_AUTHOR, 1 )
            && ( (int) $post->post_author === get_current_user_id() || ( $pto && current_user_can( $pto->cap->edit_others_posts ) ) );
        $new_author = $keep ? (int) $post->post_author : get_current_user_id();
        $new_title  = $this->build_duplicate_title( $post->post_title );

        $post_data = array(
            'post_author'           => $new_author,
            'post_content'          => $post->post_content,
            'post_content_filtered' => $post->post_content_filtered,
            'post_title'            => $new_title,
            'post_excerpt'          => $post->post_excerpt,
            'post_status'           => $this->allowed_target_status( $pto ),
            'post_type'             => $post->post_type,
            'comment_status'        => $post->comment_status,
            'ping_status'           => $post->ping_status,
            'post_password'         => $post->post_password,
            'post_parent'           => $post->post_parent,
            'menu_order'            => $post->menu_order,
            'post_mime_type'        => $post->post_mime_type,
        );

        if ( get_option( self::OPTION_COPY_SLUG, 0 ) ) {
            $post_data['post_name'] = sanitize_title( $new_title );
        }

        $new_post_id = wp_insert_post( wp_slash( $post_data ), true );
        if ( is_wp_error( $new_post_id ) ) {
            return $new_post_id;
        }

        if ( get_option( self::OPTION_COPY_TAX, 1 ) ) {
            $this->copy_taxonomies( $post->ID, $new_post_id, $post->post_type );
        }

        if ( get_option( self::OPTION_COPY_META, 1 ) ) {
            $this->copy_meta( $post->ID, $new_post_id );
        }

        /**
         * Fires after RankBix SEO duplicates a post.
         *
         * @param int     $new_post_id New post ID.
         * @param WP_Post $post        Original post.
         */
        do_action( 'rankbix_seo_after_duplicate_post', $new_post_id, $post );

        return $new_post_id;
    }

    /**
     * Copy taxonomies.
     */
    private function copy_taxonomies( int $from_id, int $to_id, string $post_type ): void {
        $taxonomies = get_object_taxonomies( $post_type );
        foreach ( $taxonomies as $taxonomy ) {
            $terms = wp_get_object_terms( $from_id, $taxonomy, array( 'fields' => 'ids' ) );
            if ( ! is_wp_error( $terms ) ) {
                wp_set_object_terms( $to_id, array_map( 'intval', $terms ), $taxonomy, false );
            }
        }
    }

    /**
     * Copy post meta.
     */
    private function copy_meta( int $from_id, int $to_id ): void {
        $meta = get_post_meta( $from_id );

        $skip = array( '_edit_lock', '_edit_last', '_wp_old_slug' );

        // Clear SEO fields that are unique per URL. Copying them causes duplicate
        // titles/descriptions in SERPs, keyword cannibalization, and wrong canonicals.
        $seo_meta_keys = array(
            '_rankbix_seo_title',
            '_rankbix_seo_description',
            '_rankbix_seo_focus_keyword',
            '_rankbix_seo_focus_keywords_extra',
            '_rankbix_seo_canonical',
            '_rankbix_seo_cornerstone',
        );

        if ( ! get_option( self::OPTION_COPY_SEO_META, 0 ) ) {
            $skip = array_merge( $skip, $seo_meta_keys );
        }

        // Page-builder CSS caches are tied to the original post ID; skip them so
        // the builder regenerates clean CSS for the new post on first open/save.
        $skip = array_merge( $skip, array(
            '_elementor_css',          // Elementor
            '_elementor_page_assets',  // Elementor
            '_fl_builder_cache_ver',   // Beaver Builder
            '_bricks_page_styles',     // Bricks Builder
            'ct_css_style',            // Oxygen Builder
            '_et_pb_css',              // Divi Builder
        ) );

        $skip = apply_filters( 'rankbix_seo_duplicate_skip_meta_keys', $skip, $from_id, $to_id );

        foreach ( $meta as $meta_key => $values ) {
            if ( in_array( $meta_key, $skip, true ) ) {
                continue;
            }

            foreach ( $values as $value ) {
                // add_post_meta() unslashes its value: slash it first, or JSON such as Elementor's
                // _elementor_data loses its backslashes and the copied page breaks.
                add_post_meta( $to_id, $meta_key, wp_slash( maybe_unserialize( $value ) ) );
            }
        }

        // When SEO meta is not copied, noindex the duplicate so it can't be
        // accidentally indexed with the original's content before unique SEO is added.
        if ( ! get_option( self::OPTION_COPY_SEO_META, 0 ) ) {
            update_post_meta( $to_id, '_rankbix_seo_noindex', 1 );
        }
    }

    /**
     * Build duplicate title.
     */
    private function build_duplicate_title( string $title ): string {
        $prefix = (string) get_option( self::OPTION_PREFIX, '' );
        $suffix = (string) get_option( self::OPTION_SUFFIX, ' - Copy' );
        return trim( $prefix . $title . $suffix );
    }

    /**
     * Get duplicate URL.
     */
    private function get_duplicate_url( int $post_id ): string {
        return wp_nonce_url(
            add_query_arg(
                array(
                    'action'  => 'rankbix_seo_duplicate_post',
                    'post_id' => $post_id,
                ),
                admin_url( 'admin-post.php' )
            ),
            'rankbix_seo_duplicate_post_' . $post_id
        );
    }

    /**
     * Get redirect URL after duplicate.
     */
    private function get_redirect_url( int $new_post_id, WP_Post $original ): string {
        $target = $this->get_redirect_target();

        if ( 'list' === $target ) {
            return add_query_arg( 'rbx_dup_id', $new_post_id, admin_url( 'edit.php?post_type=' . $original->post_type ) );
        }

        if ( 'original' === $target ) {
            $url = get_edit_post_link( $original->ID, 'raw' ) ?? admin_url( 'edit.php' );
            return add_query_arg( 'rbx_dup_id', $new_post_id, $url );
        }

        return get_edit_post_link( $new_post_id, 'raw' ) ?? admin_url( 'edit.php' );
    }

    public function show_duplicate_notice(): void {
        if ( empty( $_GET['rbx_dup_id'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice; no state change.
        $new_id = absint( $_GET['rbx_dup_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice; nonce verified on the originating duplicate action.
        if ( ! $new_id || ! current_user_can( 'edit_post', $new_id ) ) return;
        $edit_link = get_edit_post_link( $new_id );
        if ( ! $edit_link ) return;
        echo '<div class="notice notice-success is-dismissible"><p>';
        echo wp_kses(
            sprintf(
                /* translators: %s: edit URL of the new draft */
                __( 'Post duplicated. <a href="%s">Edit the new draft &rarr;</a>', 'rankbix-seo' ),
                esc_url( $edit_link )
            ),
            [ 'a' => [ 'href' => [] ] ]
        );
        echo '</p></div>';
    }

    /**
     * Whether the duplicate module is enabled.
     */
    private function is_enabled(): bool {
        return rankbix_seo_module( 'duplicate' );
    }

    /**
     * Check if current user can duplicate the post.
     */
    private function can_duplicate( WP_Post $post ): bool {
        if ( ! $this->is_enabled() ) {
            return false;
        }

        if ( ! in_array( $post->post_type, $this->get_enabled_post_types(), true ) ) {
            return false;
        }

        if ( ! $this->current_user_has_allowed_role() ) {
            return false;
        }

        $post_type_object = get_post_type_object( $post->post_type );
        if ( ! $post_type_object ) {
            return false;
        }

        // The copy is a new post: the user must be allowed to create posts of this type.
        if ( ! current_user_can( $post_type_object->cap->create_posts ) ) {
            return false;
        }

        // Users who can edit the original may always copy it. Others may copy only public, published
        // content they can already read (never drafts, private or password-protected posts).
        return current_user_can( 'edit_post', $post->ID )
            || ( 'publish' === $post->post_status && '' === $post->post_password && current_user_can( 'read_post', $post->ID ) );
    }

    /**
     * Current user role access check.
     */
    private function current_user_has_allowed_role(): bool {
        $user = wp_get_current_user();
        if ( ! $user || empty( $user->roles ) ) {
            return false;
        }

        return (bool) array_intersect( $this->get_allowed_roles(), (array) $user->roles );
    }

    /**
     * Get allowed roles.
     */
    private function get_allowed_roles(): array {
        $roles = get_option( self::OPTION_ROLES, array( 'administrator', 'editor' ) );
        return is_array( $roles ) ? array_values( array_filter( array_map( 'sanitize_key', $roles ) ) ) : array( 'administrator', 'editor' );
    }

    /**
     * Get enabled post types.
     */
    private function get_enabled_post_types(): array {
        $post_types = get_option( self::OPTION_POST_TYPES, array( 'post', 'page' ) );
        return is_array( $post_types ) ? array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) ) : array( 'post', 'page' );
    }

    /**
     * Get link locations.
     */
    private function get_link_locations(): array {
        $locations = get_option( self::OPTION_LOCATIONS, array( 'row_actions', 'editor' ) );
        return is_array( $locations ) ? array_values( array_filter( array_map( 'sanitize_key', $locations ) ) ) : array( 'row_actions', 'editor' );
    }

    /**
     * Get clone link title.
     */
    private function get_link_title(): string {
        $title = get_option( self::OPTION_LINK_TITLE, __( 'Duplicate', 'rankbix-seo' ) );
        return $title ? (string) $title : __( 'Duplicate', 'rankbix-seo' );
    }

    /**
     * Get target status.
     */
    private function get_target_status(): string {
        return $this->sanitize_status( get_option( self::OPTION_STATUS, 'draft' ) );
    }

    /**
     * The status from the settings, lowered to one this user may set: Published and Private need the
     * publish capability for the post type, otherwise the copy is saved as Pending Review.
     */
    private function allowed_target_status( $pto ): string {
        $status = $this->get_target_status();
        if ( in_array( $status, [ 'publish', 'private' ], true ) && ! ( $pto && current_user_can( $pto->cap->publish_posts ) ) ) {
            return 'pending';
        }
        return $status;
    }

    /**
     * Get redirect target.
     */
    private function get_redirect_target(): string {
        return $this->sanitize_redirect( get_option( self::OPTION_REDIRECT, 'edit' ) );
    }

    /**
     * Get supported post types.
     */
    private function get_supported_post_types(): array {
        return get_post_types(
            array(
                'show_ui' => true,
            ),
            'objects'
        );
    }

    /**
     * Allowed statuses.
     */
    private function get_allowed_statuses(): array {
        return array(
            'draft'   => __( 'Draft', 'rankbix-seo' ),
            'pending' => __( 'Pending Review', 'rankbix-seo' ),
            'private' => __( 'Private', 'rankbix-seo' ),
            'publish' => __( 'Published', 'rankbix-seo' ),
        );
    }

    /**
     * Sanitize roles.
     */
    public function sanitize_roles( $roles ): array {
        if ( ! is_array( $roles ) ) {
            return array();
        }

        $valid = array_keys( wp_roles()->roles );
        return array_values( array_intersect( array_map( 'sanitize_key', $roles ), $valid ) );
    }

    /**
     * Sanitize post types.
     */
    public function sanitize_post_types( $post_types ): array {
        if ( ! is_array( $post_types ) ) {
            return array();
        }

        $valid = array_keys( $this->get_supported_post_types() );
        return array_values( array_intersect( array_map( 'sanitize_key', $post_types ), $valid ) );
    }

    /**
     * Sanitize locations.
     */
    public function sanitize_locations( $locations ): array {
        if ( ! is_array( $locations ) ) {
            return array();
        }

        $valid = array( 'row_actions', 'editor', 'admin_bar' );
        return array_values( array_intersect( array_map( 'sanitize_key', $locations ), $valid ) );
    }

    /**
     * Sanitize status.
     */
    public function sanitize_status( $status ): string {
        $status = sanitize_key( $status );
        return array_key_exists( $status, $this->get_allowed_statuses() ) ? $status : 'draft';
    }

    /**
     * Sanitize redirect target.
     */
    public function sanitize_redirect( $target ): string {
        $target = sanitize_key( $target );
        return in_array( $target, array( 'edit', 'list', 'original' ), true ) ? $target : 'edit';
    }
}
