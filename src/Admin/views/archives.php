<?php
/**
 * The Archives part of the llms.txt tab: term archives and the posts page (SPEC F13). Markup only.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

defined( 'ABSPATH' ) || exit;

$perfllms_archives = $view['archives'];
?>
<h2><?php esc_html_e( 'Archives', 'performant-llms-txt' ); ?></h2>
<p><strong><?php esc_html_e( 'The archive pages you tick become public in llms.txt.', 'performant-llms-txt' ); ?></strong></p>
<form class="perfllms-form" data-perfllms-route="archives" data-perfllms-method="POST" data-perfllms-kind="archives">
	<p>
		<label>
			<input type="checkbox" name="on" <?php checked( $perfllms_archives['on'] ); ?>>
			<?php esc_html_e( 'List archives in llms.txt', 'performant-llms-txt' ); ?>
		</label>
	</p>
<?php if ( ! $perfllms_archives['on'] ) : ?>
	<p><?php esc_html_e( 'Archives are not listed. Switch this on to add the category pages (and more) to llms.txt as one section.', 'performant-llms-txt' ); ?></p>
<?php elseif ( $perfllms_archives['empty'] ) : ?>
	<p><?php esc_html_e( 'No archive to list yet.', 'performant-llms-txt' ); ?></p>
<?php endif; ?>
	<fieldset>
		<legend><?php esc_html_e( 'Taxonomies', 'performant-llms-txt' ); ?></legend>
		<?php foreach ( $perfllms_archives['choices'] as $perfllms_name => $perfllms_label ) : ?>
			<label>
				<input type="checkbox" name="taxonomies" value="<?php echo esc_attr( $perfllms_name ); ?>" <?php checked( in_array( $perfllms_name, $perfllms_archives['taxonomies'], true ) ); ?>>
				<?php echo esc_html( $perfllms_label . ' (' . $perfllms_name . ')' ); ?>
			</label><br>
		<?php endforeach; ?>
	</fieldset>
	<p>
		<label for="perfllms-per-taxonomy"><?php esc_html_e( 'Terms per taxonomy', 'performant-llms-txt' ); ?></label>
		<input type="number" id="perfllms-per-taxonomy" name="per_taxonomy" class="small-text" min="1" max="200" value="<?php echo esc_attr( (string) $perfllms_archives['per_taxonomy'] ); ?>">
	</p>
	<p>
		<label>
			<input type="checkbox" name="posts_page" <?php checked( $perfllms_archives['posts_page'] ); ?>>
			<?php esc_html_e( 'List the posts page', 'performant-llms-txt' ); ?>
		</label>
	</p>
	<p>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'performant-llms-txt' ); ?></button>
		<span class="perfllms-error" role="alert"></span>
	</p>
</form>
