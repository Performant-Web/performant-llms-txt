<?php
/**
 * Tests for the status header's milestone-1 lines (SPEC F8).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LiveCheck;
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
		delete_option( 'perfllms_llms_on' );
		delete_option( 'perfllms_md_on' );
		remove_all_filters( 'perfllms_max_links' );
		update_option( 'perfllms_full_on', '0' );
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

	private function on( int $total = 2 ): void {
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'perfllms_llms_on', '1' );
		Store::replace(
			array(
				'body'  => '# S',
				'total' => $total,
			)
		);
	}

	public function test_plain_permalinks_line_is_red_and_outranks_a_failed_build() {
		$this->on();
		$this->set_permalink_structure( '' );
		State::update( array( 'build_error' => 'boom' ) );
		$line = Status::header();
		$this->assertSame( 'red', $line['colour'] );
		$this->assertSame( 'Permalinks are set to Plain, so WordPress never receives requests for llms.txt or .md addresses.', $line['text'] );
		$this->assertSame( 'Settings → Permalinks: choose any structure other than Plain', $line['fix'] );
	}

	public function test_lists_no_page_is_amber_and_outranks_unchecked() {
		$this->on( 0 );
		$line = Status::header();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'llms.txt lists no page.', $line['text'] );
		$this->assertSame( 'Choose post types on this tab, or publish a page.', $line['fix'] );
	}

	public function test_unchecked_is_amber() {
		$this->on();
		$line = Status::header();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'Not checked since the last change.', $line['text'] );
		$this->assertSame( 'Check live files', $line['fix'] );
	}

	public function test_with_llms_off_neither_line_shows_and_the_header_is_grey() {
		$this->on( 0 );
		update_option( 'perfllms_llms_on', '0' );
		$this->assertSame( 'grey', Status::header()['colour'] );
		$this->set_permalink_structure( '' );
		$this->assertSame( 'grey', Status::header()['colour'] );
	}

	/**
	 * Store a three-page file and a live state for llms.txt.
	 *
	 * @param string $state  The stored state.
	 * @param bool   $capped Whether the file is capped.
	 */
	private function live_as( string $state, bool $capped = false ): void {
		update_option( 'perfllms_llms_on', '1' );
		$this->set_permalink_structure( '/%postname%/' );
		Store::replace(
			array(
				'body'   => "# A\n",
				'built'  => 1700000000,
				'types'  => array( 'post' => 3 ),
				'total'  => 3,
				'capped' => $capped,
				'copies' => false,
			)
		);
		State::update(
			array(
				'live' => array(
					'llms' => array(
						'state'  => $state,
						'detail' => '404',
						'time'   => 1700000000,
					),
				),
			)
		);
	}

	public function test_not_live_states_are_amber_with_their_fix() {
		foreach ( array( 'file', 'other', 'not_found', 'failed' ) as $state ) {
			$this->live_as( $state );
			$line = Status::header();
			$this->assertSame( 'amber', $line['colour'], $state );
			$this->assertSame( 'llms.txt is not live: ' . LiveCheck::label( $state ) . '.', $line['text'] );
			$this->assertSame( LiveCheck::fix( 'llms', $state, '404' ), $line['fix'] );
			$this->assertNotSame( '', $line['fix'] );
		}
	}

	public function test_not_live_ranks_below_build_failed_and_above_the_cap() {
		$this->live_as( 'not_found', true );
		$this->assertStringStartsWith( 'llms.txt is not live', Status::header()['text'] );
		State::update( array( 'build_error' => 'boom' ) );
		$this->assertStringStartsWith( 'The last rebuild failed', Status::header()['text'] );
	}

	public function test_live_is_green_with_pages_and_date() {
		$this->live_as( 'live' );
		$line = Status::header();
		$this->assertSame( 'green', $line['colour'] );
		$this->assertSame( 'llms.txt is live with 3 pages, built ' . wp_date( get_option( 'date_format' ), 1700000000 ) . '.', $line['text'] );
		$this->assertSame( '', $line['fix'] );
	}

	public function test_unchecked_still_wins_over_green() {
		$this->live_as( 'unchecked' );
		$this->assertSame( 'Not checked since the last change.', Status::header()['text'] );
	}

	private function bots_only( string $state, array $blocked = array( 'gptbot' ) ): void {
		delete_option( 'perfllms_llms_on' );
		delete_option( 'perfllms_md_on' );
		\Performant\LlmsTxt\Core\Settings::update( array( 'blocked' => $blocked ) );
		State::update(
			array(
				'live' => array(
					'robots' => array(
						'state'  => $state,
						'detail' => '',
						'time'   => 1700000000,
					),
				),
			)
		);
	}

	public function test_bot_rules_not_live_are_amber_with_their_fix() {
		foreach ( array( 'failed', 'not_root', 'file', 'missing' ) as $state ) {
			$this->bots_only( $state );
			$line = Status::header();
			$this->assertSame( 'amber', $line['colour'], $state );
			$this->assertSame( 'The AI bot rules is not live: ' . LiveCheck::label( $state ) . '.', $line['text'] );
			$this->assertStringContainsString( LiveCheck::states()['robots']['fix'], $line['fix'] );
			$this->assertSame( 'failed' !== $state, str_ends_with( $line['fix'], 'See the AI bots tab.' ), $state );
		}
	}

	public function test_llms_not_live_wins_over_bot_rules() {
		$this->bots_only( 'missing' );
		$this->live_as( 'not_found' );
		$this->assertStringStartsWith( 'llms.txt is not live', Status::header()['text'] );
	}

	public function test_unchecked_bot_rules_are_amber() {
		$this->bots_only( 'unchecked' );
		$this->assertSame( 'Not checked since the last change.', Status::header()['text'] );
		$this->assertSame( 'amber', Status::header()['colour'] );
	}

	public function test_live_bot_rules_are_green_with_the_count() {
		$this->bots_only( 'live', array( 'gptbot', 'claudebot' ) );
		$this->assertSame( 'green', Status::header()['colour'] );
		$this->assertStringContainsString( '2 AI bots are asked to stay away.', Status::header()['text'] );
		$this->bots_only( 'live' );
		$this->assertStringContainsString( '1 AI bot is asked to stay away.', Status::header()['text'] );
	}

	public function test_no_bot_sentence_when_nothing_is_ticked() {
		$this->bots_only( 'live', array() );
		$this->assertStringNotContainsString( 'stay away', Status::header()['text'] );
	}

	public function test_header_has_a_key() {
		$this->assertSame( 'nothing', Status::header()['key'] );
		State::update( array( 'build_error' => 'boom' ) );
		$this->assertSame( 'build_failed', Status::header()['key'] );
	}

	public function test_diagnostics_on_a_fresh_site() {
		$d = Status\Fields::diagnostics();
		$this->assertSame( 'off', $d['llms.txt'] );
		$this->assertSame( 'off, never', $d['Live llms'] );
		$this->assertSame( 'no file built', $d['File'] );
		$this->assertSame( 'none', $d['Ticked bots'] );
		$this->assertSame( '0', $d['Left-out pages'] );
		$this->assertSame( 'no', $d['Summary set'] );
		$this->assertSame( 'grey nothing', $d['Status'] );
	}

	public function test_diagnostics_with_a_built_file_and_settings_holds_no_private_text() {
		$dir = trailingslashit( get_temp_dir() ) . 'perfllms-diag-' . wp_generate_password( 6, false );
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/llms.txt', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		add_filter( 'perfllms_site_folder', static fn() => $dir );
		$title = self::factory()->post->create( array( 'post_title' => 'Secret Title Zebra' ) );
		update_option( 'perfllms_llms_on', '1' );
		update_option(
			Store::OPTION,
			array(
				'body'   => "# A\n",
				'built'  => 1700000000,
				'total'  => 7,
				'capped' => false,
			)
		);
		Settings::update(
			array(
				'blocked'  => array( 'gptbot', 'claudebot' ),
				'summary'  => 'Hidden summary words',
				'left_out' => array( $title, $title + 1 ),
			)
		);
		$d = Status\Fields::diagnostics();
		$this->assertSame( '7', $d['File entries'] );
		$this->assertSame( '2023-11-14T22:13:20Z', $d['File built UTC'] );
		$this->assertSame( 'no', $d['File cap reached'] );
		$this->assertSame( 'gptbot, claudebot', $d['Ticked bots'] );
		$this->assertSame( 'yes', $d['Summary set'] );
		$this->assertSame( 'yes', $d['llms.txt in site folder'] );
		$this->assertSame( 'no', $d['robots.txt in site folder'] );
		$block = Status\Fields::diagnostics_text();
		$this->assertStringNotContainsString( 'Zebra', $block );
		$this->assertStringNotContainsString( $dir, $block );
		$this->assertStringNotContainsString( 'Hidden summary', $block );
		// Only the home URL's host may appear in the block (issue #93 acceptance criteria).
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		preg_match_all( '#https?://[^\s/]*#', $block, $urls );
		$this->assertNotEmpty( $urls[0] );
		foreach ( $urls[0] as $url ) {
			$this->assertSame( $host, wp_parse_url( $url, PHP_URL_HOST ) );
		}
		wp_delete_file( $dir . '/llms.txt' );
		$this->assertTrue( rmdir( $dir ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	public function test_a_table_error_shows_and_makes_no_count_query() {
		State::update( array( 'table_error' => 'Table is full' ) );
		$seen = array();
		add_filter(
			'query',
			static function ( $sql ) use ( &$seen ) {
				$seen[] = $sql;
				return $sql;
			}
		);
		$this->assertSame( 'table missing: Table is full', Status\Fields::diagnostics()['Read rows'] );
		foreach ( $seen as $sql ) {
			$this->assertStringNotContainsString( 'COUNT(*)', $sql );
		}
	}

	public function test_debug_information_adds_our_section_only() {
		$info = Status\Fields::debug_information( array( 'wp-core' => array( 'label' => 'WordPress' ) ) );
		$this->assertSame( array( 'wp-core', 'performant-llms-txt' ), array_keys( $info ) );
		$this->assertSame( 'WordPress', $info['wp-core']['label'] );
		$this->assertSame( 'Performant LLMs.txt', $info['performant-llms-txt']['label'] );
		$this->assertNotEmpty( $info['performant-llms-txt']['fields'] );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_seo_plugin_field_says_when_a_value_is_not_understood() {
		define( 'SEOPRESS_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		update_option( 'seopress_titles_option_name', 'broken' );
		$fields = \Performant\LlmsTxt\Status\Fields::diagnostics();
		$this->assertSame( 'seopress (detected, value not understood)', $fields['SEO plugin'] );
	}

	public function test_full_text_at_its_limit_is_amber_below_the_cap_line() {
		Store::replace_full(
			array(
				'body'   => "# A\n",
				'capped' => true,
			)
		);
		$line = Status::header();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'llms-full.txt is at its limit of 1 MB, so some pages are not in it.', $line['text'] );
		$this->assertSame( 'Choose fewer post types or lower Links per section, or raise the limit with the perfllms_max_full_bytes filter.', $line['fix'] );
		Store::replace(
			array(
				'body'   => '# A',
				'capped' => true,
			)
		);
		$this->assertSame( 'cap', Status::header()['key'] );
	}

	public function test_full_on_with_plain_permalinks_is_amber() {
		$this->set_permalink_structure( '' );
		update_option( 'perfllms_full_on', '1' );
		$line = Status::header();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'llms-full.txt needs permalinks other than Plain.', $line['text'] );
		$this->assertSame( 'Settings → Permalinks: choose any structure other than Plain', $line['fix'] );
		$this->assertSame( 'full_plain', $line['key'] );
	}

	private function full_as( string $state ): void {
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'perfllms_full_on', '1' );
		Store::replace_full(
			array(
				'body'  => "# A\n",
				'pages' => 3,
			)
		);
		$live         = (array) State::value( 'live', array() );
		$live['full'] = array(
			'state'  => $state,
			'detail' => '',
			'time'   => 1700000000,
		);
		State::update( array( 'live' => $live ) );
	}

	public function test_full_not_live_is_amber_with_its_fix() {
		$this->live_as( 'live' );
		$this->full_as( 'other' );
		$line = Status::header();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'llms-full.txt is not live: ' . LiveCheck::label( 'other' ) . '.', $line['text'] );
		$this->assertSame( LiveCheck::fix( 'full', 'other', '' ), $line['fix'] );
		$this->assertNotSame( '', $line['fix'] );
	}

	public function test_llms_not_live_wins_over_full_not_live() {
		$this->live_as( 'not_found' );
		$this->full_as( 'other' );
		$this->assertStringStartsWith( 'llms.txt is not live', Status::header()['text'] );
	}

	public function test_everything_live_including_full_is_green_with_both_sentences() {
		$this->live_as( 'live' );
		$this->full_as( 'live' );
		$line = Status::header();
		$this->assertSame( 'green', $line['colour'] );
		$this->assertStringContainsString( 'llms.txt is live with 3 pages', $line['text'] );
		$this->assertStringContainsString( 'llms-full.txt is published with 3 pages', $line['text'] );
	}

	public function test_full_on_and_unchecked_is_the_unchecked_line() {
		$this->live_as( 'live' );
		$this->full_as( 'unchecked' );
		$line = Status::header();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'Not checked since the last change.', $line['text'] );
	}

	public function test_diagnostics_have_the_full_switch_and_its_live_state() {
		$this->full_as( 'live' );
		$d = Status\Fields::diagnostics();
		$this->assertSame( 'on', $d['llms-full.txt'] );
		$this->assertSame( 'live, 2023-11-14T22:13:20Z', $d['Live full'] );
	}

	public function test_full_on_and_built_is_a_green_sentence() {
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'perfllms_full_on', '1' );
		State::update(
			array(
				'live' => array(
					'full' => array(
						'state'  => 'live',
						'detail' => '',
						'time'   => 1700000000,
					),
				),
			)
		);
		Store::replace_full(
			array(
				'body'  => "# A\n",
				'pages' => 3,
			)
		);
		$line = Status::header();
		$this->assertSame( 'green', $line['colour'] );
		$this->assertSame( 'live', $line['key'] );
		$this->assertSame( 'llms-full.txt is published with 3 pages, built ' . wp_date( (string) get_option( 'date_format' ), time() ) . '.', $line['text'] );
	}
}
