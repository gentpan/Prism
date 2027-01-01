<?php
defined( 'ABSPATH' ) || exit;

function prism_load_speech_settings() {
    $css = 'assets/css/voices.css';
    wp_enqueue_style( 'prism-voices', get_theme_file_uri( $css ), [], filemtime( get_theme_file_path( $css ) ) );
    $js = 'assets/js/voice-settings.js';
    wp_enqueue_script( 'prism-voice-settings', get_theme_file_uri( $js ), [], filemtime( get_theme_file_path( $js ) ), true );
    if ( ! isset( $_POST['prism_voice_nonce'] ) || ! current_user_can( 'edit_theme_options' ) ) return;
    check_admin_referer( 'prism_speech', 'prism_voice_nonce' );
    if ( isset( $_POST['generate'] ) ) {
        $id = absint( $_POST['generate'] );
        $ok = $id && current_user_can( 'edit_post', $id ) && prism_speech_schedule( get_post( $id ), true );
        $result = $ok ? 'queued' : 'error';
    } else {
        $model = $_POST['asr_model'] ?? prism_asr_choice();
        $voice = $_POST['voice'] ?? prism_speech_choice();
        if ( ! is_string( $model ) || ! isset( prism_asr_models()[ $model ] )
            || ! is_string( $voice ) || ! isset( prism_speech_languages()[ $voice ] ) ) {
            $result = 'invalid';
        } else {
            if ( isset( $_POST['asr_model'] ) ) set_theme_mod( 'prism_asr_model', $model );
            if ( isset( $_POST['voice'] ) ) {
                set_theme_mod( 'prism_speech_voice', $voice );
                set_theme_mod( 'prism_speech_auto', isset( $_POST['automatic'] ) );
            }
            $result = 'saved';
        }
    }
    $args = [ 'result' => $result ];
    if ( isset( $_POST['generate'], $_GET['paged'] ) ) $args['paged'] = max( 1, absint( $_GET['paged'] ) );
    wp_safe_redirect( add_query_arg( $args, prism_settings_url( 'voices' ) ) );
    exit;
}

function prism_speech_status( $id, $dir ) {
    $job = prism_speech_job( $id );
    if ( ! $job ) return '未自动生成';
    $file = $dir . $id . '-' . $job['token'];
    $ready = [];
    foreach ( prism_speech_languages() as $key => $label ) {
        if ( is_file( WP_CONTENT_DIR . "/prism-voices/$id/auto-{$job['token']}-$key.mp3" ) ) $ready[] = $label;
    }
    if ( count( $ready ) === count( $job['voices'] ) ) return implode( '、', $ready );
    if ( ! $dir ) return '请检查任务目录';
    if ( is_file( "$file.failed" ) ) return '生成失败，请重试';
    if ( is_file( "$file.working" ) ) return '生成中';
    return is_file( "$file.json" ) ? '排队中' : '音频缺失，请重试';
}

function prism_voice_deploy_prompt( $key, $label ) {
    $path = __DIR__ . "/../docs/deploy-$key.txt";
    $prompt = is_readable( $path ) ? trim( file_get_contents( $path ) ) : '';
    if ( ! $prompt ) {
        echo '<p>未找到部署提示词，请检查主题的 docs 目录。</p>';
        return;
    }
    ?>
    <details>
        <summary><?php echo esc_html( $label ); ?> 部署提示词</summary>
        <textarea readonly rows="9" aria-label="<?php echo esc_attr( $label ); ?> 部署提示词"><?php echo esc_textarea( $prompt ); ?></textarea>
    </details>
    <button class="button speech-copy" type="button" aria-label="复制<?php echo esc_attr( $label ); ?>部署提示词" hidden>复制提示词</button>
    <span role="status" aria-live="polite"></span>
    <?php
}

