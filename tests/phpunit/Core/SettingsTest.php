<?php
/**
 * Tests for the settings store.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\Core;

use Performant\LlmsTxt\Core\Settings;
use WP_UnitTestCase;

/**
 * Covers Core\Settings.
 */
class SettingsTest extends WP_UnitTestCase {

	public function test_defaults_when_nothing_is_stored() {
		delete_option( 'perfllms_settings' );
		$this->assertSame(
			array(
				'types'       => array( 'page', 'post' ),
				'per_section' => 100,
				'summary'     => '',
				'left_out'    => array(),
				'entries'     => array(),
				'sections'    => array(),
				'archives'    => array(
					'on'           => false,
					'taxonomies'   => array(),
					'per_taxonomy' => 50,
					'posts_page'   => false,
				),
				'full'        => 'off',
				'blocked'     => array(),
				'keep_data'   => false,
			),
			Settings::get()
		);
	}

	public function test_update_stores_a_json_object_not_autoloaded() {
		$saved = Settings::update( array( 'types' => array( 'page' ) ) );
		$this->assertSame( array( 'page' ), $saved['types'] );
		$this->assertIsObject( json_decode( get_option( 'perfllms_settings' ) ) );
		$this->assertArrayNotHasKey( 'perfllms_settings', wp_load_alloptions( true ) );
		$this->assertSame( array( 'page' ), Settings::value( 'types' ) );
	}

	/**
	 * A refused change stores nothing.
	 *
	 * @dataProvider bad_values
	 * @param array<string,mixed> $bad A refused change.
	 */
	public function test_refusals_store_nothing( array $bad ) {
		register_post_type( 'perfllms_private', array( 'public' => false ) );
		Settings::update( array( 'per_section' => 50 ) );
		$before = get_option( 'perfllms_settings' );

		$result = Settings::update( $bad + array( 'summary' => 'fine' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'perfllms_invalid', $result->get_error_code() );
		$this->assertSame( array( 'status' => 400 ), $result->get_error_data() );
		$this->assertSame( $before, get_option( 'perfllms_settings' ) );
	}

	/**
	 * Refused changes.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	public function bad_values(): array {
		return array(
			'unknown type'     => array( array( 'types' => array( 'nope' ) ) ),
			'attachment'       => array( array( 'types' => array( 'attachment' ) ) ),
			'non-public type'  => array( array( 'types' => array( 'perfllms_private' ) ) ),
			'per_section 0'    => array( array( 'per_section' => 0 ) ),
			'per_section 1001' => array( array( 'per_section' => 1001 ) ),
			'long summary'     => array( array( 'summary' => str_repeat( 'é', 301 ) ) ),
			'bad left_out'     => array( array( 'left_out' => array( 0 ) ) ),
			'bad blocked'      => array( array( 'blocked' => array( 5 ) ) ),
			'bad keep_data'    => array( array( 'keep_data' => 'yes' ) ),
		);
	}

	public function test_message_names_the_type() {
		$result = Settings::update( array( 'types' => array( 'nope' ) ) );
		$this->assertSame( '“nope” is not a public post type.', $result->get_error_message() );
	}

	public function test_empty_types_is_stored() {
		Settings::update( array( 'types' => array() ) );
		$this->assertSame( array(), Settings::value( 'types' ) );
	}

	public function test_summary_loses_tags() {
		Settings::update( array( 'summary' => 'Hello <b>world</b>' ) );
		$this->assertSame( 'Hello world', Settings::value( 'summary' ) );
	}

	public function test_lists_drop_duplicates_and_keep_order() {
		Settings::update(
			array(
				'left_out' => array( 5, 3, 5 ),
				'blocked'  => array( 'claudebot', 'gptbot', 'claudebot' ),
			)
		);
		$this->assertSame( array( 5, 3 ), Settings::value( 'left_out' ) );
		$this->assertSame( array( 'gptbot', 'claudebot' ), Settings::value( 'blocked' ) );
	}

	public function test_an_unknown_bot_is_a_wp_error_and_nothing_is_stored() {
		delete_option( 'perfllms_settings' );
		$result = Settings::update( array( 'blocked' => array( 'nope' ) ) );
		$this->assertWPError( $result );
		$this->assertSame( 'perfllms_unknown_bot', $result->get_error_code() );
		$this->assertFalse( get_option( 'perfllms_settings' ) );
	}

	public function test_unknown_keys_are_ignored() {
		$saved = Settings::update( array( 'bogus' => 1 ) );
		$this->assertArrayNotHasKey( 'bogus', $saved );
	}

	public function test_invalid_json_reads_as_defaults() {
		update_option( 'perfllms_settings', '{not json', false );
		$this->assertSame( Settings::defaults(), Settings::get() );
	}

	public function test_a_bad_stored_value_reads_as_its_default() {
		update_option( 'perfllms_settings', '{"per_section":"abc","summary":"Hi","extra":1}', false );
		$settings = Settings::get();
		$this->assertSame( 100, $settings['per_section'] );
		$this->assertSame( 'Hi', $settings['summary'] );
		$this->assertArrayNotHasKey( 'extra', $settings );
	}
}
