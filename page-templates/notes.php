<?php
/* Template Name: 说说 */
defined( 'ABSPATH' ) || exit;
global $wpdb;
$fragment = '1' === ( $_GET['prism_note_fragment'] ?? '' );
if ( ! $fragment ) {
    prism_page_styles();
    get_header();
}
the_post();
$url = get_permalink();
$number = isset( $_GET['note_page'] ) ? absint( $_GET['note_page'] ) : max( get_query_var( 'paged' ), get_query_var( 'page' ) );
$number = max( 1, (int) $number );
$single_note = absint( $_GET['show_note'] ?? 0 );
$keyword = ! $single_note && is_string( $_GET['note_tag'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['note_tag'] ) ) : '';
$key = ! $single_note && ! $keyword && is_string( $_GET['note_day'] ?? null ) ? $_GET['note_day'] : '';
$filter_day = preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $key ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $key, wp_timezone() ) : null;
if ( $filter_day && $filter_day->format( 'Y-m-d' ) !== $key ) $filter_day = null;
$locked = post_password_required();
$notes = $locked ? null : prism_notes_query( 10, $single_note ? 1 : $number, $single_note, $keyword, $filter_day );
if ( ! $fragment ) :
    $calendar = ! $locked && ! $single_note && ! $keyword && ! $filter_day;
    [ $caption, $body ] = prism_page_intro_content(); ?>
<main id="main" class="frame collection-page">
    <?php if ( $calendar ) : ?><div class="note-overview"><?php endif; ?>
    <?php get_template_part( 'template-parts/page-intro', null, [
        'icon' => 'chat', 'composer' => true, 'caption' => $caption,
        'stats' => $single_note || $locked ? [] : [ '动态' => $notes->found_posts ],
        'back' => $single_note ? $url : '',
    ] ); ?>
    <?php if ( $calendar ) :
        $today = current_datetime()->setTime( 0, 0 );
        $first = $today->modify( '-364 days' );
        $types = prism_note_types();
        $placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        $daily = $wpdb->get_results( $wpdb->prepare(
            "SELECT ID, DATE(post_date) AS stamp, post_content FROM $wpdb->posts
             WHERE post_type IN ($placeholders) AND post_status = 'publish' AND post_password = ''
               AND post_date >= %s AND post_date < %s ORDER BY post_date DESC, ID DESC",
            array_merge( $types, [ $first->format( 'Y-m-d' ), $today->modify( '+1 day' )->format( 'Y-m-d' ) ] )
        ) );
        $days = [];
        foreach ( $daily as $item ) {
            $days[ $item->stamp ]['说说'][] = [
                prism_note_summary( $item ), add_query_arg( 'show_note', $item->ID, $url ),
            ];
        } ?>
        <section class="archive-activity note-calendar" aria-label="说说日历">
            <div class="archive-heading">
                <h2><?php echo prism_icon( 'calendar', 21, false, 'line' ); ?>说说日历</h2>
                <span>近一年 · <?php echo count( $days ); ?> 天 · <?php echo count( $daily ); ?> 条</span>
            </div>
            <?php prism_activity_map( $first, 365, $days, $url ); ?>
        </section>
    </div>
    <?php endif; ?>
    <?php echo $body; ?>
    <?php if ( ! $locked && ( $keyword || $filter_day ) ) : ?>
        <div class="note-filter"><strong><?php echo esc_html( $filter_day ? prism_calendar_date( $filter_day ) : '#' . $keyword ); ?></strong>
            <a href="<?php echo esc_url( $url ); ?>">全部说说 ↗</a>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php if ( ! $locked ) :
    get_template_part( 'template-parts/note-stream', null, [ 'query' => $notes, 'url' => $url ] );
    if ( ! $single_note && $number < $notes->max_num_pages ) :
        $next = [ 'note_page' => $number + 1 ];
        if ( $filter_day ) $next['note_day'] = $key;
        if ( $keyword ) $next['note_tag'] = rawurlencode( $keyword );
        ?>
        <div class="note-pager"><a href="<?php echo esc_url( add_query_arg( $next, $url ) ); ?>" data-no-pjax>点击加载</a>
            <span role="status" class="screen-reader-text"></span>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php if ( ! $fragment ) : ?>
</main>
<?php get_footer(); endif; ?>
