<?php
/**
 * Tests for the llms.txt text (SPEC F2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\LlmsTxt;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Entries;
use Performant\LlmsTxt\LlmsTxt\Builder;
use WP_UnitTestCase;

/**
 * Covers Builder.
 */
class BuilderTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfllms_settings' );
		delete_option( 'perfllms_md_on' );
		update_option( 'blogname', 'Example' );
		update_option( 'blogdescription', 'Just another site' );
		$this->set_permalink_structure( '/%postname%/' );
	}

	private function make( string $type, string $title, string $modified, array $extra = array() ): int {
		return self::factory()->post->create(
			$extra + array(
				'post_type'         => $type,
				'post_title'        => $title,
				'post_name'         => sanitize_title( $title ),
				'post_status'       => 'publish',
				'post_excerpt'      => '',
				'post_date'         => $modified,
				'post_date_gmt'     => $modified,
				'post_modified'     => $modified,
				'post_modified_gmt' => $modified,
			)
		);
	}

	private function many( string $type, int $n, string $prefix ): void {
		for ( $i = 1; $i <= $n; $i++ ) {
			$this->make( $type, $prefix . $i, gmdate( 'Y-m-d H:i:s', 1700000000 + $i * 60 ) );
		}
	}

	private function lines( string $body ): array {
		return array_values( array_filter( explode( "\n", $body ), static fn( $l ) => str_starts_with( $l, '- ' ) ) );
	}

	public function test_the_example_site_byte_for_byte() {
		$this->make( 'page', 'About', '2026-01-02 00:00:00' );
		$this->make( 'page', 'Contact', '2026-01-01 00:00:00', array( 'post_excerpt' => 'How to reach us' ) );
		$this->make( 'post', 'Hello world', '2026-01-03 00:00:00' );
		$home = untrailingslashit( home_url() );
		$this->assertSame(
			"# Example\n\n> Just another site\n\n## Pages\n\n- [About]($home/about/)\n- [Contact]($home/contact/): How to reach us\n\n## Posts\n\n- [Hello world]($home/hello-world/)\n",
			Builder::build()['body']
		);
	}

	public function test_per_section_cut() {
		$this->many( 'post', 250, 'P' );
		$record = Builder::build();
		$this->assertCount( 100, $this->lines( $record['body'] ) );
		$this->assertStringContainsString( "## Posts\n\nThe 100 most recently updated.\n\n- [P250]", $record['body'] );
		$this->assertStringContainsString( '[P151]', $record['body'] );
		$this->assertStringNotContainsString( '[P150]', $record['body'] );
		$this->assertFalse( $record['capped'] );
	}

	public function test_dropped_by_filter_gives_no_cut_line() {
		$this->many( 'page', 5, 'Q' );
		add_filter(
			'perfllms_is_listed',
			static fn( $ok, $post ) => 'Q3' === $post->post_title ? false : $ok,
			10,
			2
		);
		$body = Builder::build()['body'];
		$this->assertCount( 4, $this->lines( $body ) );
		$this->assertStringNotContainsString( 'most recently updated', $body );
	}

	public function test_cap() {
		add_filter( 'perfllms_max_links', static fn() => 20 );
		$this->many( 'page', 15, 'G' );
		$this->many( 'post', 25, 'H' );
		$record = Builder::build();
		$this->assertSame( 15, $record['types']['page'] );
		$this->assertSame( 5, $record['types']['post'] );
		$this->assertSame( 20, $record['total'] );
		$this->assertTrue( $record['capped'] );
		$this->assertStringContainsString( 'The 5 most recently updated.', $record['body'] );
		$this->assertStringNotContainsString( 'The 15 most', $record['body'] );
	}

	public function test_titles() {
		$this->make( 'post', 'Rock &amp; Roll [live]', '2026-01-01 00:00:00' );
		$this->make( 'post', '🎉 Party', '2026-01-02 00:00:00' );
		$this->make( 'post', '', '2026-01-03 00:00:00', array( 'post_name' => 'untitled-one' ) );
		$body = Builder::build()['body'];
		$this->assertStringContainsString( '- [Rock & Roll \[live\]](', $body );
		$this->assertStringContainsString( '- [🎉 Party](', $body );
		$this->assertStringContainsString( '- [/untitled-one/](', $body );
	}

	public function test_note_is_cut() {
		$this->make( 'post', 'Long', '2026-01-01 00:00:00', array( 'post_excerpt' => str_repeat( 'word ', 60 ) ) );
		$this->make( 'post', 'Solid', '2026-01-02 00:00:00', array( 'post_excerpt' => str_repeat( 'x', 250 ) ) );
		foreach ( $this->lines( Builder::build()['body'] ) as $line ) {
			$note = substr( $line, strpos( $line, '): ' ) + 3 );
			$this->assertLessThanOrEqual( 200, mb_strlen( $note ) );
			$this->assertStringEndsWith( '…', $note );
		}
	}

	public function test_entry_filter_null_is_not_counted() {
		Settings::update( array( 'per_section' => 3 ) );
		$this->many( 'post', 5, 'E' );
		add_filter( 'perfllms_entry', static fn( $e ) => 'E5' === $e['title'] ? null : $e );
		$body = Builder::build()['body'];
		$this->assertCount( 3, $this->lines( $body ) );
		$this->assertStringContainsString( '[E4]', $body );
		$this->assertStringContainsString( '[E2]', $body );
	}

	public function test_nothing_listed_and_empty_settings() {
		update_option( 'blogname', '' );
		update_option( 'blogdescription', '' );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$this->assertSame( "# $host\n", Builder::build()['body'] );
	}

	public function test_http_home() {
		update_option( 'home', 'http://example.test' );
		update_option( 'siteurl', 'http://example.test' );
		$this->make( 'post', 'Plain', '2026-01-01 00:00:00' );
		$this->assertStringContainsString( '(http://example.test/plain/)', Builder::build()['body'] );
	}

	public function test_steps_match_build() {
		$this->many( 'post', 450, 'S' );
		Settings::update( array( 'per_section' => 1000 ) );
		$whole = Builder::build()['body'];
		$state = Builder::start();
		$steps = 0;
		do {
			$result = Builder::step( $state, 200, INF );
			$state  = $result['state'];
			++$steps;
		} while ( ! $result['done'] );
		$this->assertSame( 3, $steps );
		$this->assertSame( $whole, Builder::finish( $state )['body'] );
	}

	public function test_copies_on_links_to_the_copy_addresses() {
		update_option( 'home', 'https://example.test' );
		update_option( 'siteurl', 'https://example.test' );
		$this->make( 'page', 'About', '2026-01-02 00:00:00' );
		$this->make( 'page', 'Contact', '2026-01-01 00:00:00', array( 'post_excerpt' => 'How to reach us' ) );
		$this->make( 'post', 'Hello world', '2026-01-03 00:00:00' );

		$off = Builder::build();
		$this->assertFalse( $off['copies'] );
		$this->assertSame(
			array( '- [About](https://example.test/about/)', '- [Contact](https://example.test/contact/): How to reach us', '- [Hello world](https://example.test/hello-world/)' ),
			$this->lines( $off['body'] )
		);

		update_option( 'perfllms_md_on', '1' );
		$on = Builder::build();
		$this->assertTrue( $on['copies'] );
		$this->assertSame(
			array( '- [About](https://example.test/about.md)', '- [Contact](https://example.test/contact.md): How to reach us', '- [Hello world](https://example.test/hello-world.md)' ),
			$this->lines( $on['body'] )
		);
	}

	public function test_copies_are_read_once_at_the_start() {
		$this->make( 'post', 'Hello world', '2026-01-03 00:00:00' );
		$state = Builder::start();
		update_option( 'perfllms_md_on', '1' );
		$record = Builder::finish( Builder::step( $state, PHP_INT_MAX, INF )['state'] );
		$this->assertFalse( $record['copies'] );
		$this->assertStringNotContainsString( '.md)', $record['body'] );
	}

	public function test_own_title_and_note_replace_the_pages_own() {
		$contact = $this->make( 'page', 'Contact', '2026-01-01 00:00:00', array( 'post_excerpt' => 'How to reach us' ) );
		$about   = $this->make( 'page', 'About', '2026-01-02 00:00:00' );
		Settings::update(
			array(
				'entries' => array(
					$contact => array(
						'title' => 'Get in touch',
						'note'  => '',
					),
					$about   => array(
						'title' => '',
						'note'  => 'Who we are',
					),
				),
			)
		);
		$body = Builder::build()['body'];
		$this->assertStringContainsString( '- [Get in touch](' . get_permalink( $contact ) . '): How to reach us', $body );
		$this->assertStringContainsString( '- [About](' . get_permalink( $about ) . '): Who we are', $body );
	}

	public function test_own_title_is_escaped_and_the_filter_wins() {
		$id = $this->make( 'page', 'Rock', '2026-01-01 00:00:00' );
		Settings::update(
			array(
				'entries' => array(
					$id => array(
						'title' => 'Rock [live]',
						'note'  => '',
					),
				),
			)
		);
		$this->assertStringContainsString( '[Rock \\[live\\]]', Builder::build()['body'] );
		add_filter( 'perfllms_entry', static fn( $e ) => array( 'title' => 'Filtered' ) + $e );
		$this->assertStringContainsString( '[Filtered]', Builder::build()['body'] );
	}

	public function test_an_override_title_empty_after_cleaning_keeps_the_pages_own() {
		$id = $this->make( 'page', 'Plain', '2026-01-01 00:00:00' );
		$this->assertNotWPError( Entries::save( (string) $id, '<b></b>', 'Note' ) );
		$this->assertStringContainsString( '[Plain](', Builder::build()['body'] );
	}

	private function sections( array $rows ): void {
		$saved = Settings::update( array( 'sections' => $rows ) );
		$this->assertIsArray( $saved );
	}

	public function test_a_section_is_written_after_the_post_sections() {
		$this->make( 'post', 'Hello world', '2026-01-03 00:00:00' );
		$this->sections(
			array(
				array(
					'heading' => 'Elsewhere',
					'links'   => array(
						array(
							'title' => 'Docs',
							'url'   => 'https://docs.example.org/',
							'note'  => 'The manual',
						),
					),
				),
			)
		);
		$body = Builder::build()['body'];
		$this->assertStringEndsWith( "\n\n## Elsewhere\n\n- [Docs](https://docs.example.org/): The manual\n", $body );
		$this->assertLessThan( strpos( $body, '## Elsewhere' ), strpos( $body, '## Posts' ) );
	}

	public function test_sections_keep_order_and_empty_ones_are_not_written() {
		$link = array(
			array(
				'title' => 'Rock [live]',
				'url'   => 'https://a.example.org/',
				'note'  => '',
			),
		);
		$this->sections(
			array(
				array(
					'heading' => 'B',
					'links'   => $link,
				),
				array(
					'heading' => 'Empty',
					'links'   => array(),
				),
				array(
					'heading' => 'B',
					'links'   => $link,
				),
			)
		);
		$body = Builder::build()['body'];
		$this->assertSame( 2, substr_count( $body, "## B\n" ) );
		$this->assertStringNotContainsString( 'Empty', $body );
		$this->assertStringContainsString( 'Rock \\[live\\]', $body );
	}

	public function test_sections_count_first_toward_the_cap() {
		add_filter( 'perfllms_max_links', static fn() => 20 );
		$this->many( 'page', 25, 'G' );
		$links = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$links[] = array(
				'title' => 'L' . $i,
				'url'   => 'https://a.example.org/' . $i,
				'note'  => '',
			);
		}
		$this->sections(
			array(
				array(
					'heading' => 'Elsewhere',
					'links'   => $links,
				),
			)
		);
		$record = Builder::build();
		$this->assertSame( 15, $record['types']['page'] );
		$this->assertSame( 20, $record['total'] );
		$this->assertTrue( $record['capped'] );
		$this->assertCount( 20, $this->lines( $record['body'] ) );
	}

	public function test_links_alone_over_the_cap_are_cut_to_the_cap() {
		add_filter( 'perfllms_max_links', static fn() => 3 );
		$this->many( 'page', 2, 'G' );
		$links = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$links[] = array(
				'title' => 'L' . $i,
				'url'   => 'https://a.example.org/' . $i,
				'note'  => '',
			);
		}
		$this->sections(
			array(
				array(
					'heading' => 'Elsewhere',
					'links'   => $links,
				),
			)
		);
		$record = Builder::build();
		$this->assertCount( 3, $this->lines( $record['body'] ) );
		$this->assertStringNotContainsString( '[G', $record['body'] );
		$this->assertTrue( $record['capped'] );
	}
}
