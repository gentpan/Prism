<?php
prism_page_styles( 'discovery' );
get_header();
?>
<main id="main" class="frame showcase discovery missing">
    <?php get_template_part( 'template-parts/page-intro', null, [ 'icon' => 'explore', 'title' => '找不到这个页面' ] ); ?>
    <div class="showcase-panel missing-body">
        <strong class="missing-code">404</strong>
        <div>
            <p>页面可能已移走，或者网址有误。试试站内搜索吧。</p>
            <?php get_search_form(); ?>
            <nav aria-label="继续浏览">
                <a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo prism_icon( 'home', 20 ); ?>返回首页</a>
                <a href="<?php echo esc_url( prism_random_link() ); ?>" data-no-pjax><?php echo prism_icon( 'random', 20 ); ?>随机文章</a>
            </nav>
        </div>
    </div>
    <?php get_template_part( 'template-parts/recent' ); ?>
</main>
<?php get_footer(); ?>
