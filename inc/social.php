<?php
defined( 'ABSPATH' ) || exit;

// Notes.
// Notes can join the mixed home layouts without entering search results.
add_action( 'init', function () {
    if ( ! post_type_exists( 'talk' ) && in_array( 'talk', prism_note_types(), true ) ) {
        register_post_type( 'talk', [
            'label' => '旧说说', 'public' => false, 'show_ui' => true, 'show_in_menu' => 'edit.php?post_type=prism_note',
            'rewrite' => false, 'query_var' => false, 'supports' => [ 'editor', 'author', 'thumbnail', 'comments' ],
        ] );
        add_action( 'save_post_talk', 'prism_note_discussion_configured' );
    }
    register_post_type( 'prism_note', [
        'label' => '说说',
        'labels' => [
            'name' => '说说', 'singular_name' => '说说', 'add_new' => '写说说',
            'add_new_item' => '写说说', 'edit_item' => '编辑说说', 'all_items' => '全部说说',
            'not_found' => '暂时没有说说', 'search_items' => '搜索说说',
        ],
        'public' => true, 'publicly_queryable' => false, 'exclude_from_search' => true,
        'show_in_nav_menus' => false, 'show_in_rest' => true, 'rewrite' => false,
        'query_var' => false, 'menu_icon' => 'dashicons-format-status',
        'supports' => [ 'editor', 'author', 'thumbnail', 'revisions', 'comments', 'custom-fields' ],
    ] );
} );

function prism_note_photo( $note ) {
    $photo = prism_feed_thumbnail( $note );
    if ( $photo ) return $photo;

    $html = new WP_HTML_Tag_Processor( $note->post_content );
    while ( $html->next_tag( 'img' ) ) {
        $src = esc_url( (string) $html->get_attribute( 'src' ), [ 'http', 'https' ] );
        if ( ! $src ) continue;
        return sprintf( '<img loading="lazy" decoding="async" data-no-zoom src="%s" alt="%s">',
            $src, esc_attr( (string) $html->get_attribute( 'alt' ) )
        );
    }
    return '';
}

// Use the same complete hashtags for the home summary and the note index.
// Skip HTML attributes, links and code so anchors and examples stay intact.
function prism_extract_note_keywords( $content, &$keywords ) {
    $keywords = [];
    $pattern = '~(?:<(pre|code|a|script|style)\b[^>]*>.*?</\1>|<[^>]+>)(*SKIP)(*F)'
        . '|(?<![a-zA-Z0-9_/#＃])[#＃]([\p{L}\p{N}_][\p{L}\p{M}\p{N}_-]*)~isu';
    $clean = preg_replace_callback( $pattern, static function ( $match ) use ( &$keywords ) {
        $keywords[] = $match[2];
        return '';
    }, $content );
    $keywords = array_unique( $keywords );
    return $clean ?? $content;
}

function prism_note_summary( $note, &$keywords = null ) {
    $content = strip_shortcodes( $note->post_content );
    if ( null !== $keywords ) $content = prism_extract_note_keywords( $content, $keywords );
    $text = trim( wp_strip_all_tags( $content, true ) );
    return $text ? wp_html_excerpt( $text, 100, '…' ) : '分享了新的动态';
}

add_filter( 'the_title', function ( $title, $id ) {
    if ( is_admin() && $id && ! $title && 'prism_note' === get_post_type( $id ) ) {
        return esc_html( prism_note_summary( get_post( $id ) ) );
    }
    return $title;
}, 10, 2 );

// Index complete hashtags on save, separately from article tags. Editing a
// note in wp-admin also removes terms that no longer appear in the text.
add_action( 'save_post_prism_note', static function ( $id, $post ) {
    if ( wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) ) return;
    prism_extract_note_keywords( $post->post_content, $keywords );
    $previous = get_post_meta( $id, '_prism_note_keyword' );
    foreach ( array_diff( $previous, $keywords ) as $word ) delete_post_meta( $id, '_prism_note_keyword', $word );
    foreach ( array_diff( $keywords, $previous ) as $word ) add_post_meta( $id, '_prism_note_keyword', $word );
}, 10, 2 );

