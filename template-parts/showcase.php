<?php
defined( 'ABSPATH' ) || exit;
$layout = $args['layout'];
$icons = [ 'about' => 'about', 'friends' => 'links', 'gear' => 'camera', 'goods' => 'gift' ];
prism_page_styles();
get_header();
the_post();
$locked = post_password_required();
[ $caption, $body ] = prism_page_intro_content( 'about' !== $layout );
$stats = [];
if ( ! $locked ) {
    if ( 'about' === $layout ) {
        $stats = [
            '文章' => (int) wp_count_posts()->publish,
            '说说' => array_sum( array_map( static fn( $type ) => (int) wp_count_posts( $type )->publish, prism_note_types() ) ),
            '评论' => (int) wp_count_comments()->approved,
        ];
    } else {
        $friends = 'friends' === $layout;
        if ( $friends ) $body = prism_bookmark_list( get_post() ) ?: $body;
        $items = $groups = $depth = 0;
        $html = new WP_HTML_Tag_Processor( $body );
        while ( $html->next_tag( [ 'tag_closers' => 'visit' ] ) ) {
            $tag = $html->get_tag();
            if ( 'DIV' === $tag || 'UL' === $tag ) {
                if ( $html->is_tag_closer() ) {
                    $depth = max( 0, $depth - 1 );
                    continue;
                }
                if ( ! $depth && ! $friends && $html->has_class( 'wp-block-media-text' ) ) ++$items;
                ++$depth;
            } elseif ( ! $html->is_tag_closer() ) {
                if ( $friends && 'LI' === $tag && 1 === $depth ) ++$items;
                if ( $friends && 'A' === $tag && 1 === $depth ) {
                    $url = $html->get_attribute( 'href' );
                    $favicon = prism_friend_favicon( $url );
                    $avatar = prism_friend_avatar( $url );
                    if ( $avatar ) $html->set_attribute( 'data-avatar', esc_url_raw( $avatar ) );
                    if ( $favicon ) $html->set_attribute( 'data-favicon', $favicon );
                }
                if ( 'H2' === $tag && ! $depth ) ++$groups;
            }
        }
        if ( $friends ) $body = $html->get_updated_html();
        $labels = [ 'friends' => '站点', 'gear' => '器材', 'goods' => '好物' ];
        $stats[ $labels[ $layout ] ] = $items;
        if ( $groups ) $stats[ $friends ? '分组' : '分类' ] = $groups;
    }
}
?>
<main id="main" class="frame showcase showcase-<?php echo esc_attr( $layout ); ?>">
    <?php get_template_part( 'template-parts/page-intro', null, [ 'icon' => $icons[ $layout ], 'caption' => $caption, 'stats' => $stats ] ); ?>
    <?php if ( $locked ) : ?>
        <div class="showcase-panel"><?php echo $body; ?></div>
    <?php elseif ( 'about' === $layout ) : ?>
        <?php get_template_part( 'template-parts/profile', null, [ 'body' => $body ] ); ?>
    <?php else : ?>
        <div class="showcase-body" data-showcase="<?php echo esc_attr( $layout ); ?>">
            <?php echo $body; ?>
            <?php if ( ! $items ) : ?><p class="showcase-empty"><?php echo esc_html( [ 'gear' => '还没有添加器材。', 'friends' => '还没有添加友链。', 'goods' => '还没有添加好物。' ][ $layout ] ); ?></p><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php wp_link_pages(); ?>
    <?php if ( comments_open() || get_comments_number() ) : ?>
        <div class="reader"><?php comments_template(); ?></div>
    <?php endif; ?>
</main>
<?php get_footer(); ?>
