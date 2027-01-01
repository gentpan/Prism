<?php get_header(); ?>
<main id="main" class="frame reader"<?php if ( is_singular( 'post' ) && ! post_password_required() ) echo ' data-post-entry'; ?>>
    <?php
    while ( have_posts() ) {
        the_post();
        get_template_part( 'template-parts/content', 'singular' );
        if ( is_singular( 'post' ) && ! post_password_required() ) {
            get_template_part( 'template-parts/post-navigation' );
        }
        if ( comments_open() || get_comments_number() ) {
            comments_template();
        }
    }
    ?>
</main>
<?php get_footer(); ?>
