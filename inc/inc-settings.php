<?php
defined( 'ABSPATH' ) || exit;

require_once get_theme_file_path( 'inc/inc-layout-settings.php' );

function prism_settings_tabs() {
    $tabs = [
        'icons' => '全站图标',
        'social' => '社交图标',
        'layouts' => '内容布局',
        'voices' => '语音设置',
        'webp' => '图片压缩',
    ];
    if ( current_user_can( 'update_themes' ) ) $tabs['updates'] = '版本更新';
    if ( ! prism_bulk_webp_allowed() ) unset( $tabs['webp'] );
    return $tabs;
}

function prism_settings_tab() {
    $key = $_GET['tab'] ?? '';
    return is_string( $key ) && isset( prism_settings_tabs()[ $key ] ) ? $key : 'icons';
}

function prism_settings_url( $tab, $args = [] ) {
    return add_query_arg( [ 'page' => 'prism-settings', 'tab' => $tab ] + $args, admin_url( 'admin.php' ) );
}

add_action( 'admin_menu', function () {
    global $pagenow;
    $screen = add_menu_page( 'Prism 主题设置', '主题设置', 'edit_theme_options', 'prism-settings', 'prism_settings_page', 'dashicons-admin-appearance', 61 );
    add_action( "load-$screen", 'prism_settings_load' );
    // Preserve bookmarks without registering additional Appearance submenu items.
    $legacy = [ 'prism-voices' => 'voices', 'prism-social' => 'social' ];
    $page = $_GET['page'] ?? '';
    if ( 'themes.php' === $pagenow && is_string( $page ) && isset( $legacy[ $page ] ) && current_user_can( 'edit_theme_options' ) ) {
        wp_safe_redirect( prism_settings_url( $legacy[ $page ] ), 'POST' === $_SERVER['REQUEST_METHOD'] ? 307 : 302 );
        exit;
    }
} );

function prism_settings_load() {
    if ( ! current_user_can( 'edit_theme_options' ) ) wp_die( '没有修改主题设置的权限。' );
    // Preserve bookmarks to the native editors, including the selected menu.
    if ( 'navigation' === ( $_GET['tab'] ?? '' ) ) {
        wp_safe_redirect( prism_menu_editor_url( absint( $_GET['object_id'] ?? 0 ) ) );
        exit;
    }
    if ( 'categories' === ( $_GET['tab'] ?? '' ) ) {
        $id = absint( $_GET['object_id'] ?? 0 );
        $url = $id ? get_edit_term_link( $id, 'category' ) : '';
        wp_safe_redirect( $url ?: admin_url( 'edit-tags.php?taxonomy=category' ) );
        exit;
    }
    $tab = prism_settings_tab();
    prism_submit_assets();
    switch ( $tab ) {
        case 'layouts':
            prism_load_layout_settings();
            if ( current_user_can( 'upload_files' ) ) wp_enqueue_media();
            $file = 'assets/js/logo.js';
            wp_enqueue_script( 'prism-logo', get_theme_file_uri( $file ), [], filemtime( get_theme_file_path( $file ) ), true );
            break;
        case 'updates': prism_update_settings_load(); break;
        case 'social': prism_load_social_settings(); break;
        case 'voices': prism_load_speech_settings(); break;
        case 'webp': prism_enqueue_bulk_webp(); break;
        default: prism_enqueue_icon_picker( true );
    }
    $css = 'assets/css/settings.css';
    wp_enqueue_style( 'prism-settings', get_theme_file_uri( $css ), [], filemtime( get_theme_file_path( $css ) ) );
    if ( 'icons' !== $tab || ! isset( $_POST['prism_options_nonce'] ) ) return;

    check_admin_referer( 'prism_options_icons_0', 'prism_options_nonce' );
    $look = prism_icon_appearance( wp_unslash( $_POST['prism_menu_defaults'] ?? [] ), true );
    $valid = isset( $look['style'], $look['color'], $look['background'] );
    if ( $valid ) {
        set_theme_mod( 'prism_icon_style', $look['style'] );
        set_theme_mod( 'prism_icon_color', $look['color'] );
        set_theme_mod( 'prism_icon_background', 'transparent' === $look['background'] ? '' : $look['background'] );
    }
    wp_safe_redirect( prism_settings_url( 'icons', [ 'result' => $valid ? 'saved' : 'invalid' ] ) );
    exit;
}

function prism_menu_editor_url( $id = 0 ) {
    if ( ! $id || ! wp_get_nav_menu_object( $id ) ) {
        $id = get_nav_menu_locations()['primary'] ?? 0;
    }
    $url = admin_url( 'nav-menus.php' );
    return $id ? add_query_arg( 'menu', $id, $url ) : $url;
}

function prism_settings_page() {
    $tab = prism_settings_tab();
    ?>
    <div class="wrap prism-settings prism-<?php echo esc_attr( $tab ); ?>">
        <?php
        get_template_part( 'template-parts/settings-header', null, [ 'active' => $tab ] );
        if ( 'social' === $tab ) prism_social_page();
        elseif ( 'updates' === $tab ) prism_update_page();
        elseif ( 'layouts' === $tab ) prism_layout_page();
        elseif ( 'voices' === $tab ) prism_speech_page();
        elseif ( 'webp' === $tab ) {
            ?>
            <section class="prism-panel">
                <h2>上传图片</h2>
                <p><?php echo wp_image_editor_supports( [ 'mime_type' => 'image/webp' ] ) ? '新上传的 JPG 和静态 PNG 自动转为 WebP，质量为 82。' : '当前服务器不支持 WebP 编码，上传时保留原格式。'; ?>直接填写图片网址时保留原链接。</p>
                <p>适用于媒体库、文章、页面、说说、分类和主题图片。</p>
            </section>
            <section class="prism-panel">
                <h2>媒体库批量压缩</h2>
                <?php prism_webp_panel(); ?>
                <noscript>请启用 JavaScript 后使用批量压缩。</noscript>
            </section>
            <?php
        } else {
            get_template_part( 'template-parts/settings-options' );
        }
        ?>
    </div>
    <?php
}
