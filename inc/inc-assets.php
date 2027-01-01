<?php
defined( 'ABSPATH' ) || exit;

function prism_page_styles( ...$extra ) {
    foreach ( array_merge( [ 'archives', 'showcase' ], $extra ) as $sheet ) {
        $file = "assets/css/$sheet.css";
        wp_enqueue_style( "prism-$sheet", get_theme_file_uri( $file ), [ 'prism' ], filemtime( get_theme_file_path( $file ) ) );
    }
}

function prism_submit_assets() {
    $css = 'assets/css/submit.css';
    $js  = 'assets/js/submit.js';
    wp_enqueue_style( 'prism-submit', get_theme_file_uri( $css ), [], filemtime( get_theme_file_path( $css ) ) );
    wp_enqueue_script( 'prism-submit', get_theme_file_uri( $js ), [], filemtime( get_theme_file_path( $js ) ), true );
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
    $screen = get_current_screen();
    if ( 'nav-menus.php' === $hook
        || ( in_array( $hook, [ 'edit-tags.php', 'term.php' ], true ) && 'category' === $screen->taxonomy )
        || ( 'upload.php' === $hook && prism_bulk_webp_allowed() ) ) {
        prism_submit_assets();
    } elseif ( in_array( $hook, [ 'post.php', 'post-new.php' ], true ) && 'prism_note' === $screen->post_type ) {
        prism_submit_assets();
    }
} );
add_action( 'customize_controls_enqueue_scripts', 'prism_submit_assets' );

add_action( 'wp_enqueue_scripts', function () {
    wp_enqueue_style( 'prism-glass', get_theme_file_uri( 'assets/css/glass.css' ), [], filemtime( get_theme_file_path( 'assets/css/glass.css' ) ) );
    wp_enqueue_style( 'prism-toast', get_theme_file_uri( 'assets/css/original-toast.css' ), [], filemtime( get_theme_file_path( 'assets/css/original-toast.css' ) ) );
    wp_enqueue_style( 'prism', get_stylesheet_uri(), [ 'prism-glass', 'prism-toast' ], filemtime( get_stylesheet_directory() . '/style.css' ) );
    wp_enqueue_script( 'prism', get_theme_file_uri( 'assets/js/prism.js' ), [], filemtime( get_theme_file_path( 'assets/js/prism.js' ) ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
    if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
        wp_enqueue_script( 'comment-reply' );
    }
} );

add_filter( 'wp_preload_resources', function ( $resources ) {
    $script = 'assets/js/prism.js';
    $resources[] = [
        'href' => add_query_arg( 'ver', filemtime( get_theme_file_path( $script ) ), get_theme_file_uri( $script ) ),
        'as'   => 'script',
    ];
    return $resources;
} );
