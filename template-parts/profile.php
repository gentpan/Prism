<?php
defined( 'ABSPATH' ) || exit;
$author = get_the_author() ?: get_bloginfo( 'name' );
$about = prism_about_settings();
$bio = $about['bio'] ?: prism_layouts()['hero_signature'] ?: get_the_author_meta( 'description' ) ?: get_bloginfo( 'description' );
$mbti = $about['mbti'];
$traits = [ 'I' => '内向', 'E' => '外向', 'N' => '直觉', 'S' => '实感', 'T' => '思考', 'F' => '情感', 'J' => '判断', 'P' => '感知' ];
$founded = prism_about_date( $about['founded'] );
$joined = prism_about_date( $about['joined'] );
$today = current_datetime()->setTime( 0, 0 );
?>
<div class="profile-layout">
    <div class="profile-row">
        <section class="showcase-panel profile-id">
            <header>
                <span class="profile-photo" aria-hidden="true" data-no-zoom>
                    <?php echo esc_html( wp_html_excerpt( $author, 1 ) ); ?>
                    <?php if ( has_post_thumbnail() ) the_post_thumbnail( 'thumbnail', [ 'alt' => '' ] );
                    elseif ( has_site_icon() ) echo '<img alt="" src="' . esc_url( get_site_icon_url( 192 ) ) . '">'; ?>
                </span>
                <div>
                    <h2><?php echo esc_html( $author ); ?></h2>
                    <?php if ( $bio ) : ?><p><?php echo nl2br( esc_html( $bio ) ); ?></p><?php endif; ?>
                </div>
            </header>
            <?php if ( get_theme_mod( 'prism_social' ) ) : ?>
                <nav class="profile-contact" aria-label="社交账号">
                    <?php foreach ( get_theme_mod( 'prism_social' ) as $item ) :
                        $url = esc_url( $item['url'], [ 'http', 'https', 'mailto', 'tel' ] );
                        if ( ! $url ) continue; ?>
                        <a class="social-link" href="<?php echo $url; ?>" target="_blank" rel="me noopener noreferrer">
                            <span aria-hidden="true"><?php echo prism_social_icon( $item['icon'] ); ?></span><?php echo esc_html( $item['name'] ); ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
        </section>
        <?php if ( $mbti ) : ?>
            <section class="showcase-panel profile-fact profile-type">
                <h2><?php echo prism_icon( 'fingerprint', 22, false, 'line' ); ?>性格类型</h2>
                <p class="profile-number"><?php echo esc_html( $mbti ); ?><span><?php echo esc_html( prism_personalities()[ $mbti ] ); ?></span></p>
                <p><?php echo esc_html( implode( ' · ', array_map( static fn( $letter ) => $traits[ $letter ], str_split( $mbti ) ) ) ); ?></p>
            </section>
        <?php endif; ?>
    </div>
    <?php if ( $founded || $joined ) : ?>
        <div class="profile-row">
            <?php if ( $founded ) : ?>
                <section class="showcase-panel profile-fact profile-age">
                    <h2><?php echo prism_icon( 'calendar', 22, false, 'line' ); ?><?php echo $today < $founded ? '距离建站' : '建站至今'; ?></h2>
                    <p class="profile-number"><?php echo esc_html( number_format_i18n( $founded->diff( $today )->days ) ); ?><span>天</span></p>
                    <p><?php echo $today < $founded ? '计划于' : '始于'; ?> <time datetime="<?php echo esc_attr( $about['founded'] ); ?>"><?php echo esc_html( $founded->format( 'Y.m.d' ) ); ?></time></p>
                </section>
            <?php endif; ?>
            <?php if ( $joined ) :
                [ 'end' => $end, 'days' => $days, 'total' => $total, 'percent' => $percent ] = prism_decade_progress( $joined, $today );
                $status = $today < $joined ? '尚未开始' : ( $days === $total ? '已满十年' : '已加入 ' . number_format_i18n( $days ) . ' 天' );
                ?>
                <section class="showcase-panel profile-fact profile-decade">
                    <h2><?php echo prism_icon( 'certificate', 22, false, 'line' ); ?>博客十年之约</h2>
                    <p class="profile-progress"><span><?php echo esc_html( $status ); ?></span><strong><?php echo esc_html( $percent ); ?>%</strong></p>
                    <progress max="<?php echo (int) $total; ?>" value="<?php echo (int) $days; ?>" aria-label="博客十年之约进度"><?php echo esc_html( $percent ); ?>%</progress>
                    <p class="profile-dates">
                        <time datetime="<?php echo esc_attr( $about['joined'] ); ?>"><?php echo esc_html( $joined->format( 'Y.m.d' ) ); ?></time>
                        <time datetime="<?php echo esc_attr( $end->format( 'Y-m-d' ) ); ?>"><?php echo esc_html( $end->format( 'Y.m.d' ) ); ?></time>
                    </p>
                </section>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ( trim( $args['body'] ) !== '' ) : ?>
        <article class="showcase-panel profile"><div class="prose"><?php echo $args['body']; ?></div></article>
    <?php endif; ?>
</div>
