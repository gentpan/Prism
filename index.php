<?php
if ( is_search() || is_category() || is_tag() || is_date() ) {
    get_template_part( 'template-parts/listing' );
    return;
}
get_header(); ?>
<main id="main" class="frame feed">
    <?php get_template_part( 'template-parts/feed' ); ?>
    <?php prism_pagination(); ?>
</main>
<?php get_footer(); ?>
