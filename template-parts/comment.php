<?php
// Walker_Comment closes each list item after its nested replies.
$prism_item = $args['comment'];
$prism_initial = wp_html_excerpt( get_comment_author( $prism_item ), 1 );
$prism_parent = $prism_item->comment_parent ? get_comment( $prism_item->comment_parent ) : null;
$prism_details = apply_filters( 'prism_comment_details', [], $prism_item );
$prism_source = prism_comment_source( $prism_item );
$prism_timestamp = prism_comment_timestamp( $prism_item );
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
                    <?php foreach ( prism_comment_badges( $prism_item ) as $badge ) : ?>
                        <span class="comment-badge-slot"><span class="comment-badge is-<?php echo esc_attr( $badge['type'] ); ?>" role="img" aria-label="<?php echo esc_attr( $badge['label'] ); ?>" title="<?php echo esc_attr( $badge['title'] ); ?>"></span></span>
                    <?php endforeach; ?>
                </strong>
                <span class="comment-time">
                    <a href="<?php echo esc_url( get_comment_link( $prism_item ) ); ?>" title="<?php echo esc_attr( get_comment_date( 'Y-m-d H:i', $prism_item ) ); ?>">
                        <time datetime="<?php echo esc_attr( gmdate( 'c', $prism_timestamp ) ); ?>"><?php echo esc_html( prism_comment_age( $prism_timestamp ) ); ?></time>
                    </a>
                </span>
                <?php foreach ( $prism_details as $prism_label => $prism_value ) :
                    if ( ! is_scalar( $prism_value ) || '' === trim( (string) $prism_value ) ) continue;
                    ?>
                    <span class="comment-detail"><span class="screen-reader-text"><?php echo esc_html( $prism_label ); ?></span><?php echo esc_html( $prism_value ); ?></span>
                <?php endforeach; ?>
            </div>
            <?php if ( $prism_source ) : ?>
                <span class="comment-source">
                    <?php $devices = array_filter( [ $prism_source['browser'] ?? null, $prism_source['system'] ?? null ] );
                    if ( $devices ) : ?>
                        <span class="comment-devices">
                            <?php foreach ( $devices as [ $name, $icon ] ) : ?>
                                <button type="button" data-device="<?php echo esc_attr( $icon ); ?>" aria-label="<?php echo esc_attr( $name ); ?>" title="<?php echo esc_attr( $name ); ?>"></button>
                            <?php endforeach; ?>
                        </span>
                    <?php endif; ?>
                    <?php if ( isset( $prism_source['lookup'] ) ) : ?>
                        <span data-comment-region="<?php echo esc_url( $prism_source['lookup'] ); ?>"></span>
                    <?php elseif ( isset( $prism_source['region'] ) ) : ?>
                        <span data-comment-region="">
                            <span class="comment-region" title="<?php echo esc_attr( $prism_source['detail'] ); ?>">
                                <span class="screen-reader-text">IP 属地</span>
                                <?php if ( isset( $prism_source['flag'] ) ) : ?>
                                    <span class="fi fi-<?php echo esc_attr( $prism_source['flag'] ); ?> fis" data-flag="<?php echo esc_attr( $prism_source['flag'] ); ?>" aria-hidden="true"></span>
                                <?php endif; ?>
                                <span class="region-name"><?php echo esc_html( $prism_source['region'] ); ?></span>
                            </span>
                        </span>
                    <?php endif; ?>
                </span>
            <?php endif; ?>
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
