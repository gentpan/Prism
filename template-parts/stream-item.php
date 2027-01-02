<?php
defined( 'ABSPATH' ) || exit;
$id = get_the_ID();
$type = get_post_type();
$external = 'prism_x_card' === $type;
$note = 'prism_note' === $type;
$photo = '';
$label = '文章';
$icon = 'posts';
$title = '';
if ( $external ) {
    $icon = 'x';
    $label = get_the_title();
    $url = 'https://x.com/' . rawurlencode( ltrim( $label, '@' ) ) . '/status/' . substr( get_post_field( 'post_name', $id ), 8 );
    $text = get_post_field( 'post_content', $id, 'raw' );
    $image = get_post_meta( $id, '_prism_x_image', true );
    if ( ! empty( $image['url'] ) ) {
        $photo = sprintf( '<img loading="lazy" decoding="async" referrerpolicy="no-referrer" src="%s" alt="%s" data-no-zoom>', esc_url( $image['url'] ), esc_attr( $image['alt'] ) );
    }
} else {
    if ( $note ) {
        $icon = 'chat';
        $label = '说说';
        $url = $args['notes'];
        if ( $url === get_post_type_archive_link( 'post' ) ) {
            $url = add_query_arg( 'show_note', $id, $url ) . '#note-' . $id;
        }
        $text = wp_strip_all_tags( strip_shortcodes( get_the_content() ), true );
        $text = wp_html_excerpt( $text, 240, '…' );
    } else {
        $title = prism_title();
        $url = get_permalink();
        $text = wp_html_excerpt( wp_strip_all_tags( get_the_excerpt(), true ), 100, '…' );
        $cats = get_the_category();
        if ( $cats ) $label = $cats[0]->name;
    }
    $photo = $note ? prism_note_photo( get_post() ) : prism_feed_thumbnail( $id );
}
?>
<article class="stream-item" data-source="<?php echo esc_attr( $type ); ?>">
    <div class="stream-inner">
        <header>
            <strong><?php echo ( ! empty( $cats ) ? prism_category_icon( $cats[0]->term_id ) : '' ) ?: prism_icon( $icon, 19, false, 'line' ); ?><?php echo esc_html( $label ); ?></strong>
            <time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date( 'Y.m.d H:i' ) ); ?></time>
        </header>
        <?php if ( $title ) : ?><h2><?php echo esc_html( $title ); ?></h2><?php endif; ?>
        <?php if ( '' !== $text ) : ?><p><?php echo esc_html( $text ); ?></p><?php endif; ?>
        <?php if ( $photo ) : ?><div class="prism-photo stream-photo"><?php echo prism_lazy_cover( $photo ); ?></div><?php endif; ?>
        <?php if ( $note ) : ?>
            <a class="stream-note-link" href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( '打开说说，' . get_the_date( 'Y年n月j日 H:i' ) ); ?>"></a>
        <?php elseif ( $url ) : ?>
            <a href="<?php echo esc_url( $url ); ?>" <?php if ( $external ) echo 'target="_blank" rel="noopener noreferrer"'; ?>>
                <?php echo $external ? '在 X 查看' : '阅读全文'; ?>
                <span aria-hidden="true">↗</span>
            </a>
        <?php endif; ?>
    </div>
</article>
