<?php
// Walker_Comment closes each list item after its nested replies.
$prism_item = $args['comment'];
$prism_admin = $prism_item->user_id && user_can( $prism_item->user_id, 'manage_options' );
$prism_friend = prism_comment_friend( $prism_item->comment_author_url );
$prism_initial = wp_html_excerpt( get_comment_author( $prism_item ), 1 );
$prism_parent = $prism_item->comment_parent ? get_comment( $prism_item->comment_parent ) : null;
$prism_details = apply_filters( 'prism_comment_details', [], $prism_item );
$prism_edit = current_user_can( 'edit_comment', $prism_item->comment_ID );
$prism_reply = '';
if ( '1' === $prism_item->comment_approved && 'comment' === get_comment_type( $prism_item ) ) {
    $prism_reply = get_comment_reply_link( array_merge( $args['args'], [
        'add_below' => 'div-comment', 'depth' => $args['depth'],
        'reply_text' => '回复', 'reply_to_text' => '回复 %s', 'login_text' => '登录后回复',
    ] ), $prism_item );
}
?>
<li <?php comment_class( 'discussion-item', $prism_item ); ?> id="comment-<?php comment_ID(); ?>">
    <article class="comment-body" id="div-comment-<?php comment_ID(); ?>">
        <header class="comment-author">
            <div class="comment-portrait" aria-hidden="true">
                <?php echo esc_html( $prism_initial ); ?>
                <?php echo get_avatar( $prism_item, $args['args']['avatar_size'], 'blank', '', [ 'loading' => 'lazy' ] ); ?>
            </div>
            <div class="comment-info">
                <strong>
                    <?php echo get_comment_author_link( $prism_item ); ?>
                    <?php if ( $prism_admin ) : ?>
                        <span class="comment-badge is-admin" role="img" aria-label="管理员" title="管理员"></span>
                    <?php endif; ?>
                    <?php if ( $prism_friend ) :
                        $prism_label = '友链网站 · ' . $prism_friend; ?>
                        <span class="comment-badge is-friend" role="img" aria-label="<?php echo esc_attr( $prism_label ); ?>" title="<?php echo esc_attr( $prism_label ); ?>"></span>
                    <?php endif; ?>
                </strong>
                <a class="comment-time" href="<?php echo esc_url( get_comment_link( $prism_item ) ); ?>">
                    <time datetime="<?php comment_time( 'c' ); ?>"><?php echo esc_html( get_comment_date( 'Y.m.d' ) . ' ' . get_comment_time( 'H:i' ) ); ?></time>
                </a>
                <?php foreach ( $prism_details as $prism_label => $prism_value ) :
                    if ( ! is_scalar( $prism_value ) || '' === trim( (string) $prism_value ) ) continue;
                    ?>
                    <span class="comment-detail"><span class="screen-reader-text"><?php echo esc_html( $prism_label ); ?></span><?php echo esc_html( $prism_value ); ?></span>
                <?php endforeach; ?>
            </div>
        </header>
        <div class="comment-content">
            <?php if ( '0' === $prism_item->comment_approved ) : ?><p class="awaiting">你的评论正在等待审核。</p><?php endif; ?>
            <?php if ( $prism_parent && '1' === $prism_parent->comment_approved && $prism_parent->comment_post_ID === $prism_item->comment_post_ID ) : ?>
                <span class="in-reply-to"><a href="<?php echo esc_url( get_comment_link( $prism_parent ) ); ?>" title="<?php echo esc_attr( wp_html_excerpt( get_comment_text( $prism_parent ), 180, '…' ) ); ?>">@<?php echo esc_html( get_comment_author( $prism_parent ) ); ?></a></span>
            <?php endif; ?>
            <div class="comment-copy"><?php comment_text( $prism_item, $args['args'] ); ?></div>
        </div>
        <?php if ( $prism_edit || $prism_reply ) : ?>
            <div class="comment-actions" data-id="<?php comment_ID(); ?>"
                <?php if ( $prism_edit ) : ?>
                    data-edit="<?php echo esc_url( rest_url( 'wp/v2/comments/' . $prism_item->comment_ID ) ); ?>"
                    data-original="<?php echo esc_attr( wp_json_encode( $prism_item->comment_content, JSON_HEX_AMP ) ); ?>"
                <?php endif; ?>>
                <?php echo $prism_reply; ?>
            </div>
        <?php endif; ?>
    </article>
