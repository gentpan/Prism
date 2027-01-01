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
$items = prism_subscription_items( $sources );
$limit = 10;
$page_count = max( 1, (int) ceil( count( $items ) / $limit ) );
$number = max( 1, min( (int) ( $_GET['feed_page'] ?? 1 ), $page_count ) );
$offset = ( $number - 1 ) * $limit;
// Follow the last visible URL if a scheduled sync moved the page boundary.
$after = $_GET['feed_after'] ?? '';
if ( $number > 1 && is_string( $after ) && $after !== '' ) {
    foreach ( $items as $index => $item ) {
        if ( sha1( $item['url'] ) === $after ) {
            $offset = $index + 1;
            break;
        }
    }
}
// Refresh all open pages together so a new post can displace an older card.
$pages = $fragment ? max( 1, min( (int) ( $_GET['feed_pages'] ?? 1 ), $page_count ) ) : 1;
$batch = array_slice( $items, $offset, $pages * $limit );
$next = $offset + count( $batch ) < count( $items ) ? add_query_arg( [
    'feed_page' => $number + $pages, 'feed_after' => sha1( $batch[ count( $batch ) - 1 ]['url'] ),
], get_permalink() ) : '';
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
        'stats' => $locked ? [] : [ '订阅源' => count( array_unique( array_column( $items, 'id' ) ) ), '文章' => count( $items ) ],
    ] ); ?>
    <?php if ( trim( $body ) ) : ?><div class="prose archive-copy"><?php echo $body; ?></div><?php wp_link_pages(); endif; ?>
    <?php if ( ! $locked ) : ?>
    <div class="subscription-stream" data-subscriptions>
        <div class="subscription-cards">
        <?php foreach ( $batch as $row ) :
            $source = $sources[ $row['id'] ];
            $icon = prism_friend_favicon( $source['url'] );
            $date = $row['updated'];
            $summary = prism_feed_text( $row['summary'] ?? '' );
            $summary = trim( preg_replace( '~(?:https?://|[^\s]+\.(?:jpe?g|webp|png)\b)\S*~iu', '', $summary ) ); ?>
            <article class="showcase-panel">
                <header>
                    <span class="foot-friend-avatar" aria-hidden="true"><?php echo esc_html( wp_html_excerpt( $source['name'], 1 ) ); ?>
                        <?php if ( $icon ) : ?><img src="<?php echo esc_url( $icon ); ?>" alt="" width="20" height="20" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?>
                    </span>
                    <span><?php echo esc_html( $source['name'] ); ?></span>
                    <?php if ( $date ) : ?><time datetime="<?php echo esc_attr( gmdate( DATE_W3C, $date ) ); ?>"><?php echo esc_html( wp_date( 'Y-m-d H:i', $date ) ); ?></time><?php endif; ?>
                </header>
                <h2><a href="<?php echo esc_url( $row['url'] ); ?>" rel="external noopener noreferrer" target="_blank"><?php echo esc_html( $row['title'] ); ?></a></h2>
                <?php if ( $summary && $summary !== $row['title'] ) : ?><p><?php echo esc_html( wp_html_excerpt( $summary, 52, '…' ) ); ?></p><?php endif; ?>
            </article>
        <?php endforeach; ?>
        </div>
        <?php if ( ! $items ) : ?><p class="showcase-empty">最近 <?php echo PRISM_FEED_WINDOW_DAYS; ?> 天没有订阅更新。</p><?php endif; ?>
        <div class="note-pager">
            <?php if ( $next ) : ?><a href="<?php echo esc_url( $next ); ?>" data-no-pjax>点击加载</a><?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</main>
<?php if ( ! $fragment ) get_footer(); ?>
