<?php if ( ! is_home() ) : ?>
<div class="feed-head" id="articles">
    <?php the_archive_title( '<h1>', '</h1>' ); ?>
    <?php if ( have_posts() ) : ?><div class="view prism-ui"></div><?php endif; ?>
</div>
<?php endif; ?>
<div class="entries">
    <?php
    if ( have_posts() ) {
        while ( have_posts() ) {
            the_post();
            get_template_part( 'template-parts/content', get_post_type() );
        }
    } else {
        get_template_part( 'template-parts/content', 'none' );
    }
    ?>
</div>
<?php prism_pagination(); ?>
