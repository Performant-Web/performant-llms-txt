import { testsCli } from './debug-log';

/**
 * Test-only llms lab (tests/e2e/fixtures/llms-lab.php, SPEC §12): `on` copies its loader into the tests
 * site's mu-plugins, `off` removes it and clears the build-failure switch, so no leftover stays behind.
 */
export function lab( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-llms-txt/tests/e2e/fixtures/llms-lab-loader.php wp-content/mu-plugins/perfllms-lab.php'
			: 'rm -f wp-content/mu-plugins/perfllms-lab.php && { wp option delete perfllms_lab_fail_build >/dev/null 2>&1 || true; }'
	);
}
