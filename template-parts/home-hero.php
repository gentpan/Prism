<?php
defined( 'ABSPATH' ) || exit;
$pages = prism_home_pages();
[ $days, $counts ] = prism_home_activity( $pages['notes'] );
$note = prism_notes_query( 1 )->posts[0] ?? null;
$name = $note ? get_the_author_meta( 'display_name', $note->post_author ) : '';
$name = $name ?: get_bloginfo( 'name' );
$published = $note ? get_post_timestamp( $note ) : 0;
$note_url = $note ? add_query_arg( 'show_note', $note->ID, $pages['notes'] ) : '';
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
                <span class="ac-avatar" aria-hidden="true" data-no-zoom>
                    <?php echo esc_html( wp_html_excerpt( $name, 1 ) ); ?>
                    <?php if ( $note ) echo get_avatar( (int) $note->post_author, 64, '', '', [ 'loading' => 'eager', 'extra_attr' => 'referrerpolicy="no-referrer"' ] );
                    elseif ( has_site_icon() ) echo '<img alt="" src="' . esc_url( get_site_icon_url( 64 ) ) . '">'; ?>
                </span>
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
                    $articles = count( $groups['文章'] );
                    $notes = count( $groups['说说'] );
                    $total = $articles + $notes;
                    $level = $total >= 6 ? 4 : min( 3, $total );
                    $summary = "{$groups['date']}，文章 {$articles}，说说 {$notes}";
                    ?>
                    <button type="button" data-day="<?php echo esc_attr( $key ); ?>" data-date="<?php echo esc_attr( $groups['date'] ); ?>" data-level="<?php echo $level; ?>" tabindex="<?php echo $key === array_key_last( $days ) ? '0' : '-1'; ?>" aria-label="<?php echo esc_attr( $summary ); ?>" aria-haspopup="dialog"></button>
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
<template id="ac-data">
    <div class="ac-popup" role="dialog" aria-labelledby="ac-date">
        <time id="ac-date"></time>
        <button type="button" aria-label="关闭"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 16 16" stroke="currentColor" stroke-width="1.8"><path d="M3 3l10 10M13 3 3 13"/></svg></button>
        <div class="ac-records"></div>
    </div>
    <?php foreach ( $days as $date => $groups ) :
        if ( ! $groups['文章'] && ! $groups['说说'] ) continue; ?>
        <div data-events="<?php echo esc_attr( $date ); ?>">
            <?php foreach ( [ '文章', '说说' ] as $label ) :
                foreach ( $groups[ $label ] as [ $title, $href ] ) : ?>
                    <a href="<?php echo esc_url( $href ); ?>" aria-label="<?php echo esc_attr( $label . ' ' . $title ); ?>"><?php echo esc_html( $title ); ?></a>
                <?php endforeach;
            endforeach; ?>
        </div>
    <?php endforeach; ?>
</template>
