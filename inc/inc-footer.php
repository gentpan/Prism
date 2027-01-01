<?php
defined( 'ABSPATH' ) || exit;

function prism_public_template_page( $template ) {
    $pages = get_posts( [
        'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false,
        'meta_key' => '_wp_page_template', 'meta_value' => $template,
        'numberposts' => 1, 'orderby' => [ 'menu_order' => 'ASC', 'ID' => 'ASC' ],
    ] );
    return $pages[0] ?? null;
}

function prism_friends_page() {
    return prism_public_template_page( 'page-templates/friends.php' );
}

// Match the friends template: use the first named web link in each top-level list item.
function prism_footer_friends( $page, $limit ) {
    $links = [];
    $html = new WP_HTML_Tag_Processor( $page->post_content );
    $depth = 0;
    $item = false;
    $url = '';
    $text = '';
    while ( $html->next_token() ) {
        if ( '#text' === $html->get_token_type() && $url ) {
            $text .= $html->get_modifiable_text();
            continue;
        }
        $tag = $html->get_tag();
        $closing = $html->is_tag_closer();
        if ( 'UL' === $tag || 'OL' === $tag ) {
            $depth = max( 0, $depth + ( $closing ? -1 : 1 ) );
        } elseif ( 'LI' === $tag && 1 === $depth ) {
            $item = ! $closing;
            $url = '';
        } elseif ( 'A' === $tag && $item && 1 === $depth ) {
            if ( ! $closing ) {
                $href = $html->get_attribute( 'href' );
                $url = is_string( $href ) && preg_match( '~^https?://~i', $href ) ? esc_url_raw( $href, [ 'https', 'http' ] ) : '';
                $text = '';
            } elseif ( $url ) {
                $name = trim( $text );
                if ( '' !== $name ) {
                    $links[ untrailingslashit( $url ) ] = [ 'url' => $url, 'name' => $name ];
                    $item = false;
                }
                $url = '';
            }
        }
    }
    $links = array_values( $links );
    shuffle( $links );
    return array_slice( $links, 0, $limit );
}

function prism_render_footer_friends() {
    $limit = (int) prism_layouts()['footer_friends'];
    if ( $limit < 1 ) return;
    $page = prism_friends_page();
    if ( ! $page ) return;
    $links = prism_footer_friends( $page, $limit );
    if ( ! $links ) return;
    ?>
    <nav class="foot-friends" aria-label="友情链接">
        <strong><?php echo prism_icon( 'links', 17, false, 'line' ); ?>友情链接</strong>
        <div>
            <?php foreach ( $links as $link ) : ?>
                <a href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="friend noopener noreferrer"><?php echo esc_html( $link['name'] ); ?></a>
            <?php endforeach; ?>
        </div>
        <a class="foot-friends-all" href="<?php echo esc_url( get_permalink( $page ) ); ?>">全部友链 ↗</a>
    </nav>
    <?php
}

// Count rendered pages only. No cookies, visitor identifiers or per-request logs.
function prism_footer_pageviews() {
    static $total;
    if ( isset( $total ) ) return $total;
    $override = apply_filters( 'prism_footer_pageviews', null );
    if ( is_numeric( $override ) ) return $total = (int) $override;
    if ( is_preview() || is_customize_preview() || is_404() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
        return (int) get_option( 'prism_total_views', 0 );
    }
    prism_record_views();
    return $total = (int) get_option( 'prism_total_views', 0 );
}
