<?php
defined( 'ABSPATH' ) || exit;

function prism_can_publish_note() {
    $caps = get_post_type_object( 'prism_note' )->cap;
    return current_user_can( $caps->create_posts ) && current_user_can( $caps->publish_posts );
}

function prism_note_composer() {
    if ( post_password_required() || ! prism_can_publish_note() ) return;
    $config = [
        'ajax' => admin_url( 'admin-ajax.php' ), 'url' => get_permalink(),
        'nonce' => wp_create_nonce( 'prism_publish_note' ),
        'maxBytes' => current_user_can( 'upload_files' ) ? wp_max_upload_size() : 0,
        'maxPhotos' => 9,
        'weather' => prism_weather_labels(),
    ];
    printf( '<div class="note-compose-root prism-ui" data-composer="%s"></div>', esc_attr( wp_json_encode( $config ) ) );
}

add_action( 'wp_ajax_prism_publish_note', static function () {
    if ( ! check_ajax_referer( 'prism_publish_note', 'nonce', false ) || ! prism_can_publish_note() ) {
        wp_send_json_error( '登录已过期或没有发布权限，请刷新页面。', 403 );
    }
    $field = static fn( $key ) => isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? trim( wp_unslash( $_POST[ $key ] ) ) : '';
    $text = $field( 'text' );
    $photos = json_decode( $field( 'photos' ), true );
    if ( ! is_array( $photos ) || count( $photos ) > 9 ) wp_send_json_error( '最多添加 9 张图片。', 400 );
    if ( ! $photos && '' === $text ) wp_send_json_error( '请填写内容或添加图片。', 400 );
    if ( $_FILES && ! current_user_can( 'upload_files' ) ) wp_send_json_error( '没有上传图片的权限。', 403 );
    // A null entry is a local file at this position. Remote links are never fetched by WordPress.
    foreach ( array_values( $photos ) as $i => $photo ) {
        if ( null === $photo ) {
            if ( ! isset( $_FILES[ "photo_$i" ] ) ) wp_send_json_error( '图片上传不完整，请减少数量或大小。', 400 );
            continue;
        }
        $url = $photo['url'] ?? '';
        if ( ! is_string( $url ) || ! preg_match( '~^https?://~i', $url ) || ! wp_parse_url( $url, PHP_URL_HOST )
            || wp_parse_url( $url, PHP_URL_USER ) || ! esc_url_raw( $url, [ 'http', 'https' ] ) ) {
            wp_send_json_error( '请使用有效的 HTTP 或 HTTPS 图片网址。', 400 );
        }
    }
    $mimes = [ 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' ];
    $mimes = array_intersect( $mimes, get_allowed_mime_types() );
    foreach ( $_FILES as $file ) {
        if ( UPLOAD_ERR_OK !== $file['error'] || $file['size'] > wp_max_upload_size() || ! is_uploaded_file( $file['tmp_name'] )
            || ! in_array( wp_get_image_mime( $file['tmp_name'] ), $mimes, true ) ) {
            wp_send_json_error( '请检查图片大小和格式，支持 JPG、PNG、WebP 和 GIF。', 400 );
        }
    }
    // Stage media under a draft. Only publish after every upload succeeds.
    $post = wp_insert_post( [ 'post_type' => 'prism_note', 'post_status' => 'draft', 'post_content' => wp_slash( esc_html( $text ) ) ], true );
    if ( is_wp_error( $post ) ) wp_send_json_error( '创建说说失败，请稍后重试。', 500 );
    $images = [];
    $fail = static function ( $message ) use ( $post, &$images ) {
        foreach ( $images as $id ) wp_delete_attachment( $id, true );
        wp_delete_post( $post, true );
        wp_send_json_error( $message, 400 );
    };
    // Preserve plain text, including literal shortcode examples.
    $content = str_replace( '[', '&#91;', esc_html( $text ) );
    foreach ( array_values( $photos ) as $i => $photo ) {
        if ( null !== $photo ) {
            $alt = is_string( $photo['alt'] ?? null ) ? sanitize_text_field( $photo['alt'] ) : '';
            $content .= sprintf( "\n\n" . '<img src="%s" alt="%s" referrerpolicy="no-referrer">',
                esc_url( $photo['url'], [ 'http', 'https' ] ), esc_attr( $alt ) );
            continue;
        }
        $key = "photo_$i";
        $id = media_handle_upload( $key, $post, [], [ 'test_form' => false, 'mimes' => $mimes ] );
        if ( is_wp_error( $id ) ) $fail( '图片上传失败，请检查图片格式和大小。' );
        $images[] = $id;
        $src = wp_get_attachment_image_url( $id, 'full' );
        if ( ! $src ) $fail( '无法读取图片，请重新选择。' );
        $content .= sprintf( "\n\n" . '<img class="wp-image-%d" src="%s" alt="">', $id, esc_url( $src ) );
    }
    $place = sanitize_text_field( $field( 'place' ) );
    if ( $place ) update_post_meta( $post, '_prism_note_place', wp_slash( $place ) );
    $weather = prism_clean_weather( json_decode( $field( 'weather' ), true ) );
    if ( $weather['kind'] ) update_post_meta( $post, '_prism_weather', $weather );
    $saved = wp_update_post( wp_slash( [ 'ID' => $post, 'post_content' => trim( $content ), 'post_status' => 'publish' ] ), true );
    if ( is_wp_error( $saved ) ) $fail( '发布失败，请稍后重试。' );
    wp_send_json_success( [ 'id' => $post ] );
} );
