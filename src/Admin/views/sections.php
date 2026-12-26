<?php
/**
 * The "Extra sections" editor: hand-written sections and links (SPEC F11). Markup only; screen.js adds and removes rows.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $view Set by Screen::render().
 */

use Performant\LlmsTxt\Sections;

defined( 'ABSPATH' ) || exit;

/**
 * Print one link row.
 *
 * @param array{title:string,url:string,note:string} $link The link (empty strings for a new row).
 */
$perfllms_link_row = static function ( array $link ): void {
	?>
	<div class="perfllms-link" data-perfllms-link>
		<label><?php esc_html_e( 'Title', 'performant-llms-txt' ); ?> <input type="text" name="link-title" maxlength="200" value="<?php echo esc_attr( $link['title'] ); ?>"></label>
		<label><?php esc_html_e( 'Address', 'performant-llms-txt' ); ?> <input type="url" name="link-url" maxlength="2000" value="<?php echo esc_attr( $link['url'] ); ?>"></label>
		<label><?php esc_html_e( 'Note', 'performant-llms-txt' ); ?> <input type="text" name="link-note" maxlength="300" value="<?php echo esc_attr( $link['note'] ); ?>"></label>
		<button type="button" class="button-link" data-perfllms-remove="link"><?php esc_html_e( 'Remove', 'performant-llms-txt' ); ?></button>
	</div>
	<?php
};

/**
 * Print one section.
 *
 * @param array{heading:string,links:array<int,array{title:string,url:string,note:string}>} $section The section.
 */
$perfllms_section = static function ( array $section ) use ( $perfllms_link_row ): void {
	?>
	<fieldset class="perfllms-section" data-perfllms-section>
		<p><label><?php esc_html_e( 'Heading', 'performant-llms-txt' ); ?> <input type="text" name="heading" class="regular-text" maxlength="100" value="<?php echo esc_attr( $section['heading'] ); ?>"></label></p>
		<div data-perfllms-links>
		<?php
		foreach ( $section['links'] as $link ) {
			$perfllms_link_row( $link );
		}
		?>
		</div>
		<p>
			<button type="button" class="button" data-perfllms-add="link"><?php esc_html_e( 'Add a link', 'performant-llms-txt' ); ?></button>
			<button type="button" class="button-link" data-perfllms-remove="section"><?php esc_html_e( 'Remove section', 'performant-llms-txt' ); ?></button>
		</p>
	</fieldset>
	<?php
};

$perfllms_new_link    = array(
	'title' => '',
	'url'   => '',
	'note'  => '',
);
$perfllms_new_section = array(
	'heading' => '',
	'links'   => array( $perfllms_new_link ),
);
?>
<h2><?php esc_html_e( 'Extra sections', 'performant-llms-txt' ); ?></h2>
<p><strong><?php esc_html_e( 'Everything here becomes public in llms.txt. Only add addresses anyone can open. The plugin does not visit them.', 'performant-llms-txt' ); ?></strong></p>
<form class="perfllms-form" data-perfllms-route="sections" data-perfllms-method="POST" data-perfllms-kind="sections" data-perfllms-max-sections="<?php echo (int) Sections::MAX_SECTIONS; ?>" data-perfllms-max-links="<?php echo (int) Sections::MAX_LINKS; ?>">
	<p data-perfllms-empty <?php echo $view['sections'] ? 'hidden' : ''; ?>><?php esc_html_e( 'No extra sections. Add one to list pages of other sites, or anything this plugin does not find by itself.', 'performant-llms-txt' ); ?></p>
	<div data-perfllms-sections>
	<?php
	foreach ( $view['sections'] as $perfllms_stored ) {
		$perfllms_section( $perfllms_stored );
	}
	?>
	</div>
	<template data-perfllms-template="section"><?php $perfllms_section( $perfllms_new_section ); ?></template>
	<template data-perfllms-template="link"><?php $perfllms_link_row( $perfllms_new_link ); ?></template>
	<p>
		<button type="button" class="button" data-perfllms-add="section"><?php esc_html_e( 'Add a section', 'performant-llms-txt' ); ?></button>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'performant-llms-txt' ); ?></button>
		<span class="perfllms-error" role="alert"></span>
	</p>
</form>
