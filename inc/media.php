<?php
defined( 'ABSPATH' ) || exit;

// Images.
function prism_feed_thumbnail( $post ) {
    return get_the_post_thumbnail( $post, 'medium_large', [
        'loading' => 'lazy', 'decoding' => 'async', 'fetchpriority' => 'auto', 'data-no-zoom' => 'true',
    ] );
}

// Let the browser discover the first cover immediately. Keep the native responsive
// markup available without JavaScript, but defer later requests until near the viewport.
function prism_lazy_cover( $image ) {
    static $first = true;
    if ( ! $image || ! is_home() ) return $image;
    if ( $first ) {
        $first = false;
        return $image;
    }
    $tag = new WP_HTML_Tag_Processor( $image );
    if ( ! $tag->next_tag( 'img' ) || ! $tag->get_attribute( 'src' ) ) return $image;
    foreach ( [ 'src', 'srcset' ] as $attribute ) {
        $value = $tag->get_attribute( $attribute );
        if ( ! $value ) continue;
        $tag->set_attribute( 'data-cover-' . $attribute, $value );
        $tag->remove_attribute( $attribute );
    }
    return $tag->get_updated_html() . '<noscript>' . $image . '</noscript>';
}

// Feed covers link to posts. Standard page images open in the lightbox.
function prism_post_photo( $in_list = false ) {
    if ( post_password_required() || ! has_post_thumbnail() ) return;
    $image = $in_list ? prism_feed_thumbnail( get_the_ID() )
        : get_the_post_thumbnail( get_the_ID(), 'large', [ 'loading' => 'eager', 'decoding' => 'async' ] );
    if ( ! $image ) return;
    $url = $in_list ? get_permalink() : get_the_post_thumbnail_url( get_the_ID(), 'full' );
    if ( ! $url ) return;
    ?>
    <a class="prism-photo <?php echo $in_list ? 'entry-photo' : 'post-photo'; ?>" <?php echo $in_list ? 'data-no-zoom' : 'data-no-pjax'; ?>
       href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( ( $in_list ? '阅读文章 · ' : '放大图片 · ' ) . prism_title() ); ?>">
        <?php echo $in_list ? prism_lazy_cover( $image ) : $image; ?>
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

// Webp references.
if ( is_admin() ) {
    // Match only URLs belonging to this upload directory. Queries and fragments stay intact.
    function prism_webp_replace_urls( $value, $paths, $depth = 0 ) {
        if ( $depth > 32 ) return $value;
        if ( is_array( $value ) ) {
            foreach ( $value as $key => $item ) $value[ $key ] = prism_webp_replace_urls( $item, $paths, $depth + 1 );
            return $value;
        }
        if ( ! is_string( $value ) || ! $value ) return $value;
        if ( is_serialized( $value ) ) {
            // Never run object hydration hooks or replace bytes inside serialized lengths.
            if ( preg_match( '/(?:^|[;{])(?:O|C|R|r):\d+[:;]/', $value ) ) return $value;
            $data = @unserialize( $value, [ 'allowed_classes' => false, 'max_depth' => 32 ] );
            if ( ( ! is_array( $data ) && ! is_string( $data ) ) || serialize( $data ) !== $value ) return $value;
            return serialize( prism_webp_replace_urls( $data, $paths, $depth + 1 ) );
        }

        static $pattern;
        if ( ! $pattern ) {
            $base = trailingslashit( wp_get_upload_dir()['baseurl'] );
            $absolute = preg_quote( preg_replace( '~^https?:~i', '', $base ), '~' );
            $relative = preg_quote( wp_parse_url( $base, PHP_URL_PATH ), '~' );
            $prefix = str_replace( '/', '\\\\?/', '(?:(?:https?:)?' . $absolute . '|' . $relative . ')' );
            $pattern = '~(?<![\w./:@%+-])(' . $prefix . ')([^\s"\'<>?#]+?\.(?:jpe?g|png))(?=$|[\s"\'<>?#),\]\\\\])~i';
        }
        return preg_replace_callback( $pattern, static function ( $matches ) use ( $paths ) {
            $path = str_replace( '\/', '/', $matches[2] );
            $next = $paths[ $path ] ?? null;
            if ( ! $next && isset( $paths[ rawurldecode( $path ) ] ) ) {
                $next = implode( '/', array_map( 'rawurlencode', explode( '/', $paths[ rawurldecode( $path ) ] ) ) );
            }
            if ( ! $next ) return $matches[0];
            if ( str_contains( $matches[0], '\/' ) ) $next = str_replace( '/', '\/', $next );
            return $matches[1] . $next;
        }, $value ) ?? $value;
    }

    // Include revisions so restoring a draft never restores an obsolete image URL. GUIDs stay immutable.
    function prism_webp_reference_sources( $verify ) {
        global $wpdb;
        $sources = [
            [ $wpdb->posts, 'ID', 'ID', [ 'post_content', 'post_excerpt', 'post_content_filtered' ], '1=1', 'post' ],
            [ $wpdb->postmeta, 'meta_id', 'post_id', [ 'meta_value' ], $verify ? '1=1' : "meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes')", 'post_meta' ],
            [ $wpdb->termmeta, 'meta_id', 'term_id', [ 'meta_value' ], '1=1', 'term_meta' ],
            [ $wpdb->term_taxonomy, 'term_taxonomy_id', 'term_taxonomy_id', [ 'description' ], '1=1', 'terms' ],
            [ $wpdb->options, 'option_id', 'option_name', [ 'option_value' ],
                $verify ? "option_name NOT IN ('prism_webp_pending','prism_webp_retained') AND option_name NOT LIKE '_transient_%' AND option_name NOT LIKE '_site_transient_%'" :
                "(option_name LIKE 'theme_mods_%' OR option_name LIKE 'widget_%' OR option_name LIKE 'prism_%') AND option_name NOT IN ('prism_webp_pending','prism_webp_retained')", 'options' ],
            [ $wpdb->comments, 'comment_ID', 'comment_ID', [ 'comment_content', 'comment_author_url' ], '1=1', 'comment' ],
            [ $wpdb->links, 'link_id', 'link_id', [ 'link_image', 'link_description', 'link_url' ], '1=1', 'bookmark' ],
        ];
        if ( $verify ) {
            $sources[] = [ $wpdb->usermeta, 'umeta_id', 'user_id', [ 'meta_value' ], '1=1', 'user_meta' ];
            $sources[] = [ $wpdb->commentmeta, 'meta_id', 'comment_id', [ 'meta_value' ], '1=1', 'comment_meta' ];
        }
        return $sources;
    }

    function prism_webp_clear_reference_cache( $group, $id ) {
        switch ( $group ) {
            case 'post': clean_post_cache( $id ); break;
            case 'comment': clean_comment_cache( $id ); break;
            case 'bookmark': clean_bookmark_cache( $id ); break;
            case 'terms': clean_term_cache( $id, '', false ); break;
            case 'options':
                wp_cache_delete( 'alloptions', 'options' );
                wp_cache_delete( $id, 'options' );
                break;
            default: wp_cache_delete( $id, $group );
        }
    }

    function prism_webp_rewrite_batch( $job ) {
        global $wpdb;
        $verify = ! empty( $job['verify'] );
        $owners = [];
        $paths = [];
        foreach ( $job['paths'] as $id => $files ) {
            if ( $verify ) {
                foreach ( $files as $old => $new ) $owners[ wp_basename( $old ) ][] = $id;
                continue;
            }
            if ( 'image/webp' !== get_post_mime_type( $id ) ) continue;
            // A paused job may resume after the attachment was edited or removed.
            if ( ! in_array( get_post_meta( $id, '_wp_attached_file', true ), $files, true ) ) continue;
            foreach ( $files as $old => $new ) {
                $target = path_join( wp_get_upload_dir()['basedir'], $new );
                if ( ! is_file( $target ) || ! is_readable( $target ) || 'image/webp' !== wp_get_image_mime( $target ) ) continue 2;
            }
            $paths += $files;
        }
        $sources = prism_webp_reference_sources( $verify );
        $index = $job['table'] ?? 0;
        $after = (int) ( $job['after'] ?? 0 );
        $changed = 0;
        $start = microtime( true );
        do {
            [ $table, $key, $owner, $fields, $scope, $cache ] = $sources[ $index ];
            $columns = implode( ', ', array_unique( array_merge( [ $key, $owner ], $fields ) ) );
            $conditions = [];
            foreach ( $fields as $field ) {
                $conditions[] = "($field LIKE '%.jp%' OR $field LIKE '%.png%')";
                if ( $verify ) $conditions[] = "($field LIKE '%2ejp%' OR $field LIKE '%2epng%')";
            }
            $where = implode( ' OR ', $conditions );
            $rows = $wpdb->get_results( "SELECT $columns FROM $table WHERE $key > $after AND $scope AND ($where) ORDER BY $key LIMIT 100", ARRAY_A );
            if ( $wpdb->last_error ) throw new RuntimeException( $wpdb->last_error );
            foreach ( $rows as $row ) {
                $after = (int) $row[ $key ];
                $updates = [];
                $match = [ $key => $after ];
                foreach ( $fields as $field ) {
                    if ( $verify ) {
                        prism_webp_check_references( $row[ $field ], $owners, $job['blocked'] );
                        continue;
                    }
                    $next = prism_webp_replace_urls( $row[ $field ], $paths );
                    if ( $next === $row[ $field ] ) continue;
                    $updates[ $field ] = $next;
                    $match[ $field ] = $row[ $field ];
                }
                if ( ! $updates ) continue;
                // Compare original content before writing, so a simultaneous edit wins.
                if ( ! $wpdb->update( $table, $updates, $match ) ) {
                    throw new RuntimeException( $wpdb->last_error ?: 'Content changed while updating image references.' );
                }
                prism_webp_clear_reference_cache( $cache, $row[ $owner ] );
                ++$changed;
            }
            if ( count( $rows ) < 100 ) {
                ++$index;
                $after = 0;
            }
        } while ( isset( $sources[ $index ] ) && microtime( true ) - $start < 2 );

        $result = [ 'references' => $changed, 'checking' => $verify ];
        if ( ! isset( $sources[ $index ] ) && $verify ) {
            $result += prism_webp_finish_cleanup( $job );
            if ( ! delete_option( 'prism_webp_pending' ) ) throw new RuntimeException( 'Could not clear completed queue.' );
        } else {
            if ( ! isset( $sources[ $index ] ) ) {
                $job['verify'] = true;
                $job['blocked'] = [];
                $index = 0;
            }
            $job['table'] = $index;
            $job['after'] = $after;
            if ( ! update_option( 'prism_webp_pending', $job, false ) ) throw new RuntimeException( 'Could not save cursor.' );
        }
        return $result;
    }

// Webp cleanup.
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

// Bulk webp.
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
        prism_admin_assets();
        wp_localize_script( 'prism-admin', 'prismBulkWebp', [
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
}
