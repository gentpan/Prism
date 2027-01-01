</div><!-- #prism-content -->
<footer id="activity-footer" class="foot-bounds">
    <div class="frame foot">
        <?php $views = prism_footer_pageviews( $view_endpoint ); ?>
        <div class="foot-info" data-pageview="<?php echo esc_url( $view_endpoint ); ?>">
            <?php prism_render_footer_friends(); ?>
            <span class="foot-credit">© <?php echo esc_html( wp_date( 'Y' ) ); ?> <b><?php bloginfo( 'name' ); ?></b></span>
            <?php if ( prism_layouts()['footer_views'] ) : ?>
                <div class="foot-visits">
                    <?php $stats_page = prism_public_template_page( 'page-templates/stats.php' ); ?>
                    <?php if ( $stats_page ) : ?><a href="<?php echo esc_url( get_permalink( $stats_page ) ); ?>" title="查看站点统计"><?php else : ?><span><?php endif; ?>
                    <?php echo prism_icon( 'views', 16, false, 'line' ); ?>总浏览量
                    <b class="views-full"><?php echo esc_html( number_format_i18n( $views ) ); ?></b>
                    <b class="views-compact"><?php echo esc_html( prism_compact_pageviews( $views ) ); ?></b>
                    <?php if ( $stats_page ) : ?></a><?php else : ?></span><?php endif; ?>
                    <?php if ( $view_endpoint && prism_layouts()['footer_presence'] ) : ?>
                        <span class="foot-online" title="最近 5 分钟活跃的浏览器数量" hidden>
                            <i aria-hidden="true"></i><b data-online></b> 人在线
                        </span>
                        <span class="foot-location" hidden>
                            <?php echo prism_icon( 'location', 16, false, 'line' ); ?>最近访客来自
                            <img width="19" height="14" alt="" referrerpolicy="no-referrer" hidden>
                            <span data-location></span>
                        </span>
                    <?php endif; ?>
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
<div id="lookup" class="frame" data-latest="<?php echo esc_url( rest_url( 'wp/v2/posts' ) ); ?>" data-search="<?php echo esc_url( rest_url( 'wp/v2/search' ) ); ?>">
    <?php get_search_form(); ?>
</div>
</div>
<?php // Keep the script-free fallback outside the fragments replaced during navigation.
if ( ! empty( $view_endpoint ) ) : ?>
    <noscript><img hidden alt="" width="1" height="1" src="<?php echo esc_url( $view_endpoint ); ?>"></noscript>
<?php endif; ?>
<?php wp_footer(); ?>
<?php
// Trusted administrator HTML. Keep scripts outside the region replaced by in-page navigation.
$prism_footer_code = get_option( 'prism_footer_code', '' );
if ( is_string( $prism_footer_code ) && '' !== $prism_footer_code ) {
    echo $prism_footer_code . "\n";
}
?>
</body>
</html>
