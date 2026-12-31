<?php
/**
 * WP-CLI: `wp performant-llms` (SPEC F8, §14).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\JobRunner;
use Performant\LlmsTxt\LlmsTxt\Store;

/**
 * Thin wrappers over the components. The logic is in the static methods, which PHPUnit tests without WP-CLI.
 * Wrong arguments exit 2 (WP-CLI's own checks exit 1, so the synopses carry no `options:` lists).
 */
final class Cli {

	private const WAITS = 60;

	/**
	 * The three features' state, as the screen shows it.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json. Default table.
	 *
	 * @param array<int,string>    $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function status( $args, $assoc ): void {
		unset( $args );
		Lifecycle::ensure_site();
		$format = self::parse_format( (string) ( $assoc['format'] ?? 'table' ), array( 'table', 'json' ) );
		if ( null === $format ) {
			\WP_CLI::error( 'Use --format=table or --format=json.', 2 );
			return;
		}
		\WP_CLI\Utils\format_items( $format, self::status_rows(), array( 'feature', 'on', 'state', 'detail', 'checked' ) );
	}

	/**
	 * Build llms.txt now, with a progress bar.
	 *
	 * @param array<int,string>    $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function build( $args, $assoc ): void {
		unset( $args, $assoc );
		Lifecycle::ensure_site();
		$bar    = \WP_CLI\Utils\make_progress_bar( 'Building llms.txt', 0 );
		$result = self::run_build( static fn( int $by ) => $bar->tick( $by ) );
		$bar->finish();
		if ( 0 !== $result['exit'] ) {
			\WP_CLI::error( $result['message'] );
		}
		\WP_CLI::success( $result['message'] );
	}

	/**
	 * Check each feature that is on, then print the states. Exit 1 unless each is live or empty.
	 *
	 * @param array<int,string>    $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function check( $args, $assoc ): void {
		unset( $args, $assoc );
		Lifecycle::ensure_site();
		LiveCheck::run();
		$rows = self::status_rows();
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'feature', 'on', 'state', 'detail', 'checked' ) );
		if ( 0 !== self::check_exit( $rows ) ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Say why a page is or is not in llms.txt. Prints the reason key; exit 0 only for `listed`.
	 *
	 * ## OPTIONS
	 *
	 * [<address-or-id>]
	 * : The page's ID or address.
	 *
	 * @param array<int,string>    $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function explain( $args, $assoc ): void {
		unset( $assoc );
		Lifecycle::ensure_site();
		if ( '' === trim( (string) ( $args[0] ?? '' ) ) ) {
			\WP_CLI::error( "Give a page's ID or address.", 2 );
		}
		$result = self::explain_result( (string) $args[0] );
		\WP_CLI::line( $result['reason'] );
		if ( 0 !== $result['exit'] ) {
			\WP_CLI::halt( $result['exit'] );
		}
	}

	/**
	 * Reads by listed AI bot.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : 7 or 30. Default 30.
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @param array<int,string>    $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function reads( $args, $assoc ): void {
		unset( $args );
		Lifecycle::ensure_site();
		$days   = self::parse_days( (string) ( $assoc['days'] ?? '30' ) );
		$format = self::parse_format( (string) ( $assoc['format'] ?? 'table' ), array( 'table', 'json', 'csv' ) );
		if ( null === $days ) {
			\WP_CLI::error( 'Use --days=7 or --days=30.', 2 );
			return;
		}
		if ( null === $format ) {
			\WP_CLI::error( 'Use --format=table, --format=json or --format=csv.', 2 );
			return;
		}
		\WP_CLI\Utils\format_items( $format, self::reads_rows( $days ), self::READS_COLUMNS );
	}

	/**
	 * Remove the plugin's data from every site of a network (each site's "Keep data" is honoured).
	 *
	 * ## OPTIONS
	 *
	 * [--network]
	 * : Required: the cleanup is for the whole network.
	 *
	 * @param array<int,string>    $args  Positional arguments.
	 * @param array<string,string> $assoc Named arguments.
	 */
	public function cleanup( $args, $assoc ): void {
		unset( $args );
		if ( empty( $assoc['network'] ) || ! is_multisite() ) {
			\WP_CLI::error( 'Run this on a multisite network, with --network.', 2 );
		}
		\WP_CLI::success( sprintf( 'Cleaned %d sites.', Lifecycle::cleanup_network() ) );
	}

