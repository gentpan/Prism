<?php
$previous = get_previous_post();
$next = get_next_post();
$exclude = [ get_the_ID() ];
foreach ( [ $previous, $next ] as $neighbor ) {
    if ( $neighbor ) $exclude[] = $neighbor->ID;
}

// Prefer shared tags, then fill empty slots with posts in the same category.
$related = [];
$limit = 12; // Keep up to four local batches, with only the first three cards visible.
foreach ( [ 'post_tag' => 'tag__in', 'category' => 'category__in' ] as $taxonomy => $filter ) {
    $terms = get_the_terms( get_the_ID(), $taxonomy );
    if ( ! $terms || is_wp_error( $terms ) ) continue;
    $matches = get_posts( [
        $filter => wp_list_pluck( $terms, 'term_id' ),
        'post__not_in' => $exclude,
        'numberposts' => $limit - count( $related ),
        'has_password' => false,
        'suppress_filters' => false,
    ] );
    foreach ( $matches as $match ) {
        $exclude[] = $match->ID;
        $related[] = $match;
    }
    if ( count( $related ) === $limit ) break;
}
if ( ! $previous && ! $next && ! $related ) return;
if ( $related ) {
    wp_prime_option_caches( array_map( static fn( $item ) => 'prism_article_views_' . $item->ID, $related ) );
    _prime_post_caches( array_filter( array_map( 'get_post_thumbnail_id', $related ) ), false );
}
?>
<section class="post-continue" aria-label="继续阅读">
    <?php if ( $previous || $next ) : ?>
        <nav class="post-tools" aria-label="文章导航">
            <?php foreach ( [ 'prev' => $previous, 'next' => $next ] as $direction => $neighbor ) :
                if ( ! $neighbor ) continue;
                $title = get_the_title( $neighbor ) ?: '无标题';
                $label = 'prev' === $direction ? '上一篇' : '下一篇';
                ?>
                <a class="post-<?php echo $direction; ?>" href="<?php echo esc_url( get_permalink( $neighbor ) ); ?>" rel="<?php echo $direction; ?>"
                    aria-label="<?php echo esc_attr( $label . '，' . $title ); ?>" title="<?php echo esc_attr( $title ); ?>">
                    <strong><?php echo esc_html( $title ); ?></strong>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <?php if ( $related ) : ?>
        <section class="related-panel" aria-labelledby="related-heading">
            <header class="related-head">
                <h2 id="related-heading">相关文章</h2>
                <?php if ( count( $related ) > 3 ) : ?>
                    <span class="prism-ui related-action"></span>
                <?php endif; ?>
            </header>
            <ul class="post-related" aria-live="polite" aria-atomic="true">
                <?php foreach ( $related as $index => $item ) :
                    $photo = get_the_post_thumbnail( $item, 'medium_large', [
                        'alt' => '', 'loading' => 'lazy', 'decoding' => 'async', 'fetchpriority' => 'auto',
                        'sizes' => '(max-width: 650px) 56vw, (max-width: 975px) 28vw, 264px',
                    ] );
                    ?>
                    <li<?php if ( $index >= 3 ) echo ' hidden'; ?>><a href="<?php echo esc_url( get_permalink( $item ) ); ?>">
                        <span class="related-cover<?php if ( $photo ) echo ' prism-photo'; ?>" aria-hidden="true">
                            <?php echo $photo ?: prism_icon( 'notes', 28, false, 'line' ); ?>
                        </span>
                        <span class="related-caption">
                            <span class="related-title"><?php echo esc_html( get_the_title( $item ) ?: '无标题' ); ?></span>
                            <span class="related-stats">
                                <span class="related-views"><span class="screen-reader-text">浏览量 </span><?php echo esc_html( number_format_i18n( prism_article_views( $item->ID ) ) ); ?></span>
                                <span class="related-comments"><span class="screen-reader-text">评论数 </span><?php echo esc_html( number_format_i18n( get_comments_number( $item ) ) ); ?></span>
                            </span>
                        </span>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</section>
