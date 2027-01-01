<?php
defined( 'ABSPATH' ) || exit;

// Updates.
const PRISM_REPOSITORY = 'gentpan/Prism';
const PRISM_PROJECT = 'https://github.com/' . PRISM_REPOSITORY;
const PRISM_RELEASE_API = 'https://api.github.com/repos/' . PRISM_REPOSITORY . '/releases/';

function prism_update_headers( $binary = false ) {
    $headers = [ 'Accept' => $binary ? 'application/octet-stream' : 'application/vnd.github+json' ];
    if ( defined( 'PRISM_GITHUB_TOKEN' ) && PRISM_GITHUB_TOKEN ) {
        $headers['Authorization'] = 'Bearer ' . PRISM_GITHUB_TOKEN;
    }
    return $headers;
}

function prism_fetch_release() {
    $response = wp_safe_remote_get( PRISM_RELEASE_API . 'latest', [
        'timeout' => 10, 'redirection' => 0, 'limit_response_size' => MB_IN_BYTES,
        'user-agent' => 'Prism-WordPress', 'headers' => prism_update_headers(),
    ] );
    $status = wp_remote_retrieve_response_code( $response );
    if ( 404 === $status ) return new WP_Error( 'release', '找不到正式版本。请确认仓库已发布版本且本站有读取权限。' );
    if ( 401 === $status ) return new WP_Error( 'auth', 'GitHub 授权失败，请检查站点配置。' );
    if ( in_array( $status, [ 403, 429 ], true ) ) return new WP_Error( 'limit', 'GitHub 拒绝访问或请求次数已达上限，请检查权限或稍后重试。' );
    if ( 200 !== $status ) return new WP_Error( 'offline', '无法连接 GitHub，请检查服务器网络后重试。' );
    $release = json_decode( wp_remote_retrieve_body( $response ), true );
    $tag = $release['tag_name'] ?? '';
    if ( ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) ||
        ! is_string( $tag ) || ! preg_match( '/^v(\d+\.\d+\.\d+)$/D', $tag, $match ) ) {
        return new WP_Error( 'tag', 'GitHub 没有可用的正式版本。' );
    }
    $package = PRISM_PROJECT . "/releases/download/$tag/prism.zip";
    foreach ( $release['assets'] ?? [] as $asset ) {
        if ( 'prism.zip' !== ( $asset['name'] ?? '' ) || 'uploaded' !== ( $asset['state'] ?? '' ) ||
            $package !== ( $asset['browser_download_url'] ?? '' ) || empty( $asset['id'] ) ||
            ! preg_match( '/^sha256:([a-f0-9]{64})$/D', $asset['digest'] ?? '', $hash ) ) continue;
        return [
            'theme' => 'prism', 'id' => PRISM_PROJECT, 'url' => PRISM_PROJECT . "/releases/tag/$tag",
            'version' => $match[1], 'new_version' => $match[1], 'package' => $package,
            'asset' => (int) $asset['id'], 'sha256' => $hash[1],
        ];
    }
    return new WP_Error( 'asset', '正式版本缺少 prism.zip 或有效的 SHA-256 校验值。' );
}

function prism_check_release( $force = false ) {
    $state = get_site_transient( 'prism_release' );
    if ( $state && ! $force ) return $state;
    $release = prism_fetch_release();
    $state = [ 'checked' => time() ];
    if ( is_wp_error( $release ) ) $state['error'] = $release->get_error_message();
    else $state['release'] = $release;
    set_site_transient( 'prism_release', $state, isset( $state['error'] ) ? 15 * MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS );
    return $state;
}

// Keep WordPress in charge of scheduling, user preferences and installing updates.
add_filter( 'update_themes_github.com', static function ( $update, $data, $slug ) {
    if ( 'prism' !== $slug || PRISM_PROJECT !== ( $data['UpdateURI'] ?? '' ) ) return $update;
    return prism_check_release()['release'] ?? false;
}, 10, 3 );

