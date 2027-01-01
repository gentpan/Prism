<?php
defined( 'ABSPATH' ) || exit;

// Layouts.
function prism_list_styles() {
    return [ 'index' => '年序清单', 'journal' => '图文手记', 'gallery' => '影像画廊' ];
}

function prism_home_styles() {
    return [ 'list' => '列表', 'cards' => '卡片', 'masonry' => '瀑布流', 'stream' => '社交流' ];
}

function prism_layout_defaults() {
    return [
        'logo_mode' => 'default', 'logo_image' => '', 'logo_user' => 0,
        'footer_friends' => 4, 'footer_views' => true,
        'home' => 'list', 'panels' => false, 'sources' => [ 'post', 'prism_note' ],
        'category' => 'journal', 'tag' => 'index', 'date' => 'index', 'search' => 'journal',
    ];
}

function prism_layouts() {
    return (array) get_theme_mod( 'prism_layouts', [] ) + prism_layout_defaults();
}

function prism_home_view() {
    $view = apply_filters( 'prism_home_view', prism_layouts()['home'] );
    return isset( prism_home_styles()[ $view ] ) ? $view : 'list';
}

function prism_mixed_home() {
    return is_home() && in_array( prism_home_view(), [ 'masonry', 'stream' ], true );
}

function prism_list_view() {
    $key = is_search() ? 'search' : ( is_category() ? 'category' : ( is_tag() ? 'tag' : 'date' ) );
    $style = apply_filters( 'prism_listing_style', prism_layouts()[ $key ] );
    return isset( prism_list_styles()[ $style ] ) ? $style : 'index';
}

function prism_listing_link( $url ) {
    return apply_filters( 'prism_listing_link', $url );
}

add_action( 'pre_get_posts', static function ( $query ) {
    if ( is_admin() || ! $query->is_main_query() || $query->is_feed() || $query->is_embed() || is_preview() ) return;
    if ( $query->is_home() && in_array( prism_home_view(), [ 'masonry', 'stream' ], true ) ) {
        $query->set( 'post_type', prism_layouts()['sources'] );
        $query->set( 'post_status', 'publish' );
        $query->set( 'has_password', false );
        $query->set( 'ignore_sticky_posts', true );
    } elseif ( ! ( $query->is_category() || $query->is_tag() || $query->is_date() || $query->is_search() ) ) {
        return;
    }
    $query->set( 'orderby', [ 'date' => 'DESC', 'ID' => 'DESC' ] );
} );

add_action( 'wp_enqueue_scripts', static function () {
    if ( PRISM_PACKED ) return;
    if ( is_home() && ! is_paged() && ! has_action( 'prism_home_hero' ) ) {
        $file = 'assets/css/home-hero.css';
        wp_enqueue_style( 'prism-home-hero', get_theme_file_uri( $file ), [ 'prism' ], filemtime( get_theme_file_path( $file ) ) );
    }
    if ( is_home() ) $name = 'streams';
    elseif ( is_category() || is_tag() || is_date() || is_search() ) $name = 'lists';
    else return;
    $file = "assets/css/$name.css";
    wp_enqueue_style( "prism-$name", get_theme_file_uri( $file ), [ 'prism' ], filemtime( get_theme_file_path( $file ) ) );
} );

// Home.
// Use assigned templates so renaming a page or changing its slug keeps links intact.
function prism_home_pages() {
    static $urls;
    if ( isset( $urls ) ) return $urls;

    $templates = [
        'page-templates/about.php' => 'about',
        'page-templates/notes.php' => 'notes',
        'page-templates/archives.php' => 'archives',
        'archive-list.php' => 'archives',
    ];
    $urls = [];
    foreach ( get_posts( [
        'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false,
        'numberposts' => -1, 'meta_key' => '_wp_page_template',
        'meta_value' => array_keys( $templates ), 'meta_compare' => 'IN',
    ] ) as $page ) {
        $key = $templates[ get_page_template_slug( $page ) ] ?? '';
        if ( $key ) $urls[ $key ] ??= get_permalink( $page );
    }
    $urls['notes'] ??= get_post_type_archive_link( 'post' );
    return $urls;
}

