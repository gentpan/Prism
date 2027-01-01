<?php
defined( 'ABSPATH' ) || exit;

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

// Public narration tracks live outside the theme so an update never removes them.
function prism_article_audio() {
    if ( ! is_post_publicly_viewable() || get_post_field( 'post_password' ) ) return '';
    $id = get_the_ID();
    $dir = '/prism-voices/' . $id . '/';
    $key = prism_speech_choice();
    $job = prism_speech_job( $id );
    $path = $dir . $key . '.mp3';
    if ( $job && in_array( $key, $job['voices'], true ) ) {
        $auto = $dir . 'auto-' . $job['token'] . '-' . $key . '.mp3';
        if ( is_file( WP_CONTENT_DIR . $auto ) ) $path = $auto;
    }
    if ( ! is_file( WP_CONTENT_DIR . $path ) ) return '';
    return add_query_arg( 'v', filemtime( WP_CONTENT_DIR . $path ), content_url( $path ) );
}
