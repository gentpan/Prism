<?php
/* Template Name: 文章归档 */
defined( 'ABSPATH' ) || exit;
global $wpdb;
$fragment = '1' === ( $_GET['prism_archive_fragment'] ?? '' );
if ( ! $fragment ) {
    prism_page_styles( 'archives' );
    get_header();
}
the_post();
if ( post_password_required() ) {
    if ( ! $fragment ) {
        echo '<main id="main" class="frame prism-archive">';
        the_content();
        echo '</main>';
        get_footer();
    }
    return;
}

$years = $wpdb->get_results(
    "SELECT YEAR(post_date) AS year, COUNT(*) AS amount FROM $wpdb->posts
     WHERE post_type = 'post' AND post_status = 'publish' AND post_password = ''
     GROUP BY YEAR(post_date) ORDER BY year DESC"
);
$years = array_column( $years, 'amount', 'year' );
$selected = absint( $_GET['archive_year'] ?? 0 );
if ( ! isset( $years[ $selected ] ) ) $selected = 0;
$today = current_datetime()->setTime( 0, 0 );
$first = $selected ? $today->setDate( $selected, 1, 1 ) : $today->modify( '-364 days' );
$last = $selected ? $first->setDate( $selected, 12, 31 ) : $today;
$entries = get_posts( [
    'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
    'numberposts' => -1, 'orderby' => [ 'date' => 'DESC', 'ID' => 'DESC' ],
    'date_query' => [ [
        'after' => $first->format( 'Y-m-d 00:00:00' ), 'before' => $last->format( 'Y-m-d 23:59:59' ), 'inclusive' => true,
    ] ],
] );
$days = $months = [];
foreach ( $entries as $entry ) {
    $stamp = substr( $entry->post_date, 0, 10 );
    $days[ $stamp ]['文章'][] = [ get_the_title( $entry ) ?: '无标题', get_permalink( $entry ) ];
    $months[ substr( $stamp, 0, 7 ) ][] = $entry;
}
$archive_url = get_permalink();
if ( ! $fragment ) :
    $categories = get_categories();
    $tags = get_tags( [ 'orderby' => 'count', 'order' => 'DESC' ] );
    [ $caption, $body ] = prism_page_intro_content();
    ?>
<main id="main" class="frame prism-archive">
    <?php get_template_part( 'template-parts/page-intro', null, [
        'icon' => 'archive', 'caption' => $caption,
        'stats' => [ '文章' => array_sum( $years ), '分类' => count( $categories ), '标签' => count( $tags ) ],
    ] ); ?>
    <?php if ( trim( $body ) ) : ?><div class="prose archive-copy"><?php echo $body; ?></div><?php endif; ?>
<?php endif; ?>
    <div class="archive-results" data-year="<?php echo $selected; ?>">
        <section class="archive-activity" aria-labelledby="activity-heading">
            <div class="archive-heading">
                <h2 id="activity-heading"><?php echo prism_icon( 'calendar', 24, false, 'line' ); ?>发文日历</h2>
                <div class="archive-summary">
                    <span role="status"><?php echo count( $days ); ?> 天 · <?php echo count( $entries ); ?> 篇</span>
                    <details class="archive-years">
                        <summary><?php echo $selected ? $selected . ' 年' : '近 365 天'; ?></summary>
                        <nav aria-label="选择归档时间">
                            <a href="<?php echo esc_url( $archive_url ); ?>" <?php if ( ! $selected ) echo 'aria-current="true"'; ?>>近 365 天</a>
                            <?php foreach ( array_keys( $years ) as $year ) : ?>
                                <a href="<?php echo esc_url( add_query_arg( 'archive_year', $year, $archive_url ) ); ?>" <?php if ( $selected === $year ) echo 'aria-current="true"'; ?>><?php echo $year; ?> 年</a>
                            <?php endforeach; ?>
                        </nav>
                    </details>
                </div>
            </div>
            <?php prism_activity_map( $first, $first->diff( $last )->days + 1, $days ); ?>
        </section>
        <div class="archive-index">
        <?php if ( ! $months ) : ?><section><p>这段时间还没有文章。</p></section><?php endif; ?>
        <?php foreach ( $months as $month => $posts_in_month ) : ?>
            <section>
                <div class="archive-heading">
                    <h2><a href="<?php echo esc_url( get_month_link( substr( $month, 0, 4 ), substr( $month, 5 ) ) ); ?>"><?php echo esc_html( get_the_date( 'Y 年 n 月', $posts_in_month[0] ) ); ?></a></h2>
                    <span><?php echo count( $posts_in_month ); ?> 篇</span>
                </div>
                <ol>
                <?php $previous = '';
                foreach ( $posts_in_month as $entry ) :
                    $date = substr( $entry->post_date, 0, 10 );
                    $term = get_the_category( $entry->ID )[0] ?? null; ?>
                    <li <?php if ( $date !== $previous ) echo 'id="archive-day-' . esc_attr( $date ) . '" tabindex="-1"'; ?>>
                        <a class="archive-post" href="<?php echo esc_url( get_permalink( $entry ) ); ?>">
                            <time datetime="<?php echo esc_attr( $date ); ?>"><?php echo esc_html( get_the_date( 'm/d', $entry ) ); ?></time>
                            <span><?php echo esc_html( get_the_title( $entry ) ?: '无标题' ); ?></span>
                        </a>
                        <?php if ( $term ) : ?><a class="archive-topic" href="<?php echo esc_url( get_category_link( $term ) ); ?>"><?php echo prism_category_icon( $term->term_id ); ?><?php echo esc_html( $term->name ); ?></a><?php endif; ?>
                        <span class="archive-comments"><?php echo prism_icon( 'chat', 16, false, 'line' ); ?><?php echo (int) $entry->comment_count; ?><span class="screen-reader-text"> 条评论</span></span>
                    </li>
                <?php $previous = $date; endforeach; ?>
                </ol>
            </section>
        <?php endforeach; ?>
        </div>
    </div>
<?php if ( ! $fragment ) : ?>
    <div class="archive-topics">
        <?php foreach ( [ '分类' => $categories, '标签' => $tags ] as $label => $terms ) :
            if ( ! $terms ) continue; ?>
            <details>
                <summary><?php echo $label . ' · ' . count( $terms ); ?></summary>
                <nav aria-label="按<?php echo $label; ?>浏览">
                    <?php foreach ( $terms as $term ) : ?>
                        <a href="<?php echo esc_url( get_term_link( $term ) ); ?>"><?php echo esc_html( $term->name ); ?> <small><?php echo (int) $term->count; ?></small></a>
                    <?php endforeach; ?>
                </nav>
            </details>
        <?php endforeach; ?>
    </div>
</main>
<?php get_footer(); endif; ?>
