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
		if ( ! in_array( $kind, array( 'llms', 'md', 'full' ), true ) || ! in_array( $status, array( 200, 304 ), true ) ) {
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

	/**
	 * Reads by listed bot (those with a `ua`) over the last 7 or 30 days, most reads first.
	 *
	 * @param int $days 7 or 30; anything else counts as 30.
	 * @return array<int,array{bot:string,token:string,operator:string,group:string,llms_reads:int,copy_reads:int,last_read:int|null,full_reads:int}>
	 */
	public static function by_bot( int $days ): array {
		global $wpdb;
		$table = $wpdb->prefix . Lifecycle::TABLE;
		$quiet = $wpdb->suppress_errors( true );
		$found = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT bot, SUM(kind = 'llms') AS llms_reads, SUM(kind = 'md') AS copy_reads, SUM(kind = 'full') AS full_reads, MAX(read_at) AS last_read FROM `{$table}` WHERE read_at >= %s GROUP BY bot", self::since( $days ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$wpdb->suppress_errors( $quiet );
		$by_key = array();
		foreach ( is_array( $found ) ? $found : array() as $row ) {
			$by_key[ $row['bot'] ] = $row;
		}
		$groups = Bots::groups();
		$rows   = array();
		foreach ( Bots::LIST as $key => $bot ) {
			if ( null === $bot['ua'] ) {
				continue;
			}
			$row    = $by_key[ $key ] ?? null;
			$rows[] = array(
				'bot'        => $key,
				'token'      => $bot['token'],
				'operator'   => $bot['operator'],
				'group'      => $groups[ $bot['group'] ]['heading'] ?? $bot['group'],
				'llms_reads' => $row ? (int) $row['llms_reads'] : 0,
				'copy_reads' => $row ? (int) $row['copy_reads'] : 0,
				'last_read'  => $row && $row['last_read'] ? (int) strtotime( $row['last_read'] . ' UTC' ) : null,
				'full_reads' => $row ? (int) $row['full_reads'] : 0,
			);
		}
		// usort is stable since PHP 8.0, so ties keep the table's order; add the index for older PHP.
		$order = array_keys( $rows );
		usort(
			$order,
			static function ( $a, $b ) use ( $rows ) {
				$by_reads = self::total_reads( $rows[ $b ] ) <=> self::total_reads( $rows[ $a ] );
				return 0 !== $by_reads ? $by_reads : $a <=> $b;
			}
		);
		return array_map( static fn( $i ) => $rows[ $i ], $order );
	}

	/**
	 * All reads of one bot row, the three kinds added: the sort key of by_bot() (SPEC F7, F12).
	 *
	 * @param array{llms_reads:int,copy_reads:int,full_reads:int} $row One row of by_bot().
	 */
	private static function total_reads( array $row ): int {
		return $row['llms_reads'] + $row['copy_reads'] + $row['full_reads'];
	}

	/**
	 * The 20 posts with the most copy reads in the period.
	 *
	 * @param int $days 7 or 30; anything else counts as 30.
	 * @return array<int,array{post_id:int,title:string,url:string,reads:int,bots:int,last_read:int}>
	 */
	public static function top_copies( int $days ): array {
		global $wpdb;
		$table = $wpdb->prefix . Lifecycle::TABLE;
		$quiet = $wpdb->suppress_errors( true );
		$found = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT object_id, COUNT(*) AS read_count, COUNT(DISTINCT bot) AS bots, MAX(read_at) AS last_read FROM `{$table}` WHERE kind = 'md' AND read_at >= %s GROUP BY object_id ORDER BY read_count DESC, last_read DESC, object_id DESC LIMIT 20", self::since( $days ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$wpdb->suppress_errors( $quiet );
		if ( ! is_array( $found ) || ! $found ) {
			return array();
		}
		_prime_post_caches( array_map( 'intval', wp_list_pluck( $found, 'object_id' ) ), false, false );
		$rows = array();
		foreach ( $found as $row ) {
			$id    = (int) $row['object_id'];
			$post  = get_post( $id );
			$title = $post ? trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ) ) ) ?? '' ) : '';
			if ( ! $post ) {
				/* translators: %d: post ID. */
				$title = sprintf( __( '(deleted page %d)', 'performant-llms-txt' ), $id );
			} elseif ( '' === $title ) {
				$title = __( '(no title)', 'performant-llms-txt' );
			}
			$rows[] = array(
				'post_id'   => $id,
				'title'     => $title,
				'url'       => $post ? (string) get_permalink( $post ) : '',
				'reads'     => (int) $row['read_count'],
				'bots'      => (int) $row['bots'],
				'last_read' => (int) strtotime( $row['last_read'] . ' UTC' ),
			);
		}
		return $rows;
	}

	/**
	 * The start of the period, UTC, as the table stores times.
	 *
	 * @param int $days 7 or 30; anything else counts as 30.
	 */
	private static function since( int $days ): string {
		$days = 7 === $days ? 7 : 30;
		return gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	}
}