// Only expose legacy talks on sites that already have a public talks page.
function prism_note_types() {
    static $types;
    if ( ! isset( $types ) ) {
        $types = [ 'prism_note' ];
        if ( prism_public_template_page( 'page-templates/talks.php' ) ) $types[] = 'talk';
    }
    return $types;
}

function prism_notes_query( $limit, $page = 1, $note_id = 0, $keyword = '', $day = null ) {
    $args = [
        'post_type' => prism_note_types(), 'post_status' => 'publish', 'p' => $note_id, 'has_password' => false,
        'posts_per_page' => $limit, 'paged' => $page, 'no_found_rows' => 1 === $limit,
        'orderby' => [ 'date' => 'DESC', 'ID' => 'DESC' ],
    ];
    if ( $day ) $args['date_query'] = [ [
        'year' => (int) $day->format( 'Y' ), 'month' => (int) $day->format( 'n' ), 'day' => (int) $day->format( 'j' ),
    ] ];
    if ( '' !== $keyword ) {
        $args['meta_key'] = '_prism_note_keyword';
        $args['meta_value'] = $keyword;
    }
    return new WP_Query( $args );
}

// Before the editor supported discussion, core set every note to "closed".
// Only those unconfigured notes inherit the site's default. Respect later edits.
function prism_note_discussion_configured( $id ) {
    if ( ! wp_is_post_autosave( $id ) ) update_post_meta( $id, '_prism_discussion_configured', 1 );
}
add_action( 'save_post_prism_note', 'prism_note_discussion_configured' );
add_filter( 'comments_open', function ( $open, $id ) {
    if ( $open ) return $open;
    $type = get_post_type( $id );
    // Leave third-party registrations of "talk" and their discussion rules alone.
    if ( 'prism_note' !== $type && ! ( 'talk' === $type && has_action( 'save_post_talk', 'prism_note_discussion_configured' ) ) ) return $open;
    if ( get_post_meta( $id, '_prism_discussion_configured', true ) ) return $open;
    return 'open' === get_option( 'default_comment_status' );
}, 1, 2 );

function prism_note_voter( $id, $create = false ) {
    if ( is_user_logged_in() ) return wp_hash( $id . ':user:' . get_current_user_id() );
    $token = $_COOKIE['prism_voter'] ?? '';
    if ( ! is_string( $token ) || ! wp_is_uuid( $token, 4 ) ) {
        if ( ! $create ) return '';
        $token = wp_generate_uuid4();
        setcookie( 'prism_voter', $token, [
            'expires' => time() + YEAR_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(),
            'httponly' => true, 'samesite' => 'Lax',
        ] );
    }
    return wp_hash( $id . ':visitor:' . $token );
}

function prism_note_likes( $id, $voter ) {
    $votes = array_unique( get_post_meta( $id, '_prism_note_vote' ) );
    return [ 'likes' => count( $votes ), 'liked' => in_array( $voter, $votes, true ) ];
}

function prism_comment_timestamp( $comment ) {
    $gmt = $comment->comment_date_gmt;
    if ( $gmt && '0000-00-00 00:00:00' !== $gmt ) return strtotime( $gmt . ' UTC' );
    return ( new DateTimeImmutable( $comment->comment_date, wp_timezone() ) )->getTimestamp();
}

function prism_comment_age( $timestamp ) {
    $age = max( 1, time() - $timestamp );
    if ( $age < MINUTE_IN_SECONDS ) return $age . ' 秒前';
    if ( $age < HOUR_IN_SECONDS ) return intdiv( $age, MINUTE_IN_SECONDS ) . ' 分钟前';
    if ( $age < DAY_IN_SECONDS ) return intdiv( $age, HOUR_IN_SECONDS ) . ' 小时前';
    if ( $age < MONTH_IN_SECONDS ) return intdiv( $age, DAY_IN_SECONDS ) . ' 天前';
    if ( $age < YEAR_IN_SECONDS ) return intdiv( $age, MONTH_IN_SECONDS ) . ' 个月前';
    return intdiv( $age, YEAR_IN_SECONDS ) . ' 年前';
}

