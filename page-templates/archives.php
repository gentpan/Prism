<?php
/* Template Name: 文章归档 */
defined( 'ABSPATH' ) || exit;

global $wpdb;
$daily = $wpdb->get_results(
    "SELECT DATE(post_date) AS published_on, COUNT(*) AS amount FROM $wpdb->posts
     WHERE post_type = 'post' AND post_status = 'publish'
     GROUP BY DATE(post_date) ORDER BY published_on DESC"
);
$days = $months = $years = [];
foreach ( $daily as $entry ) {
    $date = $entry->published_on;
    if ( ! $date || '0000-00-00' === $date ) continue;
    $month = substr( $date, 0, 7 );
    $year = (int) substr( $date, 0, 4 );
    $count = (int) $entry->amount;
    $days[ $date ] = $count;
    $months[ $month ] = ( $months[ $month ] ?? 0 ) + $count;
    $years[ $year ] = ( $years[ $year ] ?? 0 ) + $count;
}
$categories = get_categories( [ 'orderby' => 'count', 'order' => 'DESC' ] );
$today = current_datetime()->format( 'Y-m-d' );
$selected = absint( $_GET['archive_year'] ?? 0 );
if ( ! isset( $years[ $selected ] ) ) $selected = array_key_first( $years ) ?? (int) substr( $today, 0, 4 );
$year_start = new DateTimeImmutable( "$selected-01-01", wp_timezone() );
$july = (int) $year_start->modify( '+6 months' )->format( 'z' );
$year_length = 365 + (int) $year_start->format( 'L' );
$offset = (int) $year_start->format( 'N' ) - 1;
$weeks = (int) ceil( ( $offset + $year_length ) / 7 );
$year_days = count( array_filter( array_keys( $days ), static fn( $date ) => str_starts_with( $date, "$selected-" ) ) );
$sheet = 'assets/css/archives.css';
wp_enqueue_style( 'prism-archives', get_theme_file_uri( $sheet ), [ 'prism' ], filemtime( get_theme_file_path( $sheet ) ) );
get_header();
?>
<main id="main" class="frame prism-archive">
    <?php while ( have_posts() ) : the_post();
    [ $caption, $body ] = prism_page_intro_content(); ?>
    <?php get_template_part( 'template-parts/page-intro', null, [
        'icon' => 'archive', 'caption' => $caption,
        'stats' => [ '文章' => array_sum( $years ), '分类' => count( $categories ), '发文天数' => count( $days ) ],
    ] ); ?>
    <?php if ( trim( $body ) ) : ?><div class="prose archive-copy"><?php echo $body; ?></div><?php endif; ?>
    <?php endwhile; ?>

    <section class="archive-activity" aria-labelledby="activity-heading">
        <div class="archive-heading">
            <h2 id="activity-heading"><?php echo prism_icon( 'grid', 27, false, 'line' ); ?>发文热力图</h2>
            <div class="archive-summary">
                <span>共 <?php echo (int) ( $years[ $selected ] ?? 0 ); ?> 篇</span>
                <?php if ( count( $years ) > 1 ) : ?>
                <details class="archive-years">
                    <summary><?php echo $selected; ?> 年</summary>
                    <nav aria-label="选择归档年份"><?php foreach ( $years as $year => $amount ) : ?>
                        <a href="<?php echo esc_url( add_query_arg( 'archive_year', $year, get_permalink() ) ); ?>" <?php if ( $selected === $year ) echo 'aria-current="true"'; ?>><?php echo $year; ?> 年</a>
                    <?php endforeach; ?></nav>
                </details>
                <?php else : ?><b><?php echo $selected; ?> 年</b><?php endif; ?>
            </div>
        </div>
        <div class="archive-map" style="--weeks:<?php echo $weeks; ?>">
            <?php foreach ( [ 0, $july ] as $start ) :
                $end = $start ? $year_length : $july;
                $first_week = intdiv( $start + $offset, 7 ); ?>
                <div class="archive-half" style="--columns:<?php echo (int) ceil( ( $end + $offset ) / 7 ) - $first_week; ?>;--first:<?php echo $first_week; ?>">
                    <span class="archive-weekdays" aria-hidden="true"><span>一</span><span>三</span><span>五</span><span>日</span></span>
                    <div class="archive-cells">
                    <?php for ( $i = $start; $i < $end; ++$i ) :
                        $day = $year_start->modify( "+$i days" );
                        $key = $day->format( 'Y-m-d' );
                        $count = $days[ $key ] ?? 0;
                        $col = intdiv( $i + $offset, 7 ) + 1;
                        $row = ( $i + $offset ) % 7 + 2;
                        $label = $day->format( 'Y年n月j日' ) . ' · ' . $count . ' 篇';
                        $level = min( 4, $count );
                        if ( '01' === $day->format( 'd' ) ) : ?>
                            <span class="archive-month" style="--col:<?php echo $col; ?>"><?php echo $day->format( 'n' ); ?>月</span>
                        <?php endif; ?>
                        <?php if ( $count ) : ?>
                            <a class="archive-day" href="<?php echo esc_url( get_day_link( $selected, $day->format( 'm' ), $day->format( 'd' ) ) ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" data-tip="<?php echo esc_attr( $label ); ?>" data-level="<?php echo $level; ?>" style="grid-row:<?php echo $row; ?>;--col:<?php echo $col; ?>"></a>
                        <?php else : ?>
                            <span aria-hidden="true" class="archive-day" data-level="<?php echo $key > $today ? 'future' : '0'; ?>" <?php if ( $key <= $today ) : ?>data-tip="<?php echo esc_attr( $label ); ?>"<?php endif; ?> style="grid-row:<?php echo $row; ?>;--col:<?php echo $col; ?>"></span>
                        <?php endif; ?>
                    <?php endfor; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="archive-caption">
            <span>有 <?php echo $year_days; ?> 天发布了文章</span>
            <span class="archive-key" aria-label="每天发布 0、1、2、3 或 4 篇及以上">少<?php for ( $i = 0; $i <= 4; ++$i ) : ?><i data-level="<?php echo $i; ?>"></i><?php endfor; ?>多</span>
        </div>
    </section>

    <div class="archive-index">
        <section>
            <div class="archive-heading">
                <h2><?php echo prism_icon( 'folders', 27, false, 'line' ); ?>按分类</h2>
                <span>共 <?php echo count( $categories ); ?> 个分类</span>
            </div>
            <ul><?php foreach ( $categories as $term ) : ?>
                <li><a href="<?php echo esc_url( get_category_link( $term ) ); ?>">
                    <?php echo prism_category_icon( $term->term_id ) ?: prism_icon( 'category', 18, false, 'line' ); ?>
                    <span><?php echo esc_html( $term->name ); ?></span><small><?php echo (int) $term->count; ?> 篇</small>
                </a></li>
            <?php endforeach; ?></ul>
            <?php if ( ! $categories ) : ?><p>还没有已发布的分类文章。</p><?php endif; ?>
        </section>
        <section>
            <div class="archive-heading">
                <h2><?php echo prism_icon( 'calendar', 27, false, 'line' ); ?>按月份</h2>
                <span>共 <?php echo count( $months ); ?> 个月</span>
            </div>
            <ul><?php foreach ( $months as $date => $count ) :
                [ $year, $month ] = array_map( 'intval', explode( '-', $date ) ); ?>
                <li><a href="<?php echo esc_url( get_month_link( $year, $month ) ); ?>">
                    <time datetime="<?php echo esc_attr( $date ); ?>"><?php echo $year . ' 年 ' . $month . ' 月'; ?></time>
                    <small><?php echo $count; ?> 篇</small>
                </a></li>
            <?php endforeach; ?></ul>
            <?php if ( ! $months ) : ?><p>还没有发布文章。</p><?php endif; ?>
        </section>
    </div>
</main>
<?php get_footer(); ?>
