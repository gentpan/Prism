<?php
defined( 'ABSPATH' ) || exit;
$result = $_GET['result'] ?? '';
if ( 'saved' === $result ) echo '<p role="status">设置已保存。</p>';
if ( 'invalid' === $result ) echo '<div class="notice notice-error"><p>设置无效，请检查图标样式和颜色。</p></div>';
?>
<form method="post" class="prism-options-form">
    <?php wp_nonce_field( 'prism_options_icons_0', 'prism_options_nonce' ); ?>
    <section class="prism-panel" id="prism-menu-defaults">
        <h2>全站图标外观</h2>
        <p>设置正文和未单独指定外观的图标。要为导航菜单项选择图标，请前往<a href="<?php echo esc_url( prism_menu_editor_url() ); ?>">外观 → 菜单</a>。</p>
        <?php prism_icon_controls( prism_menu_defaults( 0 ), false, true, 0, true ); ?>
        <div class="prism-social-preview hide-if-no-js"><strong>图标预览</strong><div id="prism-menu-samples"></div></div>
    </section>
    <div class="prism-save-bar submit"><button type="submit" class="button button-primary" id="submit" name="submit" value="保存更改">保存更改</button></div>
</form>
