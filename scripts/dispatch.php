<?php
defined( 'ABSPATH' ) || exit;

// WordPress has already checked for more specific templates in the child theme.
if ( is_404() ) {
    prism_render( '404' );
} elseif ( is_search() || is_category() || is_tag() || is_date() ) {
    prism_part( 'template-parts/listing' );
} elseif ( is_home() ) {
    prism_render( 'home' );
} elseif ( is_page() ) {
    $slug = get_page_template_slug();
    if ( 'archive-list.php' === $slug ) $slug = 'page-templates/archives.php';
    prism_render( isset( PRISM_PAGE_TEMPLATES[ $slug ] ) ? substr( $slug, 0, -4 ) : 'page' );
} elseif ( is_singular() ) {
    prism_render( 'single' );
} else {
    prism_render( 'index' );
}
