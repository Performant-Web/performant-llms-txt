<?php
/**
 * The robots.txt block to paste, with its Copy button (SPEC F5). Markup only; included by bots.php.
 *
 * @package Performant\LlmsTxt
 *
 * @var array<string,mixed> $perfllms_robots The robots.txt state, with its block.
 */

defined( 'ABSPATH' ) || exit;
?>
<pre id="perfllms-robots-block"><?php echo esc_html( (string) $perfllms_robots['block'] ); ?></pre>
<p>
	<button type="button" class="button" data-perfllms-copy="perfllms-robots-block" aria-controls="perfllms-robots-block"><?php esc_html_e( 'Copy', 'performant-llms-txt' ); ?></button>
	<span class="perfllms-copied" role="status" aria-live="polite"></span>
</p>