function prism_note_age( $published ) {
    $elapsed = time() - $published;
    if ( $elapsed < MINUTE_IN_SECONDS ) return '刚刚';
    if ( $elapsed < HOUR_IN_SECONDS ) return intdiv( $elapsed, MINUTE_IN_SECONDS ) . ' 分钟前';
    if ( $elapsed < DAY_IN_SECONDS ) return intdiv( $elapsed, HOUR_IN_SECONDS ) . ' 小时前';
    return intdiv( $elapsed, DAY_IN_SECONDS ) . ' 天前';
}

function prism_home_activity( $notes_url ) {
    global $wpdb;
    $today = current_datetime()->setTime( 0, 0 );
    $start = $today->modify( '-29 days' );
    $after = $start->format( 'Y-m-d 00:00:00' );
    $before = $today->format( 'Y-m-d 23:59:59' );
    $days = [];
    for ( $date = $start; $date <= $today; $date = $date->modify( '+1 day' ) ) {
        $days[ $date->format( 'Y-m-d' ) ] = [ '文章' => [], '说说' => [] ];
    }
    $counts = [ '文章' => 0, '说说' => 0 ];
    $posts = get_posts( [
        'post_type' => [ 'post', 'prism_note' ], 'post_status' => 'publish', 'has_password' => false,
        'numberposts' => -1, 'date_query' => [ [
            'column' => 'post_date', 'after' => $after, 'before' => $before, 'inclusive' => true,
        ] ],
    ] );
    foreach ( $posts as $item ) {
        $day = substr( $item->post_date, 0, 10 );
        $note = 'prism_note' === $item->post_type;
        $kind = $note ? '说说' : '文章';
        $days[ $day ][ $kind ][] = [
            $note ? prism_note_summary( $item ) : ( get_the_title( $item ) ?: '无标题' ),
            $note ? add_query_arg( 'show_note', $item->ID, $notes_url ) : get_permalink( $item ),
        ];
        ++$counts[ $kind ];
    }
    // Count approved comments on public content, including older posts. They never affect a tile.
    $counts['评论'] = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->comments} c INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
         WHERE c.comment_approved = '1' AND c.comment_type IN ('comment', '')
         AND c.comment_date BETWEEN %s AND %s AND p.post_status = 'publish'
         AND p.post_password = '' AND p.post_type IN ('post', 'page', 'prism_note')",
        $after, $before
    ) );
    return [ $days, $counts ];
}

// Footer.
function prism_public_template_page( $template ) {
    $pages = get_posts( [
        'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false,
        'meta_key' => '_wp_page_template', 'meta_value' => $template,
        'numberposts' => 1, 'orderby' => [ 'menu_order' => 'ASC', 'ID' => 'ASC' ],
    ] );
    return $pages[0] ?? null;
}

function prism_friends_page() {
    return prism_public_template_page( 'page-templates/friends.php' );
}

// Match the friends template: use the first named web link in each top-level list item.
function prism_footer_friends( $page, $limit ) {
    $links = [];
    $html = new WP_HTML_Tag_Processor( $page->post_content );
    $depth = 0;
    $item = false;
    $url = '';
    $text = '';
    while ( $html->next_token() ) {
        if ( '#text' === $html->get_token_type() && $url ) {
            $text .= $html->get_modifiable_text();
            continue;
        }
        $tag = $html->get_tag();
        $closing = $html->is_tag_closer();
        if ( 'UL' === $tag || 'OL' === $tag ) {
            $depth = max( 0, $depth + ( $closing ? -1 : 1 ) );
        } elseif ( 'LI' === $tag && 1 === $depth ) {
            $item = ! $closing;
            $url = '';
        } elseif ( 'A' === $tag && $item && 1 === $depth ) {
            if ( ! $closing ) {
                $href = $html->get_attribute( 'href' );
                $url = is_string( $href ) && preg_match( '~^https?://~i', $href ) ? esc_url_raw( $href, [ 'https', 'http' ] ) : '';
                $text = '';
            } elseif ( $url ) {
                $name = trim( $text );
                if ( '' !== $name ) {
                    $links[ untrailingslashit( $url ) ] = [ 'url' => $url, 'name' => $name ];
                    $item = false;
                }
                $url = '';
            }
        }
    }
    $links = array_values( $links );
    shuffle( $links );
    return array_slice( $links, 0, $limit );
}

