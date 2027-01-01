<?php
defined( 'ABSPATH' ) || exit;

add_action( 'after_setup_theme', function () {
    add_theme_support( 'title-tag' );
    add_theme_support( 'automatic-feed-links' );
    add_theme_support( 'post-thumbnails' );
    add_theme_support( 'responsive-embeds' );
    add_theme_support( 'wp-block-styles' );
    add_theme_support( 'html5', [ 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ] );
    register_nav_menu( 'primary', '主导航' );
} );


// Keep the archive template assigned by earlier Prism previews.
add_filter( 'page_template_hierarchy', function ( $templates ) {
    if ( 'archive-list.php' === get_page_template_slug() ) {
        array_unshift( $templates, 'page-templates/archives.php' );
    }
    return $templates;
} );
