<?php
/**
 * Plugin entry point.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action( Core\JobRunner::HOOK, array( Core\JobRunner::class, 'run' ) );
		Jobs::register();
		Changes::register();
		Router::init();
		Robots\Rules::register();
		add_action( 'rest_api_init', array( Rest::class, 'register' ) );
		add_filter( 'debug_information', array( Status\Fields::class, 'debug_information' ) );
		if ( is_admin() ) {
			Admin\Screen::register();
		}
		add_action( 'admin_init', array( Lifecycle::class, 'maybe_upgrade' ) );
		add_action( 'wp_initialize_site', array( Lifecycle::class, 'initialize_site' ), 200 );
		add_action( 'wp_uninitialize_site', array( Lifecycle::class, 'uninitialize_site' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-llms', Cli::class );
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfllms_loaded' );
	}
}
