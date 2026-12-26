<?php
/**
 * Flags the file out of date when content changes (SPEC F1, F2).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

use Performant\LlmsTxt\Core\Settings;
use Performant\LlmsTxt\Core\State;
use Performant\LlmsTxt\LlmsTxt\Store;
use WP_Post;

/**
 * Hooks that only set a flag: no HTTP request, nothing scheduled. The refresh does the building.
 */
final class Changes {

	/**
	 * Add the hooks.
	 */
	public static function register(): void {
		add_action( 'transition_post_status', array( self::class, 'transition' ), 10, 3 );
		add_action( 'save_post', array( self::class, 'saved' ), 10, 2 );
		add_action( 'deleted_post', array( self::class, 'deleted' ), 10, 2 );
		add_action( 'update_option_blogname', array( self::class, 'flag' ) );
		add_action( 'update_option_blogdescription', array( self::class, 'flag' ) );
		add_action( 'update_option_permalink_structure', array( self::class, 'flag' ) );
		add_action( 'created_term', array( self::class, 'term' ), 10, 3 );
		add_action( 'edited_term', array( self::class, 'term' ), 10, 3 );
		add_action( 'delete_term', array( self::class, 'term' ), 10, 3 );
		add_action( 'update_option_page_for_posts', array( self::class, 'posts_page' ) );
	}

	/**
	 * A term of a ticked taxonomy changed (SPEC F13). Two queries at most: the options in one read, then one write.
	 *
	 * @param int    $term_id  The term.
	 * @param int    $tt_id    Its term-taxonomy ID.
	 * @param string $taxonomy The taxonomy.
	 */
	public static function term( $term_id, $tt_id = 0, $taxonomy = '' ): void {
		unset( $term_id, $tt_id );
		self::flag_archives( static fn( array $setting ): bool => in_array( (string) $taxonomy, $setting['taxonomies'], true ) );
	}

	/**
	 * The posts page changed (SPEC F13).
	 */
	public static function posts_page(): void {
		self::flag_archives( static fn( array $setting ): bool => $setting['posts_page'] );
	}

	/**
	 * Flag the file when llms.txt and the archives are on and the setting says this change matters.
	 *
	 * @param callable $matters Gets the archives setting; true when the change is listed.
	 */
	private static function flag_archives( callable $matters ): void {
		if ( '1' !== (string) get_option( 'perfllms_llms_on' ) ) {
			return;
		}
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches( array( Settings::OPTION, State::OPTION ) );
		}
		$setting = Archives::get();
		if ( $setting['on'] && $matters( $setting ) ) {
			Store::flag_stale();
		}
	}

	/**
	 * Flag the file when llms.txt is on.
	 */
	public static function flag(): void {
		if ( '1' === (string) get_option( 'perfllms_llms_on' ) ) {
			Store::flag_stale();
		}
	}

	/**
	 * A post changed status.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       The post.
	 */
	public static function transition( $new_status, $old_status, WP_Post $post ): void {
		if ( $new_status !== $old_status && ( 'publish' === $new_status || 'publish' === $old_status ) && self::is_public( $post ) ) {
			self::flag();
		}
	}

	/**
	 * A post was saved.
	 *
	 * @param int     $post_id The ID.
	 * @param WP_Post $post    The post.
	 */
	public static function saved( $post_id, WP_Post $post ): void {
		if ( 'publish' === $post->post_status && self::is_public( $post ) ) {
			self::flag();
		}
	}

	/**
	 * A post was deleted for good.
	 *
	 * @param int     $post_id The ID.
	 * @param WP_Post $post    The post, when WordPress passes it.
	 */
	public static function deleted( $post_id, ?WP_Post $post = null ): void {
		$post_id = (int) $post_id;
		$post    = $post ? $post : get_post( $post_id );
		if ( $post && self::is_public( $post ) ) {
			self::flag();
		}
		$left_out = array_map( 'intval', (array) Settings::value( 'left_out' ) );
		if ( in_array( $post_id, $left_out, true ) ) {
			Settings::update( array( 'left_out' => array_values( array_diff( $left_out, array( $post_id ) ) ) ) );
		}
		Entries::forget( $post_id );
	}

	/**
	 * Whether the post is a real change to a page of a public type (not an autosave or revision).
	 *
	 * @param WP_Post $post The post.
	 */
	private static function is_public( ?WP_Post $post ): bool {
		return $post
			&& ! wp_is_post_autosave( $post )
			&& ! wp_is_post_revision( $post )
			&& is_post_type_viewable( $post->post_type );
	}
}
