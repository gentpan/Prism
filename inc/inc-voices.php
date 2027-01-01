<?php
defined( 'ABSPATH' ) || exit;

function prism_speech_languages() {
    return [ 'mandarin' => '普通话', 'sichuan' => '四川话', 'shandong' => '山东话' ];
}

function prism_speech_choice() {
    $key = get_theme_mod( 'prism_speech_voice', 'mandarin' );
    return isset( prism_speech_languages()[ $key ] ) ? $key : 'mandarin';
}

function prism_speech_queue() {
    if ( ! defined( 'PRISM_VOICE_QUEUE' ) || ! PRISM_VOICE_QUEUE ) return '';
    $dir = realpath( PRISM_VOICE_QUEUE );
    if ( ! $dir || ! is_dir( $dir ) || ! is_writable( $dir ) ) return '';
    $dir = trailingslashit( wp_normalize_path( $dir ) );
    foreach ( [ ABSPATH, WP_CONTENT_DIR, $_SERVER['DOCUMENT_ROOT'] ?? '' ] as $web ) {
        if ( $web && realpath( $web ) && str_starts_with( $dir, trailingslashit( wp_normalize_path( realpath( $web ) ) ) ) ) return '';
    }
    return $dir;
}

function prism_speech_text( $post ) {
    // Never execute shortcodes or dynamic blocks while saving a post.
    $body = strip_shortcodes( $post->post_content );
    $body = preg_replace( '~<(pre|code|form|script|style|nav|audio|video|iframe)\b[^>]*>.*?</\1\s*>~is', ' ', $body );
    $body = preg_replace( '~</?(?:p|div|li|h[1-6]|br|td|blockquote)\b[^>]*>~i', "\n", $body );
    $text = wp_strip_all_tags( $post->post_title . "\n" . $body );
    $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    return trim( preg_replace( '/\s*\R\s*/u', "\n", $text ) );
}

function prism_speech_job( $id ) {
    $job = get_post_meta( $id, '_prism_speech', true );
    if ( ! is_array( $job ) || ! preg_match( '/^[a-f0-9]{32}$/D', $job['token'] ?? '' ) ) return [];
    $job['voices'] = array_values( array_intersect( array_keys( prism_speech_languages() ), (array) $job['voices'] ) );
    return $job;
}

function prism_speech_remove( $id ) {
    $job = prism_speech_job( $id );
    if ( ! $job ) return;
    $dir = prism_speech_queue();
    if ( $dir ) {
        foreach ( [ '.json', '.failed', '.working' ] as $ext ) {
            $path = $dir . $id . '-' . $job['token'] . $ext;
            if ( is_file( $path ) ) wp_delete_file( $path );
        }
    }
    foreach ( $job['voices'] as $key ) {
        $path = WP_CONTENT_DIR . "/prism-voices/$id/auto-{$job['token']}-$key.mp3";
        if ( is_file( $path ) ) wp_delete_file( $path );
    }
    delete_post_meta( $id, '_prism_speech' );
}

function prism_speech_schedule( $post, $force = false ) {
    if ( ! $post || 'post' !== $post->post_type ) return false;
    $id = $post->ID;
    $old = prism_speech_job( $id );
    if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
        if ( $old ) prism_speech_remove( $id );
        return false;
    }
    $voices = get_theme_mod( 'prism_speech_auto', false ) ? [ prism_speech_choice() ] : [];
    if ( ! $old && ! $voices ) return false;
    $text = prism_speech_text( $post );
    $hash = hash( 'sha256', $text );
    if ( ! $force && $old && $old['hash'] === $hash && ( ! $voices || $voices === $old['voices'] ) ) return true;
    $dir = prism_speech_queue();
    if ( ! $dir || ! $voices || '' === $text ) {
        if ( $old && $old['hash'] !== $hash ) prism_speech_remove( $id );
        return false;
    }
    $token = str_replace( '-', '', wp_generate_uuid4() );
    $file = $dir . "$id-$token.json";
    $data = wp_json_encode( compact( 'id', 'token', 'voices', 'text' ), JSON_UNESCAPED_UNICODE );
    if ( ! $data || @file_put_contents( "$file.tmp", $data ) !== strlen( $data ) || ! @rename( "$file.tmp", $file ) ) {
        if ( is_file( "$file.tmp" ) ) wp_delete_file( "$file.tmp" );
        if ( $old && $old['hash'] !== $hash ) prism_speech_remove( $id );
        return false;
    }
    if ( $old ) prism_speech_remove( $id );
    update_post_meta( $id, '_prism_speech', compact( 'hash', 'voices', 'token' ) );
    return true;
}

add_action( 'wp_after_insert_post', function ( $id, $post ) {
    if ( 'post' === $post->post_type && ! wp_is_post_autosave( $id ) ) prism_speech_schedule( $post );
}, 10, 2 );
add_action( 'before_delete_post', 'prism_speech_remove' );

if ( is_admin() ) require_once __DIR__ . '/inc-voice-settings.php';
