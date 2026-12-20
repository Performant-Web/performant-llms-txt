<?php
/**
 * Activation, migrations and uninstall (SPEC §9, §14). Uninstall lives here for now.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\Settings;

/**
 * Owns the registry of everything the plugin creates, and removes it.
 */
final class Lifecycle {

	public const CLEANED_OPTION = 'perfllms_cleaned';
	public const AS_GROUP       = 'performant-llms-txt';
	public const JOB_PREFIX     = 'perfllms_job_';
	public const TABLE          = 'perfllms_reads';

	/** Options removed on every uninstall. */
	public const ALWAYS_OPTIONS = array( 'perfllms_state', 'perfllms_db_version' );

	/** Options kept when "Keep data" is ticked. */
	public const DATA_OPTIONS = array( 'perfllms_llms_on', 'perfllms_md_on', 'perfllms_settings', 'perfllms_file', 'perfllms_events' );

	/** Scheduled hooks removed on every uninstall. */
	public const HOOKS = array( 'perfllms_job', 'perfllms_refresh' );

	private const PAGE = 100;

	/**
	 * Uninstall: this site, or every site of a network. Never prints, never throws.
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::cleanup_site();
			return;
		}
		// A network-wide cleanup (WP-CLI, milestone 5) may already have done the walk.
		if ( false === get_site_option( self::CLEANED_OPTION, false ) ) {
			$offset = 0;
			do {
				$ids = get_sites(
					array(
						'fields'  => 'ids',
						'number'  => self::PAGE,
						'offset'  => $offset,
						'orderby' => 'id',
						'order'   => 'ASC',
					)
				);
				foreach ( $ids as $id ) {
					switch_to_blog( (int) $id );
					self::cleanup_site();
					restore_current_blog();
				}
				$offset += self::PAGE;

				$more = count( $ids ) === self::PAGE;
			} while ( $more );
		}
		delete_site_option( self::CLEANED_OPTION );
	}

	/**
	 * Clean the current site, honouring its own "Keep data" choice.
	 *
	 * @return void
	 */
	public static function cleanup_site(): void {
		global $wpdb;

		$keep = (bool) Settings::value( 'keep_data' );

		foreach ( self::ALWAYS_OPTIONS as $option ) {
			delete_option( $option );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::JOB_PREFIX ) . '%' ) );
		foreach ( (array) $names as $name ) {
			delete_option( $name ); // Goes through the API so the object cache stays right.
		}
		foreach ( self::HOOKS as $hook ) {
			wp_unschedule_hook( $hook );
		}
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::AS_GROUP );
		}

		if ( $keep ) {
			return;
		}
		foreach ( self::DATA_OPTIONS as $option ) {
			delete_option( $option );
		}
		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
	}
}
