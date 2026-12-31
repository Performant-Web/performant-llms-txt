<?php
/**
 * The llms-full.txt box on the llms.txt tab: off sentence and preview. Markup only.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

defined( 'ABSPATH' ) || exit;

$perfllms_full   = $view['full']['record'] ?? null;
$perfllms_mode   = (string) ( $view['full']['mode'] ?? 'off' );
$perfllms_locked = ! empty( $view['build']['running'] );
?>
	<h2><?php esc_html_e( 'llms-full.txt', 'performant-llms-txt' ); ?></h2>
<?php if ( null !== $perfllms_full ) : ?>
	<p>
		<label for="perfllms-full-file" class="screen-reader-text"><?php esc_html_e( 'llms-full.txt', 'performant-llms-txt' ); ?></label>
		<textarea id="perfllms-full-file" class="large-text code" rows="12" readonly><?php echo esc_textarea( (string) ( $perfllms_full['body'] ?? '' ) ); ?></textarea>
	</p>
	<p>
		<?php
		$perfllms_count = (int) ( $perfllms_full['full_count'] ?? 0 );
		echo esc_html(
			sprintf(
				/* translators: 1: size, e.g. 12 KB, 2: date and time, 3: number of pages. */
				_n( '%1$s, built %2$s, %3$s page', '%1$s, built %2$s, %3$s pages', $perfllms_count, 'performant-llms-txt' ),
				size_format( strlen( (string) ( $perfllms_full['body'] ?? '' ) ) ),
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $perfllms_full['full_built'] ?? 0 ) ),
				number_format_i18n( $perfllms_count )
			)
		);
		?>
	</p>
	<?php if ( ! empty( $view['full']['in_way'] ) ) : ?>
	<p class="notice notice-warning inline"><?php esc_html_e( 'A file named llms-full.txt is in the site folder, so the web server answers with it. This plugin does not change files it didn\'t make.', 'performant-llms-txt' ); ?></p>
	<?php endif; ?>
	<?php if ( ! empty( $view['full']['live'] ) ) : ?>
	<p data-perfllms-live="full">
		<?php
		/* translators: %s: the llms-full.txt live state as shown, e.g. Live. */
		echo esc_html( sprintf( __( 'Live state: %s', 'performant-llms-txt' ), (string) $view['full']['live']['label'] ) );
		if ( '' !== (string) $view['full']['live']['fix'] ) {
			echo ' ', esc_html( (string) $view['full']['live']['fix'] );
		}
		?>
	</p>
	<?php endif; ?>
	<p>
		<label>
			<input type="checkbox" data-perfllms-route="full" data-perfllms-method="POST" data-perfllms-field="mode" <?php checked( ! empty( $view['full']['on'] ) ); ?> <?php disabled( $perfllms_locked ); ?>>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: the address of llms-full.txt. */
					__( 'Publish llms-full.txt at %s', 'performant-llms-txt' ),
					home_url( '/llms-full.txt' )
				)
			);
			?>
		</label>
		<span class="perfllms-error" role="alert"></span>
	</p>
	<p>
		<button type="button" class="button" data-perfllms-route="full" data-perfllms-method="POST" data-perfllms-mode="off"><?php esc_html_e( 'Switch off', 'performant-llms-txt' ); ?></button>
		<span class="perfllms-error" role="alert"></span>
	</p>
<?php elseif ( 'preview' === $perfllms_mode ) : ?>
	<p><?php esc_html_e( 'Building the preview…', 'performant-llms-txt' ); ?></p>
<?php else : ?>
	<p><?php esc_html_e( 'llms-full.txt is off. A preview shows what would be public. Nothing is published until you switch it on.', 'performant-llms-txt' ); ?></p>
	<p>
		<button type="button" class="button" data-perfllms-route="full" data-perfllms-method="POST" data-perfllms-mode="preview" <?php disabled( $perfllms_locked ); ?>><?php esc_html_e( 'Build llms-full.txt preview', 'performant-llms-txt' ); ?></button>
		<span class="perfllms-error" role="alert"></span>
	</p>
<?php endif; ?>
