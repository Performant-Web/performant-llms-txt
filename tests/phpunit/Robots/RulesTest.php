<?php
/**
 * Tests for the AI bot block in robots.txt (SPEC F5, P7, Must never 2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Robots;

use Performant\LlmsTxt\Bots;
use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Robots\Rules;
use WP_UnitTestCase;

/**
 * Covers Robots\Rules through apply_filters( 'robots_txt', … ) with core's do_robots() output.
 */
class RulesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		Rules::register();
	}

	public function tear_down() {
		remove_filter( 'robots_txt', array( $this, 'add_private' ), 10 );
		parent::tear_down();
	}

	/**
	 * What WordPress's do_robots() prints, with every robots_txt filter applied.
	 */
	private function robots(): string {
		// do_robots() sets a header. PHPUnit has printed by now, and WordPress 6.8 doesn't check headers_sent(); a
		// warning about that one header is not what these tests are about, any other warning still fails the test.
		$previous = set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function ( $level, $message, $file, $line ) use ( &$previous ) {
				if ( false !== strpos( $message, 'headers already sent' ) ) {
					return true;
				}
				return is_callable( $previous ) ? (bool) $previous( $level, $message, $file, $line ) : false;
			},
			E_WARNING
		);
		ob_start();
		try {
			do_robots();
		} finally {
			restore_error_handler();
		}
		return (string) ob_get_clean();
	}

	/**
	 * Core's text with our filter removed.
	 */
	private function without_ours(): string {
		remove_filter( 'robots_txt', array( Rules::class, 'filter' ), Rules::PRIORITY );
		$text = $this->robots();
		Rules::register();
		return $text;
	}

	/**
	 * Another plugin's rule at priority 10.
	 *
	 * @param string $output The text so far.
	 */
	public function add_private( $output ): string {
		return $output . "User-agent: *\nDisallow: /private/\n";
	}

	private function block( array $tokens ): string {
		$lines = '';
		foreach ( $tokens as $token ) {
			$lines .= "User-agent: {$token}\n";
		}
		return "# BEGIN Performant LLMs.txt\n{$lines}Disallow: /\n# END Performant LLMs.txt\n";
	}

	public function test_the_filter_is_hooked_at_99() {
		$this->assertSame( 99, has_filter( 'robots_txt', array( Rules::class, 'filter' ) ) );
	}

	public function test_no_bot_ticked_leaves_the_text_byte_for_byte() {
		$this->assertSame( $this->without_ours(), $this->robots() );
	}

	public function test_two_bots_add_exactly_the_block() {
		Settings::update( array( 'blocked' => array( 'claudebot', 'gptbot' ) ) );
		$before = $this->without_ours();
		$this->assertSame( rtrim( $before, "\r\n" ) . "\n\n" . $this->block( array( 'GPTBot', 'ClaudeBot' ) ), $this->robots() );
	}

	public function test_all_17_in_order_and_never_a_search_engine_or_star() {
		Settings::update( array( 'blocked' => array_reverse( Bots::keys() ) ) );
		$text = $this->robots();
		$this->assertSame( 1, preg_match( '/# BEGIN Performant LLMs\.txt\n(.*)# END/s', $text, $match ) );
		preg_match_all( '/^User-agent: (.+)$/m', $match[1], $agents );
		$this->assertCount( 17, $agents[1] );
		$this->assertSame( array_column( Bots::LIST, 'token' ), $agents[1] );
		$this->assertSame( 1, substr_count( $match[1], "Disallow: /\n" ) );
		foreach ( array( '*', 'Googlebot', 'Bingbot', 'Applebot' ) as $never ) {
			$this->assertNotContains( $never, $agents[1] );
		}
		$this->assertContains( 'Applebot-Extended', $agents[1] );
	}

	public function test_another_plugins_rule_is_kept_before_the_block() {
		add_filter( 'robots_txt', array( $this, 'add_private' ), 10 );
		Settings::update( array( 'blocked' => array( 'gptbot' ) ) );
		$before = $this->without_ours();
		$this->assertStringContainsString( "User-agent: *\nDisallow: /private/\n", $before );
		$this->assertSame( rtrim( $before, "\r\n" ) . "\n\n" . $this->block( array( 'GPTBot' ) ), $this->robots() );
	}

	public function test_empty_text_and_a_discouraged_site_follow_the_same_rule() {
		Settings::update( array( 'blocked' => array( 'gptbot' ) ) );
		$this->assertSame( "\n\n" . $this->block( array( 'GPTBot' ) ), Rules::filter( '', '0' ) );
	}

	public function test_a_stored_key_no_longer_listed_is_ignored() {
		update_option( Settings::OPTION, wp_json_encode( array( 'blocked' => array( 'gone', 'gptbot' ) ) ) );
		$this->assertSame( array( 'gptbot' ), Rules::keys() );
	}

	public function test_the_block_costs_at_most_one_query() {
		Settings::update( array( 'blocked' => array( 'gptbot' ) ) );
		$base = $this->without_ours();
		wp_cache_delete( Settings::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		global $wpdb;
		$before = $wpdb->num_queries;
		$out    = apply_filters( 'robots_txt', $base, '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's hook.
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
		$this->assertStringContainsString( 'User-agent: GPTBot', $out );
	}

	public function test_block_is_the_documented_text() {
		$this->assertSame(
			"# BEGIN Performant LLMs.txt\nUser-agent: GPTBot\nUser-agent: ClaudeBot\nDisallow: /\n# END Performant LLMs.txt\n",
			Rules::block( array( 'gptbot', 'claudebot' ) )
		);
	}
}
