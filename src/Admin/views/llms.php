<?php
/**
 * The llms.txt tab: the empty state, or the file and Rebuild now. Markup only.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

use Performant\LlmsTxt\Admin\Screen;

defined( 'ABSPATH' ) || exit;

$perfllms_record   = $view['record'];
$perfllms_disabled = ! empty( $view['build']['running'] );
?>
<div class="perfllms-tab">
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
require __DIR__ . '/llms-settings.php';
require __DIR__ . '/left-out.php';
?>
</div>
