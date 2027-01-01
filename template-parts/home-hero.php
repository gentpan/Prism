<?php
defined( 'ABSPATH' ) || exit;
$pages = prism_home_pages();
[ $days, $counts, $start, $today ] = prism_home_activity( $pages['notes'] );
$note = prism_notes_query( 1 )->posts[0] ?? null;
$name = $note ? get_the_author_meta( 'display_name', $note->post_author ) : '';
$photo = $note ? prism_note_photo( $note, true ) : '';
$note_url = $note ? add_query_arg( 'show_note', $note->ID, $pages['notes'] ) : '';
$text = $note ? prism_note_summary( $note ) : get_bloginfo( 'description' );
ob_start();
prism_social_links();
$social = ob_get_clean();
if ( $social ) add_filter( 'prism_show_footer_social', '__return_false' );
?>
<section class="frame ac-hero ac-blend">
    <?php if ( $photo ) : ?>
        <a class="ac-cover" href="<?php echo esc_url( $note_url ); ?>" aria-label="打开最新说说"><?php echo $photo; ?></a>
    <?php endif; ?>
    <div class="ac-intro">
        <div class="ac-byline">
            <h1><?php if ( isset( $pages['about'] ) ) : ?><a href="<?php echo esc_url( $pages['about'] ); ?>"><?php endif; ?>
                <?php echo esc_html( $name ?: get_bloginfo( 'name' ) ); ?>
            <?php if ( isset( $pages['about'] ) ) : ?></a><?php endif; ?></h1>
            <?php if ( $note ) : ?>
                <a href="<?php echo esc_url( $note_url ); ?>">最新说说 · <time datetime="<?php echo esc_attr( get_the_date( 'c', $note ) ); ?>"><?php echo esc_html( get_the_date( 'm.d H:i', $note ) ); ?></time></a>
            <?php endif; ?>
        </div>
        <?php if ( $text ) : ?>
            <div class="ac-note"><p>
                <?php if ( $note ) : ?>
                    <a href="<?php echo esc_url( $note_url ); ?>"><?php echo preg_replace( '/。(?=.)/u', '。<br class="ac-break">', esc_html( $text ), 1 ); ?></a>
                <?php else : ?>
                    <?php echo esc_html( $text ); ?>
                <?php endif; ?>
            </p></div>
        <?php endif; ?>
        <?php if ( $social ) : ?><nav class="ac-social" aria-label="社交账号"><?php echo $social; ?></nav><?php endif; ?>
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
                    $summary = "{$key}，文章 {$articles}，说说 {$notes}";
                    ?>
                    <button type="button" data-day="<?php echo esc_attr( $key ); ?>" data-level="<?php echo $level; ?>" tabindex="<?php echo $key === array_key_last( $days ) ? '0' : '-1'; ?>" aria-label="<?php echo esc_attr( $summary ); ?>" aria-haspopup="dialog"></button>
                <?php endforeach; ?>
            </div>
            <div class="ac-period">
                <span><?php echo esc_html( $start->format( 'Y.m.d' ) . ' – ' . $today->format( 'Y.m.d' ) ); ?></span>
                <?php if ( isset( $pages['archives'] ) ) : ?><a href="<?php echo esc_url( $pages['archives'] ); ?>">归档 ↗</a><?php endif; ?>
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
    <div class="ac-popup" role="dialog" aria-label="当天的文章和说说">
        <header><strong></strong><button type="button" aria-label="关闭">×</button></header>
        <div class="ac-day-count"></div>
        <div class="ac-records"></div>
    </div>
    <?php foreach ( $days as $date => $groups ) :
        if ( ! $groups['文章'] && ! $groups['说说'] ) continue; ?>
        <div data-events="<?php echo esc_attr( $date ); ?>">
            <?php foreach ( $groups as $label => $items ) :
                foreach ( $items as [ $title, $href ] ) : ?>
                    <a href="<?php echo esc_url( $href ); ?>"><span><?php echo esc_html( $label ); ?></span><?php echo esc_html( $title ); ?></a>
                <?php endforeach;
            endforeach; ?>
        </div>
    <?php endforeach; ?>
</template>
