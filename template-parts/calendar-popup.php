<?php
defined( 'ABSPATH' ) || exit;
?>
<template id="ac-data">
    <div class="ac-popup" role="dialog" aria-labelledby="ac-date">
        <time id="ac-date"></time>
        <button type="button" aria-label="关闭"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 16 16" stroke="currentColor" stroke-width="1.8"><path d="M3 3l10 10M13 3 3 13"/></svg></button>
        <div class="ac-records"></div>
    </div>
    <?php foreach ( $args['days'] as $date => $groups ) :
        if ( empty( $groups['文章'] ) && empty( $groups['说说'] ) ) continue; ?>
        <div data-events="<?php echo esc_attr( $date ); ?>">
            <?php foreach ( [ '文章', '说说' ] as $label ) :
                foreach ( $groups[ $label ] ?? [] as [ $title, $href ] ) : ?>
                    <a href="<?php echo esc_url( $href ); ?>" aria-label="<?php echo esc_attr( $label . ' ' . $title ); ?>"><?php echo esc_html( $title ); ?></a>
                <?php endforeach;
            endforeach; ?>
        </div>
    <?php endforeach; ?>
</template>
