<?php
defined( 'ABSPATH' ) || exit;

// Accept only static SVG geometry. No links, inline CSS, scripts or external paint servers.
function prism_static_svg( $svg ) {
    if ( strlen( $svg ) > 24000 || ! preg_match( '/\A<svg\s[^>]*>.*<\/svg>\z/is', $svg )
        || preg_match( '/[&\\\\]|url\s*\(|\son\w+\s*=|<(?:script|foreignObject|image|use|animate|style)\b/i', $svg ) ) {
        return '';
    }
    $paint = array_fill_keys( [ 'fill', 'fill-rule', 'fill-opacity', 'stroke', 'stroke-width', 'stroke-linejoin', 'stroke-linecap', 'stroke-opacity', 'opacity', 'transform' ], true );
    $tags = [
        'svg' => [ 'xmlns', 'viewbox', 'width', 'height' ], 'g' => [],
        'path' => [ 'd', 'clip-rule' ], 'circle' => [ 'cx', 'cy', 'r' ],
        'ellipse' => [ 'cx', 'cy', 'rx', 'ry' ], 'line' => [ 'x1', 'y1', 'x2', 'y2' ],
        'rect' => [ 'x', 'y', 'width', 'height', 'rx', 'ry' ],
        'polygon' => [ 'points' ], 'polyline' => [ 'points' ],
    ];
    foreach ( $tags as $name => $attributes ) {
        $tags[ $name ] = $paint + array_fill_keys( $attributes, true );
    }
    // KSES lowercases attributes. Standalone XML previews need the original casing.
    $svg = str_replace( ' viewbox=', ' viewBox=', wp_kses( $svg, $tags ) );
    return preg_match( '/<(path|circle|ellipse|line|rect|polygon|polyline)\b/i', $svg ) ? $svg : '';
}

// Public codes are independent of menu labels, language and URL slugs.
function prism_icon_names() {
    static $names;
    if ( ! isset( $names ) ) {
        $names = wp_json_file_decode( get_theme_file_path( 'assets/icons/catalog.json' ), [ 'associative' => true ] ) ?: [];
    }
    return $names;
}

function prism_icon_groups() {
    static $groups;
    if ( ! isset( $groups ) ) {
        $groups = wp_json_file_decode( get_theme_file_path( 'assets/icons/groups.json' ), [ 'associative' => true ] ) ?: [];
    }
    return $groups;
}

function prism_icon_style_options() {
    return [
        'auto'  => '自动（当前页实心）',
        'line'  => '线性',
        'solid' => '实心',
        'glass' => '液态玻璃',
    ];
}

function prism_sanitize_icon_style( $style ) {
    return is_string( $style ) && isset( prism_icon_style_options()[ $style ] ) ? $style : 'auto';
}

// Resolve before output so only the chosen artwork loads, even without JS.
function prism_icon_uri( $name, $current = false, $style = null ) {
    $style = prism_sanitize_icon_style( $style ?? get_theme_mod( 'prism_icon_style', 'auto' ) );
    if ( 'auto' === $style ) {
        $style = $current ? 'solid' : 'line';
    }
    $folder = 'glass' === $style ? '' : $style . '/';
    return get_theme_file_uri( 'assets/icons/' . $folder . $name . '.svg' );
}

function prism_icon( $name, $size = 24, $current = false, $style = null ) {
    if ( ! is_string( $name ) || ! isset( prism_icon_names()[ $name ] ) ) {
        return '';
    }
    $size = max( 12, min( 512, (int) $size ) );
    return sprintf(
        '<img class="prism-icon" src="%s" width="%d" height="%d" alt="" aria-hidden="true" draggable="false">',
        esc_url( prism_icon_uri( $name, $current, $style ) ), $size, $size
    );
}

add_shortcode( 'prism_icon', function ( $atts ) {
    $args = shortcode_atts( [ 'name' => '', 'size' => 24 ], $atts );
    return prism_icon( $args['name'], $args['size'] );
} );

