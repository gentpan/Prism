<?php
defined( 'ABSPATH' ) || exit;
global $wp_query;
$view = prism_list_view();
$phrase = trim( get_search_query( false ) );
$filters = [ 'all' => '全部', 'post' => '文章', 'page' => '页面', 'category' => '分类', 'post_tag' => '标签' ];
$requested = prism_search_scope();
$taxonomy = in_array( $requested, [ 'category', 'post_tag' ], true ) ? $requested : '';
$post_type = get_query_var( 'post_type' );
$scope = $taxonomy ?: ( in_array( $post_type, [ 'post', 'page' ], true ) ? $post_type : 'all' );
$scope_url = static function ( $key ) use ( $phrase ) {
    $params = [ 's' => $phrase ];
    if ( 'all' !== $key ) $params['prism_scope'] = $key;
    return prism_listing_link( add_query_arg( urlencode_deep( $params ), home_url( '/' ) ) );
};

// Post and page results retain the main WordPress query and its pagination.
$count = (int) $wp_query->found_posts;
$terms = [];
if ( $taxonomy ) {
    $terms = '' === $phrase ? [] : get_terms( [
        'taxonomy' => $taxonomy, 'name__like' => $phrase, 'hide_empty' => true,
        'orderby' => 'count', 'order' => 'DESC', 'update_term_meta_cache' => false,
    ] );
    if ( is_wp_error( $terms ) ) $terms = [];
    $count = count( $terms );
}

$words = '' !== $phrase && strlen( $phrase ) <= 600 ? preg_split( '/\s+/u', preg_quote( $phrase, '/' ), -1, PREG_SPLIT_NO_EMPTY ) : [];
$highlight = static function ( $text ) use ( $words ) {
    $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    if ( ! $words ) return esc_html( $text );
    $parts = preg_split( '/(' . implode( '|', $words ) . ')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
    if ( ! $parts ) return esc_html( $text );
    foreach ( $parts as $i => $part ) {
        $parts[ $i ] = $i % 2 ? '<mark>' . esc_html( $part ) . '</mark>' : esc_html( $part );
    }
    return implode( '', $parts );
};
get_header( null, [ 'hide_category_banner' => true ] );
?>
<main id="main" class="frame search-results-page results-<?php echo esc_attr( $view ); ?>">
    <?php do_action( 'prism_before_listing' ); ?>
    <header class="results-panel">
        <h1 class="screen-reader-text">搜索结果 · <?php echo esc_html( $phrase ); ?></h1>
        <form class="folio-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
            <?php do_action( 'prism_listing_search_fields' ); ?>
            <?php if ( 'all' !== $scope ) : ?>
                <input type="hidden" name="prism_scope" value="<?php echo esc_attr( $scope ); ?>">
            <?php endif; ?>
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><path d="m17 17 4 4"/></svg>
            <input type="search" name="s" aria-label="搜索关键词" placeholder="输入关键词" required value="<?php echo get_search_query(); ?>">
            <button type="submit">搜索</button>
        </form>
        <div class="results-controls">
            <nav aria-label="筛选搜索结果">
                <?php foreach ( $filters as $key => $label ) : ?>
                    <a href="<?php echo esc_url( $scope_url( $key ) ); ?>"<?php if ( $key === $scope ) echo ' aria-current="page"'; ?>><?php echo esc_html( $label ); ?></a>
                <?php endforeach; ?>
            </nav>
            <span class="results-count">共 <b><?php echo esc_html( number_format_i18n( $count ) ); ?></b> 条结果</span>
        </div>
    </header>
    <?php if ( ! $count ) : ?>
        <section class="results-empty">
            <?php echo prism_icon( 'search', 38, false, 'line' ); ?>
            <h2>没有找到<?php echo 'all' === $scope ? '相关内容' : '匹配的' . esc_html( $filters[ $scope ] ); ?></h2>
            <p>试试更短的关键词，或<?php if ( 'all' !== $scope ) : ?><a href="<?php echo esc_url( $scope_url( 'all' ) ); ?>">搜索全部内容</a><?php else : ?><a href="<?php echo esc_url( home_url( '/' ) ); ?>">返回首页</a><?php endif; ?>。</p>
        </section>
    <?php elseif ( $taxonomy ) : ?>
        <div id="articles" class="result-terms">
            <?php foreach ( $terms as $term ) :
                $link = get_term_link( $term );
                if ( is_wp_error( $link ) ) continue;
                ?>
                <a class="result-card" href="<?php echo esc_url( prism_listing_link( $link ) ); ?>">
                    <?php echo prism_icon( 'category' === $taxonomy ? 'category' : 'tag', 24, false, 'line' ); ?>
                    <h2><?php echo $highlight( $term->name ); ?></h2>
                    <span><?php echo esc_html( number_format_i18n( $term->count ) ); ?> 篇文章</span>
                    <span class="result-arrow" aria-hidden="true">↗</span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php else : ?>
        <div id="articles" class="result-list">
            <?php while ( have_posts() ) :
                the_post();
                $locked = post_password_required();
                $cover = ! $locked && 'index' !== $view ? get_the_post_thumbnail( get_the_ID(), 'medium_large', [
                    'alt' => '', 'class' => 'result-cover', 'data-no-zoom' => 'true', 'decoding' => 'async',
                ] ) : '';
                $summary = $locked ? '' : wp_strip_all_tags( get_the_excerpt(), true );
                $category = get_the_category()[0] ?? null;
                $tag = get_the_tags()[0] ?? null;
                $tag_link = $tag ? get_tag_link( $tag ) : '';
                $context = 'page' === get_post_type() ? '页面' : ( get_post_type_object( get_post_type() )->labels->singular_name ?? '文章' );
                ?>
                <article class="result-card<?php if ( $cover ) echo ' has-cover'; ?>">
                    <?php echo $cover; ?>
                    <div class="result-copy">
                        <div class="result-meta">
                            <?php if ( $category ) : ?>
                                <a href="<?php echo esc_url( prism_listing_link( get_category_link( $category ) ) ); ?>"><?php echo prism_category_icon( $category->term_id ) . esc_html( $category->name ); ?></a>
                            <?php else : ?>
                                <span><?php echo esc_html( $context ); ?></span>
                            <?php endif; ?>
                            <time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( get_the_date( 'Y.m.d' ) ); ?></time>
                            <?php if ( $tag_link && ! is_wp_error( $tag_link ) ) : ?>
                                <a class="result-tag" href="<?php echo esc_url( prism_listing_link( $tag_link ) ); ?>">#<?php echo esc_html( $tag->name ); ?></a>
                            <?php endif; ?>
                            <span class="result-arrow" aria-hidden="true">↗</span>
                        </div>
                        <h2><a href="<?php the_permalink(); ?>"><?php echo $highlight( prism_title() ); ?></a></h2>
                        <?php if ( $summary ) : ?><p><?php echo $highlight( wp_html_excerpt( $summary, 130, '…' ) ); ?></p><?php endif; ?>
                    </div>
                </article>
            <?php endwhile; ?>
        </div>
        <?php prism_pagination(); ?>
    <?php endif; ?>
</main>
<?php get_footer(); ?>
