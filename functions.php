<?php
defined( 'ABSPATH' ) || exit;

const PRISM_PACKED = false;

require_once get_theme_file_path( 'inc/core.php' );
require_once get_theme_file_path( 'inc/login.php' );
require_once get_theme_file_path( 'inc/passkeys.php' );
require_once get_theme_file_path( 'inc/article.php' );
require_once get_theme_file_path( 'inc/layout.php' );
require_once get_theme_file_path( 'inc/presence.php' );
require_once get_theme_file_path( 'inc/comment-source.php' );
require_once get_theme_file_path( 'inc/social.php' );
require_once get_theme_file_path( 'inc/subscriptions.php' );
require_once get_theme_file_path( 'inc/media.php' );
require_once get_theme_file_path( 'inc/icons.php' );
require_once get_theme_file_path( 'inc/update.php' );
if ( is_admin() ) require_once get_theme_file_path( 'inc/admin.php' );
