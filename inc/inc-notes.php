<?php
defined( 'ABSPATH' ) || exit;

// Notes can join the mixed home layouts without entering search results.
add_action( 'init', function () {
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
    $attrs = [ 'data-no-zoom' => 'true', 'decoding' => 'async' ];
    $photo = get_the_post_thumbnail( $note, 'medium_large', $attrs );
    if ( $photo ) return $photo;

    $html = new WP_HTML_Tag_Processor( $note->post_content );
    while ( $html->next_tag( 'img' ) ) {
        $src = esc_url( (string) $html->get_attribute( 'src' ), [ 'http', 'https' ] );
        if ( ! $src ) continue;
        return sprintf( '<img loading="lazy" data-no-zoom src="%s" alt="%s">',
            $src, esc_attr( (string) $html->get_attribute( 'alt' ) )
        );
    }
    return '';
}

function prism_note_summary( $note ) {
    $text = trim( wp_strip_all_tags( strip_shortcodes( $note->post_content ), true ) );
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
    $text = preg_replace( '~<(pre|code|a|script|style)\b[^>]*>.*?</\1>~is', ' ', $post->post_content );
    $text = wp_strip_all_tags( preg_replace( '~<[^>]+>~', ' ', $text ) );
    preg_match_all( '~(?<![a-zA-Z0-9_/#＃])[#＃]([\p{L}\p{N}_][\p{L}\p{M}\p{N}_-]*)~u', $text, $matches );
    $keywords = array_unique( $matches[1] );
    $previous = get_post_meta( $id, '_prism_note_keyword' );
    foreach ( array_diff( $previous, $keywords ) as $word ) delete_post_meta( $id, '_prism_note_keyword', $word );
    foreach ( array_diff( $keywords, $previous ) as $word ) add_post_meta( $id, '_prism_note_keyword', $word );
}, 10, 2 );

function prism_notes_query( $limit, $page = 1, $note_id = 0, $keyword = '' ) {
    $args = [
        'post_type' => 'prism_note', 'post_status' => 'publish', 'p' => $note_id, 'has_password' => false,
        'posts_per_page' => $limit, 'paged' => $page, 'no_found_rows' => 1 === $limit,
        'orderby' => [ 'date' => 'DESC', 'ID' => 'DESC' ],
    ];
    if ( '' !== $keyword ) {
        $args['meta_key'] = '_prism_note_keyword';
        $args['meta_value'] = $keyword;
    }
    return new WP_Query( $args );
}

// Before the editor supported discussion, core set every note to "closed".
// Only those unconfigured notes inherit the site's default. Respect later edits.
add_action( 'save_post_prism_note', function ( $id ) {
    if ( ! wp_is_post_autosave( $id ) ) update_post_meta( $id, '_prism_discussion_configured', 1 );
} );
add_filter( 'comments_open', function ( $open, $id ) {
    if ( $open || 'prism_note' !== get_post_type( $id ) || get_post_meta( $id, '_prism_discussion_configured', true ) ) return $open;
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

// Fetch a short page only when a reader opens this card. Never include emails or pending replies.
function prism_note_replies( $id, $offset = 0 ) {
    $comments = get_comments( [
        'post_id' => $id, 'type' => 'comment', 'status' => 'approve',
        'orderby' => 'comment_ID', 'order' => 'DESC', 'number' => 11, 'offset' => $offset,
    ] );
    $rows = [];
    foreach ( array_slice( $comments, 0, 10 ) as $comment ) {
        $rows[] = [
            'id' => (int) $comment->comment_ID,
            'name' => wp_strip_all_tags( get_comment_author( $comment ) ) ?: '访客',
            'date' => get_comment_date( 'Y.m.d H:i', $comment ),
            'text' => wp_specialchars_decode( wp_strip_all_tags( $comment->comment_content ), ENT_QUOTES ),
        ];
    }
    return [ 'rows' => $rows, 'more' => count( $comments ) > 10, 'count' => (int) get_comments_number( $id ) ];
}

function prism_note_interact() {
    $id = absint( $_POST['note'] ?? 0 );
    if ( ! check_ajax_referer( 'prism_note_' . $id, 'nonce', false ) ) {
        wp_send_json_error( '页面已过期，请刷新后重试。', 403 );
    }
    $note = get_post( $id );
    if ( ! $id || ! $note || 'prism_note' !== $note->post_type || 'publish' !== $note->post_status || '' !== $note->post_password ) {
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