// The editor and the public menu share the same automatic matches.
function prism_icon_matches() {
    static $matches;
    if ( isset( $matches ) ) {
        return $matches;
    }
    $matches = [
        '说说' => 'chat', '存档' => 'archive', '友链' => 'links', '好物' => 'gift', '订阅' => 'rss', '访客来源' => 'map',
        '统计' => 'dashboard', '站点统计' => 'dashboard', '数据统计' => 'dashboard', 'stats' => 'dashboard',
        '主页' => 'home', '博客' => 'posts', 'archives' => 'archive', '文章归档' => 'archive',
        '器材' => 'camera', 'photo' => 'camera', 'photos' => 'gallery', '图集' => 'gallery',
        '友情链接' => 'links', '留言板' => 'comment', '评论' => 'comment', '联系' => 'mail',
        '关于我' => 'about', '关于本站' => 'about', '笔记' => 'notes', '搜索' => 'search',
    ];
    foreach ( prism_icon_names() as $name => $label ) {
        $matches[ strtolower( $label ) ] ??= $name;
        $matches[ $name ] ??= $name;
    }
    return $matches;
}

// Empty values inherit the group defaults. An explicit transparent background overrides a solid one.
function prism_icon_appearance( $values, $menu = false ) {
    $values = (array) $values;
    $result = [];
    $styles = prism_icon_style_options();
    if ( ! $menu ) unset( $styles['auto'] );
    if ( is_string( $values['style'] ?? null ) && isset( $styles[ $values['style'] ] ) ) {
        $result['style'] = $values['style'];
    }
    if ( is_numeric( $values['size'] ?? '' ) ) {
        $result['size'] = max( 12, min( 64, (int) $values['size'] ) );
    }
    foreach ( [ 'color', 'background' ] as $key ) {
        $value = $values[ $key ] ?? '';
        if ( 'background' === $key && in_array( $value, [ 'transparent', '透明' ], true ) ) {
            $result[ $key ] = 'transparent';
        } elseif ( is_string( $value ) && sanitize_hex_color( $value ) ) {
            $result[ $key ] = $value;
        }
    }
    return $result;
}