// Use the same cached result after a manual check, even if WordPress.org is unreachable.
add_filter( 'site_transient_update_themes', static function ( $updates ) {
    if ( 'prism' !== get_template() ) return $updates;
    $state = get_site_transient( 'prism_release' );
    if ( ! is_object( $updates ) && empty( $state['release'] ) ) return $updates;
    $updates = is_object( $updates ) ? clone $updates : new stdClass();
    unset( $updates->response['prism'], $updates->no_update['prism'] );
    if ( isset( $state['release'] ) ) {
        $release = $state['release'];
        $installed = wp_get_theme( 'prism' )->get( 'Version' );
        $bucket = version_compare( $release['version'], $installed, '>' ) ? 'response' : 'no_update';
        $updates->{$bucket}['prism'] = $release;
    }
    return $updates;
} );

add_action( 'wp_update_themes', static function () {
    if ( 'prism' === get_template() ) prism_check_release();
}, 9 );

// Never forward a private repository token to an asset storage host.
function prism_download_release( $release ) {
    $file = wp_tempnam( 'prism.zip' );
    if ( ! $file ) return new WP_Error( 'temp', '无法创建临时安装包。' );
    $args = [
        'timeout' => 120, 'redirection' => 0, 'stream' => true, 'filename' => $file,
        'user-agent' => 'Prism-WordPress', 'headers' => prism_update_headers( true ),
    ];
    $response = wp_safe_remote_get( PRISM_RELEASE_API . 'assets/' . $release['asset'], $args );
    if ( 302 === wp_remote_retrieve_response_code( $response ) ) {
        $target = wp_remote_retrieve_header( $response, 'location' );
        if ( preg_match( '~^https://(?:release-assets|objects)\.githubusercontent\.com/~i', $target ) ) {
            unset( $args['headers'] );
            $response = wp_safe_remote_get( $target, $args );
        }
    }
    if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_file( $file ) ||
        ! hash_equals( $release['sha256'], (string) hash_file( 'sha256', $file ) ) ) {
        wp_delete_file( $file );
        return new WP_Error( 'package', '安装包下载或 SHA-256 校验失败，已停止更新。' );
    }
    return $file;
}

add_filter( 'upgrader_pre_download', static function ( $reply, $package, $upgrader, $context ) {
    if ( 'prism' !== ( $context['theme'] ?? '' ) || ! ( $upgrader instanceof Theme_Upgrader ) ) return $reply;
    $release = prism_check_release()['release'] ?? null;
    if ( ! $release || $package !== $release['package'] ||
        ! version_compare( $release['version'], wp_get_theme( 'prism' )->get( 'Version' ), '>' ) ) {
        return new WP_Error( 'release_changed', '安装包与正式版本不匹配，请重新检查更新。' );
    }
    if ( is_wp_error( $reply ) ) return $reply;
    return prism_download_release( $release );
}, 10, 4 );

// Validate the extracted directory and version before WordPress replaces any files.
add_filter( 'upgrader_source_selection', static function ( $source, $remote, $upgrader, $context ) {
    global $wp_filesystem;
    if ( is_wp_error( $source ) || 'prism' !== ( $context['theme'] ?? '' ) || ! ( $upgrader instanceof Theme_Upgrader ) ) return $source;
    $release = prism_check_release()['release'] ?? null;
    $style = $wp_filesystem->get_contents( trailingslashit( $source ) . 'style.css' );
    if ( ! $release || 'prism' !== basename( $source ) || ! $style ||
         ! preg_match( '/^Version:[ \t]*([^\s]+)/mi', $style, $match ) || $match[1] !== $release['version'] ||
         ! $wp_filesystem->exists( trailingslashit( $source ) . 'index.php' ) ) {
        return new WP_Error( 'prism_invalid_theme', '安装包目录或主题版本与正式版不一致，已停止更新。' );
    }
    return $source;
}, 10, 4 );

