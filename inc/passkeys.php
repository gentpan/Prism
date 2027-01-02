<?php
defined( 'ABSPATH' ) || exit;

// Pin the RP to the configured WordPress address, never an incoming Host header.
function prism_key_origin() {
    $url = wp_parse_url( get_option( 'siteurl' ) );
    $host = strtolower( $url['host'] ?? '' );
    $scheme = $url['scheme'] ?? '';
    if ( ! $host || ( 'https' !== $scheme && ! ( 'localhost' === $host && 'http' === $scheme ) ) ) return '';
    $port = $url['port'] ?? 0;
    return "$scheme://$host" . ( $port && $port !== ( 'https' === $scheme ? 443 : 80 ) ? ":$port" : '' );
}

function prism_passkeys_available() {
    return 'yes' === get_option( 'prism_passkeys', 'yes' ) && prism_key_origin() && function_exists( 'openssl_open' )
        && ( is_ssl() || 'localhost' === wp_parse_url( prism_key_origin(), PHP_URL_HOST ) );
}

function prism_passkey_script( $manage = false ) {
    $js = 'assets/passkeys.min.js';
    wp_enqueue_script( 'prism-keys', get_parent_theme_file_uri( $js ), [], filemtime( get_parent_theme_file_path( $js ) ), true );
    wp_localize_script( 'prism-keys', 'prismKeys', [
        'url' => admin_url( 'admin-ajax.php' ),
        'nonce' => wp_create_nonce( $manage ? 'prism_manage_keys' : 'prism_signin' ),
    ] );
}

function prism_key_server() {
    require_once get_parent_theme_file_path( 'vendor/webauthn.php' );
    return new \PrismVendor\lbuchs\WebAuthn\WebAuthn( get_bloginfo( 'name' ), wp_parse_url( prism_key_origin(), PHP_URL_HOST ), [ 'none' ], true );
}

function prism_key_prefix() {
    return '_prism_passkey_' . get_current_blog_id() . '_';
}

function prism_user_keys( $uid ) {
    $keys = [];
    foreach ( get_user_meta( $uid ) as $name => $values ) {
        if ( str_starts_with( $name, prism_key_prefix() ) ) $keys[ $name ] = maybe_unserialize( $values[0] );
    }
    return $keys;
}

function prism_key_field( $name ) {
    $value = $_POST[ $name ] ?? '';
    return is_string( $value ) ? wp_unslash( $value ) : '';
}

function prism_key_binary( $name, $limit = 4096 ) {
    $raw = prism_key_field( $name );
    if ( ! $raw || strlen( $raw ) > $limit || false === ( $bytes = base64_decode( $raw, true ) ) ) throw new UnexpectedValueException();
    return $bytes;
}

function prism_key_origin_check() {
    if ( ! prism_passkeys_available() || 'POST' !== $_SERVER['REQUEST_METHOD'] || ( $_SERVER['HTTP_ORIGIN'] ?? '' ) !== prism_key_origin() ) {
        throw new UnexpectedValueException();
    }
}

// A short-lived HttpOnly cookie binds an assertion to this browser. The server
// also binds enrollment to the authenticated WP session that re-entered its password.
function prism_key_challenge( $register, $server = null ) {
    $cookie = ( is_ssl() ? '__Host-' : '' ) . ( $register ? 'prism_enroll' : 'prism_signin' );
    $browser = $server ? bin2hex( random_bytes( 32 ) ) : ( $_COOKIE[ $cookie ] ?? '' );
    if ( ! is_string( $browser ) || ! preg_match( '/^[a-f0-9]{64}$/D', $browser ) ) throw new UnexpectedValueException();
    $name = 'prism_pk_' . hash( 'sha256', $cookie . $browser . ( $register ? wp_get_session_token() . ':' . get_current_user_id() : '' ) );
    if ( $server ) {
        $saved = set_transient( $name, base64_encode( $server->getChallenge()->getBinaryString() ), 120 );
        if ( ! $saved || ! setcookie( $cookie, $browser, [
            'expires' => time() + 120, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Strict',
        ] ) ) throw new RuntimeException();
        return;
    }
    $encoded = get_transient( $name );
    if ( ! $encoded || ! delete_transient( $name ) ) throw new UnexpectedValueException();
    return base64_decode( $encoded, true );
}

