<?php
/**
 * The admin screen: Settings → LLMs.txt (SPEC F8, §9).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Admin;

use Performant\LlmsTxt\Core\Diagnostics;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\Bots;
use Performant\LlmsTxt\Entries;
use Performant\LlmsTxt\Jobs;
use Performant\LlmsTxt\Lifecycle;
use Performant\LlmsTxt\Listed;
use Performant\LlmsTxt\LiveCheck;
use Performant\LlmsTxt\Reads;
use Performant\LlmsTxt\Router;
use Performant\LlmsTxt\Sections;
use Performant\LlmsTxt\Archives;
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
	 * The tabs, by query argument value. Reads stays last.
	 *
	 * @return array<string,string>
	 */
	public static function tabs(): array {
		return array(
			'llms'     => __( 'llms.txt', 'performant-llms-txt' ),
			'markdown' => __( 'Markdown copies', 'performant-llms-txt' ),
			'bots'     => __( 'AI bots', 'performant-llms-txt' ),
			'reads'    => __( 'Reads', 'performant-llms-txt' ),
		);
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		// One read for the options every tab and the diagnostics foot need, rather than one query each.
		Diagnostics::prime_options(
			array( 'perfllms_llms_on', 'perfllms_md_on', 'perfllms_job_build', 'perfllms_db_version', State::OPTION, Settings::OPTION, Store::OPTION )
		);
		if ( 'llms' === ( isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'llms' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only tab choice.
			Diagnostics::prime_options( array( Store::FULL_OPTION ) );
		}
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only tab choice.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'llms';
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'llms';
		}
		$states = LiveCheck::states();
		$header = Status::header( $states );
		$view   = array(
			'header'      => $header,
			'build'       => Jobs::build_status(),
			'tabs'        => $tabs,
			'tab'         => $tab,
			'base_url'    => admin_url( 'options-general.php?page=' . self::SLUG ),
			'record'      => Store::get(),
			'keep'        => (bool) Settings::value( 'keep_data' ),
			'diagnostics' => Status\Fields::diagnostics_text( $states, $header ),
		);
		if ( 'llms' === $tab ) {
			$view['settings'] = self::settings_data();
			$view['left_out'] = self::left_out_rows();
			$view['in_way']   = LiveCheck::file_in_way( 'llms.txt' );
			$view['entries']  = self::entry_rows();
			$view['edit']     = self::edit_values();
			$view['sections'] = Sections::get();
			$view['archives'] = self::archives_data();
			$view['full']     = array(
				'mode'   => (string) Settings::value( 'full' ),
				'record' => Store::get_full(),
				'on'     => Store::full_on(),
				'in_way' => LiveCheck::file_in_way( 'llms-full.txt' ),
				'live'   => Store::full_on() ? LiveCheck::states()['full'] : array(),
			);
		}
		if ( 'markdown' === $tab ) {
			$view['markdown'] = self::markdown_data();
		}
		if ( 'bots' === $tab ) {
			$view['blocked'] = array_map( 'strval', (array) Settings::value( 'blocked' ) );
			$view['groups']  = Bots::groups();
			$view['robots']  = LiveCheck::states()['robots'];
		}
		if ( 'reads' === $tab ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only period choice.
			$view['days']   = 7 === absint( $_GET['days'] ?? 30 ) ? 7 : 30;
			$view['by_bot'] = Reads::by_bot( $view['days'] );
			$view['copies'] = Reads::top_copies( $view['days'] );
		}
		require __DIR__ . '/views/screen.php';
	}

	/**
	 * What the Markdown copies tab shows: the switch, the example copy address and the copies' state.
	 *
	 * @return array{on:bool,plain:bool,example:string,live:array<string,mixed>}
	 */
	public static function markdown_data(): array {
		$on     = '1' === (string) get_option( 'perfllms_md_on' );
		$newest = Listed::newest();
		return array(
			'on'      => $on,
			'plain'   => '' === (string) get_option( 'permalink_structure' ),
			'example' => $newest ? Router::copy_url( $newest ) : '',
			'live'    => $on ? LiveCheck::states()['md'] : array(),
		);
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

	/**
	 * What the settings form shows: the choices and the stored values.
	 *
	 * @return array{choices:array<string,string>,types:string[],per_section:int,summary:string}
	 */
	public static function settings_data(): array {
		return array(
			'choices'     => Listed::type_choices(),
			'types'       => array_map( 'strval', (array) Settings::value( 'types' ) ),
			'per_section' => (int) Settings::value( 'per_section' ),
			'summary'     => (string) Settings::value( 'summary' ),
		);
	}

	/**
	 * What the Archives part shows: the setting (category pre-ticked until saved), the choices, and whether anything would be listed.
	 *
	 * @return array<string,mixed>
	 */
	public static function archives_data(): array {
		$setting = Archives::get();
		if ( ! $setting['taxonomies'] ) {
			$setting['taxonomies'] = array( 'category' );
		}
		$setting['choices'] = Archives::choices();
		$setting['empty']   = $setting['on'] && ! Archives::lines( 1 )['lines'];
		return $setting;
	}

	/**
	 * The left-out list in its stored order, from one query.
	 *
	 * @return array<int,array{id:int,title:string,status:string,deleted:bool}>
	 */
	public static function left_out_rows(): array {
		$ids = array_values( array_filter( array_map( 'intval', (array) Settings::value( 'left_out' ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$found = array();
		foreach ( get_posts(
			array(
				'post__in'               => $ids,
				'post_type'              => 'any',
				'post_status'            => 'any',
				'orderby'                => 'post__in',
				'posts_per_page'         => -1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		) as $post ) {
			$found[ (int) $post->ID ] = $post;
		}
		$rows = array();
		foreach ( $ids as $id ) {
			$post   = $found[ $id ] ?? null;
			$status = $post ? $post->post_status : '';
			$object = $status && 'publish' !== $status ? get_post_status_object( $status ) : null;
			$title  = $post ? trim( wp_strip_all_tags( $post->post_title ) ) : '';
			$rows[] = array(
				'id'      => $id,
				'title'   => $post ? ( '' !== $title ? $title : __( '(no title)', 'performant-llms-txt' ) ) : '',
				'status'  => $object ? (string) $object->label : '',
				'deleted' => null === $post,
			);
		}
		return $rows;
	}

	/**
	 * The overrides in saved order, the posts primed with one query.
	 *
	 * @return array<int,array{id:int,title:string,own_title:string,note:string,deleted:bool,reason:string}>
	 */
	public static function entry_rows(): array {
		$list = Entries::get();
		if ( ! $list ) {
			return array();
		}
		_prime_post_caches( array_keys( $list ), false, true );
		$rows = array();
		foreach ( $list as $id => $own ) {
			$post   = get_post( $id );
			$title  = $post ? trim( wp_strip_all_tags( $post->post_title ) ) : '';
			$rows[] = array(
				'id'        => (int) $id,
				'title'     => '' !== $title ? $title : __( '(no title)', 'performant-llms-txt' ),
				'own_title' => $own['title'],
				'note'      => $own['note'],
				'deleted'   => ! $post,
				'reason'    => $post ? Listed::reason( $post ) : '',
			);
		}
		return $rows;
	}

	/**
	 * What the Titles and notes form starts with: the page named by `edit` and its override.
	 *
	 * @return array{page:string,title:string,note:string}
	 */
	public static function edit_values(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only choice of row.
		$id   = absint( $_GET['edit'] ?? 0 );
		$list = Entries::get();
		if ( ! $id || ! isset( $list[ $id ] ) ) {
			return array(
				'page'  => '',
				'title' => '',
				'note'  => '',
			);
		}
		return array(
			'page'  => (string) $id,
			'title' => $list[ $id ]['title'],
			'note'  => $list[ $id ]['note'],
		);
	}
}
