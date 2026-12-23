<?php
/**
 * Tests for LiveCheck's stored states (SPEC F6).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LiveCheck;
use WP_UnitTestCase;

/**
 * Covers LiveCheck::mark_unchecked() and stored().
 */
class LiveCheckTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( State::OPTION );
	}

	public function test_nothing_stored_reads_unchecked() {
		$this->assertSame( 'unchecked', LiveCheck::stored( 'llms' )['state'] );
	}

	public function test_mark_unchecked_replaces_a_stored_state_and_keeps_the_others() {
		State::update(
			array(
				'live' => array(
					'llms' => array(
						'state'  => 'live',
						'detail' => 'ok',
						'time'   => 5,
					),
					'md'   => array(
						'state'  => 'live',
						'detail' => '',
						'time'   => 6,
					),
				),
			)
		);
		LiveCheck::mark_unchecked( 'llms' );
		$llms = LiveCheck::stored( 'llms' );
		$this->assertSame( 'unchecked', $llms['state'] );
		$this->assertSame( '', $llms['detail'] );
		$this->assertGreaterThan( 5, $llms['time'] );
		$this->assertSame( 'live', LiveCheck::stored( 'md' )['state'] );
	}

	public function test_unknown_feature_is_ignored() {
		LiveCheck::mark_unchecked( 'nope' );
		$this->assertNull( State::value( 'live' ) );
	}
}
