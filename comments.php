<?php
if ( post_password_required() ) return;
$asr = prism_asr_attributes();
?>
<section id="comments" aria-label="评论区">
    <?php if ( have_comments() ) : ?>
        <section class="discussion-card" aria-labelledby="discussion">
            <header class="discussion-head">
                <h2 class="discussion-heading" id="discussion">
                    <?php echo get_comments_number() ? esc_html( number_format_i18n( get_comments_number() ) ) . ' 条评论' : '评论'; ?>
                </h2>
                <?php if ( comments_open() ) : ?>
                    <span class="prism-ui"><a class="discussion-write" href="#respond">写评论</a></span>
                <?php endif; ?>
            </header>
            <div class="discussion-dialog-root"></div>
            <ol class="discussion"<?php if ( is_user_logged_in() ) : ?> data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"<?php endif; ?>>
                <?php wp_list_comments( [
                    'style' => 'ol', 'avatar_size' => 44, 'short_ping' => true,
                    'callback' => static function ( $comment, $args, $depth ) {
                        get_template_part( 'template-parts/comment', null, compact( 'comment', 'args', 'depth' ) );
                    },
                ] ); ?>
            </ol>
            <?php prism_pagination( true ); ?>
            <?php if ( ! comments_open() ) : ?><p class="comment-notes">评论已关闭</p><?php endif; ?>
        </section>
    <?php endif; ?>
    <?php comment_form( [
        'title_reply'          => '发表评论',
        'title_reply_to'       => '回复 %s',
        'title_reply_before'   => '<h2 id="reply-title" class="comment-reply-title">',
        'title_reply_after'    => '</h2>',
        'cancel_reply_link'    => '取消回复',
        'logged_in_as'         => prism_comment_identity(),
        'comment_notes_before' => '<div class="visitor-identity" data-comment-cookies="' . prism_comment_cookie_config() . '"></div>',
        'comment_field'        => '<p class="comment-form-comment"><label class="screen-reader-text" for="comment">评论内容（必填）</label><textarea id="comment" name="comment" rows="5" maxlength="65525" placeholder="写下你的想法……" required></textarea></p>',
        'label_submit'         => '提交评论',
        'submit_button'        => '<span class="comment-action prism-ui"' . $asr . '><button name="%1$s" type="submit" id="%2$s" class="%3$s" value="%4$s">%4$s</button></span>',
    ] ); ?>
</section>
