<?php
/**
 * Tests for Entries (SPEC F10).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Entries;
use Performant\LlmsTxt\LlmsTxt\Builder;
use Performant\LlmsTxt\Admin\Screen;
use WP_UnitTestCase;

/**
 * Covers Entries.
 */
class EntriesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfllms_settings' );
	}

	public function test_a_draft_override_is_kept_and_not_in_the_file() {
		$id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_title'  => 'Secret',
			)
		);
		$this->assertNotWPError( Entries::save( (string) $id, 'Own', '' ) );
		$rows = Screen::entry_rows();
		$this->assertSame( 'status', $rows[0]['reason'] );
		$this->assertStringNotContainsString( 'Own', Builder::build()['body'] );
	}

	public function test_the_five_hundred_first_and_a_501st() {
		$ids  = self::factory()->post->create_many( 501, array( 'post_status' => 'draft' ) );
		$list = array();
		foreach ( array_slice( $ids, 0, 500 ) as $id ) {
			$list[ $id ] = array(
				'title' => 'T',
				'note'  => '',
			);
		}
		Settings::update( array( 'entries' => $list ) );
		$error = Entries::save( (string) $ids[500], 'More', '' );
		$this->assertSame( 'perfllms_entries_full', $error->get_error_code() );
		$this->assertCount( 500, Entries::get() );
		$this->assertNotWPError( Entries::save( (string) $ids[0], 'Again', '' ) );
		$this->assertSame( 'Again', Entries::get()[ $ids[0] ]['title'] );
		$this->assertCount( 500, Entries::get() );
	}

	public function test_lengths_and_empty_are_invalid() {
		$id = self::factory()->post->create();
		$this->assertSame( 'The title can be 200 characters at most.', Entries::save( (string) $id, str_repeat( 'a', 201 ), '' )->get_error_message() );
		$this->assertSame( 'The note can be 300 characters at most.', Entries::save( (string) $id, '', str_repeat( 'a', 301 ) )->get_error_message() );
		$error = Entries::save( (string) $id, ' <i></i> ', '' );
		$this->assertSame( 'perfllms_invalid', $error->get_error_code() );
		$this->assertSame( 'Give a title, a note, or both.', $error->get_error_message() );
		$this->assertSame( array(), Entries::get() );
	}

	public function test_an_unknown_page_makes_no_request() {
		$http = 0;
		add_filter(
			'pre_http_request',
			function ( $pre ) use ( &$http ) {
				++$http;
				return $pre;
			}
		);
		$error = Entries::save( 'https://elsewhere.example/page/', 'T', '' );
		$this->assertSame( 'perfllms_not_found', $error->get_error_code() );
		$this->assertSame( 0, $http );
	}
}
