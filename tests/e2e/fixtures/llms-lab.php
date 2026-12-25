<?php
/**
 * The llms lab (SPEC §12): dev-only posts for every F1 reason, and a switch that makes the build's query fail.
 * Test-only: tests/ is left out of the zip (.distignore). The mu-plugin loader is llms-lab-loader.php; the
 * PHPUnit suite (tests/phpunit/LabTest.php) requires this file directly.
 *
 * Makes no outside request. Every lab post carries the `_perfllms_lab` meta key, so reset finds them.
 *
 * @package Performant\LlmsTxt
 */

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Bots;
use Performant\LlmsTxt\Listed;
use Performant\LlmsTxt\Robots\Rules;

/**
 * The fixed posts: slug => type, status and, where F1 needs it, a password or a date.
 *
 * @return array<string,array<string,string>>
 */
function perfllms_lab_fixtures(): array {
	$future = gmdate( 'Y-m-d H:i:s', time() + YEAR_IN_SECONDS );
	return array(
		'lab-post-1'     => array(
			'type'   => 'post',
			'status' => 'publish',
		),
		'lab-post-2'     => array(
			'type'   => 'post',
			'status' => 'publish',
		),
		'lab-post-3'     => array(
			'type'   => 'post',
			'status' => 'publish',
		),
		'lab-page-1'     => array(
			'type'   => 'page',
			'status' => 'publish',
		),
		'lab-page-2'     => array(
			'type'   => 'page',
			'status' => 'publish',
		),
		'lab-draft'      => array(
			'type'   => 'post',
			'status' => 'draft',
		),
		'lab-private'    => array(
			'type'   => 'page',
			'status' => 'private',
		),
		'lab-scheduled'  => array(
			'type'   => 'post',
			'status' => 'future',
			'date'   => $future,
		),
		'lab-password'   => array(
			'type'     => 'page',
			'status'   => 'publish',
			'password' => 'lab',
		),
		'lab-left-out'   => array(
			'type'   => 'page',
			'status' => 'publish',
		),
		'lab-posts-page' => array(
			'type'   => 'page',
			'status' => 'publish',
		),
		'lab-filtered'   => array(
			'type'   => 'page',
			'status' => 'publish',
		),
		'lab-members'    => array(
			'type'    => 'page',
			'status'  => 'publish',
			'content' => 'Lab members text.',
		),
		'lab-book-1'     => array(
			'type'   => 'book',
			'status' => 'publish',
		),
		'lab-book-2'     => array(
			'type'   => 'book',
			'status' => 'publish',
		),
	);
}

/**
 * Registers the public post type `book` the lab's books use. Safe to call twice.
 */
function perfllms_lab_register_types(): void {
	if ( ! post_type_exists( 'book' ) ) {
		register_post_type(
			'book',
			array(
				'label'  => 'Books',
				'public' => true,
			)
		);
	}
}

/**
 * Simulates WooCommerce (SPEC §15.8) only while the option `perfllms_lab_woo` is set: the `product`
 * type, the `product_visibility` taxonomy and WC_VERSION. Never by default.
 */
function perfllms_lab_woo_register(): void {
	if ( ! get_option( 'perfllms_lab_woo' ) ) {
		return;
	}
	if ( ! defined( 'WC_VERSION' ) ) {
		define( 'WC_VERSION', '9.0.0' );
	}
	register_post_type(
		'product',
		array(
			'label'  => 'Products',
			'public' => true,
		)
	);
	register_taxonomy( 'product_visibility', 'product', array( 'public' => false ) );
}

/**
 * `wp perfllms-lab woo on|off`: the switch, and two products when on (one hidden). Prints slug => ID as JSON.
 *
 * @param bool $on Whether to simulate WooCommerce.
 */
