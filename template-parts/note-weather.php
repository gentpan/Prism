<?php
defined( 'ABSPATH' ) || exit;
$weather = prism_clean_weather( get_post_meta( get_the_ID(), '_prism_weather', true ) );
$kind = $weather['kind'];
if ( ! $kind ) return;
$label = prism_weather_labels()[ $kind ];
$temp = $weather['temperature'];
$credit = 'open-meteo' === $weather['provider'];
$details = [
    'partly' => 'M9 8a4 4 0 1 1 7.5 2M13 1v1m6 1-1 1m4 4h-2M7 3l1 1',
    'fog' => 'M4 19h13m-9 3h13',
    'rain' => 'M8 18l-1 3m6-3-1 4m6-4-1 3',
    'snow' => 'M7 18v.2m5 2.8v.2m5-3v.2',
    'storm' => 'M13 12l-3 6h4l-3 5',
];
?>
<span class="note-weather">
    <?php if ( $credit ) : ?><a href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer" title="天气数据来自 Open-Meteo"><?php endif; ?>
    <?php if ( in_array( $kind, [ 'sun', 'moon', 'cloud' ], true ) ) : ?>
        <?php echo prism_icon( $kind, 30, false, 'line' ); ?>
    <?php else : ?>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" aria-hidden="true">
            <path d="M7 15H6a4 4 0 1 1 .6-8A6 6 0 0 1 18 8a3.5 3.5 0 0 1 0 7h-1"<?php if ( 'partly' === $kind ) echo ' transform="translate(0 3)"'; ?>/>
            <?php if ( 'storm' !== $kind ) : ?><path d="<?php echo 'partly' === $kind ? 'M7 18h10' : 'M7 15h10'; ?>"/><?php endif; ?>
            <path d="<?php echo esc_attr( $details[ $kind ] ); ?>" stroke-width="<?php echo 'snow' === $kind ? '2.8' : '1.6'; ?>"/>
        </svg>
    <?php endif; ?>
    <span><?php echo esc_html( $label ); ?></span>
    <?php if ( '' !== $temp ) : ?><span><?php echo esc_html( $temp ); ?>°C</span><?php endif; ?>
    <?php if ( $credit ) : ?><span class="screen-reader-text">天气数据来自 Open-Meteo</span></a><?php endif; ?>
</span>