function prism_render_footer_friends() {
    $limit = (int) prism_layouts()['footer_friends'];
    if ( $limit < 1 ) return;
    $page = prism_friends_page();
    if ( ! $page ) return;
    $links = prism_footer_friends( $page, $limit );
    if ( ! $links ) return;
    ?>
    <nav class="foot-friends" aria-label="友情链接">
        <strong><?php echo prism_icon( 'links', 17, false, 'line' ); ?>友情链接</strong>
        <div>
            <?php foreach ( $links as $link ) : ?>
                <a href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="friend noopener noreferrer"><?php echo esc_html( $link['name'] ); ?></a>
            <?php endforeach; ?>
        </div>
        <a class="foot-friends-all" href="<?php echo esc_url( get_permalink( $page ) ); ?>">全部友链 ↗</a>
    </nav>
    <?php
}

// Count rendered pages only. No cookies, visitor identifiers or per-request logs.
function prism_footer_pageviews() {
    static $total;
    if ( isset( $total ) ) return $total;
    $override = apply_filters( 'prism_footer_pageviews', null );
    if ( is_numeric( $override ) ) return $total = (int) $override;
    if ( is_preview() || is_customize_preview() || is_404() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
        return (int) get_option( 'prism_total_views', 0 );
    }
    prism_record_views();
    return $total = (int) get_option( 'prism_total_views', 0 );
}

// Page banner.
// Render blocks and shortcodes once. Only a short, unformatted lead may move into the header.
function prism_page_intro_content( $allow_caption = true ) {
    ob_start();
    the_content();
    $body = ob_get_clean();
    if ( $allow_caption && ! post_password_required() && preg_match( '/^\s*<p>([^<>]+)<\/p>\s*/u', $body, $match ) ) {
        $text = trim( wp_specialchars_decode( $match[1], ENT_QUOTES ) );
        if ( $text && wp_html_excerpt( $text, 36 ) === $text ) {
            return [ $text, substr( $body, strlen( $match[0] ) ) ];
        }
    }
    return [ '', $body ];
}

function prism_banner_defaults() {
    return [
        'page-templates/archives.php' => 'mountains',
        'archive-list.php' => 'mountains',
        'page-templates/about.php' => 'sail',
        'page-templates/notes.php' => 'sail',
        'page-templates/gear.php' => 'mountains',
        'page-templates/goods.php' => 'city',
        'page-templates/friends.php' => 'city',
        'page-templates/stats.php' => 'city',
        'page-templates/visitors.php' => 'city',
        'page-templates/subscriptions.php' => 'sail',
    ];
}

function prism_banner_presets() {
    return [ 'plain' => '纯色', 'mountains' => '远山', 'sail' => '帆影', 'city' => '城市' ];
}

function prism_clean_page_banner( $value ) {
    if ( ! is_string( $value ) ) return '';
    $value = trim( $value );
    if ( isset( prism_banner_presets()[ $value ] ) ) return $value;
    if ( preg_match( '/^media:([1-9][0-9]*)$/', $value, $match ) ) {
        return wp_attachment_is_image( (int) $match[1] ) ? $value : '';
    }
    if ( ! preg_match( '#^https?://#i', $value ) || ! wp_parse_url( $value, PHP_URL_HOST ) ) return '';
    return esc_url_raw( $value, [ 'http', 'https' ] );
}

function prism_page_banner_src( $value ) {
    if ( ! $value || 'plain' === $value ) return '';
    if ( isset( prism_banner_presets()[ $value ] ) ) return PRISM_PACKED ? prism_art_uri( "banner/$value" ) : get_theme_file_uri( "assets/images/banners/$value.svg" );
    if ( str_starts_with( $value, 'media:' ) ) return wp_get_attachment_image_url( (int) substr( $value, 6 ), 'full' ) ?: '';
    return esc_url_raw( $value, [ 'http', 'https' ] );
}

