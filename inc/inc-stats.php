<?php
defined( 'ABSPATH' ) || exit;

// Only aggregate counters. Both increments belong to the same page render.
function prism_record_views() {
    global $wpdb;
    $today = current_datetime();
    $key = 'prism_pv_' . $today->format( 'Y-m-d' );
    if ( false === get_option( $key ) && add_option( $key, 0, '', false ) ) {
        $old = $wpdb->get_col( $wpdb->prepare(
            "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s AND option_name < %s",
            $wpdb->esc_like( 'prism_pv_' ) . '%', 'prism_pv_' . $today->modify( '-399 days' )->format( 'Y-m-d' )
        ) );
        foreach ( $old as $name ) {
            if ( preg_match( '/^prism_pv_\d{4}-\d{2}-\d{2}$/D', $name ) ) delete_option( $name );
        }
    }
    if ( false === get_option( 'prism_total_views' ) ) add_option( 'prism_total_views', 0, '', false );
    $wpdb->query( $wpdb->prepare(
        "UPDATE $wpdb->options SET option_value = option_value + 1 WHERE option_name IN ('prism_total_views', %s)", $key
    ) );
    wp_cache_delete( $key, 'options' );
    wp_cache_delete( 'prism_total_views', 'options' );
}

function prism_stats_traffic( $today ) {
    global $wpdb;
    $start = $today->modify( 'first day of this month' )->modify( '-11 months' );
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT option_name, option_value FROM $wpdb->options WHERE option_name BETWEEN %s AND %s ORDER BY option_name",
        'prism_pv_' . $start->format( 'Y-m-d' ), 'prism_pv_' . $today->format( 'Y-m-d' )
    ) );
    $daily = [];
    foreach ( $rows as $row ) $daily[ substr( $row->option_name, 9 ) ] = (int) $row->option_value;
    $daily = apply_filters( 'prism_stats_daily_views', $daily, $today );
    $monthly = [];
    foreach ( $daily as $date => $views ) {
        $month = substr( $date, 0, 7 );
        $monthly[ $month ] = ( $monthly[ $month ] ?? 0 ) + $views;
    }
    $series = [];
    foreach ( [ 'day' => 30, 'month' => 12 ] as $period => $length ) {
        $end = 'day' === $period ? $today : $today->modify( 'first day of this month' );
        $values = 'day' === $period ? $daily : $monthly;
        for ( $i = $length - 1; $i >= 0; $i-- ) {
            $key = $end->modify( "-$i $period" )->format( 'day' === $period ? 'Y-m-d' : 'Y-m' );
            // A missing sample (including before installation) must not imply zero traffic.
            $series[ $period ][ $key ] = $values[ $key ] ?? null;
        }
    }
    return $series;
}

