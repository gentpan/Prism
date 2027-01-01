<?php
defined( 'ABSPATH' ) || exit;
the_post();
[ $caption, $body ] = prism_page_intro_content();
?>
<main id="main" class="frame showcase discovery">
    <?php get_template_part( 'template-parts/page-intro', null, [ 'caption' => $caption, 'icon' => 'map' ] ); ?>
    <?php if ( post_password_required() ) : ?>
        <div class="showcase-panel"><?php echo $body; ?></div>
    <?php else : ?>
        <div class="collection-body collection-visitors">
            <?php echo $body; ?>
            <p class="showcase-empty">暂无访问数据。</p>
        </div>
        <?php wp_link_pages(); ?>
    <?php endif; ?>
</main>
