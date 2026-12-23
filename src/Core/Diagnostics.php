<?php
/**
 * Copy diagnostics (CORE C8): the environment part, the log part and the text block.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Core;

/**
 * Builds the plain-text block the owner copies. Nothing personal: the home URL is its scheme and host only,
 * and log lines never carry a message or details, which may hold addresses or titles. Nothing is sent anywhere.
 */
final class Diagnostics {

	private const LOG_LINES = 20;

	/**
	 * The whole block: Environment, then Plugin, then Log.
	 *
	 * @param array<string,string> $plugin       This plugin's fields, label to value.
	 * @param string               $refresh_hook The recurring job's hook, for its next run.
	 */
	public static function text( array $plugin, string $refresh_hook ): string {
		return self::section( 'Environment', self::environment( $refresh_hook ) )
			. "\n" . self::section( 'Plugin', $plugin )
			. "\n### Log\n" . implode( "\n", self::log() ) . "\n";
	}

	/**
	 * Read the options the block needs in one query, so the screen adds one read rather than one per option.
	 *
	 * @param string[] $extra The caller's own option names.
	 */
	public static function prime_options( array $extra ): void {
		if ( is_multisite() && function_exists( 'wp_prime_network_option_caches' ) ) {
			wp_prime_network_option_caches( get_current_network_id(), array( 'active_sitewide_plugins', '_site_transient_theme_roots', '_site_transient_timeout_theme_roots' ) );
		}
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches(
				array_merge( $extra, array( Events::OPTION, 'permalink_structure', 'stylesheet_root', 'template_root', '_site_transient_theme_roots', '_site_transient_timeout_theme_roots' ) )
			);
		}
	}

	/**
	 * One `### ` heading and its `Label: value` lines.
	 *
	 * @param string               $title  Section name.
	 * @param array<string,string> $fields Label to value.
	 */
	private static function section( string $title, array $fields ): string {
		$lines = array( '### ' . $title );
		foreach ( $fields as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * WordPress, PHP, database, server, theme, plugins and job facts.
	 *
	 * @param string $refresh_hook The recurring job's hook.
	 * @return array<string,string>
	 */
	public static function environment( string $refresh_hook ): array {
		global $wpdb;
		$theme  = wp_get_theme();
		$next   = wp_next_scheduled( $refresh_hook );
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$fields = array(
			'WordPress'        => get_bloginfo( 'version' ),
			'PHP'              => PHP_VERSION,
			'Database'         => (string) $wpdb->db_server_info(),
			'Web server'       => '' !== $server ? $server : 'unknown',
			'Multisite'        => self::yes_no( is_multisite() ),
			'Home'             => self::home(),
			'Theme'            => trim( $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) ),
			'DISABLE_WP_CRON'  => self::yes_no( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ),
			'Job runner'       => function_exists( 'as_enqueue_async_action' ) ? 'action-scheduler' : 'wp-cron',
			'Next refresh UTC' => $next ? gmdate( 'Y-m-d\TH:i:s\Z', (int) $next ) : 'not scheduled',
		);
		foreach ( self::active_plugins() as $i => $line ) {
			$fields[ 'Active plugin ' . ( $i + 1 ) ] = $line;
		}
		return $fields;
	}

	/**
	 * The home URL's scheme and host (and port), nothing else.
	 */
	private static function home(): string {
		$parts = wp_parse_url( home_url() );
		$host  = (string) ( $parts['host'] ?? '' );
		$port  = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		return (string) ( $parts['scheme'] ?? 'http' ) . '://' . $host . $port;
	}

	/**
	 * Active plugins as "Name version", sorted by name.
	 *
	 * @return string[]
	 */
	private static function active_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$lines = array();
		foreach ( $active as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$lines[] = trim( $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'] );
			}
		}
		sort( $lines, SORT_NATURAL | SORT_FLAG_CASE );
		return $lines;
	}

	/**
	 * The last 20 events: time, type, result and status code. Never the message or the other details.
	 *
	 * @return string[]
	 */
	public static function log(): array {
		$lines = array();
		foreach ( Events::recent( self::LOG_LINES ) as $entry ) {
			$line = trim( $entry['time'] . ' ' . $entry['type'] . ' ' . $entry['result'] );
			$data = $entry['data'] ?? array();
			if ( is_array( $data ) && isset( $data['status'] ) && is_numeric( $data['status'] ) ) {
				$line .= ' status=' . (int) $data['status'];
			}
			$lines[] = (string) preg_replace( '/[\r\n]+/', ' ', $line );
		}
		return $lines ? $lines : array( 'No entries' );
	}

	/**
	 * Yes or no.
	 *
	 * @param bool $value The fact.
	 */
	public static function yes_no( bool $value ): string {
		return $value ? 'yes' : 'no';
	}
}
