<?php
defined( 'ABSPATH' ) || exit;

function prism_normalize_ip( $value ) {
    if ( ! is_string( $value ) || ! filter_var( $value, FILTER_VALIDATE_IP ) ) return '';
    $packed = inet_pton( $value );
    if ( str_starts_with( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) $packed = substr( $packed, -4 );
    return inet_ntop( $packed );
}

function prism_ip_in_ranges( $ip, $ranges ) {
    if ( '' === $ip ) return false;
    $address = inet_pton( $ip );
    foreach ( $ranges as $range ) {
        if ( ! is_string( $range ) ) continue;
        [ $base, $bits ] = array_pad( explode( '/', $range, 2 ), 2, (string) ( 8 * strlen( $address ) ) );
        if ( ! filter_var( $base, FILTER_VALIDATE_IP ) || ! ctype_digit( $bits ) ) continue;
        $network = inet_pton( $base );
        if ( strlen( $network ) !== strlen( $address ) || $bits > 8 * strlen( $address ) || ! (int) $bits ) continue;
        $bytes = intdiv( (int) $bits, 8 );
        if ( strncmp( $address, $network, $bytes ) !== 0 ) continue;
        $shift = 8 - (int) $bits % 8;
        if ( 8 === $shift || ( ord( $address[ $bytes ] ) >> $shift ) === ( ord( $network[ $bytes ] ) >> $shift ) ) return true;
    }
    return false;
}

function prism_visitor_ip( $server ) {
    // Server-set variable used by P1. Never read a browser-supplied HTTP_P1_CLIENT_IP.
    $trusted = prism_normalize_ip( $server['P1_CLIENT_IP'] ?? '' );
    if ( $trusted ) return $trusted;
    $peer = prism_normalize_ip( $server['REMOTE_ADDR'] ?? '' );
    // https://www.cloudflare.com/ips/
    if ( prism_ip_in_ranges( $peer, [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ] ) ) {
        $ip = prism_normalize_ip( $server['HTTP_CF_CONNECTING_IP'] ?? '' );
        if ( prism_ip_in_ranges( $ip, [ '240.0.0.0/4' ] ) ) {
            $ip = prism_normalize_ip( $server['HTTP_CF_CONNECTING_IPV6'] ?? '' );
            if ( ! str_contains( $ip, ':' ) ) return '';
        }
        return $ip;
    }
    // Alibaba origin nodes vary by site. Each product must overwrite its own header.
    foreach ( [ 'cdn' => 'HTTP_ALI_CDN_REAL_IP', 'esa' => 'HTTP_ALI_REAL_CLIENT_IP' ] as $product => $header ) {
        $ranges = apply_filters( 'prism_aliyun_origin_ranges', [], $product );
        if ( prism_ip_in_ranges( $peer, (array) $ranges ) ) return prism_normalize_ip( $server[ $header ] ?? '' );
    }
    if ( isset( $server['HTTP_ALI_CDN_REAL_IP'] ) || isset( $server['HTTP_ALI_REAL_CLIENT_IP'] ) ) return '';
    return $peer;
}

// Keep only the country code in location caches, so theme and site URLs can change.
function prism_flag_url( $code, $ratio = '1x1' ) {
    $code = is_string( $code ) ? strtolower( $code ) : '';
    if ( ! preg_match( '/^[a-z]{2}$/D', $code ) || ! in_array( $ratio, [ '1x1', '4x3' ], true ) ) return '';
    foreach ( [ 'svg', 'webp' ] as $ext ) {
        $file = "assets/flags/{$ratio}/{$code}.{$ext}";
        if ( is_file( get_theme_file_path( $file ) ) ) return get_theme_file_uri( $file );
    }
    return '';
}

function prism_visitor_region( $ip, $ttl = DAY_IN_SECONDS ) {
    if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) return [];
    $key = 'prism_geo_' . hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
    $cached = get_transient( $key );
    if ( is_array( $cached ) ) return $cached;
    $response = wp_safe_remote_get( 'https://api.cnip.io/geoip/' . rawurlencode( $ip ), [
        'timeout' => 3, 'redirection' => 0, 'limit_response_size' => 8192,
        'headers' => [ 'Accept' => 'application/json' ],
    ] );
    $region = [];
    if ( 200 === wp_remote_retrieve_response_code( $response ) ) {
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( is_array( $data ) && prism_normalize_ip( $data['ip'] ?? $ip ) === $ip ) {
            $code = strtolower( sanitize_text_field( $data['country_code'] ?? '' ) );
            $country = $data['country'] ?? '';
            $province = $data['province'] ?? $data['region'] ?? '';
            $parts = [ 'cn' === $code && $province ? $province : $country, $data['city'] ?? '' ];
            $parts = array_unique( array_filter( array_map( 'sanitize_text_field', $parts ) ) );
            $label = implode( ' · ', $parts ) ?: sanitize_text_field( $country );
            if ( $label ) $region = [
                'label' => wp_html_excerpt( $label, 56, '…' ),
                // Preserve the available administrative levels separately from the footer label.
                'levels' => array_values( array_unique( array_filter( array_map(
                    static fn( $part ) => is_string( $part ) ? trim( sanitize_text_field( $part ) ) : '',
                    [ $country, $province, $data['city'] ?? '', $data['district'] ?? '', $data['county'] ?? '' ]
                ) ) ) ),
                'code' => preg_match( '/^[a-z]{2}$/D', $code ) ? $code : '',
            ];
        }
    }
    set_transient( $key, $region, $region ? $ttl : 5 * MINUTE_IN_SECONDS );
    return $region;
}

// A short-lived first-party cookie combines tabs without using an IP as a visitor ID.
function prism_online_count() {
    global $wpdb;
    $table = $wpdb->prefix . 'prism_online';
    if ( ! get_option( 'prism_online_schema' ) ) {
        $created = $wpdb->query( "CREATE TABLE IF NOT EXISTS `$table` (
            visitor BINARY(32) NOT NULL PRIMARY KEY, seen BIGINT UNSIGNED NOT NULL, KEY seen (seen)
        )" );
        if ( false === $created ) return null;
        update_option( 'prism_online_schema', 1, false );
    }
    $now = time();
    $ttl = 5 * MINUTE_IN_SECONDS;
    $token = $_COOKIE['prism_online'] ?? '';
    if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{32}$/D', $token ) ) $token = bin2hex( random_bytes( 16 ) );
    setcookie( 'prism_online', $token, [
        'expires' => $now + $ttl, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
    ] );
    $id = hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
    $wpdb->query( $wpdb->prepare( "INSERT INTO `$table` (visitor,seen) VALUES (UNHEX(%s),%d) ON DUPLICATE KEY UPDATE seen=%d", $id, $now, $now ) );
    $wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE seen < %d", $now - $ttl ) );
    return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table`" );
}

function prism_presence( $new_view ) {
    $online = prism_online_count();
    $now = time();
    $location = $new_view ? prism_visitor_region( prism_visitor_ip( $_SERVER ) ) : [];
    $last = get_transient( 'prism_latest_region' );
    if ( $location && $now >= ( $last['seen'] ?? 0 ) ) {
        $last = [ 'region' => $location, 'seen' => $now ];
        set_transient( 'prism_latest_region', $last, DAY_IN_SECONDS );
    }
    $recent = $last['region'] ?? null;
    if ( $recent ) {
        unset( $recent['levels'] );
        $recent['flag'] = prism_flag_url( $recent['code'] ?? '', '4x3' );
    }
    return [ 'online' => $online, 'location' => $recent ];
}
