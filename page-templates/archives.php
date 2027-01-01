<?php
/* Template Name: 文章归档 */
defined( 'ABSPATH' ) || exit;
$calendar_only = '1' === ( $_GET['prism_calendar'] ?? '' );
if ( ! $calendar_only ) {
    prism_page_styles( 'archives' );
    get_header();
}
the_post();
if ( post_password_required() ) {
    if ( $calendar_only ) return;
    echo '<main id="main" class="frame prism-archive">';
    the_content();
    echo '</main>';
    get_footer();
    return;
}

$entries = get_posts( [
    'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
    'numberposts' => -1, 'orderby' => [ 'date' => 'DESC', 'ID' => 'DESC' ],
] );
// Only the calendar has a date range. The monthly index always includes every post.
$today = current_datetime()->setTime( 0, 0 );
$current_year = (int) $today->format( 'Y' );
$years = [ $current_year => $current_year . ' 年' ];
$days = $months = [];
foreach ( $entries as $entry ) {
    $stamp = substr( $entry->post_date, 0, 10 );
    $year = substr( $stamp, 0, 4 );
    $years[ $year ] = $year . ' 年';
    $days[ $stamp ] = ( $days[ $stamp ] ?? 0 ) + 1;
    if ( ! $calendar_only ) $months[ substr( $stamp, 0, 7 ) ][] = $entry;
}
krsort( $years );
$periods = [ 0 => '近 365 天' ] + $years;
$selected = $_GET['archive_year'] ?? 0;
$selected = is_string( $selected ) && isset( $periods[ $selected ] ) ? (int) $selected : 0;
$first = $selected ? $today->setDate( $selected, 1, 1 ) : $today->modify( '-364 days' );
$length = 365 + ( $selected ? (int) $first->format( 'L' ) : 0 );
$start = $first->format( 'Y-m-d' );
$end = $first->modify( '+' . ( $length - 1 ) . ' days' )->format( 'Y-m-d' );
$activity = array_filter( $days, static fn( $date ) => $date >= $start && $date <= $end, ARRAY_FILTER_USE_KEY );
$summary = count( $activity ) . ' 天 · ' . array_sum( $activity ) . ' 篇';
$render_calendar = static function () use ( $first, $length, $activity, $selected, $summary ) { ?>
    <div class="archive-window" data-period="<?php echo $selected; ?>" data-summary="<?php echo esc_attr( $summary ); ?>">
        <?php prism_activity_map( $first, $length, $activity ); ?>
    </div>
<?php };
if ( $calendar_only ) {
    $render_calendar();
    return;
}
$archive_url = get_permalink();
// Use the same public posts for the category covers, counts and month index.
$categories = $topics = $covers = $latest = $category_counts = [];
foreach ( $entries as $entry ) {
    $terms = get_the_category( $entry->ID );
    $topics[ $entry->ID ] = $terms[0] ?? null;
    foreach ( $terms as $term ) {
        $id = $term->term_id;
        $categories[ $id ] = $term;
        $latest[ $id ] ??= $entry;
        $category_counts[ $id ] = ( $category_counts[ $id ] ?? 0 ) + 1;
        if ( ! isset( $covers[ $id ] ) && has_post_thumbnail( $entry ) ) {
            $covers[ $id ] = get_the_post_thumbnail_url( $entry, 'medium_large' ) ?: null;
        }
    }
}
arsort( $category_counts );
$descriptions = [
    'code' => '开源项目、开发工具与编程笔记',
    'life' => '家人、朋友与生活里的小事',
    'trade' => '外贸生意、跨境收款与出差见闻',
    'travel' => '旅途见闻与异乡的生活片段',
    'wordpress' => '建站、插件开发与网站维护',
];
$tags = get_tags( [ 'orderby' => 'count', 'order' => 'DESC' ] );
[ $caption, $body ] = prism_page_intro_content();
?>
<main id="main" class="frame prism-archive">
    <?php get_template_part( 'template-parts/page-intro', null, [
        'icon' => 'archive', 'caption' => $caption,
        'stats' => [ '文章' => count( $entries ), '分类' => count( $categories ), '标签' => count( $tags ) ],
    ] ); ?>
    <?php if ( trim( $body ) ) : ?><div class="prose archive-copy"><?php echo $body; ?></div><?php endif; ?>
    <?php if ( $entries ) : ?>
    <section id="archive-calendar" class="archive-activity" aria-labelledby="activity-heading">
        <div class="archive-heading">
            <h2 id="activity-heading"><?php echo prism_icon( 'calendar', 24, false, 'line' ); ?>发文日历</h2>
            <span class="archive-total" aria-live="polite"><?php echo esc_html( $summary ); ?></span>
            <details class="archive-periods">
                <summary><?php echo esc_html( $periods[ $selected ] ); ?></summary>
                <nav class="more-items" aria-label="发文日历时间范围">
                    <?php foreach ( $periods as $year => $label ) :
                        $url = $year ? add_query_arg( 'archive_year', $year, $archive_url ) : $archive_url; ?>
                        <a data-no-pjax data-period="<?php echo (int) $year; ?>" href="<?php echo esc_url( $url ); ?>"<?php if ( $year === $selected ) echo ' aria-current="true"'; ?>><?php echo esc_html( $label ); ?></a>
                    <?php endforeach; ?>
                </nav>
            </details>
        </div>
        <?php $render_calendar(); ?>
    </section>
    <?php endif; ?>
    <?php if ( $categories ) : ?>
    <section class="archive-categories" aria-labelledby="archive-categories-title">
        <div class="archive-heading">
            <h2 id="archive-categories-title"><?php echo prism_icon( 'category', 24, false, 'line' ); ?>文章分类</h2>
            <span><?php echo count( $categories ); ?> 个分类</span>
        </div>
        <nav aria-labelledby="archive-categories-title">
            <?php foreach ( $category_counts as $id => $count ) :
                $term = $categories[ $id ];
                [ , $cover ] = prism_category_image( $id, 'prism_banner', 'medium_large' );
                if ( ! $cover ) $cover = $covers[ $id ] ?? prism_category_banner( $term );
                $description = trim( wp_strip_all_tags( $term->description ) );
                if ( '' === $description ) $description = $descriptions[ $term->slug ] ?? ( '最近发布 · ' . ( get_the_title( $latest[ $id ] ) ?: '无标题' ) );
                ?>
                <a class="archive-category" href="<?php echo esc_url( get_category_link( $term ) ); ?>">
                    <img class="archive-category-cover" src="<?php echo esc_url( $cover ); ?>" alt="" loading="lazy" decoding="async" data-no-zoom>
                    <span class="archive-category-meta"><?php echo prism_category_icon( $id ); ?><span><?php echo esc_html( number_format_i18n( $count ) ); ?> 篇</span></span>
                    <strong><?php echo esc_html( $term->name ); ?></strong>
                    <span class="archive-category-description"><?php echo esc_html( $description ); ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </section>
    <?php endif; ?>
    <div class="archive-index">
        <?php if ( ! $months ) : ?><section><p>还没有文章。</p></section><?php endif; ?>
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
                    $term = $topics[ $entry->ID ]; ?>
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
    <?php if ( $tags ) : ?>
    <section class="archive-topics" aria-labelledby="archive-tags-title">
        <div class="archive-heading">
            <h2 id="archive-tags-title"><?php echo prism_icon( 'tag', 24, false, 'line' ); ?>文章标签</h2>
            <span><?php echo esc_html( number_format_i18n( count( $tags ) ) ); ?> 个标签</span>
        </div>
        <nav aria-labelledby="archive-tags-title">
            <?php foreach ( $tags as $term ) : ?>
                <a href="<?php echo esc_url( get_term_link( $term ) ); ?>" rel="tag">
                    <span aria-hidden="true" class="archive-hash">#</span><span><?php echo esc_html( $term->name ); ?></span>
                    <small><?php echo esc_html( number_format_i18n( $term->count ) ); ?><span class="screen-reader-text"> 篇文章</span></small>
                </a>
            <?php endforeach; ?>
        </nav>
    </section>
    <?php endif; ?>
</main>
<?php get_footer(); ?>
