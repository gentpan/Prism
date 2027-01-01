<?php
$prism_categories = get_categories( [ 'orderby' => 'id', 'hide_empty' => true ] );
if ( ! $prism_categories ) return;
?>
<nav aria-label="文章分类" class="categories category-panels">
    <?php foreach ( $prism_categories as $prism_term ) : ?>
        <a href="<?php echo esc_url( get_category_link( $prism_term ) ); ?>">
            <img src="<?php echo esc_url( prism_category_banner( $prism_term ) ); ?>" loading="lazy" alt="">
            <span><?php echo prism_category_icon( $prism_term->term_id ) . esc_html( $prism_term->name ); ?></span>
            <small><?php echo esc_html( number_format_i18n( $prism_term->count ) ); ?> 篇</small>
            <span aria-hidden="true" class="panel-arrow">↗</span>
        </a>
    <?php endforeach; ?>
</nav>
