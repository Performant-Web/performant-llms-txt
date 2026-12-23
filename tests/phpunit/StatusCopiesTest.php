<?php
/**
 * Tests for the status header's Markdown copies lines (SPEC F8, F4).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LiveCheck;
use Performant\LlmsTxt\LlmsTxt\Store;
use Performant\LlmsTxt\Status;
use WP_UnitTestCase;

/**
 * Covers Status with copies on.
 */
class StatusCopiesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Store::OPTION );
		delete_option( State::OPTION );
		delete_option( 'perfllms_llms_on' );
		update_option( 'perfllms_md_on', '1' );
		$this->set_permalink_structure( '/%postname%/' );
	}

	/**
	 * Store live states.
	 *
	 * @param array<string,string> $states Feature to state.
	 */
	private function states( array $states ): void {
		$live = array();
		foreach ( $states as $feature => $state ) {
			$live[ $feature ] = array(
				'state'  => $state,
				'detail' => '404',
				'time'   => 1700000000,
			);
		}
		State::update( array( 'live' => $live ) );
	}

	private function listed(): void {
		self::factory()->post->create( array( 'post_title' => 'Hello' ) );
	}

	private function llms_on( int $total = 3 ): void {
		update_option( 'perfllms_llms_on', '1' );
		Store::replace(
			array(
				'body'   => "# A\n",
				'built'  => 1700000000,
				'total'  => $total,
				'capped' => false,
			)
		);
	}

	public function test_plain_is_red_with_only_copies_on() {
		$this->set_permalink_structure( '' );
		$line = Status::header();
		$this->assertSame( 'red', $line['colour'] );
		$this->assertSame( 'Permalinks are set to Plain, so WordPress never receives requests for llms.txt or .md addresses.', $line['text'] );
	}

	public function test_not_live_copies_are_amber_with_their_fix() {
		$this->listed();
		foreach ( array( 'other', 'not_found', 'failed' ) as $state ) {
			$this->states( array( 'md' => $state ) );
			$line = Status::header();
			$this->assertSame( 'amber', $line['colour'], $state );
			$this->assertSame( 'Markdown copies is not live: ' . LiveCheck::label( $state ) . '.', $line['text'] );
			$this->assertSame( LiveCheck::fix( 'md', $state, '404' ), $line['fix'] );
		}
	}

	public function test_llms_not_live_comes_before_copies_not_live() {
		$this->listed();
		$this->llms_on();
		$this->states(
			array(
				'llms' => 'other',
				'md'   => 'not_found',
			)
		);
		$this->assertStringStartsWith( 'llms.txt is not live', Status::header()['text'] );
	}

	public function test_empty_copies_are_amber_with_the_empty_fix() {
		$line = Status::header();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'Markdown copies are on, but no page is listed.', $line['text'] );
		$this->assertSame( LiveCheck::fix( 'md', 'empty', '' ), $line['fix'] );
	}

	public function test_lists_no_page_comes_before_copies_empty() {
		$this->llms_on( 0 );
		$this->assertSame( 'llms.txt lists no page.', Status::header()['text'] );
	}

	public function test_empty_comes_before_unchecked() {
		$this->llms_on();
		$this->states( array( 'llms' => 'unchecked' ) );
		$this->assertSame( 'Markdown copies are on, but no page is listed.', Status::header()['text'] );
	}

	public function test_unchecked_copies_are_amber() {
		$this->listed();
		$line = Status::header();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'Not checked since the last change.', $line['text'] );
		$this->assertSame( 'Check live files', $line['fix'] );
	}

	public function test_unchecked_copies_hold_back_green_llms() {
		$this->listed();
		$this->llms_on();
		$this->states(
			array(
				'llms' => 'live',
				'md'   => 'unchecked',
			)
		);
		$this->assertSame( 'Not checked since the last change.', Status::header()['text'] );
	}

	public function test_only_copies_live_is_green() {
		$this->listed();
		$this->states( array( 'md' => 'live' ) );
		$line = Status::header();
		$this->assertSame( 'green', $line['colour'] );
		$this->assertSame( 'Markdown copies are live.', $line['text'] );
	}

	public function test_both_live_gives_both_sentences() {
		$this->listed();
		$this->llms_on();
		$this->states(
			array(
				'llms' => 'live',
				'md'   => 'live',
			)
		);
		$this->assertSame( 'llms.txt is live with 3 pages, built ' . wp_date( get_option( 'date_format' ), 1700000000 ) . '. Markdown copies are live.', Status::header()['text'] );
	}

	public function test_copies_off_is_grey() {
		update_option( 'perfllms_md_on', '0' );
		$this->assertSame( 'grey', Status::header()['colour'] );
	}
}