function perfllms_lab_woo( bool $on ): void {
	if ( ! $on ) {
		delete_option( 'perfllms_lab_woo' );
		foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore
			wp_delete_post( (int) $id, true );
		}
		return;
	}
	update_option( 'perfllms_lab_woo', '1', false );
	perfllms_lab_woo_register();
	$ids = array();
	foreach ( array( 'lab-product-hidden' => true, 'lab-product-shown' => false ) as $slug => $hidden ) { // phpcs:ignore
		$ids[ $slug ] = (int) wp_insert_post(
			array(
				'post_type'    => 'product',
				'post_status'  => 'publish',
				'post_title'   => $slug,
				'post_name'    => $slug,
				'post_content' => 'A lab product.',
			)
		);
		wp_set_object_terms( $ids[ $slug ], $hidden ? array( 'exclude-from-catalog', 'exclude-from-search' ) : array(), 'product_visibility' );
	}
	WP_CLI::line( (string) wp_json_encode( $ids ) );
}

/**
 * Creates the lab's posts, found again by slug, and returns slug => post ID.
 *
 * @return array<string,int>
 */
function perfllms_lab_seed(): array {
	perfllms_lab_register_types();
	$ids = array();
	foreach ( perfllms_lab_fixtures() as $slug => $fixture ) {
		$ids[ $slug ] = perfllms_lab_ensure( $slug, $fixture );
	}
	update_option( 'page_for_posts', $ids['lab-posts-page'], false );
	Listed::leave_out( (string) $ids['lab-left-out'] );
	return $ids;
}

/**
 * One lab post: the existing one with this slug, or a new one.
 *
 * @param string               $slug    The slug.
 * @param array<string,string> $fixture Type, status and optional password or date.
 * @return int The post ID.
 * @throws RuntimeException When WordPress refuses to create the post.
 */