if ( is_admin() ) {
    function prism_update_settings_load() {
        if ( ! current_user_can( 'update_themes' ) ) wp_die( '没有更新主题的权限。' );
        if ( ! isset( $_POST['prism_update_action'] ) ) {
            prism_check_release();
            return;
        }
        check_admin_referer( 'prism_updates', 'prism_update_nonce' );
        $action = $_POST['prism_update_action'];
        $result = 'saved';
        if ( 'check' === $action ) {
            if ( ! empty( prism_check_release( true )['error'] ) ) $result = 'failed';
        } elseif ( in_array( $action, [ 'enable', 'disable' ], true ) && wp_is_auto_update_enabled_for_type( 'theme' ) ) {
            $themes = array_diff( (array) get_site_option( 'auto_update_themes', [] ), [ 'prism' ] );
            if ( 'enable' === $action ) $themes[] = 'prism';
            update_site_option( 'auto_update_themes', array_values( $themes ) );
        } else {
            wp_die( '无法更改自动更新设置。' );
        }
        wp_safe_redirect( prism_settings_url( 'updates', [ 'result' => $result ] ) );
        exit;
    }

    function prism_update_page() {
        $installed = wp_get_theme( 'prism' )->get( 'Version' );
        $state = prism_check_release();
        $latest = $state['release']['version'] ?? '';
        $available = $latest && version_compare( $latest, $installed, '>' );
        $auto = in_array( 'prism', (array) get_site_option( 'auto_update_themes', [] ), true );
        $enabled = wp_is_auto_update_enabled_for_type( 'theme' );
        ?>
        <form method="post" class="prism-options-form">
            <?php wp_nonce_field( 'prism_updates', 'prism_update_nonce' ); ?>
            <section class="prism-panel">
                <div class="prism-panel-head"><h2>Prism 版本</h2><a href="<?php echo esc_url( PRISM_PROJECT . '/releases' ); ?>" target="_blank" rel="noopener">GitHub 发布记录 ↗</a></div>
                <dl class="prism-version">
                    <div><dt>当前版本</dt><dd><?php echo esc_html( $installed ); ?></dd></div>
                    <div><dt>最新正式版</dt><dd><?php echo esc_html( $latest ?: '—' ); ?></dd></div>
                    <div><dt>上次检查</dt><dd><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $state['checked'] ) ); ?></dd></div>
                </dl>
                <p role="status"><?php echo esc_html( $state['error'] ?? ( $available ? '发现新版本，可通过 WordPress 更新主题。' : '当前无需更新。' ) ); ?></p>
                <div class="prism-save-bar">
                    <button type="submit" class="button" id="prism-check" name="prism_update_action" value="check">检查更新</button>
                    <?php if ( $available ) : ?>
                        <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( self_admin_url( 'update.php?action=upgrade-theme&theme=prism' ), 'upgrade-theme_prism' ) ); ?>">立即更新</a>
                    <?php endif; ?>
                </div>
            </section>
            <section class="prism-panel">
                <div class="prism-panel-head">
                    <h2>自动更新</h2>
                    <?php if ( $enabled ) : ?>
                        <button type="submit" id="prism-auto-update" class="button" name="prism_update_action" value="<?php echo $auto ? 'disable' : 'enable'; ?>"><?php echo $auto ? '关闭自动更新' : '开启自动更新'; ?></button>
                    <?php endif; ?>
                </div>
                <p><?php echo ! $enabled ? '当前站点已停用 WordPress 自动更新。' : ( $auto ? '已开启，WordPress 将在后台自动安装 Prism 正式版。' : '已关闭，发现正式版时可以手动安装。' ); ?></p>
                <p>更新会替换主题目录中的文件。请先备份站点，自定义代码建议放在子主题或插件中。</p>
            </section>
        </form>
        <?php
    }
}
