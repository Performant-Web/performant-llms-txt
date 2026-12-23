<?php
/**
 * The few WP-CLI calls Cli makes, so PHPStan knows them. Loaded only by PHPStan.
 *
 * @package Performant\LlmsTxt
 */

namespace cli\progress {
	/**
	 * A progress bar.
	 */
	class Bar {
		/**
		 * @param int $by Ticks.
		 */
		public function tick( $by = 1 ): void {}
		/**
		 * Finish.
		 */
		public function finish(): void {}
	}
}

namespace WP_CLI\Utils {
	/**
	 * Print items in a format.
	 *
	 * @param string              $format Format.
	 * @param array<mixed>        $items  Items.
	 * @param array<int,string>   $fields Columns.
	 */
	function format_items( $format, $items, $fields ): void {}

	/**
	 * A progress bar.
	 *
	 * @param string $message Label.
	 * @param int    $count   Total.
	 */
	function make_progress_bar( $message, $count ): \cli\progress\Bar {
		return new \cli\progress\Bar();
	}
}

namespace {
	/**
	 * WP-CLI's static API, as far as we use it.
	 */
	class WP_CLI {
		/**
		 * @param string $name Command.
		 * @param mixed  $callable Class or callable.
		 */
		public static function add_command( $name, $callable ): void {}
		/**
		 * @param string $message Message.
		 * @param int    $code    Exit code.
		 */
		public static function error( $message, $code = 1 ): void {
		}
		/**
		 * @param string $message Message.
		 */
		public static function success( $message ): void {}
		/**
		 * @param string $message Message.
		 */
		public static function line( $message = '' ): void {}
		/**
		 * @param int $code Exit code.
		 */
		public static function halt( $code ): void {
		}
	}
}
