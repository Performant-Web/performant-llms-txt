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

	/**
	 * Post meta queries counted by count_postmeta_query().
	 *
	 * @var int
	 */
	private $postmeta_queries = 0;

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
		$this->assertSame( '', SeoPlugins::description( $this->post( array( 'rank_math_description' => '%excerpt% from us' ) ) ) );
		$this->assertSame( 'Save 50% on all plans.', SeoPlugins::description( $this->post( array( 'rank_math_description' => 'Save 50% on all plans.' ) ) ) );
		$this->assertSame( '50% off, 20% more', SeoPlugins::description( $this->post( array( 'rank_math_description' => '50% off, 20% more' ) ) ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rank_math_reason_and_batch() {
		define( 'RANK_MATH_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$ids = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$ids[] = $this->post()->ID;
		}
		update_post_meta( $ids[0], 'rank_math_robots', array( 'noindex' ) );
		$this->assertSame( 'noindex', Listed::reason( get_post( $ids[0] ) ) );
		$this->assertCount( 2, Listed::batch( 'post', 1 )['posts'] );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_batch_of_200_with_yoast_adds_at_most_one_query() {
		define( 'WPSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->create_posts( 200 );
		$this->assertLessThanOrEqual( 1, $this->postmeta_queries_in_batch() );
	}

	/**
	 * With neither plugin the batch must not prime post meta at all.
	 */
	public function test_batch_with_no_plugin_adds_no_postmeta_query() {
		$this->create_posts( 200 );
		$this->assertSame( 'none', SeoPlugins::detected() );
		$this->assertSame( 0, $this->postmeta_queries_in_batch() );
	}

	private function create_posts( int $count ): void {
		for ( $i = 0; $i < $count; $i++ ) {
			$this->post();
		}
	}

	/**
	 * Counts the post meta queries one batch makes, after the object cache is cleared.
	 */
	private function postmeta_queries_in_batch(): int {
		// A named method, not a closure: process isolation cannot serialize closures left in the hooks.
		$this->postmeta_queries = 0;
		wp_cache_flush();
		add_filter( 'query', array( $this, 'count_postmeta_query' ) );
		Listed::batch( 'post', 1 );
		remove_filter( 'query', array( $this, 'count_postmeta_query' ) );
		return $this->postmeta_queries;
	}

	/**
	 * Counts the queries that touch post meta.
	 *
	 * @param string $sql The query.
	 */
	public function count_postmeta_query( $sql ) {
		if ( false !== strpos( $sql, 'postmeta' ) ) {
			++$this->postmeta_queries;
		}
		return $sql;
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
		$this->assertSame( 'yoast, rankmath', SeoPlugins::detected() );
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

		$this->assertLessThanOrEqual( 1, $this->postmeta_queries_in_batch() );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_seopress_with_yoast_prefers_yoast() {
		define( 'WPSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		define( 'SEOPRESS_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertSame( 'yoast, seopress', SeoPlugins::detected() );
		$post = $this->post(
			array(
				'_yoast_wpseo_metadesc' => 'Yoast.',
				'_seopress_titles_desc' => 'SEOPress.',
			)
		);
		$this->assertSame( 'Yoast.', SeoPlugins::description( $post ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_only_seopress() {
		define( 'SEOPRESS_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertSame( 'seopress', SeoPlugins::detected() );
		$this->assertSame( 'SEOPress.', SeoPlugins::description( $this->post( array( '_seopress_titles_desc' => 'SEOPress.' ) ) ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_yoast_and_aioseo() {
		define( 'WPSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		define( 'AIOSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertSame( 'yoast, aioseo', SeoPlugins::detected() );
	}

	private function term( string $taxonomy = 'category' ): \WP_Term {
		return get_term( self::factory()->term->create( array( 'taxonomy' => $taxonomy ) ) );
	}

	public function test_term_none_active_no_query() {
		$term = $this->term();
		update_option( 'wpseo_taxonomy_meta', array( 'category' => array( $term->term_id => array( 'wpseo_noindex' => 'noindex' ) ) ) );
		$count = 0;
		$tally = static function ( $sql ) use ( &$count ) {
			++$count;
			return $sql;
		};
		add_filter( 'query', $tally );
		$this->assertFalse( SeoPlugins::term_noindex( $term ) );
		remove_filter( 'query', $tally );
		$this->assertSame( 0, $count );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_term_yoast() {
		define( 'WPSEO_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$term = $this->term();
		$this->assertFalse( SeoPlugins::term_noindex( $term ) );
		update_option( 'wpseo_taxonomy_meta', array( 'category' => array( $term->term_id => array( 'wpseo_noindex' => 'noindex' ) ) ) );
		$this->assertTrue( SeoPlugins::term_noindex( $term ) );
		update_option( 'wpseo_taxonomy_meta', array( 'category' => array( $term->term_id => array( 'wpseo_noindex' => 'default' ) ) ) );
		update_option( 'wpseo_titles', array( 'noindex-tax-category' => true ) );
		$this->assertTrue( SeoPlugins::term_noindex( $term ) );
		update_option( 'wpseo_taxonomy_meta', array( 'category' => array( $term->term_id => array( 'wpseo_noindex' => 'index' ) ) ) );
		$this->assertFalse( SeoPlugins::term_noindex( $term ) );
		update_option( 'wpseo_taxonomy_meta', 'garbage' );
		$this->assertTrue( SeoPlugins::term_noindex( $term ) );
	}

	/**
	 * Runs apart, so the constants stay local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_term_rank_math() {
		define( 'RANK_MATH_VERSION', '1' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$term = $this->term();
		$this->assertFalse( SeoPlugins::term_noindex( $term ) );
		update_term_meta( $term->term_id, 'rank_math_robots', array( 'noindex' ) );
		$this->assertTrue( SeoPlugins::term_noindex( $term ) );
		update_term_meta( $term->term_id, 'rank_math_robots', array( 'index' ) );
		update_option(
			'rank-math-options-titles',
			array(
				'tax_category_custom_robots' => 'on',
				'tax_category_robots'        => array( 'noindex' ),
			)
		);
		$this->assertFalse( SeoPlugins::term_noindex( $term ) );
		delete_term_meta( $term->term_id, 'rank_math_robots' );
		$this->assertTrue( SeoPlugins::term_noindex( $term ) );
		update_option( 'rank-math-options-titles', 'garbage' );
		$this->assertFalse( SeoPlugins::term_noindex( $term ) );
	}
}
