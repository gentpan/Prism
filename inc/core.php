<?php
defined( 'ABSPATH' ) || exit;

// Setup.
add_action( 'after_setup_theme', function () {
    add_theme_support( 'title-tag' );
    add_theme_support( 'automatic-feed-links' );
    add_theme_support( 'post-thumbnails' );
    add_theme_support( 'responsive-embeds' );
    add_theme_support( 'wp-block-styles' );
    add_theme_support( 'html5', [ 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ] );
    register_nav_menu( 'primary', '主导航' );
} );


// Select variants in the block editor without adding custom shortcodes.
add_action( 'init', static function () {
    foreach ( [
        'core/quote' => [ 'prism-line' => '蓝色竖线', 'prism-paper' => '灰底摘录' ],
        'core/button' => [ 'prism-download' => '下载按钮' ],
        'core/code' => [ 'prism-dark' => '深色代码' ],
    ] as $block => $styles ) {
        foreach ( $styles as $name => $label ) register_block_style( $block, compact( 'name', 'label' ) );
    }
} );

// Render existing page assignments without changing the site's stored templates.
const PRISM_TEMPLATE_ALIASES = [
    'archive-list.php' => 'page-templates/archives.php',
    'pages/about.php' => 'page-templates/about.php',
    'pages/friends.php' => 'page-templates/friends.php',
    'pages/subscriptions.php' => 'page-templates/subscriptions.php',
    'page-templates/talks.php' => 'page-templates/notes.php',
];
function prism_page_template( $page = null ) {
    $slug = get_page_template_slug( $page );
    return PRISM_TEMPLATE_ALIASES[ $slug ] ?? $slug;
}
add_filter( 'page_template_hierarchy', function ( $templates ) {
    $slug = get_page_template_slug();
    if ( isset( PRISM_TEMPLATE_ALIASES[ $slug ] ) ) array_splice( $templates, 1, 0, [ PRISM_TEMPLATE_ALIASES[ $slug ] ] );
    return $templates;
} );

// Route cached paths from older installations without touching plugin or child templates.
add_filter( 'template_include', static function ( $template ) {
    $base = get_template_directory() . '/';
    if ( ! is_string( $template ) || ! str_starts_with( $template, $base ) ) return $template;
    $file = substr( $template, strlen( $base ) );
    $former = [ 'archive.php', 'category.php', 'date.php', 'search.php', 'tag.php' ];
    if ( PRISM_PACKED ) {
        if ( isset( PRISM_PAGE_TEMPLATES[ $file ] ) ) return $base . 'index.php';
        $former = array_merge( $former, [ '404.php', 'home.php', 'page.php', 'single.php' ] );
    }
    return in_array( $file, $former, true ) ? $base . 'index.php' : $template;
}, 1 );

// Assets.
function prism_page_styles( ...$extra ) {
    if ( PRISM_PACKED ) return;
    $sheets = [ 'archives' ] === $extra ? $extra : array_merge( [ 'archives', 'showcase' ], $extra );
    foreach ( $sheets as $sheet ) {
        $file = "assets/css/$sheet.css";
        wp_enqueue_style( "prism-$sheet", get_theme_file_uri( $file ), [ 'prism' ], filemtime( get_theme_file_path( $file ) ) );
    }
}

// Share the same handle across settings, media and the native editors.
function prism_admin_assets( $dependencies = [] ) {
    $css = 'assets/admin.min.css';
    $js = 'assets/admin.min.js';
    wp_enqueue_style( 'prism-admin', get_theme_file_uri( $css ), [], filemtime( get_theme_file_path( $css ) ) );
    wp_enqueue_script( 'prism-admin', get_theme_file_uri( $js ), $dependencies, filemtime( get_theme_file_path( $js ) ), true );
}

add_action( 'customize_controls_enqueue_scripts', 'prism_admin_assets', 10, 0 );

