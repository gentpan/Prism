<?php
defined( 'ABSPATH' ) || exit;

// Only sites with an explicitly configured transcription service offer dictation.
function prism_asr_attributes() {
    $model = 'paraformer' === get_theme_mod( 'prism_asr_model' ) ? 'paraformer' : 'qwen';
    $worker = apply_filters( 'prism_dictation_worker', '', $model );
    $flag = 'paraformer' === $model ? 'PRISM_ASR_PARAFORMER' : 'PRISM_ASR_QWEN';
    if ( $worker ) {
        $target = content_url( '/prism-asr/' );
    } elseif ( defined( $flag ) && true === constant( $flag ) ) {
        $target = "/prism-asr/$model/recognize";
        $worker = get_theme_file_uri( 'assets/asr/server.js' );
    } else {
        return '';
    }
    return sprintf(
        ' data-asr="%s" data-worker="%s" data-capture="%s" data-asr-hint="语音输入 · 录音交由本站识别"',
        esc_url( $target ), esc_url( $worker ),
        esc_url( get_theme_file_uri( 'assets/asr/capture.js' ) )
    );
}
