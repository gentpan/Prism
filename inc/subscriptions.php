<?php
defined( 'ABSPATH' ) || exit;

// Keep editor-defined RSS blocks separate from the legacy Links directory.
function prism_subscription_sources( $page ) {
    $sources = [];
    if ( ! $page ) return [];
    $heading = '';
    foreach ( parse_blocks( $page->post_content ) as $block ) {
        if ( 'core/heading' === $block['blockName'] ) {
            $heading = wp_strip_all_tags( $block['innerHTML'] );
        } elseif ( 'core/rss' === $block['blockName'] ) {
            $rss = trim( (string) ( $block['attrs']['feedURL'] ?? '' ) );
            if ( ! $rss ) continue;
            $id = substr( hash( 'sha256', $rss ), 0, 24 );
            $sources[ $id ] = [ 'rss' => $rss, 'name' => $heading ?: wp_parse_url( $rss, PHP_URL_HOST ), 'url' => $rss ];
            $heading = '';
        }
    }
    if ( $sources ) return $sources;
    foreach ( get_bookmarks( [ 'hide_invisible' => true, 'orderby' => 'name' ] ) as $link ) {
        $rss = trim( (string) $link->link_rss );
        if ( ! $rss ) continue;
        $sources[ $link->link_id ] = [ 'rss' => $rss, 'name' => $link->link_name, 'url' => $link->link_url ];
    }
    return $sources;
}

function prism_subscription_pages() {
    return get_posts( [
        'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => -1,
        'meta_key' => '_wp_page_template', 'meta_compare' => 'IN',
        'meta_value' => [ 'pages/subscriptions.php', 'page-templates/subscriptions.php' ],
    ] );
}

function prism_subscription_cache( $id, $source ) {
    $hash = hash( 'sha256', $source['rss'] );
    $keys = [ 'prism_feed_source_' ];
    if ( is_numeric( $id ) ) $keys = array_merge( $keys, [ 'glaze_feed_source_', 'p1_feed_source_', 'feng_feed_source_' ] );
    foreach ( $keys as $prefix ) {
        $saved = get_option( $prefix . $id, [] );
        if ( ( $saved['hash'] ?? '' ) !== $hash || ! is_array( $saved['items'] ?? null ) ) continue;
        if ( 'prism_feed_source_' === $prefix ) return $saved;
        if ( $saved['items'] ) return [ 'hash' => $hash, 'items' => $saved['items'] ];
    }
    return [ 'hash' => $hash, 'items' => [] ];
}

function prism_subscription_queue() {
    $sources = [];
    foreach ( prism_subscription_pages() as $page ) $sources += prism_subscription_sources( $page );
    $start = time() + 1;
    foreach ( $sources as $id => $source ) {
        if ( wp_next_scheduled( 'prism_sync_source', [ $id ] ) ) continue;
        wp_schedule_single_event( $start, 'prism_sync_source', [ $id ] );
        $start += 10;
    }
}
add_action( 'prism_sync_feeds', 'prism_subscription_queue' );
add_action( 'init', static function () {
    if ( ! wp_next_scheduled( 'prism_sync_feeds' ) ) wp_schedule_event( time() + 30, 'hourly', 'prism_sync_feeds' );
} );
add_action( 'switch_theme', static function () {
    wp_unschedule_hook( 'prism_sync_feeds' );
    wp_unschedule_hook( 'prism_sync_source' );
} );
foreach ( [ 'add_link', 'edit_link', 'delete_link' ] as $hook ) {
    add_action( $hook, static function ( $id ) {
        $id = (int) $id;
        if ( 'delete_link' === current_action() ) {
            delete_option( 'prism_feed_source_' . $id );
            wp_clear_scheduled_hook( 'prism_sync_source', [ $id ] );
        } elseif ( ! wp_next_scheduled( 'prism_sync_source', [ $id ] ) ) {
            wp_schedule_single_event( time() + 5, 'prism_sync_source', [ $id ] );
        }
    } );
}

function prism_feed_text( $html ) {
    $plain = wp_strip_all_tags( html_entity_decode( (string) $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), true );
    return trim( preg_replace( '/\s+/u', ' ', $plain ) );
}

function prism_parse_subscription( $xml ) {
    if ( ! $xml || strlen( $xml ) > 4194304 || str_contains( $xml, chr( 0 ) ) || preg_match( '/<!\s*(DOCTYPE|ENTITY)/i', $xml ) ) return [];
    require_once ABSPATH . WPINC . '/SimplePie/autoloader.php';
    $feed = new SimplePie\SimplePie();
    $feed->enable_cache( false );
    $feed->set_autodiscovery_level( 0 );
    $feed->set_raw_data( ltrim( $xml ) );
    if ( ! $feed->init() || $feed->error() || ! $feed->get_type() ) return [];
    $items = [];
    foreach ( $feed->get_items( 0, 100 ) as $item ) {
        $url = esc_url_raw( (string) $item->get_permalink(), [ 'http', 'https' ] );
        if ( ! wp_parse_url( $url, PHP_URL_HOST ) ) continue;
        $items[ $url ] = [
            'url' => $url, 'title' => wp_html_excerpt( prism_feed_text( $item->get_title() ), 500, '…' ) ?: '无标题',
            'published' => max( 0, (int) $item->get_date( 'U' ) ),
            'summary' => wp_html_excerpt( prism_feed_text( $item->get_description() ), 150, '…' ),
        ];
    }
    return $items;
}

