<?php
defined( 'ABSPATH' ) || exit;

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
        $icons = wp_json_file_decode( get_theme_file_path( 'assets/fonts/icons.json' ), [ 'associative' => true ] ) ?: [];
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
    return sprintf( '<span class="prism-fa prism-fa-%s">&#x%s;</span>', esc_attr( $style ), esc_attr( $glyph[0] ) );
}

function prism_social_defaults() {
    // Start existing sites with the icon settings they used before the footer had its own controls.
    return prism_icon_appearance( get_theme_mod( 'prism_social_appearance', [] ) ) + prism_icon_appearance( [
        'style' => get_theme_mod( 'prism_icon_style' ),
        'color' => get_theme_mod( 'prism_icon_color' ),
        'background' => get_theme_mod( 'prism_icon_background' ),
    ] ) + [ 'style' => 'line', 'size' => 19, 'color' => '#202020', 'background' => 'transparent' ];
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
            $id = 'xf-social-' . substr( $color, 1 );
            $filters[ $id ] = $channels;
            $vars .= sprintf( ';--social-filter:url("#%s");--social-night-filter:%surl("#%s")', $id, $night === $color ? '' : 'invert(1) ', $id );
        }
        printf( '<a class="social-link" href="%s" aria-label="%s" target="_blank" rel="me noopener noreferrer"><span class="prism-social-mark" aria-hidden="true" style="%s">%s</span></a>',
            $url, esc_attr( $item['name'] ), esc_attr( $vars ), $icon );
        if ( $limit && ++$shown >= $limit ) break;
    }
    // The footer mounts React inside .footer-tools, so keep filter definitions outside that node.
    if ( $filters ) {
        add_action( 'wp_footer', static function () use ( $filters ) {
            foreach ( $filters as $id => $channels ) {
                prism_print_icon_filter( $id, $channels );
            }
        } );
    }
}

function prism_load_social_settings() {
    prism_enqueue_icon_picker( true );
    wp_add_inline_script( 'prism-icon-picker', 'prismMenuIcons.socialAliases = ' . wp_json_encode( prism_social_aliases() ) . ';', 'before' );
    wp_enqueue_script( 'prism-social', get_theme_file_uri( 'assets/js/social.js' ), [ 'prism-icon-picker' ], filemtime( get_theme_file_path( 'assets/js/social.js' ) ), true );
    wp_enqueue_style( 'prism-social', get_theme_file_uri( 'assets/css/social.css' ), [ 'prism-icon-picker' ], filemtime( get_theme_file_path( 'assets/css/social.css' ) ) );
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
        add_settings_error( 'prism_social', 'saved', '页脚社交图标已保存。', 'success' );
    }
    ?>
        <?php settings_errors( 'prism_social' ); ?>
        <form method="post">
            <?php wp_nonce_field( 'prism_social', 'prism_social_nonce' ); ?>
            <section class="prism-panel" id="prism-social-defaults">
                <h2>页脚图标外观</h2>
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
                <p class="description">页脚按列表顺序显示图标，悬停时显示名称。</p>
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