function prism_icon_controls( $values, $item = false, $menu = false, $id = 0, $site = false ) {
    $prefix = $item ? 'prism_social' : 'prism_social_defaults';
    if ( $menu ) $prefix = $item ? 'prism_menu_item[' . (int) $id . ']' : 'prism_menu_defaults';
    $field = static fn( $key ) => $prefix . '[' . $key . ']' . ( $item && ! $menu ? '[]' : '' );
    $inherit = $menu ? '跟随菜单' : '跟随页脚';
    $style = $values['style'] ?? '';
    $styles = prism_icon_style_options();
    if ( ! $menu ) unset( $styles['auto'] );
    ?>
    <div class="prism-social-settings">
        <?php if ( $item || $menu ) : ?>
            <label>图标样式<select name="<?php echo esc_attr( $field( 'style' ) ); ?>" data-look="style">
                <?php if ( $item ) : ?><option value=""><?php echo esc_html( $inherit ); ?></option><?php endif; ?>
                <?php foreach ( $styles as $key => $label ) : ?>
                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $style, $key ); ?>><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
            </select></label>
        <?php else : ?>
            <fieldset><legend>图标样式</legend><div class="prism-social-styles">
                <?php foreach ( $styles as $key => $label ) : ?>
                    <label><input type="radio" name="prism_social_defaults[style]" value="<?php echo esc_attr( $key ); ?>" data-look="style" <?php checked( $style, $key ); ?>>
                        <span><?php echo prism_icon( 'github', 24, false, $key ); ?><?php echo esc_html( $label ); ?></span>
                    </label>
                <?php endforeach; ?>
            </div></fieldset>
        <?php endif; ?>
        <?php if ( ! $site ) : ?>
        <label>大小<span class="prism-social-size"><input type="number" min="12" max="64" step="1" data-look="size" name="<?php echo esc_attr( $field( 'size' ) ); ?>" value="<?php echo esc_attr( $values['size'] ?? '' ); ?>" placeholder="默认" <?php if ( ! $item ) echo 'required'; ?>>px</span></label>
        <?php endif; ?>
        <?php foreach ( [ 'color' => '图标颜色', 'background' => '背景色' ] as $key => $label ) :
            $bg = 'background' === $key;
            $value = $values[ $key ] ?? '';
            $transparent = 'transparent' === $value;
            ?>
            <div class="prism-social-color">
                <span><?php echo esc_html( $label ); ?></span>
                <div>
                    <input type="color" class="hide-if-no-js" aria-label="选择<?php echo esc_attr( $label ); ?>" value="<?php echo esc_attr( $transparent || ! $value ? '#ffffff' : $value ); ?>">
                    <input type="text" aria-label="<?php echo esc_attr( $label ); ?>" name="<?php echo esc_attr( $field( $key ) ); ?>" data-look="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $transparent ? '透明' : $value ); ?>" placeholder="<?php echo esc_attr( $inherit ); ?>" pattern="#[a-fA-F0-9]{3}([a-fA-F0-9]{3})?<?php if ( $bg ) echo '|透明'; ?>" title="输入十六进制色值，如 #202020<?php if ( $bg ) echo '，或填写透明'; ?>" <?php if ( ! $item ) echo 'required'; ?>>
                    <?php if ( $bg ) : ?><button type="button" class="button prism-small-action hide-if-no-js" data-transparent>设为透明</button><?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if ( $item ) : ?><button type="button" class="button prism-small-action hide-if-no-js" data-inherit>恢复<?php echo esc_html( $inherit ); ?></button><?php endif; ?>
    </div>
    <?php
}

function prism_menu_defaults( $menu_id ) {
    $saved = $menu_id ? get_term_meta( $menu_id, '_prism_icon_appearance', true ) : [];
    return prism_icon_appearance( $saved, true ) + prism_icon_appearance( [
        'style' => get_theme_mod( 'prism_icon_style' ),
        'color' => get_theme_mod( 'prism_icon_color' ),
        'background' => get_theme_mod( 'prism_icon_background' ),
    ], true ) + [ 'style' => 'auto', 'size' => 24, 'color' => '#202020', 'background' => 'transparent' ];
}

function prism_menu_controls() {
    global $nav_menu_selected_id;
    ?>
    <template id="prism-menu-controls">
        <section id="prism-menu-defaults">
            <h3>菜单图标外观</h3>
            <?php wp_nonce_field( 'prism_menu_appearance', 'prism_menu_nonce', false ); ?>
            <?php prism_icon_controls( prism_menu_defaults( (int) $nav_menu_selected_id ), false, true ); ?>
            <div class="prism-social-preview">
                <strong>图标预览</strong><div id="prism-menu-samples"></div>
            </div>
            <p class="description">展开下方菜单项，在「导航图标」中选择图标，点击「保存菜单」生效。</p>
        </section>
    </template>
    <?php
}

function prism_menu_can_save() {
    return isset( $_POST['prism_menu_nonce'] ) && current_user_can( 'edit_theme_options' )
        && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['prism_menu_nonce'] ) ), 'prism_menu_appearance' );
}

add_action( 'wp_update_nav_menu', function ( $menu_id ) {
    if ( isset( $_POST['prism_menu_defaults'] ) && prism_menu_can_save() && $menu_id === (int) ( $_POST['menu'] ?? 0 ) ) {
        update_term_meta( $menu_id, '_prism_icon_appearance', prism_icon_appearance( wp_unslash( $_POST['prism_menu_defaults'] ), true ) );
    }
} );

