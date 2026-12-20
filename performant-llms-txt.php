<?php
/**
 * Plugin Name:       Performant LLMs.txt
 * Description:       Publish llms.txt and Markdown copies of your pages, choose which AI bots may crawl your site, and see which ones read them. No account needed.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-llms-txt
 *
 * @package Performant\LlmsTxt
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFLLMS_VERSION', '0.1.0' );
define( 'PERFLLMS_FILE', __FILE__ );
define( 'PERFLLMS_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\LlmsTxt\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\LlmsTxt\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\LlmsTxt\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\LlmsTxt\Plugin::class, 'boot' ) );
register_activation_hook( __FILE__, array( Performant\LlmsTxt\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Performant\LlmsTxt\Core\JobRunner::class, 'stop_all' ) );
