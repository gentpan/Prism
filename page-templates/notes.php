<?php
/* Template Name: 说说 */
prism_page_styles();
get_header();
the_post();
[ $caption, $body ] = prism_page_intro_content();
$prism_page = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
$prism_note_id = absint( $_GET['show_note'] ?? 0 );
$prism_keyword = ! $prism_note_id && is_string( $_GET['note_tag'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['note_tag'] ) ) : '';
$prism_notes = prism_notes_query( 12, $prism_page, $prism_note_id, $prism_keyword );
?>
<main id="main" class="frame collection-page">
    <?php get_template_part( 'template-parts/page-intro', null, [
        'icon' => 'chat', 'composer' => true, 'caption' => $caption,
        'stats' => $prism_note_id || post_password_required() ? [] : [ '动态' => $prism_notes->found_posts ],
        'back' => $prism_note_id ? get_permalink() : '',
    ] ); ?>
    <?php echo $body; ?>
    <?php if ( ! post_password_required() ) : ?>
    <?php if ( '' !== $prism_keyword ) : ?>
        <div class="note-filter"><strong>#<?php echo esc_html( $prism_keyword ); ?></strong>
            <a href="<?php the_permalink(); ?>">全部说说</a>
        </div>
    <?php endif; ?>
    <?php
    get_template_part( 'template-parts/note-stream', null, [ 'query' => $prism_notes, 'url' => get_permalink() ] );
    if ( $prism_notes->max_num_pages > 1 ) {
        echo '<nav class="nav-links" aria-label="说说翻页">' . paginate_links( [
            'total' => $prism_notes->max_num_pages, 'current' => $prism_page,
            'prev_text' => '较新说说', 'next_text' => '更早说说',
        ] ) . '</nav>';
    }
    endif;
    ?>
</main>
<?php get_footer(); ?>
