<?php
/**
 * Tests for the SEO plugin reads (SPEC F1, §15.2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Listed;
use Performant\LlmsTxt\SeoPlugins;
use WP_UnitTestCase;

/**
 * Covers SeoPlugins.
 */
class SeoPluginsTest extends WP_UnitTestCase {

	private function post( array $meta = array() ): \WP_Post {
		$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		return get_post( $id );
	}

	public function test_none_active() {
		$post = $this->post(
			array(
				'_yoast_wpseo_meta-robots-noindex' => '1',
				'_yoast_wpseo_metadesc'            => 'Plain words.',
				'rank_math_robots'                 => array( 'noindex' ),
				'rank_math_description'            => 'Plain words.',
			)
		);
		$this->assertSame( 'none', SeoPlugins::detected() );
		$this->assertFalse( SeoPlugins::noindex( $post ) );
		$this->assertSame( '', SeoPlugins::description( $post ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_yoast() {
		define( 'WPSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertSame( 'yoast', SeoPlugins::detected() );
		$this->assertTrue( SeoPlugins::noindex( $this->post( array( '_yoast_wpseo_meta-robots-noindex' => '1' ) ) ) );
		update_option( 'wpseo_titles', array( 'noindex-post' => true ) );
		$this->assertTrue( SeoPlugins::noindex( $this->post() ) );
		$this->assertFalse( SeoPlugins::noindex( $this->post( array( '_yoast_wpseo_meta-robots-noindex' => '2' ) ) ) );
		$this->assertSame( 'Plain words.', SeoPlugins::description( $this->post( array( '_yoast_wpseo_metadesc' => 'Plain words.' ) ) ) );
		$this->assertSame( '', SeoPlugins::description( $this->post( array( '_yoast_wpseo_metadesc' => '%%title%% %%sep%%' ) ) ) );
		update_option( 'wpseo_titles', 'broken' );
		$this->assertFalse( SeoPlugins::noindex( $this->post() ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rank_math() {
		define( 'RANK_MATH_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertSame( 'rankmath', SeoPlugins::detected() );
		$this->assertTrue( SeoPlugins::noindex( $this->post( array( 'rank_math_robots' => array( 'noindex', 'nofollow' ) ) ) ) );
		$this->assertFalse( SeoPlugins::noindex( $this->post( array( 'rank_math_robots' => array( 'index' ) ) ) ) );
		$this->assertFalse( SeoPlugins::noindex( $this->post( array( 'rank_math_robots' => 'noindex' ) ) ) );
		update_option(
			'rank-math-options-titles',
			array(
				'pt_post_custom_robots' => 'on',
				'pt_post_robots'        => array( 'noindex' ),
			)
		);
		$this->assertTrue( SeoPlugins::noindex( $this->post() ) );
		update_option( 'rank-math-options-titles', array( 'robots_global' => array( 'noindex' ) ) );
		$this->assertTrue( SeoPlugins::noindex( $this->post() ) );
		update_option( 'rank-math-options-titles', array( 'robots_global' => 'noindex' ) );
		$this->assertFalse( SeoPlugins::noindex( $this->post() ) );
		$this->assertSame( 'Plain words.', SeoPlugins::description( $this->post( array( 'rank_math_description' => 'Plain words.' ) ) ) );
		$this->assertSame( '', SeoPlugins::description( $this->post( array( 'rank_math_description' => '%excerpt%' ) ) ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_both() {
		define( 'WPSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		define( 'RANK_MATH_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertSame( 'both', SeoPlugins::detected() );
		$this->assertTrue( SeoPlugins::noindex( $this->post( array( 'rank_math_robots' => array( 'noindex' ) ) ) ) );
		$this->assertTrue( SeoPlugins::noindex( $this->post( array( '_yoast_wpseo_meta-robots-noindex' => '1' ) ) ) );
		$post = $this->post(
			array(
				'_yoast_wpseo_metadesc' => 'Yoast.',
				'rank_math_description' => 'Rank.',
			)
		);
		$this->assertSame( 'Yoast.', SeoPlugins::description( $post ) );
		$post = $this->post(
			array(
				'_yoast_wpseo_metadesc' => '%%title%%',
				'rank_math_description' => 'Rank.',
			)
		);
		$this->assertSame( 'Rank.', SeoPlugins::description( $post ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_listed_reason_and_batch_queries() {
		define( 'WPSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$ids = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$ids[] = $this->post()->ID;
		}
		update_post_meta( $ids[0], '_yoast_wpseo_meta-robots-noindex', '1' );
		$this->assertSame( 'noindex', Listed::reason( get_post( $ids[0] ) ) );
		$this->assertCount( 2, Listed::batch( 'post', 1 )['posts'] );

		$meta = 0;
		$tap  = function ( $sql ) use ( &$meta ) {
			if ( false !== strpos( $sql, 'postmeta' ) ) {
				++$meta;
			}
			return $sql;
		};
		wp_cache_flush();
		add_filter( 'query', $tap );
		Listed::batch( 'post', 1 );
		remove_filter( 'query', $tap );
		$this->assertLessThanOrEqual( 1, $meta );
	}
}