function prism_note_comment_row( $comment ) {
    return [
        'id' => (int) $comment->comment_ID,
        'name' => wp_strip_all_tags( get_comment_author( $comment ) ) ?: '访客',
        'url' => esc_url_raw( get_comment_author_url( $comment ), [ 'https', 'http' ] ),
        'avatar' => get_option( 'show_avatars' ) ? get_avatar_url( $comment, [ 'size' => 84, 'default' => 'blank' ] ) : '',
        'badges' => prism_comment_badges( $comment ),
        'date' => get_comment_date( 'Y-m-d H:i', $comment ),
        'datetime' => gmdate( 'c', prism_comment_timestamp( $comment ) ),
        'source' => prism_comment_source( $comment ),
        'text' => wp_specialchars_decode( wp_strip_all_tags( $comment->comment_content ), ENT_QUOTES ),
    ];
}

// Fetch a short page only when a reader opens this card. Never include emails or pending replies.
function prism_note_replies( $id, $offset = 0 ) {
    $comments = get_comments( [
        'post_id' => $id, 'type' => 'comment', 'status' => 'approve',
        'orderby' => 'comment_ID', 'order' => 'DESC', 'number' => 11, 'offset' => $offset,
    ] );
    $rows = [];
    foreach ( prism_prime_comment_regions( array_slice( $comments, 0, 10 ) ) as $comment ) {
        $rows[] = prism_note_comment_row( $comment );
    }
    return [ 'rows' => $rows, 'more' => count( $comments ) > 10, 'count' => (int) get_comments_number( $id ) ];
}

function prism_note_interact() {
    $id = absint( $_POST['note'] ?? 0 );
    if ( ! check_ajax_referer( 'prism_note_' . $id, 'nonce', false ) ) {
        wp_send_json_error( '页面已过期，请刷新后重试。', 403 );
    }
    $note = get_post( $id );
    if ( ! $id || ! $note || ! in_array( $note->post_type, prism_note_types(), true ) || 'publish' !== $note->post_status || '' !== $note->post_password ) {
        wp_send_json_error( '这条说说已不可用。', 404 );
    }
    if ( isset( $_POST['offset'] ) ) wp_send_json_success( prism_note_replies( $id, absint( $_POST['offset'] ) ) );
    $like = $_POST['liked'] ?? '';
    if ( ! in_array( $like, [ '0', '1' ], true ) ) wp_send_json_error( '操作无效。', 400 );
    $voter = prism_note_voter( $id, '1' === $like );
    $state = prism_note_likes( $id, $voter );
    if ( $state['liked'] !== ( '1' === $like ) ) {
        if ( '1' === $like ) add_post_meta( $id, '_prism_note_vote', $voter );
        else delete_post_meta( $id, '_prism_note_vote', $voter );
        $state = prism_note_likes( $id, $voter );
        if ( $state['liked'] !== ( '1' === $like ) ) wp_send_json_error( '操作失败，请重试。', 500 );
    }
    wp_send_json_success( $state );
}
add_action( 'wp_ajax_prism_note_interact', 'prism_note_interact' );
add_action( 'wp_ajax_nopriv_prism_note_interact', 'prism_note_interact' );

// Note publish.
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
    $place = prism_clean_note_place( $field( 'place' ) );
    if ( $place ) update_post_meta( $post, '_prism_note_place', wp_slash( $place ) );
    $weather = prism_clean_weather( json_decode( $field( 'weather' ), true ) );
    if ( $weather['kind'] ) update_post_meta( $post, '_prism_weather', $weather );
    $saved = wp_update_post( wp_slash( [ 'ID' => $post, 'post_content' => trim( $content ), 'post_status' => 'publish' ] ), true );
    if ( is_wp_error( $saved ) ) $fail( '发布失败，请稍后重试。' );
    wp_send_json_success( [ 'id' => $post ] );
} );

// Note weather.
function prism_weather_labels() {
    return [
        'sun' => '晴', 'moon' => '晴夜', 'partly' => '多云', 'cloud' => '阴',
        'fog' => '雾', 'rain' => '雨', 'snow' => '雪', 'storm' => '雷雨',
    ];
}

