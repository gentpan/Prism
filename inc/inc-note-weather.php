<?php
defined( 'ABSPATH' ) || exit;

function prism_weather_labels() {
    return [
        'sun' => '晴', 'moon' => '晴夜', 'partly' => '多云', 'cloud' => '阴',
        'fog' => '雾', 'rain' => '雨', 'snow' => '雪', 'storm' => '雷雨',
    ];
}

// Only the public snapshot is stored. Location is never part of the post data.
function prism_clean_weather( $value ) {
    $kind = $value['kind'] ?? '';
    if ( ! is_string( $kind ) || ! isset( prism_weather_labels()[ $kind ] ) ) {
        return [ 'kind' => '', 'temperature' => '', 'provider' => '' ];
    }
    $temp = $value['temperature'] ?? '';
    return [
        'kind' => $kind,
        'temperature' => is_numeric( $temp ) && abs( (float) $temp ) <= 100 ? (string) round( (float) $temp ) : '',
        'provider' => ( $value['provider'] ?? '' ) === 'open-meteo' ? 'open-meteo' : '',
    ];
}

add_action( 'init', static function () {
    register_post_meta( 'prism_note', '_prism_weather', [
        'type' => 'object', 'single' => true, 'default' => prism_clean_weather( [] ),
        'show_in_rest' => [ 'schema' => [
            'type' => 'object', 'additionalProperties' => false,
            'properties' => [
                'kind' => [ 'type' => 'string', 'enum' => array_merge( [ '' ], array_keys( prism_weather_labels() ) ) ],
                'temperature' => [ 'type' => 'string' ],
                'provider' => [ 'type' => 'string', 'enum' => [ '', 'open-meteo' ] ],
            ],
        ] ],
        'sanitize_callback' => 'prism_clean_weather', 'revisions_enabled' => true,
        'auth_callback' => static fn( $allowed, $key, $id ) => current_user_can( 'edit_post', $id ),
    ] );
}, 11 );

if ( ! is_admin() ) return;

add_action( 'admin_enqueue_scripts', static function ( $hook ) {
    global $post;
    $screen = get_current_screen();
    if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) || 'prism_note' !== $screen->post_type ) return;
    $block = $screen->is_block_editor();
    $deps = [ 'wp-element', 'wp-dom-ready' ];
    if ( $block ) $deps = array_merge( $deps, [ 'wp-editor', 'wp-plugins', 'wp-data' ] );
    $file = 'assets/js/note-weather.js';
    wp_enqueue_script( 'prism-note-weather', get_theme_file_uri( $file ), $deps, filemtime( get_theme_file_path( $file ) ), true );
    wp_localize_script( 'prism-note-weather', 'prismWeather', [
        'block' => $block, 'labels' => prism_weather_labels(),
        'value' => prism_clean_weather( get_post_meta( $post->ID, '_prism_weather', true ) ),
    ] );
    $css = 'assets/css/editor-panels.css';
    wp_enqueue_style( 'prism-editor-panels', get_theme_file_uri( $css ), [], filemtime( get_theme_file_path( $css ) ) );
} );

add_action( 'add_meta_boxes_prism_note', static function () {
    if ( get_current_screen()->is_block_editor() ) return;
    add_meta_box( 'prism-note-weather', '天气', static function ( $post ) {
        wp_nonce_field( 'prism_weather_' . $post->ID, 'prism_weather_nonce' );
        echo '<div id="prism-weather-editor"></div>';
    }, 'prism_note', 'side' );
} );

add_action( 'save_post_prism_note', static function ( $id ) {
    if ( ! isset( $_POST['prism_weather_nonce'], $_POST['prism_weather'] )
        || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['prism_weather_nonce'] ) ), 'prism_weather_' . $id )
        || wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) ) return;
    $value = prism_clean_weather( wp_unslash( $_POST['prism_weather'] ) );
    if ( ! $value['kind'] ) delete_post_meta( $id, '_prism_weather' );
    else update_post_meta( $id, '_prism_weather', $value );
} );
