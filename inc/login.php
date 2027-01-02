<?php
defined( 'ABSPATH' ) || exit;

const PRISM_LOGIN_STYLES = [ 'wave' => '深海', 'flow' => '流光', 'ridge' => '雪峰' ];
const PRISM_LOGIN_DEFAULT = 'wave';

function prism_login_style() {
    $style = $_GET['prism_login'] ?? get_theme_mod( 'prism_login_style', PRISM_LOGIN_DEFAULT );
    return is_string( $style ) && isset( PRISM_LOGIN_STYLES[ $style ] ) ? $style : PRISM_LOGIN_DEFAULT;
}

function prism_login_background_url( $id, $size = '2048x2048' ) {
    if ( ! $id || ! wp_attachment_is_image( $id ) || 'inherit' !== get_post_field( 'post_status', $id ) ) return '';
    return wp_get_attachment_image_url( $id, $size ) ?: '';
}

function prism_login_background() {
    $id = (int) get_theme_mod( 'prism_login_background', 0 );
    // Only the settings editor can preview an unsaved media selection.
    if ( isset( $_GET['prism_background'], $_GET['prism_login'] ) && current_user_can( 'edit_theme_options' ) && current_user_can( 'upload_files' ) ) {
        $preview = filter_var( $_GET['prism_background'], FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
        if ( false !== $preview && ( ! $preview || current_user_can( 'read_post', $preview ) ) ) $id = $preview;
    }
    return prism_login_background_url( $id );
}

add_action( 'login_init', static function () {
    // The interim login lives in a small WordPress dialog with its own layout.
    if ( isset( $_REQUEST['interim-login'] ) ) return;
    add_filter( 'login_body_class', static function ( $classes ) {
        $classes[] = 'prism-screen';
        $classes[] = 'prism-' . prism_login_style();
        return $classes;
    } );
    add_filter( 'login_remember_me_help_text', '__return_empty_string' );
    add_filter( 'login_headerurl', static fn() => home_url( '/' ) );
    add_filter( 'login_headertext', static function () {
        ob_start();
        $logo = prism_logo_src();
        if ( $logo ) echo '<img width="60" height="60" src="' . esc_url( $logo ) . '" referrerpolicy="no-referrer" alt="">';
        prism_default_logo();
        echo '<span>' . esc_html( get_bloginfo( 'name' ) ) . '</span>';
        return ob_get_clean();
    } );
    add_filter( 'login_message', static function ( $message ) {
        return '<div class="prism-lens" aria-hidden="true"></div>' . $message;
    } );
    add_action( 'login_enqueue_scripts', static function () {
        $css = 'assets/login.min.css';
        $js = 'assets/login.min.js';
        wp_enqueue_style( 'prism-login', get_parent_theme_file_uri( $css ), [ 'login' ], filemtime( get_parent_theme_file_path( $css ) ) );
        wp_enqueue_script( 'prism-login', get_parent_theme_file_uri( $js ), [], filemtime( get_parent_theme_file_path( $js ) ), true );
        $custom = prism_login_background();
        $image = $custom ?: get_parent_theme_file_uri( 'assets/images/' . prism_login_style() . '.webp' );
        $scene = wp_json_encode( esc_url_raw( $image ), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        wp_add_inline_style( 'prism-login', 'body.prism-screen{--scene:url(' . $scene . ')' . ( $custom ? ';--side:50%' : '' ) . '}' );
        if ( prism_passkeys_available() ) prism_passkey_script();
    } );
    add_action( 'login_form', static function () {
        if ( ! prism_passkeys_available() ) return;
        ?>
        <div class="prism-key-login" hidden>
            <button type="button" id="prism-key-login">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="9" cy="6.5" r="3.5"/><path d="M2 20v-2c0-3 3-5 7-5l2 .2"/><circle cx="18" cy="12" r="3.2"/><path d="M18 15.2V22m0-4h2m-2 3h2"/>
                </svg>使用通行密钥登录
            </button>
            <div role="status"></div>
        </div>
        <?php
    } );
} );

function prism_login_settings_load() {
    if ( ! isset( $_POST['prism_login_nonce'] ) ) {
        if ( current_user_can( 'upload_files' ) ) wp_enqueue_media();
        return;
    }
    check_admin_referer( 'prism_login_save', 'prism_login_nonce' );
    $style = $_POST['login_style'] ?? '';
    if ( ! is_string( $style ) || ! isset( PRISM_LOGIN_STYLES[ $style ] ) ) wp_die( '请选择登录页样式。' );
    if ( isset( $_POST['login_background'] ) && current_user_can( 'upload_files' ) ) {
        $id = filter_var( $_POST['login_background'], FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
        if ( false === $id || ( $id && ( ! current_user_can( 'read_post', $id ) || ! prism_login_background_url( $id ) ) ) ) {
            wp_die( '图片不可用，请返回重新选择。', '', [ 'back_link' => true ] );
        }
        if ( $id ) set_theme_mod( 'prism_login_background', $id );
        else remove_theme_mod( 'prism_login_background' );
    }
    set_theme_mod( 'prism_login_style', $style );
    if ( current_user_can( 'manage_options' ) ) update_option( 'prism_passkeys', isset( $_POST['passkeys'] ) ? 'yes' : 'no' );
    wp_safe_redirect( prism_settings_url( 'login', [ 'result' => 'saved' ] ) );
    exit;
}

function prism_login_settings_page() {
    $id = (int) get_theme_mod( 'prism_login_background', 0 );
    $thumb = prism_login_background_url( $id, 'medium_large' );
    if ( 'saved' === ( $_GET['result'] ?? '' ) ) echo '<p role="status">设置已保存。</p>';
    ?>
    <form method="post" class="prism-options-form">
        <?php wp_nonce_field( 'prism_login_save', 'prism_login_nonce' ); ?>
        <section class="prism-panel">
            <h2>登录页样式</h2>
            <p>预览会在新标签页打开，不会修改当前样式。</p>
            <div class="prism-scenes">
                <?php foreach ( PRISM_LOGIN_STYLES as $slug => $name ) : ?>
                    <div>
                        <label>
                            <img alt="" src="<?php echo esc_url( get_parent_theme_file_uri( "assets/images/$slug.webp" ) ); ?>">
                            <input type="radio" name="login_style" value="<?php echo esc_attr( $slug ); ?>" <?php checked( get_theme_mod( 'prism_login_style', PRISM_LOGIN_DEFAULT ), $slug ); ?>>
                            <?php echo esc_html( $name ); ?><?php if ( PRISM_LOGIN_DEFAULT === $slug ) echo '（默认）'; ?>
                        </label>
                        <a target="_blank" rel="noopener" href="<?php echo esc_url( add_query_arg( 'prism_login', $slug, wp_login_url() ) ); ?>">预览<span class="screen-reader-text"><?php echo esc_html( $name ); ?></span> ↗</a>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php if ( current_user_can( 'upload_files' ) ) : ?>
        <section class="prism-panel" id="prism-login-background">
            <div>
                <h2>自定义背景图片</h2>
                <p>保存后，三个样式都会使用这张图片，保留各自的玻璃效果和表单位置。</p>
                <p>建议使用 1920 × 1080 或更大的横图。图片会居中铺满屏幕，手机上可能裁掉两侧。</p>
                <input type="hidden" name="login_background" value="<?php echo $thumb ? $id : 0; ?>">
                <div class="prism-background-actions">
                    <button type="button" class="button" data-pick-background><?php echo $thumb ? '更换图片' : '上传或选择图片'; ?></button>
                    <button type="button" class="button" data-reset-background <?php if ( ! $thumb ) echo 'hidden'; ?>>恢复默认背景</button>
                    <a target="_blank" rel="noopener" href="<?php echo esc_url( add_query_arg( 'prism_login', prism_login_style(), wp_login_url() ) ); ?>">预览登录页 ↗</a>
                </div>
                <p role="status" hidden></p>
            </div>
            <img alt="自定义登录背景预览" <?php if ( $thumb ) : ?>src="<?php echo esc_url( $thumb ); ?>"<?php else : ?>hidden<?php endif; ?>>
        </section>
        <?php endif; ?>
        <?php if ( current_user_can( 'manage_options' ) ) : ?>
        <section class="prism-panel">
            <h2>通行密钥（Passkey）</h2>
            <p><label><input type="checkbox" name="passkeys" <?php checked( get_option( 'prism_passkeys', 'yes' ), 'yes' ); ?>>允许用户使用通行密钥登录</label></p>
            <p>每位用户需先在个人资料中添加密钥。关闭后仍可用密码登录，已绑定的密钥会保留。</p>
            <?php if ( prism_passkeys_available() ) : ?>
            <p><a href="<?php echo esc_url( admin_url( 'profile.php#prism-passkeys' ) ); ?>">管理我的通行密钥 →</a></p>
            <?php elseif ( 'yes' === get_option( 'prism_passkeys', 'yes' ) ) : ?>
            <p>当前环境不可用，请检查 HTTPS、站点地址和 PHP OpenSSL 扩展。</p>
            <?php endif; ?>
        </section>
        <?php endif; ?>
        <div class="prism-save-bar submit"><button id="submit" type="submit" class="button button-primary">保存更改</button></div>
    </form>
    <?php
}
