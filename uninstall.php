<?php
/**
 * Uninstall: removes what the plugin stored (SPEC §14), by Lifecycle::uninstall().
 *
 * @package Performant\LlmsTxt
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// Below the minimums the plugin never booted, so nothing of ours exists to remove.
global $wp_version;
if ( Performant\LlmsTxt\Requirements::are_met( PHP_VERSION, $wp_version ) ) {
	require_once __DIR__ . '/src/Autoloader.php';
	Performant\LlmsTxt\Autoloader::register( __DIR__ . '/src' );
	Performant\LlmsTxt\Lifecycle::uninstall();
}
