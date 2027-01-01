<?php
defined( 'ABSPATH' ) || exit;

require_once get_theme_file_path( 'inc/inc-webp-references.php' );
require_once get_theme_file_path( 'inc/inc-webp-cleanup.php' );

function prism_bulk_webp_allowed() {
    return current_user_can( 'manage_options' ) && current_user_can( 'upload_files' );
}

function prism_bulk_webp_candidates() {
    return "post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type IN ('image/jpeg','image/png')";
}

add_action( 'admin_enqueue_scripts', function ( $screen ) {
    if ( 'upload.php' === $screen ) prism_enqueue_bulk_webp();
} );

function prism_enqueue_bulk_webp() {
    if ( ! prism_bulk_webp_allowed() ) return;
    global $wpdb;
    $stats = $wpdb->get_row( "SELECT COUNT(*) AS total, MAX(ID) AS last_id FROM $wpdb->posts WHERE " . prism_bulk_webp_candidates() );
    $js = 'assets/js/bulk-webp.js';
    $css = 'assets/css/bulk-webp.css';
    wp_enqueue_style( 'prism-bulk-webp', get_theme_file_uri( $css ), [], filemtime( get_theme_file_path( $css ) ) );
    wp_enqueue_script( 'prism-bulk-webp', get_theme_file_uri( $js ), [], filemtime( get_theme_file_path( $js ) ), true );
    wp_localize_script( 'prism-bulk-webp', 'prismBulkWebp', [
        'nonce' => wp_create_nonce( 'prism_bulk_webp' ),
        'total' => (int) $stats->total,
        'last' => (int) $stats->last_id,
        'pending' => (bool) get_option( 'prism_webp_pending' ),
        'retained' => count( get_option( 'prism_webp_retained', [] ) ),
        'supported' => wp_image_editor_supports( [ 'mime_type' => 'image/webp' ] ),
    ] );
}

add_action( 'admin_footer-upload.php', 'prism_webp_panel' );

function prism_webp_panel() {
    if ( ! prism_bulk_webp_allowed() ) return;
    ?>
    <section id="prism-webp" aria-label="批量压缩图片" hidden>
        <div class="prism-webp-row">
            <button type="button" class="button button-primary prism-webp-start">一键压缩为 WebP</button>
            <span role="status" aria-live="polite"></span>
            <button type="button" class="button prism-webp-pause" hidden>暂停</button>
            <a href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>" hidden>刷新媒体库</a>
        </div>
        <div class="prism-webp-meter" hidden><div></div></div>
        <p>处理整个媒体库的 JPG 和静态 PNG，自动更新站内图片网址。核验通过后删除原图和旧缩略图，站外旧链接可能失效。</p>
        <details hidden><summary>查看保留、跳过和失败的图片</summary><ul></ul></details>
    </section>
    <?php
}

