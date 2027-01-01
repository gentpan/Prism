<?php
defined( 'ABSPATH' ) || exit;

function prism_logo_avatar( $id ) {
    $user = $id ? get_userdata( $id ) : false;
    if ( ! $user || ! in_array( 'administrator', $user->roles, true ) ) return '';
    return get_avatar_url( $user, [ 'size' => 128, 'default' => 'mp' ] ) ?: '';
}

function prism_logo_src() {
    $layout = prism_layouts();
    if ( 'avatar' === $layout['logo_mode'] ) return prism_logo_avatar( $layout['logo_user'] );
    if ( 'image' !== $layout['logo_mode'] ) return '';
    $image = $layout['logo_image'];
    if ( str_starts_with( $image, 'media:' ) ) {
        return wp_get_attachment_image_url( (int) substr( $image, 6 ), 'medium' ) ?: '';
    }
    return esc_url_raw( $image, [ 'http', 'https' ] );
}

function prism_default_logo() {
    ?>
    <svg viewBox="0 0 40 32" width="40" height="32" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" aria-hidden="true">
        <path d="M3 11Q10 4 20 9T37 6M3 19Q10 12 20 17T37 14M3 27Q10 20 20 25T37 22"/>
    </svg>
    <?php
}

if ( ! is_admin() ) return;

function prism_logo_fields( $data ) {
    $current = prism_layouts();
    $logo = array_intersect_key( $current, array_flip( [ 'logo_mode', 'logo_image', 'logo_user' ] ) );
    if ( ! isset( $data['logo_mode'] ) ) return $logo;
    $mode = $data['logo_mode'];
    if ( ! in_array( $mode, [ 'default', 'image', 'avatar' ], true ) ) return new WP_Error( 'mode', '请选择站点 Logo 的来源。' );
    $logo['logo_mode'] = $mode;
    if ( 'avatar' === $mode ) {
        $id = absint( $data['logo_user'] ?? 0 );
        if ( ! prism_logo_avatar( $id ) ) return new WP_Error( 'avatar', '请选择有效的管理员账号。' );
        $logo['logo_user'] = $id;
    }
    if ( 'image' === $mode ) {
        $id = absint( $data['logo_id'] ?? 0 );
        $url = is_string( $data['logo_url'] ?? null ) ? trim( $data['logo_url'] ) : '';
        if ( $id && wp_attachment_is_image( $id ) && current_user_can( 'read_post', $id ) && wp_get_attachment_url( $id ) === $url ) {
            $logo['logo_image'] = 'media:' . $id;
        } elseif ( preg_match( '~^https?://~i', $url ) && wp_parse_url( $url, PHP_URL_HOST ) && ! wp_parse_url( $url, PHP_URL_USER ) ) {
            $logo['logo_image'] = esc_url_raw( $url, [ 'http', 'https' ] );
        } else {
            return new WP_Error( 'image', '请选择 Logo 图片，或填写完整的 HTTP / HTTPS 图片网址。' );
        }
    }
    return $logo;
}

function prism_logo_panel( $layout ) {
    $image = $layout['logo_image'];
    $id = str_starts_with( $image, 'media:' ) ? (int) substr( $image, 6 ) : 0;
    $url = $id ? wp_get_attachment_url( $id ) : $image;
    $users = get_users( [ 'role' => 'administrator', 'orderby' => 'display_name' ] );
    ?>
    <section class="prism-panel" id="prism-logo">
        <h2>站点 Logo</h2>
        <div class="logo-config">
            <div class="logo-preview">
                <?php prism_default_logo(); ?>
                <img width="64" height="64" alt="Logo 预览" referrerpolicy="no-referrer" hidden>
            </div>
            <div>
                <div class="layout-choices">
                    <?php foreach ( [ 'default' => '默认标志', 'image' => '上传或填写网址', 'avatar' => '管理员头像' ] as $mode => $label ) : ?>
                        <label><input type="radio" name="logo_mode" value="<?php echo $mode; ?>" <?php checked( $layout['logo_mode'], $mode ); ?>><?php echo $label; ?></label>
                    <?php endforeach; ?>
                </div>
                <div class="logo-source" data-source="image">
                    <input type="hidden" name="logo_id" value="<?php echo $id; ?>">
                    <input type="url" name="logo_url" pattern="https?://.+" aria-label="Logo 图片网址" placeholder="粘贴图片网址，或从媒体库选择" value="<?php echo esc_attr( $url ); ?>">
                    <?php if ( current_user_can( 'upload_files' ) ) : ?>
                        <button type="button" class="button" data-logo-picker>上传或选择图片</button>
                    <?php endif; ?>
                </div>
                <div class="logo-source" data-source="avatar">
                    <label>管理员<select name="logo_user">
                        <?php foreach ( $users as $user ) : ?>
                            <option value="<?php echo (int) $user->ID; ?>" data-avatar="<?php echo esc_url( prism_logo_avatar( $user->ID ) ); ?>" <?php selected( $layout['logo_user'], $user->ID ); ?>><?php echo esc_html( $user->display_name ); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                </div>
                <p role="status" hidden>无法预览图片，请检查图片来源。</p>
            </div>
        </div>
        <p>显示在导航栏的站点名称旁，建议使用 256 × 256 像素的正方形图片。新上传的 JPG 和静态 PNG 自动转为 WebP，填写网址时保留原图。管理员头像跟随所选账号。</p>
    </section>
    <?php
}
