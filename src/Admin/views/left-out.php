<?php
/**
 * The "Left out pages" box: add a page, and the list with Put back. Markup only.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Left out pages', 'performant-llms-txt' ); ?></h2>
<form class="perfllms-form" data-perfllms-route="left-out" data-perfllms-method="POST" data-perfllms-kind="left-out">
	<p>
		<label for="perfllms-left-out-page"><?php esc_html_e( 'Page address or ID', 'performant-llms-txt' ); ?></label>
		<input type="text" id="perfllms-left-out-page" name="page" class="regular-text">
		<button type="submit" class="button"><?php esc_html_e( 'Leave out', 'performant-llms-txt' ); ?></button>
		<span class="perfllms-error" role="alert"></span>
	</p>
</form>
<?php if ( ! $view['left_out'] ) : ?>
	<p><?php esc_html_e( 'No page is left out.', 'performant-llms-txt' ); ?></p>
<?php else : ?>
	<ul class="perfllms-left-out">
	<?php foreach ( $view['left_out'] as $perfllms_row ) : ?>
		<li>
			<p>
				<?php
				if ( $perfllms_row['deleted'] ) {
					/* translators: %d: post ID. */
					echo esc_html( sprintf( __( '(deleted page %d)', 'performant-llms-txt' ), $perfllms_row['id'] ) );
				} else {
					echo '<strong>' . esc_html( $perfllms_row['title'] ) . '</strong> ';
					/* translators: %d: post ID. */
					echo esc_html( sprintf( __( 'ID %d', 'performant-llms-txt' ), $perfllms_row['id'] ) );
					if ( '' !== $perfllms_row['status'] ) {
						echo ' (' . esc_html( $perfllms_row['status'] ) . ')';
					}
				}
				?>
				<button type="button" class="button-link" data-perfllms-route="left-out/<?php echo (int) $perfllms_row['id']; ?>" data-perfllms-method="DELETE"><?php esc_html_e( 'Put back', 'performant-llms-txt' ); ?></button>
				<span class="perfllms-error" role="alert"></span>
			</p>
		</li>
	<?php endforeach; ?>
	</ul>
<?php endif; ?>