// The public place label is separate from the snapshot. Do not persist coordinates.
function prism_clean_note_place( $value ) {
    return is_string( $value ) ? wp_html_excerpt( sanitize_text_field( $value ), 80 ) : '';
}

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
    register_post_meta( 'prism_note', '_prism_note_place', [
        'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true,
        'sanitize_callback' => 'prism_clean_note_place', 'revisions_enabled' => true,
        'auth_callback' => static fn( $allowed, $key, $id ) => current_user_can( 'edit_post', $id ),
    ] );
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

if ( is_admin() ) {
    add_action( 'admin_enqueue_scripts', static function ( $hook ) {
        global $post;
        $screen = get_current_screen();
        if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) || 'prism_note' !== $screen->post_type ) return;
        $block = $screen->is_block_editor();
        $deps = [ 'wp-element', 'wp-dom-ready' ];
        if ( $block ) $deps = array_merge( $deps, [ 'wp-editor', 'wp-plugins', 'wp-data' ] );
        prism_admin_assets( $deps );
        wp_localize_script( 'prism-admin', 'prismWeather', [
            'block' => $block, 'labels' => prism_weather_labels(),
            'place' => get_post_meta( $post->ID, '_prism_note_place', true ),
            'value' => prism_clean_weather( get_post_meta( $post->ID, '_prism_weather', true ) ),
        ] );

    } );

    add_action( 'add_meta_boxes_prism_note', static function () {
        if ( get_current_screen()->is_block_editor() ) return;
        add_meta_box( 'prism-note-weather', '地点与天气', static function ( $post ) {
            wp_nonce_field( 'prism_weather_' . $post->ID, 'prism_weather_nonce' );
            echo '<div id="prism-weather-editor"></div>';
        }, 'prism_note', 'side' );
    } );

    add_action( 'save_post_prism_note', static function ( $id ) {
        if ( ! isset( $_POST['prism_weather_nonce'], $_POST['prism_weather'] )
            || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['prism_weather_nonce'] ) ), 'prism_weather_' . $id )
            || wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) ) return;
        if ( isset( $_POST['prism_note_place'] ) ) {
            $place = prism_clean_note_place( wp_unslash( $_POST['prism_note_place'] ) );
            if ( '' === $place ) delete_post_meta( $id, '_prism_note_place' );
            else update_post_meta( $id, '_prism_note_place', wp_slash( $place ) );
        }
        $value = prism_clean_weather( wp_unslash( $_POST['prism_weather'] ) );
        if ( ! $value['kind'] ) delete_post_meta( $id, '_prism_weather' );
        else update_post_meta( $id, '_prism_weather', $value );
    } );
}

// Comments.
// Keep public form configuration free of visitor data. WordPress owns storage.
function prism_comment_cookie_field() {
    if ( is_user_logged_in() || ! get_option( 'show_comments_cookies_opt_in' ) ||
        ! has_action( 'set_comment_cookies', 'wp_set_comment_cookies' ) ) return '';
    return 'wp-comment-cookies-consent';
}

function prism_comment_cookie_config() {
    return esc_attr( wp_json_encode( [
        'field' => prism_comment_cookie_field(),
        'hash' => COOKIEHASH, 'path' => COOKIEPATH, 'domain' => COOKIE_DOMAIN,
    ] ) );
}

add_filter( 'comment_form_default_fields', function ( $fields ) {
    $labels = [
        'author' => [ __( 'Name' ), '昵称' ],
        'email'  => [ __( 'Email' ), '邮箱' ],
        'url'    => [ __( 'Website' ), '网址（选填）' ],
    ];
    foreach ( $labels as $field => [ $original, $label ] ) {
        if ( ! isset( $fields[ $field ] ) ) continue;
        $html = new WP_HTML_Tag_Processor( str_replace( '>' . $original, '>' . $label, $fields[ $field ] ) );
        if ( $html->next_tag( 'label' ) ) $html->add_class( 'screen-reader-text' );
        if ( ! $html->next_tag( 'input' ) ) continue;
        // Always populate the guest fields in the browser, never in cacheable HTML.
        if ( ! is_user_logged_in() ) $html->set_attribute( 'value', '' );
        if ( 'url' === $field ) {
            // Accept bare domains in the native form. GlassInput restores URL validation.
            $html->set_attribute( 'type', 'text' );
            $html->set_attribute( 'inputmode', 'url' );
        } else {
            $html->set_attribute( 'required', true );
        }
        $html->set_attribute( 'placeholder', $label . ( 'url' === $field ? '' : ' *' ) );
        $fields[ $field ] = $html->get_updated_html();
    }
    unset( $fields['cookies'] );
    $field = prism_comment_cookie_field();
    if ( $field ) $fields['cookies'] = '<input type="hidden" name="' . esc_attr( $field ) . '" value="yes">';
    return $fields;
}, 5 );

