<?php
/**
 * Tests for the safe HTTP wrapper (CORE C7).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Core;

use Performant\LlmsTxt\Core\Events;
use Performant\LlmsTxt\Core\Http;
use WP_UnitTestCase;

/**
 * Covers retries and logging.
 */
class HttpTest extends WP_UnitTestCase {

	/**
	 * Sleep calls.
	 *
	 * @var int[]
	 */
	private $slept = array();

	public function set_up() {
		parent::set_up();
		delete_option( Events::OPTION );
		$this->slept = array();
		Http::$sleep = function ( $seconds ) {
			$this->slept[] = $seconds;
		};
	}

	public function tear_down() {
		Http::$sleep = 'sleep';
		parent::tear_down();
	}

	/**
	 * Answers every request with a status; returns the counter.
	 *
	 * @param int $code Status.
	 */
	private function answer( int $code ): \ArrayObject {
		$count = new \ArrayObject();
		add_filter(
			'pre_http_request',
			static function () use ( $code, $count ) {
				$count[] = 1;
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => $code,
						'message' => '',
					),
					'cookies'  => array(),
				);
			}
		);
		return $count;
	}

	/**
	 * Arguments with two retries.
	 *
	 * @return array<string,mixed>
	 */
	private function retrying(): array {
		return array(
			'purpose' => 'x',
			'retries' => 2,
		);
	}

	public function test_retries_a_500_with_growing_waits() {
		$count = $this->answer( 500 );
		Http::get( home_url( '/llms.txt' ), $this->retrying() );
		$this->assertCount( 3, $count );
		$this->assertSame( array( 1, 2 ), $this->slept );
		$this->assertCount( 3, Events::recent() );
	}

	public function test_no_retries_means_one_attempt() {
		$count = $this->answer( 500 );
		Http::get( home_url( '/llms.txt' ), array( 'purpose' => 'x' ) );
		$this->assertCount( 1, $count );
		$this->assertSame( array(), $this->slept );
	}

	public function test_a_404_is_not_retried() {
		$count = $this->answer( 404 );
		Http::get( home_url( '/llms.txt' ), $this->retrying() );
		$this->assertCount( 1, $count );
	}
}
