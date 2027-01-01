<article <?php post_class( 'entry' ); ?>>
    <a class="entry-link" href="<?php the_permalink(); ?>">
        <div>
            <div class="meta"><?php prism_meta(); ?><?php if ( is_sticky() ) : ?><span class="sticky-mark prism-ui">置顶</span><?php endif; ?></div>
            <h2><?php echo esc_html( prism_title() ); ?></h2>
            <?php if ( ! post_password_required() ) : ?>
                <p><?php echo esc_html( wp_html_excerpt( wp_strip_all_tags( get_the_excerpt() ), 92, '…' ) ); ?></p>
            <?php endif; ?>
        </div>
        <span class="arrow" aria-hidden="true">↗</span>
    </a>
    <?php prism_post_photo( true ); ?>
</article>
