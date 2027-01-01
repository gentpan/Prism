<?php
/* Template Name: 订阅 */
prism_page_styles( 'discovery' );
get_header();
// Keep feed diagnostics out of the public page, including the no-script version.
$feed_message = static function ( $html ) {
    $tags = new WP_HTML_Tag_Processor( $html );
    if ( $tags->next_tag( [ 'class_name' => 'notice-error' ] ) ) {
        return '<p class="rss-unavailable">订阅源暂时无法加载，请稍后再试。</p>';
    }
    return $html;
};
add_filter( 'render_block_core/rss', $feed_message );
get_template_part( 'template-parts/collection', null, [ 'layout' => 'subscriptions' ] );
remove_filter( 'render_block_core/rss', $feed_message );
get_footer();