add_action( 'wp_update_nav_menu_item', function ( $menu_id, $item_id ) {
    if ( ! isset( $_POST['prism_menu_item'][ $item_id ] ) || ! prism_menu_can_save() ) {
        return;
    }
    prism_save_menu_item_look( $item_id, wp_unslash( $_POST['prism_menu_item'][ $item_id ] ) );
}, 10, 2 );

function prism_save_menu_item_look( $item_id, $values ) {
    $look = prism_icon_appearance( $values, true );
    if ( $look ) {
        update_post_meta( $item_id, '_prism_icon_appearance', $look );
    } else {
        delete_post_meta( $item_id, '_prism_icon_appearance' );
    }
}

function prism_navigation_icon( $title, $classes = [], $current = false, $item_id = 0 ) {
    $name = '';
    foreach ( $classes as $class ) {
        if ( str_starts_with( $class, 'xf-' ) && isset( prism_icon_names()[ substr( $class, 3 ) ] ) ) {
            $name = substr( $class, 3 );
            break;
        }
    }
    if ( ! $name ) {
        $label = strtolower( trim( wp_strip_all_tags( $title ) ) );
        $name = prism_icon_matches()[ $label ] ?? 'posts';
    }
    $item = $item_id ? get_post_meta( $item_id, '_prism_icon_appearance', true ) : [];
    $look = prism_icon_appearance( $item, true ) + prism_menu_defaults( get_nav_menu_locations()['primary'] ?? 0 );
    $color = $look['color'];
    $bg = 'transparent' === $look['background'] ? '' : $look['background'];
    if ( $bg && '#202020' === $color && prism_icon_is_dark( prism_icon_channels( $bg ) ) ) {
        $color = '#dfdfdf';
    }
    $channels = prism_icon_channels( $color );
    $id = 'xf-menu-' . substr( $color, 1 ) . '-' . substr( $bg, 1 );
    static $registered = [];
    if ( ! isset( $registered[ $id ] ) ) {
        add_action( 'wp_footer', static function () use ( $id, $channels, $bg ) {
            prism_print_icon_filter( $id, $channels, $bg );
        } );
        $registered[ $id ] = true;
    }
    $filter = 'url("#' . $id . '")';
    $night = ! $bg && max( $channels ) < 75 ? 'invert(1) ' . $filter : $filter;
    $icon = new WP_HTML_Tag_Processor( prism_icon( $name, $look['size'], $current, $look['style'] ) );
    if ( ! $icon->next_tag( 'img' ) ) {
        return '';
    }
    $icon->set_attribute( 'style', "--menu-filter:$filter;--menu-night:$night" );
    return $icon->get_updated_html();
}

add_filter( 'nav_menu_item_title', function ( $title, $item, $args ) {
    if ( ( $args->theme_location ?? '' ) !== 'primary' ) {
        return $title;
    }
    return prism_navigation_icon( $title, (array) $item->classes, ! empty( $item->current ), $item->ID ) . $title;
}, 10, 3 );

// The picker writes the native classes field, including for newly added AJAX items.
add_action( 'wp_nav_menu_item_custom_fields', 'prism_menu_item_fields' );

function prism_menu_item_fields( $item_id ) {
    $look = prism_icon_appearance( get_post_meta( $item_id, '_prism_icon_appearance', true ), true );
    ?>
    <div class="description description-wide hide-if-no-js prism-icon-field">
        <div class="prism-icon-summary">
            <strong>导航图标</strong>
            <span aria-live="polite" class="prism-icon-current"></span>
            <button type="button" class="prism-icon-reset button prism-small-action" hidden>恢复自动匹配</button>
        </div>
        <div class="prism-icon-actions">
            <div class="prism-icon-quick" role="group" aria-label="常用图标"></div>
            <button type="button" class="button prism-icon-open" aria-haspopup="dialog">
                <span class="dashicons dashicons-grid-view" aria-hidden="true"></span>图标库
            </button>
        </div>
        <details class="prism-social-override">
            <summary>单独设置外观<span><?php echo $look ? '已自定义' : ''; ?></span></summary>
            <?php prism_icon_controls( $look, true, true, $item_id ); ?>
        </details>
    </div>
    <?php
}

