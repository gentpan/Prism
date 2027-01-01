<?php
defined( 'ABSPATH' ) || exit;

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
