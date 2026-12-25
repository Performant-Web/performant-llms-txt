<?php
/**
 * The AI bots tab (SPEC F5, F8): one tick per bot, in three groups. Markup only.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

use Performant\LlmsTxt\Bots;

defined( 'ABSPATH' ) || exit;

$perfllms_blocked = $view['blocked'];
?>
<div class="perfllms-tab">
	<p data-perfllms-robots-note><?php esc_html_e( 'robots.txt is a request, not a lock. These operators say they honour it, with the exceptions noted. Changes can take about a day to be noticed. A bot that is asked to stay away can\'t read llms.txt or the copies either.', 'performant-llms-txt' ); ?></p>
	<p data-perfllms-bots-count>
		<?php
		if ( ! $perfllms_blocked ) {
			esc_html_e( 'No AI bot is asked to stay away. This plugin leaves robots.txt as it is.', 'performant-llms-txt' );
		} else {
			echo esc_html(
				sprintf(
					/* translators: %s: number of bots. */
					_n( '%s AI bot is asked to stay away.', '%s AI bots are asked to stay away.', count( $perfllms_blocked ), 'performant-llms-txt' ),
					number_format_i18n( count( $perfllms_blocked ) )
				)
			);
		}
		?>
	</p>
<?php
$perfllms_robots = $view['robots'];
if ( 'off' !== $perfllms_robots['state'] ) :
	?>
	<div data-perfllms-live="robots">
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: the state of robots.txt as shown, e.g. Rules not found. */
					__( 'robots.txt: %s', 'performant-llms-txt' ),
					$perfllms_robots['label']
				)
			);
			?>
			<?php if ( '' !== $perfllms_robots['detail'] ) : ?>
				<span><?php echo esc_html( $perfllms_robots['detail'] ); ?></span>
			<?php endif; ?>
		</p>
		<?php if ( '' !== $perfllms_robots['fix'] ) : ?>
			<p><?php echo esc_html( $perfllms_robots['fix'] ); ?></p>
		<?php endif; ?>
		<?php
		if ( '' !== $perfllms_robots['block'] ) {
			require __DIR__ . '/robots-block.php';
		}
		?>
	</div>
<?php endif; ?>
<?php foreach ( $view['groups'] as $perfllms_group => $perfllms_info ) : ?>
	<h2><?php echo esc_html( $perfllms_info['heading'] ); ?></h2>
	<p><?php echo esc_html( $perfllms_info['description'] ); ?></p>
	<p>
		<button type="button" class="button" data-perfllms-group="<?php echo esc_attr( $perfllms_group ); ?>" data-perfllms-tick="1"><?php esc_html_e( 'Tick all', 'performant-llms-txt' ); ?></button>
		<button type="button" class="button" data-perfllms-group="<?php echo esc_attr( $perfllms_group ); ?>" data-perfllms-tick="0"><?php esc_html_e( 'Untick all', 'performant-llms-txt' ); ?></button>
	</p>
	<div style="overflow-x:auto;max-width:100%">
	<table class="widefat striped" id="perfllms-bots-<?php echo esc_attr( $perfllms_group ); ?>">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Bot', 'performant-llms-txt' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Operator', 'performant-llms-txt' ); ?></th>
				<th scope="col"><?php esc_html_e( 'What the operator says', 'performant-llms-txt' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Operator\'s page', 'performant-llms-txt' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Ask it to stay away', 'performant-llms-txt' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( Bots::LIST as $perfllms_key => $perfllms_bot ) : ?>
			<?php
			if ( $perfllms_bot['group'] !== $perfllms_group ) {
				continue;
			}
			?>
			<tr>
				<td><?php echo esc_html( $perfllms_bot['token'] ); ?></td>
				<td><?php echo esc_html( $perfllms_bot['operator'] ); ?></td>
				<td><?php echo esc_html( Bots::sentence( $perfllms_key ) ); ?></td>
				<td><a href="<?php echo esc_url( $perfllms_bot['url'] ); ?>" rel="noopener"><?php esc_html_e( 'Operator\'s page', 'performant-llms-txt' ); ?></a></td>
				<td>
					<label>
						<input type="checkbox" value="<?php echo esc_attr( $perfllms_key ); ?>" data-perfllms-bot data-perfllms-group="<?php echo esc_attr( $perfllms_group ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: bot name. */ __( 'Ask %s to stay away', 'performant-llms-txt' ), $perfllms_bot['token'] ) ); ?>" <?php checked( in_array( $perfllms_key, $perfllms_blocked, true ) ); ?>>
					</label>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>
<?php endforeach; ?>
	<p>
		<button type="button" class="button button-primary" data-perfllms-save-bots data-perfllms-ticked="<?php echo esc_attr( implode( ',', array_values( array_intersect( Bots::keys(), $perfllms_blocked ) ) ) ); ?>"><?php esc_html_e( 'Save changes', 'performant-llms-txt' ); ?></button>
		<span class="perfllms-error" role="alert"></span>
	</p>
</div>
