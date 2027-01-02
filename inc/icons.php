<?php
defined( 'ABSPATH' ) || exit;

// Icons.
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
        $names = PRISM_PACKED ? json_decode( prism_art( 'catalog' ), true ) :
            ( wp_json_file_decode( get_theme_file_path( 'assets/icons/catalog.json' ), [ 'associative' => true ] ) ?: [] );
    }
    return $names;
}

function prism_icon_groups() {
    static $groups;
    if ( ! isset( $groups ) ) {
        $groups = PRISM_PACKED ? json_decode( prism_art( 'groups' ), true ) :
            ( wp_json_file_decode( get_theme_file_path( 'assets/icons/groups.json' ), [ 'associative' => true ] ) ?: [] );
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
    if ( PRISM_PACKED ) return prism_art_uri( "$style/$name" );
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
        esc_attr( prism_icon_uri( $name, $current, $style ) ), $size, $size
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
        '说说' => 'chat', '存档' => 'archive', '友链' => 'friends', '好物' => 'gift', '订阅' => 'rss', '访客来源' => 'map',
        '统计' => 'dashboard', '站点统计' => 'dashboard', '数据统计' => 'dashboard', 'stats' => 'dashboard',
        '主页' => 'home', '博客' => 'posts', 'archives' => 'archive', '文章归档' => 'archive',
        '器材' => 'camera', 'photo' => 'camera', 'photos' => 'gallery', '图集' => 'gallery',
        '友情链接' => 'friends', '留言板' => 'comment', '评论' => 'comment', '联系' => 'mail',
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
    $inherit = $menu ? '跟随菜单' : '跟随默认';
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

function prism_legacy_icon_defaults( $menu = false ) {
    return prism_icon_appearance( [
        'style' => get_theme_mod( 'prism_icon_style' ),
        'color' => get_theme_mod( 'prism_icon_color' ),
        'background' => get_theme_mod( 'prism_icon_background' ),
    ], $menu );
}

function prism_menu_defaults( $menu_id ) {
    $saved = $menu_id ? get_term_meta( $menu_id, '_prism_icon_appearance', true ) : [];
    return prism_icon_appearance( $saved, true ) + prism_legacy_icon_defaults( true ) + [ 'style' => 'auto', 'size' => 24, 'color' => '#202020', 'background' => 'transparent' ];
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
    if ( 'auto' === $look['style'] && ! $bg && '#202020' === $color ) {
        $icon->set_attribute( 'data-menu-motion', $name );
    }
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
            <button type="button" class="prism-library-close" aria-label="关闭图标库">
                <span aria-hidden="true"></span>
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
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
    // Reuse the small standalone lens bundle without loading the front-end app in wp-admin.
    $lens = 'assets/login.min.js';
    wp_enqueue_script( 'prism-picker-glass', get_parent_theme_file_uri( $lens ), [], filemtime( get_parent_theme_file_path( $lens ) ), true );
    if ( ! $standalone ) {
        add_action( 'admin_footer', 'prism_menu_controls' );
    }
    prism_admin_assets();
    $icons = [];
    $groups = [];
    foreach ( prism_icon_groups() as $group => $names ) {
        foreach ( $names as $name ) {
            $groups[ $name ] = $group;
        }
    }
    foreach ( prism_icon_names() as $code => $label ) {
        $art = PRISM_PACKED ? (object) [] : [
            'line' => prism_icon_uri( $code, false, 'line' ),
            'solid' => prism_icon_uri( $code, false, 'solid' ),
            'glass' => prism_icon_uri( $code, false, 'glass' ),
        ];
        $icons[ 'xf-' . $code ] = [ $label, $art, $groups[ $code ] ?? '其他' ];
    }
    wp_add_inline_script( 'prism-admin', 'const prismMenuIcons = ' . wp_json_encode( [
        'icons' => $icons,
        'nonce' => PRISM_PACKED ? wp_create_nonce( 'prism_picker' ) : '',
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
        'description' => '正文和未单独设置的菜单使用此默认值。导航图标在「外观 → 菜单」中设置，社交图标在「主题设置 → 社交图标」中设置。',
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

// Categories.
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
    if ( ! $icon ) {
        [ , $url ] = prism_category_image( $term_id, 'prism_category_badge', 'thumbnail' );
        if ( $url ) {
            $icon = '<img src="' . esc_url( $url ) . '" alt="" decoding="async">';
        } else {
            $term = get_term( $term_id, 'category' );
            $defaults = [
                'wordpress' => 'wordpress', 'code' => 'code', 'trade' => 'web', 'travel' => 'travel', 'life' => 'coffee',
                '代码' => 'code', '外贸' => 'web', '旅行' => 'travel', '日常' => 'coffee',
                '随笔' => 'write', '摄影' => 'camera', '设计' => 'pen-tool',
            ];
            $icon = 'xf-' . ( $defaults[ $term->slug ?? '' ] ?? $defaults[ $term->name ?? '' ] ?? 'category' );
        }
    }
    if ( str_starts_with( $icon, 'xf-' ) ) {
        $uri = prism_icon_uri( substr( $icon, 3 ), false, 'line' );
        return '<span class="prism-category-icon is-preset" aria-hidden="true" style="--category-icon:url(&quot;' . esc_attr( $uri ) . '&quot;)"></span>';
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

// Social.
// Resolve old Font Awesome classes at display time without rewriting the stored code.
function prism_social_aliases() {
    static $aliases;
    if ( ! isset( $aliases ) ) {
        $aliases = [ 'fa-envelope' => 'xf-mail', 'fa-rss' => 'xf-rss' ];
        $brands = [ 'wechat' => 'weixin', 'x' => 'x-twitter', 'stackoverflow' => 'stack-overflow' ];
        foreach ( prism_icon_groups()['社交平台'] ?? [] as $name ) {
            $aliases[ 'fa-' . ( $brands[ $name ] ?? $name ) ] = 'xf-' . $name;
        }
    }
    return $aliases;
}

function prism_social_footer_code( $input ) {
    if ( str_starts_with( $input, 'xf-' ) || str_starts_with( $input, '<' ) ) return $input;
    $aliases = prism_social_aliases();
    foreach ( preg_split( '/\s+/', $input ) as $token ) {
        if ( isset( $aliases[ $token ] ) ) return $aliases[ $token ];
    }
    return $input;
}

function prism_social_icon( $input, $look = [] ) {
    if ( str_starts_with( $input, 'xf-' ) ) {
        return prism_icon( substr( $input, 3 ), $look['size'] ?? 19, false, $look['style'] ?? null );
    }
    if ( str_starts_with( $input, '<svg' ) ) {
        return prism_static_svg( $input );
    }
    // Extract only known Font Awesome names, never the supplied markup.
    static $icons;
    if ( ! isset( $icons ) ) {
        $icons = PRISM_PACKED ? json_decode( prism_art( 'icons' ), true ) :
            ( wp_json_file_decode( get_theme_file_path( 'assets/fonts/icons.json' ), [ 'associative' => true ] ) ?: [] );
    }
    $styles = [ 'fab' => 'brands', 'fa-brands' => 'brands', 'fas' => 'solid', 'fa-solid' => 'solid', 'far' => 'regular', 'fa-regular' => 'regular' ];
    $style = '';
    $glyph = [];
    foreach ( preg_split( '/\s+/', $input ) as $class ) {
        if ( isset( $styles[ $class ] ) ) {
            $style = $styles[ $class ];
        } elseif ( str_starts_with( $class, 'fa-' ) && isset( $icons[ substr( $class, 3 ) ] ) ) {
            $glyph = $icons[ substr( $class, 3 ) ];
        }
    }
    if ( ! $glyph ) {
        return '';
    }
    $style = $style ?: ( in_array( 'solid', $glyph, true ) ? 'solid' : $glyph[1] );
    if ( ! in_array( $style, $glyph, true ) ) {
        return '';
    }
    if ( PRISM_PACKED ) return prism_art( 'fa/' . $style . '/' . $glyph[0] );
    return sprintf( '<span class="prism-fa prism-fa-%s">&#x%s;</span>', esc_attr( $style ), esc_attr( $glyph[0] ) );
}

function prism_social_defaults() {
    // Start existing sites with the icon settings they used before the footer had its own controls.
    return prism_icon_appearance( get_theme_mod( 'prism_social_appearance', [] ) ) + prism_legacy_icon_defaults() + [ 'style' => 'line', 'size' => 19, 'color' => '#202020', 'background' => 'transparent' ];
}

function prism_social_posted_defaults() {
    $values = wp_unslash( $_POST['prism_social_defaults'] ?? [] );
    return prism_icon_appearance( $values ) + prism_social_defaults();
}

function prism_social_links( $limit = 0 ) {
    $shown = 0;
    $defaults = prism_social_defaults();
    $filters = [];
    foreach ( get_theme_mod( 'prism_social', [] ) as $item ) {
        $look = prism_icon_appearance( $item['appearance'] ?? [] ) + $defaults;
        $code = prism_social_footer_code( $item['icon'] );
        $icon = prism_social_icon( $code, $look );
        $url  = esc_url( $item['url'], [ 'http', 'https', 'mailto', 'tel' ] );
        if ( ! $icon || ! $url ) {
            continue;
        }
        $color = $look['color'];
        $background = $look['background'];
        if ( '#202020' === $color && 'transparent' !== $background && prism_icon_is_dark( prism_icon_channels( $background ) ) ) {
            $color = '#dfdfdf';
        }
        $channels = prism_icon_channels( $color );
        $night = $color;
        if ( 'transparent' === $background && max( $channels ) < 75 ) {
            $night = '#dfdfdf';
        }
        $vars = sprintf( '--social-size:%dpx;--social-ink:%s;--social-night:%s;--social-bg:%s', $look['size'], $color, $night, $background );
        if ( str_starts_with( $code, 'xf-' ) ) {
            $id = ( $limit ? 'xf-hero-social-' : 'xf-social-' ) . substr( $color, 1 );
            $filters[ $id ] = $channels;
            $vars .= sprintf( ';--social-filter:url("#%s");--social-night-filter:%surl("#%s")', $id, $night === $color ? '' : 'invert(1) ', $id );
        }
        printf( '<a class="social-link" href="%s" aria-label="%s" target="_blank" rel="me noopener noreferrer"><span class="prism-social-mark" aria-hidden="true" style="%s">%s</span></a>',
            $url, esc_attr( $item['name'] ), esc_attr( $vars ), $icon );
        if ( $limit && ++$shown >= $limit ) break;
    }
    if ( ! $filters ) return;
    $print_filters = static function () use ( $filters ) {
        foreach ( $filters as $id => $channels ) prism_print_icon_filter( $id, $channels );
    };
    // Hero filters travel with the PJAX content. Footer filters stay outside the React root.
    if ( $limit ) $print_filters();
    else add_action( 'wp_footer', $print_filters );
}

function prism_load_social_settings() {
    prism_enqueue_icon_picker( true );
    wp_add_inline_script( 'prism-admin', 'prismMenuIcons.socialAliases = ' . wp_json_encode( prism_social_aliases() ) . ';', 'before' );

    if ( ! isset( $_POST['prism_social_nonce'] ) || ! current_user_can( 'edit_theme_options' ) ) {
        return;
    }
    check_admin_referer( 'prism_social', 'prism_social_nonce' );
    $links = [];
    foreach ( prism_social_rows() as $index => $row ) {
        if ( '' === $row['name'] && '' === $row['url'] && '' === $row['icon'] ) {
            continue;
        }
        $name = sanitize_text_field( $row['name'] );
        $url = esc_url_raw( $row['url'], [ 'https', 'http', 'mailto', 'tel' ] );
        $icon = $row['icon'];
        if ( str_starts_with( $icon, '<svg' ) ) {
            $icon = prism_static_svg( $icon );
        } elseif ( preg_match( '/^<i\s/i', $icon ) ) {
            $tag = new WP_HTML_Tag_Processor( $icon );
            $icon = $tag->next_tag( 'i' ) ? (string) $tag->get_attribute( 'class' ) : '';
        }
        $valid_url = preg_match( '~^https?://~i', $url ) && wp_parse_url( $url, PHP_URL_HOST )
            || str_starts_with( $url, 'mailto:' ) && is_email( substr( $url, 7 ) )
            || preg_match( '/^tel:\+?[0-9 -]+$/', $url );
        if ( '' === $name || ! $valid_url || ! prism_social_icon( $icon ) ) {
            add_settings_error( 'prism_social', 'invalid', sprintf( '第 %d 项未保存，请检查名称、链接和所选图标。', $index + 1 ) );
            return;
        }
        $appearance = prism_icon_appearance( $row );
        $links[] = compact( 'name', 'url', 'icon', 'appearance' );
    }
    set_theme_mod( 'prism_social_appearance', prism_social_posted_defaults() );
    set_theme_mod( 'prism_social', $links );
    wp_safe_redirect( add_query_arg( 'updated', 1, prism_settings_url( 'social' ) ) );
    exit;
}

function prism_social_rows() {
    $rows = [];
    foreach ( [ 'name', 'url', 'icon', 'style', 'size', 'color', 'background' ] as $key ) {
        $values = $_POST['prism_social'][ $key ] ?? [];
        foreach ( (array) $values as $i => $value ) {
            $rows[ $i ][ $key ] = is_string( $value ) ? trim( wp_unslash( $value ) ) : '';
        }
    }
    return array_values( array_map( static fn( $row ) => $row + [ 'name' => '', 'url' => '', 'icon' => '' ], $rows ) );
}

function prism_social_row( $row = [] ) {
    $appearance = prism_icon_appearance( $row['appearance'] ?? $row );
    ?>
    <div class="prism-social-row">
        <div class="prism-icon-field">
            <strong class="prism-social-label">图标</strong>
            <?php if ( ! empty( $row['icon'] ) && ! str_starts_with( prism_social_footer_code( $row['icon'] ), 'xf-' ) ) : ?>
                <template class="prism-custom-art"><?php echo prism_social_icon( $row['icon'] ); ?></template>
            <?php endif; ?>
            <button type="button" class="button prism-icon-open hide-if-no-js" aria-haspopup="dialog">
                <span class="prism-icon-current"></span>
                <span class="prism-social-action">选择图标</span>
            </button>
        </div>
        <label><span class="prism-social-label">名称</span><input type="text" name="prism_social[name][]" placeholder="GitHub" value="<?php echo esc_attr( $row['name'] ?? '' ); ?>"></label>
        <label><span class="prism-social-label">链接</span><input type="text" name="prism_social[url][]" placeholder="https://github.com/…" value="<?php echo esc_attr( $row['url'] ?? '' ); ?>"></label>
        <div class="prism-social-order">
            <strong class="prism-social-label">操作</strong>
            <button type="button" data-move="up" class="button" aria-label="上移"><span class="dashicons dashicons-arrow-up-alt2"></span></button>
            <button type="button" data-move="down" class="button" aria-label="下移"><span class="dashicons dashicons-arrow-down-alt2"></span></button>
            <button type="button" data-move="remove" class="button">移除</button>
        </div>
        <div class="prism-social-extra">
            <details class="prism-social-custom">
                <summary>自定义代码</summary>
                <label>图标代码<textarea rows="3" name="prism_social[icon][]" placeholder="Font Awesome 类名或 SVG" spellcheck="false"><?php echo esc_textarea( $row['icon'] ?? '' ); ?></textarea></label>
            </details>
            <details class="prism-social-override">
                <summary>单独设置外观<span><?php echo $appearance ? '已自定义' : ''; ?></span></summary>
                <?php prism_icon_controls( $appearance, true ); ?>
            </details>
        </div>
    </div>
    <?php
}

function prism_social_page() {
    $defaults = prism_social_defaults();
    $rows = get_theme_mod( 'prism_social', [] );
    if ( get_settings_errors( 'prism_social' ) ) {
        $defaults = prism_social_posted_defaults();
        $rows = prism_social_rows();
    } elseif ( isset( $_GET['updated'] ) ) {
        add_settings_error( 'prism_social', 'saved', '社交图标已保存。', 'success' );
    }
    ?>
        <?php settings_errors( 'prism_social' ); ?>
        <form method="post">
            <?php wp_nonce_field( 'prism_social', 'prism_social_nonce' ); ?>
            <section class="prism-panel" id="prism-social-defaults">
                <h2>社交图标外观</h2>
                <?php prism_icon_controls( $defaults ); ?>
                <div class="prism-social-preview hide-if-no-js">
                    <strong>图标预览</strong><div id="prism-social-samples"></div>
                </div>
                <p class="description">大小范围为 12–64 px。图标库和可匹配的 Font Awesome 图标随样式切换。自定义 SVG 和未匹配的图标保留原图形，保存后可预览。</p>
            </section>
            <section class="prism-panel">
                <div class="prism-panel-head">
                    <h2>社交链接</h2>
                    <span class="prism-count" id="prism-social-count" aria-live="polite"><?php echo count( $rows ); ?> 项</span>
                </div>
                <p class="description">首页昵称旁显示前四个图标。在「内容布局 → 页脚」开启社交图标后，全站页脚按列表顺序显示全部图标。</p>
                <div id="prism-social-list">
                    <?php foreach ( $rows ?: [ [] ] as $row ) prism_social_row( $row ); ?>
                </div>
                <template id="prism-social-template"><?php prism_social_row(); ?></template>
            </section>
            <div class="prism-save-bar submit">
                <button type="button" id="prism-social-add" class="button hide-if-no-js"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>添加社交图标</button>
                <button type="submit" class="button button-primary" id="submit" name="submit" value="保存更改">保存更改</button>
            </div>
        </form>
    <?php
}