add_filter( 'comment_form_fields', function ( $fields ) {
    $identity = array_intersect_key( $fields, array_flip( [ 'author', 'email', 'url' ] ) );
    return $identity + $fields;
} );

// Only the private submission receipt grants a short edit window. Never put the key in page HTML.
function prism_comment_edit_key( $comment ) {
    return wp_hash( implode( '|', [ 'prism-edit', $comment->comment_ID, $comment->comment_date_gmt,
        $comment->user_id, wp_get_session_token(), $comment->comment_content ] ) );
}

function prism_comment_edit_window( $comment ) {
    return strtotime( $comment->comment_date_gmt . ' UTC' ) + MINUTE_IN_SECONDS - time();
}

function prism_edit_recent_comment() {
    $id = absint( $_POST['id'] ?? 0 );
    $item = $id ? get_comment( $id ) : null;
    $token = $_POST['token'] ?? '';
    if ( ! $item || ! is_string( $token ) || ! hash_equals( prism_comment_edit_key( $item ), $token ) ||
        (int) $item->user_id !== get_current_user_id() || prism_comment_edit_window( $item ) <= 0 ||
        ! in_array( $item->comment_approved, [ '0', '1' ], true ) || ! comments_open( $item->comment_post_ID ) ||
        post_password_required( $item->comment_post_ID ) ) {
        wp_send_json_error( '编辑已过期或评论不可编辑。', 403 );
    }
    $text = is_string( $_POST['content'] ?? null ) ? trim( wp_unslash( $_POST['content'] ) ) : '';
    $text = wp_kses( $text, 'pre_comment_content' );
    if ( '' === trim( wp_strip_all_tags( $text ) ) || strlen( $text ) > 65525 ) {
        wp_send_json_error( '评论内容为空或过长。', 400 );
    }
    // Recheck moderation. A visitor edit cannot publish a held comment.
    $data = $item->to_array();
    $data['comment_content'] = $text;
    if ( function_exists( 'wp_check_comment_data' ) ) {
        $status = wp_check_comment_data( $data );
    } else {
        $args = [ $item->comment_author, $item->comment_author_email, $item->comment_author_url, $text, $item->comment_author_IP, $item->comment_agent ];
        $status = wp_check_comment_disallowed_list( ...$args ) ? 'spam' : (int) check_comment( ...array_merge( $args, [ $item->comment_type ] ) );
        $status = apply_filters( 'pre_comment_approved', $status, $data );
    }
    if ( ! in_array( $status, [ 0, 1, '0', '1' ], true ) || ( '1' === $item->comment_approved && ! $status ) ) {
        wp_send_json_error( '修改后的内容未通过审核，已保留原评论。', 400 );
    }
    $updated = wp_update_comment( [ 'comment_ID' => $id, 'comment_content' => wp_slash( $text ) ], true );
    if ( is_wp_error( $updated ) || false === $updated ) wp_send_json_error( '未能保存修改，请重试。', 400 );
    $item = get_comment( $id );
    wp_send_json_success( [
        'id' => $id, 'token' => prism_comment_edit_key( $item ), 'raw' => $item->comment_content,
        'text' => wp_specialchars_decode( wp_strip_all_tags( $item->comment_content ), ENT_QUOTES ),
        'rendered' => apply_filters( 'comment_text', get_comment_text( $item ), $item, [] ),
    ] );
}
add_action( 'wp_ajax_prism_edit_recent_comment', 'prism_edit_recent_comment' );
add_action( 'wp_ajax_nopriv_prism_edit_recent_comment', 'prism_edit_recent_comment' );

function prism_render_comment( $comment, $args, $depth ) {
    get_template_part( 'template-parts/comment', null, compact( 'comment', 'args', 'depth' ) );
}

