<?php
defined( 'ABSPATH' ) || exit;
$id = get_the_ID();
$date = get_the_date( 'Y年n月j日 H:i' );
$week = [ '周日', '周一', '周二', '周三', '周四', '周五', '周六' ];
$votes = prism_note_likes( $id, prism_note_voter( $id ) );
?>
<article class="note-entry" id="note-<?php echo $id; ?>" aria-label="<?php echo esc_attr( $date ); ?>">
    <header class="note-heading">
        <a href="#note-<?php echo $id; ?>" title="<?php echo esc_attr( $date ); ?>">
            <time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>" aria-label="<?php echo esc_attr( $date ); ?>">
                <span class="note-year"><?php echo esc_html( get_the_date( 'Y' ) ); ?>.</span>
                <strong><?php echo esc_html( get_the_date( 'm.d' ) ); ?></strong>
                <span><?php echo $week[ (int) get_the_date( 'w' ) ]; ?></span>
                <span><?php echo esc_html( get_the_time( 'H:i' ) ); ?></span>
            </time>
        </a>
        <?php get_template_part( 'template-parts/note-weather' ); ?>
    </header>
    <div class="prose" data-keywords="<?php echo esc_attr( wp_json_encode( get_post_meta( $id, '_prism_note_keyword' ) ) ); ?>"><?php the_content();
        if ( 'talk' === get_post_type() ) {
            foreach ( wp_parse_id_list( (array) get_post_meta( $id, '_feng_talk_images', true ) ) as $image ) {
                if ( wp_attachment_is_image( $image ) ) echo wp_get_attachment_image( $image, 'large', false, [ 'loading' => 'lazy' ] );
            }
        }
    ?></div>
    <?php if ( has_post_thumbnail() ) : ?>
        <a class="prism-photo note-photo" href="<?php echo esc_url( get_the_post_thumbnail_url( $id, 'full' ) ); ?>" data-no-pjax aria-label="放大图片">
            <?php the_post_thumbnail( 'large', [ 'loading' => 'lazy', 'decoding' => 'async' ] ); ?>
        </a>
    <?php endif; ?>
    <?php $place = get_post_meta( $id, '_prism_note_place', true );
    if ( $place ) : ?>
        <div class="note-details"><?php echo prism_icon( 'location', 15, false, 'line' ) . esc_html( $place ); ?></div>
    <?php endif; ?>
    <footer class="note-interactions prism-ui" data-note="<?php echo $id; ?>"
        data-nonce="<?php echo esc_attr( wp_create_nonce( 'prism_note_' . $id ) ); ?>"
        data-likes="<?php echo $votes['likes']; ?>" data-liked="<?php echo (int) $votes['liked']; ?>"
        data-comments="<?php echo (int) get_comments_number(); ?>" data-open="<?php echo (int) comments_open(); ?>">
        <noscript><?php echo $votes['likes']; ?> 个赞 · <?php echo (int) get_comments_number(); ?> 条评论</noscript>
    </footer>
</article>
