<?php
/**
 * Tests for the WooCommerce and LifterLMS reads (SPEC F14, §15.8).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use Performant\LlmsTxt\Integrations;
use Performant\LlmsTxt\Listed;
use Performant\LlmsTxt\Core\Settings;
use WP_UnitTestCase;

/**
 * Covers Integrations and the two reasons in Listed.
 */
class IntegrationsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfllms_settings' );
	}

	private function product( array $slugs ): \WP_Post {
		register_post_type( 'product', array( 'public' => true ) );
		if ( ! taxonomy_exists( 'product_visibility' ) ) {
			register_taxonomy( 'product_visibility', 'product' );
		}
		Settings::update( array( 'types' => array( 'product' ) ) );
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'product',
				'post_status' => 'publish',
			)
		);
		wp_set_object_terms( $id, $slugs, 'product_visibility' );
		return get_post( $id );
	}

	public function test_nothing_active() {
		$post = $this->product( array( 'exclude-from-catalog', 'exclude-from-search' ) );
		$this->assertSame( array(), Integrations::detected() );
		$this->assertSame( 'listed', Listed::reason( $post ) );
		$queries = get_num_queries();
		Listed::reason( $post );
		$this->assertSame( $queries, get_num_queries() );
	}

	/**
	 * Runs apart, so the constant stays local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_catalog() {
		define( 'WC_VERSION', '9' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$hidden = $this->product( array( 'exclude-from-catalog', 'exclude-from-search' ) );
		$this->assertSame( 'catalog', Listed::reason( $hidden ) );
		$this->assertSame( 'Hidden in your shop\'s catalog', Listed::label( 'catalog' ) );
		$this->assertSame( 'listed', Listed::reason( $this->product( array() ) ) );
		$this->assertSame( 'listed', Listed::reason( $this->product( array( 'exclude-from-catalog' ) ) ) );
		$this->assertSame( array( 'woocommerce' ), Integrations::detected() );
		$this->assertTrue( Integrations::understood( 'woocommerce' ) );
		$ids = wp_list_pluck( Listed::batch( 'product', 1 )['posts'], 'ID' );
		$this->assertNotContains( $hidden->ID, $ids );
	}

	/**
	 * Runs apart, so the constant stays local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_taxonomy_missing() {
		define( 'WC_VERSION', '9' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		register_post_type( 'product', array( 'public' => true ) );
		Settings::update( array( 'types' => array( 'product' ) ) );
		$post = get_post(
			self::factory()->post->create(
				array(
					'post_type'   => 'product',
					'post_status' => 'publish',
				)
			)
		);
		$this->assertFalse( Integrations::understood( 'woocommerce' ) );
		$this->assertSame( 'listed', Listed::reason( $post ) );
	}

	/**
	 * Runs apart, so the constant stays local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_lifterlms_lessons() {
		define( 'LLMS_PLUGIN_FILE', __FILE__ ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		register_post_type( 'course', array( 'public' => true ) );
		register_post_type( 'lesson', array( 'public' => true ) );
		Settings::update( array( 'types' => array( 'course', 'lesson' ) ) );
		$make = static fn( $type ) => get_post( self::factory()->post->create( array( 'post_type' => $type, 'post_status' => 'publish' ) ) ); // phpcs:ignore
		$course = $make( 'course' );
		$lesson = $make( 'lesson' );
		$free   = $make( 'lesson' );
		update_post_meta( $free->ID, '_llms_free_lesson', 'yes' );
		$this->assertSame( 'listed', Listed::reason( $course ) );
		$this->assertSame( 'restricted', Listed::reason( $lesson ) );
		$this->assertSame( 'Restricted by LifterLMS', Listed::label( 'restricted' ) );
		$this->assertSame( 'listed', Listed::reason( $free ) );
		$this->assertSame( array( 'lifterlms' ), Integrations::detected() );
	}

	/**
	 * Runs apart, so the constant stays local.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_lifterlms_not_understood_leaves_the_lesson_listed() {
		define( 'LLMS_PLUGIN_FILE', __FILE__ ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		register_post_type( 'course', array( 'public' => true ) );
		Settings::update( array( 'types' => array( 'course', 'post' ) ) );
		// A lesson-shaped post: the type is not registered, so the flag is never read.
		$post            = get_post( self::factory()->post->create( array( 'post_status' => 'publish' ) ) );
		$post->post_type = 'lesson';
		$this->assertFalse( Integrations::understood( 'lifterlms' ) );
		$this->assertFalse( Integrations::restricted( $post ) );
		$this->assertSame( 'listed', Listed::reason( get_post( $post->ID ) ) );
	}
}
