<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\LlmsTxt
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfllms_like  = '%' . $wpdb->esc_like( 'perfllms' ) . '%';
$perfllms_found = array();
$perfllms_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfllms_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfllms_found[] = $where . ':' . $name;
	}
};

$perfllms_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfllms_sites as $perfllms_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfllms_site );
	}
	$perfllms_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfllms_like ) );
	$perfllms_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfllms_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfllms_hooks ) {
		foreach ( array_keys( (array) $perfllms_hooks ) as $perfllms_hook ) {
			if ( false !== strpos( (string) $perfllms_hook, 'perfllms' ) ) {
				$perfllms_found[] = 'cron:' . $perfllms_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfllms_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfllms' ) . '%' ) );
	$perfllms_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfllms_groups ) ) ) ) {
		$perfllms_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfllms_groups} WHERE slug LIKE %s", $perfllms_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfllms_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfllms_like ) );
}
$perfllms_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfllms_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfllms*' ) as $perfllms_path ) {
	$perfllms_found[] = 'uploads:' . basename( (string) $perfllms_path );
}

$perfllms_found = array_values( array_unique( $perfllms_found ) );
sort( $perfllms_found );
echo wp_json_encode( $perfllms_found );
