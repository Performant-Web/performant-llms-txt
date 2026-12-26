<?php
/**
 * Tests for the hand-written sections' checks (SPEC F11).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Sections;
use WP_UnitTestCase;

/**
 * Covers Sections::sanitize() and save().
 */
class SectionsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	private function one( array $link = array(), string $heading = 'Elsewhere' ): array {
		return array(
			array(
				'heading' => $heading,
				'links'   => array(
					$link + array(
						'title' => 'Docs',
						'url'   => 'https://docs.example.org/',
						'note'  => '',
					),
				),
			),
		);
	}

	private function assert_refused( $result, string $field ): void {
		$this->assertWPError( $result );
		$this->assertSame( 'perfllms_invalid', $result->get_error_code() );
		$this->assertSame( $field, $result->get_error_data()['field'] );
		$this->assertSame( array(), Sections::get(), 'nothing was stored' );
	}

	public function test_a_valid_list_is_stored_in_order() {
		$saved = Sections::save( $this->one( array( 'note' => ' The  manual ' ) ) );
		$this->assertSame( 'The manual', $saved[0]['links'][0]['note'] );
		$this->assertSame( $saved, Sections::get() );
	}

	/**
	 * A refused address names its field and stores nothing.
	 *
	 * @dataProvider bad_urls
	 * @param string $url The address.
	 */
	public function test_bad_addresses_are_refused( string $url ) {
		$this->assert_refused( Sections::save( $this->one( array( 'url' => $url ) ) ), 'sections[0].links[0].url' );
	}

	public static function bad_urls(): array {
		return array(
			'javascript' => array( 'javascript:alert(1)' ),
			'data'       => array( 'data:text/plain,x' ),
			'relative'   => array( '/relative/' ),
			'no host'    => array( 'https://' ),
		);
	}

	public function test_too_many_sections_or_links() {
		$six = array_fill( 0, 6, $this->one()[0] );
		$this->assert_refused( Sections::save( $six ), 'sections' );
		$links = array_fill( 0, 51, $this->one()[0]['links'][0] );
		$this->assert_refused(
			Sections::save(
				array(
					array(
						'heading' => 'H',
						'links'   => $links,
					),
				)
			),
			'sections[0].links'
		);
	}

	public function test_text_limits() {
		$this->assert_refused( Sections::save( $this->one( array(), '' ) ), 'sections[0].heading' );
		$this->assert_refused( Sections::save( $this->one( array( 'title' => str_repeat( 'a', 201 ) ) ) ), 'sections[0].links[0].title' );
		$this->assert_refused( Sections::save( $this->one( array( 'note' => str_repeat( 'a', 301 ) ) ) ), 'sections[0].links[0].note' );
	}

	public function test_the_message_names_the_place() {
		$result = Sections::save( $this->one( array( 'url' => '/x' ) ) );
		$this->assertStringContainsString( 'Section 1, link 1', $result->get_error_message() );
	}
}
