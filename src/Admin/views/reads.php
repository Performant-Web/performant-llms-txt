<?php
/**
 * The Reads tab: the period choice, reads by bot, the most-read copies and the note. Markup only.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

defined( 'ABSPATH' ) || exit;

$perfllms_tab_url = add_query_arg( 'tab', 'reads', $view['base_url'] );
$perfllms_periods = array(
	30 => __( 'Last 30 days', 'performant-llms-txt' ),
	7  => __( 'Last 7 days', 'performant-llms-txt' ),
);
$perfllms_any     = false;
foreach ( $view['by_bot'] as $perfllms_row ) {
	$perfllms_any = $perfllms_any || $perfllms_row['llms_reads'] + $perfllms_row['copy_reads'] + $perfllms_row['full_reads'] > 0;
}
$perfllms_when = static function ( ?int $time ): string {
	return null === $time ? '—' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
};
?>
<ul class="subsubsub">
	<?php foreach ( $perfllms_periods as $perfllms_days => $perfllms_label ) : ?>
		<li>
			<a href="<?php echo esc_url( add_query_arg( 'days', $perfllms_days, $perfllms_tab_url ) ); ?>"<?php echo $perfllms_days === $view['days'] ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $perfllms_label ); ?></a><?php echo 7 === $perfllms_days ? '' : ' |'; ?>
		</li>
	<?php endforeach; ?>
</ul>
<br class="clear">

<?php if ( ! $perfllms_any && ! $view['copies'] ) : ?>
	<p><?php esc_html_e( 'No listed AI bot has read llms.txt or a copy in this period.', 'performant-llms-txt' ); ?></p>
<?php else : ?>
	<h2><?php esc_html_e( 'By bot', 'performant-llms-txt' ); ?></h2>
	<div style="overflow-x:auto;max-width:100%">
	<table class="widefat striped" id="perfllms-reads-by-bot">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Bot', 'performant-llms-txt' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Operator', 'performant-llms-txt' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Group', 'performant-llms-txt' ); ?></th>
				<th scope="col"><?php esc_html_e( 'llms.txt reads', 'performant-llms-txt' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Copy reads', 'performant-llms-txt' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Last read', 'performant-llms-txt' ); ?></th>
				<th scope="col"><?php esc_html_e( 'llms-full.txt reads', 'performant-llms-txt' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $view['by_bot'] as $perfllms_row ) : ?>
			<tr>
				<td><?php echo esc_html( $perfllms_row['token'] ); ?></td>
				<td><?php echo esc_html( $perfllms_row['operator'] ); ?></td>
				<td><?php echo esc_html( $perfllms_row['group'] ); ?></td>
				<td><?php echo esc_html( number_format_i18n( $perfllms_row['llms_reads'] ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( $perfllms_row['copy_reads'] ) ); ?></td>
				<td><?php echo esc_html( $perfllms_when( $perfllms_row['last_read'] ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( $perfllms_row['full_reads'] ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>

	<h2><?php esc_html_e( 'Most-read copies', 'performant-llms-txt' ); ?></h2>
	<?php if ( ! $view['copies'] ) : ?>
		<p><?php esc_html_e( 'No copy was read in this period.', 'performant-llms-txt' ); ?></p>
	<?php else : ?>
		<div style="overflow-x:auto;max-width:100%">
		<table class="widefat striped" id="perfllms-reads-copies">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Page', 'performant-llms-txt' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Reads', 'performant-llms-txt' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Bots', 'performant-llms-txt' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last read', 'performant-llms-txt' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $view['copies'] as $perfllms_row ) : ?>
				<tr>
					<td>
						<?php if ( '' !== $perfllms_row['url'] ) : ?>
							<a href="<?php echo esc_url( $perfllms_row['url'] ); ?>"><?php echo esc_html( $perfllms_row['title'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $perfllms_row['title'] ); ?>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( number_format_i18n( $perfllms_row['reads'] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( $perfllms_row['bots'] ) ); ?></td>
					<td><?php echo esc_html( $perfllms_when( $perfllms_row['last_read'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
	<?php endif; ?>
<?php endif; ?>

<p class="description"><?php esc_html_e( 'A bot is recognised by the name it sends, which anyone can copy. Google and Apple use their ordinary crawlers for AI as well, so their reads can\'t be told apart and are not counted. Reads answered by a cache or CDN in front of WordPress never reach the plugin.', 'performant-llms-txt' ); ?></p>
