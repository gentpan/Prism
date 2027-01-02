<?php
defined( 'ABSPATH' ) || exit;

// Use the same trusted origin as the footer, only for new visitor submissions.
add_filter( 'preprocess_comment', static function ( $data ) {
    if ( isset( $_SERVER['REMOTE_ADDR'] ) && ( $data['comment_author_IP'] ?? '' ) === $_SERVER['REMOTE_ADDR'] ) {
        $data['comment_author_IP'] = prism_visitor_ip( $_SERVER );
    }
    return $data;
} );
add_filter( 'rest_pre_insert_comment', static function ( $data, $request ) {
    if ( ! is_wp_error( $data ) && ! $request->get_param( 'id' ) && isset( $_SERVER['REMOTE_ADDR'] ) ) {
        $data->comment_author_IP = prism_visitor_ip( $_SERVER );
    }
    return $data;
}, 10, 2 );

// Only verified WordPress accounts can get the author badge. Never infer it from a name.
function prism_comment_badges( $comment ) {
    $badges = [];
    if ( $comment->user_id && user_can( $comment->user_id, 'manage_options' ) ) {
        $badges[] = [ 'type' => 'admin', 'title' => '博主', 'label' => '博主' ];
    }
    $friend = prism_comment_friend( $comment->comment_author_url );
    if ( $friend ) {
        $badges[] = [ 'type' => 'friend', 'title' => '友情链接', 'label' => '友情链接 · ' . $friend ];
    }
    return $badges;
}

function prism_comment_public( $comment ) {
    if ( ! $comment || '1' !== (string) $comment->comment_approved || 'comment' !== get_comment_type( $comment ) ) return false;
    $post = get_post( $comment->comment_post_ID );
    return $post && 'publish' === $post->post_status && '' === $post->post_password &&
        ( is_post_publicly_viewable( $post ) || in_array( $post->post_type, prism_note_types(), true ) );
}

function prism_comment_ip( $comment ) {
    $ip = prism_normalize_ip( $comment->comment_author_IP );
    return filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ?: '';
}

// Prime both current and legacy location caches in one query per thread.
function prism_prime_comment_regions( $comments ) {
    if ( wp_using_ext_object_cache() ) return $comments;
    $options = [];
    foreach ( $comments as $comment ) {
        $ip = prism_comment_ip( $comment );
        if ( ! $ip ) continue;
        $hash = hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
        foreach ( [ 'prism_geo_', 'glaze_comment_geo_' ] as $prefix ) {
            $options[] = '_transient_' . $prefix . $hash;
            $options[] = '_transient_timeout_' . $prefix . $hash;
        }
    }
    if ( $options ) wp_prime_option_caches( array_unique( $options ) );
    return $comments;
}
add_filter( 'comments_array', 'prism_prime_comment_regions' );

// Return null only on a cache miss. Never block page rendering on a remote lookup.
function prism_comment_region( $ip ) {
    if ( ! $ip ) return [];
    $hash = hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
    $region = get_transient( 'prism_geo_' . $hash );
    if ( ! empty( $region['label'] ) ) return $region;
    $legacy = get_transient( 'glaze_comment_geo_' . $hash );
    if ( $legacy ) {
        $place = $legacy['place'] ?? '';
        $country = $legacy['country'] ?? '';
        $code = strtolower( $legacy['country_code'] ?? '' );
        // Some older Glaze cache entries contain only a flag URL. Never reuse the host.
        if ( ! $code && preg_match( '~/flags/(?:1x1|4x3)/([a-z]{2})\.svg$~iD', $legacy['flag'] ?? '', $match ) ) {
            $code = strtolower( $match[1] );
        }
        $label = $place && 'cn' === $code ? $place : implode( ' · ', array_unique( array_filter( [ $country, $place ] ) ) );
        if ( $label ) return compact( 'label', 'code' );
    }
    return false === $region ? null : [];
}

function prism_comment_place( $region ) {
    if ( empty( $region['label'] ) ) return [];
    // Older Prism and Glaze caches keep a joined label without the country for CN.
    $domestic = 'cn' === strtolower( $region['code'] ?? '' );
    $levels = $region['levels'] ?? explode( ' · ', $region['label'] );
    $levels = array_values( array_unique( array_filter( array_map( 'trim', $levels ) ) ) );
    if ( $domestic ) {
        $levels = array_values( array_diff( $levels, [ '中国', 'China', 'CN' ] ) );
        $summary = implode( ' · ', $levels ) ?: '中国';
        array_unshift( $levels, '中国' );
    } else {
        $summary = $levels[0] ?? '';
    }
    if ( '' === $summary ) return [];
    $place = [ 'region' => $summary, 'detail' => implode( ' · ', $levels ) ];
    $flag = prism_flag_code( $region['code'] ?? '' );
    if ( $flag ) $place['flag'] = $flag;
    return $place;
}

