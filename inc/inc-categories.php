<?php
defined( 'ABSPATH' ) || exit;

// Read earlier themes' values only until this category has its own Prism setting.
// Explicitly clearing an inherited value must not make it reappear on the next edit.
function prism_category_value( $term_id, $key, $legacy ) {
    if ( ! $term_id ) return '';
    if ( metadata_exists( 'term', $term_id, $key ) ) {
        return get_term_meta( $term_id, $key, true );
    }
    foreach ( $legacy as $name ) {
        $value = get_term_meta( $term_id, $name, true );
        if ( is_string( $value ) && '' !== $value ) return $value;
    }
    return '';
}

function prism_category_image( $term_id, $key, $size ) {
    $legacy = 'prism_banner' === $key ? [ 'feng_category_cover', 'category_thumbnail' ] : [ 'feng_category_badge' ];
    $value = prism_category_value( $term_id, $key, $legacy );
    if ( is_numeric( $value ) && (int) $value > 0 ) {
        return [ (int) $value, wp_get_attachment_image_url( (int) $value, $size ) ?: '' ];
    }
    if ( is_string( $value ) && preg_match( '~^https?://~i', $value ) ) {
        return [ 0, esc_url_raw( $value, [ 'http', 'https' ] ) ];
    }
    return [ 0, '' ];
}

function prism_category_banner( $term ) {
    [ , $url ] = prism_category_image( $term->term_id, 'prism_banner', 'full' );
    if ( $url ) return $url;
    $defaults = [ '随笔' => 'journal', '摄影' => 'photo', '设计' => 'design' ];
    $file = $defaults[ $term->name ] ?? [ 'journal', 'photo', 'design' ][ $term->term_id % 3 ];
    return get_theme_file_uri( 'assets/images/' . $file . '.webp' );
}

function prism_category_icon_code( $value ) {
    if ( ! is_string( $value ) ) return '';
    $value = trim( $value );
    if ( str_starts_with( $value, 'xf-' ) && isset( prism_icon_names()[ substr( $value, 3 ) ] ) ) {
        return $value;
    }
    return prism_static_svg( $value );
}

function prism_category_icon_value( $term_id ) {
    return prism_category_icon_code( prism_category_value( $term_id, 'prism_category_icon', [ 'p1_icon_svg', 'feng_category_icon' ] ) );
}

function prism_category_icon( $term_id ) {
    $icon = prism_category_icon_value( $term_id );
    if ( str_starts_with( $icon, 'xf-' ) ) {
        $uri = prism_icon_uri( substr( $icon, 3 ), false, 'line' );
        return '<span class="prism-category-icon is-preset" aria-hidden="true" style="--category-icon:url(&quot;' . esc_url( $uri ) . '&quot;)"></span>';
    }
    if ( ! $icon ) {
        [ , $url ] = prism_category_image( $term_id, 'prism_category_badge', 'thumbnail' );
        if ( ! $url ) return '';
        $icon = '<img src="' . esc_url( $url ) . '" alt="" decoding="async">';
    }
    return '<span class="prism-category-icon" aria-hidden="true">' . $icon . '</span>';
}

