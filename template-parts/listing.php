<?php
defined( 'ABSPATH' ) || exit;
global $wp_query;
$view = prism_list_view();
$search = is_search();
$term = is_category() || is_tag() ? get_queried_object() : null;
$by_month = is_year();
$icon = $search ? 'search' : ( is_category() ? 'category' : ( is_tag() ? 'tag' : 'calendar' ) );
$heading = $term ? $term->name : ( $search ? '搜索结果' : wp_strip_all_tags( get_the_archive_title() ) );
if ( $by_month ) $heading = get_query_var( 'year' ) . ' 年';
if ( is_month() ) $heading = get_the_date( 'Y 年 n 月' );
if ( is_day() ) $heading = get_the_date( 'Y 年 n 月 j 日' );
$desc = $term ? trim( wp_strip_all_tags( $term->description ) ) : '';
$banner = 'journal' === $view && is_category() ? prism_category_banner( $term ) : '';
$groups = [];
$post_groups = [];
foreach ( $wp_query->posts as $story ) {
    $key = get_the_date( $by_month ? 'm' : 'Y', $story );
    $groups[ $key ] = ( $groups[ $key ] ?? 0 ) + 1;
    if ( 'post' === $story->post_type ) $post_groups[ $key ] = true;
}
$count = (int) $wp_query->found_posts;
$unit = $search ? ' 条结果' : ' 篇文章';
$phrase = trim( get_search_query( false ) );
$highlight = static function ( $text ) use ( $phrase ) {
    if ( '' === $phrase || strlen( $phrase ) > 600 ) return esc_html( $text );
    $words = preg_split( '/\s+/u', preg_quote( $phrase, '/' ), -1, PREG_SPLIT_NO_EMPTY );
    if ( ! $words ) return esc_html( $text );
    $parts = preg_split( '/(' . implode( '|', $words ) . ')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
    foreach ( $parts as $i => $part ) {
        $parts[ $i ] = $i % 2 ? '<mark>' . esc_html( $part ) . '</mark>' : esc_html( $part );
    }
    return implode( '', $parts );
};
get_header( null, [ 'hide_category_banner' => true ] );
?>
<main id="main" class="frame folio folio-<?php echo esc_attr( $view ); ?>">
    <?php do_action( 'prism_before_listing' ); ?>
    <div class="folio-paper" id="articles">
        <header class="folio-heading<?php if ( $banner ) echo ' has-cover'; ?>">
            <?php if ( $banner ) : ?><img class="folio-banner" alt="" src="<?php echo esc_url( $banner ); ?>" fetchpriority="high"><?php endif; ?>
            <div class="folio-top">
                <h1>
                    <?php $badge = is_category() ? prism_category_icon( $term->term_id ) : ''; ?>
                    <?php if ( $badge ) : echo $badge; else : ?>
                        <span class="prism-category-icon is-preset" aria-hidden="true" style="--category-icon:url(&quot;<?php echo esc_attr( prism_icon_uri( $icon, false, 'line' ) ); ?>&quot;)"></span>
                    <?php endif; ?>
                    <?php echo esc_html( $heading ); ?>
                </h1>
                <span class="folio-count"><b><?php echo esc_html( number_format_i18n( $count ) ); ?></b><?php echo esc_html( $unit ); ?></span>
            </div>
            <?php if ( $desc ) : ?><p><?php echo esc_html( $desc ); ?></p><?php endif; ?>
            <?php if ( $search ) : ?>
                <form class="folio-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
                    <?php do_action( 'prism_listing_search_fields' ); ?>
                    <input type="search" name="s" aria-label="搜索关键词" placeholder="搜索文章" required value="<?php echo get_search_query(); ?>">
                    <button>搜索</button>
                </form>
            <?php endif; ?>
        </header>
        <?php
        $prev = null;
        while ( have_posts() ) :
            the_post();
            $key = get_the_date( $by_month ? 'm' : 'Y' );
            if ( $prev !== $key ) :
                if ( null !== $prev ) echo '</div></section>';
                $prev = $key;
                $label = $by_month ? $key . ' 月' : $key;
                $url = $by_month ? get_month_link( get_the_date( 'Y' ), (int) $key ) : get_year_link( (int) $key );
                ?>
                <section class="folio-period" aria-labelledby="period-<?php echo esc_attr( $key ); ?>">
                    <div class="folio-divider">
                        <h2 id="period-<?php echo esc_attr( $key ); ?>">
                            <?php if ( isset( $post_groups[ $key ] ) ) : ?>
                                <a href="<?php echo esc_url( prism_listing_link( $url ) ); ?>" aria-label="<?php echo esc_attr( '查看' . ( $by_month ? get_the_date( 'Y 年 n 月' ) : $key . ' 年' ) . '的全部文章' ); ?>"><?php echo esc_html( $label ); ?></a>
                            <?php else : ?>
                                <?php echo esc_html( $label ); ?>
                            <?php endif; ?>
                        </h2>
                        <span><?php echo $wp_query->max_num_pages > 1 ? '本页 ' : ''; ?><?php echo (int) $groups[ $key ]; ?> <?php echo $search ? '条' : '篇'; ?></span>
                    </div>
                    <div class="folio-items">
            <?php endif;
            $locked = post_password_required();
            $thumb = 'index' !== $view && ! $locked ? get_the_post_thumbnail( get_the_ID(), 'medium_large', [
                'alt' => '', 'class' => 'folio-photo', 'data-no-zoom' => 'true', 'decoding' => 'async',
            ] ) : '';
            $tags = get_the_tags() ?: [];
            $categories = get_the_category();
            $context = ! is_category() && $categories ? $categories[0]->name : '';
            if ( 'page' === get_post_type() ) $context = '页面';
            elseif ( 'post' !== get_post_type() ) $context = get_post_type_object( get_post_type() )->labels->singular_name;
            $text = '';
            if ( ! $locked && ( $search || 'journal' === $view || ( 'gallery' === $view && ! $thumb ) ) ) {
                $text = wp_strip_all_tags( get_the_excerpt(), true );
                $text = wp_html_excerpt( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 90, '…' );
            }
            ?>
            <article class="folio-story<?php if ( $thumb ) echo ' with-photo'; ?>">
                <?php echo $thumb; ?>
                <?php if ( 'gallery' === $view && ! $thumb ) echo prism_icon( 'write', 34, false, 'line' ); ?>
                <time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date( 'm.d' ) ); ?></time>
                <h3><a href="<?php the_permalink(); ?>"><?php echo $highlight( html_entity_decode( prism_title(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ); ?></a></h3>
                <?php if ( $text ) : ?><p><?php echo $highlight( $text ); ?></p><?php endif; ?>
                <div class="folio-tags">
                    <?php if ( $context ) : ?><span><?php echo ( 'post' === get_post_type() && $categories ? prism_category_icon( $categories[0]->term_id ) : '' ) . esc_html( $context ); ?></span><?php endif; ?>
                    <?php
                    $shown = 0;
                    foreach ( $tags as $tag ) :
                        if ( is_tag( $tag->term_id ) ) continue;
                        $link = get_tag_link( $tag );
                        if ( is_wp_error( $link ) ) continue;
                        ?>
                        <a href="<?php echo esc_url( prism_listing_link( $link ) ); ?>">#<?php echo esc_html( $tag->name ); ?></a>
                        <?php if ( ++$shown >= ( $context ? 1 : 2 ) ) break;
                    endforeach; ?>
                </div>
                <span class="folio-arrow" aria-hidden="true">↗</span>
            </article>
        <?php endwhile;
        if ( null !== $prev ) echo '</div></section>';
        else get_template_part( 'template-parts/content', 'none' );
        prism_pagination();
        ?>
    </div>
</main>
<?php get_footer(); ?>
