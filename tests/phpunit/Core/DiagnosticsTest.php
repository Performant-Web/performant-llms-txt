<?php
/**
 * Tests for the diagnostics block (CORE C8).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Core;

use Performant\LlmsTxt\Core\Diagnostics;
use Performant\LlmsTxt\Core\Events;
use WP_UnitTestCase;

/**
 * Covers Core\Diagnostics.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Events::OPTION );
	}

	public function test_the_block_has_three_headings_in_order_and_every_environment_field() {
		$text = Diagnostics::text( array( 'Plugin version' => '1' ), 'perfllms_refresh' );
		$this->assertLessThan( strpos( $text, '### Plugin' ), strpos( $text, '### Environment' ) );
		$this->assertLessThan( strpos( $text, '### Log' ), strpos( $text, '### Plugin' ) );
		foreach ( array( 'WordPress: ', 'PHP: ', 'Database: ', 'Web server: ', 'Multisite: ', 'Home: ', 'Theme: ', 'DISABLE_WP_CRON: ', 'Job runner: ', 'Next refresh UTC: not scheduled' ) as $label ) {
			$this->assertStringContainsString( "\n" . $label, "\n" . $text );
		}
	}

	public function test_the_block_has_the_full_switch_and_live_state_without_an_address() {
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'perfllms_full_on', '1' );
		$text = \Performant\LlmsTxt\Status\Fields::diagnostics_text();
		$this->assertStringContainsString( "\nllms-full.txt: on", "\n" . $text );
		$this->assertMatchesRegularExpression( '/^Live full: unchecked, never$/m', $text );
		$this->assertStringNotContainsString( '/llms-full.txt', $text );
	}

	public function test_the_home_line_is_scheme_and_host_only() {
		$parts = wp_parse_url( home_url() );
		$want  = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$this->assertSame( $want, Diagnostics::environment( 'x' )['Home'] );
	}

	public function test_the_log_has_twenty_lines_newest_first() {
		$entries = array();
		for ( $i = 1; $i <= 25; $i++ ) {
			$entries[] = array(
				'time'    => sprintf( '2026-12-01T10:00:%02dZ', $i ),
				'type'    => 'build',
				'result'  => 'ok',
				'message' => '',
				'data'    => array( 'status' => 200 ),
			);
		}
		update_option( Events::OPTION, wp_json_encode( $entries ), false );
		$log = Diagnostics::log();
		$this->assertCount( 20, $log );
		$this->assertSame( '2026-12-01T10:00:25Z build ok status=200', $log[0] );
		$this->assertSame( '2026-12-01T10:00:06Z build ok status=200', $log[19] );
	}

	public function test_the_log_never_holds_a_message_or_an_address() {
		Events::failure( 'check', 'Failed for https://example.test/private-page/', array( 'host' => 'example.test' ) );
		$text = implode( "\n", Diagnostics::log() );
		$this->assertStringContainsString( 'check failure', $text );
		$this->assertStringNotContainsString( 'http', $text );
		$this->assertStringNotContainsString( 'example.test/', $text );
		$this->assertStringNotContainsString( 'private-page', $text );
	}

	public function test_an_empty_log_says_so() {
		$this->assertSame( array( 'No entries' ), Diagnostics::log() );
	}

	/**
	 * Runs apart, so the constant stays local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_integrations_field_says_what_is_read() {
		$this->assertSame( 'none', \Performant\LlmsTxt\Status\Fields::diagnostics()['Integrations'] );
		define( 'WC_VERSION', '9' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		register_post_type( 'product', array( 'public' => true ) );
		$this->assertSame( 'woocommerce (detected, value not understood)', \Performant\LlmsTxt\Status\Fields::diagnostics()['Integrations'] );
		register_taxonomy( 'product_visibility', 'product' );
		$this->assertSame( 'woocommerce', \Performant\LlmsTxt\Status\Fields::diagnostics()['Integrations'] );
	}
}