function prism_key_client() {
    $client = prism_key_binary( 'clientDataJSON', 8192 );
    $data = json_decode( $client, true );
    if ( ( $data['origin'] ?? '' ) !== prism_key_origin() || false !== ( $data['crossOrigin'] ?? false ) ) throw new UnexpectedValueException();
    return $client;
}

function prism_key_options() {
    check_ajax_referer( 'prism_signin', 'nonce' );
    try {
        prism_key_origin_check();
        $server = prism_key_server();
        $args = $server->getGetArgs( [], 90, requireUserVerification: true );
        prism_key_challenge( false, $server );
        wp_send_json_success( $args->publicKey );
    } catch ( Throwable $error ) {
        wp_send_json_error( '无法发起验证，请刷新页面或使用密码登录。', 400 );
    }
}
add_action( 'wp_ajax_nopriv_prism_key_options', 'prism_key_options' );
add_action( 'wp_ajax_prism_key_options', 'prism_key_options' );

function prism_key_record( $id ) {
    global $wpdb;
    $name = prism_key_prefix() . hash( 'sha256', $id );
    // Only a single owner is valid, even in the event of concurrent enrollment.
    return $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id,user_id,meta_value FROM $wpdb->usermeta WHERE meta_key = %s LIMIT 2", $name ) );
}

add_action( 'wp_ajax_prism_manage_keys', static function () {
    check_ajax_referer( 'prism_manage_keys', 'nonce' );
    $user = wp_get_current_user();
    $uid = $user->ID;
    $op = prism_key_field( 'op' );
    try {
        prism_key_origin_check();
        if ( ! $uid || ! current_user_can( 'edit_user', $uid ) ) throw new UnexpectedValueException();
        if ( 'finish' !== $op && ! wp_check_password( prism_key_field( 'password' ), $user->user_pass, $uid ) ) {
            wp_send_json_error( '请输入正确的当前密码。', 403 );
        }
        $keys = prism_user_keys( $uid );
        if ( 'remove' === $op ) {
            $name = prism_key_field( 'key' );
            if ( ! isset( $keys[ $name ] ) || ! delete_user_meta( $uid, $name ) ) throw new UnexpectedValueException();
            wp_send_json_success();
        }
        if ( count( $keys ) >= 10 ) wp_send_json_error( '最多可添加 10 把通行密钥，请先移除不用的密钥。', 400 );
        $server = prism_key_server();
        $handle_name = '_prism_handle_' . get_current_blog_id();
        $handle = get_user_meta( $uid, $handle_name, true );
        if ( 'begin' === $op ) {
            if ( ! $handle ) {
                add_user_meta( $uid, $handle_name, bin2hex( random_bytes( 32 ) ), true );
                $handle = get_user_meta( $uid, $handle_name, true );
            }
            $exclude = array_map( 'base64_decode', array_column( $keys, 'id' ) );
            $args = $server->getCreateArgs( hex2bin( $handle ), $user->user_login, $user->display_name, 90, 'required', 'required', null, $exclude );
            prism_key_challenge( true, $server );
            wp_send_json_success( $args->publicKey );
        }
        if ( 'finish' !== $op || ! $handle ) throw new UnexpectedValueException();
        $challenge = prism_key_challenge( true );
        $key = $server->processCreate( prism_key_client(), prism_key_binary( 'attestationObject', 65536 ), $challenge, true, true );
        $id = prism_key_binary( 'rawId', 2048 );
        if ( ! hash_equals( $id, $key->credentialId ) || prism_key_record( $id ) ) throw new UnexpectedValueException();
        $record = [
            'id' => base64_encode( $id ), 'public' => $key->credentialPublicKey, 'handle' => $handle,
            'counter' => (int) $key->signatureCounter, 'created' => time(), 'used' => 0,
            'label' => wp_html_excerpt( sanitize_text_field( prism_key_field( 'label' ) ), 48 ) ?: '通行密钥',
        ];
        $name = prism_key_prefix() . hash( 'sha256', $id );
        if ( ! add_user_meta( $uid, $name, wp_slash( $record ), true ) ) throw new RuntimeException();
        wp_send_json_success( [ 'key' => $name, 'label' => $record['label'], 'created' => wp_date( 'Y-m-d H:i', $record['created'] ) ] );
    } catch ( Throwable $error ) {
        wp_send_json_error( '操作未完成，请刷新页面后重试。', 400 );
    }
} );