// One shared picker outside the form for menus, social links and categories.
function prism_icon_library_dialog() {
    ?>
    <dialog id="prism-icon-library" aria-labelledby="prism-library-title">
        <header>
            <h2 id="prism-library-title">棱镜图标库</h2>
            <span class="prism-library-target"></span>
            <button type="button" class="prism-library-close" aria-label="关闭图标库"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
        </header>
        <div class="prism-library-body">
            <nav aria-label="图标分类"></nav>
            <div class="prism-library-content">
                <div class="prism-library-search">
                    <span class="dashicons dashicons-search" aria-hidden="true"></span>
                    <input type="search" aria-label="搜索图标" placeholder="搜索图标名称、分类或代号" autocomplete="off" autofocus>
                    <span role="status"></span>
                </div>
                <div class="prism-library-grid" role="group" aria-label="可选图标"></div>
                <div class="prism-library-empty" hidden>没有找到匹配的图标。<button type="button" class="button">查看全部</button></div>
            </div>
        </div>
        <footer>
            <span class="prism-icon-current"></span>
            <button type="button" class="button prism-icon-reset">恢复自动匹配</button>
        </footer>
    </dialog>
    <?php
}

function prism_enqueue_icon_picker( $standalone = false ) {
    add_action( 'admin_footer', 'prism_icon_library_dialog' );
    if ( ! $standalone ) {
        add_action( 'admin_footer', 'prism_menu_controls' );
    }
    wp_enqueue_script( 'prism-icon-picker', get_theme_file_uri( 'assets/js/icon-picker.js' ), [], filemtime( get_theme_file_path( 'assets/js/icon-picker.js' ) ), true );
    wp_enqueue_style( 'prism-icon-picker', get_theme_file_uri( 'assets/css/icon-picker.css' ), [], filemtime( get_theme_file_path( 'assets/css/icon-picker.css' ) ) );
    wp_enqueue_style( 'prism-icon-appearance', get_theme_file_uri( 'assets/css/icon-appearance.css' ), [ 'prism-icon-picker' ], filemtime( get_theme_file_path( 'assets/css/icon-appearance.css' ) ) );
    $icons = [];
    $groups = [];
    foreach ( prism_icon_groups() as $group => $names ) {
        foreach ( $names as $name ) {
            $groups[ $name ] = $group;
        }
    }
    foreach ( prism_icon_names() as $code => $label ) {
        $art = [
            'line' => prism_icon_uri( $code, false, 'line' ),
            'solid' => prism_icon_uri( $code, false, 'solid' ),
            'glass' => prism_icon_uri( $code, false, 'glass' ),
        ];
        $icons[ 'xf-' . $code ] = [ $label, $art, $groups[ $code ] ?? '其他' ];
    }
    wp_add_inline_script( 'prism-icon-picker', 'const prismMenuIcons = ' . wp_json_encode( [
        'icons' => $icons,
        'matches' => prism_icon_matches(),
    ] ) . ';', 'before' );
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
    if ( 'nav-menus.php' === $hook ) {
        prism_enqueue_icon_picker();
    }
} );

