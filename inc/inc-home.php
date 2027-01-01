<?php
defined( 'ABSPATH' ) || exit;

// Use assigned templates so renaming a page or changing its slug keeps links intact.
function prism_home_pages() {
    static $urls;
    if ( isset( $urls ) ) return $urls;

    $templates = [
        'page-templates/about.php' => 'about',
        'page-templates/notes.php' => 'notes',
        'page-templates/archives.php' => 'archives',
        'archive-list.php' => 'archives',
    ];
    $urls = [];
    foreach ( get_posts( [
        'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false,
        'numberposts' => -1, 'meta_key' => '_wp_page_template',
        'meta_value' => array_keys( $templates ), 'meta_compare' => 'IN',
    ] ) as $page ) {
        $key = $templates[ get_page_template_slug( $page ) ] ?? '';
        if ( $key ) $urls[ $key ] ??= get_permalink( $page );
    }
    $urls['notes'] ??= get_post_type_archive_link( 'post' );
    return $urls;
}

function prism_note_age( $published ) {
    $elapsed = time() - $published;
    if ( $elapsed < MINUTE_IN_SECONDS ) return '刚刚';
    if ( $elapsed < HOUR_IN_SECONDS ) return intdiv( $elapsed, MINUTE_IN_SECONDS ) . ' 分钟前';
    if ( $elapsed < DAY_IN_SECONDS ) return intdiv( $elapsed, HOUR_IN_SECONDS ) . ' 小时前';
    return intdiv( $elapsed, DAY_IN_SECONDS ) . ' 天前';
}

function prism_home_activity( $notes_url ) {
    global $wpdb;
    $today = current_datetime()->setTime( 0, 0 );
    $start = $today->modify( '-29 days' );
    $after = $start->format( 'Y-m-d 00:00:00' );
    $before = $today->format( 'Y-m-d 23:59:59' );
    $days = [];
    for ( $date = $start; $date <= $today; $date = $date->modify( '+1 day' ) ) {
        $days[ $date->format( 'Y-m-d' ) ] = [ '文章' => [], '说说' => [] ];
    }
    $counts = [ '文章' => 0, '说说' => 0 ];
    $posts = get_posts( [
        'post_type' => [ 'post', 'prism_note' ], 'post_status' => 'publish', 'has_password' => false,
        'numberposts' => -1, 'date_query' => [ [
            'column' => 'post_date', 'after' => $after, 'before' => $before, 'inclusive' => true,
        ] ],
    ] );
    foreach ( $posts as $item ) {
        $day = substr( $item->post_date, 0, 10 );
        $note = 'prism_note' === $item->post_type;
        $kind = $note ? '说说' : '文章';
        $days[ $day ][ $kind ][] = [
            $note ? prism_note_summary( $item ) : ( get_the_title( $item ) ?: '无标题' ),
            $note ? add_query_arg( 'show_note', $item->ID, $notes_url ) : get_permalink( $item ),
        ];
        ++$counts[ $kind ];
    }
    // Count approved comments on public content, including older posts. They never affect a tile.
    $counts['评论'] = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->comments} c INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
         WHERE c.comment_approved = '1' AND c.comment_type IN ('comment', '')
         AND c.comment_date BETWEEN %s AND %s AND p.post_status = 'publish'
         AND p.post_password = '' AND p.post_type IN ('post', 'page', 'prism_note')",
        $after, $before
    ) );
    return [ $days, $counts ];
}
