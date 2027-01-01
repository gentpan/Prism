<?php
defined( 'ABSPATH' ) || exit;
?>
<header class="prism-settings-head">
    <h1>Prism 主题设置</h1>
    <nav class="nav-tab-wrapper" aria-label="Prism 主题设置">
        <?php foreach ( prism_settings_tabs() as $key => $label ) :
            $active = $key === $args['active'];
            ?>
            <a class="nav-tab<?php if ( $active ) echo ' nav-tab-active'; ?>" href="<?php echo esc_url( prism_settings_url( $key ) ); ?>" <?php if ( $active ) echo 'aria-current="page"'; ?>><?php echo esc_html( $label ); ?></a>
        <?php endforeach; ?>
    </nav>
</header>
<hr class="wp-header-end">
