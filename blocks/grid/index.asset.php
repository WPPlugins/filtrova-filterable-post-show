<?php
/**
 * Editor script dependencies. Hand-written: the block has no build step.
 *
 * @package FPShow
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array(
		'wp-block-editor',
		'wp-blocks',
		'wp-components',
		'wp-core-data',
		'wp-data',
		'wp-element',
		'wp-hooks',
		'wp-html-entities',
		'wp-i18n',
		'wp-server-side-render',
	),
	'version'      => FPSHOW_VERSION,
);
