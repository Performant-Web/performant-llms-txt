<?php
/**
 * Activation, migrations and uninstall (SPEC §9, §14). Uninstall lives here for now.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LlmsTxt\Store;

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
	public const DATA_OPTIONS = array( 'perfllms_llms_on', 'perfllms_md_on', 'perfllms_settings', 'perfllms_file', 'perfllms_full_file', 'perfllms_full_on', 'perfllms_events' );

	/** Scheduled hooks removed on every uninstall. */
	public const HOOKS = array( 'perfllms_job', 'perfllms_refresh' );

	public const DB_VERSION = '1';

	private const PAGE = 100;

	/**
	 * Activation: clears a finished cleanup and sets this site up. No request, no output, nothing scheduled.
	 *
	 * @param bool $network_wide Whether it was activated for the whole network (the other sites set up later, SPEC §11).
	 * @return void
	 */
	public static function activate( bool $network_wide = false ): void {
		unset( $network_wide );
		delete_site_option( self::CLEANED_OPTION );
		$reactivation = false !== get_option( 'perfllms_llms_on', false );
		self::ensure_site();
		if ( $reactivation ) {
			self::reactivate();
		}
	}

	/**
	 * A switch was on or a bot ticked: hold the file until a build, and start the live states and the refresh over (SPEC §14).
	 *
	 * @return void
	 */
	private static function reactivate(): void {
		$switched = Store::publishing() || '1' === (string) get_option( 'perfllms_md_on' );
		if ( ! $switched && ! Settings::value( 'blocked' ) ) {
			return;
		}
		if ( $switched && null !== Store::get() ) {
			Store::hold();
			Store::flag_stale();
		}
		if ( Store::full_on() ) {
			Store::hold_full();
			Store::flag_stale();
		}
		foreach ( LiveCheck::FEATURES as $feature ) {
			LiveCheck::mark_unchecked( $feature );
		}
		Jobs::sync_refresh();
	}

	/**
	 * Create what this site needs, leaving the owner's values alone.
	 *
	 * @return void
	 */
	public static function ensure_site(): void {
		// add_option() keeps existing values; autoload on so a front-end check of a switch costs no query.
		add_option( 'perfllms_llms_on', 0, '', true );
		add_option( 'perfllms_md_on', 0, '', true );
		add_option( 'perfllms_full_on', 0, '', true );
		self::ensure_table();
		update_option( 'perfllms_db_version', self::DB_VERSION, true );
	}

	/**
	 * Create and verify the reads table. A failure is stored for our screen, never raised.
	 *
	 * @return bool Whether the table exists.
	 */
	public static function ensure_table(): bool {
		global $wpdb;

		if ( false !== get_site_option( self::CLEANED_OPTION, false ) ) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = $wpdb->prefix . self::TABLE;
		$charset = $wpdb->get_charset_collate();

		$wpdb->flush();
		dbDelta(
			"CREATE TABLE {$table} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  read_at DATETIME NOT NULL,
  bot VARCHAR(24) NOT NULL,
  kind VARCHAR(4) NOT NULL,
  object_id BIGINT UNSIGNED NOT NULL,
  status SMALLINT NOT NULL,
  PRIMARY KEY  (id),
  KEY read_at (read_at),
  KEY bot_read_at (bot,read_at),
  KEY kind_object (kind,object_id)
) {$charset};"
		);
		$error = (string) $wpdb->last_error;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $found ) {
			State::update( array( 'table_error' => '' ) );
			return true;
		}
		State::update( array( 'table_error' => '' === $error ? 'The table was not found after creating it.' : $error ) );
		return false;
	}

	/**
	 * Run versioned, repeatable migrations. A site never set up is left to our screen or WP-CLI (SPEC §11).
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		$version = get_option( 'perfllms_db_version', false );
		if ( false === $version || self::DB_VERSION === (string) $version ) {
			return;
		}
		self::ensure_site(); // The one migration in v0.1; it also stores the new version.
	}

	/**
	 * A new site of a network-activated install gets its table and options.
	 *
	 * @param \WP_Site $site The new site.
	 * @return void
	 */
	public static function initialize_site( $site ): void {
		if ( ! is_plugin_active_for_network( plugin_basename( PERFLLMS_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::ensure_site();
		restore_current_blog();
	}

	/**
	 * Drop a deleted site's table.
	 *
	 * @param \WP_Site $site The site being deleted.
	 * @return void
	 */
	public static function uninitialize_site( $site ): void {
		global $wpdb;
		$table = $wpdb->get_blog_prefix( (int) $site->blog_id ) . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
	}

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
		// A network-wide cleanup (`wp performant-llms cleanup --network`) may already have done the walk.
		if ( false === get_site_option( self::CLEANED_OPTION, false ) ) {
			self::walk_sites();
		}
		delete_site_option( self::CLEANED_OPTION );
	}

	/**
	 * Clean every site of the network, then mark the network cleaned so uninstall skips its walk.
	 *
	 * @return int The number of sites cleaned.
	 */
	public static function cleanup_network(): int {
		$count = self::walk_sites();
		update_site_option( self::CLEANED_OPTION, 1 );
		return $count;
	}

	/**
	 * Clean each site, 100 at a time in id order.
	 *
	 * @return int The number of sites.
	 */
	private static function walk_sites(): int {
		$offset = 0;
		$count  = 0;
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
				++$count;
			}
			$offset += self::PAGE;
			$more    = count( $ids ) === self::PAGE;
		} while ( $more );
		return $count;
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