function prism_category_media_field( $term_id, $key, $label, $description ) {
    $banner = 'prism_banner' === $key;
    [ $id, $preview ] = prism_category_image( $term_id, $key, $banner ? 'medium' : 'thumbnail' );
    $address = $id ? wp_get_attachment_image_url( $id, 'full' ) : $preview;
    $url_id = $banner ? 'prism-banner-url' : 'prism-badge-url';
    $details = [];
    if ( $id && $preview ) {
        $meta = wp_get_attachment_metadata( $id );
        $format = get_post_mime_type( $id );
        $details[] = 'image/webp' === $format ? 'WebP' : strtoupper( substr( $format, 6 ) );
        if ( isset( $meta['width'], $meta['height'] ) ) $details[] = $meta['width'] . ' × ' . $meta['height'];
        if ( ! empty( $meta['filesize'] ) ) $details[] = size_format( $meta['filesize'] );
    }
    ?>
    <div class="prism-category-media <?php echo $banner ? 'prism-banner-field' : 'prism-badge-field'; ?>">
        <input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $id ); ?>">
        <img alt="" referrerpolicy="no-referrer" <?php if ( $preview ) echo 'src="' . esc_url( $preview ) . '"'; else echo 'hidden'; ?>>
        <input type="url" id="<?php echo esc_attr( $url_id ); ?>" name="<?php echo esc_attr( $key ); ?>_url" value="<?php echo esc_attr( $address ); ?>" placeholder="粘贴图片网址，或从媒体库选择" pattern="[Hh][Tt][Tt][Pp][Ss]?://.+" title="请输入 HTTP 或 HTTPS 图片网址">
        <p class="description" data-image-status role="status" <?php if ( ! $details ) echo 'hidden'; ?>><?php echo esc_html( implode( ' · ', $details ) ); ?></p>
        <div class="prism-category-actions">
            <button type="button" class="button" data-choose><?php echo esc_html( $label ); ?></button>
            <button type="button" class="button" data-remove <?php disabled( ! $id && ! $address ); ?>><?php echo $banner ? '恢复默认' : '移除徽章'; ?></button>
        </div>
        <p class="description"><?php echo esc_html( $description ); ?></p>
    </div>
    <?php
}

function prism_category_fields( $term = null ) {
    $editing = $term instanceof WP_Term;
    $id = $editing ? $term->term_id : 0;
    $open = $editing ? '<tr class="form-field"><th scope="row">' : '<div class="form-field">';
    $middle = $editing ? '</th><td>' : '';
    $close = $editing ? '</td></tr>' : '</div>';
    echo $open . '<label for="prism-category-icon">分类图标</label>' . $middle;
    wp_nonce_field( 'prism_save_category', 'prism_category_nonce', false );
    ?>
    <div id="prism-category-field">
        <div class="prism-category-actions">
            <img alt="" width="28" height="28" hidden>
            <button type="button" class="button" data-library>从图标库选择</button>
            <button type="button" class="button" data-clear disabled>清除图标</button>
        </div>
        <textarea id="prism-category-icon" class="large-text code" spellcheck="false" name="prism_category_icon" rows="3" placeholder="粘贴 SVG 代码或输入 xf-camera" aria-describedby="prism-icon-help"><?php echo esc_textarea( prism_category_icon_value( $id ) ); ?></textarea>
        <p class="description" id="prism-icon-help">可粘贴完整的静态 SVG。建议使用 viewBox 和 currentColor，让图标跟随分类名称变色。</p>
        <p data-error role="alert" hidden>请检查图标代号或 SVG 代码。仅支持静态路径和基础图形。</p>
    </div>
    <?php
    echo $close . $open . '<label for="prism-badge-url">图片徽章</label>' . $middle;
    prism_category_media_field( $id, 'prism_category_badge', '选择图片徽章', '分类图标留空时显示徽章。建议使用透明背景的正方形图片。' );
    echo $close . $open . '<label for="prism-banner-url">分类横幅</label>' . $middle;
    prism_category_media_field( $id, 'prism_banner', '选择横幅图片', '首页分类入口和分类页共用这张图片。建议使用 3:1 的横图，主体尽量靠中间。' );
    echo '<p class="description">' . ( wp_image_editor_supports( [ 'mime_type' => 'image/webp' ] )
        ? '新上传的 JPG 和静态 PNG 会自动压缩为 WebP。直接填写网址或选择已有图片时保留原图。'
        : '当前服务器不支持 WebP 编码，新上传的图片将保留原格式。' ) . '</p>';
    echo $close;
}
add_action( 'category_add_form_fields', 'prism_category_fields' );
add_action( 'category_edit_form_fields', 'prism_category_fields' );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
    if ( in_array( $hook, [ 'edit-tags.php', 'term.php' ], true ) && 'category' === get_current_screen()->taxonomy ) {
        prism_enqueue_category_fields();
    }
} );