// Encode each existing crop rather than recreating custom crops from today's size settings.
function prism_bulk_webp_convert( $id, $job ) {
    global $wpdb;
    if ( ! current_user_can( 'edit_post', $id ) ) return [ 'skip' => '没有编辑权限' ];
    $file = get_attached_file( $id, true );
    $root = realpath( wp_get_upload_dir()['basedir'] );
    if ( ! $root || ! $file || ! is_file( $file ) || ! str_starts_with( (string) realpath( $file ), trailingslashit( $root ) ) ) {
        return [ 'error' => '找不到本地原图' ];
    }
    $old = wp_get_attachment_metadata( $id, true );
    $meta = $old ?: [];
    $dir = dirname( $file );
    $full = wp_basename( $file );
    $names = [ $full ];
    if ( ! empty( $meta['original_image'] ) ) $names[] = $meta['original_image'];
    foreach ( $meta['sizes'] ?? [] as $size ) $names[] = $size['file'] ?? '';
    $targets = [];
    $committed = false;
    $switching = false;
    $paths = [];
    try {
        foreach ( array_unique( $names ) as $name ) {
            if ( ! $name || wp_basename( $name ) !== $name || str_contains( $name, '\\' ) ) {
                return [ 'error' => '附件的尺寸信息无效' ];
            }
            $src = path_join( $dir, $name );
            if ( ! is_file( $src ) || is_link( $src ) || ! is_readable( $src ) ) {
                return [ 'error' => '缺少或无法读取 ' . $name ];
            }
            $info = wp_getimagesize( $src );
            if ( ! $info ) return [ 'error' => '图片损坏或无法读取' ];
            if ( 'image/png' === $info['mime'] && ! prism_static_png( $src ) ) return [ 'skip' => '保留动画 PNG' ];
            if ( ! in_array( $info['mime'], [ 'image/jpeg', 'image/png' ], true ) ) {
                if ( $name === $full ) return [ 'skip' => '原图格式不匹配' ];
                continue;
            }
            $before = hash_file( 'sha256', $src );
            $target = prism_encode_webp( $src );
            if ( ! $target ) return [ 'error' => '无法编码 ' . $name ];
            $targets[ $name ] = $target;
            $relative = _wp_relative_upload_path( $src );
            $paths[ $relative ] = _wp_relative_upload_path( $target );
            $after = hash_file( 'sha256', $target );
            $dimensions = wp_getimagesize( $target );
            if ( ! $before || ! $after || ! $dimensions || $dimensions[0] !== $info[0] || $dimensions[1] !== $info[1] ) {
                return [ 'error' => '图片尺寸或文件校验失败' ];
            }
            $job['checks'][ $id ][ $relative ] = [ $before, $after ];
            if ( $name === $full ) {
                $meta['file'] = _wp_relative_upload_path( $target );
                $meta['width'] = $info[0];
                $meta['height'] = $info[1];
                $meta['filesize'] = wp_filesize( $target );
            }
        }
        if ( isset( $meta['original_image'], $targets[ $meta['original_image'] ] ) ) {
            $meta['original_image'] = wp_basename( $targets[ $meta['original_image'] ] );
        }
        foreach ( $meta['sizes'] ?? [] as $key => $size ) {
            $target = $targets[ $size['file'] ] ?? '';
            if ( ! $target ) continue;
            $meta['sizes'][ $key ]['file'] = wp_basename( $target );
            $meta['sizes'][ $key ]['mime-type'] = 'image/webp';
            $meta['sizes'][ $key ]['filesize'] = wp_filesize( $target );
        }

        // Persist the URL work before switching the attachment, so closing the tab is safe.
        $job['paths'][ $id ] = $paths;
        if ( ! update_option( 'prism_webp_pending', $job, false ) ) return [ 'error' => '无法保存更新队列' ];
        $switching = true;
        if ( ! update_attached_file( $id, $targets[ $full ] )
            || ! wp_update_attachment_metadata( $id, $meta )
            || ! $wpdb->update( $wpdb->posts, [ 'post_mime_type' => 'image/webp' ],
                [ 'ID' => $id, 'post_mime_type' => get_post_mime_type( $id ) ] ) ) {
            return [ 'error' => '无法更新附件，已保留原图' ];
        }
        $committed = true;
        clean_post_cache( $id );
        return [ 'converted' => true ];
    } finally {
        if ( $switching && ! $committed ) {
            update_attached_file( $id, $file );
            wp_update_attachment_metadata( $id, $old );
            unset( $job['paths'][ $id ], $job['checks'][ $id ] );
            update_option( 'prism_webp_pending', $job, false );
            clean_post_cache( $id );
        }
        if ( ! $committed && ( ! $switching || ( get_attached_file( $id, true ) === $file && wp_get_attachment_metadata( $id, true ) === $old ) ) ) {
            foreach ( $targets as $target ) wp_delete_file( $target );
        }
    }
}

// One attachment per request. Rewrite references in groups to avoid a site scan per image.
function prism_bulk_webp_step( $after, $last ) {
    global $wpdb;
    $job = get_option( 'prism_webp_pending', [] );
    if ( ! $job && ! empty( $_POST['begin'] ) ) {
        foreach ( array_slice( get_option( 'prism_webp_retained', [] ), 0, 50, true ) as $key => $entry ) {
            $job['paths'][ $key ] = $entry['files'];
            $job['checks'][ $key ] = $entry['checks'];
        }
    }
    $id = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT ID FROM $wpdb->posts WHERE " . prism_bulk_webp_candidates() . ' AND ID > %d AND ID <= %d ORDER BY ID LIMIT 1',
        $after, $last
    ) );
    if ( $wpdb->last_error ) throw new RuntimeException( $wpdb->last_error );
    if ( ! empty( $job['paths'] ) && ( ! $after || ! $id || isset( $job['table'] ) || count( $job['paths'] ) >= 50 ) ) {
        return prism_webp_rewrite_batch( $job );
    }
    if ( ! $id ) return [ 'done' => true ];
    return [ 'id' => $id, 'name' => wp_basename( (string) get_attached_file( $id, true ) ) ] + prism_bulk_webp_convert( $id, $job );
}

add_action( 'wp_ajax_prism_bulk_webp', function () {
    check_ajax_referer( 'prism_bulk_webp', 'nonce' );
    if ( ! prism_bulk_webp_allowed() ) wp_send_json_error( '需要管理员权限。', 403 );
    if ( ! wp_image_editor_supports( [ 'mime_type' => 'image/webp' ] ) ) wp_send_json_error( '服务器暂不支持 WebP 编码。' );
    $lock = 'prism_bulk_webp_lock';
    $expires = (int) get_option( $lock );
    if ( $expires && $expires < time() ) delete_option( $lock );
    if ( ! add_option( $lock, time() + 300, '', false ) ) wp_send_json_error( '另一个窗口正在处理图片，请稍后重试。' );
    try {
        $result = prism_bulk_webp_step( absint( $_POST['after'] ?? 0 ), absint( $_POST['last'] ?? 0 ) );
    } catch ( Throwable $exception ) {
        $error = '本次处理未完成，请检查服务器日志后重试。';
        error_log( 'Prism WebP: ' . $exception->getMessage() );
    } finally {
        delete_option( $lock );
    }
    if ( isset( $error ) ) wp_send_json_error( $error );
    wp_send_json_success( $result );
} );
