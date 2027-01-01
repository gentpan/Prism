<?php
/* Template Name: 说说 */
defined( 'ABSPATH' ) || exit;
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
    [ $caption, $body ] = prism_page_intro_content(); ?>
<main id="main" class="frame collection-page">
    <?php get_template_part( 'template-parts/page-intro', null, [
        'icon' => 'chat', 'composer' => true, 'caption' => $caption,
        'stats' => $single_note || $locked ? [] : [ '动态' => $notes->found_posts ],
        'back' => $single_note ? $url : '',
    ] ); ?>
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
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php if ( ! $fragment ) : ?>
</main>
<?php get_footer(); endif; ?>
