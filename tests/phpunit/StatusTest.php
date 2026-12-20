<?php
/**
 * Tests for the status header's milestone-1 lines (SPEC F8).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LlmsTxt\Store;
use Performant\LlmsTxt\Status;
use WP_UnitTestCase;

/**
 * Covers Status.
 */
class StatusTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Store::OPTION );
		delete_option( State::OPTION );
		remove_all_filters( 'perfllms_max_links' );
	}

	public function test_fresh_state_is_grey() {
		$line = Status::header();
		$this->assertSame( 'grey', $line['colour'] );
		$this->assertSame( 'Nothing is published yet. Build a preview of llms.txt, or choose which AI bots may crawl.', $line['text'] );
		$this->assertSame( '', $line['fix'] );
		$this->assertSame( '', $line['guide'] );
	}

	public function test_table_error_is_red_with_the_database_error() {
		State::update( array( 'table_error' => 'Table is full' ) );
		$line = Status::header();
		$this->assertSame( 'red', $line['colour'] );
		$this->assertSame( "The plugin's table could not be created: Table is full. Reads are not counted; everything else works.", $line['text'] );
		$this->assertSame( '', $line['fix'] );
	}

	public function test_build_error_is_amber_and_the_earlier_file_stays() {
		State::update( array( 'build_error' => 'boom' ) );
		$line = Status::header();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'The last rebuild failed: boom. The earlier file is still in place.', $line['text'] );
		$this->assertSame( '', $line['fix'] );
	}

	public function test_build_error_on_a_held_file_says_llms_txt_is_not_answering() {
		State::update( array( 'build_error' => 'boom' ) );
		update_option(
			Store::OPTION,
			array(
				'body'   => "# A\n",
				'built'  => 1700000000,
				'types'  => array( 'post' => 1 ),
				'total'  => 1,
				'capped' => false,
				'copies' => false,
				'held'   => true,
			),
			false
		);
		$line = Status::header();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'The last rebuild failed: boom. llms.txt is not answering until a rebuild succeeds.', $line['text'] );
	}

	public function test_capped_file_is_amber_with_the_cap_and_its_fix() {
		Store::replace(
			array(
				'body'   => "# A\n",
				'built'  => 1700000000,
				'types'  => array( 'post' => 3 ),
				'total'  => 3,
				'capped' => true,
				'copies' => false,
			)
		);
		$line = Status::header();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'llms.txt is at its limit of 2000 links, so some pages may not be listed.', $line['text'] );
		$this->assertSame( 'Lower “Links per section”, choose fewer post types, or raise the limit with the perfllms_max_links filter.', $line['fix'] );
	}

	public function test_cap_text_follows_the_max_links_filter() {
		add_filter( 'perfllms_max_links', static fn() => 20 );
		Store::replace(
			array(
				'body'   => "# A\n",
				'built'  => 1700000000,
				'types'  => array( 'post' => 3 ),
				'total'  => 3,
				'capped' => true,
				'copies' => false,
			)
		);
		$this->assertStringContainsString( 'limit of 20 links', Status::header()['text'] );
	}

	public function test_red_table_line_wins_over_a_build_error() {
		State::update(
			array(
				'table_error' => 'no table',
				'build_error' => 'boom',
			)
		);
		$this->assertSame( 'red', Status::header()['colour'] );
	}

	public function test_build_error_wins_over_a_capped_file() {
		State::update( array( 'build_error' => 'boom' ) );
		Store::replace(
			array(
				'body'   => "# A\n",
				'built'  => 1700000000,
				'types'  => array( 'post' => 3 ),
				'total'  => 3,
				'capped' => true,
				'copies' => false,
			)
		);
		$this->assertSame( 'The last rebuild failed: boom. The earlier file is still in place.', Status::header()['text'] );
	}

	public function test_every_guide_is_on_performantweb() {
		$this->assertIsArray( Status::GUIDES );
		foreach ( Status::GUIDES as $url ) {
			$this->assertSame( 'performantweb.com', wp_parse_url( $url, PHP_URL_HOST ) );
		}
	}
}