// Use one value per page. Attachment IDs survive moves and WebP file replacements.
add_action( 'init', static function () {
    register_post_meta( 'page', '_prism_page_banner', [
        'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true,
        'sanitize_callback' => 'prism_clean_page_banner',
        'auth_callback' => static fn( $allowed, $key, $id ) => current_user_can( 'edit_post', $id ),
        'revisions_enabled' => true,
    ] );
} );

if ( is_admin() ) {
    add_action( 'admin_enqueue_scripts', static function ( $hook ) {
        global $post;
        $screen = get_current_screen();
        if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) || 'page' !== $screen->post_type ) return;
        $block = $screen->is_block_editor();
        $value = get_post_meta( $post->ID, '_prism_page_banner', true );
        $deps = [ 'wp-element', 'wp-dom-ready' ];
        if ( $block ) $deps = array_merge( $deps, [ 'wp-editor', 'wp-plugins', 'wp-data' ] );
        wp_enqueue_media( [ 'post' => $post ] );
        prism_admin_assets( $deps );
        $images = [];
        foreach ( prism_banner_presets() as $key => $label ) $images[ $key ] = prism_page_banner_src( $key );
        wp_localize_script( 'prism-admin', 'prismPageBanner', [
            'block' => $block, 'value' => $value, 'src' => prism_page_banner_src( $value ),
            'defaults' => prism_banner_defaults(), 'labels' => prism_banner_presets(), 'images' => $images,
        ] );

    } );

    // The classic editor uses the same controls with a nonce-protected form field.
    add_action( 'add_meta_boxes_page', static function ( $post ) {
        if ( get_current_screen()->is_block_editor() ) return;
        add_meta_box( 'prism-page-banner', '页头背景', static function ( $post ) {
            wp_nonce_field( 'prism_page_banner_' . $post->ID, 'prism_banner_nonce' );
            echo '<div id="prism-banner-editor"></div>';
        }, 'page', 'side' );
    } );

    add_action( 'save_post_page', static function ( $id ) {
        if ( ! isset( $_POST['prism_banner_nonce'], $_POST['prism_page_banner'] )
            || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['prism_banner_nonce'] ) ), 'prism_page_banner_' . $id )
            || wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_page', $id ) ) return;
        $value = prism_clean_page_banner( wp_unslash( $_POST['prism_page_banner'] ) );
        if ( '' === $value ) delete_post_meta( $id, '_prism_page_banner' );
        else update_post_meta( $id, '_prism_page_banner', wp_slash( $value ) );
    } );
}

// Stats.
// Only aggregate counters. Both increments belong to the same page render.
function prism_record_views() {
    global $wpdb;
    $today = current_datetime();
    $key = 'prism_pv_' . $today->format( 'Y-m-d' );
    if ( false === get_option( $key ) && add_option( $key, 0, '', false ) ) {
        $old = $wpdb->get_col( $wpdb->prepare(
            "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s AND option_name < %s",
            $wpdb->esc_like( 'prism_pv_' ) . '%', 'prism_pv_' . $today->modify( '-399 days' )->format( 'Y-m-d' )
        ) );
        foreach ( $old as $name ) {
            if ( preg_match( '/^prism_pv_\d{4}-\d{2}-\d{2}$/D', $name ) ) delete_option( $name );
        }
    }
    if ( false === get_option( 'prism_total_views' ) ) add_option( 'prism_total_views', 0, '', false );
    $wpdb->query( $wpdb->prepare(
        "UPDATE $wpdb->options SET option_value = option_value + 1 WHERE option_name IN ('prism_total_views', %s)", $key
    ) );
    wp_cache_delete( $key, 'options' );
    wp_cache_delete( 'prism_total_views', 'options' );
}

