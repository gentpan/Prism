<?php
defined( 'ABSPATH' ) || exit;
the_post();
[ $caption, $body ] = prism_page_intro_content();
$layout = $args['layout'];
$visitors = 'visitors' === $layout;
?>
<main id="main" class="frame showcase discovery">
    <?php get_template_part( 'template-parts/page-intro', null, [ 'caption' => $caption, 'icon' => $visitors ? 'map' : 'rss' ] ); ?>
    <?php if ( post_password_required() ) : ?>
        <div class="showcase-panel"><?php echo $body; ?></div>
    <?php else : ?>
        <div class="collection-body collection-<?php echo esc_attr( $layout ); ?>">
            <?php echo $body; ?>
            <p class="showcase-empty"><?php echo $visitors ? '暂无访问数据。' : '还没有订阅内容。'; ?></p>
        </div>
        <?php wp_link_pages(); ?>
    <?php endif; ?>
</main>
