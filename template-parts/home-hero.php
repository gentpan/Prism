<?php
defined( 'ABSPATH' ) || exit;
$pages = prism_home_pages();
[ $days, $counts ] = prism_home_activity();
$note = prism_notes_query( 1 )->posts[0] ?? null;
$name = $note ? get_the_author_meta( 'display_name', $note->post_author ) : '';
$name = $name ?: get_bloginfo( 'name' );
$published = $note ? get_post_timestamp( $note ) : 0;
$note_url = $pages['notes'];
if ( $note && $note_url === get_post_type_archive_link( 'post' ) ) {
    $note_url = add_query_arg( 'show_note', $note->ID, $note_url );
}
$signature = prism_layouts()['hero_signature'];
$keywords = [];
$text = $note ? prism_note_summary( $note, $keywords ) : get_bloginfo( 'description' );
ob_start();
prism_social_links( 4 );
$social = ob_get_clean();
?>
<section class="frame ac-hero ac-blend">
    <div class="ac-intro">
        <div class="ac-byline">
            <h1><?php if ( isset( $pages['about'] ) ) : ?><a href="<?php echo esc_url( $pages['about'] ); ?>"><?php endif; ?>
                <?php if ( $note ) : ?>
                    <svg class="ac-bird" aria-hidden="true" width="25" height="25" viewBox="0 0 28 28" fill="currentColor">
                        <path fill-rule="evenodd" d="M1 12q4 2 7 0l4-5a6 6 0 0 1 10 1l5 1-4 3c-.4 8-6 12-14 11l-6 1 4-5q-4-1-6-7Zm18-3.5a1.25 1.25 0 1 0 0 .01ZM7 15q4 4 10-2-6 3-10 2Z"/>
                    </svg>
                <?php endif; ?>
                <span class="ac-name"><?php echo esc_html( $name ); ?></span>
            <?php if ( isset( $pages['about'] ) ) : ?></a><?php endif; ?></h1>
            <?php if ( '' !== $signature ) : ?>
                <span class="ac-signature" title="<?php echo esc_attr( $signature ); ?>"><?php echo esc_html( $signature ); ?></span>
            <?php endif; ?>
            <?php if ( $social ) : ?><nav class="ac-social" aria-label="社交账号"><?php echo $social; ?></nav><?php endif; ?>
        </div>
        <?php if ( $text ) : ?>
            <div class="ac-note"><p>
                <?php if ( $note ) : ?>
                    <a href="<?php echo esc_url( $note_url ); ?>"><?php echo esc_html( $text ); ?></a>
                <?php else : ?>
                    <?php echo esc_html( $text ); ?>
                <?php endif; ?>
            </p></div>
        <?php endif; ?>
        <?php if ( $published ) : ?>
            <div class="ac-meta">
                <?php if ( $keywords ) :
                    $indexed = $pages['notes'] !== get_post_type_archive_link( 'post' ) ? get_post_meta( $note->ID, '_prism_note_keyword' ) : [];
                    ?>
                    <div class="note-keywords" role="group" aria-label="关键词">
                        <?php foreach ( $keywords as $word ) :
                            $url = in_array( $word, $indexed, true ) ? add_query_arg( 'note_tag', rawurlencode( $word ), $pages['notes'] ) : $note_url;
                            ?>
                            <a class="note-keyword" href="<?php echo esc_url( $url ); ?>"><span class="note-hash">#</span><?php echo esc_html( $word ); ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <a class="ac-time" href="<?php echo esc_url( $note_url ); ?>">
                    <time datetime="<?php echo esc_attr( gmdate( 'c', $published ) ); ?>"><?php echo esc_html( prism_note_age( $published ) ); ?></time>
                </a>
            </div>
        <?php endif; ?>
    </div>
    <div class="ac-board">
        <div class="ac-calendar" data-days="30">
            <div class="ac-cal-top">
                <h2>
                    <?php if ( isset( $pages['archives'] ) ) : ?><a href="<?php echo esc_url( $pages['archives'] ); ?>"><?php endif; ?>
                    <?php echo prism_icon( 'calendar', 17, false, 'line' ); ?>创作日历
                    <?php if ( isset( $pages['archives'] ) ) : ?></a><?php endif; ?>
                </h2>
                <span class="ac-legend" aria-label="颜色越深，当天发布的文章和说说越多">少 <?php for ( $i = 0; $i <= 4; $i++ ) echo '<i data-level="' . $i . '"></i>'; ?> 多</span>
            </div>
            <div class="ac-grid" role="group" aria-label="创作日历 · 近 30 天">
                <?php foreach ( $days as $key => $groups ) :
                    $articles = $groups['文章'];
                    $notes = $groups['说说'];
                    $level = min( 4, $articles + $notes );
                    $summary = "{$groups['date']}，文章 {$articles}，说说 {$notes}";
                    ?>
                    <span role="img" data-day="<?php echo esc_attr( $key ); ?>" data-level="<?php echo $level; ?>" aria-label="<?php echo esc_attr( $summary ); ?>"></span>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="ac-tally"><span>近 30 天</span>
            <?php foreach ( $counts as $label => $count ) : ?>
                <span><b><?php echo esc_html( number_format_i18n( $count ) ); ?></b> <span><?php echo '文章' === $label ? '篇' : '条'; ?><?php echo esc_html( $label ); ?></span></span>
            <?php endforeach; ?>
        </div>
    </div>
</section>