add_action( 'customize_register', function ( $customizer ) {
    $customizer->add_setting( 'prism_icon_style', [
        'default' => 'auto',
        'sanitize_callback' => 'prism_sanitize_icon_style',
    ] );
    $customizer->add_control( 'prism_icon_style', [
        'section' => 'colors',
        'type' => 'select',
        'label' => '棱镜图标样式',
        'choices' => prism_icon_style_options(),
        'description' => '正文和未单独设置的菜单使用此默认值。导航图标在「外观 → 菜单」中设置，页脚图标在「主题设置 → 社交图标」中设置。',
    ] );
    $customizer->add_setting( 'prism_icon_color', [
        'default' => '#202020',
        'sanitize_callback' => 'sanitize_hex_color',
    ] );
    $customizer->add_control( new WP_Customize_Color_Control( $customizer, 'prism_icon_color', [
        'section' => 'colors',
        'label' => '棱镜图标颜色',
        'description' => '用于导航和正文图标。深色模式自动提亮深色图标，液态玻璃样式保留高光。',
    ] ) );
    $customizer->add_setting( 'prism_icon_background', [
        'default' => '',
        'sanitize_callback' => 'sanitize_hex_color',
    ] );
    $customizer->add_control( new WP_Customize_Color_Control( $customizer, 'prism_icon_background', [
        'section' => 'colors',
        'label' => '棱镜图标背景色',
        'description' => '默认透明，清除颜色可恢复。仅影响 xf 图标。使用深色背景时，默认黑灰图标自动提亮。',
    ] ) );
} );

function prism_icon_channels( $color ) {
    $hex = substr( $color, 1 );
    if ( 3 === strlen( $hex ) ) {
        $hex = preg_replace( '/(.)/', '$1$1', $hex );
    }
    return array_map( 'hexdec', str_split( $hex, 2 ) );
}

function prism_icon_is_dark( $channels ) {
    [ $r, $g, $b ] = $channels;
    return ( 299 * $r + 587 * $g + 114 * $b ) < 142000;
}

// Apply the background after tinting so the two colours stay independent.
function prism_icon_filter() {
    $color = sanitize_hex_color( get_theme_mod( 'prism_icon_color', '#202020' ) ) ?: '#202020';
    $background = sanitize_hex_color( get_theme_mod( 'prism_icon_background', '' ) );
    if ( '#202020' === $color && ! $background ) {
        return;
    }
    $channels = prism_icon_channels( $color );
    if ( $background && '#202020' === $color && prism_icon_is_dark( prism_icon_channels( $background ) ) ) {
        $channels = [ 223, 223, 223 ];
    }
    $night = 'url("#xf-icon-color")';
    if ( ! $background ) {
        $night = max( $channels ) < 75 ? 'invert(1) url("#xf-icon-color")' : 'url("#xf-icon-color") brightness(1.25)';
    }
    prism_print_icon_filter( 'xf-icon-color', $channels, $background );
    ?>
    <style>
        img.prism-icon,.prism-icon-field img,#prism-icon-library img{filter:url("#xf-icon-color")}
        :root{--xf-icon-night:<?php echo $night; ?>}
    </style>
    <?php
}
add_action( 'wp_body_open', 'prism_icon_filter' );

function prism_print_icon_filter( $id, $channels, $background = '' ) {
    $dark = prism_icon_is_dark( $channels );
    ?>
    <svg width="0" height="0" aria-hidden="true" focusable="false" style="position:absolute;pointer-events:none">
        <defs><filter id="<?php echo esc_attr( $id ); ?>" color-interpolation-filters="sRGB">
            <feComponentTransfer result="ink">
                <?php foreach ( [ 'R', 'G', 'B' ] as $index => $component ) :
                    $value = $channels[ $index ] / 255;
                    $stops = [ $dark ? 0 : 1 ];
                    for ( $i = 0; $i <= 7; $i++ ) {
                        $stops[] = round( $value + ( ( $dark ? 1 : 0 ) - $value ) * $i / 7, 4 );
                    }
                    printf( '<feFunc%s type="table" tableValues="%s"/>', $component, esc_attr( implode( ' ', $stops ) ) );
                endforeach; ?>
            </feComponentTransfer>
            <?php if ( $background ) : ?>
                <feFlood x="0%" y="0%" width="100%" height="100%" flood-color="<?php echo esc_attr( $background ); ?>" result="paper"/>
                <feMerge><feMergeNode in="paper"/><feMergeNode in="ink"/></feMerge>
            <?php endif; ?>
        </filter></defs>
    </svg>
    <?php
}
