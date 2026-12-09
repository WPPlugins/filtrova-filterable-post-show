<?php
/**
 * Uninstall cleanup.
 *
 * The plugin stores a single option. Grids live inside your posts as
 * shortcodes or blocks, so no content is removed.
 *
 * @package FPShow
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'fpshow_version' );
