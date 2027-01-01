<?php
defined( 'ABSPATH' ) || exit;

function prism_asr_models() {
    return [
        'qwen' => [
            'label' => '千问 Qwen3-ASR 0.6B',
            'description' => '默认选择，优先考虑中文短句和标点准确性。',
            'flag' => 'PRISM_ASR_QWEN',
        ],
        'paraformer' => [
            'label' => 'Paraformer Small',
            'description' => '占用内存较少，适合小内存服务器。',
            'flag' => 'PRISM_ASR_PARAFORMER',
        ],
    ];
}

function prism_asr_choice() {
    $model = get_theme_mod( 'prism_asr_model', 'qwen' );
    return is_string( $model ) && isset( prism_asr_models()[ $model ] ) ? $model : 'qwen';
}

function prism_asr_configured( $model ) {
    $flag = prism_asr_models()[ $model ]['flag'];
    return defined( $flag ) && true === constant( $flag );
}

// Keep existing browser-only installations working until a server is configured.
function prism_asr_legacy() {
    return ! prism_asr_configured( 'qwen' ) && ! prism_asr_configured( 'paraformer' )
        && is_file( WP_CONTENT_DIR . '/prism-asr/tinyasr.wasm' )
        && is_file( WP_CONTENT_DIR . '/prism-asr/zh.tzf.gz' )
        && is_file( WP_CONTENT_DIR . '/prism-asr/silero_vad.onnx.gz' );
}

function prism_asr_attributes() {
    $model = prism_asr_choice();
    $worker = apply_filters( 'prism_dictation_worker', '', $model );
    $target = content_url( '/prism-asr/' );
    $hint = '语音输入';
    $local = false;
    if ( prism_asr_configured( $model ) ) {
        $hint = '语音输入 · 录音交由本站识别';
        if ( ! $worker ) {
            $target = "/prism-asr/$model/recognize";
            $worker = get_theme_file_uri( 'assets/asr/server.js' );
        }
    } elseif ( ! $worker && prism_asr_legacy() ) {
        $worker = get_theme_file_uri( 'assets/asr/recognize.js' );
        $local = true;
        $hint = '语音输入 · 本机首次加载约 38 MiB';
    }
    if ( ! $worker ) return '';
    return ( $local ? ' data-asr-local="1"' : '' ) . sprintf(
        ' data-asr="%s" data-worker="%s" data-capture="%s" data-asr-hint="%s"',
        esc_url( $target ), esc_url( $worker ),
        esc_url( get_theme_file_uri( 'assets/asr/capture.js' ) ),
        esc_attr( $hint )
    );
}
