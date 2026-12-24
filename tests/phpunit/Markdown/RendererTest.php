<?php
/**
 * Tests for Markdown\Renderer (SPEC F4).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Markdown;

require_once dirname( __DIR__, 3 ) . '/tests/e2e/fixtures/llms-lab.php';

use Performant\LlmsTxt\Markdown\Renderer;
use WP_UnitTestCase;

/**
 * Covers Renderer::copy().
 */
class RendererTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function test_hello_world_copy_is_exact() {
		$id = self::factory()->post->create(
			array(
				'post_name'    => 'hello-world',
				'post_title'   => 'Hello world',
				'post_content' => '<h2>Hi</h2><p>A <strong>bold</strong> <a href="/about/">link</a>.</p>',
			)
		);
		$this->assertSame(
			"# Hello world\n\nSource: " . get_permalink( $id ) . "\n\n## Hi\n\nA **bold** [link](" . home_url( '/about/' ) . ").\n",
			Renderer::copy( get_post( $id ) )
		);
	}

	public function test_members_only_content_is_hidden_from_an_administrator() {
		$ids = perfllms_lab_seed();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$copy = Renderer::copy( get_post( $ids['lab-members'] ) );
		$this->assertStringContainsString( 'Members only', $copy );
		$this->assertStringNotContainsString( 'Lab members text', $copy );
	}

	public function test_a_huge_page_is_cut_with_the_stop_line() {
		$id   = self::factory()->post->create( array( 'post_content' => str_repeat( "<p>word word word</p>\n", intdiv( 4 * 1024 * 1024, 22 ) ) ) );
		$copy = Renderer::copy( get_post( $id ) );
		$this->assertStringEndsWith( "\n\n(This copy stops here. The page is longer.)\n", $copy );
		$this->assertLessThan( Renderer::MAX_BYTES + 1000, strlen( $copy ) );
	}

	/**
	 * The cut is on the HTML: exactly MAX_BYTES of it reach the converter, so exactly that many whole 17-byte units survive.
	 */
	public function test_the_cut_keeps_exactly_max_bytes_of_html() {
		$unit = '<p>abcdefghij</p>'; // 17 bytes; 4 MB is not a multiple of it, so the page is about 4 MB.
		$html = str_repeat( $unit, intdiv( 4 * 1024 * 1024, strlen( $unit ) ) );
		add_filter( 'the_content', static fn() => $html, PHP_INT_MAX );
		$id   = self::factory()->post->create();
		$copy = Renderer::copy( get_post( $id ) );
		$this->assertSame( intdiv( Renderer::MAX_BYTES, strlen( $unit ) ), substr_count( $copy, 'abcdefghij' ) );
		$this->assertStringEndsWith( "\n\n(This copy stops here. The page is longer.)\n", $copy );
	}

	public function test_an_empty_page_is_the_title_and_source_only() {
		$id = self::factory()->post->create(
			array(
				'post_title'   => 'Empty',
				'post_content' => '',
			)
		);
		$this->assertSame( "# Empty\n\nSource: " . get_permalink( $id ) . "\n", Renderer::copy( get_post( $id ) ) );
	}

	public function test_a_two_page_post_gives_both_pages() {
		$id   = self::factory()->post->create( array( 'post_content' => "First part\n<!--nextpage-->\nSecond part" ) );
		$copy = Renderer::copy( get_post( $id ) );
		$this->assertStringContainsString( 'First part', $copy );
		$this->assertStringContainsString( 'Second part', $copy );
	}
}
