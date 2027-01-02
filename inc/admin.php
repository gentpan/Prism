<?php
defined( 'ABSPATH' ) || exit;

// Layout settings.
function prism_layout_sections() {
    return [ 'category' => '分类文章', 'tag' => '关键词（标签）', 'date' => '年份与日期归档', 'search' => '搜索结果' ];
}

function prism_load_layout_settings() {
    if ( ! isset( $_POST['prism_layout_nonce'] ) || ! current_user_can( 'edit_theme_options' ) ) return;
    check_admin_referer( 'prism_layouts', 'prism_layout_nonce' );
    $data = wp_unslash( $_POST );
    $sync = isset( $data['prism_sync'] );
    $fail = static function ( $message ) {
        add_settings_error( 'prism_layouts', 'invalid', $message );
    };
    $logo = prism_logo_fields( $data );
    if ( is_wp_error( $logo ) ) return $fail( $logo->get_error_message() );
    $layout = $logo + prism_layout_defaults();
    foreach ( [ 'home' => '首页' ] + prism_layout_sections() as $key => $label ) {
        $styles = 'home' === $key ? prism_home_styles() : prism_list_styles();
        $value = $data['layout'][ $key ] ?? '';
        if ( ! is_string( $value ) || ! isset( $styles[ $value ] ) ) return $fail( '请选择有效的页面样式。' );
        $layout[ $key ] = $value;
    }
    $layout['footer_friends_enabled'] = isset( $data['footer_friends_enabled'] );
    $limit = filter_var( $data['footer_friends'] ?? prism_layouts()['footer_friends'], FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1, 'max_range' => 12 ] ] );
    if ( false === $limit ) return $fail( '页脚友链数量请填写 1 到 12 之间的整数。' );
    $layout['footer_friends'] = $limit;
    $layout['footer_views'] = isset( $data['footer_views'] );
    $layout['footer_presence'] = isset( $data['footer_presence'] );
    $layout['footer_social'] = isset( $data['footer_social'] );
    $layout['hero_signature'] = sanitize_text_field( $data['hero_signature'] ?? prism_layouts()['hero_signature'] );
    $layout['panels'] = isset( $data['show_panels'] );
    $layout['sources'] = array_values( array_intersect( [ 'post', 'prism_note', 'prism_x_card' ], array_filter( (array) ( $data['sources'] ?? [] ), 'is_string' ) ) );
    if ( ! $layout['sources'] ) return $fail( '请至少选择一种内容来源。' );
    $result = 'saved';
    if ( current_user_can( 'manage_options' ) ) {
        $account = ltrim( trim( (string) ( $data['x_account'] ?? '' ) ), '@' );
        $token = trim( (string) ( $data['x_token'] ?? '' ) );
        $reset = isset( $data['x_reset'] ) || ! $account;
        $auto = isset( $data['x_auto'] ) && ! $reset;
        if ( $account && ! preg_match( '/^[a-zA-Z0-9_]{1,15}$/D', $account ) ) return $fail( 'X 账号请填写用户名，例如 @username。' );
        if ( $token && ! preg_match( '/^[!-~]{1,2048}$/D', $token ) ) return $fail( '请仅填写 Bearer Token，不要包含空格或换行。' );
        if ( ! $account && ! isset( $data['x_reset'] ) && ( $token || isset( $data['x_auto'] ) || in_array( 'prism_x_card', $layout['sources'], true ) ) ) return $fail( '使用 X 动态需要填写公开账号。' );
        if ( $sync && $reset ) return $fail( '请先填写 X 账号。' );
        if ( ( $auto || $sync ) && ! ( $token || prism_x_token() ) ) return $fail( '同步需要 X API 的 Bearer Token。' );
        if ( ( $reset ? '' : $account ) !== get_option( 'prism_x_account', '' ) ) prism_x_clear();
        update_option( 'prism_x_account', $reset ? '' : $account, false );
        if ( $reset ) delete_option( 'prism_x_token' );
        elseif ( $token && ! defined( 'PRISM_X_BEARER_TOKEN' ) ) update_option( 'prism_x_token', $token, false );
        update_option( 'prism_x_auto', $auto, false );
        if ( $reset ) $layout['sources'] = array_values( array_diff( $layout['sources'], [ 'prism_x_card' ] ) ) ?: [ 'post', 'prism_note' ];
        prism_x_schedule();
        if ( $sync && ! prism_x_sync() ) $result = 'sync-error';
    }
    set_theme_mod( 'prism_layouts', $layout );
    wp_safe_redirect( prism_settings_url( 'layouts', [ 'result' => $result ] ) );
    exit;
}

