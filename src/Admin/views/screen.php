<?php
/**
 * The screen's shell: header, progress, tabs, the tab, the foot. Markup only; every value is escaped here.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

use Performant\LlmsTxt\Admin\Screen;

defined( 'ABSPATH' ) || exit;

$perfllms_header  = $view['header'];
$perfllms_running = ! empty( $view['build']['running'] );
$perfllms_done    = (int) ( $view['build']['progress']['done'] ?? 0 );
?>
<div class="wrap" id="perfllms-screen">
	<h1><?php echo esc_html__( 'LLMs.txt', 'performant-llms-txt' ); ?></h1>

	<div class="notice <?php echo esc_attr( Screen::notice_class( $perfllms_header['colour'] ) ); ?> inline" data-perfllms-notice="<?php echo esc_attr( $perfllms_header['colour'] ); ?>">
		<p>
			<?php echo esc_html( $perfllms_header['text'] ); ?>
			<?php if ( '' !== $perfllms_header['fix'] ) : ?>
				<?php echo esc_html( $perfllms_header['fix'] ); ?>
			<?php endif; ?>
			<?php if ( '' !== $perfllms_header['guide'] ) : ?>
				<a href="<?php echo esc_url( $perfllms_header['guide'] ); ?>"><?php esc_html_e( 'Learn more', 'performant-llms-txt' ); ?></a>
			<?php endif; ?>
		</p>
		<p>
			<button type="button" class="button" data-perfllms-route="check" data-perfllms-method="POST" data-perfllms-busy="<?php esc_attr_e( 'Checking…', 'performant-llms-txt' ); ?>"><?php esc_html_e( 'Check live files', 'performant-llms-txt' ); ?></button>
			<span class="perfllms-error" role="alert"></span>
		</p>
	</div>

	<?php if ( $perfllms_running ) : ?>
		<p class="perfllms-progress" data-perfllms-running="1">
			<span data-perfllms-progress>
				<?php
				/* translators: %s: number of posts read so far. */
				echo esc_html( sprintf( __( 'Building llms.txt: %s posts read.', 'performant-llms-txt' ), number_format_i18n( $perfllms_done ) ) );
				?>
			</span>
			<button type="button" class="button" data-perfllms-route="build/cancel" data-perfllms-method="POST"><?php esc_html_e( 'Cancel', 'performant-llms-txt' ); ?></button>
			<span class="perfllms-error" role="alert"></span>
		</p>
	<?php endif; ?>

	<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'LLMs.txt sections', 'performant-llms-txt' ); ?>">
		<?php foreach ( $view['tabs'] as $perfllms_slug => $perfllms_label ) : ?>
			<a class="nav-tab<?php echo $perfllms_slug === $view['tab'] ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'tab', $perfllms_slug, $view['base_url'] ) ); ?>"<?php echo $perfllms_slug === $view['tab'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $perfllms_label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<?php require __DIR__ . '/' . $view['tab'] . '.php'; ?>

	<hr>
	<p>
		<label>
			<input type="checkbox" data-perfllms-route="settings" data-perfllms-method="POST" data-perfllms-field="keep_data" <?php checked( $view['keep'] ); ?>>
			<?php esc_html_e( 'Keep data when the plugin is deleted', 'performant-llms-txt' ); ?>
		</label>
		<span class="perfllms-error" role="alert"></span>
	</p>
	<details class="perfllms-diagnostics">
		<summary><?php esc_html_e( 'Copy diagnostics', 'performant-llms-txt' ); ?></summary>
		<p>
			<label class="screen-reader-text" for="perfllms-diagnostics-text"><?php esc_html_e( 'Diagnostics', 'performant-llms-txt' ); ?></label>
			<textarea id="perfllms-diagnostics-text" readonly rows="12" class="large-text code"><?php echo esc_textarea( $view['diagnostics'] ); ?></textarea>
		</p>
		<p>
			<button type="button" class="button" data-perfllms-copy hidden><?php esc_html_e( 'Copy', 'performant-llms-txt' ); ?></button>
			<span class="perfllms-copied" aria-live="polite"></span>
		</p>
	</details>
</div>
