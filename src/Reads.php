<?php
/**
 * Reads of llms.txt and the copies by listed AI bots (SPEC F7).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

/**
 * Records a row per read, keeps the table to a cap and drops old rows. Stores no visitor data.
 */
final class Reads {

	private const TRIM_EVERY = 500;
	private const CAP        = 10000;
	private const KEEP_DAYS  = 30;

	/**
	 * Record one read when the user agent is a listed bot and the answer was 200 or 304.
	 *
	 * @param string $kind       llms or md.
	 * @param int    $post_id    The post's ID, 0 for the file.
	 * @param int    $status     The response status.
	 * @param string $user_agent The User-Agent header; never stored.
	 */
	public static function record( string $kind, int $post_id, int $status, string $user_agent ): void {
		global $wpdb;
		if ( ! in_array( $kind, array( 'llms', 'md' ), true ) || ! in_array( $status, array( 200, 304 ), true ) ) {
			return;
		}
		$bot = Bots::match( $user_agent );
		if ( null === $bot ) {
			return;
		}
		$table  = $wpdb->prefix . Lifecycle::TABLE;
		$quiet  = $wpdb->suppress_errors( true );
		$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$table,
			array(
				'read_at'   => gmdate( 'Y-m-d H:i:s' ),
				'bot'       => $bot,
				'kind'      => $kind,
				'object_id' => $post_id,
				'status'    => $status,
			),
			array( '%s', '%s', '%s', '%d', '%d' )
		);
		$wpdb->suppress_errors( $quiet );
		if ( false === $result ) {
			return;
		}
		$id = (int) $wpdb->insert_id;
		if ( 0 === $id % self::TRIM_EVERY ) {
			$cap = max( 1, (int) apply_filters( 'perfllms_max_reads', self::CAP ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE id <= %d", $id - $cap ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/**
	 * Delete rows older than 30 days.
	 */
	public static function trim_old(): void {
		global $wpdb;
		$table = $wpdb->prefix . Lifecycle::TABLE;
		$quiet = $wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE read_at < %s", gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->suppress_errors( $quiet );
	}
}