// Only a scheduled job fetches external content. A broken feed keeps its last good articles.
function prism_sync_source( $id ) {
    $source = null;
    foreach ( prism_subscription_pages() as $page ) {
        $source = prism_subscription_sources( $page )[ $id ] ?? null;
        if ( $source ) break;
    }
    if ( ! $source ) return;
    $cache = prism_subscription_cache( $id, $source );
    $headers = [];
    if ( ! empty( $cache['etag'] ) ) $headers['If-None-Match'] = $cache['etag'];
    if ( ! empty( $cache['modified'] ) ) $headers['If-Modified-Since'] = $cache['modified'];
    $response = wp_safe_remote_get( $source['rss'], [
        'timeout' => 8, 'redirection' => 3, 'limit_response_size' => 4194305, 'headers' => $headers,
    ] );
    $status = wp_remote_retrieve_response_code( $response );
    $cache['checked'] = time();
    $cache['error'] = $status ? 'HTTP ' . $status : '连接失败';
    if ( is_wp_error( $response ) ) {
        $reason = $response->get_error_message();
        if ( preg_match( '/timed? out|timeout|cURL error 28/i', $reason ) ) $cache['error'] = '请求超时';
        elseif ( preg_match( '/SSL|certificate/i', $reason ) ) $cache['error'] = '证书验证失败';
        elseif ( 'http_request_not_executed' === $response->get_error_code() ) $cache['error'] = '地址不可用';
    }
    if ( 304 === $status && $cache['items'] ) {
        $cache['error'] = '';
    } elseif ( 200 === $status ) {
        $cache['error'] = '未读取到有效文章';
        try {
            $fresh = prism_parse_subscription( wp_remote_retrieve_body( $response ) );
        } catch ( Throwable $e ) {
            $fresh = [];
        }
        if ( $fresh ) {
            foreach ( $cache['items'] as $old ) {
                $url = $old['url'];
                if ( ! isset( $fresh[ $url ] ) ) $fresh[ $url ] = $old;
                elseif ( empty( $fresh[ $url ]['published'] ) ) $fresh[ $url ]['published'] = $old['published'] ?? 0;
            }
            usort( $fresh, static fn( $a, $b ) => $b['published'] <=> $a['published'] );
            $cache['items'] = array_slice( $fresh, 0, 100 );
            $cache['etag'] = sanitize_text_field( wp_remote_retrieve_header( $response, 'etag' ) );
            $cache['modified'] = sanitize_text_field( wp_remote_retrieve_header( $response, 'last-modified' ) );
            $cache['error'] = '';
        }
    }
    if ( ! $cache['error'] ) $cache['success'] = $cache['checked'];
    update_option( 'prism_feed_source_' . $id, $cache, false );
}
add_action( 'prism_sync_source', 'prism_sync_source' );

function prism_subscription_data( $sources ) {
    $now = time();
    $midnight = current_datetime()->setTime( 0, 0 )->getTimestamp();
    $items = [];
    if ( $sources && function_exists( 'wp_prime_option_caches' ) ) {
        wp_prime_option_caches( array_map( static fn( $id ) => 'prism_feed_source_' . $id, array_keys( $sources ) ) );
    }
    $last = 0;
    foreach ( $sources as $id => $source ) {
        $cache = prism_subscription_cache( $id, $source );
        $last = max( $last, $cache['success'] ?? 0 );
        foreach ( $cache['items'] as $item ) {
            $url = esc_url_raw( $item['url'] ?? '', [ 'http', 'https' ] );
            $date = max( 0, (int) ( $item['published'] ?? 0 ) );
            if ( ! wp_parse_url( $url, PHP_URL_HOST ) || $date > $now || empty( $item['title'] ) ) continue;
            if ( isset( $items[ $url ] ) && $items[ $url ]['published'] >= $date ) continue;
            $items[ $url ] = [ 'id' => $id, 'url' => $url, 'published' => $date, 'today' => $date >= $midnight ] + $item;
        }
    }
    usort( $items, static fn( $a, $b ) => $b['published'] <=> $a['published'] ?: strcmp( $a['url'], $b['url'] ) );
    $today = array_sum( array_column( $items, 'today' ) );
    return compact( 'items', 'today', 'last' );
}

// Keep authored copy, but do not let the block renderer fetch feeds on a visitor request.
function prism_subscription_copy( $content ) {
    $blocks = parse_blocks( $content );
    $previous = null;
    foreach ( $blocks as $key => $block ) {
        if ( 'core/rss' === $block['blockName'] ) {
            if ( 'core/heading' === ( $blocks[ $previous ]['blockName'] ?? '' ) ) unset( $blocks[ $previous ] );
            unset( $blocks[ $key ] );
        }
        if ( $block['blockName'] || trim( $block['innerHTML'] ) ) $previous = $key;
    }
    return serialize_blocks( $blocks );
}
