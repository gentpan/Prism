<?php
defined( 'ABSPATH' ) || exit;

// Verify raw database values, even when a plugin stores a serialized object we cannot rewrite.
function prism_webp_check_references( $value, $owners, &$blocked ) {
    if ( ! is_string( $value ) ) return;
    $value = rawurldecode( html_entity_decode( str_ireplace( [ '\/', '\u002f', '\u002e' ], [ '/', '/', '.' ], $value ), ENT_QUOTES | ENT_HTML5 ) );
    $base = wp_parse_url( wp_get_upload_dir()['baseurl'] );
    $host = $base['host'] . ( isset( $base['port'] ) ? ':' . $base['port'] : '' );
    $value = preg_replace_callback( '~(?:https?:)?//([^/\s\'"<>]+)/[^\s\'"<>]*~i', static function ( $m ) use ( $host ) {
        return strcasecmp( $m[1], $host ) === 0 ? $m[0] : ' ';
    }, $value );
    if ( null === $value ) throw new RuntimeException( 'Cannot inspect media URLs.' );
    if ( false === preg_match_all( '~(?:^|[/\s"\'(=>:])([^/\\\\\s"\'<>?#]+?\.(?:jpe?g|png))(?![\w.-])~i', $value, $matches ) ) {
        throw new RuntimeException( 'Cannot inspect image filenames.' );
    }
    foreach ( $matches[1] as $name ) {
        foreach ( $owners[ $name ] ?? [] as $id ) $blocked[ $id ] = '仍有旧文件引用或共享的附件尺寸';
    }
}

// Accept only the exact upload files recorded during conversion, never a path from the browser.
function prism_webp_cleanup_files( $id, $files, $checks, &$result ) {
    if ( ! current_user_can( 'delete_post', $id ) || 'attachment' !== get_post_type( $id )
        || 'image/webp' !== get_post_mime_type( $id ) ) return '附件状态或删除权限已变化';
    $root = realpath( wp_get_upload_dir()['basedir'] );
    $meta = wp_get_attachment_metadata( $id, true );
    $main = get_post_meta( $id, '_wp_attached_file', true );
    if ( ! $root || ! $main || ( $meta['file'] ?? '' ) !== $main || ! in_array( $main, $files, true ) ) {
        return '附件路径未通过核验';
    }
    $registered = [ wp_basename( $main ), $meta['original_image'] ?? '' ];
    foreach ( $meta['sizes'] ?? [] as $size ) $registered[] = $size['file'] ?? '';
    $remove = [];
    foreach ( $files as $old => $new ) {
        if ( ! isset( $checks[ $old ] ) || ! preg_match( '/\.(?:jpe?g|png)$/i', $old )
            || ! str_ends_with( $new, '.webp' ) || ! in_array( wp_basename( $new ), $registered, true )
            || dirname( $old ) !== dirname( $main ) || dirname( $new ) !== dirname( $main ) ) {
            return '缺少原始校验信息或图片尺寸已变化';
        }
        $src = trailingslashit( $root ) . $old;
        $dst = trailingslashit( $root ) . $new;
        if ( realpath( $dst ) !== $dst || ! is_file( $dst ) || ! is_readable( $dst )
            || 'image/webp' !== wp_get_image_mime( $dst ) || hash_file( 'sha256', $dst ) !== $checks[ $old ][1] ) {
            return 'WebP 文件缺失或内容已变化';
        }
        if ( ! file_exists( $src ) && ! is_link( $src ) ) continue;
        if ( realpath( $src ) !== $src || ! is_file( $src ) || ! is_readable( $src )
            || hash_file( 'sha256', $src ) !== $checks[ $old ][0] ) return '旧文件已变化';
        $remove[] = $src;
    }
    // Check the whole attachment before removing any of its files. The full size goes last.
    foreach ( array_reverse( $remove ) as $src ) {
        $bytes = wp_filesize( $src );
        wp_delete_file_from_directory( $src, $root );
        clearstatcache( true, $src );
        if ( file_exists( $src ) ) return '删除失败，请检查文件权限';
        ++$result['removed'];
        $result['bytes'] += $bytes;
    }
    return '';
}

function prism_webp_finish_cleanup( $job ) {
    $result = [ 'removed' => 0, 'bytes' => 0, 'kept' => [] ];
    $retry = get_option( 'prism_webp_retained', [] );
    foreach ( $job['paths'] as $id => $files ) {
        $checks = $job['checks'][ $id ] ?? [];
        $reason = $job['blocked'][ $id ] ?? prism_webp_cleanup_files( $id, $files, $checks, $result );
        unset( $retry[ $id ] );
        if ( $reason ) {
            $result['kept'][] = wp_basename( array_key_first( $files ) ) . ' · ' . $reason;
            if ( $checks ) $retry[ $id ] = compact( 'files', 'checks' );
        }
    }
    if ( $retry ) update_option( 'prism_webp_retained', $retry, false );
    else delete_option( 'prism_webp_retained' );
    return $result;
}