// WordPress has already validated and stored this comment and processed cookies.
add_filter( 'comment_post_redirect', function ( $location, $comment ) {
    if ( '1' !== ( $_SERVER['HTTP_X_PRISM_COMMENT'] ?? '' ) ) return $location;
    $id = (int) $comment->comment_ID;
    $post_id = (int) $comment->comment_post_ID;
    $status = wp_get_comment_status( $comment );
    $note = in_array( get_post_type( $post_id ), prism_note_types(), true );
    $receipt = [ 'id' => $id, 'status' => 'submitted' ];
    if ( in_array( $status, [ 'approved', 'unapproved' ], true ) ) {
        $receipt['status'] = $status;
        $receipt['count'] = number_format_i18n( get_comments_number( $post_id ) );
        if ( $note || ! current_user_can( 'edit_comment', $id ) ) {
            $receipt['edit'] = [
                'url' => admin_url( 'admin-ajax.php' ), 'token' => prism_comment_edit_key( $comment ),
                'raw' => $comment->comment_content, 'seconds' => max( 0, prism_comment_edit_window( $comment ) ),
            ];
        }
        if ( $note ) {
            $receipt['row'] = prism_note_comment_row( $comment );
        } else {
            $receipt['parent'] = (int) $comment->comment_parent;
            $depth = 1;
            $max = get_option( 'thread_comments' ) ? (int) get_option( 'thread_comments_depth' ) : 1;
            $parent = $receipt['parent'];
            while ( $parent && $depth < $max && ( $ancestor = get_comment( $parent ) ) ) {
                ++$depth;
                $parent = $ancestor->comment_parent;
            }
            $receipt['html'] = wp_list_comments( [
                'style' => 'ol', 'avatar_size' => 44, 'echo' => false, 'page' => 1, 'per_page' => 1,
                'max_depth' => $max, 'callback' => static function ( $item, $args ) use ( $depth ) {
                    prism_render_comment( $item, $args, $depth );
                },
            ], [ $comment ] );
        }
    }
    wp_send_json_success( $receipt );
}, PHP_INT_MAX, 2 );

// Normalize before WordPress chooses its default scheme, including native form submissions.
function prism_comment_website( $value ) {
    $value = trim( (string) $value );
    if ( '' === $value ) return '';
    if ( ! preg_match( '~^https?://~i', $value ) ) {
        if ( str_starts_with( $value, '//' ) ) $value = substr( $value, 2 );
        if ( preg_match( '~^(?:[/?#]|[a-z][a-z0-9+.-]*:(?![0-9]))~i', $value ) ) return '';
        $value = 'https://' . $value;
    }
    $parts = wp_parse_url( $value );
    if ( empty( $parts['host'] ) || isset( $parts['user'] ) || preg_match( '/\s/', $parts['host'] ) ) return '';
    return esc_url_raw( $value, [ 'https', 'http' ] );
}
add_filter( 'pre_comment_author_url', 'prism_comment_website', 9 );

