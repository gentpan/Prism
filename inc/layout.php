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
        'logo_mode' => 'title', 'logo_image' => '', 'logo_user' => 0,
        'footer_friends_enabled' => true, 'footer_friends' => 8,
        'footer_views' => true, 'footer_social' => false, 'footer_presence' => false,
        'home' => 'list', 'hero_signature' => '', 'panels' => false, 'sources' => [ 'post', 'prism_note' ],
        'category' => 'journal', 'tag' => 'index', 'date' => 'index', 'search' => 'journal',
    ];
}

function prism_layouts() {
    $layout = (array) get_theme_mod( 'prism_layouts', [] ) + prism_layout_defaults();
    // Older settings used zero as the off switch.
    if ( (int) $layout['footer_friends'] < 1 ) {
        $layout['footer_friends_enabled'] = false;
        $layout['footer_friends'] = prism_layout_defaults()['footer_friends'];
    }
    // Older installs saved the title switch separately from the image source.
    if ( 'title' === ( $layout['logo_display'] ?? '' ) || 'default' === $layout['logo_mode'] ) $layout['logo_mode'] = 'title';
    unset( $layout['logo_display'] );
    return $layout;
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

function prism_search_scope() {
    $scope = isset( $_GET['prism_scope'] ) && is_string( $_GET['prism_scope'] ) ? wp_unslash( $_GET['prism_scope'] ) : '';
    return in_array( $scope, [ 'post', 'page', 'category', 'post_tag' ], true ) ? $scope : 'all';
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
    // WordPress drops post_type=page in public requests. Apply the chosen scope here.
    if ( $query->is_search() ) {
        $scope = prism_search_scope();
        if ( 'post' === $scope || 'page' === $scope ) $query->set( 'post_type', $scope );
    }
    $query->set( 'orderby', [ 'date' => 'DESC', 'ID' => 'DESC' ] );
} );

