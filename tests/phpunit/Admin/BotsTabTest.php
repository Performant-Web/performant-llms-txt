<?php
/**
 * Tests for the AI bots tab (SPEC F5, F8).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Admin;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the tests set the tab a page load would.

use Performant\LlmsTxt\Admin\Screen;
use Performant\LlmsTxt\Bots;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LiveCheck;
use Performant\LlmsTxt\Robots\Rules;
use WP_UnitTestCase;

/**
 * Covers Screen's bots tab and views/bots.php.
 */
class BotsTabTest extends WP_UnitTestCase {

	private const NOTE = 'robots.txt is a request, not a lock. These operators say they honour it, with the exceptions noted. Changes can take about a day to be noticed. A bot that is asked to stay away can\'t read llms.txt or the copies either.';

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( State::OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	private function render(): string {
		$_GET = array( 'tab' => 'bots' );
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	private function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES ) ) );
	}

	public function test_tab_sits_before_reads() {
		$this->assertSame( 'AI bots', Screen::tabs()['bots'] );
		$this->assertSame( array( 'llms', 'markdown', 'bots', 'reads' ), array_keys( Screen::tabs() ) );
	}

	public function test_groups_in_order_with_descriptions() {
		$html = $this->render();
		$last = -1;
		foreach ( Bots::groups() as $group ) {
			$at = strpos( $html, '<h2>' . esc_html( $group['heading'] ) . '</h2>' );
			$this->assertGreaterThan( $last, $at );
			$last = $at;
			$this->assertStringContainsString( esc_html( $group['description'] ), $html );
		}
		$this->assertSame( 3, substr_count( $html, 'Tick all' ) );
		$this->assertSame( 3, substr_count( $html, 'Untick all' ) );
	}

	public function test_every_bot_has_its_sentence_and_link() {
		$html = $this->render();
		$this->assertSame( 17, substr_count( $html, 'data-perfllms-bot ' ) );
		foreach ( Bots::LIST as $key => $bot ) {
			$this->assertStringContainsString( esc_html( Bots::sentence( $key ) ), $html, $key );
			$this->assertStringContainsString( 'href="' . esc_url( $bot['url'] ) . '" rel="noopener"', $html, $key );
			$this->assertStringContainsString( 'aria-label="Ask ' . $bot['token'] . ' to stay away"', $html );
		}
		foreach ( array( 'chatgpt-user', 'perplexity-user', 'amzn-user', 'meta-externalfetcher' ) as $key ) {
			$this->assertMatchesRegularExpression( '/(may not apply|ignores robots\.txt|may not follow|may bypass)/', Bots::sentence( $key ) );
			$this->assertStringContainsString( esc_html( Bots::sentence( $key ) ), $html );
		}
	}

	public function test_note_and_empty_state_only_when_nothing_ticked() {
		$text = $this->text( $this->render() );
		$this->assertStringContainsString( self::NOTE, $text );
		$this->assertStringContainsString( 'No AI bot is asked to stay away. This plugin leaves robots.txt as it is.', $text );

		Settings::update( array( 'blocked' => array( 'gptbot', 'claudebot' ) ) );
		$html = $this->render();
		$text = $this->text( $html );
		$this->assertStringContainsString( self::NOTE, $text );
		$this->assertStringNotContainsString( 'No AI bot is asked', $text );
		$this->assertStringContainsString( '2 AI bots are asked to stay away.', $text );
		$this->assertSame( 2, preg_match_all( '/value="(gptbot|claudebot)"[^>]*checked/', $html ) );
	}

	private function store_robots( string $state, string $detail = '' ): void {
		Settings::update( array( 'blocked' => array( 'gptbot', 'claudebot' ) ) );
		State::update(
			array(
				'live' => array(
					'robots' => array(
						'state'  => $state,
						'detail' => $detail,
						'time'   => 1700000000,
					),
				),
			)
		);
	}

	public function test_live_line_shows_each_state_with_its_fix_and_the_block_for_three() {
		foreach ( array( 'unchecked', 'failed', 'live', 'not_root', 'file', 'missing' ) as $state ) {
			$this->store_robots( $state, 'failed' === $state ? 'cURL error 28' : '' );
			$html   = $this->render();
			$text   = $this->text( $html );
			$states = LiveCheck::states()['robots'];
			$this->assertStringContainsString( 'robots.txt: ' . $states['label'], $text, $state );
			if ( '' !== $states['fix'] ) {
				$this->assertStringContainsString( $states['fix'], $text, $state );
			}
			if ( 'failed' === $state ) {
				$this->assertStringContainsString( 'cURL error 28', $text );
			}
			if ( in_array( $state, array( 'not_root', 'file', 'missing' ), true ) ) {
				$this->assertStringContainsString( '<pre id="perfllms-robots-block">' . esc_html( Rules::block( Rules::keys() ) ) . '</pre>', $html, $state );
				$this->assertStringContainsString( 'data-perfllms-copy="perfllms-robots-block" aria-controls="perfllms-robots-block"', $html, $state );
			} else {
				$this->assertStringNotContainsString( 'perfllms-robots-block', $html, $state );
			}
		}
	}

	public function test_no_live_line_when_nothing_is_ticked() {
		$this->assertStringNotContainsString( 'robots.txt: ', $this->text( $this->render() ) );
	}

	public function test_render_makes_no_http_request() {
		$this->store_robots( 'missing' );
		$calls  = 0;
		$filter = static function ( $pre ) use ( &$calls ) {
			++$calls;
			return $pre;
		};
		add_filter( 'pre_http_request', $filter );
		$this->render();
		remove_filter( 'pre_http_request', $filter );
		$this->assertSame( 0, $calls );
	}

	public function test_tab_stays_in_the_query_budget() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		$wpdb->queries = array();
		$this->render();
		$ours = array_filter(
			$wpdb->queries,
			static fn( $q ) => str_contains( (string) $q[2], 'Performant\\LlmsTxt' )
		);
		$this->assertNotEmpty( $ours, 'no query of ours was recorded, so the budget would pass with nothing counted' );
		$this->assertLessThanOrEqual( 8, count( $ours ) );
	}
}