function prism_stats_traffic( $today ) {
    global $wpdb;
    $start = $today->modify( 'first day of this month' )->modify( '-11 months' );
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT option_name, option_value FROM $wpdb->options WHERE option_name BETWEEN %s AND %s ORDER BY option_name",
        'prism_pv_' . $start->format( 'Y-m-d' ), 'prism_pv_' . $today->format( 'Y-m-d' )
    ) );
    $daily = [];
    foreach ( $rows as $row ) $daily[ substr( $row->option_name, 9 ) ] = (int) $row->option_value;
    $daily = apply_filters( 'prism_stats_daily_views', $daily, $today );
    $monthly = [];
    foreach ( $daily as $date => $views ) {
        $month = substr( $date, 0, 7 );
        $monthly[ $month ] = ( $monthly[ $month ] ?? 0 ) + $views;
    }
    $series = [];
    foreach ( [ 'day' => 30, 'month' => 12 ] as $period => $length ) {
        $end = 'day' === $period ? $today : $today->modify( 'first day of this month' );
        $values = 'day' === $period ? $daily : $monthly;
        for ( $i = $length - 1; $i >= 0; $i-- ) {
            $key = $end->modify( "-$i $period" )->format( 'day' === $period ? 'Y-m-d' : 'Y-m' );
            // A missing sample (including before installation) must not imply zero traffic.
            $series[ $period ][ $key ] = $values[ $key ] ?? null;
        }
    }
    return $series;
}

