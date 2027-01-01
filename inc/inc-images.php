<?php
defined( 'ABSPATH' ) || exit;

// Feed covers link to posts. Post headers are decorative containers, outside the body lightbox.
function prism_post_photo( $in_list = false ) {
    if ( post_password_required() || ! has_post_thumbnail() ) return;
    $attributes = $in_list
        ? [ 'loading' => 'lazy', 'fetchpriority' => 'auto', 'decoding' => 'async' ]
        : [ 'loading' => 'eager', 'decoding' => 'async' ];
    $image = get_the_post_thumbnail( get_the_ID(), $in_list ? 'medium_large' : 'large', $attributes );
    if ( ! $image ) return;
    if ( ! $in_list && is_singular( 'post' ) ) {
        echo '<div class="prism-photo post-photo" data-no-zoom>' . $image . '</div>';
        return;
    }
    $url = $in_list ? get_permalink() : get_the_post_thumbnail_url( get_the_ID(), 'full' );
    if ( ! $url ) return;
    ?>
    <a class="prism-photo <?php echo $in_list ? 'entry-photo' : 'post-photo'; ?>" <?php echo $in_list ? 'data-no-zoom' : 'data-no-pjax'; ?>
       href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( ( $in_list ? '阅读文章 · ' : '放大图片 · ' ) . prism_title() ); ?>">
        <?php echo $image; ?>
    </a>
    <?php
}

add_filter( 'wp_content_img_tag', function ( $html, $context, $attachment_id ) {
    if ( 'the_content' !== $context || ! is_singular() || is_feed() ) return $html;
    $tag = new WP_HTML_Tag_Processor( $html );
    if ( ! $tag->next_tag( 'img' ) ) return $html;
    if ( ! $tag->get_attribute( 'loading' ) && 'high' !== $tag->get_attribute( 'fetchpriority' ) ) {
        $tag->set_attribute( 'loading', 'lazy' );
    }
    if ( $attachment_id ) {
        $source = wp_get_attachment_image_url( $attachment_id, 'full' );
        if ( $source ) $tag->set_attribute( 'data-prism-full', esc_url_raw( $source ) );
    }
    return $tag->get_updated_html();
}, 10, 3 );

// APNG has an animation control chunk before its first frame. Avoid flattening it.
function prism_static_png( $path ) {
    $stream = fopen( $path, 'rb' );
    if ( ! $stream ) return false;
    try {
        if ( fread( $stream, 8 ) !== "\x89PNG\r\n\x1a\n" ) return false;
        while ( strlen( $chunk = fread( $stream, 8 ) ) === 8 ) {
            $type = substr( $chunk, 4 );
            if ( 'IDAT' === $type ) return true;
            if ( 'acTL' === $type || 'IEND' === $type ) return false;
            $length = unpack( 'N', $chunk )[1];
            if ( 0 !== fseek( $stream, $length + 4, SEEK_CUR ) ) break;
        }
        return false;
    } finally {
        fclose( $stream );
    }
}

// The caller decides whether the source is a temporary upload or a published file.
function prism_encode_webp( $path, $limit = 0, $rotate = false ) {
    $editor = wp_get_image_editor( $path );
    if ( is_wp_error( $editor ) || ! $editor->supports_mime_type( 'image/webp' )
        || ( $rotate && is_wp_error( $editor->maybe_exif_rotate() ) ) ) return false;
    if ( $limit ) $info = $editor->get_size();
    if ( $limit && max( $info['width'], $info['height'] ) > $limit && is_wp_error( $editor->resize( $limit, $limit, false ) ) ) return false;
    if ( is_wp_error( $editor->set_quality( 82 ) ) ) return false;

    $dir = dirname( $path );
    $name = wp_unique_filename( $dir, pathinfo( $path, PATHINFO_FILENAME ) . '.webp' );
    $target = path_join( $dir, $name );
    $result = $editor->save( $target, 'image/webp' );
    if ( is_wp_error( $result ) || $result['path'] !== $target || 'image/webp' !== wp_get_image_mime( $target ) ) {
        if ( is_file( $target ) ) wp_delete_file( $target );
        return false;
    }
    return $target;
}

// Convert before WordPress creates the attachment and its responsive sizes.
// A zero limit leaves large-image scaling to WordPress.
function prism_upload_webp( $upload, $limit = 0 ) {
    if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) || ! current_user_can( 'upload_files' ) ) {
        return $upload;
    }
    $path = $upload['file'];
    $info = wp_getimagesize( $path );
    if ( ! $info || ! in_array( $info['mime'], [ 'image/jpeg', 'image/png' ], true )
        || ( 'image/png' === $info['mime'] && ! prism_static_png( $path ) )
        || ! wp_image_editor_supports( [ 'mime_type' => 'image/webp' ] ) ) {
        return $upload;
    }

    $target = prism_encode_webp( $path, $limit, true );
    if ( ! $target ) return $upload;
    $upload['file'] = $target;
    $upload['url'] = trailingslashit( dirname( $upload['url'] ) ) . wp_basename( $target );
    $upload['type'] = 'image/webp';
    wp_delete_file( $path );
    return $upload;
}

// Generate all sizes from the server's WebP, including in editors without a parent post.
add_filter( 'wp_client_side_media_processing_enabled', function ( $enabled ) {
    return $enabled && ! is_admin();
} );

function prism_media_upload( $upload, $context ) {
    // Category pickers apply their own size limits. Never convert sideloads or URLs.
    if ( 'upload' !== $context || isset( $_POST['prism_category_image'] )
        || ! in_array( $upload['type'] ?? '', [ 'image/jpeg', 'image/png' ], true ) ) {
        return $upload;
    }

    // Core media dialogs, the Customizer and the basic browser uploader share this field.
    if ( is_admin() && ( isset( $_FILES['async-upload'] ) || 'prism_publish_note' === ( $_POST['action'] ?? '' ) ) ) {
        return prism_upload_webp( $upload );
    }

    // Block editors upload over REST. Patterns and other unattached media can omit the post ID.
    if ( wp_is_serving_rest_request() && isset( $_FILES['file'] ) ) {
        $id = $_POST['post'] ?? $_GET['post'] ?? 0;
        if ( str_starts_with( (string) wp_get_referer(), admin_url() )
            || ( is_numeric( $id ) && (int) $id > 0 && current_user_can( 'edit_post', (int) $id ) ) ) {
            return prism_upload_webp( $upload );
        }
    }
    return $upload;
}
add_filter( 'wp_handle_upload', 'prism_media_upload', 10, 2 );
