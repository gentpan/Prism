<?php
defined( 'ABSPATH' ) || exit;

// WordPress has already checked for more specific templates in the child theme.
if ( is_404() ) {
    prism_render( '404' );
} elseif ( is_home() ) {
    prism_render( 'home' );
} elseif ( is_page() ) {
    $slug = prism_page_template();
    prism_render( isset( PRISM_PAGE_TEMPLATES[ $slug ] ) ? substr( $slug, 0, -4 ) : 'page' );
} elseif ( is_singular() ) {
    prism_render( 'single' );
} else {
    prism_render( 'index' );
}
