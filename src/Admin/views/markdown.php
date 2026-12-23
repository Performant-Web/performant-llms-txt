<?php
/**
 * The Markdown copies tab (SPEC F4, F8): the switch, an example address and the copies' live state. Markup only.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

use Performant\LlmsTxt\LiveCheck;

defined( 'ABSPATH' ) || exit;

$perfllms_md      = $view['markdown'];
$perfllms_example = (string) $perfllms_md['example'];
?>
<div class="perfllms-tab">
	<p>
		<label>
			<input type="checkbox" data-perfllms-route="markdown" data-perfllms-method="POST" data-perfllms-field="on" <?php checked( $perfllms_md['on'] ); ?>>
			<?php esc_html_e( 'Publish a Markdown copy of every listed page', 'performant-llms-txt' ); ?>
		</label>
		<span class="perfllms-error" role="alert"></span>
	</p>
<?php if ( $perfllms_md['plain'] ) : ?>
	<p data-perfllms-fix="plain"><?php echo esc_html( LiveCheck::fix( 'md', 'plain', '' ) ); ?></p>
<?php endif; ?>
<?php if ( ! $perfllms_md['on'] ) : ?>
	<p data-perfllms-empty="markdown">
		<?php
		if ( '' !== $perfllms_example ) {
			esc_html_e( 'Markdown copies are off. When on, every listed page also answers at its address ending in .md, for example', 'performant-llms-txt' );
			echo ' <a href="', esc_url( $perfllms_example ), '">', esc_html( $perfllms_example ), '</a>. ';
		} else {
			esc_html_e( 'Markdown copies are off. When on, every listed page also answers at its address ending in .md.', 'performant-llms-txt' );
			echo ' ';
		}
		esc_html_e( 'Each copy is made from the page as a logged-out visitor sees it.', 'performant-llms-txt' );
		?>
	</p>
<?php else : ?>
	<?php if ( '' !== $perfllms_example ) : ?>
	<p>
		<?php esc_html_e( 'Example:', 'performant-llms-txt' ); ?>
		<a href="<?php echo esc_url( $perfllms_example ); ?>" data-perfllms-example><?php echo esc_html( $perfllms_example ); ?></a>
	</p>
	<?php endif; ?>
	<p data-perfllms-live="md">
		<?php
		/* translators: %s: the copies' live state as shown, e.g. Live. */
		echo esc_html( sprintf( __( 'Live state: %s', 'performant-llms-txt' ), (string) $perfllms_md['live']['label'] ) );
		if ( '' !== (string) $perfllms_md['live']['fix'] ) {
			echo ' ', esc_html( (string) $perfllms_md['live']['fix'] );
		}
		?>
	</p>
<?php endif; ?>
</div>
