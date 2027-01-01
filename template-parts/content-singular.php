<?php
$prism_article = is_singular( 'post' );
$prism_cover = $prism_article && ! post_password_required() && has_post_thumbnail()
    ? get_the_post_thumbnail( get_the_ID(), 'large', [
        'loading' => 'eager', 'decoding' => 'async', 'fetchpriority' => 'high',
        'sizes' => '(max-width: 974px) 93vw, 900px',
    ] ) : '';
?>
<article <?php post_class( $prism_article && ! $prism_cover ? 'post-panel' : '' ); ?>>
    <?php if ( $prism_article ) : ?>
        <?php if ( $prism_cover ) : ?>
            <header class="post-cover">
                <div class="prism-photo post-photo" data-no-zoom><?php echo $prism_cover; ?></div>
        <?php endif; ?>
        <?php if ( ! post_password_required() ) : ?>
            <div class="post-corners">
                <div class="post-byline">
                    <?php if ( comments_open() || get_comments_number() ) : ?>
                        <a href="#comments" title="评论数">
                            <?php echo prism_icon( 'comment', 15, false, 'line' ); ?>
                            <span data-comment-count><?php echo esc_html( number_format_i18n( get_comments_number() ) ); ?></span>
                            <span class="screen-reader-text">条评论</span>
                        </a>
                    <?php endif; ?>
                    <span title="热度">
                        <?php echo prism_icon( 'views', 15, false, 'line' ); ?>
                        <span class="screen-reader-text">热度</span>
                        <span data-post-views><?php echo esc_html( number_format_i18n( prism_article_views( get_the_ID() ) ) ); ?></span>
                    </span>
                </div>
            </div>
        <?php endif; ?>
        <?php prism_post_heading(); ?>
        <?php if ( $prism_cover ) : ?></header><?php endif; ?>
    <?php elseif ( ! empty( $args['page_banner'] ) ) :
        get_template_part( 'template-parts/page-intro', null, [ 'icon' => 'write' ] );
    else : ?>
        <h1><?php echo esc_html( prism_title() ); ?></h1>
    <?php endif; ?>
    <?php if ( ! $prism_article ) prism_post_photo(); ?>
    <div class="article-body<?php if ( $prism_cover ) echo ' post-panel'; ?>">
        <div class="prose"><?php the_content(); wp_link_pages(); ?></div>
        <?php if ( $prism_article ) :
            $prism_permalink = get_permalink();
            if ( ! post_password_required() ) :
                $prism_author_id = (int) get_the_author_meta( 'ID' );
                $prism_author = get_the_author() ?: get_bloginfo( 'name' );
                $prism_title = html_entity_decode( prism_title(), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                $prism_subject = rawurlencode( $prism_title );
                $prism_url = rawurlencode( $prism_permalink );
                $prism_share = [
                    'mastodon' => [ 'Mastodon', "https://share.joinmastodon.org/#text={$prism_subject}%20{$prism_url}" ],
                    'x'        => [ 'X', "https://twitter.com/intent/tweet?text={$prism_subject}&url={$prism_url}" ],
                    'bluesky'  => [ 'Bluesky', "https://bsky.app/intent/compose?text={$prism_subject}%20{$prism_url}" ],
                    'telegram' => [ 'Telegram', "https://t.me/share/url?url={$prism_url}&text={$prism_subject}" ],
                    'mail'     => [ '邮件', "mailto:?subject={$prism_subject}&body={$prism_url}" ],
                ]; ?>
                <footer id="post-credit" class="post-credit" aria-label="文章版权与分享">
                    <span class="credit-mark" aria-hidden="true"></span>
                    <div class="credit-head">
                        <strong><?php echo esc_html( $prism_title ); ?></strong>
                        <time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( get_the_date( 'Y.m.d H:i' ) ); ?></time>
                    </div>
                    <div class="credit-source">
                        <a href="<?php echo esc_url( $prism_permalink ); ?>" rel="bookmark" data-no-pjax><?php echo esc_html( rawurldecode( $prism_permalink ) ); ?></a>
                        <button type="button" hidden aria-label="复制文章链接" title="复制链接"></button>
                    </div>
                    <div class="credit-row">
                        <div class="post-terms">
                            <a class="credit-author" href="<?php echo esc_url( get_author_posts_url( $prism_author_id ) ); ?>" rel="author">
                                <span class="identity-face" aria-hidden="true" data-no-zoom>
                                    <?php echo esc_html( wp_html_excerpt( $prism_author, 1 ) ); ?>
                                    <?php echo get_avatar( $prism_author_id, 64, '', '', [ 'loading' => 'lazy', 'extra_attr' => 'referrerpolicy="no-referrer"' ] ); ?>
                                </span>
                                <span><?php echo esc_html( $prism_author ); ?></span>
                            </a>
                            <?php prism_article_categories(); ?>
                            <?php the_tags( '<span class="post-taxonomy">', '', '</span>' ); ?>
                        </div>
                        <div class="credit-share" role="group" aria-label="分享文章">
                            <span>分享</span>
                            <?php foreach ( $prism_share as $prism_icon => [ $prism_label, $prism_href ] ) : ?>
                                <a href="<?php echo esc_url( $prism_href ); ?>" aria-label="分享到<?php echo esc_attr( $prism_label ); ?>" title="<?php echo esc_attr( $prism_label ); ?>"
                                   <?php if ( 'mail' !== $prism_icon ) echo 'target="_blank" rel="noopener noreferrer"'; ?>
                                   style="--share-icon:url(&quot;<?php echo esc_attr( prism_icon_uri( $prism_icon, false, 'solid' ) ); ?>&quot;)"></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </footer>
            <?php endif; ?>
            <div class="post-tools prism-ui" data-permalink="<?php echo esc_url( $prism_permalink ); ?>">
                <?php the_post_navigation( [ 'prev_text' => '← <span>%title</span>', 'next_text' => '<span>%title</span> →' ] ); ?>
            </div>
        <?php elseif ( is_single() && ! post_password_required() ) :
            the_tags( '<div class="post-taxonomy">', '', '</div>' );
        endif; ?>
    </div>
</article>
