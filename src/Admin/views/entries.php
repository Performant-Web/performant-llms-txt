<?php
/**
 * The "Titles and notes" section: the form and the list. Markup only.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

use Performant\LlmsTxt\Listed;

defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Titles and notes', 'performant-llms-txt' ); ?></h2>
<form class="perfllms-form" data-perfllms-route="entries" data-perfllms-method="POST" data-perfllms-kind="entries">
	<p>
		<label for="perfllms-entry-page"><?php esc_html_e( 'Page address or ID', 'performant-llms-txt' ); ?></label>
		<input type="text" id="perfllms-entry-page" name="page" class="regular-text" value="<?php echo esc_attr( $view['edit']['page'] ); ?>">
	</p>
	<p>
		<label for="perfllms-entry-title"><?php esc_html_e( 'Title', 'performant-llms-txt' ); ?></label>
		<input type="text" id="perfllms-entry-title" name="title" class="regular-text" maxlength="200" value="<?php echo esc_attr( $view['edit']['title'] ); ?>">
	</p>
	<p>
		<label for="perfllms-entry-note"><?php esc_html_e( 'Note', 'performant-llms-txt' ); ?></label>
		<textarea id="perfllms-entry-note" name="note" class="large-text" rows="2" maxlength="300"><?php echo esc_textarea( $view['edit']['note'] ); ?></textarea>
	</p>
	<p>
		<button type="submit" class="button"><?php esc_html_e( 'Save', 'performant-llms-txt' ); ?></button>
		<span class="perfllms-error" role="alert"></span>
	</p>
</form>
<?php if ( ! $view['entries'] ) : ?>
	<p><?php esc_html_e( 'No titles or notes changed. Each page is listed with its own title and, when it has one, its excerpt.', 'performant-llms-txt' ); ?></p>
<?php else : ?>
	<ul class="perfllms-entries">
	<?php foreach ( $view['entries'] as $perfllms_row ) : ?>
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
				}
				?>
				<br>
				<?php
				if ( '' !== $perfllms_row['own_title'] ) {
					/* translators: %s: the title written by the owner. */
					echo esc_html( sprintf( __( 'Title: %s', 'performant-llms-txt' ), $perfllms_row['own_title'] ) ) . ' ';
				}
				if ( '' !== $perfllms_row['note'] ) {
					/* translators: %s: the note written by the owner. */
					echo esc_html( sprintf( __( 'Note: %s', 'performant-llms-txt' ), $perfllms_row['note'] ) );
				}
				if ( ! $perfllms_row['deleted'] && 'listed' !== $perfllms_row['reason'] ) {
					echo '<br>';
					/* translators: %s: why the page is not in the file. */
					echo esc_html( sprintf( __( 'Not in the file now: %s', 'performant-llms-txt' ), Listed::label( $perfllms_row['reason'] ) ) );
				}
				?>
				<a href="<?php echo esc_url( add_query_arg( 'edit', (int) $perfllms_row['id'], $view['base_url'] ) ); ?>"><?php esc_html_e( 'Edit', 'performant-llms-txt' ); ?></a>
				<button type="button" class="button-link" data-perfllms-route="entries/<?php echo (int) $perfllms_row['id']; ?>" data-perfllms-method="DELETE"><?php esc_html_e( 'Remove', 'performant-llms-txt' ); ?></button>
				<span class="perfllms-error" role="alert"></span>
			</p>
		</li>
	<?php endforeach; ?>
	</ul>
<?php endif; ?>
