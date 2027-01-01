<?php
$view = prism_home_view();
$mixed = prism_mixed_home();
$layout = prism_layouts();

// A published note remains reachable even before a dedicated notes page is created.
$note_id = absint( $_GET['show_note'] ?? 0 );
if ( $note_id ) {
    $home = get_post_type_archive_link( 'post' );
    get_header( null, [ 'hide_cover' => true ] );
    ?>
    <main id="main" class="frame collection-page">
        <header class="collection-head">
            <h1>说说</h1><a href="<?php echo esc_url( $home ); ?>">返回首页</a>
        </header>
        <?php get_template_part( 'template-parts/note-stream', null, [
            'query' => prism_notes_query( 1, 1, $note_id ),
            'url' => add_query_arg( 'show_note', $note_id, $home ),
        ] ); ?>
    </main>
    <?php
    get_footer();
    return;
}

get_header();
?>
<main id="main" class="frame feed home-feed" data-feed="<?php echo esc_attr( $view ); ?>">
    <?php if ( ! is_paged() && $layout['panels'] ) get_template_part( 'template-parts/category-links' ); ?>
    <div class="feed-card" id="articles">
        <?php if ( $mixed ) : ?>
            <div class="stream-items">
                <?php
                $notes_url = prism_home_pages()['notes'];
                if ( ! have_posts() ) echo '<p class="stream-empty">暂无公开动态。</p>';
                while ( have_posts() ) {
                    the_post();
                    get_template_part( 'template-parts/stream-item', null, [ 'notes' => $notes_url ] );
                }
                ?>
            </div>
            <?php prism_pagination(); ?>
        <?php else : ?>
            <?php get_template_part( 'template-parts/feed' ); ?>
        <?php endif; ?>
    </div>
</main>
<?php get_footer(); ?>