function perfllms_lab_ensure( string $slug, array $fixture ): int {
	$found = get_posts(
		array(
			'name'        => $slug,
			'post_type'   => $fixture['type'],
			'post_status' => 'any',
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	$post_id = wp_insert_post(
		array(
			'post_type'     => $fixture['type'],
			'post_status'   => $fixture['status'],
			'post_name'     => $slug,
			'post_title'    => ucwords( str_replace( '-', ' ', $slug ) ),
			'post_content'  => $fixture['content'] ?? 'Lab fixture ' . $slug . '.',
			'post_password' => $fixture['password'] ?? '',
			'post_date'     => $fixture['date'] ?? '',
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		throw new RuntimeException( $post_id->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	add_post_meta( (int) $post_id, '_perfllms_lab', '1', true );
	return (int) $post_id;
}

/**
 * Deletes every lab post, takes them off the left-out list and the posts page, and clears the switch.
 */
function perfllms_lab_reset(): void {
	$ids = array_map(
		'intval',
		get_posts(
			array(
				'post_type'   => 'any',
				'post_status' => 'any',
				'meta_key'    => '_perfllms_lab', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
	$left = array_map( 'intval', (array) Settings::value( 'left_out' ) );
	$kept = array_values( array_diff( $left, $ids ) );
	if ( count( $kept ) !== count( $left ) ) {
		Settings::update( array( 'left_out' => $kept ) );
	}
	// Deleting the posts page already sets page_for_posts back to 0 (core).
	delete_option( 'perfllms_lab_fail_build' );
	perfllms_lab_live_off();
	perfllms_lab_delete_reads( $ids );
}

/**
 * Deletes the read rows of the given post IDs.
 *
 * @param int[] $ids Post IDs.
 */
function perfllms_lab_delete_reads( array $ids ): void {
	global $wpdb;
	if ( ! $ids ) {
		return;
	}
	$table = $wpdb->prefix . 'perfllms_reads';
	$quiet = $wpdb->suppress_errors( true );
	$wpdb->query( "DELETE FROM `{$table}` WHERE object_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')' ); // phpcs:ignore WordPress.DB
	$wpdb->suppress_errors( $quiet );
}

/**
 * Writes 3 copy reads by ClaudeBot and 1 by PerplexityBot of `lab-post-1`, now (after perfllms_lab_seed()).
 *
 * @return int The post's ID.
 */
function perfllms_lab_seed_reads(): int {
	global $wpdb;
	$ids   = perfllms_lab_seed();
	$id    = $ids['lab-post-1'];
	$table = $wpdb->prefix . 'perfllms_reads';
	foreach ( array( 'claudebot', 'claudebot', 'claudebot', 'perplexitybot' ) as $bot ) {
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'read_at'   => gmdate( 'Y-m-d H:i:s' ),
				'bot'       => $bot,
				'kind'      => 'md',
				'object_id' => $id,
				'status'    => 200,
			),
			array( '%s', '%s', '%s', '%d', '%d' )
		);
	}
	return $id;
}

/**
 * The build-failure switch. On: the build's listing query fails with a real database error.
 *
 * @param bool $on True to fail the build's query, false to let it run.
 */
function perfllms_lab_fail_build( bool $on ): void {
	if ( $on ) {
		update_option( 'perfllms_lab_fail_build', 1, false );
	} else {
		delete_option( 'perfllms_lab_fail_build' );
	}
}

/**
 * Replaces only the build's listing query (the one with its ORDER BY) with a query on a table that does
 * not exist, while the switch is on. Every other query is untouched.
 *
 * @param string $sql The query WordPress is about to run.
 */
function perfllms_lab_break_build_query( string $sql ): string {
	if ( false === strpos( $sql, 'ORDER BY post_modified_gmt' ) || ! get_option( 'perfllms_lab_fail_build' ) ) {
		return $sql;
	}
	return 'SELECT * FROM perfllms_lab_missing_table';
}

/**
 * Takes the `perfllms_is_listed` line for the lab's filtered page only.
 *
 * @param bool     $listed Whether the page passes so far.
 * @param \WP_Post $post   The post.
 */
function perfllms_lab_filter_listed( bool $listed, $post ): bool {
	return 'lab-filtered' === $post->post_name ? false : $listed;
}

/**
 * The members-only page: logged-out visitors see "Members only" instead of its content.
 *
 * @param string $content The page's HTML.
 */
function perfllms_lab_members_only( string $content ): string {
	$post = get_post();
	if ( $post && 'lab-members' === $post->post_name && ! is_user_logged_in() ) {
		return 'Members only';
	}
	return $content;
}

/**
 * The temporary site folder the lab uses while `perfllms_lab_folder` is 1.
 */
function perfllms_lab_folder_path(): string {
	return trailingslashit( sys_get_temp_dir() ) . 'perfllms-lab-site/';
}

/**
 * Filters `perfllms_site_folder` to the lab's folder while the option is 1.
 *
 * @param string $folder The real site folder.
 */
function perfllms_lab_site_folder( string $folder ): string {
	if ( '1' !== (string) get_option( 'perfllms_lab_folder' ) ) {
		return $folder;
	}
	wp_mkdir_p( perfllms_lab_folder_path() );
	return perfllms_lab_folder_path();
}

/**
 * Answers the site's own llms.txt from the lab mode; blocks every other request while a mode is set.
 *
 * @param false|array|\WP_Error $pre  The pre-filter value.
 * @param array                 $args Request arguments.
 * @param string                $url  The address.
 * @return false|array|\WP_Error
 */
function perfllms_lab_http( $pre, $args, $url ) {
	$mode = (string) get_option( 'perfllms_lab_live' );
	$copy = (string) get_option( 'perfllms_lab_live_md' );
	$bots = (string) get_option( 'perfllms_lab_live_robots' );
	if ( ( '' === $mode && '' === $copy && '' === $bots ) || false !== $pre ) {
		return $pre;
	}
	$home = wp_parse_url( home_url( '/' ) );
	$got  = wp_parse_url( $url );
	$own  = ( $got['host'] ?? '' ) === $home['host'];
	$path = (string) ( $got['path'] ?? '' );
	if ( $own && '' !== $copy && '.md' === substr( $path, -3 ) ) {
		return perfllms_lab_answer( $copy, 'md', "# Lab copy\n\nA short Markdown copy.\n" );
	}
	if ( $own && '' !== $bots && '/robots.txt' === $path ) {
		return perfllms_lab_robots_answer( $bots );
	}
	$want = trailingslashit( (string) ( $home['path'] ?? '/' ) ) . 'llms.txt';
	if ( '' === $mode || ! $own || $path !== $want ) {
		return new WP_Error( 'perfllms_lab_blocked', 'The lab does not let this request go out.' );
	}
	$file = get_option( 'perfllms_file', array() );
	return perfllms_lab_answer( $mode, 'llms', is_array( $file ) ? (string) ( $file['body'] ?? '' ) : '' );
}

/**
 * Answers one request in a lab mode. `live` sends the expected header for the feature; the rest are the
 * codes and errors of SPEC F6's lines 5 to 9.
 *
 * @param string $mode    The mode.
 * @param string $feature llms or md: the header value a `live` answer carries.
 * @param string $body    The body of a `live` answer.
 * @return array|\WP_Error
 */
function perfllms_lab_answer( string $mode, string $feature, string $body ) {
	$answer = static function ( int $code, array $headers = array(), string $text = '' ): array {
		return array(
			'headers'  => $headers,
			'body'     => $text,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	switch ( $mode ) {
		case 'live':
			return $answer( 200, array( 'x-performant-llms' => $feature ), $body );
		case 'no-header':
			return $answer( 200 );
		case 'redirect':
			return $answer( 301, array( 'location' => home_url( '/elsewhere/' ) ) );
		case 'timeout':
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 5001 milliseconds' );
		default:
			return $answer( (int) $mode );
	}
}

/**
 * The lab's robots.txt answer: live, no-block, second-group, or any mode of perfllms_lab_answer().
 *
 * @param string $mode The mode.
 * @return array|\WP_Error
 */
function perfllms_lab_robots_answer( string $mode ) {
	$plain = "User-agent: *\nDisallow: /wp-admin/\n";
	$block = Rules::block( Rules::keys() );
	$texts = array(
		'live'         => $plain . "\n" . $block,
		'no-block'     => $plain,
		'second-group' => $plain . "\n" . $block . "\nUser-agent: GPTBot\nDisallow: /private/\n",
	);
	if ( ! isset( $texts[ $mode ] ) ) {
		return perfllms_lab_answer( $mode, 'robots', '' );
	}
	return array(
		'headers'  => array(),
		'body'     => $texts[ $mode ],
		'response' => array(
			'code'    => 200,
			'message' => '',
		),
		'cookies'  => array(),
		'filename' => null,
	);
}

/**
 * Sets the lab's robots.txt answer: live, no-block, second-group, 404, 401, 407, timeout, or off.
 *
 * @param string $mode The mode.
 */
function perfllms_lab_live_robots( string $mode ): void {
	if ( 'off' === $mode ) {
		delete_option( 'perfllms_lab_live_robots' );
		return;
	}
	update_option( 'perfllms_lab_live_robots', $mode, false );
}

/**
 * Sets the lab's copy answer (the `.md` addresses): a mode, or `off`. Same modes as perfllms_lab_live().
 *
 * @param string $mode live, no-header, 404, 403, 500, redirect, 401, 407, timeout, or off.
 */
function perfllms_lab_live_md( string $mode ): void {
	if ( 'off' === $mode ) {
		delete_option( 'perfllms_lab_live_md' );
		return;
	}
	update_option( 'perfllms_lab_live_md', $mode, false );
}

/**
 * Sets the lab's llms.txt answer: a mode, or `off`.
 *
 * @param string $mode live, no-header, 404, 403, 500, redirect, 401, 407, timeout, or off.
 */
function perfllms_lab_live( string $mode ): void {
	if ( 'off' === $mode ) {
		perfllms_lab_live_off();
		return;
	}
	update_option( 'perfllms_lab_live', $mode, false );
}

/**
 * Deletes both lab options and the temporary site folder.
 */
function perfllms_lab_live_off(): void {
	delete_option( 'perfllms_lab_live' );
	delete_option( 'perfllms_lab_live_md' );
	delete_option( 'perfllms_lab_live_robots' );
	delete_option( 'perfllms_lab_folder' );
	$folder = perfllms_lab_folder_path();
	foreach ( (array) glob( $folder . '*' ) as $file ) {
		if ( is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}
	if ( is_dir( $folder ) ) {
		rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}

/**
 * Writes or removes a small file in the lab's site folder.
 *
 * @param string $name `llms.txt` or `robots.txt`.
 * @param bool   $on   True to write, false to remove.
 */
function perfllms_lab_file( string $name, bool $on ): void {
	update_option( 'perfllms_lab_folder', '1', false );
	$path = perfllms_lab_site_folder( '' ) . $name;
	if ( $on ) {
		file_put_contents( $path, "Lab file\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	} else {
		wp_delete_file( $path );
	}
}

add_filter( 'pre_http_request', 'perfllms_lab_http', 10, 3 );
add_filter( 'perfllms_site_folder', 'perfllms_lab_site_folder' );
add_action( 'init', 'perfllms_lab_register_types' );
add_action( 'init', 'perfllms_lab_woo_register', 5 );
add_filter( 'the_content', 'perfllms_lab_members_only' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
add_filter( 'query', 'perfllms_lab_break_build_query' );
add_filter( 'perfllms_is_listed', 'perfllms_lab_filter_listed', 10, 2 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'perfllms-lab seed', 'perfllms_lab_cli_seed' );
	WP_CLI::add_command( 'perfllms-lab woo', static fn( array $a ) => perfllms_lab_woo( 'on' === ( $a[0] ?? '' ) ) );
	WP_CLI::add_command( 'perfllms-lab reads', 'perfllms_lab_cli_reads' );
	WP_CLI::add_command( 'perfllms-lab reset', 'perfllms_lab_cli_reset' );
	WP_CLI::add_command( 'perfllms-lab fail-build', 'perfllms_lab_cli_fail_build' );
	WP_CLI::add_command( 'perfllms-lab live', static fn( array $a ) => perfllms_lab_live( (string) ( $a[0] ?? 'off' ) ) );
	WP_CLI::add_command( 'perfllms-lab live-md', static fn( array $a ) => perfllms_lab_live_md( (string) ( $a[0] ?? 'off' ) ) );
	WP_CLI::add_command( 'perfllms-lab live-robots', static fn( array $a ) => perfllms_lab_live_robots( (string) ( $a[0] ?? 'off' ) ) );
	WP_CLI::add_command( 'perfllms-lab file', static fn( array $a ) => perfllms_lab_file( (string) $a[0], 'on' === ( $a[1] ?? '' ) ) );
}

/**
 * `wp perfllms-lab seed`: prints the slug => ID map as JSON.
 */
function perfllms_lab_cli_seed(): void {
	WP_CLI::line( (string) wp_json_encode( perfllms_lab_seed() ) );
}

/**
 * `wp perfllms-lab reads`: prints the ID of the post that got the reads.
 */
function perfllms_lab_cli_reads(): void {
	WP_CLI::line( (string) perfllms_lab_seed_reads() );
}

/**
 * `wp perfllms-lab reset`.
 */
function perfllms_lab_cli_reset(): void {
	perfllms_lab_reset();
	WP_CLI::success( 'The lab is reset.' );
}

/**
 * `wp perfllms-lab fail-build on|off`.
 *
 * @param array<int,string> $args Either `on` or `off`.
 */
function perfllms_lab_cli_fail_build( array $args ): void {
	if ( ! in_array( $args[0] ?? '', array( 'on', 'off' ), true ) ) {
		WP_CLI::error( 'Use `on` or `off`.' );
	}
	perfllms_lab_fail_build( 'on' === $args[0] );
	WP_CLI::success( 'The build-failure switch is ' . $args[0] . '.' );
}

/**
 * One user-agent string per listed bot that has a `ua` (SPEC F7), keyed by bot key.
 *
 * @return array<string,string>
 */
function perfllms_lab_user_agents(): array {
	$agents = array();
	foreach ( Bots::LIST as $key => $bot ) {
		if ( null !== $bot['ua'] ) {
			// Only the operator's site, not its page: a page address can hold another bot's name (amazon.com/amazonbot).
			$site           = 'https://' . wp_parse_url( $bot['url'], PHP_URL_HOST );
			$agents[ $key ] = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ' . $bot['ua'] . '/1.0; +' . $site;
		}
	}
	$agents['gptbot'] = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.4; +https://openai.com/gptbot';
	return $agents;
}
