<?php
/* Template Name: 订阅 */
defined( 'ABSPATH' ) || exit;
$fragment = '1' === ( $_GET['prism_feed_fragment'] ?? '' );
if ( ! $fragment ) {
    prism_page_styles( 'discovery' );
    get_header();
}
the_post();
$locked = post_password_required();
$sources = $locked ? [] : prism_subscription_sources( get_post() );
$data = prism_subscription_data( $sources );
$selected = sanitize_key( $_GET['feed_source'] ?? '' );
if ( ! isset( $sources[ $selected ] ) ) $selected = '';
$today = 'today' === ( $_GET['period'] ?? '' );
$filtered = array_filter( $data['items'], static fn( $row ) =>
    ( ! $today || $row['today'] ) && ( ! $selected || (string) $row['id'] === $selected ) );
$pages = max( 1, (int) ceil( count( $filtered ) / 16 ) );
$number = min( $pages, max( 1, (int) ( $_GET['feed_page'] ?? 1 ) ) );
$base = get_permalink();
$url = $selected ? add_query_arg( 'feed_source', $selected, $base ) : $base;
$filter = $today ? add_query_arg( 'period', 'today', $url ) : $url;
$caption = $body = '';
if ( ! $fragment ) {
    add_filter( 'the_content', 'prism_subscription_copy', 8 );
    [ $caption, $body ] = prism_page_intro_content();
    remove_filter( 'the_content', 'prism_subscription_copy', 8 );
}
?>
<main id="main" class="frame showcase discovery subscription-page">
    <?php get_template_part( 'template-parts/page-intro', null, [
        'caption' => $caption, 'icon' => 'rss',
        'stats' => $locked ? [] : [ '订阅源' => count( $sources ), '今日更新' => $data['today'], '文章' => count( $data['items'] ) ],
    ] ); ?>
    <?php if ( trim( $body ) ) : ?><div class="prose archive-copy"><?php echo $body; ?></div><?php wp_link_pages(); endif; ?>
    <?php if ( ! $locked ) : ?>
    <div class="subscription-stream" data-subscriptions>
        <div class="subscription-tools">
            <nav class="showcase-filter" aria-label="发布时间">
                <a href="<?php echo esc_url( $url ); ?>" <?php if ( ! $today ) echo 'aria-current="page"'; ?>>全部动态</a>
                <a href="<?php echo esc_url( add_query_arg( 'period', 'today', $url ) ); ?>" <?php if ( $today ) echo 'aria-current="page"'; ?>>今日更新</a>
            </nav>
            <form action="<?php echo esc_url( $base ); ?>" method="get">
                <?php if ( ! get_option( 'permalink_structure' ) ) : ?><input type="hidden" name="page_id" value="<?php the_ID(); ?>"><?php endif; ?>
                <?php if ( $today ) : ?><input type="hidden" name="period" value="today"><?php endif; ?>
                <select name="feed_source" aria-label="按订阅源筛选">
                    <option value="">全部来源</option>
                    <?php foreach ( $sources as $id => $source ) : ?>
                        <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $selected, $id ); ?>><?php echo esc_html( $source['name'] ); ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit">筛选</button></noscript>
            </form>
        </div>
        <div class="subscription-status">
            <span><?php echo count( $filtered ); ?> 篇文章</span>
            <span><?php echo $data['last'] ? '最近同步 ' . esc_html( wp_date( 'm-d H:i', $data['last'] ) ) : '等待首次同步'; ?></span>
        </div>
        <div class="subscription-cards">
        <?php foreach ( array_slice( $filtered, ( $number - 1 ) * 16, 16 ) as $row ) :
            $source = $sources[ $row['id'] ];
            $icon = prism_friend_favicon( $source['url'] );
            $date = $row['published'];
            $summary = prism_feed_text( $row['summary'] ?? '' );
            $summary = trim( preg_replace( '~(?:https?://|[^\s]+\.(?:jpe?g|webp|png)\b)\S*~iu', '', $summary ) ); ?>
            <article class="showcase-panel">
                <header>
                    <span class="foot-friend-avatar" aria-hidden="true"><?php echo esc_html( wp_html_excerpt( $source['name'], 1 ) ); ?>
                        <?php if ( $icon ) : ?><img src="<?php echo esc_url( $icon ); ?>" alt="" width="20" height="20" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?>
                    </span>
                    <span><?php echo esc_html( $source['name'] ); ?></span>
                    <?php if ( $date ) : ?><time datetime="<?php echo esc_attr( gmdate( DATE_W3C, $date ) ); ?>"><?php echo esc_html( wp_date( $row['today'] ? '今天 H:i' : 'Y-m-d', $date ) ); ?></time><?php endif; ?>
                </header>
                <h2><a href="<?php echo esc_url( $row['url'] ); ?>" rel="external noopener noreferrer" target="_blank"><?php echo esc_html( $row['title'] ); ?></a></h2>
                <?php if ( $summary && $summary !== $row['title'] ) : ?><p><?php echo esc_html( wp_html_excerpt( $summary, 52, '…' ) ); ?></p><?php endif; ?>
            </article>
        <?php endforeach; ?>
        </div>
        <?php if ( ! $filtered ) : ?><p class="showcase-empty"><?php echo $today ? '今天还没有新文章。' : '暂时没有订阅文章。'; ?></p><?php endif; ?>
        <?php if ( $pages > 1 ) : ?>
            <nav class="subscription-pages" aria-label="订阅翻页">
                <?php if ( $number > 1 ) : ?><a href="<?php echo esc_url( add_query_arg( 'feed_page', $number - 1, $filter ) ); ?>">← 上一页</a><?php endif; ?>
                <span><?php echo $number . ' / ' . $pages; ?></span>
                <?php if ( $number < $pages ) : ?><a href="<?php echo esc_url( add_query_arg( 'feed_page', $number + 1, $filter ) ); ?>">下一页 →</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</main>
<?php if ( ! $fragment ) get_footer(); ?>
