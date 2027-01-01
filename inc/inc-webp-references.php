<?php
defined( 'ABSPATH' ) || exit;

// Match only URLs belonging to this upload directory. Queries and fragments stay intact.
function prism_webp_replace_urls( $value, $paths, $depth = 0 ) {
    if ( $depth > 32 ) return $value;
    if ( is_array( $value ) ) {
        foreach ( $value as $key => $item ) $value[ $key ] = prism_webp_replace_urls( $item, $paths, $depth + 1 );
        return $value;
    }
    if ( ! is_string( $value ) || ! $value ) return $value;
    if ( is_serialized( $value ) ) {
        // Never run object hydration hooks or replace bytes inside serialized lengths.
        if ( preg_match( '/(?:^|[;{])(?:O|C|R|r):\d+[:;]/', $value ) ) return $value;
        $data = @unserialize( $value, [ 'allowed_classes' => false, 'max_depth' => 32 ] );
        if ( ( ! is_array( $data ) && ! is_string( $data ) ) || serialize( $data ) !== $value ) return $value;
        return serialize( prism_webp_replace_urls( $data, $paths, $depth + 1 ) );
    }

    static $pattern;
    if ( ! $pattern ) {
        $base = trailingslashit( wp_get_upload_dir()['baseurl'] );
        $absolute = preg_quote( preg_replace( '~^https?:~i', '', $base ), '~' );
        $relative = preg_quote( wp_parse_url( $base, PHP_URL_PATH ), '~' );
        $prefix = str_replace( '/', '\\\\?/', '(?:(?:https?:)?' . $absolute . '|' . $relative . ')' );
        $pattern = '~(?<![\w./:@%+-])(' . $prefix . ')([^\s"\'<>?#]+?\.(?:jpe?g|png))(?=$|[\s"\'<>?#),\]\\\\])~i';
    }
    return preg_replace_callback( $pattern, static function ( $matches ) use ( $paths ) {
        $path = str_replace( '\/', '/', $matches[2] );
        $next = $paths[ $path ] ?? null;
        if ( ! $next && isset( $paths[ rawurldecode( $path ) ] ) ) {
            $next = implode( '/', array_map( 'rawurlencode', explode( '/', $paths[ rawurldecode( $path ) ] ) ) );
        }
        if ( ! $next ) return $matches[0];
        if ( str_contains( $matches[0], '\/' ) ) $next = str_replace( '/', '\/', $next );
        return $matches[1] . $next;
    }, $value ) ?? $value;
}

// Include revisions so restoring a draft never restores an obsolete image URL. GUIDs stay immutable.
function prism_webp_reference_sources( $verify ) {
    global $wpdb;
    $sources = [
        [ $wpdb->posts, 'ID', 'ID', [ 'post_content', 'post_excerpt', 'post_content_filtered' ], '1=1', 'post' ],
        [ $wpdb->postmeta, 'meta_id', 'post_id', [ 'meta_value' ], $verify ? '1=1' : "meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes')", 'post_meta' ],
        [ $wpdb->termmeta, 'meta_id', 'term_id', [ 'meta_value' ], '1=1', 'term_meta' ],
        [ $wpdb->term_taxonomy, 'term_taxonomy_id', 'term_taxonomy_id', [ 'description' ], '1=1', 'terms' ],
        [ $wpdb->options, 'option_id', 'option_name', [ 'option_value' ],
            $verify ? "option_name NOT IN ('prism_webp_pending','prism_webp_retained') AND option_name NOT LIKE '_transient_%' AND option_name NOT LIKE '_site_transient_%'" :
            "(option_name LIKE 'theme_mods_%' OR option_name LIKE 'widget_%' OR option_name LIKE 'prism_%') AND option_name NOT IN ('prism_webp_pending','prism_webp_retained')", 'options' ],
        [ $wpdb->comments, 'comment_ID', 'comment_ID', [ 'comment_content', 'comment_author_url' ], '1=1', 'comment' ],
        [ $wpdb->links, 'link_id', 'link_id', [ 'link_image', 'link_description', 'link_url' ], '1=1', 'bookmark' ],
    ];
    if ( $verify ) {
        $sources[] = [ $wpdb->usermeta, 'umeta_id', 'user_id', [ 'meta_value' ], '1=1', 'user_meta' ];
        $sources[] = [ $wpdb->commentmeta, 'meta_id', 'comment_id', [ 'meta_value' ], '1=1', 'comment_meta' ];
    }
    return $sources;
}