// Include native upload screens and editors even without a Prism settings panel.
add_action( 'admin_enqueue_scripts', static function ( $hook ) {
    if ( ! current_user_can( 'upload_files' ) ) return;
    if ( in_array( $hook, [
        'post.php', 'post-new.php', 'media-new.php', 'media-upload.php', 'upload.php',
        'options-general.php', 'widgets.php', 'site-editor.php',
    ], true ) ) prism_admin_assets();
}, 30 );

add_action( 'wp_enqueue_scripts', function () {
    // The same document can open comments or show a new visitor after a PJAX visit.
    wp_enqueue_style( 'prism-flags', 'https://flagcdn.io/css/flag-icons.min.css', [], null );
    if ( PRISM_PACKED ) {
        wp_enqueue_style( 'prism', get_parent_theme_file_uri( 'style.css' ), [], filemtime( get_parent_theme_file_path( 'style.css' ) ) );
        if ( is_child_theme() ) wp_enqueue_style( 'prism-child', get_stylesheet_uri(), [ 'prism' ], filemtime( get_stylesheet_directory() . '/style.css' ) );
    } else {
        wp_enqueue_style( 'prism-glass', get_theme_file_uri( 'assets/css/glass.css' ), [], filemtime( get_theme_file_path( 'assets/css/glass.css' ) ) );
        wp_enqueue_style( 'prism-toast', get_theme_file_uri( 'assets/css/original-toast.css' ), [], filemtime( get_theme_file_path( 'assets/css/original-toast.css' ) ) );
        wp_enqueue_style( 'prism', get_stylesheet_uri(), [ 'prism-glass', 'prism-toast' ], filemtime( get_stylesheet_directory() . '/style.css' ) );
    }
    $script = PRISM_PACKED ? 'assets/prism.min.js' : 'assets/js/prism.js';
    wp_enqueue_script( 'prism', get_theme_file_uri( $script ), [], filemtime( get_theme_file_path( $script ) ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
    if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
        wp_enqueue_script( 'comment-reply' );
    }
} );

add_filter( 'wp_preload_resources', function ( $resources ) {
    $script = PRISM_PACKED ? 'assets/prism.min.js' : 'assets/js/prism.js';
    $resources[] = [
        'href' => add_query_arg( 'ver', filemtime( get_theme_file_path( $script ) ), get_theme_file_uri( $script ) ),
        'as'   => 'script',
    ];
    return $resources;
} );

// Template tags.
// A custom home URL can have WordPress's current class but no current flag on page 2+.
add_filter( 'wp_nav_menu_objects', static function ( $items, $args ) {
    if ( 'primary' === ( $args->theme_location ?? '' ) && is_home() && is_paged() ) {
        foreach ( $items as $item ) {
            if ( in_array( 'current-menu-item', (array) $item->classes, true ) ) {
                $item->current = true;
            }
        }
    }
    return $items;
}, 10, 2 );

function prism_navigation() {
    if ( has_nav_menu( 'primary' ) ) {
        wp_nav_menu( [ 'theme_location' => 'primary', 'container' => false, 'depth' => 1, 'fallback_cb' => false ] );
        return;
    }
    $url = get_option( 'page_for_posts' ) ? get_permalink( get_option( 'page_for_posts' ) ) : home_url( '/' );
    printf( '<a href="%s"%s>%s首页</a>', esc_url( $url ), is_home() ? ' aria-current="page"' : '', prism_navigation_icon( '首页', [ 'xf-home' ], is_home() ) );
    foreach ( get_pages( [ 'parent' => 0, 'sort_column' => 'menu_order,post_title', 'exclude' => [ (int) get_option( 'page_for_posts' ) ] ] ) as $page ) {
        $current = is_page( $page );
        printf( '<a href="%s"%s>%s</a>', esc_url( get_permalink( $page ) ), $current ? ' aria-current="page"' : '', prism_navigation_icon( $page->post_title, [], $current ) . esc_html( $page->post_title ) );
    }
}

function prism_meta() {
    $categories = get_the_category();
    if ( $categories ) {
        echo '<span>' . prism_category_icon( $categories[0]->term_id ) . esc_html( $categories[0]->name ) . '</span>';
    }
    printf( '<time datetime="%s">%s</time>', esc_attr( get_the_date( DATE_W3C ) ), esc_html( get_the_date( 'Y.m.d' ) ) );
}

function prism_title() {
    $title = get_the_title();
    return $title !== '' ? $title : '无标题';
}

function prism_article_categories() {
    foreach ( get_the_category() as $term ) {
        printf( '<a href="%s" rel="category tag">%s%s</a>', esc_url( get_category_link( $term ) ), prism_category_icon( $term->term_id ), esc_html( $term->name ) );
    }
}

// Render the initial frame with the page, even before the deferred controls load.
function prism_post_heading() {
    $title = html_entity_decode( prism_title(), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    $length = preg_match_all( '/\X/u', $title, $matches );
    if ( ! $length || $length > 80 ) {
        echo '<h1>' . esc_html( prism_title() ) . '</h1>';
        return;
    }
    $step = min( 24, 400 / $length );
    printf( '<h1 aria-label="%s">', esc_attr( $title ) );
    foreach ( $matches[0] as $index => $char ) {
        printf( '<span aria-hidden="true" style="--delay:%dms">%s</span>', round( $index * $step ), esc_html( $char ) );
    }
    echo '</h1>';
}

// Pagination.
function prism_pagination( $comments = false ) {
    global $wp_query;
    if ( $comments && ! get_option( 'page_comments' ) ) return;
    $total = $comments ? get_comment_pages_count() : (int) $wp_query->max_num_pages;
    if ( $total < 2 ) return;

    $page = max( 1, (int) get_query_var( $comments ? 'cpage' : 'paged' ) );
    $args = [
        'total'        => $total,
        'current'      => $page,
        'type'         => 'plain',
        'mid_size'     => 1,
        'prev_text'    => '<span>上一页</span>',
        'next_text'    => '<span>下一页</span>',
        'add_fragment' => $comments ? '#discussion' : '',
        'echo'         => false,
    ];
    $links = $comments ? paginate_comments_links( $args ) : paginate_links( $args );
    if ( ! $links ) return;
    ?>
    <nav class="prism-pages prism-ui" aria-label="<?php echo $comments ? '评论分页' : '文章分页'; ?>">
        <div class="page-track">
            <?php if ( $page === 1 ) : ?><span class="prev page-numbers" aria-hidden="true"></span><?php endif; ?>
            <?php echo wp_kses_post( $links ); ?>
            <?php if ( $page === $total ) : ?><span class="next page-numbers" aria-hidden="true"></span><?php endif; ?>
        </div>
    </nav>
    <?php
}

// Random.
// Choose at click time so cached page headers still lead to different posts.
function prism_random_link() {
    $args = [ 'prism_random' => 1 ];
    if ( is_singular( 'post' ) ) {
        $args['prism_from'] = get_queried_object_id();
    }
    return add_query_arg( $args, home_url( '/' ) );
}

add_action( 'template_redirect', function () {
    if ( ! isset( $_GET['prism_random'] ) || '1' !== $_GET['prism_random'] ) {
        return;
    }

    $from = isset( $_GET['prism_from'] ) ? absint( $_GET['prism_from'] ) : 0;
    $posts = get_posts( [
        'post_type'        => 'post',
        'post_status'      => 'publish',
        'has_password'     => false,
        'numberposts'      => 1,
        'exclude'          => $from ? [ $from ] : [],
        'orderby'          => 'rand',
        'fields'           => 'ids',
        'suppress_filters' => false,
        'cache_results'    => false,
    ] );

    nocache_headers();
    wp_safe_redirect( $posts ? get_permalink( $posts[0] ) : home_url( '/' ), 302 );
    exit;
}, 5 );
