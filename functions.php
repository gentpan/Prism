<?php
defined( 'ABSPATH' ) || exit;

require_once get_theme_file_path( 'inc/inc-setup.php' );
require_once get_theme_file_path( 'inc/inc-assets.php' );
require_once get_theme_file_path( 'inc/inc-images.php' );
if ( is_admin() ) require_once get_theme_file_path( 'inc/inc-bulk-webp.php' );
require_once get_theme_file_path( 'inc/inc-template-tags.php' );
require_once get_theme_file_path( 'inc/inc-pagination.php' );
require_once get_theme_file_path( 'inc/inc-categories.php' );
require_once get_theme_file_path( 'inc/inc-comments.php' );
require_once get_theme_file_path( 'inc/inc-dictation.php' );
require_once get_theme_file_path( 'inc/inc-random.php' );
require_once get_theme_file_path( 'inc/inc-social.php' );
require_once get_theme_file_path( 'inc/inc-icons.php' );
require_once get_theme_file_path( 'inc/inc-notes.php' );
require_once get_theme_file_path( 'inc/inc-note-publish.php' );

if ( is_admin() ) require_once get_theme_file_path( 'inc/inc-settings.php' );

require_once get_theme_file_path( 'inc/inc-layouts.php' );
require_once get_theme_file_path( 'inc/inc-home.php' );
require_once get_theme_file_path( 'inc/inc-footer.php' );
require_once get_theme_file_path( 'inc/inc-x-feed.php' );
require_once get_theme_file_path( 'inc/inc-page-banner.php' );
require_once get_theme_file_path( 'inc/inc-note-weather.php' );
require_once get_theme_file_path( 'inc/inc-stats.php' );
require_once get_theme_file_path( 'inc/inc-logo.php' );
require_once get_theme_file_path( 'inc/inc-updates.php' );