	// The last column is llms-full.txt reads (SPEC F12): added after the six of F8, which keep their order.
	private const READS_COLUMNS = array( 'bot', 'operator', 'group', 'llms_reads', 'copy_reads', 'last_read', 'full_reads' );

	/**
	 * A format if it is one of the allowed, else null.
	 *
	 * @param string            $value   What was typed.
	 * @param array<int,string> $allowed The formats this command takes.
	 */
	public static function parse_format( string $value, array $allowed ): ?string {
		return in_array( $value, $allowed, true ) ? $value : null;
	}

	/**
	 * 7 or 30, else null.
	 *
	 * @param string $value What was typed.
	 */
	public static function parse_days( string $value ): ?int {
		return in_array( $value, array( '7', '30' ), true ) ? (int) $value : null;
	}

	/**
	 * The `status` rows: llms, markdown, robots.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function status_rows(): array {
		$names = array(
			'llms'   => 'llms',
			'md'     => 'markdown',
			'robots' => 'robots',
		);
		$rows  = array();
		foreach ( LiveCheck::states() as $key => $state ) {
			if ( 'full' === $key ) {
				continue; // The llms-full.txt row comes with its own issue.
			}
			$rows[] = array(
				'feature' => $names[ $key ] ?? $key,
				'on'      => 'off' === $state['state'] ? 'no' : 'yes',
				'state'   => $state['state'],
				'detail'  => $state['detail'],
				'checked' => $state['time'] ? gmdate( 'c', (int) $state['time'] ) : '',
			);
		}
		return $rows;
	}

	/**
	 * 0 when every feature that is on is live or empty (or none is on), else 1.
	 *
	 * @param array<int,array<string,string>> $rows From status_rows().
	 */
	public static function check_exit( array $rows ): int {
		foreach ( $rows as $row ) {
			if ( 'yes' === $row['on'] && ! in_array( $row['state'], array( 'live', 'empty' ), true ) ) {
				return 1;
			}
		}
		return 0;
	}

	/**
	 * The reason key for a page and the exit code: 0 only for `listed`.
	 *
	 * @param string $input An ID or an address.
	 * @return array{reason:string,exit:int}
	 */
	public static function explain_result( string $input ): array {
		$reason = Listed::explain( $input );
		return array(
			'reason' => $reason,
			'exit'   => 'listed' === $reason ? 0 : 1,
		);
	}

	/**
	 * The `reads` rows: one per bot, six columns.
	 *
	 * @param int $days 7 or 30.
	 * @return array<int,array<string,int|string>>
	 */
	public static function reads_rows( int $days ): array {
		$rows = array();
		foreach ( Reads::by_bot( $days ) as $row ) {
			$rows[] = array(
				'bot'        => $row['bot'],
				'operator'   => $row['operator'],
				'group'      => $row['group'],
				'llms_reads' => $row['llms_reads'],
				'copy_reads' => $row['copy_reads'],
				'last_read'  => $row['last_read'] ? gmdate( 'c', (int) $row['last_read'] ) : '',
				'full_reads' => $row['full_reads'],
			);
		}
		return $rows;
	}

	/**
	 * Run a build here, batch by batch.
	 *
	 * @param callable $tick Called with the number of posts read since the last call.
	 * @return array{exit:int,message:string}
	 */
	public static function run_build( callable $tick ): array {
		if ( ! Jobs::start_build() ) {
			return array(
				'exit'    => 1,
				'message' => 'A build is already running.',
			);
		}
		$read  = 0;
		$waits = 0;
		while ( Jobs::build_status()['running'] ) {
			JobRunner::run( Jobs::BUILD );
			$now = (int) ( Jobs::build_status()['progress']['done'] ?? 0 );
			if ( $now > $read ) {
				$tick( $now - $read );
				$read  = $now;
				$waits = 0;
			} elseif ( Jobs::build_status()['running'] ) {
				// Another process holds the batch; wait for it, but never forever.
				if ( ++$waits > self::WAITS ) {
					return array(
						'exit'    => 1,
						'message' => 'Another process is running this build.',
					);
				}
				sleep( 1 );
			}
		}
		$error = Store::error();
		if ( '' !== $error ) {
			return array(
				'exit'    => 1,
				'message' => 'The build failed: ' . $error,
			);
		}
		return array(
			'exit'    => 0,
			'message' => sprintf( '%d entries.', (int) ( Store::get()['total'] ?? 0 ) ),
		);
	}
}
