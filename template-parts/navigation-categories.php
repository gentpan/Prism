<?php
$prism_categories = get_categories( [ 'orderby' => 'id', 'hide_empty' => true ] );
if ( ! $prism_categories ) return;
?>
<template id="navigation-categories">
    <?php foreach ( $prism_categories as $prism_term ) : ?>
        <a href="<?php echo esc_url( get_category_link( $prism_term ) ); ?>" <?php if ( is_category( $prism_term->term_id ) ) echo 'aria-current="page"'; ?>><?php echo prism_category_icon( $prism_term->term_id ) . esc_html( $prism_term->name ); ?></a>
    <?php endforeach; ?>
</template>
