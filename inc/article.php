<?php
defined( 'ABSPATH' ) || exit;

// Classic editor posts kept these shortcodes when the original theme was removed.
function prism_article_url( $value ) {
    $url = trim( (string) $value );
    if ( ! preg_match( '~^https?://~i', $url ) || ! wp_parse_url( $url, PHP_URL_HOST ) ) return '';
    return esc_url( $url, [ 'https', 'http' ] );
}

function prism_file_card( $atts ) {
    $a = shortcode_atts( [
        'dl_url' => '', 'dl_name' => '', 'dl_text' => '立即下载', 'dl_version' => '',
        'dl_size' => '', 'dl_format' => '', 'dl_note' => '',
        'dl_baidu_url' => '', 'dl_baidu_code' => '', 'dl_lanzou_url' => '', 'dl_lanzou_code' => '',
    ], $atts );
    $url = prism_article_url( $a['dl_url'] );
    $file = rawurldecode( wp_basename( (string) wp_parse_url( $a['dl_url'], PHP_URL_PATH ) ) );
    $name = trim( $a['dl_name'] ) ?: ( $file ?: '下载文件' );
    $format = strtoupper( trim( $a['dl_format'] ) ?: pathinfo( $file, PATHINFO_EXTENSION ) );
    $version = preg_replace( '/(?<=\.)\s+(?=\d)/', '', trim( $a['dl_version'] ) );
    $size = trim( $a['dl_size'] );
    if ( preg_match( '/^([\d.]+)\s*([kmgt]?b)$/i', $size, $m ) ) $size = $m[1] . ' ' . strtoupper( $m[2] );
    $meta = array_filter( [ $version, $format, $size ], 'strlen' );
    $html = '<div class="prism-download" data-no-link-preview><div class="download-main"><div class="download-file"><strong>' . esc_html( $name ) . '</strong>';
    if ( $meta ) $html .= '<span>' . esc_html( implode( ' · ', $meta ) ) . '</span>';
    $html .= '</div>';
    if ( $url ) {
        $label = trim( $a['dl_text'] ) ?: '立即下载';
        $html .= '<a class="download-action" download data-no-pjax href="' . $url . '" aria-label="' . esc_attr( $label . ' ' . $name ) . '">' . esc_html( $label ) . '</a>';
    }
    $html .= '</div>';
    $extras = [];
    foreach ( [ 'baidu' => '百度网盘', 'lanzou' => '蓝奏云' ] as $key => $title ) {
        $mirror = prism_article_url( $a[ "dl_{$key}_url" ] );
        if ( ! $mirror || preg_match( '~/x{3,}/?(?:[?#]|$)~i', $mirror ) ) continue;
        $code = trim( $a[ "dl_{$key}_code" ] );
        $extras[] = '<a href="' . $mirror . '" target="_blank" rel="noopener noreferrer">' . $title . '</a>' . ( '' !== $code ? ' · 提取码 ' . esc_html( $code ) : '' );
    }
    if ( ! $url && ! $extras ) $extras[] = '暂无下载地址';
    if ( trim( $a['dl_note'] ) !== '' ) $extras[] = esc_html( trim( $a['dl_note'] ) );
    if ( $extras ) $html .= '<div class="download-notes">' . implode( '<br>', $extras ) . '</div>';
    return $html . '</div>';
}

function prism_github_link( $atts ) {
    $a = shortcode_atts( [ 'url' => '', 'text' => 'GitHub' ], $atts );
    $url = prism_article_url( $a['url'] );
    $label = trim( $a['text'] );
    if ( ! $label || ! strcasecmp( $label, 'github' ) ) $label = 'GitHub';
    if ( ! $url || ! in_array( strtolower( wp_parse_url( $url, PHP_URL_HOST ) ), [ 'github.com', 'www.github.com' ], true ) ) return esc_html( $label );
    return '<a class="article-github" data-no-link-preview href="' . $url . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>';
}

add_action( 'init', function () {
    if ( ! shortcode_exists( 'download_button' ) ) add_shortcode( 'download_button', 'prism_file_card' );
    if ( ! shortcode_exists( 'github_button' ) ) add_shortcode( 'github_button', 'prism_github_link' );
}, 20 );

// Keep the core player for normal [video src="…"]. Older articles put the MP4 URL between tags.
add_filter( 'pre_do_shortcode_tag', function ( $output, $tag, $attrs, $match ) {
    if ( false !== $output || 'video' !== $tag || $attrs || empty( $match[5] ) ) return $output;
    $src = prism_article_url( html_entity_decode( trim( $match[5] ), ENT_QUOTES, 'UTF-8' ) );
    if ( ! $src || ! preg_match( '/\.(mp4|webm|ogv)$/i', wp_parse_url( $src, PHP_URL_PATH ) ) ) return $output;
    return '<video controls playsinline preload="metadata" src="' . $src . '"></video>';
}, 10, 4 );