add_action( 'wp_enqueue_scripts', static function () {
    if ( PRISM_PACKED ) return;
    $calendar = is_page() && in_array( prism_page_template(), [ 'page-templates/archives.php', 'page-templates/notes.php' ], true );
    if ( $calendar || ( is_home() && ! is_paged() && ! has_action( 'prism_home_hero' ) ) ) {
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
    ];
    $urls = [];
    foreach ( get_posts( [
        'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false,
        'numberposts' => -1, 'meta_key' => '_wp_page_template',
        'meta_value' => array_merge( array_keys( $templates ), array_keys( PRISM_TEMPLATE_ALIASES ) ), 'meta_compare' => 'IN',
    ] ) as $page ) {
        $key = $templates[ prism_page_template( $page ) ] ?? '';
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

function prism_calendar_date( $day ) {
    return wp_date( get_option( 'date_format' ), $day->getTimestamp(), $day->getTimezone() );
}

function prism_home_activity() {
    global $wpdb;
    $today = current_datetime()->setTime( 0, 0 );
    $start = $today->modify( '-29 days' );
    $after = $start->format( 'Y-m-d 00:00:00' );
    $before = $today->format( 'Y-m-d 23:59:59' );
    $days = [];
    for ( $date = $start; $date <= $today; $date = $date->modify( '+1 day' ) ) {
        $days[ $date->format( 'Y-m-d' ) ] = [
            'date' => prism_calendar_date( $date ),
            '文章' => 0, '说说' => 0,
        ];
    }
    $counts = [ '文章' => 0, '说说' => 0 ];
    $posts = get_posts( [
        'post_type' => array_merge( [ 'post' ], prism_note_types() ), 'post_status' => 'publish', 'has_password' => false,
        'numberposts' => -1, 'date_query' => [ [
            'column' => 'post_date', 'after' => $after, 'before' => $before, 'inclusive' => true,
        ] ],
    ] );
    foreach ( $posts as $item ) {
        $day = substr( $item->post_date, 0, 10 );
        $kind = 'post' === $item->post_type ? '文章' : '说说';
        ++$days[ $day ][ $kind ];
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

// The archive needs only the number of posts per day.
function prism_activity_map( $first, $length, $days ) {
    $today = current_datetime()->format( 'Y-m-d' );
    $offset = (int) $first->format( 'N' ) - 1;
    $weeks = (int) ceil( ( $offset + $length ) / 7 );
    $split = 182 - $offset;
    ?>
        <div class="archive-map" style="--weeks:<?php echo $weeks; ?>">
            <?php foreach ( [ 0, $split ] as $start ) :
                $end = $start ? $length : $split;
                $first_week = intdiv( $start + $offset, 7 ); ?>
                <div class="archive-half" style="--columns:<?php echo (int) ceil( ( $end + $offset ) / 7 ) - $first_week; ?>;--first:<?php echo $first_week; ?>">
                    <span class="archive-weekdays" aria-hidden="true"><span>一</span><span>三</span><span>五</span><span>日</span></span>
                    <div class="archive-cells">
                    <?php for ( $i = $start; $i < $end; ++$i ) :
                        $day = $first->modify( "+$i days" );
                        $key = $day->format( 'Y-m-d' );
                        $count = $days[ $key ] ?? 0;
                        $col = intdiv( $i + $offset, 7 ) + 1;
                        $row = ( $i + $offset ) % 7 + 2;
                        $level = min( 4, $count );
                        if ( ( '01' === $day->format( 'd' ) && $end - $i >= 7 ) || ( 0 === $i && (int) $day->format( 'd' ) <= 10 ) ) : ?>
                            <span class="archive-month" style="--col:<?php echo $col; ?>"><?php echo $day->format( 'n' ); ?>月</span>
                        <?php endif; ?>
                        <?php if ( $key > $today ) : ?>
                            <span aria-hidden="true" class="archive-day" data-level="future" style="grid-row:<?php echo $row; ?>;--col:<?php echo $col; ?>"></span>
                        <?php else :
                            $label = prism_calendar_date( $day ) . ' · ' . $count . ' 篇';
                            if ( $count ) : ?>
                                <a class="archive-day" href="#archive-day-<?php echo esc_attr( $key ); ?>" data-day="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" data-level="<?php echo $level; ?>" style="grid-row:<?php echo $row; ?>;--col:<?php echo $col; ?>"></a>
                            <?php else : ?>
                                <span class="archive-day" role="img" tabindex="-1" data-day="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" data-level="0" style="grid-row:<?php echo $row; ?>;--col:<?php echo $col; ?>"></span>
                            <?php endif; ?>
                        <?php endif; ?>
                    <?php endfor; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php
}

// Footer.
function prism_public_template_page( $template ) {
    $pages = get_posts( [
        'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false,
        'meta_key' => '_wp_page_template', 'meta_value' => array_merge( [ $template ], array_keys( PRISM_TEMPLATE_ALIASES, $template, true ) ), 'meta_compare' => 'IN',
        'numberposts' => 1, 'orderby' => [ 'menu_order' => 'ASC', 'ID' => 'ASC' ],
    ] );
    return $pages[0] ?? null;
}

function prism_friends_page() {
    static $page = false;
    if ( false === $page ) $page = prism_public_template_page( 'page-templates/friends.php' );
    return $page;
}

// Older friends pages use the public WordPress link manager instead of blocks.
function prism_bookmark_list( $page ) {
    if ( 'pages/friends.php' !== get_page_template_slug( $page ) || trim( $page->post_content ) ) return '';
    $items = '';
    foreach ( get_bookmarks( [ 'hide_invisible' => true, 'orderby' => 'name' ] ) as $link ) {
        $url = esc_url( $link->link_url, [ 'http', 'https' ] );
        if ( ! $url ) continue;
        $items .= '<li><a href="' . $url . '">' . esc_html( $link->link_name ?: wp_parse_url( $url, PHP_URL_HOST ) ) . '</a>';
        $description = trim( $link->link_description ) ?: wp_parse_url( $url, PHP_URL_HOST );
        $items .= '<span>' . esc_html( $description ) . '</span>';
        $items .= '</li>';
    }
    return $items ? '<ul>' . $items . '</ul>' : '';
}

// Match the friends template: use the first named web link in each top-level list item.
function prism_friend_links() {
    static $list = null;
    if ( null !== $list ) return $list;
    $page = prism_friends_page();
    if ( ! $page ) return $list = [];
    $links = [];
    $html = new WP_HTML_Tag_Processor( prism_bookmark_list( $page ) ?: $page->post_content );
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
    return $list = array_values( $links );
}

// Ignore the scheme and www, but keep paths distinct on shared blogging hosts.
function prism_friend_key( $url ) {
    if ( ! is_string( $url ) || '' === $url ) return '';
    if ( ! preg_match( '~^https?://~i', $url ) ) $url = prism_comment_website( $url );
    $parts = wp_parse_url( $url );
    if ( empty( $parts['host'] ) || isset( $parts['user'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), [ 'http', 'https' ], true ) ) return '';
    $host = preg_replace( '/^www\./', '', strtolower( $parts['host'] ) );
    $port = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
    return $host . $port . rtrim( $parts['path'] ?? '', '/' );
}

function prism_comment_friend( $url ) {
    static $sites = null;
    if ( ! $url ) return '';
    if ( null === $sites ) {
        $sites = [];
        foreach ( prism_friend_links() as $link ) {
            $key = prism_friend_key( $link['url'] );
            if ( '' !== $key ) $sites[ $key ] = $link['name'];
        }
    }
    return $sites[ prism_friend_key( $url ) ] ?? '';
}

// Group URL variants before choosing the most frequent commenter, breaking ties by recency.
function prism_friend_avatar( $url ) {
    global $wpdb;
    static $authors;
    $key = prism_friend_key( $url );
    if ( ! $key || ! get_option( 'show_avatars' ) ) return '';
    if ( ! isset( $authors ) ) {
        $authors = $votes = [];
        $types = array_merge( [ 'post', 'page' ], prism_note_types() );
        $placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT BINARY c.comment_author_url AS url, LOWER(TRIM(c.comment_author_email)) AS email,
                    COUNT(*) AS total, MAX(c.comment_ID) AS latest
             FROM $wpdb->comments c JOIN $wpdb->posts p ON p.ID = c.comment_post_ID
             WHERE c.comment_approved = '1' AND c.comment_type IN ('comment','')
               AND c.comment_author_url <> '' AND c.comment_author_email <> ''
               AND p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ($placeholders)
             GROUP BY BINARY c.comment_author_url, LOWER(TRIM(c.comment_author_email))", $types
        ) );
        foreach ( $rows as $row ) {
            $site = prism_friend_key( $row->url );
            if ( ! $site || ! is_email( $row->email ) ) continue;
            [ $count, $last ] = $votes[ $site ][ $row->email ] ?? [ 0, 0 ];
            $votes[ $site ][ $row->email ] = [ $count + $row->total, max( $last, (int) $row->latest ) ];
        }
        foreach ( $votes as $site => $emails ) {
            $authors[ $site ] = array_search( max( $emails ), $emails, true );
        }
    }
    return isset( $authors[ $key ] ) ? get_avatar_url( $authors[ $key ], [ 'size' => 92, 'default' => '404' ] ) : '';
}

function prism_friend_favicon( $url ) {
    if ( ! is_string( $url ) || ! preg_match( '~^https?://~i', $url ) ) return '';
    $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
    if ( ! str_contains( $host, '.' ) || filter_var( $host, FILTER_VALIDATE_IP ) ||
         preg_match( '/\.(?:local|localhost|internal|test)$/', $host ) ) return '';
    return 'https://favicon.la/' . rawurlencode( $host );
}

function prism_render_footer_friends() {
    if ( ! is_front_page() || is_paged() || get_query_var( 'page' ) > 1 || ! empty( $_GET['show_note'] ) ) return;
    $layout = prism_layouts();
    if ( ! $layout['footer_friends_enabled'] ) return;
    $limit = (int) $layout['footer_friends'];
    $links = prism_friend_links();
    if ( ! $links ) return;
    shuffle( $links );
    $links = array_slice( $links, 0, $limit );
    ?>
    <nav class="foot-friends" aria-label="友情链接">
        <strong><?php echo prism_icon( 'links', 17, false, 'line' ); ?>友情链接</strong>
        <a class="foot-friends-all" href="<?php echo esc_url( get_permalink( prism_friends_page() ) ); ?>">全部友链 <span aria-hidden="true">→</span></a>
        <div class="foot-friend-list">
            <?php foreach ( $links as $link ) :
                $favicon = prism_friend_favicon( $link['url'] );
                $avatar = prism_friend_avatar( $link['url'] );
            ?>
                <a href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="friend noopener noreferrer">
                    <span class="foot-friend-avatar" aria-hidden="true"><?php echo esc_html( wp_html_excerpt( $link['name'], 1 ) ); ?>
                        <?php if ( $avatar || $favicon ) : ?>
                            <img src="<?php echo esc_url( $avatar ?: $favicon ); ?>" alt=""
                                <?php if ( $avatar && $favicon ) : ?>data-fallback="<?php echo esc_url( $favicon ); ?>"<?php endif; ?>
                                width="18" height="18" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                        <?php endif; ?>
                    </span>
                    <span class="foot-friend-name"><?php echo esc_html( $link['name'] ); ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </nav>
    <?php
}

function prism_compact_pageviews( $views ) {
    return $views >= 1000 ? intdiv( (int) $views, 1000 ) . 'K' : number_format_i18n( $views );
}

// Rendering is read-only. Cached HTML and the stats overview share one counter.
function prism_footer_pageviews( &$endpoint = null ) {
    static $snapshot;
    if ( ! isset( $snapshot ) ) {
        $override = apply_filters( 'prism_footer_pageviews', null );
        $track = ! is_preview() && ! is_customize_preview() &&
            ! is_404() && 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' );
        $article = is_singular( 'post' ) && is_post_publicly_viewable( get_queried_object_id() ) && ! post_password_required( get_queried_object_id() )
            ? get_queried_object_id() : 0;
        $site = ! is_numeric( $override ) && prism_layouts()['footer_views'];
        $url = '';
        if ( $track && ( $site || $article ) ) {
            $url = admin_url( 'admin-ajax.php?action=prism_pageview' );
            if ( $article ) $url = add_query_arg( 'article', $article, $url );
            if ( ! $site ) $url = add_query_arg( 'article_only', '1', $url );
        }
        $snapshot = [
            'total' => is_numeric( $override ) ? (int) $override : prism_total_views(),
            'url'   => $url,
        ];
    }
    $endpoint = $snapshot['url'];
    return $snapshot['total'];
}

// About page.
function prism_personalities() {
    return [
        'INTJ' => '建筑师', 'INTP' => '逻辑学家', 'ENTJ' => '指挥官', 'ENTP' => '辩论家',
        'INFJ' => '提倡者', 'INFP' => '调停者', 'ENFJ' => '主人公', 'ENFP' => '竞选者',
        'ISTJ' => '物流师', 'ISFJ' => '守卫者', 'ESTJ' => '总经理', 'ESFJ' => '执政官',
        'ISTP' => '鉴赏家', 'ISFP' => '探险家', 'ESTP' => '企业家', 'ESFP' => '表演者',
    ];
}

function prism_about_date( $value ) {
    if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts ) ) return null;
    if ( ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) return null;
    return new DateTimeImmutable( $value, wp_timezone() );
}

function prism_about_settings() {
    $about = get_theme_mod( 'prism_about' );
    // Use earlier Westlife settings only until Prism saves its own copy, including explicit blanks.
    if ( ! is_array( $about ) ) {
        $about = [
            'bio' => sanitize_textarea_field( get_option( 'author_bio', '' ) ) ?: sanitize_text_field( get_option( 'author_slogan', '' ) ),
            'mbti' => strtoupper( sanitize_text_field( get_option( 'westlife_mbti_code', '' ) ) ),
            'founded' => get_option( 'site_established', '' ),
            'joined' => get_option( 'blog_decade_start', '' ),
        ];
    }
    $about += [ 'bio' => '', 'mbti' => '', 'founded' => '', 'joined' => '' ];
    if ( ! isset( prism_personalities()[ $about['mbti'] ] ) ) $about['mbti'] = '';
    foreach ( [ 'founded', 'joined' ] as $key ) {
        if ( ! prism_about_date( $about[ $key ] ) ) $about[ $key ] = '';
    }
    return $about;
}

function prism_decade_progress( $start, $today ) {
    $end = $start->modify( '+10 years' );
    // A February 29 anniversary falls on February 28 in a non-leap year.
    if ( $end->format( 'm' ) !== $start->format( 'm' ) ) $end = $end->modify( '-1 day' );
    $total = $start->diff( $end )->days;
    $days = $today < $start ? 0 : min( $total, $start->diff( $today )->days );
    $percent = $days === $total ? 100 : min( 99.9, round( 100 * $days / $total, 1 ) );
    return compact( 'end', 'total', 'days', 'percent' );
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
// Glaze inherited P1/Feng counters. Read one historical baseline and keep Prism increments separate.
function prism_total_views() {
    $history = get_option( 'westnote_glaze_total_pageviews', false );
    if ( false === $history ) {
        $history = max( (int) get_option( 'p1_total_pageviews' ), (int) get_option( 'feng_total_pageviews' ) );
    }
    return max( 0, (int) $history ) + (int) get_option( 'prism_total_views', 0 );
}

function prism_article_views( $id ) {
    $history = max( 0, (int) get_post_meta( $id, 'p1_post_views', true ), (int) get_post_meta( $id, '_feng_views', true ) );
    return $history + (int) get_option( 'prism_article_views_' . $id, 0 );
}

// Count pageviews separately from online heartbeats.
function prism_record_views() {
    global $wpdb;
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $pixel = 'GET' === $method && 'image' === ( $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '' );
    $post = 'POST' === $method && '1' === ( $_SERVER['HTTP_X_PRISM_VIEW'] ?? '' );
    if ( ! ( $post || $pixel ) || 'same-origin' !== ( $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin' ) ) {
        wp_send_json_error( null, 403 );
    }
    $site = empty( $_GET['article_only'] ) && prism_layouts()['footer_views'];
    $presence = $site && $post && prism_layouts()['footer_presence'];
    if ( $post && ! empty( $_POST['heartbeat'] ) ) {
        if ( $presence ) wp_send_json_success( prism_presence( false ) );
        wp_die( '', '', [ 'response' => 204 ] );
    }
    $id = absint( $_GET['article'] ?? 0 );
    $article = $id && 'post' === get_post_type( $id ) && is_post_publicly_viewable( $id ) && ! post_password_required( $id );
    if ( ! $site && ! $article ) wp_die( '', '', [ 'response' => 204 ] );
    $today = current_datetime();
    $keys = $site ? [ 'prism_total_views', 'prism_pv_' . $today->format( 'Y-m-d' ) ] : [];
    $article_key = 'prism_article_views_' . $id;
    if ( $article ) $keys[] = $article_key;
    foreach ( $keys as $key ) {
        if ( false === get_option( $key ) ) add_option( $key, 0, '', false );
    }
    $slots = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
    $wpdb->query( $wpdb->prepare(
        "UPDATE $wpdb->options SET option_value = option_value + 1 WHERE option_name IN ($slots)", $keys
    ) );
    foreach ( $keys as $key ) wp_cache_delete( $key, 'options' );
    if ( $pixel ) wp_die( '', '', [ 'response' => 204 ] );
    $result = [];
    if ( $site ) {
        $total = prism_total_views();
        $result = [
            'total'         => number_format_i18n( $total ),
            'total_compact' => prism_compact_pageviews( $total ),
            'wide'          => $total >= 1000000,
        ];
        if ( $presence ) $result += prism_presence( true );
        if ( ! empty( $_POST['traffic'] ) ) $result['traffic'] = prism_stats_traffic( $today );
    }
    if ( $article ) $result['article'] = number_format_i18n( prism_article_views( $id ) );
    wp_send_json_success( $result );
}
add_action( 'deleted_post', static function ( $id, $post ) {
    if ( 'post' === $post->post_type ) delete_option( 'prism_article_views_' . $id );
}, 10, 2 );
add_action( 'wp_ajax_prism_pageview', 'prism_record_views' );
add_action( 'wp_ajax_nopriv_prism_pageview', 'prism_record_views' );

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

// Only read fixed, bounded system files. Hosts may disable /proc or restrict open_basedir.
function prism_probe_linux( &$host, $read ) {
    $info =& $host['info'];
    if ( preg_match( '/^PRETTY_NAME=(.+)$/m', $read( '/etc/os-release' ), $os ) ) {
        $info['系统'] = trim( $os[1], " \t\r\n\"'" );
    }
    if ( preg_match( '/^(?:model name|Hardware|cpu model)\s*:\s*(.+)$/mi', $read( '/proc/cpuinfo' ), $model ) ) {
        $info['处理器'] = trim( $model[1] );
    }
    $stat = $read( '/proc/stat' );
    $cores = preg_match_all( '/^cpu\d+\s/m', $stat );
    if ( $cores ) $info['逻辑核心'] = (string) $cores;
    // Guest times are already included in user and nice. Compare totals between requests.
    if ( preg_match( '/^cpu[ \t]+([0-9 \t]+)/', $stat, $cpu ) ) {
        $ticks = array_slice( preg_split( '/\s+/', trim( $cpu[1] ) ), 0, 8 );
        if ( count( $ticks ) >= 4 ) $host['cpu'] = [ 'total' => array_sum( $ticks ), 'idle' => $ticks[3] + ( $ticks[4] ?? 0 ) ];
    }
    preg_match_all( '/^(MemTotal|MemAvailable|SwapTotal|SwapFree):\s+(\d+) kB/m', $read( '/proc/meminfo' ), $matches );
    $mem = array_combine( $matches[1], $matches[2] );
    foreach ( [ 'memory' => [ 'MemTotal', 'MemAvailable' ], 'swap' => [ 'SwapTotal', 'SwapFree' ] ] as $name => [ $total, $free ] ) {
        if ( isset( $mem[ $total ], $mem[ $free ] ) && $mem[ $total ] > 0 && $mem[ $free ] <= $mem[ $total ] ) {
            $host[ $name ] = [ 'total' => $mem[ $total ] * 1024, 'used' => ( $mem[ $total ] - $mem[ $free ] ) * 1024 ];
        }
    }
    $uptime = (int) $read( '/proc/uptime' );
    if ( $uptime > 0 ) $info['连续运行'] = floor( $uptime / DAY_IN_SECONDS ) . ' 天 ' . gmdate( 'H 小时 i 分', $uptime );
    foreach ( explode( "\n", $read( '/proc/net/dev' ) ) as $line ) {
        if ( ! str_contains( $line, ':' ) ) continue;
        [ $device, $fields ] = explode( ':', $line, 2 );
        $values = preg_split( '/\s+/', trim( $fields ) );
        if ( 'lo' === trim( $device ) || ! isset( $values[8] ) || ! is_numeric( $values[0] ) || ! is_numeric( $values[8] ) ) continue;
        $host['network'] ??= [ 'rx' => 0, 'tx' => 0 ];
        $host['network']['rx'] += $values[0];
        $host['network']['tx'] += $values[8];
    }
}

// Never include host telemetry in cacheable HTML or in the public probe response.
function prism_probe_host() {
    global $wpdb;
    $virtual = 'Unknown' === PHP_OS_FAMILY;
    $info = [
        '系统' => $virtual ? PHP_OS . ' · 模拟环境' : PHP_OS_FAMILY,
        'Web 服务器' => sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ?? '' ) ) ?: '未提供',
        'PHP' => PHP_VERSION . ' · ' . PHP_SAPI,
        'WordPress' => get_bloginfo( 'version' ),
        '数据库' => is_callable( [ $wpdb, 'db_server_info' ] ) ? $wpdb->db_server_info() : '未提供',
        'PHP 峰值内存' => size_format( memory_get_peak_usage( true ), 1 ),
        '上传上限' => size_format( wp_max_upload_size() ),
    ];
    if ( function_exists( 'ini_get' ) ) $info['PHP 内存上限'] = '-1' === ini_get( 'memory_limit' ) ? '不限' : ini_get( 'memory_limit' );
    $host = [ 'info' => $info ];
    // PHP-WASM may emulate POSIX calls with constants unrelated to the actual host.
    if ( $virtual ) return $host;
    if ( function_exists( 'php_uname' ) ) $host['info']['内核与架构'] = php_uname( 'r' ) . ' · ' . php_uname( 'm' );
    $load = function_exists( 'sys_getloadavg' ) ? @sys_getloadavg() : false;
    if ( is_array( $load ) && count( $load ) === 3 && min( $load ) >= 0 ) {
        $host['info']['负载 · 1 / 5 / 15 分钟'] = implode( ' / ', array_map( static fn( $n ) => number_format( $n, 2 ), $load ) );
    }
    if ( function_exists( 'disk_total_space' ) && function_exists( 'disk_free_space' ) ) {
        $total = @disk_total_space( ABSPATH );
        $free = @disk_free_space( ABSPATH );
        if ( $total > 0 && false !== $free && $free >= 0 && $free <= $total ) {
            $host['disk'] = [ 'used' => $total - $free, 'total' => $total ];
        }
    }
    if ( 'Linux' === PHP_OS_FAMILY && function_exists( 'file_get_contents' ) ) {
        prism_probe_linux( $host, static fn( $path ) => (string) @file_get_contents( $path, false, null, 0, 65536 ) );
    }
    $host['at'] = microtime( true );
    return $host;
}

function prism_stats_probe() {
    global $wpdb;
    $page = get_post( absint( $_POST['page_id'] ?? 0 ) );
    if ( ! $page || 'page' !== $page->post_type || 'page-templates/stats.php' !== get_page_template_slug( $page ) ||
         ( ! is_post_publicly_viewable( $page ) && ! current_user_can( 'read_post', $page->ID ) ) || post_password_required( $page ) ) {
        wp_send_json_error( null, 403 );
    }
    $admin = current_user_can( 'manage_options' ) && check_ajax_referer( 'prism_probe_host', 'nonce', false );
    if ( isset( $_POST['transfer'] ) ) {
        if ( ! $admin ) wp_send_json_error( null, 403 );
        // Fixed size, no file upload, storage or external speed-test service.
        $bytes = 512 * KB_IN_BYTES;
        if ( 'upload' === $_POST['transfer'] && is_string( $_POST['payload'] ?? null ) && strlen( $_POST['payload'] ) === $bytes ) {
            wp_send_json_success( [ 'bytes' => $bytes ] );
        }
        if ( 'download' === $_POST['transfer'] && function_exists( 'random_bytes' ) ) {
            nocache_headers();
            header( 'Content-Type: application/octet-stream' );
            echo random_bytes( $bytes );
            exit;
        }
        wp_send_json_error( null, 400 );
    }
    $start = microtime( true );
    $ok = 1 === (int) $wpdb->get_var( 'SELECT 1' );
    $result = [ 'db' => $ok ? round( ( microtime( true ) - $start ) * 1000, 2 ) : null ];
    if ( $admin ) $result['host'] = prism_probe_host();
    wp_send_json_success( $result );
}
add_action( 'wp_ajax_prism_stats_probe', 'prism_stats_probe' );
add_action( 'wp_ajax_nopriv_prism_stats_probe', 'prism_stats_probe' );

// Logo.
function prism_logo_avatar( $id ) {
    $user = $id ? get_userdata( $id ) : false;
    if ( ! $user || ! in_array( 'administrator', $user->roles, true ) ) return '';
    // Respect avatar providers that filter get_avatar() rather than get_avatar_url().
    $avatar = new WP_HTML_Tag_Processor( (string) get_avatar( $user->ID, 128 ) );
    return $avatar->next_tag( 'img' ) ? esc_url_raw( (string) $avatar->get_attribute( 'src' ), [ 'http', 'https' ] ) : '';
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
    function prism_logo_modes() {
        return [ 'image' => '自定义 Logo', 'title' => '站点标题', 'avatar' => '个人头像' ];
    }

    function prism_logo_fields( $data ) {
        $logo = array_intersect_key( prism_layouts(), array_flip( [ 'logo_mode', 'logo_image', 'logo_user' ] ) );
        if ( ! isset( $data['logo_mode'] ) ) return $logo;
        $mode = $data['logo_mode'];
        if ( ! is_string( $mode ) || ! isset( prism_logo_modes()[ $mode ] ) ) return new WP_Error( 'mode', '请选择站点标识。' );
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
                <div class="logo-preview" aria-label="导航栏预览">
                    <?php prism_default_logo(); ?>
                    <img width="35" height="35" alt="Logo 预览" referrerpolicy="no-referrer" hidden>
                    <span><?php echo esc_html( get_bloginfo( 'name' ) ?: '首页' ); ?></span>
                </div>
                <div>
                    <fieldset class="layout-choices">
                        <legend>显示方式</legend>
                        <?php foreach ( prism_logo_modes() as $key => $label ) : ?>
                            <label><input type="radio" name="logo_mode" value="<?php echo esc_attr( $key ); ?>" <?php checked( $layout['logo_mode'], $key ); ?>><?php echo esc_html( $label ); ?></label>
                        <?php endforeach; ?>
                    </fieldset>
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
            <p>页头只显示所选的一项。切换时保留已保存的图片和头像设置。图片和头像会居中裁成圆形，建议使用 256 × 256 像素的正方形图片。新上传的 JPG 和静态 PNG 自动转为 WebP，填写网址时保留原图。</p>
        </section>
        <?php
    }
}