function prism_enqueue_category_fields() {
    wp_enqueue_media();
    prism_enqueue_icon_picker( true );
    wp_enqueue_script( 'prism-banner', get_theme_file_uri( 'assets/js/banner.js' ), [ 'media-editor', 'prism-icon-picker' ], filemtime( get_theme_file_path( 'assets/js/banner.js' ) ), true );
    wp_enqueue_style( 'prism-categories', get_theme_file_uri( 'assets/css/categories.css' ), [], filemtime( get_theme_file_path( 'assets/css/categories.css' ) ) );
}

function prism_save_category( $term_id ) {
    $nonce = $_POST['prism_category_nonce'] ?? '';
    if ( ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'prism_save_category' ) || ! current_user_can( 'edit_term', $term_id ) ) {
        return;
    }
    $raw = $_POST['prism_category_icon'] ?? null;
    if ( is_string( $raw ) ) {
        $raw = trim( wp_unslash( $raw ) );
        $icon = prism_category_icon_code( $raw );
        if ( ( '' === $raw || $icon ) && $icon !== prism_category_icon_value( $term_id ) ) {
            update_term_meta( $term_id, 'prism_category_icon', wp_slash( $icon ) );
        }
    }
    foreach ( [ 'prism_banner', 'prism_category_badge' ] as $key ) {
        $value = $_POST[ $key ] ?? null;
        if ( ! is_string( $value ) || ! preg_match( '/^\d+$/D', $value ) ) continue;
        $id = (int) $value;
        [ $previous, $url ] = prism_category_image( $term_id, $key, 'full' );
        $address = $_POST[ $key . '_url' ] ?? null;
        if ( is_string( $address ) ) {
            $address = trim( wp_unslash( $address ) );
            // Editing the URL wins over a stale media ID, even before scripts load.
            if ( '' === $address ) {
                $id = 0;
            } elseif ( ! $id || $address !== wp_get_attachment_image_url( $id, 'full' ) ) {
                if ( ! preg_match( '~^https?://~i', $address ) || ! wp_parse_url( $address, PHP_URL_HOST ) ) continue;
                $address = esc_url_raw( $address, [ 'http', 'https' ] );
                if ( $address && $address !== $url ) update_term_meta( $term_id, $key, wp_slash( $address ) );
                continue;
            }
        }
        if ( $id === $previous && ( $id || ! $url ) ) continue;
        if ( ! $id || ( wp_attachment_is_image( $id ) && current_user_can( 'read_post', $id ) ) ) {
            update_term_meta( $term_id, $key, $id );
        }
    }
}
add_action( 'created_category', 'prism_save_category' );
add_action( 'edited_category', 'prism_save_category' );

add_filter( 'manage_edit-category_columns', function ( $columns ) {
    $columns['prism_art'] = '图标与横幅';
    return $columns;
} );
add_filter( 'manage_category_custom_column', function ( $content, $column, $term_id ) {
    if ( 'prism_art' !== $column ) return $content;
    [ , $url ] = prism_category_image( $term_id, 'prism_banner', 'medium' );
    $cover = $url ? '<img class="prism-category-thumb" alt="" src="' . esc_url( $url ) . '" loading="lazy">' : '';
    return '<div class="prism-category-art">' . ( prism_category_icon( $term_id ) . $cover ?: '—' ) . '</div>';
}, 10, 3 );

function prism_category_upload( $upload, $context ) {
    if ( 'upload' !== $context || empty( $_POST['prism_category_image'] ) ) return $upload;
    $field = $_POST['prism_category_image'] ?? '';
    $nonce = $_POST['prism_category_nonce'] ?? '';
    $limits = [ 'prism_banner' => 2048, 'prism_category_badge' => 512 ];
    if ( ! is_string( $field ) || ! isset( $limits[ $field ] )
        || ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'prism_save_category' )
        || ! current_user_can( get_taxonomy( 'category' )->cap->edit_terms ) ) {
        return $upload;
    }
    return prism_upload_webp( $upload, $limits[ $field ] );
}
add_filter( 'wp_handle_upload', 'prism_category_upload', 10, 2 );
