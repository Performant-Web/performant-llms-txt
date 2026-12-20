<?php
/**
 * Tests for Responder (SPEC F3).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Responder;
use WP_UnitTestCase;

/**
 * Covers Responder::text().
 */
class ResponderTest extends WP_UnitTestCase {

	private const BUILT = 1700000000;

	/**
	 * Build an answer for the body "# A\n".
	 *
	 * @param string               $method  The method.
	 * @param array<string,string> $headers Request headers.
	 * @return array<string,mixed>
	 */
	private function answer( string $method = 'GET', array $headers = array() ): array {
		return Responder::text( "# A\n", 'text/plain; charset=utf-8', 'llms', self::BUILT, null, $method, $headers );
	}

	public function test_etag_is_the_quoted_md5_of_the_body() {
		$answer = $this->answer();
		$this->assertSame( 200, $answer['status'] );
		$this->assertSame( '"' . md5( "# A\n" ) . '"', $answer['headers']['ETag'] );
		$this->assertSame( gmdate( 'D, d M Y H:i:s', self::BUILT ) . ' GMT', $answer['headers']['Last-Modified'] );
		$this->assertSame( "# A\n", $answer['body'] );
		$this->assertArrayNotHasKey( 'Cache-Control', $answer['headers'] );
	}

	public function test_matching_if_none_match_gives_304() {
		$answer = $this->answer( 'GET', array( 'If-None-Match' => '"' . md5( "# A\n" ) . '"' ) );
		$this->assertSame( 304, $answer['status'] );
		$this->assertSame( '', $answer['body'] );
	}

	public function test_non_matching_etag_wins_over_if_modified_since() {
		$answer = $this->answer(
			'GET',
			array(
				'If-None-Match'     => '"other"',
				'If-Modified-Since' => gmdate( 'D, d M Y H:i:s', self::BUILT + 100 ) . ' GMT',
			)
		);
		$this->assertSame( 200, $answer['status'] );
	}

	public function test_if_modified_since_at_build_time_gives_304() {
		$answer = $this->answer( 'GET', array( 'If-Modified-Since' => gmdate( 'D, d M Y H:i:s', self::BUILT ) . ' GMT' ) );
		$this->assertSame( 304, $answer['status'] );
		$older = $this->answer( 'GET', array( 'If-Modified-Since' => gmdate( 'D, d M Y H:i:s', self::BUILT - 5 ) . ' GMT' ) );
		$this->assertSame( 200, $older['status'] );
	}

	public function test_head_has_the_headers_and_no_body() {
		$get  = $this->answer( 'GET' );
		$head = $this->answer( 'HEAD' );
		$this->assertSame( 200, $head['status'] );
		$this->assertSame( $get['headers'], $head['headers'] );
		$this->assertSame( '', $head['body'] );
	}
}
