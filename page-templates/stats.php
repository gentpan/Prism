<?php
/* Template Name: 站点统计 */
defined( 'ABSPATH' ) || exit;

prism_page_styles( 'stats' );
get_header();
?>
<main id="main" class="frame prism-archive site-stats">
<?php while ( have_posts() ) : the_post();
    if ( post_password_required() ) {
        the_content();
        continue;
    }
    [ $caption, $body ] = prism_page_intro_content();
    [ $counts, $years, $terms ] = prism_stats_content();
    $today = current_datetime()->setTime( 0, 0 );
    $overview = [ '正文总字数' => prism_stats_words(), '分类' => count( $terms['category'] ), '标签' => count( $terms['post_tag'] ) ];
    $traffic = [];
    if ( prism_layouts()['footer_views'] ) {
        $overview['总浏览量'] = prism_footer_pageviews();
        $traffic = prism_stats_traffic( $today );
    }
    get_template_part( 'template-parts/page-intro', null, [
        'icon' => 'dashboard', 'caption' => $caption, 'stats' => $counts,
    ] ); ?>
    <?php if ( trim( $body ) ) : ?><div class="prose archive-copy"><?php echo $body; ?></div><?php endif; ?>
    <dl class="stats-overview">
        <?php foreach ( $overview as $label => $value ) : ?>
            <div><dt><?php echo esc_html( $label ); ?></dt><dd<?php if ( '总浏览量' === $label ) echo " data-total-views"; if ( $value >= 1000000 ) echo " data-wide"; ?>><?php echo esc_html( number_format_i18n( $value ) ); ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php if ( $traffic ) : ?>
    <section class="stats-panel" data-traffic="<?php echo esc_attr( wp_json_encode( $traffic ) ); ?>">
        <div class="archive-heading">
            <h2><?php echo prism_icon( 'trending', 25, false, 'line' ); ?>浏览趋势</h2>
            <div data-period></div>
        </div>
        <div data-plot>近 30 天共 <?php echo esc_html( number_format_i18n( array_sum( $traffic['day'] ) ) ); ?> 次浏览</div>
    </section>
    <?php endif; ?>
    <section class="stats-panel" data-publishing="<?php echo esc_attr( wp_json_encode( $years ) ); ?>">
        <div class="archive-heading">
            <h2><?php echo prism_icon( 'calendar', 25, false, 'line' ); ?>发布趋势</h2>
            <div data-period></div>
        </div>
        <div data-plot>
            <?php if ( ! $years ) : ?>暂无公开文章或说说。<?php endif; ?>
            <?php foreach ( $years as $year => $months ) : ?>
                <p><?php echo $year; ?> 年 · <?php echo array_sum( array_column( $months, 0 ) ); ?> 篇文章，<?php echo array_sum( array_column( $months, 1 ) ); ?> 条说说</p>
            <?php endforeach; ?>
        </div>
    </section>
    <div class="stats-topics">
    <?php foreach ( [ 'category' => [ 'folders', '分类分布' ], 'post_tag' => [ 'tags', '热门标签' ] ] as $taxonomy => [ $icon, $label ] ) :
        $items = $terms[ $taxonomy ];
        $top = array_slice( $items, 0, 10, true ); ?>
        <section class="stats-panel">
            <div class="archive-heading">
                <h2><?php echo prism_icon( $icon, 25, false, 'line' ); ?><?php echo $label; ?></h2>
                <span><?php echo count( $items ) > 10 ? '前 10 / ' : '共 '; echo count( $items ); ?> 个</span>
            </div>
            <?php if ( ! $items ) : ?><p>暂无数据</p><?php else : ?>
            <ul class="stats-<?php echo esc_attr( $taxonomy ); ?>">
            <?php foreach ( $top as $id => $amount ) :
                $term = get_term( $id, $taxonomy );
                if ( ! $term || is_wp_error( $term ) ) continue;
                $url = get_term_link( $term );
                if ( is_wp_error( $url ) ) continue; ?>
                <li><a href="<?php echo esc_url( $url ); ?>">
                    <span><?php echo esc_html( $term->name ); ?></span><b><?php echo esc_html( number_format_i18n( $amount ) ); ?></b>
                    <?php if ( 'category' === $taxonomy ) : ?><i style="--portion:<?php echo round( 100 * $amount / max( $items ), 2 ); ?>%"></i><?php endif; ?>
                </a></li>
            <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    </div>
    <section class="stats-panel" id="probe">
        <div class="archive-heading">
            <h2><?php echo prism_icon( 'server', 25, false, 'line' ); ?>服务器探针</h2>
            <div data-refresh></div>
        </div>
        <div data-probe="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-page="<?php the_ID(); ?>"
            <?php if ( current_user_can( 'manage_options' ) ) : ?>data-nonce="<?php echo esc_attr( wp_create_nonce( 'prism_probe_host' ) ); ?>"<?php endif; ?>>
            启用 JavaScript 后可检测本站响应。
        </div>
    </section>
<?php endwhile; ?>
</main>
<?php get_footer(); ?>
