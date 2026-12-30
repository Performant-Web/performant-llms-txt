<?php
/**
 * Tests for the SEOPress and AIOSEO reads (SPEC F9, §15.7).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests\SeoPlugins;

use Performant\LlmsTxt\Listed;
use Performant\LlmsTxt\SeoPlugins\Others;
use WP_UnitTestCase;

/**
 * Covers SeoPlugins\Others.
 */
class OthersTest extends WP_UnitTestCase {

	public function tear_down() {
		global $wpdb;
		// The table is made by DDL, which the test transaction does not roll back.
		$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}aioseo_posts`" ); // phpcs:ignore WordPress.DB
		parent::tear_down();
	}

	private function post( array $meta = array() ): \WP_Post {
		$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		return get_post( $id );
	}

	private function table(): string {
		global $wpdb;
		$table = $wpdb->prefix . 'aioseo_posts';
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB
		$wpdb->query( "CREATE TABLE `{$table}` ( post_id bigint unsigned NOT NULL, robots_default tinyint(1) NOT NULL DEFAULT 1, robots_noindex tinyint(1) NOT NULL DEFAULT 0, description text NULL )" ); // phpcs:ignore WordPress.DB
		return $table;
	}

	private function row( \WP_Post $post, array $values ): void {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'aioseo_posts', array( 'post_id' => $post->ID ) + $values ); // phpcs:ignore WordPress.DB
	}

	public function test_nothing_active() {
		$post = $this->post( array( '_seopress_robots_index' => 'yes' ) );
		$this->assertFalse( Others::noindex( $post ) );
		$this->assertSame( '', Others::description( $post ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_seopress() {
		define( 'SEOPRESS_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertFalse( Others::noindex( $this->post() ) );
		$this->assertTrue( Others::noindex( $this->post( array( '_seopress_robots_index' => 'yes' ) ) ) );
		update_option( 'seopress_titles_option_name', array( 'seopress_titles_single_titles' => array( 'post' => array( 'noindex' => '1' ) ) ) );
		$this->assertTrue( Others::noindex( $this->post() ) );
		$this->assertTrue( Others::understood( 'seopress' ) );
		$this->assertSame( 'Plain words.', Others::description( $this->post( array( '_seopress_titles_desc' => 'Plain words.' ) ) ) );
		$this->assertSame( '', Others::description( $this->post( array( '_seopress_titles_desc' => '%%post_title%%' ) ) ) );
		update_option( 'seopress_titles_option_name', 'broken' );
		$this->assertFalse( Others::understood( 'seopress' ) );
		$this->assertFalse( Others::noindex( $this->post() ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_aioseo() {
		define( 'AIOSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->table();
		$noindex = $this->post();
		$this->row(
			$noindex,
			array(
				'robots_default' => 0,
				'robots_noindex' => 1,
			)
		);
		$this->assertTrue( Others::noindex( $noindex ) );
		$plain = $this->post();
		$this->row( $plain, array( 'description' => 'Plain words.' ) );
		$this->assertFalse( Others::noindex( $plain ) );
		$this->assertSame( 'Plain words.', Others::description( $plain ) );
		$tagged = $this->post();
		$this->row( $tagged, array( 'description' => '#post_title' ) );
		$this->assertSame( '', Others::description( $tagged ) );

		$type = '{"searchAppearance":{"postTypes":{"post":{"advanced":{"robotsMeta":{"default":false,"noindex":true}}}}}}';
		update_option( 'aioseo_options_dynamic', $type );
		$this->assertTrue( Others::understood( 'aioseo' ) );
		$this->assertTrue( Others::noindex( $this->post() ) );
		// robots_default 1 hands the decision to the post type, so its noindex applies here.
		$inherits = $this->post();
		$this->row(
			$inherits,
			array(
				'robots_default' => 1,
				'robots_noindex' => 0,
			)
		);
		$this->assertTrue( Others::noindex( $inherits ) );
		update_option( 'aioseo_options_dynamic', '{not json' );
		$this->assertFalse( Others::understood( 'aioseo' ) );
		$this->assertFalse( Others::noindex( $this->post() ) );
	}

	/**
	 * An option that cannot be read says nothing, so the post stays listed (SPEC F9).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_aioseo_unreadable_option_leaves_post_listed() {
		define( 'AIOSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->table();
		update_option( 'aioseo_options_dynamic', '{not json' );
		$post = $this->post();
		$this->assertFalse( Others::understood( 'aioseo' ) );
		$this->assertTrue( Listed::is_listed( $post ) );
		$this->assertSame( 'listed', Listed::reason( $post ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_aioseo_table_missing() {
		define( 'AIOSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}aioseo_posts`" ); // phpcs:ignore WordPress.DB
		$post = $this->post();
		Others::prime( array( $post->ID ) );
		$this->assertFalse( Others::noindex( $post ) );
		$this->assertSame( '', Others::description( $post ) );
	}

	private function term(): \WP_Term {
		return get_term( self::factory()->term->create( array( 'taxonomy' => 'category' ) ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_seopress_term() {
		define( 'SEOPRESS_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$term = $this->term();
		$this->assertFalse( Others::term_noindex( $term ) );
		update_term_meta( $term->term_id, '_seopress_robots_index', 'yes' );
		$this->assertTrue( Others::term_noindex( $term ) );
		delete_term_meta( $term->term_id, '_seopress_robots_index' );
		update_option( 'seopress_titles_option_name', array( 'seopress_titles_tax_titles' => array( 'category' => array( 'noindex' => '1' ) ) ) );
		$this->assertTrue( Others::term_noindex( $term ) );
		update_option( 'seopress_titles_option_name', 'garbage' );
		$this->assertFalse( Others::term_noindex( $term ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_aioseo_term() {
		define( 'AIOSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$term = $this->term();
		$this->assertFalse( Others::term_noindex( $term ) );
		$robots = static fn( bool $is_default ) => array(
			'default' => $is_default,
			'noindex' => true,
		);
		$set    = static fn( array $tax ) => update_option( 'aioseo_options_dynamic', wp_json_encode( array( 'searchAppearance' => array( 'taxonomies' => array( 'category' => $tax ) ) ) ) );
		$set( array( 'advanced' => array( 'robotsMeta' => $robots( false ) ) ) );
		$this->assertTrue( Others::term_noindex( $term ) );
		$set( array( 'advanced' => array( 'robotsMeta' => $robots( true ) ) ) );
		$this->assertFalse( Others::term_noindex( $term ) );
		$set( array( 'show' => false ) );
		$this->assertTrue( Others::term_noindex( $term ) );
		update_option( 'aioseo_options_dynamic', '{not json' );
		$this->assertFalse( Others::term_noindex( $term ) );
	}
}
