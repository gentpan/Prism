<?php
defined( 'ABSPATH' ) || exit;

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
