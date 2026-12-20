<?php
/**
 * Tests for Markdown\Converter (SPEC F4).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Markdown;

use Performant\LlmsTxt\Markdown\Converter;
use WP_UnitTestCase;

/**
 * Covers Converter::convert() and Converter::text().
 */
class ConverterTest extends WP_UnitTestCase {

	private const BASE = 'https://example.test/hello-world/';

	/**
	 * Every fixture pair.
	 *
	 * @return array<string,array{string,string}>
	 */
	public static function fixtures(): array {
		$out   = array();
		$files = glob( dirname( __DIR__, 2 ) . '/fixtures/markdown/*.html' );
		sort( $files );
		foreach ( $files as $file ) {
			$out[ basename( $file, '.html' ) ] = array( $file, substr( $file, 0, -5 ) . '.md' );
		}
		return $out;
	}

	/**
	 * A fixture converts to exactly its Markdown.
	 *
	 * @dataProvider fixtures
	 * @param string $html_file The .html file.
	 * @param string $md_file   The .md file.
	 */
	public function test_fixture( string $html_file, string $md_file ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		$this->assertSame( file_get_contents( $md_file ), Converter::convert( file_get_contents( $html_file ), self::BASE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * SPEC F4's first criterion, the content part.
	 */
	public function test_heading_paragraph_and_link(): void {
		$this->assertSame(
			"## Hi\n\nA **bold** [link](https://example.test/about/).\n",
			Converter::convert( '<h2>Hi</h2><p>A <strong>bold</strong> <a href="/about/">link</a>.</p>', self::BASE )
		);
	}

	/**
	 * Scripts and unsafe links leave nothing behind.
	 */
	public function test_unsafe_content_is_dropped(): void {
		$out = Converter::convert( '<script>alert(1)</script><a href="javascript:alert(1)">x</a><a href=" JavaScript:alert(1)">y</a>', self::BASE );
		$this->assertStringNotContainsStringIgnoringCase( 'alert', $out );
		$this->assertStringNotContainsStringIgnoringCase( 'javascript:', $out );
		$this->assertSame( '', Converter::convert( '<img src="data:image/gif;base64,AA" alt="x">', self::BASE ) );
	}

	/**
	 * Text that looks like a list item is escaped.
	 */
	public function test_numbered_text_is_escaped(): void {
		$this->assertSame( "1\\. not a list\n", Converter::convert( '<p>1. not a list</p>', self::BASE ) );
		$this->assertSame( '', Converter::convert( '', self::BASE ) );
		$this->assertSame( '1\\. a \\*b\\*', Converter::text( "1. a  *b*\n" ) );
	}

	/**
	 * An incomplete token at the end is dropped.
	 */
	public function test_incomplete_tag_is_dropped(): void {
		$this->assertSame( "Hello\n", Converter::convert( '<p>Hello</p><p class="x', self::BASE ) );
	}
}
