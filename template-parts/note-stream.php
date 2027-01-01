<?php
defined( 'ABSPATH' ) || exit;
$prism_notes = $args['query'];
?>
<section class="note-stream" aria-label="说说列表"
    data-archive="<?php echo esc_url( $args['url'] ); ?>"
    data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
    data-submit="<?php echo esc_url( site_url( 'wp-comments-post.php' ) ); ?>"
    data-member="<?php echo (int) is_user_logged_in(); ?>"
    data-login="<?php echo ! is_user_logged_in() && get_option( 'comment_registration' ) ? esc_url( wp_login_url( $args['url'] ) ) : ''; ?>"
    data-comment-cookies="<?php echo prism_comment_cookie_config(); ?>"
    data-required="<?php echo (int) get_option( 'require_name_email' ); ?>">
    <?php if ( ! $prism_notes->have_posts() ) : ?><p>还没有发布说说。</p><?php endif; ?>
    <?php while ( $prism_notes->have_posts() ) : $prism_notes->the_post();
        get_template_part( 'template-parts/note' );
    ?>
    <?php endwhile; wp_reset_postdata(); ?>
</section>
