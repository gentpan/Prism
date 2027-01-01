<?php
$prism_has_banner = ! post_password_required() && get_post_meta( get_queried_object_id(), '_prism_page_banner', true );
if ( $prism_has_banner ) prism_page_styles();
get_header();
?>
<main id="main" class="frame reader">
    <?php
    while ( have_posts() ) {
        the_post();
        get_template_part( 'template-parts/content', 'singular', [ 'page_banner' => $prism_has_banner ] );
        if ( comments_open() || get_comments_number() ) {
            comments_template();
        }
    }
    ?>
</main>
<?php get_footer(); ?>
