<?php
/* Template Name: 访客来源 */
prism_page_styles( 'discovery' );
get_header();
get_template_part( 'template-parts/collection', null, [ 'layout' => 'visitors' ] );
get_footer();
