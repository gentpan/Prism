<?php
defined( 'ABSPATH' ) || exit;

// Render blocks and shortcodes once. Only a short, unformatted lead may move into the header.
function prism_page_intro_content( $allow_caption = true ) {
    ob_start();
    the_content();
    $body = ob_get_clean();
    if ( $allow_caption && ! post_password_required() && preg_match( '/^\s*<p>([^<>]+)<\/p>\s*/u', $body, $match ) ) {
        $text = trim( wp_specialchars_decode( $match[1], ENT_QUOTES ) );
        if ( $text && wp_html_excerpt( $text, 36 ) === $text ) {
            return [ $text, substr( $body, strlen( $match[0] ) ) ];
        }
    }
    return [ '', $body ];
}

function prism_banner_defaults() {
    return [
        'page-templates/archives.php' => 'mountains',
        'archive-list.php' => 'mountains',
        'page-templates/about.php' => 'sail',
        'page-templates/notes.php' => 'sail',
        'page-templates/gear.php' => 'mountains',
        'page-templates/goods.php' => 'city',
        'page-templates/friends.php' => 'city',
        'page-templates/stats.php' => 'city',
        'page-templates/visitors.php' => 'city',
        'page-templates/subscriptions.php' => 'sail',
    ];
}

function prism_banner_presets() {
    return [ 'plain' => '纯色', 'mountains' => '远山', 'sail' => '帆影', 'city' => '城市' ];
}

function prism_clean_page_banner( $value ) {
    if ( ! is_string( $value ) ) return '';
    $value = trim( $value );
    if ( isset( prism_banner_presets()[ $value ] ) ) return $value;
    if ( preg_match( '/^media:([1-9][0-9]*)$/', $value, $match ) ) {
        return wp_attachment_is_image( (int) $match[1] ) ? $value : '';
    }
    if ( ! preg_match( '#^https?://#i', $value ) || ! wp_parse_url( $value, PHP_URL_HOST ) ) return '';
    return esc_url_raw( $value, [ 'http', 'https' ] );
}

function prism_page_banner_src( $value ) {
    if ( ! $value || 'plain' === $value ) return '';
    if ( isset( prism_banner_presets()[ $value ] ) ) return get_theme_file_uri( "assets/images/banners/$value.svg" );
    if ( str_starts_with( $value, 'media:' ) ) return wp_get_attachment_image_url( (int) substr( $value, 6 ), 'full' ) ?: '';
    return esc_url_raw( $value, [ 'http', 'https' ] );
}

// Use one value per page. Attachment IDs survive moves and WebP file replacements.
add_action( 'init', static function () {
    register_post_meta( 'page', '_prism_page_banner', [
        'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true,
        'sanitize_callback' => 'prism_clean_page_banner',
        'auth_callback' => static fn( $allowed, $key, $id ) => current_user_can( 'edit_post', $id ),
        'revisions_enabled' => true,
    ] );
} );

if ( ! is_admin() ) return;

add_action( 'admin_enqueue_scripts', static function ( $hook ) {
    global $post;
    $screen = get_current_screen();
    if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) || 'page' !== $screen->post_type ) return;
    $block = $screen->is_block_editor();
    $value = get_post_meta( $post->ID, '_prism_page_banner', true );
    $deps = [ 'wp-element', 'wp-dom-ready' ];
    if ( $block ) $deps = array_merge( $deps, [ 'wp-editor', 'wp-plugins', 'wp-data' ] );
    wp_enqueue_media( [ 'post' => $post ] );
    $file = 'assets/js/page-banner.js';
    wp_enqueue_script( 'prism-page-banner', get_theme_file_uri( $file ), $deps, filemtime( get_theme_file_path( $file ) ), true );
    $images = [];
    foreach ( prism_banner_presets() as $key => $label ) $images[ $key ] = prism_page_banner_src( $key );
    wp_localize_script( 'prism-page-banner', 'prismPageBanner', [
        'block' => $block, 'value' => $value, 'src' => prism_page_banner_src( $value ),
        'defaults' => prism_banner_defaults(), 'labels' => prism_banner_presets(), 'images' => $images,
    ] );
    $css = 'assets/css/editor-panels.css';
    wp_enqueue_style( 'prism-editor-panels', get_theme_file_uri( $css ), [], filemtime( get_theme_file_path( $css ) ) );
} );

// The classic editor uses the same controls with a nonce-protected form field.
add_action( 'add_meta_boxes_page', static function ( $post ) {
    if ( get_current_screen()->is_block_editor() ) return;
    add_meta_box( 'prism-page-banner', '页头背景', static function ( $post ) {
        wp_nonce_field( 'prism_page_banner_' . $post->ID, 'prism_banner_nonce' );
        echo '<div id="prism-banner-editor"></div>';
    }, 'page', 'side' );
} );

add_action( 'save_post_page', static function ( $id ) {
    if ( ! isset( $_POST['prism_banner_nonce'], $_POST['prism_page_banner'] )
        || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['prism_banner_nonce'] ) ), 'prism_page_banner_' . $id )
        || wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_page', $id ) ) return;
    $value = prism_clean_page_banner( wp_unslash( $_POST['prism_page_banner'] ) );
    if ( '' === $value ) delete_post_meta( $id, '_prism_page_banner' );
    else update_post_meta( $id, '_prism_page_banner', wp_slash( $value ) );
} );
