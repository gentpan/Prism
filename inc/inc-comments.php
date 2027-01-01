<?php
defined( 'ABSPATH' ) || exit;

// Let WordPress own consent, cookie lifetime and storage. Never embed guest
// details in the shared note stream.
function prism_comment_cookie_config() {
    return esc_attr( wp_json_encode( [
        'enabled' => has_action( 'set_comment_cookies', 'wp_set_comment_cookies' ) && get_option( 'show_comments_cookies_opt_in' ),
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
    if ( isset( $fields['cookies'] ) ) {
        $fields['cookies'] = preg_replace( '~(<label[^>]*>).*?(</label>)~s', '$1在此浏览器记住昵称、邮箱和网址$2', $fields['cookies'] );
    }
    return $fields;
}, 5 );

add_filter( 'comment_form_fields', function ( $fields ) {
    $identity = array_intersect_key( $fields, array_flip( [ 'author', 'email', 'url' ] ) );
    return $identity + $fields;
} );

// Only the enhanced form requests a receipt. Core has already validated and
// stored the comment, processed cookies and prepared the moderation URL here.
add_filter( 'comment_post_redirect', function ( $location, $comment ) {
    if ( '1' !== ( $_SERVER['HTTP_X_PRISM_COMMENT'] ?? '' ) ) {
        return $location;
    }
    $status = wp_get_comment_status( $comment );
    if ( 'prism_note' === get_post_type( $comment->comment_post_ID ) ) {
        wp_send_json_success( [
            'status' => 'approved' === $status ? 'approved' : 'submitted',
            'discussion' => prism_note_replies( $comment->comment_post_ID ),
        ] );
    }
    wp_send_json_success( [
        'id'     => (int) $comment->comment_ID,
        'status' => in_array( $status, [ 'approved', 'unapproved' ], true ) ? $status : 'submitted',
        'url'    => wp_validate_redirect( $location, get_permalink( $comment->comment_post_ID ) ),
    ] );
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
            <span class="identity-role"><?php echo prism_icon( $admin ? 'security' : 'verified', 15, false, 'line' ); ?><?php echo $admin ? '管理员' : '已登录'; ?></span>
        </div>
        <div class="identity-tools">
            <a href="<?php echo esc_url( get_edit_profile_url( $account->ID ) ); ?>" title="个人资料" aria-label="个人资料" data-no-pjax><?php echo prism_icon( 'profile', 18, false, 'line' ); ?></a>
            <a href="<?php echo esc_url( wp_logout_url( get_permalink() ) ); ?>" title="退出登录" aria-label="退出登录" data-no-pjax><?php echo prism_icon( 'logout', 18, false, 'line' ); ?></a>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