// Use the signed-in account independently of any visitor saved by this browser.
function prism_comment_identity() {
    if ( ! is_user_logged_in() ) return '';
    $account = wp_get_current_user();
    $admin = current_user_can( 'manage_options' );
    $name = $account->display_name;
    if ( ! $name || is_email( $name ) ) $name = $admin ? '站长' : '朋友';
    ob_start();
    ?>
    <div class="comment-identity <?php echo $admin ? 'is-admin' : 'is-member'; ?>">
        <span class="identity-face" aria-hidden="true"><?php echo esc_html( wp_html_excerpt( $name, 1 ) ); ?><?php echo get_avatar( $account->ID, 44, 'blank', '' ); ?></span>
        <div class="identity-info">
            <span>欢迎回来，<strong><?php echo esc_html( $name ); ?></strong></span>
            <span class="identity-role"><?php echo $admin ? '<span class="comment-badge is-admin" aria-hidden="true"></span>' : prism_icon( 'verified', 15, false, 'line' ); ?><?php echo $admin ? '博主' : '已登录'; ?></span>
        </div>
        <div class="identity-tools"<?php if ( ! $admin ) : ?>
            data-endpoint="<?php echo esc_url( rest_url( 'wp/v2/users/me' ) ); ?>"
            data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
            data-website="<?php echo esc_attr( $account->user_url ); ?>"<?php endif; ?>>
            <a href="<?php echo esc_url( get_edit_profile_url( $account->ID ) ); ?>" title="个人资料" aria-label="个人资料" data-no-pjax><?php echo prism_icon( 'profile', 18, false, 'line' ); ?></a>
            <a href="<?php echo esc_url( wp_logout_url( get_permalink() ) ); ?>" title="退出登录" aria-label="退出登录" data-no-pjax><?php echo prism_icon( 'logout', 18, false, 'line' ); ?></a>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

// Dictation.
// Only sites with an explicitly configured transcription service offer dictation.
function prism_asr_attributes() {
    $model = 'paraformer' === get_theme_mod( 'prism_asr_model' ) ? 'paraformer' : 'qwen';
    $worker = apply_filters( 'prism_dictation_worker', '', $model );
    $flag = 'paraformer' === $model ? 'PRISM_ASR_PARAFORMER' : 'PRISM_ASR_QWEN';
    if ( $worker ) {
        $target = content_url( '/prism-asr/' );
    } elseif ( defined( $flag ) && true === constant( $flag ) ) {
        $target = "/prism-asr/$model/recognize";
        $worker = get_theme_file_uri( 'assets/asr/server.js' );
    } else {
        return '';
    }
    return sprintf(
        ' data-asr="%s" data-worker="%s" data-capture="%s" data-asr-hint="语音输入 · 录音交由本站识别"',
        esc_url( $target ), esc_url( $worker ),
        esc_url( get_theme_file_uri( 'assets/asr/capture.js' ) )
    );
}

// X feed.
// A hidden cache lets WordPress order and paginate all three sources together.
add_action( 'init', static function () {
    register_post_type( 'prism_x_card', [
        'label' => 'X 动态缓存', 'public' => false, 'show_ui' => false,
        'rewrite' => false, 'query_var' => false, 'exclude_from_search' => true,
        'can_export' => false, 'delete_with_user' => false, 'supports' => [],
    ] );
} );

function prism_x_token() {
    return defined( 'PRISM_X_BEARER_TOKEN' ) ? trim( PRISM_X_BEARER_TOKEN ) : get_option( 'prism_x_token', '' );
}

function prism_x_schedule() {
    wp_clear_scheduled_hook( 'prism_x_refresh' );
    if ( get_option( 'prism_x_auto' ) && get_option( 'prism_x_account' ) && prism_x_token() ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'prism_x_refresh' );
    }
}
add_action( 'switch_theme', static function () { wp_clear_scheduled_hook( 'prism_x_refresh' ); } );
add_action( 'after_switch_theme', 'prism_x_schedule' );
add_action( 'prism_x_refresh', static function () {
    if ( get_option( 'prism_x_auto' ) ) prism_x_sync();
} );

function prism_x_request( $endpoint, $args ) {
    $response = wp_safe_remote_get( add_query_arg( $args, 'https://api.x.com/2/' . $endpoint ), [
        'headers' => [ 'Authorization' => 'Bearer ' . prism_x_token() ],
        'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 1048576,
    ] );
    if ( is_wp_error( $response ) ) return new WP_Error( 'network', '无法连接 X，请稍后重试。' );
    $status = wp_remote_retrieve_response_code( $response );
    $errors = [
        401 => '令牌无效或已过期。', 402 => '请检查 X API 的可用额度。', 403 => '没有读取此账号的权限。',
        404 => '未找到此账号。', 429 => '请求过于频繁，请稍后重试。',
    ];
    if ( 200 !== $status ) return new WP_Error( 'http', $errors[ $status ] ?? 'X 接口暂不可用。' );
    $body = json_decode( wp_remote_retrieve_body( $response ), true, 32, JSON_BIGINT_AS_STRING );
    if ( ! is_array( $body ) || ! empty( $body['errors'] ) ) return new WP_Error( 'response', '无法读取账号或动态，请检查账号是否公开。' );
    return $body;
}

function prism_x_cached_ids() {
    return get_posts( [
        'post_type' => 'prism_x_card', 'post_status' => 'publish', 'numberposts' => -1,
        'fields' => 'ids', 'suppress_filters' => true,
    ] );
}

