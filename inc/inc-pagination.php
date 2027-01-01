<?php
defined( 'ABSPATH' ) || exit;

function prism_pagination( $comments = false ) {
    global $wp_query;
    if ( $comments && ! get_option( 'page_comments' ) ) return;
    $total = $comments ? get_comment_pages_count() : (int) $wp_query->max_num_pages;
    if ( $total < 2 ) return;

    $page = max( 1, (int) get_query_var( $comments ? 'cpage' : 'paged' ) );
    $args = [
        'total'        => $total,
        'current'      => $page,
        'type'         => 'plain',
        'mid_size'     => 1,
        'prev_text'    => '<span>上一页</span>',
        'next_text'    => '<span>下一页</span>',
        'add_fragment' => $comments ? '#discussion' : '#articles',
        'echo'         => false,
    ];
    $links = $comments ? paginate_comments_links( $args ) : paginate_links( $args );
    if ( ! $links ) return;
    ?>
    <nav class="prism-pages prism-ui" aria-label="<?php echo $comments ? '评论分页' : '文章分页'; ?>">
        <div class="page-track">
            <?php if ( $page === 1 ) : ?><span class="prev page-numbers" aria-hidden="true"></span><?php endif; ?>
            <?php echo wp_kses_post( $links ); ?>
            <?php if ( $page === $total ) : ?><span class="next page-numbers" aria-hidden="true"></span><?php endif; ?>
        </div>
    </nav>
    <?php
}