function prism_webp_clear_reference_cache( $group, $id ) {
    switch ( $group ) {
        case 'post': clean_post_cache( $id ); break;
        case 'comment': clean_comment_cache( $id ); break;
        case 'bookmark': clean_bookmark_cache( $id ); break;
        case 'terms': clean_term_cache( $id, '', false ); break;
        case 'options':
            wp_cache_delete( 'alloptions', 'options' );
            wp_cache_delete( $id, 'options' );
            break;
        default: wp_cache_delete( $id, $group );
    }
}

function prism_webp_rewrite_batch( $job ) {
    global $wpdb;
    $verify = ! empty( $job['verify'] );
    $owners = [];
    $paths = [];
    foreach ( $job['paths'] as $id => $files ) {
        if ( $verify ) {
            foreach ( $files as $old => $new ) $owners[ wp_basename( $old ) ][] = $id;
            continue;
        }
        if ( 'image/webp' !== get_post_mime_type( $id ) ) continue;
        // A paused job may resume after the attachment was edited or removed.
        if ( ! in_array( get_post_meta( $id, '_wp_attached_file', true ), $files, true ) ) continue;
        foreach ( $files as $old => $new ) {
            $target = path_join( wp_get_upload_dir()['basedir'], $new );
            if ( ! is_file( $target ) || ! is_readable( $target ) || 'image/webp' !== wp_get_image_mime( $target ) ) continue 2;
        }
        $paths += $files;
    }
    $sources = prism_webp_reference_sources( $verify );
    $index = $job['table'] ?? 0;
    $after = (int) ( $job['after'] ?? 0 );
    $changed = 0;
    $start = microtime( true );
    do {
        [ $table, $key, $owner, $fields, $scope, $cache ] = $sources[ $index ];
        $columns = implode( ', ', array_unique( array_merge( [ $key, $owner ], $fields ) ) );
        $conditions = [];
        foreach ( $fields as $field ) {
            $conditions[] = "($field LIKE '%.jp%' OR $field LIKE '%.png%')";
            if ( $verify ) $conditions[] = "($field LIKE '%2ejp%' OR $field LIKE '%2epng%')";
        }
        $where = implode( ' OR ', $conditions );
        $rows = $wpdb->get_results( "SELECT $columns FROM $table WHERE $key > $after AND $scope AND ($where) ORDER BY $key LIMIT 100", ARRAY_A );
        if ( $wpdb->last_error ) throw new RuntimeException( $wpdb->last_error );
        foreach ( $rows as $row ) {
            $after = (int) $row[ $key ];
            $updates = [];
            $match = [ $key => $after ];
            foreach ( $fields as $field ) {
                if ( $verify ) {
                    prism_webp_check_references( $row[ $field ], $owners, $job['blocked'] );
                    continue;
                }
                $next = prism_webp_replace_urls( $row[ $field ], $paths );
                if ( $next === $row[ $field ] ) continue;
                $updates[ $field ] = $next;
                $match[ $field ] = $row[ $field ];
            }
            if ( ! $updates ) continue;
            // Compare original content before writing, so a simultaneous edit wins.
            if ( ! $wpdb->update( $table, $updates, $match ) ) {
                throw new RuntimeException( $wpdb->last_error ?: 'Content changed while updating image references.' );
            }
            prism_webp_clear_reference_cache( $cache, $row[ $owner ] );
            ++$changed;
        }
        if ( count( $rows ) < 100 ) {
            ++$index;
            $after = 0;
        }
    } while ( isset( $sources[ $index ] ) && microtime( true ) - $start < 2 );

    $result = [ 'references' => $changed, 'checking' => $verify ];
    if ( ! isset( $sources[ $index ] ) && $verify ) {
        $result += prism_webp_finish_cleanup( $job );
        if ( ! delete_option( 'prism_webp_pending' ) ) throw new RuntimeException( 'Could not clear completed queue.' );
    } else {
        if ( ! isset( $sources[ $index ] ) ) {
            $job['verify'] = true;
            $job['blocked'] = [];
            $index = 0;
        }
        $job['table'] = $index;
        $job['after'] = $after;
        if ( ! update_option( 'prism_webp_pending', $job, false ) ) throw new RuntimeException( 'Could not save cursor.' );
    }
    return $result;
}
