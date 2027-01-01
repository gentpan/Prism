<?php
defined( 'ABSPATH' ) || exit;
$recent = get_posts( [
    'numberposts' => 3, 'post_type' => 'post', 'post_status' => 'publish',
    'has_password' => false, 'author' => $args['author'] ?? 0,
] );
?>
<?php if ( $recent ) : ?>
    <aside class="showcase-panel profile-reading">
        <h2><?php echo prism_icon( 'write', 26, false, 'line' ); ?>最近的文章</h2>
        <?php foreach ( $recent as $story ) : ?>
            <a href="<?php echo esc_url( get_permalink( $story ) ); ?>">
                <?php echo get_the_post_thumbnail( $story, 'thumbnail', [ 'alt' => '' ] ); ?>
                <span><?php echo esc_html( get_the_title( $story ) ?: '无标题' ); ?>
                    <time datetime="<?php echo esc_attr( get_the_date( 'Y-m-d', $story ) ); ?>"><?php echo esc_html( get_the_date( 'Y.m.d', $story ) ); ?></time>
                </span>
            </a>
        <?php endforeach; ?>
    </aside>
<?php endif; ?>