function prism_layout_page() {
    $layout = prism_layouts();
    $account = get_option( 'prism_x_account', '' );
    $status = get_option( 'prism_x_status' );
    $result = $_GET['result'] ?? '';
    settings_errors( 'prism_layouts' );
    if ( 'saved' === $result ) echo '<p role="status">设置已保存。</p>';
    if ( 'sync-error' === $result ) echo '<div class="notice notice-error"><p>布局已保存。X 暂未完成同步，请查看下方状态。</p></div>';
    ?>
    <form method="post" class="prism-options-form">
        <?php wp_nonce_field( 'prism_layouts', 'prism_layout_nonce' ); ?>
        <?php prism_logo_panel( $layout ); ?>
        <section class="prism-panel">
            <div class="prism-panel-head"><h2>首页</h2><a href="<?php echo esc_url( get_post_type_archive_link( 'post' ) . '#articles' ); ?>" target="_blank" rel="noopener">查看首页 ↗</a></div>
            <div class="layout-choices">
                <?php foreach ( prism_home_styles() as $key => $name ) : ?>
                    <label><input type="radio" name="layout[home]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $layout['home'], $key ); ?>><?php echo esc_html( $name ); ?></label>
                <?php endforeach; ?>
            </div>
            <label class="hero-signature">一句话签名
                <input type="text" name="hero_signature" value="<?php echo esc_attr( $layout['hero_signature'] ); ?>"
                       placeholder="留空时隐藏签名和竖线" aria-describedby="hero-signature-help">
            </label>
            <p id="hero-signature-help">显示在首页昵称右侧，建议写一句简短的介绍。</p>
            <label><input type="checkbox" name="show_panels" value="1" <?php checked( $layout['panels'] ); ?>>显示首页顶部的分类图片</label>
            <p>首页直接显示所选布局。文章分类可从导航栏的「更多」打开。</p>
            <h3>瀑布流和社交流的内容来源</h3>
            <div class="layout-choices">
                <?php foreach ( [ 'post' => '文章', 'prism_note' => '说说', 'prism_x_card' => 'X（Twitter）' ] as $key => $label ) : ?>
                    <label><input type="checkbox" name="sources[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $layout['sources'], true ) ); ?>><?php echo esc_html( $label ); ?></label>
                <?php endforeach; ?>
            </div>
            <p>可多选，按发布时间从新到旧排列。仅展示公开内容，列表和卡片仍只展示文章。</p>
        </section>
        <section class="prism-panel">
            <?php $friends_page = prism_friends_page(); ?>
            <div class="prism-panel-head">
                <h2>页脚</h2>
                <?php if ( $friends_page && current_user_can( 'edit_post', $friends_page->ID ) ) : ?>
                    <a href="<?php echo esc_url( get_edit_post_link( $friends_page->ID, 'raw' ) ); ?>">编辑友情链接 ↗</a>
                <?php elseif ( ! $friends_page && current_user_can( 'edit_pages' ) ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>">新建页面 ↗</a>
                <?php endif; ?>
            </div>
            <label class="footer-setting"><input type="checkbox" name="footer_friends_enabled" value="1" <?php checked( $layout['footer_friends_enabled'] ); ?>>在首页页脚显示随机友情链接</label>
            <label class="footer-setting">最多显示 <input class="small-text" type="number" name="footer_friends" min="1" max="12" required value="<?php echo (int) $layout['footer_friends']; ?>"> 个友链</label>
            <p>从友情链接页随机抽取，实际显示数量随可用宽度调整。关闭后保留数量设置，不影响友情链接页和订阅。</p>
            <label class="footer-setting"><input type="checkbox" name="footer_social" value="1" <?php checked( $layout['footer_social'] ); ?>>在全站页脚显示社交图标</label>
            <p>使用「社交图标」中的链接和顺序，首页与内页同步显示。此设置不影响首页昵称旁的图标。</p>
            <label class="footer-setting"><input type="checkbox" name="footer_views" value="1" <?php checked( $layout['footer_views'] ); ?>>统计并显示总浏览量</label>
            <p>从首次启用统计起累计全站浏览量（PV）。每次打开或刷新前台页面计 1 次，同一访客重复访问也计入。总数和每日记录长期保留，关闭后暂停计数，重新开启后继续累计。</p>
            <label class="footer-setting"><input type="checkbox" name="footer_presence" value="1" <?php checked( $layout['footer_presence'] ); ?>>显示在线人数和最近访客地区</label>
            <p>需开启总浏览量统计。使用 5 分钟有效的 Cookie 合并同一浏览器的标签页，向 CNIP 发送访客公网 IP 查询地区。页脚仅显示地区和国旗。</p>
        </section>
        <section class="prism-panel">
            <h2>文章列表样式</h2>
            <div class="layout-pages">
                <?php foreach ( prism_layout_sections() as $key => $name ) : ?>
                    <label><?php echo esc_html( $name ); ?><select name="layout[<?php echo esc_attr( $key ); ?>]">
                        <?php foreach ( prism_list_styles() as $style => $label ) : ?>
                            <option value="<?php echo esc_attr( $style ); ?>" <?php selected( $layout[ $key ], $style ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                <?php endforeach; ?>
            </div>
            <p>年序清单突出日期和标题，图文手记保留摘要与缩略图，影像画廊以封面为主。年份页按月分组。</p>
        </section>
        <?php if ( current_user_can( 'manage_options' ) ) : ?>
        <section class="prism-panel">
            <div class="prism-panel-head"><h2>X 动态同步</h2><span class="prism-count"><?php echo $account && prism_x_token() ? '已配置' : '未配置'; ?></span></div>
            <p>同步一个公开账号最近的最多 10 条原创动态，排除回复和转发。X API 按用量收费，<a href="https://docs.x.com/x-api/getting-started/pricing" target="_blank" rel="noopener">查看计费说明</a>。</p>
            <div class="layout-pages x-fields">
                <label>用户名<input type="text" name="x_account" placeholder="@username" maxlength="16" value="<?php echo esc_attr( $account ); ?>"></label>
                <?php if ( defined( 'PRISM_X_BEARER_TOKEN' ) ) : ?>
                    <span>Bearer Token 由 wp-config.php 管理。</span>
                <?php else : ?>
                    <label>Bearer Token<input type="password" name="x_token" autocomplete="new-password" placeholder="<?php echo prism_x_token() ? '已保存，留空保持不变' : '填写 X 开发者应用令牌'; ?>"></label>
                <?php endif; ?>
            </div>
            <div class="layout-choices">
                <label><input type="checkbox" name="x_auto" value="1" <?php checked( get_option( 'prism_x_auto' ) ); ?>>每小时自动同步</label>
                <?php if ( $account ) : ?><label><input type="checkbox" name="x_reset" value="1">解除绑定并清除本站保存的令牌和动态缓存</label><?php endif; ?>
            </div>
            <p>勾选上方 X 内容来源后，已同步的动态才会展示。更换或清空账号会移除原账号的缓存。</p>
            <?php if ( $status ) : ?><p role="status"><?php echo esc_html( wp_date( 'Y-m-d H:i', $status['time'] ) . ' · ' . $status['text'] ); ?></p><?php endif; ?>
        </section>
        <?php endif; ?>
        <div class="prism-save-bar submit">
            <button type="submit" id="submit" class="button button-primary">保存更改</button>
            <?php if ( current_user_can( 'manage_options' ) ) : ?>
                <button type="submit" id="prism-sync" name="prism_sync" value="1" class="button">保存并同步 X</button>
            <?php endif; ?>
        </div>
    </form>
    <?php
}

function prism_subscriptions_admin() {
    $sources = [];
    foreach ( prism_subscription_pages() as $page ) $sources += prism_subscription_sources( $page );
    $next = wp_next_scheduled( 'prism_sync_feeds' );
    ?>
    <section class="prism-panel">
        <div class="prism-panel-head">
            <h2>友链订阅 · <?php echo count( $sources ); ?> 个来源</h2>
            <form method="post">
                <?php wp_nonce_field( 'prism_refresh_feeds', 'prism_feed_nonce' ); ?>
                <button class="button button-primary" type="submit">立即同步</button>
            </form>
        </div>
        <p>每小时自动分批检查 RSS 和 Atom，每个来源最多缓存 <?php echo PRISM_FEED_CACHE_LIMIT; ?> 篇。读取失败时保留上次成功的内容。订阅页只显示最近 <?php echo PRISM_FEED_WINDOW_DAYS; ?> 天的更新，每个来源最多 <?php echo PRISM_FEED_CARDS_PER_SOURCE; ?> 篇。<?php if ( $next ) echo '下次检查 ' . esc_html( wp_date( 'm-d H:i', $next ) ); ?></p>
        <?php if ( isset( $_GET['queued'] ) ) : ?><p role="status">已安排后台同步，可稍后刷新查看进度。</p><?php endif; ?>
    </section>
    <table class="widefat striped">
        <thead><tr><th>来源</th><th>缓存文章</th><th>最近成功</th><th>状态</th></tr></thead>
        <tbody>
        <?php foreach ( $sources as $id => $source ) :
            $cache = prism_subscription_cache( $id, $source );
            $status = ! empty( $cache['success'] ) ? '已同步' : '等待同步';
            if ( ! empty( $cache['fallback'] ) ) $status = $cache['fallback'];
            if ( ! empty( $cache['error'] ) ) $status = $cache['error'];
            if ( wp_next_scheduled( 'prism_retry_source', [ $id ] ) ) $status .= '，等待重试';
            if ( wp_next_scheduled( 'prism_sync_source', [ $id ] ) ) $status = '排队中';
            ?>
            <tr><td><?php echo esc_html( $source['name'] ); ?></td>
                <td><?php echo count( $cache['items'] ); ?></td>
                <td><?php echo empty( $cache['success'] ) ? '—' : esc_html( wp_date( 'Y-m-d H:i', $cache['success'] ) ); ?></td>
                <td><?php echo esc_html( $status ); ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
}

// Settings.
function prism_load_about_settings() {
    if ( ! isset( $_POST['prism_about_nonce'] ) ) return;
    check_admin_referer( 'prism_about', 'prism_about_nonce' );
    $data = wp_unslash( $_POST );
    $about = [ 'bio' => sanitize_textarea_field( $data['bio'] ?? '' ), 'mbti' => sanitize_text_field( $data['mbti'] ?? '' ) ];
    if ( '' !== $about['mbti'] && ! isset( prism_personalities()[ $about['mbti'] ] ) ) {
        return add_settings_error( 'prism_about', 'invalid', '请选择有效的性格类型。' );
    }
    foreach ( [ 'founded' => '建站日期', 'joined' => '加入博客十年之约的日期' ] as $key => $label ) {
        $value = $data[ $key ] ?? '';
        if ( '' !== $value && ! prism_about_date( $value ) ) {
            return add_settings_error( 'prism_about', 'invalid', $label . '无效，请填写真实日期。' );
        }
        $about[ $key ] = $value;
    }
    set_theme_mod( 'prism_about', $about );
    wp_safe_redirect( prism_settings_url( 'about', [ 'result' => 'saved' ] ) );
    exit;
}

function prism_about_page() {
    $about = prism_about_settings();
    $url = prism_home_pages()['about'] ?? '';
    settings_errors( 'prism_about' );
    if ( 'saved' === ( $_GET['result'] ?? '' ) && ! get_settings_errors( 'prism_about' ) ) echo '<p role="status">设置已保存。</p>';
    ?>
    <form method="post" class="prism-options-form">
        <?php wp_nonce_field( 'prism_about', 'prism_about_nonce' ); ?>
        <section class="prism-panel">
            <div class="prism-panel-head">
                <h2>个人名片</h2>
                <?php if ( $url ) : ?><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener">查看关于页 ↗</a><?php endif; ?>
            </div>
            <p>用于选择了「关于」模板的页面。头像优先使用页面特色图片，社交链接沿用「社交图标」设置。页面正文单独显示在下方。</p>
            <label>个人简介<textarea name="bio" rows="3" placeholder="写几句自我介绍"><?php echo esc_textarea( $about['bio'] ); ?></textarea></label>
            <p>留空时依次使用首页签名、作者的个人说明或站点副标题。</p>
            <label>性格类型（MBTI）
                <select name="mbti">
                    <option value="">不显示</option>
                    <?php foreach ( prism_personalities() as $code => $name ) : ?>
                        <option value="<?php echo esc_attr( $code ); ?>" <?php selected( $about['mbti'], $code ); ?>><?php echo esc_html( "$code · $name" ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </section>
        <section class="prism-panel">
            <h2>博客历程</h2>
            <div class="about-dates">
                <label>建站日期<input type="date" name="founded" value="<?php echo esc_attr( $about['founded'] ); ?>"></label>
                <label>加入「博客十年之约」的日期<input type="date" name="joined" value="<?php echo esc_attr( $about['joined'] ); ?>"></label>
            </div>
            <p>建站日期用于计算运行天数。十年进度从加入当天开始，按站点时区每天更新。任一日期留空即可隐藏对应卡片。</p>
        </section>
        <div class="prism-save-bar submit"><button type="submit" id="submit" class="button button-primary">保存更改</button></div>
    </form>
    <?php
}

function prism_can_edit_footer_code() {
    return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
}

function prism_load_footer_settings() {
    if ( ! isset( $_POST['prism_footer_nonce'] ) || ! prism_can_edit_footer_code() ) return;
    check_admin_referer( 'prism_footer', 'prism_footer_nonce' );
    if ( ! is_string( $_POST['prism_footer_code'] ?? null ) ) {
        add_settings_error( 'prism_footer', 'invalid', '请检查统计代码后重新保存。' );
        return;
    }
    $code = trim( wp_unslash( $_POST['prism_footer_code'] ) );
    if ( $code !== get_option( 'prism_footer_code', '' ) && ! update_option( 'prism_footer_code', $code ) ) {
        add_settings_error( 'prism_footer', 'failed', '统计代码未保存，请重试。' );
        return;
    }
    wp_safe_redirect( prism_settings_url( 'footer', [ 'result' => 'saved' ] ) );
    exit;
}

function prism_footer_settings_page() {
    if ( ! prism_can_edit_footer_code() ) return;
    settings_errors( 'prism_footer' );
    if ( 'saved' === ( $_GET['result'] ?? '' ) && empty( $_POST ) ) echo '<p role="status">设置已保存。</p>';
    ?>
    <form method="post" class="prism-options-form" action="<?php echo esc_url( prism_settings_url( 'footer' ) ); ?>">
        <?php wp_nonce_field( 'prism_footer', 'prism_footer_nonce' ); ?>
        <section class="prism-panel">
            <h2><label for="prism-footer-code">统计代码</label></h2>
            <p id="prism-footer-help">粘贴统计服务提供的完整代码，包含 <code>&lt;script&gt;</code> 标签。保存后在全站前台页脚生效，清空并保存即可停用。</p>
            <p><textarea id="prism-footer-code" name="prism_footer_code" class="large-text code" rows="8" dir="ltr" spellcheck="false" autocapitalize="off" aria-describedby="prism-footer-help prism-footer-trust"><?php echo esc_textarea( get_option( 'prism_footer_code', '' ) ); ?></textarea></p>
            <p id="prism-footer-trust" class="description">脚本会在访客的浏览器中运行，请只粘贴来自可信来源的代码。</p>
        </section>
        <div class="prism-save-bar submit"><button type="submit" id="submit" class="button button-primary">保存更改</button></div>
    </form>
    <?php
}

function prism_settings_tabs() {
    $tabs = [
        'icons' => '全站图标',
        'social' => '社交图标',
        'layouts' => '内容布局',
        'login' => '登录页面',
        'about' => '关于页',
        'webp' => '图片压缩',
    ];
    if ( prism_can_edit_footer_code() ) $tabs['footer'] = '设置页脚';
    if ( current_user_can( 'manage_options' ) ) $tabs['feeds'] = '友链订阅';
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
    // Keep self-service separate from the theme settings handlers.
    if ( ! current_user_can( 'edit_theme_options' ) ) {
        if ( ! prism_passkeys_available() || ! current_user_can( 'edit_user', get_current_user_id() ) ) return;
        $screen = add_menu_page( '我的通行密钥', '主题设置', 'read', 'prism-settings', static function () {
            echo '<div class="wrap prism-settings"><h1>Prism 主题设置</h1><hr class="wp-header-end">';
            prism_my_passkeys_panel();
            echo '</div>';
        }, 'dashicons-admin-appearance', 61 );
        add_action( "load-$screen", 'prism_admin_assets', 10, 0 );
        return;
    }
    $screen = add_menu_page( 'Prism 主题设置', '主题设置', 'edit_theme_options', 'prism-settings', 'prism_settings_page', 'dashicons-admin-appearance', 61 );
    add_action( "load-$screen", 'prism_settings_load' );
    // Preserve bookmarks without registering additional Appearance submenu items.
    $legacy = [ 'prism-social' => 'social' ];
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
    prism_admin_assets();
    switch ( $tab ) {
        case 'feeds':
            if ( isset( $_POST['prism_feed_nonce'] ) && current_user_can( 'manage_options' ) ) {
                check_admin_referer( 'prism_refresh_feeds', 'prism_feed_nonce' );
                prism_subscription_queue();
                wp_safe_redirect( prism_settings_url( 'feeds', [ 'queued' => 1 ] ) );
                exit;
            }
            break;
        case 'login': prism_login_settings_load(); break;
        case 'layouts':
            prism_load_layout_settings();
            if ( current_user_can( 'upload_files' ) ) wp_enqueue_media();

            break;
        case 'footer': prism_load_footer_settings(); break;
        case 'about': prism_load_about_settings(); break;
        case 'updates': prism_update_settings_load(); break;
        case 'social': prism_load_social_settings(); break;
        case 'webp': prism_enqueue_bulk_webp(); break;
        default: prism_enqueue_icon_picker( true );
    }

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
        elseif ( 'login' === $tab ) prism_login_settings_page();
        elseif ( 'layouts' === $tab ) prism_layout_page();
        elseif ( 'footer' === $tab ) prism_footer_settings_page();
        elseif ( 'about' === $tab ) prism_about_page();
        elseif ( 'feeds' === $tab ) prism_subscriptions_admin();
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