// Keep wp_signon in charge of cookies, remember-me, login actions and redirects.
add_action( 'login_form_login', static function () {
    if ( ! isset( $_POST['prism_assertion'] ) ) return;
    add_filter( 'authenticate', 'prism_key_authenticate', 19, 3 );
} );

function prism_key_authenticate( $prior, $username, $password ) {
    global $wpdb;
    remove_filter( 'authenticate', 'prism_key_authenticate', 19 );
    if ( null !== $prior || '' !== $username || '' !== $password ) return $prior;
    try {
        prism_key_origin_check();
        $challenge = prism_key_challenge( false );
        $id = prism_key_binary( 'rawId', 2048 );
        $rows = prism_key_record( $id );
        if ( 1 !== count( $rows ) ) throw new UnexpectedValueException();
        $row = $rows[0];
        $key = maybe_unserialize( $row->meta_value );
        $user = get_user_by( 'id', $row->user_id );
        if ( ! $user || ! hash_equals( $key['handle'], bin2hex( prism_key_binary( 'userHandle', 128 ) ) )
            || ! hash_equals( $key['id'], base64_encode( $id ) ) ) throw new UnexpectedValueException();
        $server = prism_key_server();
        $server->processGet( prism_key_client(), prism_key_binary( 'authenticatorData', 8192 ), prism_key_binary( 'signature' ),
            $key['public'], $challenge, $key['counter'], true, true );
        $key['counter'] = (int) $server->getSignatureCounter();
        $key['used'] = time();
        // Compare and swap. A concurrent removal must never recreate a credential.
        if ( maybe_serialize( $key ) !== $row->meta_value ) {
            $updated = $wpdb->update( $wpdb->usermeta, [ 'meta_value' => maybe_serialize( $key ) ],
                [ 'umeta_id' => $row->umeta_id, 'meta_value' => $row->meta_value ] );
            if ( 1 !== $updated ) throw new RuntimeException();
            wp_cache_delete( $user->ID, 'user_meta' );
        }
        return apply_filters( 'wp_authenticate_user', $user, '' );
    } catch ( Throwable $error ) {
        return new WP_Error( 'prism_passkey', '通行密钥验证失败，请重试或使用密码登录。' );
    }
}

add_action( 'show_user_profile', static function ( $user ) {
    if ( $user->ID !== get_current_user_id() || ! prism_passkeys_available() ) return;
    prism_passkey_script( true );
    ?>
    <section id="prism-passkeys" style="scroll-margin-top:60px">
        <h2>通行密钥（Passkey）</h2>
        <p>添加后，下次可用指纹、面容或设备 PIN 登录。原有密码仍可使用。</p>
        <table class="form-table" role="presentation">
            <?php foreach ( prism_user_keys( $user->ID ) as $name => $key ) : ?>
                <tr><th scope="row"><?php echo esc_html( $key['label'] ); ?></th><td>
                    添加于 <?php echo esc_html( wp_date( 'Y-m-d H:i', $key['created'] ) ); ?> ·
                    <?php echo $key['used'] ? '上次使用 ' . esc_html( wp_date( 'Y-m-d H:i', $key['used'] ) ) : '尚未使用'; ?>
                    <button type="button" class="button" data-remove-key="<?php echo esc_attr( $name ); ?>">移除</button>
                </td></tr>
            <?php endforeach; ?>
            <tr><th><label for="prism-key-password">当前密码</label></th><td>
                <input id="prism-key-password" type="password" autocomplete="current-password" class="regular-text">
                <p class="description">添加或移除密钥时，需要用当前账号密码确认身份。</p>
            </td></tr>
            <tr><th><label for="prism-key-label">新密钥名称</label></th><td>
                <input id="prism-key-label" type="text" class="regular-text" maxlength="48" placeholder="例如：我的 MacBook">
                <button type="button" class="button button-primary" id="prism-add-key">添加通行密钥</button>
                <p role="status" aria-live="polite"></p>
            </td></tr>
        </table>
        <noscript>管理通行密钥需要 JavaScript。</noscript>
    </section>
    <?php
} );
