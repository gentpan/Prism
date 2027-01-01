<article <?php post_class(); ?>>
    <?php if ( is_singular( 'post' ) ) : ?>
        <?php prism_post_heading(); ?>
        <div class="meta post-meta">
            <?php foreach ( get_the_category() as $prism_index => $prism_term ) : ?>
                <?php if ( $prism_index ) echo ' · '; ?>
                <a href="<?php echo esc_url( get_category_link( $prism_term ) ); ?>" rel="category tag"><?php echo prism_category_icon( $prism_term->term_id ) . esc_html( $prism_term->name ); ?></a>
            <?php endforeach; ?>
            <time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( get_the_date( 'Y 年 n 月 j 日' ) ); ?></time>
            <?php if ( comments_open() || get_comments_number() ) : ?>
                <a href="<?php echo get_comments_number() ? '#discussion' : '#respond'; ?>"><?php echo get_comments_number() ? esc_html( number_format_i18n( get_comments_number() ) ) . ' 条评论' : '发表评论'; ?></a>
            <?php endif; ?>
            <?php if ( ! post_password_required() ) : ?>
                <span class="article-listen" data-audio="<?php echo esc_url( prism_article_audio() ); ?>"></span>
            <?php endif; ?>
        </div>
    <?php elseif ( ! empty( $args['page_banner'] ) ) :
        get_template_part( 'template-parts/page-intro', null, [ 'icon' => 'write' ] );
    else : ?>
        <h1><?php echo esc_html( prism_title() ); ?></h1>
    <?php endif; ?>
    <?php prism_post_photo(); ?>
    <div class="article-body">
        <div class="prose"><?php the_content(); wp_link_pages(); ?></div>
        <?php if ( is_single() ) the_tags( '<div class="post-taxonomy">#', '　#', '</div>' ); ?>
        <?php if ( is_singular( 'post' ) ) : ?>
            <?php if ( ! post_password_required() ) : ?>
                <aside class="post-credit" aria-label="版权信息">
                    <strong>© <?php echo esc_html( get_the_date( 'Y' ) . ' ' . get_the_author() ); ?></strong>
                    <p>转载时请注明作者并附上<a href="<?php echo esc_url( get_permalink() ); ?>" rel="bookmark">原文链接</a>。</p>
                    <span aria-hidden="true">©</span>
                </aside>
            <?php endif; ?>
            <div class="post-tools prism-ui" data-permalink="<?php echo esc_url( get_permalink() ); ?>">
                <?php the_post_navigation( [ 'prev_text' => '← <span>%title</span>', 'next_text' => '<span>%title</span> →' ] ); ?>
            </div>
        <?php endif; ?>
    </div>
</article>
