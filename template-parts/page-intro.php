<?php
defined( 'ABSPATH' ) || exit;
$banner = '';
if ( is_page() && ! post_password_required() ) {
    $banner = get_post_meta( get_the_ID(), '_prism_page_banner', true );
    if ( ! $banner ) $banner = prism_banner_defaults()[ get_page_template_slug() ] ?? '';
}
$src = prism_page_banner_src( $banner );
$photo = $src && ! isset( prism_banner_presets()[ $banner ] );
?>
<header class="archive-intro<?php if ( $photo ) echo ' has-banner-photo'; ?>">
    <div class="page-heading">
        <h1><?php echo prism_icon( $args['icon'], 36, false, 'line' ); ?>
            <span><?php if ( isset( $args['title'] ) ) echo esc_html( $args['title'] ); else the_title(); ?></span>
        </h1>
        <?php if ( ! empty( $args['caption'] ) ) : ?>
            <p class="page-caption"><?php echo esc_html( $args['caption'] ); ?></p>
        <?php endif; ?>
    </div>
    <?php if ( $src ) : ?>
        <img class="page-banner" aria-hidden="true" alt="" data-no-zoom width="1800" height="276"
             src="<?php echo $photo ? esc_url( $src ) : esc_attr( $src ); ?>" fetchpriority="high" referrerpolicy="no-referrer">
    <?php endif; ?>
    <?php if ( ! empty( $args['stats'] ) ) : ?>
        <dl>
            <?php foreach ( $args['stats'] as $label => $value ) : ?>
                <div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( number_format_i18n( $value ) ); ?></dd></div>
            <?php endforeach; ?>
        </dl>
    <?php elseif ( ! empty( $args['back'] ) ) : ?>
        <a href="<?php echo esc_url( $args['back'] ); ?>">全部说说 ↗</a>
    <?php endif; ?>
    <?php if ( ! empty( $args['composer'] ) ) prism_note_composer(); ?>
</header>
