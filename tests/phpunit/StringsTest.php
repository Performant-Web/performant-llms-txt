<?php
/**
 * Must never 3 (SPEC §6.3): no promise of a block or a ranking boost in what users read.
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Greps the files that hold user-facing text.
 */
class StringsTest extends TestCase {

	private const ROOT = __DIR__ . '/../../';

	public function test_no_promise_words() {
		$files = array( self::ROOT . 'assets/js/screen.js', self::ROOT . 'readme.txt' );
		$it    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::ROOT . 'src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}
		foreach ( $files as $path ) {
			$text = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$this->assertDoesNotMatchRegularExpression( '/guarantee|boost|rank higher/i', $text, $path );
		}
	}

	public function test_bots_note_is_unconditional() {
		$view = (string) file_get_contents( self::ROOT . 'src/Admin/views/bots.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$at   = strpos( $view, 'request, not a lock' );
		$this->assertNotFalse( $at );
		$this->assertSame( 0, preg_match( '/\b(if|foreach|else)\b[^;]*:\s*\?>\s*$/m', substr( $view, 0, $at ) ), 'the note sits outside any condition' );
	}
}