// Read in batches on a cold cache. Never execute post blocks or shortcodes for counts.
function prism_stats_words() {
    global $wpdb;
    $cached = get_transient( 'prism_stats_words' );
    if ( false !== $cached ) return (int) $cached;
    $total = $last = 0;
    do {
        $batch = $wpdb->get_results( $wpdb->prepare(
            "SELECT ID, post_content FROM $wpdb->posts WHERE ID > %d AND post_status = 'publish'
             AND post_password = '' AND post_type IN ('post','prism_note') ORDER BY ID LIMIT 50", $last
        ) );
        foreach ( $batch as $item ) {
            $last = (int) $item->ID;
            $text = html_entity_decode( wp_strip_all_tags( strip_shortcodes( $item->post_content ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $total += preg_match_all( '/[\p{Han}\p{Hiragana}\p{Katakana}]|(?:(?![\p{Han}\p{Hiragana}\p{Katakana}])[\p{L}\p{N}])+/u', $text );
        }
    } while ( count( $batch ) === 50 );
    set_transient( 'prism_stats_words', $total, DAY_IN_SECONDS );
    return $total;
}

add_action( 'clean_post_cache', static function ( $id, $post ) {
    if ( in_array( $post->post_type, [ 'post', 'prism_note' ], true ) ) delete_transient( 'prism_stats_words' );
}, 10, 2 );

function prism_stats_content() {
    global $wpdb;
    $months = $wpdb->get_results(
        "SELECT post_type, SUBSTR(post_date, 1, 7) AS period, COUNT(*) AS amount
         FROM $wpdb->posts WHERE post_type IN ('post','prism_note') AND post_status = 'publish'
         AND post_password = '' GROUP BY post_type, SUBSTR(post_date, 1, 7) ORDER BY period DESC"
    );
    $years = [];
    $counts = [ '文章' => 0, '说说' => 0 ];
    foreach ( $months as $row ) {
        $year = (int) substr( $row->period, 0, 4 );
        $month = (int) substr( $row->period, 5 );
        if ( ! $year || $month < 1 || $month > 12 ) continue;
        $note = 'prism_note' === $row->post_type;
        $counts[ $note ? '说说' : '文章' ] += (int) $row->amount;
        $years[ $year ] ??= array_fill( 0, 12, [ 0, 0 ] );
        $years[ $year ][ $month - 1 ][ (int) $note ] = (int) $row->amount;
    }
    $counts['评论'] = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM $wpdb->comments c JOIN $wpdb->posts p ON p.ID = c.comment_post_ID
         WHERE c.comment_approved = '1' AND c.comment_type IN ('comment', '') AND p.post_status = 'publish'
         AND p.post_password = '' AND p.post_type IN ('post','page','prism_note')"
    );
    $terms = [ 'category' => [], 'post_tag' => [] ];
    $rows = $wpdb->get_results(
        "SELECT t.taxonomy, t.term_id, COUNT(*) AS amount FROM $wpdb->term_taxonomy t
         JOIN $wpdb->term_relationships r ON r.term_taxonomy_id = t.term_taxonomy_id
         JOIN $wpdb->posts p ON p.ID = r.object_id
         WHERE t.taxonomy IN ('category','post_tag') AND p.post_type = 'post'
         AND p.post_status = 'publish' AND p.post_password = ''
         GROUP BY t.taxonomy, t.term_id ORDER BY amount DESC, t.term_id ASC"
    );
    foreach ( $rows as $row ) $terms[ $row->taxonomy ][ $row->term_id ] = (int) $row->amount;
    return [ $counts, $years, $terms ];
}

// Never include host telemetry in cacheable HTML or in the public probe response.
function prism_probe_host() {
    $metrics = [ 'PHP 峰值内存' => size_format( memory_get_peak_usage( true ), 1 ) ];
    // PHP-WASM may emulate POSIX calls with constants unrelated to the actual host.
    if ( 'Unknown' === PHP_OS_FAMILY ) return $metrics;
    $load = function_exists( 'sys_getloadavg' ) ? @sys_getloadavg() : false;
    if ( is_array( $load ) && isset( $load[0] ) && $load[0] >= 0 ) $metrics['1 分钟负载'] = number_format( $load[0], 2 );
    if ( function_exists( 'disk_total_space' ) && function_exists( 'disk_free_space' ) ) {
        $total = @disk_total_space( ABSPATH );
        $free = @disk_free_space( ABSPATH );
        if ( $total > 0 && false !== $free && $free >= 0 && $free <= $total ) {
            $metrics['磁盘已用'] = round( 100 * ( 1 - $free / $total ), 1 ) . '%';
        }
    }
    if ( 'Linux' === PHP_OS_FAMILY && function_exists( 'file_get_contents' ) ) {
        $info = (string) @file_get_contents( '/proc/meminfo', false, null, 0, 4096 );
        if ( preg_match( '/MemTotal:\s+(\d+)/', $info, $total ) && $total[1] > 0 &&
             preg_match( '/MemAvailable:\s+(\d+)/', $info, $free ) && $free[1] <= $total[1] ) {
            $metrics['内存已用'] = round( 100 * ( 1 - $free[1] / $total[1] ), 1 ) . '%';
        }
        $uptime = (float) @file_get_contents( '/proc/uptime', false, null, 0, 64 );
        if ( $uptime > 0 ) $metrics['连续运行'] = floor( $uptime / DAY_IN_SECONDS ) . ' 天 ' . floor( (int) $uptime % DAY_IN_SECONDS / HOUR_IN_SECONDS ) . ' 小时';
    }
    return $metrics;
}

function prism_stats_probe() {
    global $wpdb;
    $page = get_post( absint( $_POST['page_id'] ?? 0 ) );
    if ( ! $page || 'page' !== $page->post_type || 'page-templates/stats.php' !== get_page_template_slug( $page ) ||
         ( ! is_post_publicly_viewable( $page ) && ! current_user_can( 'read_post', $page->ID ) ) || post_password_required( $page ) ) {
        wp_send_json_error( null, 403 );
    }
    $start = microtime( true );
    $ok = 1 === (int) $wpdb->get_var( 'SELECT 1' );
    $result = [ 'db' => $ok ? round( ( microtime( true ) - $start ) * 1000, 2 ) : null ];
    if ( current_user_can( 'manage_options' ) && check_ajax_referer( 'prism_probe_host', 'nonce', false ) ) {
        $result['host'] = prism_probe_host();
    }
    wp_send_json_success( $result );
}
add_action( 'wp_ajax_prism_stats_probe', 'prism_stats_probe' );
add_action( 'wp_ajax_nopriv_prism_stats_probe', 'prism_stats_probe' );