function prism_x_clear() {
    foreach ( prism_x_cached_ids() as $id ) wp_delete_post( $id, true );
    delete_option( 'prism_x_status' );
}

function prism_x_import( $account ) {
    $user = prism_x_request( 'users/by/username/' . rawurlencode( $account ), [] );
    if ( is_wp_error( $user ) ) return $user;
    $uid = $user['data']['id'] ?? '';
    if ( ! ctype_digit( (string) $uid ) ) return new WP_Error( 'user', '未找到此账号。' );
    $page = prism_x_request( "users/$uid/tweets", [
        'max_results' => 10, 'exclude' => 'replies,retweets',
        'tweet.fields' => 'created_at,note_tweet,attachments', 'expansions' => 'attachments.media_keys',
        'media.fields' => 'url,preview_image_url,alt_text',
    ] );
    if ( is_wp_error( $page ) ) return $page;
    if ( ! is_array( $page['data'] ?? null ) && 0 !== ( $page['meta']['result_count'] ?? null ) ) {
        return new WP_Error( 'format', '未收到有效的动态列表。' );
    }
    $media = [];
    foreach ( $page['includes']['media'] ?? [] as $asset ) {
        $url = $asset['url'] ?? $asset['preview_image_url'] ?? '';
        if ( str_starts_with( $url, 'https://pbs.twimg.com/' ) ) {
            $media[ $asset['media_key'] ] = [ 'url' => esc_url_raw( $url ), 'alt' => sanitize_text_field( $asset['alt_text'] ?? '' ) ];
        }
    }
    $cards = [];
    foreach ( $page['data'] ?? [] as $item ) {
        $id = (string) ( $item['id'] ?? '' );
        $stamp = strtotime( $item['created_at'] ?? '' );
        $text = $item['note_tweet']['text'] ?? $item['text'] ?? null;
        if ( ! ctype_digit( $id ) || ! $stamp || ! is_string( $text ) ) return new WP_Error( 'card', '动态内容不完整，保留上次同步结果。' );
        $slug = 'prism-x-' . $id;
        $gmt = gmdate( 'Y-m-d H:i:s', $stamp );
        $cards[ $slug ] = [
            'post_type' => 'prism_x_card', 'post_status' => 'publish', 'post_name' => $slug,
            'post_title' => '@' . $account, 'post_content' => sanitize_textarea_field( $text ),
            'post_date_gmt' => $gmt, 'post_date' => get_date_from_gmt( $gmt ),
            'comment_status' => 'closed', 'ping_status' => 'closed',
            'meta_input' => [ '_prism_x_image' => $media[ $item['attachments']['media_keys'][0] ?? '' ] ?? [] ],
        ];
    }
    if ( $account !== get_option( 'prism_x_account' ) ) return new WP_Error( 'changed', '账号已变更，请重新同步。' );
    $old = [];
    foreach ( prism_x_cached_ids() as $id ) $old[ get_post_field( 'post_name', $id ) ] = $id;
    foreach ( $cards as $slug => $card ) {
        if ( isset( $old[ $slug ] ) ) $card['ID'] = $old[ $slug ];
        $saved = wp_insert_post( wp_slash( $card ), true );
        if ( is_wp_error( $saved ) ) return new WP_Error( 'cache', '未能写入动态缓存。' );
        unset( $old[ $slug ] );
    }
    foreach ( $old as $id ) wp_delete_post( $id, true );
    return count( $cards );
}

function prism_x_sync() {
    $account = get_option( 'prism_x_account', '' );
    if ( ! $account || ! prism_x_token() ) return false;
    if ( get_transient( 'prism_x_busy' ) ) return false;
    set_transient( 'prism_x_busy', 1, MINUTE_IN_SECONDS );
    try {
        $result = prism_x_import( $account );
        if ( $account !== get_option( 'prism_x_account' ) ) return false;
        $success = ! is_wp_error( $result );
        update_option( 'prism_x_status', [
            'time' => time(), 'ok' => $success,
            'text' => $success ? "已同步 $result 条动态。" : $result->get_error_message(),
        ], false );
        return $success;
    } finally {
        delete_transient( 'prism_x_busy' );
    }
}
