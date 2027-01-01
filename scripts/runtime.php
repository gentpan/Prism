<?php
defined( 'ABSPATH' ) || exit;

// The first line indexes byte ranges. Never load the full library into the page.
function prism_art( $key ) {
    static $file, $index, $cache = [];
    if ( isset( $cache[ $key ] ) ) return $cache[ $key ];
    if ( ! isset( $index ) ) {
        $file = fopen( get_parent_theme_file_path( 'assets/icons.pack' ), 'rb' );
        $index = $file ? json_decode( fgets( $file ), true ) : [];
        $index['base'] = $file ? ftell( $file ) : 0;
    }
    if ( ! isset( $index[ $key ] ) ) return '';
    [ $offset, $size ] = $index[ $key ];
    if ( fseek( $file, $index['base'] + $offset ) ) return '';
    return $cache[ $key ] = stream_get_contents( $file, $size );
}

function prism_art_uri( $key ) {
    return 'data:image/svg+xml;base64,' . base64_encode( prism_art( $key ) );
}

// Keep the original slugs in post meta, REST responses and both page editors.
add_filter( 'theme_page_templates', static function ( $templates ) {
    return $templates + PRISM_PAGE_TEMPLATES;
} );

// Route cached paths from older installations without touching plugin or child templates.
add_filter( 'template_include', static function ( $template ) {
    $base = get_template_directory() . '/';
    if ( ! is_string( $template ) || ! str_starts_with( $template, $base ) ) return $template;
    $file = substr( $template, strlen( $base ) );
    $former = [ '404.php', 'archive.php', 'category.php', 'date.php', 'home.php', 'page.php', 'search.php', 'single.php', 'tag.php' ];
    return isset( PRISM_PAGE_TEMPLATES[ $file ] ) || in_array( $file, $former, true ) ? $base . 'index.php' : $template;
}, 1 );

function prism_search_form() {
    if ( is_child_theme() && is_file( get_stylesheet_directory() . '/searchform.php' ) ) {
        get_search_form();
        return;
    }
    $args = [ 'echo' => true, 'aria_label' => '' ];
    do_action( 'pre_get_search_form', $args );
    $args = apply_filters( 'search_form_args', $args );
    ob_start();
    prism_render( 'searchform', $args );
    $form = ob_get_clean();
    echo apply_filters( 'get_search_form', $form, $args ) ?? $form;
}

function prism_part( $slug, $name = null, $args = [] ) {
    // Do not look for removed files in the parent directory. Some workers
    // still cache positive file lookups during a rolling theme update.
    do_action( "get_template_part_{$slug}", $slug, $name, $args );
    $name = (string) $name;
    $views = '' === $name ? [ $slug ] : [ "$slug-$name", $slug ];
    $files = array_map( static fn( $view ) => "$view.php", $views );
    do_action( 'get_template_part', $slug, $name, $files, $args );
    foreach ( $views as $view ) {
        if ( is_child_theme() ) {
            $file = get_stylesheet_directory() . "/$view.php";
            if ( is_file( $file ) ) {
                load_template( $file, false, $args );
                return;
            }
        }
        if ( prism_render( $view, $args ) ) return;
    }
}

// The editor may request only catalogued artwork, never an arbitrary pack key.
add_action( 'wp_ajax_prism_picker', static function () {
    check_ajax_referer( 'prism_picker', 'nonce' );
    $keys = $_POST['keys'] ?? '';
    if ( ! is_string( $keys ) || strlen( $keys ) > 32000 ) wp_send_json_error( null, 400 );
    $items = [];
    $names = prism_icon_names();
    foreach ( explode( ',', $keys ) as $key ) {
        if ( preg_match( '~^xf-([a-z0-9-]+)/(line|solid|glass)$~D', $key, $matches ) && isset( $names[ $matches[1] ] ) ) {
            $items[ $key ] = prism_art_uri( $matches[2] . '/' . $matches[1] );
        }
    }
    wp_send_json( $items );
} );
