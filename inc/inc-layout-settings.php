<?php
defined( 'ABSPATH' ) || exit;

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
    $limit = filter_var( $data['footer_friends'] ?? 4, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0, 'max_range' => 12 ] ] );
    if ( false === $limit ) return $fail( '页脚友链数量请填写 0 到 12 之间的整数。' );
    $layout['footer_friends'] = $limit;
    $layout['footer_views'] = isset( $data['footer_views'] );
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
            <label class="footer-setting">随机显示 <input class="small-text" type="number" name="footer_friends" min="0" max="12" required value="<?php echo (int) $layout['footer_friends']; ?>"> 个友链</label>
            <p>从使用「友情链接」模板的公开页面中抽取，每个列表项放一个网站链接。数量不足时显示全部，填 0 隐藏友链栏。</p>
            <label class="footer-setting"><input type="checkbox" name="footer_views" value="1" <?php checked( $layout['footer_views'] ); ?>>统计并显示总浏览量</label>
            <p>从启用时开始累计前台页面请求，保留总数和近 400 天的每日浏览量，用于「站点统计」页面。整页缓存直接返回的访问不计入。</p>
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