add_action( 'rest_api_init', static function () {
    register_rest_route( 'prism/v1', '/comment-region/(?P<id>[1-9][0-9]*)', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => static function ( $request ) {
            $comment = get_comment( (int) $request['id'] );
            if ( ! prism_comment_public( $comment ) ) return new WP_Error( 'not_found', '评论不可用', [ 'status' => 404 ] );
            $ip = prism_comment_ip( $comment );
            $region = prism_comment_region( $ip ) ?? prism_visitor_region( $ip, MONTH_IN_SECONDS );
            return rest_ensure_response( prism_comment_place( $region ) + [ 'region' => '' ] );
        },
    ] );
} );

// Match specific clients before the compatibility tokens they share with Chrome and Safari.
function prism_comment_source( $comment ) {
    if ( ! prism_comment_public( $comment ) ) return [];
    $source = [];
    $region = prism_comment_region( prism_comment_ip( $comment ) );
    if ( null === $region ) $source['lookup'] = rest_url( 'prism/v1/comment-region/' . $comment->comment_ID );
    else $source = prism_comment_place( $region );

    $ua = substr( (string) $comment->comment_agent, 0, 2048 );
    $browsers = [
        'MicroMessenger' => [ '微信', 'wechat' ], 'MQQBrowser|QQBrowser' => [ 'QQ 浏览器', 'qq' ],
        'Edg(?:e|A|iOS)?' => [ 'Edge', 'edge' ], 'OPR|Opera|OPiOS' => [ 'Opera', 'opera' ],
        'Firefox|FxiOS' => [ 'Firefox', 'firefox' ], 'SamsungBrowser' => [ 'Samsung Internet', 'web' ],
        'UCBrowser' => [ 'UC 浏览器', 'web' ], 'Chrome|CriOS' => [ 'Chrome', 'chrome' ],
        'Version(?=/[0-9.]+.*Safari/)' => [ 'Safari', 'safari' ],
    ];
    foreach ( $browsers as $pattern => [ $name, $icon ] ) {
        if ( preg_match( '~\b(?:' . $pattern . ')/([0-9]{1,3}(?:\.[0-9]{1,6}){0,4})\b~i', $ua, $match ) ) {
            $version = preg_replace( '/^([0-9]+)\.0\.0\.0$/', '$1', $match[1] );
            $source['browser'] = [ $name . ' ' . $version, $icon ];
            break;
        }
    }
    // Match mobile platforms before the desktop compatibility tokens in their user agents.
    $systems = [
        'iPad' => [ 'iPadOS', 'macos' ], 'iPhone|iPod' => [ 'iOS', 'macos' ],
        'Macintosh.*Mobile/' => [ 'iPadOS', 'macos' ],
        'HarmonyOS' => [ 'HarmonyOS', 'phone' ], 'Android' => [ 'Android', 'android' ],
        'Windows(?: NT)?' => [ 'Windows', 'windows' ], 'Mac OS X|Macintosh' => [ 'macOS', 'macos' ],
        'CrOS [a-z0-9_]+' => [ 'ChromeOS', 'chrome' ], 'Ubuntu' => [ 'Ubuntu', 'ubuntu' ],
        'Linux' => [ 'Linux', 'linux' ],
    ];
    foreach ( $systems as $pattern => [ $name, $icon ] ) {
        if ( ! preg_match( '~\b(?:' . $pattern . ')(?:[ /]([0-9]{1,5}(?:[._][0-9]{1,5}){0,3}))?~i', $ua, $match ) ) continue;
        $version = str_replace( '_', '.', $match[1] ?? '' );
        if ( 'iOS' === $name || 'iPadOS' === $name ) {
            $version = preg_match( '~\bOS ([0-9]{1,3}(?:[._][0-9]{1,3}){0,2})~', $ua, $os ) ? str_replace( '_', '.', $os[1] ) : '';
        } elseif ( 'Windows' === $name ) {
            $version = [ '10.0' => '10 / 11', '6.3' => '8.1', '6.2' => '8', '6.1' => '7', '6.0' => 'Vista', '5.1' => 'XP' ][ $version ] ?? '';
        } elseif ( 'macOS' === $name ) {
            if ( preg_match( '/^10(?:\.15(?:\.|$)|$)/', $version ) ) $version = '';
            foreach ( [ '_feng_macos_version', '_p1_macos_version', '_glaze_macos_version' ] as $key ) {
                $saved = get_comment_meta( $comment->comment_ID, $key, true );
                if ( is_string( $saved ) && preg_match( '/^[1-9][0-9]{0,2}(?:\.[0-9]{1,3}){0,2}$/D', $saved ) ) {
                    $version = $saved;
                    break;
                }
            }
        } elseif ( 'Android' === $name && str_contains( $ua, 'Android 10; K)' ) ) {
            $version = '';
        }
        $source['system'] = [ trim( $name . ' ' . $version ), $icon ];
        break;
    }
    return $source;
}
