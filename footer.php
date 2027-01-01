</div><!-- #prism-content -->
<footer id="activity-footer" class="foot-bounds">
    <div class="frame foot">
        <?php $views = prism_footer_pageviews( $view_endpoint ); ?>
        <div class="foot-info" data-pageview="<?php echo esc_url( $view_endpoint ); ?>">
            <?php prism_render_footer_friends(); ?>
            <span class="foot-credit">© <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?></span>
            <?php if ( prism_layouts()['footer_views'] ) : ?>
                <div class="foot-visits">
                    <?php $stats_page = prism_public_template_page( 'page-templates/stats.php' ); ?>
                    <?php if ( $stats_page ) : ?><a href="<?php echo esc_url( get_permalink( $stats_page ) ); ?>" title="查看站点统计"><?php else : ?><span><?php endif; ?>
                    <?php echo prism_icon( 'views', 16, false, 'line' ); ?>总浏览量 <b><?php echo esc_html( number_format_i18n( $views ) ); ?></b>
                    <?php if ( $stats_page ) : ?></a><?php else : ?></span><?php endif; ?>
                    <?php do_action( 'prism_footer_visit_details' ); ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="footer-tools prism-ui">
            <?php if ( apply_filters( 'prism_show_footer_social', prism_layouts()['footer_social'] ) ) prism_social_links(); ?>
            <input class="feed-address" aria-label="RSS 订阅地址" readonly value="<?php echo esc_url( get_feed_link() ); ?>">
        </div>
    </div>
</footer>
<a class="wp-watermark" href="https://wordpress.org/" target="_blank" rel="external noopener noreferrer"
   title="基于 WordPress 构建" aria-label="基于 WordPress 构建，访问 WordPress 官网（新窗口）">
    <img src="<?php echo esc_attr( prism_icon_uri( 'wordpress', false, 'solid' ) ); ?>" alt="" width="104" height="104" draggable="false">
</a>
<div class="back-to-top prism-ui"><a href="#top" aria-label="回到顶部">↑</a></div>
<div id="lookup" class="frame" data-search="<?php echo esc_url( rest_url( 'wp/v2/search' ) ); ?>">
    <?php get_search_form(); ?>
</div>
</div>
<?php // Keep the script-free fallback outside the fragments replaced during navigation.
if ( ! empty( $view_endpoint ) ) : ?>
    <noscript><img hidden alt="" width="1" height="1" src="<?php echo esc_url( $view_endpoint ); ?>"></noscript>
<?php endif; ?>
<?php wp_footer(); ?>
</body>
</html>
