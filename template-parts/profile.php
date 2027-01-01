<?php
defined( 'ABSPATH' ) || exit;
$author = get_the_author() ?: get_bloginfo( 'name' );
?>
<div class="profile-layout">
    <article class="showcase-panel profile">
        <div class="profile-cover" aria-hidden="true" style="background-image:url('<?php echo esc_url( get_theme_file_uri( 'assets/images/wave.webp' ) ); ?>')"></div>
        <header>
            <span class="profile-photo" aria-hidden="true">
                <?php echo esc_html( wp_html_excerpt( $author, 1 ) ); ?>
                <?php if ( has_post_thumbnail() ) the_post_thumbnail( 'thumbnail', [ 'alt' => '' ] );
                elseif ( has_site_icon() ) echo '<img alt="" src="' . esc_url( get_site_icon_url( 192 ) ) . '">'; ?>
            </span>
            <h2><?php echo esc_html( $author ); ?></h2>
        </header>
        <div class="prose"><?php echo $args['body']; ?></div>
        <?php if ( get_theme_mod( 'prism_social' ) ) : ?>
            <nav class="profile-contact" aria-label="社交账号">
                <?php foreach ( get_theme_mod( 'prism_social' ) as $item ) :
                    $url = esc_url( $item['url'], [ 'http', 'https', 'mailto', 'tel' ] );
                    if ( ! $url ) continue; ?>
                    <a class="social-link" href="<?php echo $url; ?>" target="_blank" rel="me noopener noreferrer">
                        <span aria-hidden="true"><?php echo prism_social_icon( $item['icon'] ); ?></span><?php echo esc_html( $item['name'] ); ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </article>
    <?php get_template_part( 'template-parts/recent', null, [ 'author' => (int) get_the_author_meta( 'ID' ) ] ); ?>
</div>
