<?php
/**
 * The llms.txt settings form: summary, post types, links per section. Markup only.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

defined( 'ABSPATH' ) || exit;

$perfllms_settings = $view['settings'];
?>
<form class="perfllms-form" data-perfllms-route="llms" data-perfllms-method="POST" data-perfllms-kind="llms">
	<h2><?php esc_html_e( 'What is listed', 'performant-llms-txt' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="perfllms-summary"><?php esc_html_e( 'Summary', 'performant-llms-txt' ); ?></label></th>
			<td>
				<textarea id="perfllms-summary" name="summary" class="large-text" rows="3" maxlength="300"><?php echo esc_textarea( $perfllms_settings['summary'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Shown under the title. When empty, your site\'s tagline is used.', 'performant-llms-txt' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Post types', 'performant-llms-txt' ); ?></th>
			<td>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Post types', 'performant-llms-txt' ); ?></legend>
					<?php foreach ( $perfllms_settings['choices'] as $perfllms_name => $perfllms_label ) : ?>
						<label>
							<input type="checkbox" name="types" value="<?php echo esc_attr( $perfllms_name ); ?>" <?php checked( in_array( $perfllms_name, $perfllms_settings['types'], true ) ); ?>>
							<?php echo esc_html( $perfllms_label ); ?>
						</label><br>
					<?php endforeach; ?>
				</fieldset>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="perfllms-per-section"><?php esc_html_e( 'Links per section', 'performant-llms-txt' ); ?></label></th>
			<td><input type="number" id="perfllms-per-section" name="per_section" class="small-text" min="1" max="1000" value="<?php echo esc_attr( (string) $perfllms_settings['per_section'] ); ?>"></td>
		</tr>
	</table>
	<p>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'performant-llms-txt' ); ?></button>
		<span class="perfllms-error" role="alert"></span>
	</p>
</form>
