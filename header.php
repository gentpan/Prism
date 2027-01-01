<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<script>
(function(root){
    root.setAttribute('data-prism-boot','');
    setTimeout(function(){root.removeAttribute('data-prism-boot')},6000);
    try {
        var view=<?php echo is_home() ? wp_json_encode( prism_home_view() ) : "localStorage.getItem('prism-view')"; ?>;
        if(view==='cards' || view==='compact')root.dataset.articleView='cards';
        var prefs=JSON.parse(localStorage.getItem('prism-reading')) || {};
        var dark=prefs.follow?matchMedia('(prefers-color-scheme: dark)').matches:localStorage.getItem('prism-night')==='yes';
        root.toggleAttribute('data-night',dark);
        root.dataset.theme=dark?'dark':'light';
        root.toggleAttribute('data-reading-focus',prefs.focus===true);
        if(prefs.size>=14 && prefs.size<=26)root.style.setProperty('--reading-size',Number(prefs.size)+'px');
        if(prefs.spacing>=1.4 && prefs.spacing<=2.4)root.style.setProperty('--reading-spacing',Number(prefs.spacing));
    }catch(e){}
})(document.documentElement);
</script>
<?php wp_head(); ?>
</head>
<?php
$prism_cover = empty( $args['hide_cover'] ) && is_home() && ! is_paged();
$prism_category = is_category() && empty( $args['hide_category_banner'] ) ? get_queried_object() : null;
?>
<body <?php body_class( $prism_cover || $prism_category ? 'panorama' : '' ); ?>>
<?php wp_body_open(); ?>
<div id="prism-page">
<a href="#main" class="skip">跳到正文</a>
<header class="site-header">
    <div class="frame bar">
        <?php
        $prism_display = prism_layouts()['logo_display'];
        $prism_title = get_bloginfo( 'name' ) ?: '首页';
        ?>
        <a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( $prism_title ); ?>">
            <?php if ( 'title' !== $prism_display ) : ?>
                <?php $logo = prism_logo_src(); if ( $logo ) : ?>
                    <img src="<?php echo esc_url( $logo ); ?>" width="35" height="35" alt="" referrerpolicy="no-referrer" data-no-zoom>
                <?php endif; ?>
                <?php prism_default_logo(); ?>
            <?php endif; ?>
            <?php if ( 'logo' !== $prism_display ) : ?><span><?php echo esc_html( $prism_title ); ?></span><?php endif; ?>
        </a>
        <div class="actions prism-ui">
            <a class="boot-tool" href="#lookup" aria-label="搜索"><?php echo prism_icon( 'search', 21, false, 'line' ); ?></a>
            <a href="<?php echo esc_url( prism_random_link() ); ?>" rel="nofollow" class="boot-tool random-link" aria-label="随机访问"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M8 8h.01M16 8h.01M12 12h.01M8 16h.01M16 16h.01"/></svg></a>
        </div>
    </div>
    <nav class="primary prism-ui" aria-label="主导航"><?php prism_navigation(); ?><span class="boot-more" aria-hidden="true" hidden><?php echo prism_icon( 'more', 21, false, 'line' ); ?>更多</span></nav>
    <?php get_template_part( 'template-parts/navigation-categories' ); ?>
</header>
<div id="prism-content">
<?php if ( $prism_cover ) :
    if ( has_action( 'prism_home_hero' ) ) do_action( 'prism_home_hero', null );
    else get_template_part( 'template-parts/home-hero' );
elseif ( $prism_category ) : ?>
<div class="frame mast category-banner">
    <img class="sea" src="<?php echo esc_url( prism_category_banner( $prism_category ) ); ?>" alt="" fetchpriority="high">
    <div class="category-intro frame">
        <h1><?php echo prism_category_icon( $prism_category->term_id ); single_cat_title(); ?></h1>
        <?php if ( $prism_category->description ) : ?>
            <p><?php echo esc_html( wp_strip_all_tags( $prism_category->description ) ); ?></p>
        <?php endif; ?>
        <span><?php echo esc_html( number_format_i18n( $GLOBALS['wp_query']->found_posts ) ); ?> 篇文章</span>
    </div>
</div>
<?php endif; ?>