// Read in batches on a cold cache. Never execute post blocks or shortcodes for counts.
function prism_stats_words() {
    global $wpdb;
    $cached = get_transient( 'prism_stats_words' );
    if ( false !== $cached ) return (int) $cached;
    $total = $last = 0;
    do {
        $batch = $wpdb->get_results( $wpdb->prepare(
            "SELECT ID, post_content FROM $wpdb->posts WHERE ID > %d AND post_status = 'publish'
             AND post_password = '' AND post_type IN ('post','prism_note') ORDER BY ID LIMIT 50", $last
        ) );
        foreach ( $batch as $item ) {
            $last = (int) $item->ID;
            $text = html_entity_decode( wp_strip_all_tags( strip_shortcodes( $item->post_content ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $total += preg_match_all( '/[\p{Han}\p{Hiragana}\p{Katakana}]|(?:(?![\p{Han}\p{Hiragana}\p{Katakana}])[\p{L}\p{N}])+/u', $text );
        }
    } while ( count( $batch ) === 50 );
    set_transient( 'prism_stats_words', $total, DAY_IN_SECONDS );
    return $total;
}

add_action( 'clean_post_cache', static function ( $id, $post ) {
    if ( in_array( $post->post_type, [ 'post', 'prism_note' ], true ) ) delete_transient( 'prism_stats_words' );
}, 10, 2 );

function prism_stats_content() {
    global $wpdb;
    $months = $wpdb->get_results(
        "SELECT post_type, SUBSTR(post_date, 1, 7) AS period, COUNT(*) AS amount
         FROM $wpdb->posts WHERE post_type IN ('post','prism_note') AND post_status = 'publish'
         AND post_password = '' GROUP BY post_type, SUBSTR(post_date, 1, 7) ORDER BY period DESC"
    );
    $years = [];
    $counts = [ '文章' => 0, '说说' => 0 ];
    foreach ( $months as $row ) {
        $year = (int) substr( $row->period, 0, 4 );
        $month = (int) substr( $row->period, 5 );
        if ( ! $year || $month < 1 || $month > 12 ) continue;
        $note = 'prism_note' === $row->post_type;
        $counts[ $note ? '说说' : '文章' ] += (int) $row->amount;
        $years[ $year ] ??= array_fill( 0, 12, [ 0, 0 ] );
        $years[ $year ][ $month - 1 ][ (int) $note ] = (int) $row->amount;
    }
    $counts['评论'] = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM $wpdb->comments c JOIN $wpdb->posts p ON p.ID = c.comment_post_ID
         WHERE c.comment_approved = '1' AND c.comment_type IN ('comment', '') AND p.post_status = 'publish'
         AND p.post_password = '' AND p.post_type IN ('post','page','prism_note')"
    );
    $terms = [ 'category' => [], 'post_tag' => [] ];
    $rows = $wpdb->get_results(
        "SELECT t.taxonomy, t.term_id, COUNT(*) AS amount FROM $wpdb->term_taxonomy t
         JOIN $wpdb->term_relationships r ON r.term_taxonomy_id = t.term_taxonomy_id
         JOIN $wpdb->posts p ON p.ID = r.object_id
         WHERE t.taxonomy IN ('category','post_tag') AND p.post_type = 'post'
         AND p.post_status = 'publish' AND p.post_password = ''
         GROUP BY t.taxonomy, t.term_id ORDER BY amount DESC, t.term_id ASC"
    );
    foreach ( $rows as $row ) $terms[ $row->taxonomy ][ $row->term_id ] = (int) $row->amount;
    return [ $counts, $years, $terms ];
}

// Never include host telemetry in cacheable HTML or in the public probe response.
function prism_probe_host() {
    $metrics = [ 'PHP 峰值内存' => size_format( memory_get_peak_usage( true ), 1 ) ];
    // PHP-WASM may emulate POSIX calls with constants unrelated to the actual host.
    if ( 'Unknown' === PHP_OS_FAMILY ) return $metrics;
    $load = function_exists( 'sys_getloadavg' ) ? @sys_getloadavg() : false;
    if ( is_array( $load ) && isset( $load[0] ) && $load[0] >= 0 ) $metrics['1 分钟负载'] = number_format( $load[0], 2 );
    if ( function_exists( 'disk_total_space' ) && function_exists( 'disk_free_space' ) ) {
        $total = @disk_total_space( ABSPATH );
        $free = @disk_free_space( ABSPATH );
        if ( $total > 0 && false !== $free && $free >= 0 && $free <= $total ) {
            $metrics['磁盘已用'] = round( 100 * ( 1 - $free / $total ), 1 ) . '%';
        }
    }
    if ( 'Linux' === PHP_OS_FAMILY && function_exists( 'file_get_contents' ) ) {
        $info = (string) @file_get_contents( '/proc/meminfo', false, null, 0, 4096 );
        if ( preg_match( '/MemTotal:\s+(\d+)/', $info, $total ) && $total[1] > 0 &&
             preg_match( '/MemAvailable:\s+(\d+)/', $info, $free ) && $free[1] <= $total[1] ) {
            $metrics['内存已用'] = round( 100 * ( 1 - $free[1] / $total[1] ), 1 ) . '%';
        }
        $uptime = (float) @file_get_contents( '/proc/uptime', false, null, 0, 64 );
        if ( $uptime > 0 ) $metrics['连续运行'] = floor( $uptime / DAY_IN_SECONDS ) . ' 天 ' . floor( (int) $uptime % DAY_IN_SECONDS / HOUR_IN_SECONDS ) . ' 小时';
    }
    return $metrics;
}

function prism_stats_probe() {
    global $wpdb;
    $page = get_post( absint( $_POST['page_id'] ?? 0 ) );
    if ( ! $page || 'page' !== $page->post_type || 'page-templates/stats.php' !== get_page_template_slug( $page ) ||
         ( ! is_post_publicly_viewable( $page ) && ! current_user_can( 'read_post', $page->ID ) ) || post_password_required( $page ) ) {
        wp_send_json_error( null, 403 );
    }
    $start = microtime( true );
    $ok = 1 === (int) $wpdb->get_var( 'SELECT 1' );
    $result = [ 'db' => $ok ? round( ( microtime( true ) - $start ) * 1000, 2 ) : null ];
    if ( current_user_can( 'manage_options' ) && check_ajax_referer( 'prism_probe_host', 'nonce', false ) ) {
        $result['host'] = prism_probe_host();
    }
    wp_send_json_success( $result );
}
add_action( 'wp_ajax_prism_stats_probe', 'prism_stats_probe' );
add_action( 'wp_ajax_nopriv_prism_stats_probe', 'prism_stats_probe' );

// Logo.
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

if ( is_admin() ) {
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
}