function prism_speech_page() {
    $model = prism_asr_choice();
    $selected = prism_speech_choice();
    $automatic = get_theme_mod( 'prism_speech_auto', false );
    $dir = prism_speech_queue();
    $online = $dir && is_file( $dir . '.online' ) && time() - filemtime( $dir . '.online' ) < 30;
    $alerts = [ 'saved' => '已保存语音设置。', 'invalid' => '设置无效，未保存更改。', 'queued' => '已加入生成队列。', 'error' => '无法创建任务，请检查文章和任务目录。' ];
    $message = $alerts[ sanitize_key( $_GET['result'] ?? '' ) ] ?? '';
    $page = max( 1, absint( $_GET['paged'] ?? 1 ) );
    $posts = new WP_Query( [
        'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
        'orderby' => 'modified', 'ignore_sticky_posts' => true, 'posts_per_page' => 10, 'paged' => $page,
    ] );
    ?>
        <?php if ( $message ) : ?><p role="status"><?php echo esc_html( $message ); ?></p><?php endif; ?>
        <form method="post" class="speech-settings">
            <?php wp_nonce_field( 'prism_speech', 'prism_voice_nonce' ); ?>
            <fieldset class="prism-panel speech-asr">
                <legend>评论语音识别</legend>
                <p>选择全站听写模型。读者可修改识别出的文字，确认后再发表。</p>
                <div class="asr-options">
                    <?php foreach ( prism_asr_models() as $key => $option ) : ?>
                        <label>
                            <input type="radio" name="asr_model" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $model ); ?>>
                            <span>
                                <strong><?php echo esc_html( $option['label'] ); ?></strong>
                                <span><?php echo esc_html( $option['description'] ); ?></span>
                                <small><?php echo prism_asr_configured( $key ) ? '已配置接口' : '未配置接口'; ?></small>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p>只需部署选中的模型。服务空闲 30 秒后释放模型内存，下次听写时重新加载。</p>
                <?php if ( prism_asr_legacy() ) : ?>
                    <p>当前使用原有的浏览器听写。配置服务器接口后会改用所选模型。</p>
                <?php endif; ?>
                <?php foreach ( prism_asr_models() as $key => $option ) : ?>
                    <div class="speech-prompt asr-prompt" data-model="<?php echo esc_attr( $key ); ?>">
                        <?php if ( ! prism_asr_configured( $key ) ) : ?>
                            <p>尚未配置此接口。请按提示词完成部署，<?php echo prism_asr_legacy() ? '原有听写暂时保留。' : '配置前只显示文字评论框。'; ?></p>
                        <?php endif; ?>
                        <?php prism_voice_deploy_prompt( $key, $option['label'] ); ?>
                    </div>
                <?php endforeach; ?>
            </fieldset>
            <fieldset class="prism-panel">
                <legend>文章朗读声音</legend>
                <p>选择一种全站声音。文章没有对应音频时，使用读者设备上的中文声音。</p>
                <div class="speech-options">
                    <?php foreach ( prism_speech_languages() as $key => $label ) : ?>
                        <label><input type="radio" name="voice" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $selected ); ?>><?php echo esc_html( $label ); ?></label>
                    <?php endforeach; ?>
                </div>
                <label class="speech-auto"><input type="checkbox" name="automatic" value="1" <?php checked( $automatic ); ?>>发布或更新文章时自动生成朗读</label>
                <div class="speech-prompt cosyvoice-prompt">
                    <?php prism_voice_deploy_prompt( 'cosyvoice', 'CosyVoice' ); ?>
                </div>
            </fieldset>
            <div class="prism-save-bar submit">
                <button type="submit" class="speech-save button button-primary">保存设置</button>
                <span class="speech-service"><?php echo $online ? '朗读生成服务已连接' : ( $dir ? '朗读生成服务离线，任务会排队等待' : '尚未连接朗读生成服务，请先配置 PRISM_VOICE_QUEUE' ); ?></span>
            </div>
        </form>
        <section class="prism-panel speech-articles">
        <div class="prism-panel-head">
            <h2>已发布文章 <span class="prism-count"><?php echo esc_html( number_format_i18n( $posts->found_posts ) ); ?> 篇</span></h2>
            <a class="button" href="<?php echo esc_url( remove_query_arg( 'result' ) ); ?>"><span class="dashicons dashicons-update" aria-hidden="true"></span>刷新状态</a>
        </div>
        <p>开启自动生成后，改动标题或正文会触发更新。已有文章也可以单独生成。</p>
        <form method="post">
            <input type="hidden" name="prism_voice_nonce" value="<?php echo esc_attr( wp_create_nonce( 'prism_speech' ) ); ?>">
            <table class="widefat striped">
                <thead><tr><th>文章</th><th>自动朗读</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ( $posts->posts as $article ) :
                    $id = $article->ID;
                    $status = prism_speech_status( $id, $dir );
                    $busy = '排队中' === $status || str_starts_with( $status, '生成中' );
                    ?>
                    <tr>
                        <td><a href="<?php echo esc_url( get_permalink( $article ) ); ?>"><?php echo esc_html( get_the_title( $article ) ?: '无标题' ); ?></a></td>
                        <td><?php echo esc_html( $status ); ?></td>
                        <td><button type="submit" class="button" name="generate" value="<?php echo (int) $id; ?>" <?php disabled( ! $automatic || ! $dir || $busy || ! current_user_can( 'edit_post', $id ) ); ?>><?php echo prism_speech_job( $id ) ? '重新生成' : '生成'; ?></button></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ( ! $posts->posts ) : ?><tr><td colspan="3">还没有公开文章。</td></tr><?php endif; ?>
                </tbody>
            </table>
        </form>
        <?php if ( $posts->max_num_pages > 1 ) : ?>
            <nav aria-label="文章分页"><?php echo wp_kses_post( paginate_links( [ 'current' => $page, 'total' => $posts->max_num_pages, 'prev_text' => '上一页', 'next_text' => '下一页' ] ) ); ?></nav>
        <?php endif; ?>
        </section>
    <?php
}
