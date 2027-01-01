<?php
defined( 'ABSPATH' ) || exit;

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
