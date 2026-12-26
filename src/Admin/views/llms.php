<?php
/**
 * The llms.txt tab: the empty state, or the file and Rebuild now. Markup only.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

use Performant\LlmsTxt\Admin\Screen;
use Performant\LlmsTxt\LiveCheck;

defined( 'ABSPATH' ) || exit;

$perfllms_record   = $view['record'];
$perfllms_disabled = ! empty( $view['build']['running'] );
?>
<div class="perfllms-tab">
<?php if ( ! empty( $view['in_way'] ) ) : ?>
	<div class="notice notice-warning inline" data-perfllms-notice="file">
		<p>
			<?php
			/* translators: %s: the path of the file. */
			echo esc_html( sprintf( __( 'A file named llms.txt is in your site folder: %s.', 'performant-llms-txt' ), $view['in_way']['path'] ) );
			echo ' ', esc_html( LiveCheck::fix( 'llms', 'file', '' ) );
			?>
		</p>
	</div>
<?php endif; ?>
	<p>
		<label>
			<input type="checkbox" data-perfllms-route="llms" data-perfllms-method="POST" data-perfllms-field="on" <?php checked( '1' === (string) get_option( 'perfllms_llms_on' ) ); ?>>
			<?php
			/* translators: %s: the address of llms.txt on this site. */
			echo esc_html( sprintf( __( 'Publish llms.txt at %s', 'performant-llms-txt' ), home_url( '/llms.txt' ) ) );
			?>
		</label>
		<span class="perfllms-error" role="alert"></span>
	</p>
<?php if ( null === $perfllms_record ) : ?>
	<p><?php esc_html_e( 'No llms.txt yet. Build a preview to see exactly what would be public. Nothing is published until you switch it on.', 'performant-llms-txt' ); ?></p>
	<p>
		<button type="button" class="button button-primary" data-perfllms-route="build" data-perfllms-method="POST" <?php disabled( $perfllms_disabled ); ?>><?php esc_html_e( 'Build preview', 'performant-llms-txt' ); ?></button>
		<span class="perfllms-error" role="alert"></span>
	</p>
<?php else : ?>
	<p>
		<label for="perfllms-file"><?php esc_html_e( 'llms.txt', 'performant-llms-txt' ); ?></label><br>
		<textarea id="perfllms-file" class="large-text code" rows="20" readonly><?php echo esc_textarea( (string) ( $perfllms_record['body'] ?? '' ) ); ?></textarea>
	</p>
	<p><?php echo esc_html( Screen::built_line( $perfllms_record ) ); ?></p>
	<p>
		<button type="button" class="button" data-perfllms-route="build" data-perfllms-method="POST" <?php disabled( $perfllms_disabled ); ?>><?php esc_html_e( 'Rebuild now', 'performant-llms-txt' ); ?></button>
		<span class="perfllms-error" role="alert"></span>
	</p>
<?php endif; ?>
<?php
require __DIR__ . '/full.php';
require __DIR__ . '/llms-settings.php';
require __DIR__ . '/left-out.php';
require __DIR__ . '/entries.php';
require __DIR__ . '/sections.php';
require __DIR__ . '/archives.php';
?>
</div>
