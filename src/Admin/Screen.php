<?php
/**
 * The admin screen: Settings → LLMs.txt (SPEC F8, §9).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Admin;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\Jobs;
use Performant\LlmsTxt\Lifecycle;
use Performant\LlmsTxt\LlmsTxt\Store;
use Performant\LlmsTxt\Status;

/**
 * One screen, rendered by the server and reloaded after an action. Each tab's markup is a template in views/.
 */
final class Screen {

	public const SLUG   = 'performant-llms-txt';
	public const SCRIPT = 'perfllms-screen';

	/**
	 * The hook suffix of our page, or an empty string before the menu is added.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Hook the screen up.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Add the one menu entry, under Settings.
	 */
	public static function add_menu(): void {
		$hook = add_options_page(
			__( 'LLMs.txt', 'performant-llms-txt' ),
			__( 'LLMs.txt', 'performant-llms-txt' ),
			self::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( false === $hook ) {
			return;
		}
		self::$hook = $hook;
		add_action( 'load-' . $hook, array( self::class, 'visit' ) );
	}

	/**
	 * The capability needed to open the screen.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'perfllms_capability', 'manage_options' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Each visit, before output: set the site up, and try the table again after an error (SPEC F8, §11).
	 */
	public static function visit(): void {
		Lifecycle::ensure_site();
		if ( '' !== (string) State::value( 'table_error', '' ) ) {
			Lifecycle::ensure_table();
		}
	}

	/**
	 * Load the script on our screen only.
	 *
	 * @param string $hook_suffix The current admin page.
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( '' === self::$hook || self::$hook !== $hook_suffix ) {
			return;
		}
		wp_enqueue_script(
			self::SCRIPT,
			plugins_url( 'assets/js/screen.js', PERFLLMS_FILE ),
			array( 'wp-api-fetch', 'wp-i18n' ),
			PERFLLMS_VERSION,
			true
		);
		wp_set_script_translations( self::SCRIPT, 'performant-llms-txt' );
	}

	/**
	 * The tabs, by query argument value. Milestone 1 has one.
	 *
	 * @return array<string,string>
	 */
	public static function tabs(): array {
		return array( 'llms' => __( 'llms.txt', 'performant-llms-txt' ) );
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only tab choice.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'llms';
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'llms';
		}
		$view = array(
			'header'   => Status::header(),
			'build'    => Jobs::build_status(),
			'tabs'     => $tabs,
			'tab'      => $tab,
			'base_url' => admin_url( 'options-general.php?page=' . self::SLUG ),
			'record'   => Store::get(),
			'keep'     => (bool) Settings::value( 'keep_data' ),
		);
		require __DIR__ . '/views/screen.php';
	}

	/**
	 * The notice class for a status colour.
	 *
	 * @param string $colour red, amber, green or grey.
	 */
	public static function notice_class( string $colour ): string {
		$map = array(
			'red'   => 'notice-error',
			'amber' => 'notice-warning',
			'green' => 'notice-success',
		);
		return $map[ $colour ] ?? 'notice-info';
	}

	/**
	 * The "Built <date>, <n> pages" line.
	 *
	 * @param array<string,mixed> $record The stored record.
	 */
	public static function built_line( array $record ): string {
		$total = (int) ( $record['total'] ?? 0 );
		$date  = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $record['built'] ?? 0 ) );
		return sprintf(
			/* translators: 1: date and time, 2: number of pages. */
			_n( 'Built %1$s, %2$s page', 'Built %1$s, %2$s pages', $total, 'performant-llms-txt' ),
			(string) $date,
			number_format_i18n( $total )
		);
	}
}
